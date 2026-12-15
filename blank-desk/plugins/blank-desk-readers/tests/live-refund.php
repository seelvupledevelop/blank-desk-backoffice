<?php
/** Live checks for Stripe refunds and prices (FU-002). No network: filter returns fixtures. */
global $wpdb;
$GLOBALS['rf_ok']=0; $GLOBALS['rf_fail']=0;
function rfcheck(string $name,bool $pass,string $detail=''): void {
    if($pass){ $GLOBALS['rf_ok']++; echo "PASS $name\n"; }
    else { $GLOBALS['rf_fail']++; echo "FAIL $name $detail\n"; }
}
$savedStripe=[]; foreach(['bd_stripe_mode','bd_stripe_secret_key','bd_stripe_webhook_secret','bd_stripe_prices','bd_stripe_periods','bd_stripe_currency','bd_stripe_outcomes'] as $k) $savedStripe[$k]=get_option($k,null);
$stamp=(string)time();

// Prices helper with configured prices.
delete_option('bd_stripe_prices');
update_option('bd_stripe_secret_key','sk_test_refund',false);
update_option('bd_stripe_mode','test',false);
update_option('bd_stripe_prices',wp_json_encode(['digital'=>1000,'annual'=>15000]),false);
rfcheck('prices-helper', bd_billing_prices()===['digital'=>1000,'annual'=>15000], wp_json_encode(bd_billing_prices()));
rfcheck('price-for-digital', bd_stripe_price_for('digital')===1000);
rfcheck('price-for-unknown', bd_stripe_price_for('nope')===0);

// Fake API transport for refunds.
$GLOBALS['rf_log']=[];
add_filter('bd_stripe_api_post',function($via,$path,$params){
    $GLOBALS['rf_log'][]=['path'=>$path,'params'=>$params];
    if($path==='refunds') return ['id'=>'re_test_'.$GLOBALS['stamp'],'status'=>'succeeded','amount'=>(int)($params['amount']??500),'currency'=>'usd'];
    return null;
},10,3);
$GLOBALS['stamp']=$stamp;

// Not configured.
delete_option('bd_stripe_secret_key');
$out=bd_stripe_refund('pi_123','','500','duplicate');
rfcheck('refund-not-configured', ($out['error']??'')==='not_configured', json_encode($out));

// Live key in test mode.
update_option('bd_stripe_secret_key','sk_live_bad',false);
$out=bd_stripe_refund('pi_123','','500','duplicate');
rfcheck('refund-live-key-refused', ($out['error']??'')==='live_key_in_test_mode', json_encode($out));

// Test key: full refund by payment intent.
update_option('bd_stripe_secret_key','sk_test_refund',false);
$out=bd_stripe_refund('pi_abc123','',0,'requested_by_customer');
rfcheck('refund-full-ok', ($out['id']??'')==='re_test_'.$stamp && ($out['status']??'')==='succeeded', json_encode($out));
$ref=null; foreach($GLOBALS['rf_log'] as $l) if($l['path']==='refunds') $ref=$l;
rfcheck('refund-params-pi', $ref!==null && ($ref['params']['payment_intent']??'')==='pi_abc123' && !isset($ref['params']['amount']), json_encode($ref));

// Partial refund by charge.
$GLOBALS['rf_log']=[];
$out=bd_billing_refund('','ch_xyz',500,'duplicate');
rfcheck('refund-partial-ok', ($out['amount']??0)===500, json_encode($out));
$ref=null; foreach($GLOBALS['rf_log'] as $l) if($l['path']==='refunds') $ref=$l;
rfcheck('refund-params-charge', $ref!==null && ($ref['params']['charge']??'')==='ch_xyz' && ($ref['params']['amount']??0)===500, json_encode($ref));

// No payment identifier.
$out=bd_stripe_refund('','',100,'');
rfcheck('refund-no-payment', ($out['error']??'')==='no_payment', json_encode($out));

// REST: admin refund + prices.
$admin=(int)$wpdb->get_var("SELECT ID FROM {$wpdb->users} WHERE user_login='admin' LIMIT 1");
if($admin<1) $admin=1;
wp_set_current_user($admin);
$req=new WP_REST_Request('POST','/blank-desk/v1/billing/refund');
$req->set_body(wp_json_encode(['payment_intent'=>'pi_rest','amount'=>250,'reason'=>'duplicate'])); $req->set_header('Content-Type','application/json');
$out=bd_rest_billing_refund($req);
rfcheck('refund-rest-ok', is_array($out) && !empty($out['id']), json_encode($out));

$preq=new WP_REST_Request('GET','/blank-desk/v1/billing/prices');
$pres=rest_do_request($preq);
rfcheck('prices-rest-ok', $pres->get_status()===200 && is_array($pres->get_data()['prices']??null), 'status='.$pres->get_status());

// Cleanup.
remove_all_filters('bd_stripe_api_post');
foreach($savedStripe as $k=>$v){ if($v===null) delete_option($k); else update_option($k,$v,false); }
echo "\n".$GLOBALS['rf_ok']." passed, ".$GLOBALS['rf_fail']." failed\n";
exit($GLOBALS['rf_fail']?1:0);