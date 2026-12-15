<?php
defined('ABSPATH')||exit;
$GLOBALS['ob_ok']=0;$GLOBALS['ob_fail']=0;
function obcheck(string $n,bool $c,string $d=''):void{$GLOBALS[$c?'ob_ok':'ob_fail']++;echo ($c?'PASS':'FAIL').' '.$n.($d!==''?' - '.$d:'')."\n";}

$stamp=(string)time();
$u=(int)wp_insert_user(['user_login'=>'ob.'.$stamp,'user_pass'=>wp_generate_password(20),'user_email'=>'ob.'.$stamp.'@example.invalid','role'=>'subscriber']);
obcheck('not-done-before',bd_onboarding_done($u)===false);
$r=bd_onboarding_prefs($u,['economy','sports'],['global']);
obcheck('save-ok',!empty($r['ok']),json_encode($r));
obcheck('done-after',bd_onboarding_done($u)===true);
$g=bd_onboarding_get($u);
obcheck('topics-saved',in_array('economy',$g['topics'],true));
obcheck('desks-saved',in_array('global',$g['desks'],true));
obcheck('bad-user',isset(bd_onboarding_prefs(0,['a'])['error']));

require_once ABSPATH.'wp-admin/includes/user.php';
wp_delete_user($u);
echo "\n".$GLOBALS['ob_ok']." passed, ".$GLOBALS['ob_fail']." failed\n";
exit($GLOBALS['ob_fail']?1:0);