<?php
defined('ABSPATH')||exit;
$GLOBALS['ec_ok']=0;$GLOBALS['ec_fail']=0;
function eccheck(string $n,bool $c,string $d=''):void{$GLOBALS[$c?'ec_ok':'ec_fail']++;echo ($c?'PASS':'FAIL').' '.$n.($d!==''?' - '.$d:'')."\n";}

$stamp=(string)time();
$story=(int)wp_insert_post(['post_type'=>'bd_story','post_title'=>'Cal '.$stamp,'post_name'=>'cal-'.$stamp,'post_status'=>'publish','post_content'=>'']);
$r=bd_editorial_deadline_set($story,'2026-12-20');
eccheck('deadline-set',!empty($r['ok']),json_encode($r));
$cal=bd_editorial_calendar('2026-12-01','2026-12-31');
$found=false;foreach($cal as $c){if((int)$c['ID']===$story)$found=true;}
eccheck('calendar-contains',$found);
eccheck('bad-date',isset(bd_editorial_deadline_set($story,'bad')['error']));

wp_delete_post($story,true);
echo "\n".$GLOBALS['ec_ok']." passed, ".$GLOBALS['ec_fail']." failed\n";
exit($GLOBALS['ec_fail']?1:0);