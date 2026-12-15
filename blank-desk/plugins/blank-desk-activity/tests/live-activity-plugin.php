<?php
/**
 * Live checks for blank-desk-activity (BD-701).
 * Run: wp eval-file wp-content/plugins/blank-desk-activity/tests/live-activity-plugin.php --allow-root
 */
defined('ABSPATH')||exit;
$GLOBALS['a_ok']=0; $GLOBALS['a_fail']=0;
function acheck(string $name,bool $cond,string $detail=''): void { $GLOBALS[$cond?'a_ok':'a_fail']++; echo ($cond?'PASS':'FAIL').' '.$name.($detail!==''?' - '.$detail:'')."\n"; }
global $wpdb;
$t=bd_activity_table();
$stamp=(string)time();

acheck('table-exists',(bool)$wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s',$t)),$t);
$cols=array_map('strval',(array)$wpdb->get_col("SHOW COLUMNS FROM $t"));
acheck('columns',!array_diff(['user_id','event','target','description','desk','context','ip','created_at'],$cols),implode(',',$cols));

// One write returns its id, and the action is normalised.
$id=bd_activity_record(['event'=>'Story.Saved!!','target'=>77,'description'=>'probe '.$stamp,'desk'=>'rome','context'=>'probe']);
acheck('record-returns-id',$id>0,'id='.$id);
$row=$wpdb->get_row($wpdb->prepare("SELECT * FROM $t WHERE id=%d",$id),ARRAY_A)?:[];
acheck('action-sanitised',($row['event']??'')==='storysaved',(string)($row['event']??''));
acheck('target-and-desk-kept',($row['target']??'')==='77'&&($row['desk']??'')==='rome',json_encode([$row['target']??'',($row['desk']??'')]));
$ts=strtotime((string)($row['created_at']??'').' UTC');
acheck('time-is-utc',is_int($ts)&&abs($ts-time())<120,(string)($row['created_at']??''));

// A caller cannot store a password or an unknown field.
$id2=bd_activity_record(['event'=>'probe_'.$stamp,'user_pass'=>'hunter2-probe','body'=>'<script>x</script>','description'=>'<script>alert(1)</script>']);
$row2=$wpdb->get_row($wpdb->prepare("SELECT * FROM $t WHERE id=%d",$id2),ARRAY_A)?:[];
acheck('unknown-key-dropped',!array_key_exists('user_pass',$row2)&&!str_contains(wp_json_encode($row2),'hunter2'),wp_json_encode(array_keys($row2)));
acheck('description-has-no-tags',!str_contains((string)($row2['description']??''),'<'),(string)($row2['description']??''));
$wide=bd_activity_record(['event'=>'probe_'.$stamp,'description'=>str_repeat('y',400)]);
$wrow=$wpdb->get_row($wpdb->prepare("SELECT description FROM $t WHERE id=%d",$wide),ARRAY_A)?:[];
acheck('description-capped',mb_strlen((string)($wrow['description']??''))<=255,'len='.mb_strlen((string)($wrow['description']??'')));

$recent=bd_activity_recent(5);
acheck('recent-newest-first',count($recent)>0&&(int)$recent[0]['id']>=(int)$recent[count($recent)-1]['id'],'rows='.count($recent));

// The old readers API still works on the same table.
bd_activity_log('act_probe',0,'compat-'.$stamp);
$compat=(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $t WHERE event=%s AND context=%s",'act_probe','compat-'.$stamp));
acheck('compat-log-writes-same-table',$compat===1,'rows='.$compat);

// The screen escapes a hostile description.
$wpdb->update($t,['description'=>'<script>alert(2)</script>'],['id'=>$id2]);
$admin=(int)$wpdb->get_var("SELECT ID FROM {$wpdb->users} WHERE user_login='admin' LIMIT 1");
wp_set_current_user($admin>0?$admin:1);
ob_start(); bd_activity_admin(); $html=(string)ob_get_clean();
acheck('screen-escapes',str_contains($html,'&lt;script&gt;')&&!str_contains($html,'<script>alert(2)'),'len='.strlen($html));

// REST: refused without the capability, allowed with it.
wp_set_current_user(0);
$anon=rest_do_request(new WP_REST_Request('GET','/blank-desk/v1/activity'));
acheck('rest-refused-anonymous',in_array($anon->get_status(),[401,403],true),'status='.$anon->get_status());
wp_set_current_user($admin>0?$admin:1);
$okR=rest_do_request(new WP_REST_Request('GET','/blank-desk/v1/activity'));
acheck('rest-allowed-admin',$okR->get_status()===200&&is_array($okR->get_data()['rows']??null),'status='.$okR->get_status());

// Retention removes an old row and keeps a new one.
$old=bd_activity_record(['event'=>'probe_old','description'=>'old']);
$wpdb->update($t,['created_at'=>gmdate('Y-m-d H:i:s',time()-400*86400)],['id'=>$old]);
$gone=bd_activity_purge(180);
acheck('purge-removes-old',(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $t WHERE id=%d",$old))===0,'removed='.$gone);
acheck('purge-keeps-new',(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $t WHERE id=%d",$id))===1);

// No audit row is written by this plugin: recording an activity event leaves bd_audit unchanged.
$auditBefore=(int)$wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}bd_audit");
$actProbe=bd_activity_record(['event'=>'act_probe','description'=>'no audit']);
$before=(int)$wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}bd_audit");
acheck('no-double-audit-write',$actProbe>0&&$before===$auditBefore,'audit='.$before);

// Internal operational option writes stay out of the activity log; real settings save still logs one row.
$internalOption='bd_statdesk_last_purge';
$internalOld=get_option($internalOption,'__missing__');
if($internalOld==='__missing__') update_option($internalOption,'seed-'.$stamp,false);
$beforeInternal=(int)$wpdb->get_var("SELECT COUNT(*) FROM $t");
update_option($internalOption,'probe-'.$stamp,false);
$internalDelta=(int)$wpdb->get_var("SELECT COUNT(*) FROM $t")-$beforeInternal;
if($internalOld==='__missing__') delete_option($internalOption); else update_option($internalOption,$internalOld,false);
acheck('internal-option-no-activity',$internalDelta===0,'delta='.$internalDelta);
$settingOption='bd_retention';
$settingOld=get_option($settingOption,'__missing__');
$baseRet=['audit_days'=>180,'jobs_days'=>30,'newsletter_unconfirmed_days'=>7,'privacy_requests_days'=>30,'inactive_anonymize_days'=>0];
if($settingOld==='__missing__') update_option($settingOption,$baseRet,false);
$nextRet=array_merge(is_array($settingOld)?$settingOld:$baseRet,['audit_days'=>((int)($settingOld['audit_days']??180)===181?182:181)]);
$beforeSetting=(int)$wpdb->get_var("SELECT COUNT(*) FROM $t");
update_option($settingOption,$nextRet,false);
$settingDelta=(int)$wpdb->get_var("SELECT COUNT(*) FROM $t")-$beforeSetting;
$settingRow=$wpdb->get_row($wpdb->prepare("SELECT * FROM $t WHERE event=%s AND target=%s ORDER BY id DESC LIMIT 1",'settings_saved',$settingOption),ARRAY_A)?:[];
if($settingOld==='__missing__') delete_option($settingOption); else update_option($settingOption,$settingOld,false);
acheck('setting-option-logs-one-row',$settingDelta===1&&($settingRow['context']??'')==='settings'&&str_contains((string)($settingRow['description']??''),'setting saved: '.$settingOption),'delta='.$settingDelta);

$wpdb->query($wpdb->prepare("DELETE FROM $t WHERE event LIKE %s OR event IN ('act_probe','probe_old','storysaved','ai_command','settings_saved','story_submitted','probe_export')",'probe\_%'));
echo "\n".$GLOBALS['a_ok'].' passed, '.$GLOBALS['a_fail']." failed\n";
if($GLOBALS['a_fail']>0) exit(1);
