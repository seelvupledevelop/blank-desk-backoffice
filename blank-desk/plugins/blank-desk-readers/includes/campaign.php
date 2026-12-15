<?php
/**
 * Newsletter campaign sender.
 *
 * One newsletter job sends to confirmed subscribers of one edition and language,
 * in batches worked by bd_cron_run (real cron). Each batch sends up to
 * bd_campaign_batch (default 25). A job that still has recipients left stays
 * queued with its progress in the payload, so a later run resumes it.
 *
 * Every campaign mail carries a List-Unsubscribe header with a one-click
 * unsubscribe link (RFC 8058), signed with wp_salt so no token table is needed.
 *
 * Bounces: a failed send counts as a soft bounce. Three soft bounces, or one
 * hard bounce reported to POST /blank-desk/v1/newsletter/bounce (HMAC, header
 * X-BD-Secret), suppress the address. Suppressed addresses are never mailed again.
 */
declare(strict_types=1);
defined('ABSPATH')||exit;

function bd_campaign_batch(): int { $n=(int)get_option('bd_campaign_batch',25); return $n<1?25:min($n,500); }

function bd_campaign_suppressed(): array { $s=get_option('bd_newsletter_suppression',[]); return is_array($s)?$s:[]; }

/** Deterministic unsubscribe token for one address. No token table needed. */
function bd_campaign_unsub_mac(string $email): string {
    return substr(hash_hmac('sha256','unsub:'.strtolower($email),wp_salt()),0,32);
}
function bd_campaign_unsub_url(string $email): string {
    return rest_url('blank-desk/v1/newsletter/unsubscribe') . '?' . http_build_query(['email'=>strtolower($email),'mac'=>bd_campaign_unsub_mac($email)]);
}
function bd_campaign_unsub_ok(string $email,string $mac): bool {
    return hash_equals(bd_campaign_unsub_mac($email),$mac);
}

add_action('rest_api_init',function(){
    register_rest_route('blank-desk/v1','newsletter/unsubscribe',[
        ['methods'=>'POST','callback'=>'bd_rest_newsletter_unsubscribe','permission_callback'=>'__return_true'],
    ]);
    register_rest_route('blank-desk/v1','newsletter/bounce',[
        ['methods'=>'POST','callback'=>'bd_rest_newsletter_bounce','permission_callback'=>'__return_true'],
    ]);
});

/** One-click unsubscribe (RFC 8058). The mac proves the link was made for this address. */
function bd_rest_newsletter_unsubscribe(WP_REST_Request $r): array|WP_Error {
    $email=sanitize_email((string)$r->get_param('email'));
    $mac=(string)$r->get_param('mac');
    if(!is_email($email)||!bd_campaign_unsub_ok($email,$mac)) return new WP_Error('bd_bad_request','Bad unsubscribe link',['status'=>400]);
    bd_newsletter_unsubscribe($email,'',true);
    return ['ok'=>true,'message'=>'You are unsubscribed.'];
}

function bd_newsletter_bounce(string $email,string $reason='hard'): array {
    global $wpdb;
    $email=strtolower(sanitize_email($email));
    if(!is_email($email)) return ['status'=>'invalid'];
    $soft=get_option('bd_newsletter_soft_bounce',[]); $soft=is_array($soft)?$soft:[];
    $count=(int)($soft[$email]??0)+1; $soft[$email]=$count; update_option('bd_newsletter_soft_bounce',$soft,false);
    $hard=$reason==='hard'||$count>=3;
    bd_audit(0,'newsletter:'.$email,'bounce',$hard?'hard':'soft '.$count);
    if(!$hard) return ['status'=>'soft','count'=>$count];
    $row=$wpdb->get_row($wpdb->prepare("SELECT email FROM {$wpdb->prefix}bd_newsletter WHERE email=%s",$email),ARRAY_A);
    if($row) $wpdb->update("{$wpdb->prefix}bd_newsletter",['status'=>'bounced','unsubscribed_at'=>current_time('mysql')],['email'=>$email]);
    $s=bd_campaign_suppressed(); if(!isset($s[$email])){ $s[$email]=time(); update_option('bd_newsletter_suppression',$s,false); }
    return ['status'=>'bounced','count'=>$count];
}

