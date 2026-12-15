<?php
defined('ABSPATH')||exit;
$GLOBALS['br_ok']=0;$GLOBALS['br_fail']=0;
function brcheck(string $n,bool $c,string $d=''):void{$GLOBALS[$c?'br_ok':'br_fail']++;echo ($c?'PASS':'FAIL').' '.$n.($d!==''?' - '.$d:'')."\n";}

$stamp=(string)time();
$story=(int)wp_insert_post(['post_type'=>'bd_story','post_title'=>'Breaking '.$stamp,'post_name'=>'br-'.$stamp,'post_status'=>'publish','post_content'=>'']);
$r=bd_breaking_banner_set($story,'Big news');
brcheck('set-ok',!empty($r['ok']),json_encode($r));
$b=bd_breaking_banner();
brcheck('banner-has-story',($b['story_id']??0)===$story);
brcheck('banner-text',($b['text']??'')==='Big news');
bd_pinned_story_set($story);
brcheck('pinned',bd_pinned_story()===$story);
bd_breaking_banner_clear();
brcheck('cleared',bd_breaking_banner()===[]);
bd_pinned_story_set(0);
brcheck('unpinned',bd_pinned_story()===0);

wp_delete_post($story,true);
echo "\n".$GLOBALS['br_ok']." passed, ".$GLOBALS['br_fail']." failed\n";
exit($GLOBALS['br_fail']?1:0);