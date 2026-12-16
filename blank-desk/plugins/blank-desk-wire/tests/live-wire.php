<?php
/** Live checks for the wire-refresh Hermes command. */
defined('ABSPATH')||exit;
$GLOBALS['wr_ok']=0; $GLOBALS['wr_fail']=0;
function wrcheck(string $n,bool $c,string $d=''): void { $GLOBALS[$c?'wr_ok':'wr_fail']++; echo ($c?'PASS':'FAIL').' '.$n.($d!==''?' - '.$d:'')."\n"; }
global $wpdb;
$admin=(int)(get_users(['role'=>'administrator','number'=>1,'fields'=>'ID'])[0]??0);
wp_set_current_user($admin);
$oldRates=get_transient('change_rates');
$oldRefresh=get_option('change_wire_last_refresh',null);
set_transient('change_rates',['EUR'=>400],300);
set_transient('change_weather_cmdprobe',['c'=>20],300);
$dry=bd_automation_run_ai_command('wire-refresh',$admin,['dry_run'=>true]);
wrcheck('wire-refresh-dry-run',!is_wp_error($dry)&&($dry['dry_run']??false)===true&&get_transient('change_rates')!==false&&get_transient('change_weather_cmdprobe')!==false,is_wp_error($dry)?$dry->get_error_code():json_encode($dry));
$run=bd_automation_run_ai_command('wire-refresh',$admin);
wrcheck('wire-refresh-runs',!is_wp_error($run)&&($run['ok']??false)===true&&is_int($run['cleared']??null)&&get_transient('change_rates')===false&&get_transient('change_weather_cmdprobe')===false,is_wp_error($run)?$run->get_error_code():json_encode($run));
wrcheck('wire-refresh-stamps-time',(int)get_option('change_wire_last_refresh',0)>0);
$audit=(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}bd_audit WHERE target=%s AND outcome='ok'",'command:wire-refresh'));
wrcheck('wire-refresh-audited',$audit>0,'rows='.$audit);
delete_transient('change_weather_cmdprobe');
if(is_array($oldRates)) set_transient('change_rates',$oldRates,300); else delete_transient('change_rates');
if($oldRefresh===null) delete_option('change_wire_last_refresh'); else update_option('change_wire_last_refresh',$oldRefresh,false);
echo "\n".(int)$GLOBALS['wr_ok'].' passed, '.(int)$GLOBALS['wr_fail']." failed\n";
exit($GLOBALS['wr_fail']?1:0);
