<?php
defined('ABSPATH')||exit;
$GLOBALS['pp_ok']=0;$GLOBALS['pp_fail']=0;
function ppcheck(string $n,bool $c,string $d=''):void{$GLOBALS[$c?'pp_ok':'pp_fail']++;echo ($c?'PASS':'FAIL').' '.$n.($d!==''?' - '.$d:'')."\n";}

$stamp=(string)time();
$u=(int)wp_insert_user(['user_login'=>'pp.'.$stamp,'user_pass'=>wp_generate_password(20),'user_email'=>'pp.'.$stamp.'@example.invalid','role'=>'subscriber']);
$r=bd_push_prefs_set($u,['economy','sports']);
ppcheck('set-ok',!empty($r['ok']),json_encode($r));
ppcheck('opted-in',bd_push_opted_in($u,'economy')===true);
ppcheck('not-opted',bd_push_opted_in($u,'culture')===false);
ppcheck('bad-user',isset(bd_push_prefs_set(0,['x'])['error']));

require_once ABSPATH.'wp-admin/includes/user.php';
wp_delete_user($u);
echo "\n".$GLOBALS['pp_ok']." passed, ".$GLOBALS['pp_fail']." failed\n";
exit($GLOBALS['pp_fail']?1:0);