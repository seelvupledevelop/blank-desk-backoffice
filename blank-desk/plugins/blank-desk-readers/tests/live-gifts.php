<?php
defined('ABSPATH')||exit;
$GLOBALS['gf_ok']=0;$GLOBALS['gf_fail']=0;
function gfcheck(string $n,bool $c,string $d=''):void{$GLOBALS[$c?'gf_ok':'gf_fail']++;echo ($c?'PASS':'FAIL').' '.$n.($d!==''?' - '.$d:'')."\n";}

$stamp=(string)time();
$buyer=(int)wp_insert_user(['user_login'=>'gfbuyer.'.$stamp,'user_pass'=>wp_generate_password(20),'user_email'=>'gfbuyer.'.$stamp.'@example.invalid','role'=>'subscriber']);
$recipient=(int)wp_insert_user(['user_login'=>'gfrecip.'.$stamp,'user_pass'=>wp_generate_password(20),'user_email'=>'gfrecip.'.$stamp.'@example.invalid','role'=>'subscriber']);
update_user_meta($buyer,'bd_plan','digital');update_user_meta($buyer,'bd_subscription_status','active');

$r=bd_gift_create($buyer,'digital','gfrecip.'.$stamp.'@example.invalid','Happy reading');
gfcheck('create-ok',!empty($r['ok'])&&isset($r['code']),json_encode($r));
$code=(string)$r['code'];
$g=bd_gift_lookup($code);
gfcheck('lookup',is_array($g)&&($g['status']??'')==='pending');
gfcheck('buyer-list',isset(bd_gift_list_for_buyer($buyer)[$code]));

$rr=bd_gift_redeem($code,$recipient);
gfcheck('redeem-ok',!empty($rr['ok'])&&($rr['plan']??'')==='digital',json_encode($rr));
gfcheck('recipient-paid',(string)get_user_meta($recipient,'bd_plan',true)==='digital'&&(string)get_user_meta($recipient,'bd_subscription_status',true)==='active');
gfcheck('manual-access-set',(string)get_user_meta($recipient,'bd_manual_access',true)==='1');
$g2=bd_gift_lookup($code);
gfcheck('status-redeemed',($g2['status']??'')==='redeemed');

// double redeem fails
$rr2=bd_gift_redeem($code,$recipient);
gfcheck('double-redeem-fails',isset($rr2['error']),json_encode($rr2));

// bad code
$rb=bd_gift_redeem('NOPE-'.$stamp,$recipient);
gfcheck('bad-code-fails',isset($rb['error']));

require_once ABSPATH.'wp-admin/includes/user.php';
wp_delete_user($buyer);wp_delete_user($recipient);
echo "\n".$GLOBALS['gf_ok']." passed, ".$GLOBALS['gf_fail']." failed\n";
exit($GLOBALS['gf_fail']?1:0);