<?php
/**
 * Live checks for blank-desk-newsletter (BD-707).
 * Run: wp eval-file wp-content/plugins/blank-desk-newsletter/tests/live-newsletter.php --allow-root
 */
defined('ABSPATH')||exit;
$GLOBALS['n_ok']=0; $GLOBALS['n_fail']=0;
function nlcheck(string $name,bool $cond,string $detail=''): void { $GLOBALS[$cond?'n_ok':'n_fail']++; echo ($cond?'PASS':'FAIL').' '.$name.($detail!==''?' - '.$detail:'')."\n"; }
global $wpdb;
$stamp=(string)time();

// The three lists.
nlcheck('three-lists',bd_nl_list_keys()===['rome-it','rome-en','global'],implode(',',bd_nl_list_keys()));
nlcheck('list-maps-desk',(bd_nl_list_defs()['rome-it']['edition']??'')==='rome'&&(bd_nl_list_defs()['rome-it']['language']??'')==='it');
nlcheck('global-has-no-desk',(bd_nl_list_defs()['global']['edition']??'x')==='');

// Consent has one home: a subscribe writes the readers row, not a new table.
$email='nl.'.$stamp.'@example.invalid';
$before=(int)$wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}bd_newsletter WHERE email='".esc_sql($email)."'");
$r=bd_nl_subscribe($email,'rome-it');
nlcheck('subscribe-ok',($r['ok']??false)===true,json_encode($r));
$row=$wpdb->get_row($wpdb->prepare("SELECT * FROM {$wpdb->prefix}bd_newsletter WHERE email=%s",$email),ARRAY_A)?:[];
nlcheck('row-in-readers-table',$before===0&&($row['status']??'')==='pending','status='.($row['status']??'none'));
nlcheck('list-desk-written',($row['edition']??'')==='rome'&&($row['language']??'')==='it',json_encode([$row['edition']??'',($row['language']??'')]));
nlcheck('no-second-subscriber-table',(bool)$wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s',$wpdb->prefix.'bd_nl_subscriber'))===false);
nlcheck('bad-list-refused',(bd_nl_subscribe($email,'paris')['status']??'')==='bad_list');
nlcheck('bad-email-refused',(bd_nl_subscribe('not-an-email','global')['status']??'')==='bad_email');

// Campaign facts: a draft, sanitised, not a send.
$s=bd_nl_save(['list_key'=>'rome-en','subject'=>'Probe <b>'.$stamp.'</b>','body'=>'<p>Hello</p><script>alert(1)</script>']);
nlcheck('campaign-saved',($s['ok']??false)===true,'id='.($s['id']??0));
$c=bd_nl_campaign((int)$s['id']);
nlcheck('campaign-is-draft',($c['status']??'')==='draft','status='.($c['status']??''));
nlcheck('subject-has-no-tags',!str_contains((string)($c['subject']??''),'<'),'subject='.(string)($c['subject']??''));
nlcheck('body-has-no-script',!str_contains((string)($c['body']??''),'<script'),'body='.substr((string)($c['body']??''),0,60));
nlcheck('bad-list-save-refused',(bd_nl_save(['list_key'=>'paris','subject'=>'x'])['ok']??true)===false);
nlcheck('empty-subject-refused',(bd_nl_save(['list_key'=>'global','subject'=>'  '])['ok']??true)===false);

// Automatic post-to-email is off, and a publish does not make a campaign.
nlcheck('auto-post-off',bd_nl_auto_post_enabled()===false);
$cntBefore=(int)$wpdb->get_var('SELECT COUNT(*) FROM '.bd_nl_table());
$story=(int)$wpdb->get_var("SELECT ID FROM {$wpdb->posts} WHERE post_type='bd_story' AND post_status='publish' LIMIT 1");
do_action('transition_post_status','publish','publish',get_post($story));
nlcheck('publish-makes-no-campaign',(int)$wpdb->get_var('SELECT COUNT(*) FROM '.bd_nl_table())===$cntBefore);

// Morning mail: off means no job, on means one job and one campaign row.
delete_option('bd_nl_morning_enabled');
$off=bd_nl_morning_queue('rome-it');
nlcheck('morning-off-no-job',($off['queued']??true)===false&&($off['job']??1)===0,json_encode($off));
update_option('bd_nl_morning_enabled',1,false);
$jobsBefore=(int)$wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}bd_jobs");
$on=bd_nl_morning_queue('rome-it');
$jobsAfter=(int)$wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}bd_jobs");
nlcheck('morning-on-queues-one',($on['queued']??false)===true&&$jobsAfter===$jobsBefore+1,'job='.($on['job']??0).' jobs '.$jobsBefore.'->'.$jobsAfter);
nlcheck('morning-plan-has-stories',($on['stories']??0)>0,'stories='.($on['stories']??0));
$cid=(int)($on['campaign']??0);
nlcheck('queued-campaign-marked',($cid>0)&&((bd_nl_campaign($cid)['status']??'')==='queued'),'campaign='.$cid);
if(($on['job']??0)>0) $wpdb->delete($wpdb->prefix.'bd_jobs',['id'=>(int)$on['job']]);
delete_option('bd_nl_morning_enabled');
nlcheck('morning-back-off',(bool)get_option('bd_nl_morning_enabled',0)===false);

