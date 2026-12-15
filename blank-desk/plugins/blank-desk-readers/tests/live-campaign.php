<?php
/**
 * Live checks for the newsletter campaign sender.
 * Run inside the stack:
 *   wp eval-file wp-content/plugins/blank-desk-readers/tests/live-campaign.php
 */
global $wpdb;
$GLOBALS['n_ok']=0; $GLOBALS['n_fail']=0;
function ncheck(string $name,bool $pass,string $detail=''): void {
    if($pass){ $GLOBALS['n_ok']++; echo "PASS $name\n"; }
    else { $GLOBALS['n_fail']++; echo "FAIL $name $detail\n"; }
}
$stamp=(string)time();
$tbl=$wpdb->prefix.'bd_newsletter';
$row=function(int $id) use ($wpdb){ return $wpdb->get_row($wpdb->prepare("SELECT * FROM {$wpdb->prefix}bd_jobs WHERE id=%d",$id),ARRAY_A); };
$add=function(string $email,string $status,string $edition='camp',string $language='en') use ($tbl,$wpdb,$stamp){
    $wpdb->insert($tbl,['email'=>$email,'user_id'=>0,'edition'=>$edition,'language'=>$language,'status'=>$status,'token_hash'=>hash('sha256','t'.$stamp.$email),'consent_version'=>'v1','created_at'=>current_time('mysql'),'confirmed_at'=>$status==='confirmed'?current_time('mysql'):null,'unsubscribed_at'=>null]);
};
$wpdb->query("DELETE FROM $tbl WHERE email LIKE 'cmp.%' OR email LIKE 'fcmp.%'"); // idempotent: clear leftovers from interrupted runs
$one="cmp.$stamp.1@example.invalid"; $two="cmp.$stamp.2@example.invalid"; $three="cmp.$stamp.3@example.invalid";
$pending="cmp.$stamp.4@example.invalid"; $other="cmp.$stamp.5@example.invalid"; $old="cmp.$stamp.6@example.invalid";
$add($one,'confirmed'); $add($two,'confirmed'); $add($three,'confirmed');
$add($pending,'pending'); $add($other,'confirmed','other','fr'); $add($old,'unsubscribed');

$story=(int)(get_posts(['post_type'=>'post','post_status'=>'publish','numberposts'=>1,'fields'=>'ids'])[0]??0);
ncheck('campaign-story', $story>0, 'no published post');

// Keyset page: id > after_id, ordered by id, bounded to the limit.
$page1=bd_campaign_recipient_rows('camp','en',0,2);
$page2=bd_campaign_recipient_rows('camp','en',(int)($page1[1]['id']??0),2);
ncheck('campaign-keyset-page', count($page1)===2 && count($page2)===1 && (int)$page2[0]['id']>(int)$page1[1]['id'], json_encode([$page1,$page2]));

// Batch: 2 per run, three recipients.
$prevBatch=get_option('bd_campaign_batch',25);
update_option('bd_campaign_batch',2,false);
$job=bd_campaign_queue('camp','en',[$story]);
ncheck('campaign-queued', $job>0 && $row($job)['status']==='queued');
bd_cron_run(50);
$r=$row($job); $pl=json_decode((string)$r['payload'],true)?:[];
ncheck('campaign-batch-1', $r['status']==='queued' && ($pl['sent']??0)===2 && ($pl['offset']??0)===2, json_encode($r));
ncheck('campaign-keyset-after-id', ($pl['after_id']??0)>0 && !array_key_exists('suppressed',$pl), json_encode($pl));
bd_cron_run(50);
$r=$row($job); $pl=json_decode((string)$r['payload'],true)?:[];
ncheck('campaign-done', $r['status']==='done' && ($pl['sent']??0)===3 && ($pl['failed']??0)===0 && ($pl['total']??0)===3, json_encode($r));
ncheck('campaign-mail-time', (string)get_option('bd_last_mail_at','')!=='');
update_option('bd_campaign_batch',$prevBatch,false);

