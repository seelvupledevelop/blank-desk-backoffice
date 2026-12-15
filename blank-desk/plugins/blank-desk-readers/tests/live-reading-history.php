<?php
defined('ABSPATH')||exit;
$GLOBALS['rh_ok']=0;$GLOBALS['rh_fail']=0;
function rhcheck(string $n,bool $c,string $d=''):void{$GLOBALS[$c?'rh_ok':'rh_fail']++;echo ($c?'PASS':'FAIL').' '.$n.($d!==''?' - '.$d:'')."\n";}

$stamp=(string)time();
$u=(int)wp_insert_user(['user_login'=>'rh.'.$stamp,'user_pass'=>wp_generate_password(20),'user_email'=>'rh.'.$stamp.'@example.invalid','role'=>'subscriber']);
$story=(int)wp_insert_post(['post_type'=>'bd_story','post_title'=>'RH '.$stamp,'post_name'=>'rh-'.$stamp,'post_status'=>'publish','post_content'=>'']);
bd_reading_history_record($u,$story);
bd_reading_history_record($u,$story); // dedup consecutive
$hist=bd_reading_history($u);
rhcheck('recorded',count($hist)===1);
rhcheck('has-story',(int)$hist[0]['story_id']===$story);
rhcheck('empty-for-anon',bd_reading_history(0)===[]);

require_once ABSPATH.'wp-admin/includes/user.php';
wp_delete_user($u);wp_delete_post($story,true);
echo "\n".$GLOBALS['rh_ok']." passed, ".$GLOBALS['rh_fail']." failed\n";
exit($GLOBALS['rh_fail']?1:0);