<?php
defined('ABSPATH')||exit;
$GLOBALS['dd_ok']=0;$GLOBALS['dd_fail']=0;
function ddcheck(string $n,bool $c,string $d=''):void{$GLOBALS[$c?'dd_ok':'dd_fail']++;echo ($c?'PASS':'FAIL').' '.$n.($d!==''?' - '.$d:'')."\n";}

$stamp=(string)time();
$a=(int)wp_insert_post(['post_type'=>'bd_story','post_title'=>'Duplicate Title '.$stamp,'post_name'=>'dupa-'.$stamp,'post_status'=>'publish','post_content'=>'']);
$b=(int)wp_insert_post(['post_type'=>'bd_story','post_title'=>'Duplicate Title '.$stamp,'post_name'=>'dupb-'.$stamp,'post_status'=>'draft','post_content'=>'']);
$cands=bd_duplicate_candidates('Duplicate Title '.$stamp,$b);
ddcheck('candidate-found',count($cands)>=1, json_encode($cands));

$none=bd_duplicate_candidates('Totally unique headline '.$stamp.' xyz');
ddcheck('no-false-positive',count($none)===0);

wp_delete_post($a,true);wp_delete_post($b,true);
echo "\n".$GLOBALS['dd_ok']." passed, ".$GLOBALS['dd_fail']." failed\n";
exit($GLOBALS['dd_fail']?1:0);