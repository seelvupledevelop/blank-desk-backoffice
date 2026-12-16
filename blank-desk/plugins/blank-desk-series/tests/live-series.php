<?php
/** Live checks for the save-series Hermes command. */
defined('ABSPATH')||exit;
$GLOBALS['sr_ok']=0; $GLOBALS['sr_fail']=0;
function srcheck(string $n,bool $c,string $d=''): void { $GLOBALS[$c?'sr_ok':'sr_fail']++; echo ($c?'PASS':'FAIL').' '.$n.($d!==''?' - '.$d:'')."\n"; }
global $wpdb;
$admin=(int)(get_users(['role'=>'administrator','number'=>1,'fields'=>'ID'])[0]??0);
wp_set_current_user($admin);
if(!taxonomy_exists(\ChangeSeries\TAX)) \ChangeSeries\register_taxonomy_series();
$stamp=(string)time();
$termId=0;
$dry=bd_automation_run_ai_command('save-series',$admin,['name'=>'Dry Series '.$stamp,'slug'=>'dry-series-'.$stamp,'dry_run'=>true]);
$before=term_exists('dry-series-'.$stamp,\ChangeSeries\TAX);
srcheck('save-series-dry-run',!is_wp_error($dry)&&($dry['dry_run']??false)===true&&$before===null,is_wp_error($dry)?$dry->get_error_code():'exists');
$save=bd_automation_run_ai_command('save-series',$admin,['name'=>'Cmd Series '.$stamp,'slug'=>'cmd-series-'.$stamp,'cover'=>'https://example.invalid/cover.jpg','order'=>7]);
$termId=(int)($save['term_id']??0);
$term=$termId>0?get_term($termId,\ChangeSeries\TAX):null;
srcheck('save-series-creates',!is_wp_error($save)&&$termId>0&&$term instanceof \WP_Term&&(string)get_term_meta($termId,\ChangeSeries\META_ORDER,true)==='7'&&(string)get_term_meta($termId,\ChangeSeries\META_COVER,true)==='https://example.invalid/cover.jpg',is_wp_error($save)?$save->get_error_code():json_encode($save));
$upd=bd_automation_run_ai_command('save-series',$admin,['term_id'=>$termId,'name'=>'Cmd Series Renamed '.$stamp,'order'=>9]);
$term2=$termId>0?get_term($termId,\ChangeSeries\TAX):null;
srcheck('save-series-updates',!is_wp_error($upd)&&$term2 instanceof \WP_Term&&$term2->name==='Cmd Series Renamed '.$stamp&&(string)get_term_meta($termId,\ChangeSeries\META_ORDER,true)==='9',is_wp_error($upd)?$upd->get_error_code():json_encode($upd));
$audit=(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}bd_audit WHERE target=%s AND outcome='ok'",'command:save-series'));
srcheck('save-series-audited',$audit>0,'rows='.$audit);
if($termId>0) wp_delete_term($termId,\ChangeSeries\TAX);
echo "\n".(int)$GLOBALS['sr_ok'].' passed, '.(int)$GLOBALS['sr_fail']." failed\n";
exit($GLOBALS['sr_fail']?1:0);
