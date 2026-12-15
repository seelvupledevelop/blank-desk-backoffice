<?php
defined('ABSPATH')||exit;
$GLOBALS['vr_ok']=0;$GLOBALS['vr_fail']=0;
function vrcheck(string $n,bool $c,string $d=''):void{$GLOBALS[$c?'vr_ok':'vr_fail']++;echo ($c?'PASS':'FAIL').' '.$n.($d!==''?' - '.$d:'')."\n";}

$stamp=(string)time();
$story=(int)wp_insert_post(['post_type'=>'bd_story','post_title'=>'Ver '.$stamp,'post_name'=>'ver-'.$stamp,'post_status'=>'publish','post_content'=>'']);
bd_story_revision_add($story,'initial');
$revs=bd_story_revisions($story);
vrcheck('revision-added',count($revs)===1);
vrcheck('revision-has-at',isset($revs[0]['at']));

wp_delete_post($story,true);
echo "\n".$GLOBALS['vr_ok']." passed, ".$GLOBALS['vr_fail']." failed\n";
exit($GLOBALS['vr_fail']?1:0);