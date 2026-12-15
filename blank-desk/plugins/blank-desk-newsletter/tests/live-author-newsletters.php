<?php
defined('ABSPATH')||exit;
$GLOBALS['an_ok']=0;$GLOBALS['an_fail']=0;
function ancheck(string $n,bool $c,string $d=''):void{$GLOBALS[$c?'an_ok':'an_fail']++;echo ($c?'PASS':'FAIL').' '.$n.($d!==''?' - '.$d:'')."\n";}

$stamp=(string)time();
$u=(int)wp_insert_user(['user_login'=>'an.'.$stamp,'user_pass'=>wp_generate_password(20),'user_email'=>'an.'.$stamp.'@example.invalid','role'=>'author']);
$r=bd_author_newsletter_create($u,'Weekly '.$stamp,'body');
ancheck('create-ok',!empty($r['ok']),json_encode($r));
$id=(int)$r['id'];
$list=bd_author_newsletter_list($u);
ancheck('list-has',count($list)===1);
ancheck('bad-author',isset(bd_author_newsletter_create(0,'x','y')['error']));

require_once ABSPATH.'wp-admin/includes/user.php';
wp_delete_user($u);
echo "\n".$GLOBALS['an_ok']." passed, ".$GLOBALS['an_fail']." failed\n";
exit($GLOBALS['an_fail']?1:0);