<?php
/**
 * Live checks for the cancel-job and retry-job Hermes commands.
 * Run: wp eval-file wp-content/plugins/blank-desk-scheduler/tests/live-scheduler.php --allow-root
 */
defined('ABSPATH')||exit;
$GLOBALS['sc_ok']=0; $GLOBALS['sc_fail']=0;
function sccheck(string $name,bool $cond,string $detail=''): void {
    $GLOBALS[$cond?'sc_ok':'sc_fail']++;
    echo ($cond?'PASS':'FAIL').' '.$name.($detail!==''?' - '.$detail:'')."\n";
}
global $wpdb;
$table=bd_sched_table();
$adminId=(int)(get_users(['role'=>'administrator','number'=>1,'fields'=>'ID'])[0]??0);
$oldUser=(int)get_current_user_id();
wp_set_current_user($adminId);
$key='jstest:cmd:'.time();
$item=bd_sched_enqueue('notification',['message'=>'command test'],['key'=>$key,'actor'=>'user','target'=>'cmdtest']);
$id=(int)($item['id']??0);
$dry=bd_automation_run_ai_command('cancel-job',$adminId,['id'=>$id,'dry_run'=>true]);
$statusDry=(string)$wpdb->get_var($wpdb->prepare("SELECT status FROM $table WHERE id=%d",$id));
sccheck('job-cancel-dry-run', !is_wp_error($dry) && ($dry['dry_run']??false)===true && $statusDry==='queued', is_wp_error($dry)?$dry->get_error_code():$statusDry);
$cancel=bd_automation_run_ai_command('cancel-job',$adminId,['id'=>$id]);
$statusCancelled=(string)$wpdb->get_var($wpdb->prepare("SELECT status FROM $table WHERE id=%d",$id));
sccheck('job-cancel-command', !is_wp_error($cancel) && ($cancel['status']??'')==='cancelled' && $statusCancelled==='cancelled', is_wp_error($cancel)?$cancel->get_error_code():$statusCancelled);
$retry=bd_automation_run_ai_command('retry-job',$adminId,['id'=>$id]);
$statusRetry=(string)$wpdb->get_var($wpdb->prepare("SELECT status FROM $table WHERE id=%d",$id));
sccheck('job-retry-command', !is_wp_error($retry) && ($retry['status']??'')==='queued' && $statusRetry==='queued', is_wp_error($retry)?$retry->get_error_code():$statusRetry);
$auditCancel=(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}bd_audit WHERE target=%s AND outcome='ok'",'command:cancel-job'));
$auditRetry=(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}bd_audit WHERE target=%s AND outcome='ok'",'command:retry-job'));
sccheck('job-commands-audited', $auditCancel>0 && $auditRetry>0, 'cancel '.$auditCancel.' retry '.$auditRetry);
$wpdb->delete($table,['id'=>$id]);
wp_set_current_user($oldUser);
$left=(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $table WHERE item_key=%s",$key));
sccheck('scheduler-test-cleaned-up', $left===0, 'left '.$left);
echo "\n".(int)$GLOBALS['sc_ok'].' passed, '.(int)$GLOBALS['sc_fail']." failed\n";
exit($GLOBALS['sc_fail']?1:0);
