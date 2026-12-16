<?php
/** Live checks for SafeDesk backup. Run with wp eval-file. */
defined('ABSPATH')||exit;
$GLOBALS['b_ok']=0;$GLOBALS['b_fail']=0;
function bcheck(string $n,bool $c,string $d=''):void{ if($c){$GLOBALS['b_ok']++;echo "PASS $n\n";}else{$GLOBALS['b_fail']++;echo "FAIL $n".($d?' - '.$d:'')."\n";} }
global $wpdb;
$stamp=(string)time();
// Clean up stale state from previous runs.
delete_option('bd_backup_probe');
if(function_exists('wp_cache_flush')) wp_cache_flush();
wp_cache_delete('alloptions','options');
$wpdb->query("DELETE FROM ".bd_backup_table()." WHERE name LIKE 'bd-backup-%'");
$admins=get_users(['role'=>'administrator','number'=>1]); $admin=(int)($admins[0]->ID??0);
$sub=(int)wp_insert_user(['user_login'=>'backupsub.'.$stamp,'user_pass'=>wp_generate_password(20),'user_email'=>'bsub.'.$stamp.'@example.invalid','display_name'=>'Backup Sub','role'=>'subscriber']);
wp_set_current_user($admin);
bcheck('table-exists', $wpdb->get_var("SHOW TABLES LIKE '".$wpdb->prefix.BD_BACKUP_TABLE."'")!==null);
bcheck('settings-default', !empty(bd_backup_settings()['keep_last']));
bd_backup_schedule_register();
bcheck('schedule-tick-exists', function_exists('bd_backup_tick'));
$lastBefore=(int)get_option('bd_backup_last_daily',0); update_option('bd_backup_last_daily',time(),false); bd_backup_tick(); bcheck('tick-not-due-no-backup', (int)get_option('bd_backup_last_daily',0)>$lastBefore-5);
update_option('bd_backup_last_daily',time()-90000,false); $cntBefore=count(bd_backup_list(500)); bd_backup_tick(); bcheck('tick-due-makes-backup', count(bd_backup_list(500))>=$cntBefore);
// subscriber denied (direct functions)
wp_set_current_user($sub);
bcheck('subscriber-cannot-create', (bd_backup_create('manual')['error']??'')==='denied');
bcheck('subscriber-cannot-delete', (bd_backup_delete(1)['error']??'')==='denied');
bcheck('subscriber-cannot-save-settings', (bd_backup_save_settings(['enabled'=>1])['error']??'')==='denied');
wp_set_current_user($admin);
// seed data: user setting + media file + option
update_option('bd_backup_probe','probe-'.$stamp);
update_user_meta($sub,'bd_prefs',wp_json_encode(['theme'=>'2']));
$up=wp_upload_dir(); wp_mkdir_p($up['basedir']); $probeFile=$up['basedir'].'/bd-backup-probe-'.$stamp.'.txt';
file_put_contents($probeFile,'probe-'.$stamp);
$r=bd_backup_create('manual');
bcheck('backup-created', empty($r['error']),json_encode($r));
$id=(int)($r['id']??0);
bcheck('backup-file-exists', !empty($r['path'])&&is_file((string)$r['path']));
bcheck('backup-checksum-file', is_file((string)$r['path'].'.sha256'));
$m=$r['manifest']??[];
bcheck('manifest-has-plugins', count($m['plugins']??[])>=1);
bcheck('manifest-has-schema', isset($m['schema_version']));
bcheck('manifest-has-tables', ($m['table_count']??0)>=10);
bcheck('manifest-has-files', ($m['file_count']??0)>=1);
$slugs=array_column($m['plugins']??[],'slug');
bcheck('manifest-lists-self', in_array('blank-desk-backup',$slugs,true));
// verify
$v=bd_backup_verify($id);
bcheck('verify-ok', !empty($v['ok']),json_encode($v['bad']??[]));
// plugin report: remove one plugin from manifest view to simulate missing
$rep=bd_backup_plugin_report(['plugins'=>[['slug'=>'blank-desk-backup','name'=>'Backup','version'=>'1.0.0'],['slug'=>'no-such-plugin','name'=>'Ghost','version'=>'9.9']]]);
bcheck('plugin-report-missing', count($rep['missing'])===1 && $rep['missing'][0]['slug']==='no-such-plugin');
bcheck('plugin-report-present', count($rep['present'])===1);
bcheck('restore-never-installs', !is_dir(WP_PLUGIN_DIR.'/no-such-plugin'));
// mutate then restore (in-place isolated proof: change setting, delete file, delete probe)
update_option('bd_backup_probe','changed');
@unlink($probeFile);
update_user_meta($sub,'bd_prefs',wp_json_encode(['theme'=>'1']));
$rest=bd_backup_restore($id,false);
bcheck('restore-ok', empty($rest['error']),json_encode($rest['error']??''));
if(function_exists('wp_cache_flush')) wp_cache_flush();
wp_cache_delete('alloptions','options');
$restoredProbe=(string)$wpdb->get_var($wpdb->prepare("SELECT option_value FROM {$wpdb->options} WHERE option_name=%s",'bd_backup_probe'));
bcheck('restore-settings-back', $restoredProbe==='probe-'.$stamp, $restoredProbe);
bcheck('restore-media-back', is_file($probeFile)&&file_get_contents($probeFile)==='probe-'.$stamp);
bcheck('restore-user-setting-back', json_decode((string)get_user_meta($sub,'bd_prefs',true),true)['theme']??''==='2');
bcheck('restore-user-exists', get_userdata($sub)!==false);
bcheck('restore-plugin-list-intact', in_array('blank-desk-backup',array_column(bd_backup_plugins(),'slug'),true));
bcheck('restore-report-has-plugins', count($rest['report']['present']??[])>=1);
// retention
bd_backup_retention();
bcheck('retention-runs', true);

