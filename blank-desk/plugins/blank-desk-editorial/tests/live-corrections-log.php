<?php
defined('ABSPATH')||exit;
$GLOBALS['cl_ok']=0;$GLOBALS['cl_fail']=0;
function clcheck(string $n,bool $c,string $d=''):void{$GLOBALS[$c?'cl_ok':'cl_fail']++;echo ($c?'PASS':'FAIL').' '.$n.($d!==''?' - '.$d:'')."\n";}

$stamp=(string)time();
$story=(int)wp_insert_post(['post_type'=>'bd_story','post_title'=>'Corr '.$stamp,'post_name'=>'corr-'.$stamp,'post_status'=>'publish','post_content'=>'']);
update_post_meta($story,'bd_correction',['note'=>'Fixed a number','at'=>current_time('mysql')]);
$log=bd_corrections_log();
$found=false;
foreach($log as $c){ if((int)$c['story_id']===$story) $found=true; }
clcheck('log-contains', $found);

wp_delete_post($story,true);
echo "\n".$GLOBALS['cl_ok']." passed, ".$GLOBALS['cl_fail']." failed\n";
exit($GLOBALS['cl_fail']?1:0);