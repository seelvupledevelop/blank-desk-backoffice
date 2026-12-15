<?php
defined('ABSPATH')||exit;
$GLOBALS['ml_ok']=0;$GLOBALS['ml_fail']=0;
function mlcheck(string $n,bool $c,string $d=''):void{$GLOBALS[$c?'ml_ok':'ml_fail']++;echo ($c?'PASS':'FAIL').' '.$n.($d!==''?' - '.$d:'')."\n";}

$stamp=(string)time();
$u=(int)wp_insert_user(['user_login'=>'ml.'.$stamp,'user_pass'=>wp_generate_password(20),'user_email'=>'ml.'.$stamp.'@example.invalid','role'=>'subscriber']);
$r=bd_magic_link_issue('ml.'.$stamp.'@example.invalid');
mlcheck('issue-ok',!empty($r['ok'])&&isset($r['token']),json_encode($r));
$token=(string)$r['token'];

$rv=bd_magic_link_verify($token);
mlcheck('verify-ok',!empty($rv['ok'])&&($rv['user_id']??0)===$u,json_encode($rv));
mlcheck('used-now',isset(bd_magic_link_verify($token)['error']));

// bad token
mlcheck('bad-token',isset(bd_magic_link_verify('nope')['error']));
// expired
$hash=hash('sha256','exp');
$rows=get_option('bd_magic_links',[])?:[];$rows[$hash]=['user_id'=>$u,'email'=>'x','expires'=>time()-1,'used'=>false];update_option('bd_magic_links',$rows,false);
mlcheck('expired',isset(bd_magic_link_verify('exp')['error']));

// nonexistent user
mlcheck('issue-nouser',isset(bd_magic_link_issue('nope.'.$stamp.'@example.invalid')['error']));

require_once ABSPATH.'wp-admin/includes/user.php';
wp_delete_user($u);
echo "\n".$GLOBALS['ml_ok']." passed, ".$GLOBALS['ml_fail']." failed\n";
exit($GLOBALS['ml_fail']?1:0);