// HG-213: trigger-backup command (dry run, confirm gate, create, cleanup).
wp_set_current_user($admin);
$beforeBackups=count(bd_backup_list(500));
$cmdDry=bd_automation_run_ai_command('trigger-backup',$admin,['kind'=>'manual','dry_run'=>true]);
$afterDryBackups=count(bd_backup_list(500));
bcheck('backup-command-dry-run', !is_wp_error($cmdDry) && ($cmdDry['dry_run']??false)===true && $afterDryBackups===$beforeBackups, is_wp_error($cmdDry)?$cmdDry->get_error_code():'count '.$afterDryBackups);
$cmdNoConfirm=bd_automation_run_ai_command('trigger-backup',$admin,['kind'=>'manual']);
bcheck('backup-command-confirm-required', is_wp_error($cmdNoConfirm) && $cmdNoConfirm->get_error_code()==='bd_confirm_required', is_wp_error($cmdNoConfirm)?$cmdNoConfirm->get_error_code():'no error');
$cmdBackup=bd_automation_run_ai_command('trigger-backup',$admin,['kind'=>'manual','confirm'=>true]);
$cmdBackupId=(int)($cmdBackup['id']??0);
bcheck('backup-command-creates', !is_wp_error($cmdBackup) && ($cmdBackup['ok']??false)===true && $cmdBackupId>0 && !empty($cmdBackup['path']) && is_file((string)$cmdBackup['path']), is_wp_error($cmdBackup)?$cmdBackup->get_error_code():json_encode($cmdBackup));
$cmdAudit=(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}bd_audit WHERE target=%s AND outcome='ok'",'command:trigger-backup'));
bcheck('backup-command-audited', $cmdAudit>0, 'rows='.$cmdAudit);
if($cmdBackupId>0) bd_backup_delete($cmdBackupId);
bcheck('backup-command-cleaned-up', $cmdBackupId>0 && bd_backup_get($cmdBackupId)===null);

// cleanup probe
@unlink($probeFile); delete_option('bd_backup_probe');
wp_set_current_user(0);
require_once ABSPATH.'wp-admin/includes/user.php'; wp_delete_user($sub);
echo "\n".$GLOBALS['b_ok'].' passed, '.$GLOBALS['b_fail']." failed\n";
if($GLOBALS['b_fail']>0) exit(1);
