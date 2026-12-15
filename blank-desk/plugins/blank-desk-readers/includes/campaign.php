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

/** Suppressed addresses from bd_newsletter.status, plus the old option as a read-only fallback. */
function bd_campaign_suppressed(): array {
    global $wpdb;
    $out=[];
    $rows=$wpdb->get_results("SELECT email,unsubscribed_at,created_at FROM {$wpdb->prefix}bd_newsletter WHERE status IN ('unsubscribed','bounced')",ARRAY_A)?:[];
    foreach($rows as $r){ $out[strtolower((string)$r['email'])]=strtotime((string)($r['unsubscribed_at']?:$r['created_at']))?:1; }
    $legacy=get_option('bd_newsletter_suppression',[]);
    if(is_array($legacy)) foreach($legacy as $email=>$at){ $email=strtolower((string)$email); if(!isset($out[$email])) $out[$email]=(int)$at; }
    return $out;
}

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
    $tbl=$wpdb->prefix.'bd_newsletter';
    // One indexed row per address: increment the soft count atomically, create the row if new.
    $wpdb->query($wpdb->prepare(
        "INSERT INTO $tbl (email,user_id,edition,language,status,token_hash,consent_version,created_at,soft_bounce_count) VALUES (%s,0,'','','pending','','v1',%s,1) ON DUPLICATE KEY UPDATE soft_bounce_count=soft_bounce_count+1",
        $email,current_time('mysql')
    ));
    $row=$wpdb->get_row($wpdb->prepare("SELECT id,status,soft_bounce_count FROM $tbl WHERE email=%s",$email),ARRAY_A);
    $count=(int)($row['soft_bounce_count']??1);
    $hard=$reason==='hard'||$count>=3;
    if($hard && $row && !in_array((string)$row['status'],['unsubscribed','bounced'],true)){
        $wpdb->update($tbl,['status'=>'bounced','unsubscribed_at'=>current_time('mysql')],['id'=>(int)$row['id']]);
    }
    bd_audit(0,'newsletter:'.$email,'bounce',$hard?'hard':'soft '.$count);
    return $hard?['status'=>'bounced','count'=>$count]:['status'=>'soft','count'=>$count];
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

