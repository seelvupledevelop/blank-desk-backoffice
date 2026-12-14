<?php
/**
 * Live checks for Stripe test-mode Checkout and Portal session creation.
 * No network: a `bd_stripe_api_post` filter returns fixture sessions.
 * Run inside the stack:
 *   wp eval-file wp-content/plugins/blank-desk-readers/tests/live-checkout.php
 */
global $wpdb;
$GLOBALS['o_ok']=0; $GLOBALS['o_fail']=0;
function ocheck(string $name,bool $pass,string $detail=''): void {
    if($pass){ $GLOBALS['o_ok']++; echo "PASS $name\n"; }
    else { $GLOBALS['o_fail']++; echo "FAIL $name $detail\n"; }
}
$stamp=(string)time();
$uid=(int)wp_insert_user(['user_login'=>'buy.reader.'.$stamp,'user_email'=>"buy.$stamp@example.invalid",'user_pass'=>wp_generate_password(24,true,true),'role'=>'subscriber','display_name'=>'Buyer']);
delete_user_meta($uid,'bd_customer');
update_user_meta($uid,'bd_plan','free'); update_user_meta($uid,'bd_subscription_status','none');
ocheck('buy-user', $uid>0 && get_userdata($uid)!==false);

// Fake API transport: customer create, checkout session, portal session.
$GLOBALS['api_log']=[];
add_filter('bd_stripe_api_post',function($via,$path,$params){
    $GLOBALS['api_log'][]=['path'=>$path,'params'=>$params];
    if($path==='customers') return ['id'=>'cus_buy_'.$GLOBALS['stamp']];
    if($path==='checkout/sessions') return ['id'=>'cs_test_'.$GLOBALS['stamp'],'url'=>'https://checkout.stripe.com/pay/cs_test_'.$GLOBALS['stamp']];
    if($path==='billing_portal/sessions') return ['id'=>'bps_test_'.$GLOBALS['stamp'],'url'=>'https://billing.stripe.com/p/session/bps_test_'.$GLOBALS['stamp']];
    return null;
},10,3);
$GLOBALS['stamp']=$stamp;

// Not configured: error, no customer created.
delete_option('bd_stripe_secret_key');
$out=bd_billing_checkout($uid,'digital');
ocheck('buy-not-configured', ($out['error']??'')==='not_configured' && get_user_meta($uid,'bd_customer',true)==='', json_encode($out));

// Live key in test mode: refused.
update_option('bd_stripe_secret_key','sk_live_should_not_work',false);
$out=bd_billing_checkout($uid,'digital');
ocheck('buy-live-key-refused', ($out['error']??'')==='live_key_in_test_mode', json_encode($out));

// Test key + prices: checkout returns a session and links the customer.
update_option('bd_stripe_secret_key','sk_test_buy',false);
update_option('bd_stripe_mode','test',false);
update_option('bd_stripe_prices',wp_json_encode(['digital'=>1000,'annual'=>15000]),false);
$out=bd_billing_checkout($uid,'digital');
ocheck('buy-checkout-url', str_starts_with((string)($out['url']??''),'https://checkout.stripe.com/pay/'), json_encode($out));
$cm=(string)get_user_meta($uid,'bd_customer',true);
ocheck('buy-customer-created-and-stored', str_starts_with($cm,'cus_'), $cm);
$params=$GLOBALS['api_log'][0];
ocheck('buy-customer-created-first', ($params['path']??'')==='customers', json_encode(array_column($GLOBALS['api_log'],'path')));
$sess=null; foreach($GLOBALS['api_log'] as $l) if($l['path']==='checkout/sessions') $sess=$l;
ocheck('buy-session-params', $sess!==null && ($sess['params']['mode']??'')==='payment' && ($sess['params']['customer']??'')===$cm
    && ($sess['params']['line_items'][0]['price_data']['unit_amount']??0)===1000
    && ($sess['params']['metadata']['bd_plan']??'')==='digital'
    && str_contains((string)($sess['params']['success_url']??''),'bd_checkout=paid'), json_encode($sess));
ocheck('buy-no-entitlement', get_user_meta($uid,'bd_plan',true)==='free' && get_user_meta($uid,'bd_subscription_status',true)==='none');

$out=bd_billing_checkout($uid,'annual');
ocheck('buy-second-plan', !empty($out['url']) && ($out['plan']??'')==='annual', json_encode($out));
ocheck('buy-same-customer', get_user_meta($uid,'bd_customer',true)===$cm);

// Unknown plan: no price.
$out=bd_billing_checkout($uid,'lifetime');
ocheck('buy-no-price', ($out['error']??'')==='no_price', json_encode($out));

// Portal: goes through the adapter.
$out=bd_billing_portal($uid);
ocheck('buy-portal-url', str_starts_with((string)($out['url']??''),'https://billing.stripe.com/p/session/'), json_encode($out));

// Fake adapter is still the CI path.
$fake=new EclecticEdition\BlankDesk\BillingFake();
ocheck('buy-fake-still-works', str_starts_with($fake->checkout('cus_x','digital')['url']??'','https://checkout.fake.test/'));

// REST: logged-in reader gets a session; anonymous gets 401.
wp_set_current_user($uid);
$req=new WP_REST_Request('POST','/blank-desk/v1/billing/checkout');
$req->set_body(wp_json_encode(['plan'=>'digital'])); $req->set_header('Content-Type','application/json');
$out=bd_rest_billing_checkout($req);
ocheck('buy-rest-ok', is_array($out) && !empty($out['url']), json_encode($out));
wp_set_current_user(0);
$preq=new WP_REST_Request('POST','/blank-desk/v1/billing/checkout');
$preq->set_body(wp_json_encode(['plan'=>'digital'])); $preq->set_header('Content-Type','application/json');
$resp=rest_do_request($preq);
ocheck('buy-rest-401-anon', $resp->get_status()===401 || $resp->get_status()===403, 'status='.$resp->get_status());

// Cleanup.
remove_all_filters('bd_stripe_api_post');
delete_option('bd_stripe_secret_key'); delete_option('bd_stripe_mode'); delete_option('bd_stripe_prices');
echo "\n".$GLOBALS['o_ok']." passed, ".$GLOBALS['o_fail']." failed\n";
