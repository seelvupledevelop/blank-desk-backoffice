<?php
/** Live checks for the save-blocks-settings Hermes command. */
defined('ABSPATH')||exit;
$GLOBALS['bk_ok']=0; $GLOBALS['bk_fail']=0;
function bkcheck(string $n,bool $c,string $d=''): void { $GLOBALS[$c?'bk_ok':'bk_fail']++; echo ($c?'PASS':'FAIL').' '.$n.($d!==''?' - '.$d:'')."\n"; }
global $wpdb;
$admin=(int)(get_users(['role'=>'administrator','number'=>1,'fields'=>'ID'])[0]??0);
wp_set_current_user($admin);
$oldLook=get_option(\ChangeBlocks\LOOK_OPTION,null);
$oldOff=get_option(\ChangeBlocks\OFF_OPTION,null);
$oldPlace=get_option(\ChangeBlocks\PLACE_OPTION,null);
$dry=bd_automation_run_ai_command('save-blocks-settings',$admin,['look'=>'light','dry_run'=>true]);
bkcheck('blocks-settings-dry-run',!is_wp_error($dry)&&($dry['dry_run']??false)===true,is_wp_error($dry)?$dry->get_error_code():json_encode($dry));
$run=bd_automation_run_ai_command('save-blocks-settings',$admin,['look'=>'dark','off'=>['change/blocks-grid'],'place'=>['tape'=>'market-ticker','where'=>'top']]);
$place=\ChangeBlocks\place_state();
bkcheck('blocks-settings-look',!is_wp_error($run)&&(\ChangeBlocks\default_look()==='dark'),is_wp_error($run)?$run->get_error_code():\ChangeBlocks\default_look());
bkcheck('blocks-settings-off',in_array('change/blocks-grid',\ChangeBlocks\off_blocks(),true),json_encode(\ChangeBlocks\off_blocks()));
bkcheck('blocks-settings-place',($place['top']['tape']??'')==='market-ticker',json_encode($place));
$audit=(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}bd_audit WHERE target=%s AND outcome='ok'",'command:save-blocks-settings'));
bkcheck('blocks-settings-audited',$audit>0,'rows='.$audit);
if($oldLook===null) delete_option(\ChangeBlocks\LOOK_OPTION); else update_option(\ChangeBlocks\LOOK_OPTION,$oldLook);
if($oldOff===null) delete_option(\ChangeBlocks\OFF_OPTION); else update_option(\ChangeBlocks\OFF_OPTION,$oldOff);
if($oldPlace===null) delete_option(\ChangeBlocks\PLACE_OPTION); else update_option(\ChangeBlocks\PLACE_OPTION,$oldPlace);
echo "\n".(int)$GLOBALS['bk_ok'].' passed, '.(int)$GLOBALS['bk_fail']." failed\n";
exit($GLOBALS['bk_fail']?1:0);