/** Provider bounce webhook. Secret in constant BD_MAIL_BOUNCE_SECRET, env, or option bd_mail_bounce_secret. */
function bd_rest_newsletter_bounce(WP_REST_Request $r): array|WP_Error {
    $secret='';
    if(defined('BD_MAIL_BOUNCE_SECRET')) $secret=(string)BD_MAIL_BOUNCE_SECRET;
    if($secret===''){ $v=getenv('BD_MAIL_BOUNCE_SECRET'); if($v!==false&&$v!=='') $secret=(string)$v; }
    if($secret==='') $secret=(string)get_option('bd_mail_bounce_secret','');
    $body=$r->get_body(); $sig=(string)$r->get_header('x-bd-secret');
    if($secret===''||$sig===''||!hash_equals(hash_hmac('sha256',$body,$secret),$sig)) return new WP_Error('bd_bad_signature','Bad signature',['status'=>401]);
    $d=$r->get_json_params()?:[];
    return bd_newsletter_bounce((string)($d['email']??''),(string)($d['type']??'hard'));
}

function bd_campaign_recipients(string $edition,string $language): array {
    global $wpdb;
    $where="status='confirmed'"; $args=[];
    if($edition!==''){ $where.=' AND edition=%s'; $args[]=$edition; }
    if($language!==''){ $where.=' AND language=%s'; $args[]=$language; }
    $sql="SELECT email FROM {$wpdb->prefix}bd_newsletter WHERE $where ORDER BY id ASC";
    if($args) $sql=$wpdb->prepare($sql,...$args);
    $emails=array_map('strtolower',(array)$wpdb->get_col($sql));
    $s=bd_campaign_suppressed();
    return array_values(array_filter($emails,fn($e)=>!isset($s[$e])));
}

function bd_campaign_stories(array $storyIds): array {
    $out=[];
    foreach($storyIds as $id){
        $id=(int)$id;
        if($id<1||!get_post($id)||get_post_status($id)!=='publish') continue;
        $out[]=['title'=>(string)get_the_title($id),'url'=>get_permalink($id)];
        if(count($out)>=10) break;
    }
    return $out;
}

function bd_campaign_subject(array $stories): string {
    $name=(string)get_bloginfo('name');
    if($stories) return $name.': '.mb_substr($stories[0]['title'],0,60);
    return $name.' — latest';
}

function bd_campaign_body_html(array $stories,string $edition,string $language,string $unsub): string {
    $items='';
    foreach($stories as $s) $items.='<li><a href="'.esc_url($s['url']).'">'.esc_html($s['title']).'</a></li>';
    if($items==='') $items='<li>No new stories this time.</li>';
    $head='Newsletter'.($edition!==''?' · '.esc_html($edition):'').($language!==''?' · '.esc_html($language):'');
    return bd_mail_wrap($head,'<ul>'.$items.'</ul>'
        .'<p style="font-size:12px;color:#666">Unsubscribe: <a href="'.esc_url($unsub).'">put me off the list</a></p>');
}
function bd_campaign_body_text(array $stories,string $edition,string $language,string $unsub): string {
    $lines=["Newsletter".($edition!==''?" · $edition":'').($language!==''?" · $language":'')];
    foreach($stories as $s) $lines[]='- '.$s['title'].': '.$s['url'];
    if(count($stories)===1) $lines[]='- No new stories this time.';
    $lines[]="Unsubscribe: $unsub";
    return implode("\n",$lines);
}

