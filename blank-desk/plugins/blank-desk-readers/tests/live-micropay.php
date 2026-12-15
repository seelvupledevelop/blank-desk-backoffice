<?php
defined('ABSPATH')||exit;
$GLOBALS['mp_ok']=0;$GLOBALS['mp_fail']=0;
function mpcheck(string $n,bool $c,string $d=''):void{$GLOBALS[$c?'mp_ok':'mp_fail']++;echo ($c?'PASS':'FAIL').' '.$n.($d!==''?' - '.$d:'')."\n";}

$savedKey=get_option('bd_stripe_secret_key',null);
$stamp=(string)time();
$story=(int)wp_insert_post(['post_type'=>'bd_story','post_title'=>'Micro '.$stamp,'post_name'=>'micro-'.$stamp,'post_status'=>'publish','post_content'=>'']);
update_post_meta($story,'bd_paywall_status','paid');

// mock stripe api post
update_option('bd_stripe_secret_key','sk_test_fake');
add_filter('bd_stripe_api_post',function($via,$path,$params){
    if($path==='payment_links') return ['url'=>'https://buy.stripe.com/test_abc','id'=>'plink_1'];
    return $via;
},10,3);

bd_micropay_set_price(300);
mpcheck('price-set',bd_micropay_price_cents()===300);

$r=bd_micropay_create_link($story);
mpcheck('link-created',!empty($r['ok'])&&str_contains((string)$r['url'],'stripe.com'),json_encode($r));
mpcheck('link-stored',bd_micropay_link_for($story)==='https://buy.stripe.com/test_abc');

$u=(int)wp_insert_user(['user_login'=>'mp.'.$stamp,'user_pass'=>wp_generate_password(20),'user_email'=>'mp.'.$stamp.'@example.invalid','role'=>'subscriber']);
mpcheck('no-access-before',bd_micropay_has_access($u,$story)===false);
bd_micropay_grant($u,$story);
mpcheck('access-after-grant',bd_micropay_has_access($u,$story)===true);
mpcheck('can-read-after',bd_micropay_can_read($u,$story)===true);

// paid user can read
$paid=(int)wp_insert_user(['user_login'=>'mppaid.'.$stamp,'user_pass'=>wp_generate_password(20),'user_email'=>'mppaid.'.$stamp.'@example.invalid','role'=>'subscriber']);
update_user_meta($paid,'bd_plan','digital');update_user_meta($paid,'bd_subscription_status','active');
mpcheck('paid-can-read',bd_micropay_can_read($paid,$story)===true);

require_once ABSPATH.'wp-admin/includes/user.php';
wp_delete_user($u);wp_delete_user($paid);
wp_delete_post($story,true);
if($savedKey===null) delete_option('bd_stripe_secret_key'); else update_option('bd_stripe_secret_key',$savedKey,false);
echo "\n".$GLOBALS['mp_ok']." passed, ".$GLOBALS['mp_fail']." failed\n";
exit($GLOBALS['mp_fail']?1:0);