/** One keyset page of confirmed recipients, ordered by id. Loads at most $limit rows. */
function bd_campaign_recipient_rows(string $edition,string $language,int $afterId=0,int $limit=25): array {
    global $wpdb;
    $limit=max(1,min($limit,5000));
    $where="status='confirmed' AND id > %d"; $args=[$afterId];
    if($edition!==''){ $where.=' AND edition=%s'; $args[]=$edition; }
    if($language!==''){ $where.=' AND language=%s'; $args[]=$language; }
    $args[]=$limit;
    $sql="SELECT id,email FROM {$wpdb->prefix}bd_newsletter WHERE $where ORDER BY id ASC LIMIT %d";
    $rows=$wpdb->get_results($wpdb->prepare($sql,...$args),ARRAY_A)?:[];
    return array_map(fn($r)=>['id'=>(int)$r['id'],'email'=>strtolower((string)$r['email'])],$rows);
}
function bd_campaign_recipient_count(string $edition,string $language): int {
    global $wpdb;
    $where="status='confirmed'"; $args=[];
    if($edition!==''){ $where.=' AND edition=%s'; $args[]=$edition; }
    if($language!==''){ $where.=' AND language=%s'; $args[]=$language; }
    $sql="SELECT COUNT(*) FROM {$wpdb->prefix}bd_newsletter WHERE $where";
    if($args) $sql=$wpdb->prepare($sql,...$args);
    return (int)$wpdb->get_var($sql);
}
function bd_campaign_recipients(string $edition,string $language): array {
    global $wpdb;
    $where="status='confirmed'"; $args=[];
    if($edition!==''){ $where.=' AND edition=%s'; $args[]=$edition; }
    if($language!==''){ $where.=' AND language=%s'; $args[]=$language; }
    $sql="SELECT email FROM {$wpdb->prefix}bd_newsletter WHERE $where ORDER BY id ASC";
    if($args) $sql=$wpdb->prepare($sql,...$args);
    return array_map('strtolower',(array)$wpdb->get_col($sql));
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

/**
 * Send one campaign mail. Returns ['ok'=>bool,'error'=>string].
 * When the newsletter plugin has a campaign draft (subject and body from the one
 * editor), the mail uses that subject and body and adds the story list below.
 */
function bd_campaign_mail(string $email,array $stories,string $edition,string $language,string $tag='',array $campaign=[]): array {
    $unsub=bd_campaign_unsub_url($email);
    $subject=trim((string)($campaign['subject']??''));
    if($subject==='') $subject=bd_campaign_subject($stories);
    if($tag!=='') $subject='['.$tag.'] '.$subject;
    $bodyHtml=wp_kses_post((string)($campaign['body']??''));
    $bodyText=trim(wp_strip_all_tags(str_replace(['<br>','<br/>','<br />','</p>','</li>'],"\n",$bodyHtml)));
    if($bodyHtml===''){
        $text=bd_campaign_body_text($stories,$edition,$language,$unsub);
        $html=bd_campaign_body_html($stories,$edition,$language,$unsub);
    } else {
        $items='';
        foreach($stories as $s) $items.='<li><a href="'.esc_url($s['url']).'">'.esc_html($s['title']).'</a></li>';
        $listHtml=$items!==''?'<hr><ul>'.$items.'</ul>':'';
        $listText='';
        foreach($stories as $s) $listText.="\n- ".$s['title'].': '.$s['url'];
        $html=bd_mail_wrap($subject,$bodyHtml.$listHtml
            .'<p style="font-size:12px;color:#666">Unsubscribe: <a href="'.esc_url($unsub).'">put me off the list</a></p>');
        $text=($bodyText!==''?$bodyText:'').$listText."\n\nUnsubscribe: $unsub";
    }
    return bd_mail_send($email,$subject,$text,$html,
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
    $campaign=[];
    $campaignId=(int)($p['campaign']??0);
    if($campaignId>0&&function_exists('bd_nl_campaign')){
        $row=bd_nl_campaign($campaignId);
        if(is_array($row)) $campaign=['subject'=>(string)($row['subject']??''),'body'=>(string)($row['body']??'')];
    }
    $sent=(int)($p['sent']??0); $failed=(int)($p['failed']??0); $skipped=(int)($p['skipped']??0);
    $offset=(int)($p['offset']??0); $afterId=(int)($p['after_id']??0); $batch=bd_campaign_batch();
    if(!array_key_exists('total',$p)) $p['total']=bd_campaign_recipient_count($edition,$language);
    $total=(int)$p['total'];
    // Keyset page: fetch one extra row to know if more recipients remain.
    $rows=bd_campaign_recipient_rows($edition,$language,$afterId,$batch+1);
    $more=count($rows)>$batch;
    $slice=array_slice($rows,0,$batch);
    foreach($slice as $row){
        $email=(string)$row['email'];
        $r=bd_campaign_mail($email,$stories,$edition,$language,'',$campaign);
        if($r['ok']) $sent++;
        else { $failed++; bd_campaign_record_failure($email,(string)($r['error']??''),$edition.':'.$language); bd_newsletter_bounce($email,'soft'); }
        $offset++; $afterId=(int)$row['id'];
    }
    $p2=array_merge($p,['sent'=>$sent,'failed'=>$failed,'skipped'=>$skipped,'offset'=>$offset,'after_id'=>$afterId,'total'=>$total]);
    bd_audit(0,'campaign:'.(int)$job['id'],'batch',$sent.' sent, '.$failed.' failed');
    $done=!$more;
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
    return bd_queue_job('newsletter',$target,['edition'=>$edition,'language'=>$language,'stories'=>array_values(array_filter(array_map('intval',$storyIds))),'sent'=>0,'failed'=>0,'skipped'=>0,'offset'=>0,'after_id'=>0]);
}