/** Send one campaign mail. Returns ['ok'=>bool,'error'=>string]. */
function bd_campaign_mail(string $email,array $stories,string $edition,string $language,string $tag=''): array {
    $unsub=bd_campaign_unsub_url($email);
    $subject=bd_campaign_subject($stories);
    if($tag!=='') $subject='['.$tag.'] '.$subject;
    return bd_mail_send($email,$subject,
        bd_campaign_body_text($stories,$edition,$language,$unsub),
        bd_campaign_body_html($stories,$edition,$language,$unsub),
        ['List-Unsubscribe: <'.$unsub.'>','List-Unsubscribe-Post: List-Unsubscribe=One-Click']);
}

/** Record one failed campaign send per address, so the admin can show them. */
function bd_campaign_record_failure(string $email,string $reason,string $target): void {
    $log=(array)get_option('bd_campaign_failures',[]);
    $log[]=['email'=>strtolower($email),'reason'=>substr($reason!==''?$reason:'unknown',0,200),'campaign'=>$target,'at'=>time()];
    update_option('bd_campaign_failures',array_slice($log,-500),false);
}
/** Newest first, with the recorded total. */
function bd_campaign_failures(int $limit=50): array {
    return array_slice(array_reverse((array)get_option('bd_campaign_failures',[])),0,max(1,$limit));
}
function bd_campaign_send_batch(array $job): array {
    $p=json_decode((string)($job['payload']??''),true); $p=is_array($p)?$p:[];
    $edition=(string)($p['edition']??''); $language=(string)($p['language']??'');
    $stories=bd_campaign_stories((array)($p['stories']??[]));
    $sent=(int)($p['sent']??0); $failed=(int)($p['failed']??0); $skipped=(int)($p['skipped']??0);
    $offset=(int)($p['offset']??0); $batch=bd_campaign_batch();
    $list=bd_campaign_recipients($edition,$language);
    $total=count($list);
    if($offset>=$total) return ['status'=>'done','error'=>'','external_id'=>(string)($job['external_id']??''),'payload'=>wp_json_encode(array_merge($p,['sent'=>$sent,'failed'=>$failed,'skipped'=>$skipped,'offset'=>$offset,'total'=>$total]))];
    $slice=array_slice($list,$offset,$batch);
    foreach($slice as $email){
        $r=bd_campaign_mail($email,$stories,$edition,$language);
        if($r['ok']) $sent++;
        else { $failed++; bd_campaign_record_failure($email,(string)($r['error']??''),$edition.':'.$language); bd_newsletter_bounce($email,'soft'); }
        $offset++;
    }
    $p2=array_merge($p,['sent'=>$sent,'failed'=>$failed,'skipped'=>$skipped,'offset'=>$offset,'total'=>$total]);
    bd_audit(0,'campaign:'.(int)$job['id'],'batch',$sent.' sent, '.$failed.' failed');
    $done=$offset>=$total;
    return ['status'=>$done?'done':'queued','error'=>'','external_id'=>strval($sent),'payload'=>wp_json_encode($p2)];
}

/** Send one test mail to one address. Returns ['ok'=>bool,'error'=>string]. */
function bd_newsletter_test_send(array $args): array {
    $to=sanitize_email((string)($args['to']??''));
    if(!is_email($to)) return ['ok'=>false,'error'=>'address required'];
    $stories=bd_campaign_stories((array)($args['stories']??[]));
    $r=bd_campaign_mail($to,$stories,(string)($args['edition']??''),(string)($args['language']??''),'TEST');
    bd_audit(0,'campaign:test','send',$r['ok']?'ok':$r['error']);
    return $r;
}

/** Queue a campaign. Wraps bd_queue_newsletter with the sender contract. */
function bd_campaign_queue(string $edition,string $language,array $storyIds): int {
    $target=$edition.':'.$language;
    return bd_queue_job('newsletter',$target,['edition'=>$edition,'language'=>$language,'stories'=>array_values(array_filter(array_map('intval',$storyIds))),'sent'=>0,'failed'=>0,'skipped'=>0,'offset'=>0]);
}
