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

// REST and screen.
wp_set_current_user(1);
ob_start(); bd_nl_admin(); $html=(string)ob_get_clean();
nlcheck('screen-renders',str_contains($html,'Newsletter campaigns')&&str_contains($html,'Rome, Italian'),'len='.strlen($html));
nlcheck('screen-escapes',!str_contains($html,'<script>alert(1)'));
wp_set_current_user(0);
$anon=rest_do_request(new WP_REST_Request('GET','/blank-desk/v1/newsletter/lists'));
nlcheck('rest-refused-anonymous',in_array($anon->get_status(),[401,403],true),'status='.$anon->get_status());
wp_set_current_user(1);
$okR=rest_do_request(new WP_REST_Request('GET','/blank-desk/v1/newsletter/lists'));
nlcheck('rest-allowed-admin',$okR->get_status()===200&&isset($okR->get_data()['lists']['rome-it']),'status='.$okR->get_status());

// Clean up the probe rows.
$wpdb->query($wpdb->prepare('DELETE FROM '.bd_nl_table().' WHERE subject LIKE %s','%'.$stamp.'%'));
if($cid>0) $wpdb->delete(bd_nl_table(),['id'=>$cid]);
$wpdb->delete($wpdb->prefix.'bd_newsletter',['email'=>$email]);

echo "\n".$GLOBALS['n_ok'].' passed, '.$GLOBALS['n_fail']." failed\n";
if($GLOBALS['n_fail']>0) exit(1);