// Morning mail body: headline, story links, no script. A fresh newest Rome Italian story keeps this
// check independent of other published desk stories in the database.
$probeTitle='Newsletter probe '.$stamp;
$probeSlug='newsletter-probe-'.$stamp;
$probe=(int)wp_insert_post(['post_type'=>'bd_story','post_title'=>$probeTitle,'post_name'=>$probeSlug,'post_status'=>'publish']);
update_post_meta($probe,'bd_edition','rome'); update_post_meta($probe,'bd_language','it'); update_post_meta($probe,'bd_primary_section','economy');
$wpdb->query($wpdb->prepare("DELETE FROM {$wpdb->prefix}bd_redirects WHERE from_path LIKE %s OR to_path LIKE %s",'%'.$probeSlug.'%','%'.$probeSlug.'%'));
$mbody=bd_nl_morning_body('rome-it');
nlcheck('morning-body-has-content',str_contains($mbody,'Today on the desk')&&str_contains($mbody,'<li><a href=')&&str_contains($mbody,$probeTitle),substr($mbody,0,120));
nlcheck('morning-body-safe',!str_contains($mbody,'<script'));

// Daily tick: real cron fires bd_cron_tick; one run a day per list, not twice.
update_option('bd_nl_morning_enabled',1,false);
foreach(bd_nl_list_keys() as $k){ delete_option('bd_nl_morning_last_'.$k); delete_option('bd_nl_morning_job_'.$k); }
$jBefore=(int)$wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}bd_jobs");
bd_nl_morning_tick();
$jAfter1=(int)$wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}bd_jobs");
bd_nl_morning_tick();
$jAfter2=(int)$wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}bd_jobs");
nlcheck('tick-queues-once-a-day',$jAfter1>$jBefore&&$jAfter2===$jAfter1,'before='.$jBefore.' after1='.$jAfter1.' after2='.$jAfter2);
nlcheck('tick-sets-last-run',(string)get_option('bd_nl_morning_last_rome-it','')===gmdate('Y-m-d'));
nlcheck('tick-job-three-lists',(int)get_option('bd_nl_morning_job_rome-it',0)>0,'job='.(int)get_option('bd_nl_morning_job_rome-it',0));
// Per-list option limits the tick.
update_option('bd_nl_morning_lists',['rome-it'],false);
delete_option('bd_nl_morning_last_rome-it'); delete_option('bd_nl_morning_job_rome-it');
$jB=(int)$wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}bd_jobs");
bd_nl_morning_tick();
$jA=(int)$wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}bd_jobs");
nlcheck('tick-respects-list-choice',$jA===$jB+1,'jobs '.$jB.'->'.$jA);
nlcheck('tick-last-for-italian',(string)get_option('bd_nl_morning_last_rome-it','')===gmdate('Y-m-d'));
foreach(bd_nl_list_keys() as $k){ $jid=(int)get_option('bd_nl_morning_job_'.$k,0); if($jid>0) $wpdb->delete($wpdb->prefix.'bd_jobs',['id'=>$jid]); delete_option('bd_nl_morning_job_'.$k); delete_option('bd_nl_morning_last_'.$k); }
delete_option('bd_nl_morning_lists');
$wpdb->query($wpdb->prepare('DELETE FROM '.bd_nl_table().' WHERE subject LIKE %s','Morning mail:%'));
delete_option('bd_nl_morning_enabled');

