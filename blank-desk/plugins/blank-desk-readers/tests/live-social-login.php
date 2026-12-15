<?php
defined('ABSPATH')||exit;
$GLOBALS['sl_ok']=0;$GLOBALS['sl_fail']=0;
function slcheck(string $n,bool $c,string $d=''):void{$GLOBALS[$c?'sl_ok':'sl_fail']++;echo ($c?'PASS':'FAIL').' '.$n.($d!==''?' - '.$d:'')."\n";}

$stamp=(string)time();
// URL generation
$u=bd_social_login_url('google','http://example.com/ret');
slcheck('url-google',str_contains($u,'accounts.google.com'));
$u2=bd_social_login_url('apple');
slcheck('url-apple',str_contains($u2,'appleid.apple.com'));
slcheck('url-bad',''===bd_social_login_url('twitter'));

// verify with mock profile
add_filter('bd_social_login_profile',function($p,$provider,$code){
    if($code==='goodcode') return ['email'=>'sl.'.$GLOBALS['stamp'].'@example.invalid','name'=>'SL User','id'=>'gid123'];
    return null;
},10,3);
$GLOBALS['stamp']=$stamp;
$r=bd_social_login_verify('google','goodcode');
slcheck('verify-ok',!empty($r['ok'])&&($r['provider']??'')==='google',json_encode($r));
$uid=(int)($r['user_id']??0);
slcheck('provider-meta',(string)get_user_meta($uid,'bd_social_provider',true)==='google');
slcheck('verify-fail',isset(bd_social_login_verify('google','badcode')['error']));

require_once ABSPATH.'wp-admin/includes/user.php';
if($uid>0) wp_delete_user($uid);
echo "\n".$GLOBALS['sl_ok']." passed, ".$GLOBALS['sl_fail']." failed\n";
exit($GLOBALS['sl_fail']?1:0);