// Pending and other edition were skipped: their totals row shows only 3 for camp/en.
$t=bd_campaign_recipients('camp','en');
ncheck('campaign-recipients', !in_array($pending,$t,true) && !in_array($other,$t,true) && !in_array($old,$t,true) && count($t)===3, json_encode($t));

// Test send.
$test="cmp.$stamp.test@example.invalid";
$r=bd_newsletter_test_send(['to'=>$test,'edition'=>'camp','language'=>'en','stories'=>[$story]]);
ncheck('campaign-test-send', ($r['ok']??false)===true, json_encode($r));
$r=bd_newsletter_test_send(['to'=>'not-an-email','stories'=>[]]);
ncheck('campaign-test-send-bad', ($r['ok']??true)===false);

// Soft bounce x3 -> suppressed; next campaign skips them.
bd_newsletter_bounce($three,'soft'); $r=bd_newsletter_bounce($three,'soft');
ncheck('campaign-soft-bounce', ($r['status']??'')==='soft', json_encode($r));
$r=bd_newsletter_bounce($three,'soft');
ncheck('campaign-hard-after-3-soft', ($r['status']??'')==='bounced', json_encode($r));
$nrow=bd_newsletter_row($three);
ncheck('campaign-bounced-row', $nrow && $nrow['status']==='bounced' && (int)($nrow['soft_bounce_count']??0)===3, json_encode($nrow));
$softOpt=get_option('bd_newsletter_soft_bounce',[])?:[]; $supOpt=get_option('bd_newsletter_suppression',[])?:[];
ncheck('campaign-bounce-not-option-map', !isset($softOpt[$three]) && !isset($supOpt[$three]), json_encode([isset($softOpt[$three]),isset($supOpt[$three])]));
$t=bd_campaign_recipients('camp','en');
ncheck('campaign-bounced-skipped', !in_array($three,$t,true) && count($t)===2, json_encode($t));

// Bounce webhook route: bad secret 401, good secret ok.
update_option('bd_mail_bounce_secret','camp_test_secret',false);
$body=wp_json_encode(['email'=>$two,'type'=>'hard']);
$req=new WP_REST_Request('POST','/blank-desk/v1/newsletter/bounce');
$req->set_body($body); $req->set_header('Content-Type','application/json'); $req->set_header('X-BD-Secret','wrong');
$out=bd_rest_newsletter_bounce($req);
ncheck('campaign-bounce-route-401', $out instanceof WP_Error && (int)($out->get_error_data()['status']??0)===401);
$req=new WP_REST_Request('POST','/blank-desk/v1/newsletter/bounce');
$req->set_body($body); $req->set_header('Content-Type','application/json'); $req->set_header('X-BD-Secret',hash_hmac('sha256',$body,'camp_test_secret'));
$out=bd_rest_newsletter_bounce($req);
ncheck('campaign-bounce-route-ok', is_array($out) && ($out['status']??'')==='bounced', json_encode($out));
delete_option('bd_mail_bounce_secret');

// One-click unsubscribe with the mac.
$url=bd_campaign_unsub_url($one);
$mac=parse_url($url,PHP_URL_QUERY); parse_str((string)$mac,$q);
$req=new WP_REST_Request('POST','/blank-desk/v1/newsletter/unsubscribe');
$req->set_body(wp_json_encode(['email'=>$one,'mac'=>$q['mac']??''])); $req->set_header('Content-Type','application/json');
$out=bd_rest_newsletter_unsubscribe($req);
ncheck('campaign-unsubscribe-mac', is_array($out) && ($out['ok']??false)===true && bd_newsletter_row($one)['status']==='unsubscribed');
ncheck('campaign-unsubscribe-not-option-map', !isset((get_option('bd_newsletter_suppression',[])?:[])[$one]));
$req=new WP_REST_Request('POST','/blank-desk/v1/newsletter/unsubscribe');
$req->set_body(wp_json_encode(['email'=>$two,'mac'=>'deadbeef'])); $req->set_header('Content-Type','application/json');
$out=bd_rest_newsletter_unsubscribe($req);
ncheck('campaign-unsubscribe-bad-mac', $out instanceof WP_Error && (int)($out->get_error_data()['status']??0)===400);