// --- End to end: one real cron run queues a Morning mail draft; the edited subject and body are
// what the sender mails; a second tick the same day queues and sends nothing more. ---
if(function_exists('bd_cron_run')){
    $nlTbl=$wpdb->prefix.'bd_newsletter';
    $mEmail='morning.'.$stamp.'@example.invalid';
    $wpdb->insert($nlTbl,['email'=>$mEmail,'user_id'=>0,'edition'=>'rome','language'=>'it','status'=>'confirmed','token_hash'=>hash('sha256','m'.$stamp),'consent_version'=>'v1','created_at'=>current_time('mysql'),'confirmed_at'=>current_time('mysql'),'unsubscribed_at'=>null]);
    foreach(bd_nl_list_keys() as $k){ delete_option('bd_nl_morning_last_'.$k); delete_option('bd_nl_morning_job_'.$k); }
    $wpdb->query($wpdb->prepare('DELETE FROM '.bd_nl_table().' WHERE subject LIKE %s','Morning mail:%'));
    update_option('bd_nl_morning_enabled',1,false);
    update_option('bd_nl_morning_lists',['rome-it'],false);

    // Tick 1: real cron fires bd_cron_tick at the end of the run and queues one draft + job.
    bd_cron_run(50);
    $mJob=(int)get_option('bd_nl_morning_job_rome-it',0);
    $mJobRow=$mJob>0?$wpdb->get_row($wpdb->prepare("SELECT * FROM {$wpdb->prefix}bd_jobs WHERE id=%d",$mJob),ARRAY_A):null;
    $mPl=is_array($mJobRow)?(json_decode((string)$mJobRow['payload'],true)?:[]):[];
    $mCid=(int)($mPl['campaign']??0);
    nlcheck('cron-queues-morning-draft',$mJob>0&&is_array($mJobRow)&&($mJobRow['kind']??'')==='newsletter'&&($mJobRow['target']??'')==='rome:it'&&$mCid>0&&($mJobRow['status']??'')==='queued',is_array($mJobRow)?json_encode([$mJobRow['kind'],$mJobRow['target'],$mJobRow['status'],$mCid]):'no job');
    $mDraft=$mCid>0?bd_nl_campaign($mCid):null;
    nlcheck('cron-morning-draft-body',is_array($mDraft)&&str_contains((string)($mDraft['body']??''),'Today on the desk')&&str_contains((string)($mDraft['body']??''),$probeTitle),substr((string)($mDraft['body']??''),0,100));

    // The editor (a person or Hermes) edits subject and body through the one save path before sending.
    $editSub='Morning edit '.$stamp;
    $editBody='<h2>Edited morning headline</h2><p>Edited morning body with <strong>bold</strong> and an image <img src="https://example.invalid/m.jpg" alt="m"></p>';
    $editSave=bd_nl_save(['id'=>$mCid,'list_key'=>'rome-it','subject'=>$editSub,'body'=>$editBody]);
    nlcheck('editor-edit-saved',($editSave['ok']??false)===true&&(string)(bd_nl_campaign($mCid)['subject']??'')===$editSub);

    // Tick 2: cron works the queued job and the sender mails the edited campaign.
    $caught=[];
    $cap=function($pre,$atts) use(&$caught,$mEmail){ if(is_array($atts)&&($atts['to']??'')===$mEmail) $caught[]=$atts; return true; };
    add_filter('pre_wp_mail',$cap,10,2);
    bd_cron_run(50);
    remove_filter('pre_wp_mail',$cap,10);
    $mJobAfter=$mJob>0?$wpdb->get_row($wpdb->prepare("SELECT * FROM {$wpdb->prefix}bd_jobs WHERE id=%d",$mJob),ARRAY_A):null;
    nlcheck('cron-sends-morning-mail',count($caught)===1,'mails='.count($caught));
    $mMail=$caught[0]??[];
    nlcheck('cron-mail-uses-editor-subject',($mMail['subject']??'')===$editSub,'got='.(string)($mMail['subject']??''));
    nlcheck('cron-mail-uses-editor-body',str_contains((string)($mMail['message']??''),'Edited morning headline')&&str_contains((string)($mMail['message']??''),'<strong>bold</strong>'),substr((string)($mMail['message']??''),0,140));
    nlcheck('cron-job-done-after-send',is_array($mJobAfter)&&($mJobAfter['status']??'')==='done','status='.(string)($mJobAfter['status']??''));

    // Tick 3, same day: no new Morning mail job and no new mail.
    $jBefore=(int)$wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}bd_jobs WHERE kind='newsletter'");
    $caught=[];
    add_filter('pre_wp_mail',$cap,10,2);
    bd_cron_run(50);
    remove_filter('pre_wp_mail',$cap,10);
    $jAfter=(int)$wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}bd_jobs WHERE kind='newsletter'");
    nlcheck('second-tick-same-day-no-job',$jAfter===$jBefore,'jobs '.$jBefore.'->'.$jAfter);
    nlcheck('second-tick-same-day-no-mail',count($caught)===0,'mails='.count($caught));

    // Cleanup the probe subscriber, draft, job and options.
    if($mJob>0) $wpdb->delete($wpdb->prefix.'bd_jobs',['id'=>$mJob]);
    if($mCid>0){ $wpdb->delete(bd_nl_table(),['id'=>$mCid]); $wpdb->query($wpdb->prepare("DELETE FROM {$wpdb->prefix}bd_jobs WHERE kind='newsletter' AND target='rome:it' AND payload LIKE %s",'%"campaign":'.$mCid.'%')); }
    $wpdb->delete($nlTbl,['email'=>$mEmail]);
    delete_option('bd_nl_morning_enabled'); delete_option('bd_nl_morning_lists');
    foreach(bd_nl_list_keys() as $k){ delete_option('bd_nl_morning_last_'.$k); delete_option('bd_nl_morning_job_'.$k); }
} else { nlcheck('cron-queues-morning-draft',false,'bd_cron_run missing'); }
if(!empty($probe)) wp_delete_post($probe,true);

