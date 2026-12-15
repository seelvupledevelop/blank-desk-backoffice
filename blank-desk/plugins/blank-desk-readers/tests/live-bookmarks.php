<?php
defined('ABSPATH')||exit;
$GLOBALS['bk_ok']=0;$GLOBALS['bk_fail']=0;
function bkcheck(string $n,bool $c,string $d=''):void{$GLOBALS[$c?'bk_ok':'bk_fail']++;echo ($c?'PASS':'FAIL').' '.$n.($d!==''?' - '.$d:'')."\n";}

$stamp=(string)time();
$u=(int)wp_insert_user(['user_login'=>'bk.'.$stamp,'user_pass'=>wp_generate_password(20),'user_email'=>'bk.'.$stamp.'@example.invalid','role'=>'subscriber']);
$r=bd_bookmark_folder_create($u,'Reading list');
bkcheck('folder-created',!empty($r['ok']),json_encode($r));
$story=(int)wp_insert_post(['post_type'=>'bd_story','post_title'=>'B '.$stamp,'post_name'=>'b-'.$stamp,'post_status'=>'publish','post_content'=>'']);
$ar=bd_bookmark_add($u,'Reading list',$story);
bkcheck('bookmark-added',!empty($ar['ok']),json_encode($ar));
bkcheck('duplicate-folder',isset(bd_bookmark_folder_create($u,'Reading list')['error']));
$folders=bd_bookmark_folders($u);
bkcheck('folder-has-story',in_array($story,$folders['Reading list'],true));
bkcheck('no-folder',isset(bd_bookmark_add($u,'Nope',$story)['error']));

require_once ABSPATH.'wp-admin/includes/user.php';
wp_delete_user($u);wp_delete_post($story,true);
echo "\n".$GLOBALS['bk_ok']." passed, ".$GLOBALS['bk_fail']." failed\n";
exit($GLOBALS['bk_fail']?1:0);