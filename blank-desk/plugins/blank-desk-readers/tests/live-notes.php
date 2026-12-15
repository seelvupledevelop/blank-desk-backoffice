<?php
defined('ABSPATH')||exit;
$GLOBALS['nt_ok']=0;$GLOBALS['nt_fail']=0;
function ntcheck(string $n,bool $c,string $d=''):void{$GLOBALS[$c?'nt_ok':'nt_fail']++;echo ($c?'PASS':'FAIL').' '.$n.($d!==''?' - '.$d:'')."\n";}

$stamp=(string)time();
$u=(int)wp_insert_user(['user_login'=>'nt.'.$stamp,'user_pass'=>wp_generate_password(20),'user_email'=>'nt.'.$stamp.'@example.invalid','role'=>'subscriber']);
$story=(int)wp_insert_post(['post_type'=>'bd_story','post_title'=>'N '.$stamp,'post_name'=>'n-'.$stamp,'post_status'=>'publish','post_content'=>'']);
$r=bd_reader_note_add($u,$story,'my note','highlighted text');
ntcheck('add-ok',!empty($r['ok']),json_encode($r));
$notes=bd_reader_notes($u,$story);
ntcheck('note-stored',count($notes)===1);
ntcheck('empty-fails',isset(bd_reader_note_add($u,$story,'')['error']));
ntcheck('bad-input',isset(bd_reader_note_add(0,$story,'x')['error']));

require_once ABSPATH.'wp-admin/includes/user.php';
wp_delete_user($u);wp_delete_post($story,true);
echo "\n".$GLOBALS['nt_ok']." passed, ".$GLOBALS['nt_fail']." failed\n";
exit($GLOBALS['nt_fail']?1:0);