// Hermes drafts through the one editor path, and is refused without the scope.
$adminId=(int)(get_users(['role'=>'administrator','number'=>1,'fields'=>'ID'])[0]??0);
$hermes=get_user_by('login','hermes.service');
if($hermes&&function_exists('bd_automation_run_ai_command')&&function_exists('bd_guard_set_service_scopes')){
    $prevScopes=get_user_meta((int)$hermes->ID,'bd_service_scopes',true);
    bd_guard_set_service_scopes((int)$hermes->ID,['stories:read','newsletter:draft','distribution:queue'],$adminId);
    // A real Hermes request runs as the Hermes user. Do the same here.
    wp_set_current_user((int)$hermes->ID);
    $hd=bd_automation_run_ai_command('draft-newsletter',(int)$hermes->ID,['list_key'=>'rome-en','subject'=>'Hermes draft '.$stamp,'body'=>'<h2>Hermes</h2><p>Body with <strong>bold</strong> and an image <img src="https://example.invalid/a.jpg" alt="x"></p>']);
    nlcheck('hermes-draft-ok',is_array($hd)&&($hd['ok']??false)===true&&($hd['status']??'')==='draft',is_wp_error($hd)?$hd->get_error_code():json_encode($hd));
    $hrow=is_array($hd)?bd_nl_campaign((int)($hd['id']??0)):null;
    nlcheck('hermes-draft-saved-body',is_array($hrow)&&str_contains((string)($hrow['body']??''),'<strong>bold</strong>')&&str_contains((string)($hrow['body']??''),'<img'),substr((string)($hrow['body']??''),0,100));
    delete_option('bd_nl_morning_enabled');
    $hm=bd_automation_run_ai_command('queue-morning-mail',(int)$hermes->ID,['list_key'=>'rome-it']);
    $res=is_array($hm)?($hm['results']['rome-it']??[]):[];
    nlcheck('hermes-morning-off-respected',is_array($hm)&&($hm['ok']??false)===true&&($res['queued']??true)===false&&($res['reason']??'')==='morning mail is off',is_wp_error($hm)?$hm->get_error_code():json_encode($res));
    $sub=(int)wp_insert_user(['user_login'=>'nlsub.'.$stamp,'user_email'=>'nlsub.'.$stamp.'@example.invalid','user_pass'=>wp_generate_password(24,true,true),'role'=>'subscriber']);
    wp_set_current_user($sub);
    $deny=bd_automation_run_ai_command('draft-newsletter',$sub,['list_key'=>'rome-en','subject'=>'No']);
    nlcheck('non-hermes-draft-denied',is_wp_error($deny)&&$deny->get_error_code()==='bd_denied');
    require_once ABSPATH.'wp-admin/includes/user.php'; wp_delete_user($sub);
    wp_set_current_user((int)$hermes->ID);
    bd_guard_set_service_scopes((int)$hermes->ID,['stories:read','stories:create'],$adminId);
    $deny2=bd_automation_run_ai_command('draft-newsletter',(int)$hermes->ID,['list_key'=>'rome-en','subject'=>'No']);
    nlcheck('hermes-draft-needs-scope',is_wp_error($deny2)&&$deny2->get_error_code()==='bd_denied');
    wp_set_current_user(0);
    if(is_array($prevScopes)) bd_guard_set_service_scopes((int)$hermes->ID,$prevScopes,$adminId); else delete_user_meta((int)$hermes->ID,'bd_service_scopes');
} else { nlcheck('hermes-draft-ok',false,'hermes service or automation missing'); }

