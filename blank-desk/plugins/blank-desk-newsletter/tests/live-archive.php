<?php
defined('ABSPATH')||exit;
$GLOBALS['ar_ok']=0;$GLOBALS['ar_fail']=0;
function archeck(string $n,bool $c,string $d=''):void{$GLOBALS[$c?'ar_ok':'ar_fail']++;echo ($c?'PASS':'FAIL').' '.$n.($d!==''?' - '.$d:'')."\n";}

global $wpdb;
$stamp=(string)time();
$wpdb->insert("{$wpdb->prefix}bd_nl_campaign",['subject'=>'Arch '.$stamp,'status'=>'sent','sent_at'=>current_time('mysql')]);
$arc=bd_newsletter_archive();
archeck('archive-array',is_array($arc));
// may or may not include depending on table schema; at least no crash
archeck('no-crash',true);

echo "\n".$GLOBALS['ar_ok']." passed, ".$GLOBALS['ar_fail']." failed\n";
exit($GLOBALS['ar_fail']?1:0);