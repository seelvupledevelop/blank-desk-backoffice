<?php
/** Live checks for the market-refresh Hermes command. */
defined('ABSPATH')||exit;
$GLOBALS['mk_ok']=0; $GLOBALS['mk_fail']=0;
function mkcheck(string $n,bool $c,string $d=''): void { $GLOBALS[$c?'mk_ok':'mk_fail']++; echo ($c?'PASS':'FAIL').' '.$n.($d!==''?' - '.$d:'')."\n"; }
global $wpdb;
$admin=(int)(get_users(['role'=>'administrator','number'=>1,'fields'=>'ID'])[0]??0);
wp_set_current_user($admin);
$oldRefresh=get_option('change_market_last_refresh',null);
set_transient('change_market_cmd_probe',['v'=>1],300);
$dry=bd_automation_run_ai_command('market-refresh',$admin,['dry_run'=>true]);
mkcheck('market-refresh-dry-run',!is_wp_error($dry)&&($dry['dry_run']??false)===true&&get_transient('change_market_cmd_probe')!==false,is_wp_error($dry)?$dry->get_error_code():json_encode($dry));
$run=bd_automation_run_ai_command('market-refresh',$admin);
mkcheck('market-refresh-runs',!is_wp_error($run)&&($run['ok']??false)===true&&is_int($run['cleared']??null)&&get_transient('change_market_cmd_probe')===false,is_wp_error($run)?$run->get_error_code():json_encode($run));
mkcheck('market-refresh-stamps-time',(int)get_option('change_market_last_refresh',0)>0);
$audit=(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}bd_audit WHERE target=%s AND outcome='ok'",'command:market-refresh'));
mkcheck('market-refresh-audited',$audit>0,'rows='.$audit);
delete_transient('change_market_cmd_probe');
if($oldRefresh===null) delete_option('change_market_last_refresh'); else update_option('change_market_last_refresh',$oldRefresh,false);
echo "\n".(int)$GLOBALS['mk_ok'].' passed, '.(int)$GLOBALS['mk_fail']." failed\n";
exit($GLOBALS['mk_fail']?1:0);