// REST draft route: admin only.
wp_set_current_user(0);
$anonDraft=rest_do_request(new WP_REST_Request('POST','/blank-desk/v1/newsletter/campaigns'));
nlcheck('rest-draft-refused-anonymous',in_array($anonDraft->get_status(),[401,403],true),'status='.$anonDraft->get_status());
wp_set_current_user($adminId?$adminId:1);
$req=new WP_REST_Request('POST','/blank-desk/v1/newsletter/campaigns');
$req->set_header('content-type','application/json');
$req->set_body(wp_json_encode(['list_key'=>'global','subject'=>'Admin REST draft '.$stamp,'body'=>'<p>REST body</p>']));
$restDraft=rest_do_request($req);
nlcheck('rest-draft-allowed-admin',$restDraft->get_status()===200&&!empty($restDraft->get_data()['ok']),'status='.$restDraft->get_status());

// REST and screen.
wp_set_current_user(1);
ob_start(); bd_nl_admin(); $html=(string)ob_get_clean();
nlcheck('screen-renders',str_contains($html,'Newsletter campaigns')&&str_contains($html,'Rome, Italian'),'len='.strlen($html));
nlcheck('screen-has-morning-controls',str_contains($html,'Send Morning mail automatically each day'));
nlcheck('screen-escapes',!str_contains($html,'<script>alert(1)'));
wp_set_current_user(0);
$anon=rest_do_request(new WP_REST_Request('GET','/blank-desk/v1/newsletter/lists'));
nlcheck('rest-refused-anonymous',in_array($anon->get_status(),[401,403],true),'status='.$anon->get_status());
wp_set_current_user(1);
$okR=rest_do_request(new WP_REST_Request('GET','/blank-desk/v1/newsletter/lists'));
nlcheck('rest-allowed-admin',$okR->get_status()===200&&isset($okR->get_data()['lists']['rome-it']),'status='.$okR->get_status());

// Clean up the probe rows.
$wpdb->query($wpdb->prepare('DELETE FROM '.bd_nl_table().' WHERE subject LIKE %s','%'.$stamp.'%'));
$wpdb->query($wpdb->prepare('DELETE FROM '.bd_nl_table().' WHERE subject LIKE %s','Hermes draft '.$stamp.'%'));
if($cid>0) $wpdb->delete(bd_nl_table(),['id'=>$cid]);
if(!empty($hrow['id'])) $wpdb->delete(bd_nl_table(),['id'=>(int)$hrow['id']]);
if(isset($restDraft)&&is_array($restDraft->get_data())&&!empty($restDraft->get_data()['id'])) $wpdb->delete(bd_nl_table(),['id'=>(int)$restDraft->get_data()['id']]);
$wpdb->query($wpdb->prepare("DELETE FROM {$wpdb->prefix}bd_audit WHERE target LIKE %s",'newsletter:%'));
$wpdb->delete($wpdb->prefix.'bd_newsletter',['email'=>$email]);

echo "\n".$GLOBALS['n_ok'].' passed, '.$GLOBALS['n_fail']." failed\n";
if($GLOBALS['n_fail']>0) exit(1);