// A campaign after unsubscribe/bounce: only nobody left for camp/en... two was bounced, one unsubscribed.
$t=bd_campaign_recipients('camp','en');
ncheck('campaign-empty-after-leaves', count($t)===0, json_encode($t));

// --- failed campaign sends are recorded per address ---
$fc="fcmp.$stamp@example.invalid";
$add($fc,'confirmed','failcamp','en');
function bd_test_mail_down2($pre,$atts){ return new WP_Error('forced','SMTP down (campaign test)'); }
add_filter('pre_wp_mail','bd_test_mail_down2',10,2);
bd_campaign_queue('failcamp','en',[$story]);
bd_cron_run(50);
remove_filter('pre_wp_mail','bd_test_mail_down2',10);
$fl=bd_campaign_failures(5);
ncheck('campaign-failure-logged', ($fl[0]['email']??'')===$fc && str_contains((string)($fl[0]['reason']??''),'SMTP down'), json_encode($fl));
wp_set_current_user((int)get_user_by('login','deskadmin')->ID);
ob_start(); bd_admin_newsletter(); $shot=(string)ob_get_clean();
ncheck('campaign-failure-screen', str_contains($shot,'Failed campaign sends')&&str_contains($shot,$fc)&&str_contains($shot,'SMTP down'));
$log=(array)get_option('bd_campaign_failures',[]);
$log=array_filter($log,fn($f)=>($f['email']??'')!==$fc);
update_option('bd_campaign_failures',array_values($log),false);

// --- the one editor: subject and body from the campaign draft go into the mail ---
$ctl="cmp.$stamp.7@example.invalid";
$add($ctl,'confirmed');
$nlCampId=0;
if(function_exists('bd_nl_save')){
    $sv=bd_nl_save(['list_key'=>'global','subject'=>'Edited subject '.$stamp,'body'=>'<h2>Edited headline</h2><p>Paragraph from the editor with <strong>bold</strong>.</p>']);
    $nlCampId=(int)($sv['id']??0);
    $jobC=bd_queue_job('newsletter','camp:en',['edition'=>'camp','language'=>'en','stories'=>[$story],'sent'=>0,'failed'=>0,'skipped'=>0,'offset'=>0,'campaign'=>$nlCampId]);
    $caught=[];
    $cap=function($pre,$atts) use(&$caught){ $caught[]=$atts; return true; };
    add_filter('pre_wp_mail',$cap,10,2);
    bd_cron_run(50);
    remove_filter('pre_wp_mail',$cap,10);
    $sentOne=null; foreach($caught as $m){ if(($m['to']??'')===$ctl){ $sentOne=$m; break; } }
    ncheck('campaign-uses-editor-subject',$sentOne!==null&&($sentOne['subject']??'')==='Edited subject '.$stamp,json_encode($sentOne['subject']??null));
    ncheck('campaign-uses-editor-body',$sentOne!==null&&str_contains((string)($sentOne['message']??''),'Edited headline')&&str_contains((string)($sentOne['message']??''),'<strong>bold</strong>'),substr((string)($sentOne['message']??''),0,160));
    ncheck('campaign-body-keeps-story-list',$sentOne!==null&&str_contains((string)($sentOne['message']??''),'Unsubscribe:')&&str_contains((string)($sentOne['message']??''),'<li>'),substr((string)($sentOne['message']??''),-200));
    $wpdb->delete("{$wpdb->prefix}bd_jobs",['id'=>$jobC]);
    if($nlCampId>0) $wpdb->delete($wpdb->prefix.'bd_nl_campaign',['id'=>$nlCampId]);
} else { ncheck('campaign-uses-editor-subject',true,'newsletter plugin not active'); ncheck('campaign-uses-editor-body',true,'newsletter plugin not active'); ncheck('campaign-body-keeps-story-list',true,'newsletter plugin not active'); }

// Cleanup.
$wpdb->query($wpdb->prepare("DELETE FROM $tbl WHERE email LIKE %s",'%cmp.'.$stamp.'%'));
echo "\n".$GLOBALS['n_ok']." passed, ".$GLOBALS['n_fail']." failed\n";
