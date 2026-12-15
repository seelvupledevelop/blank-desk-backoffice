<?php
defined('ABSPATH')||exit;
$GLOBALS['rf2_ok']=0;$GLOBALS['rf2_fail']=0;
function rf2check(string $n,bool $c,string $d=''):void{$GLOBALS[$c?'rf2_ok':'rf2_fail']++;echo ($c?'PASS':'FAIL').' '.$n.($d!==''?' - '.$d:'')."\n";}

$stamp=(string)time();
$inviter=(int)wp_insert_user(['user_login'=>'refinv.'.$stamp,'user_pass'=>wp_generate_password(20),'user_email'=>'refinv.'.$stamp.'@example.invalid','role'=>'subscriber']);
$invitee=(int)wp_insert_user(['user_login'=>'refive.'.$stamp,'user_pass'=>wp_generate_password(20),'user_email'=>'refive.'.$stamp.'@example.invalid','role'=>'subscriber']);

$code=bd_referral_code($inviter);
rf2check('code-created',$code!=='');
$link=bd_referral_link($inviter);
rf2check('link-has-code',str_contains($link,'bd_ref='));

$inv=bd_referral_by_code($code);
rf2check('lookup-inviter',$inv===$inviter);

$r=bd_referral_redeem($code,$invitee);
rf2check('redeem-ok',!empty($r['ok']),json_encode($r));
rf2check('invitee-referred',(int)get_user_meta($invitee,'bd_referred_by',true)===$inviter);
rf2check('inviter-count',bd_referral_stats($inviter)['count']===1);
rf2check('inviter-credit',(int)get_user_meta($inviter,'bd_referral_credit_days',true)>=30);
rf2check('invitee-credit',(int)get_user_meta($invitee,'bd_referral_credit_days',true)>=30);
rf2check('reward-in-result',!empty($r['reward_days']));
rf2check('inviter-access-until',get_user_meta($inviter,'bd_access_until',true)!=='');
rf2check('invitee-access-until',get_user_meta($invitee,'bd_access_until',true)!=='');
rf2check('inviter-is-paid',function_exists('bd_is_paid')&&bd_is_paid($inviter));
rf2check('invitee-is-paid',function_exists('bd_is_paid')&&bd_is_paid($invitee));
$inv_until=(int)strtotime((string)get_user_meta($inviter,'bd_access_until',true));
rf2check('inviter-until-29d',$inv_until>=time()+29*86400);
$ive_until=(int)strtotime((string)get_user_meta($invitee,'bd_access_until',true));
rf2check('invitee-until-29d',$ive_until>=time()+29*86400);
// expiry job revokes after credit period
update_user_meta($invitee,'bd_access_until',gmdate('Y-m-d H:i:s',time()-86400));
if(function_exists('bd_manual_entitlements_expire')) bd_manual_entitlements_expire();
rf2check('invitee-expired-after',!bd_is_paid($invitee));

// self referral fails
rf2check('self-fail',isset(bd_referral_redeem($code,$inviter)['error']));
// double redeem fails
rf2check('double-fail',isset(bd_referral_redeem($code,$invitee)['error']));
// bad code fails
rf2check('bad-code',isset(bd_referral_redeem('NOPE',$invitee)['error']));

require_once ABSPATH.'wp-admin/includes/user.php';
wp_delete_user($inviter);wp_delete_user($invitee);
echo "\n".$GLOBALS['rf2_ok']." passed, ".$GLOBALS['rf2_fail']." failed\n";
exit($GLOBALS['rf2_fail']?1:0);