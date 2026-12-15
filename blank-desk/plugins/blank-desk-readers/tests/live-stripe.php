<?php
/**
 * Live checks for the Stripe test-mode adapter.
 * Run inside the stack:
 *   wp eval-file wp-content/plugins/blank-desk-readers/tests/live-stripe.php
 *
 * Uses fixture events shaped like real Stripe payloads. No network call and no live key.
 */
global $wpdb;
$GLOBALS['s_ok']=0; $GLOBALS['s_fail']=0;
function scheck(string $name,bool $pass,string $detail=''): void {
    if($pass){ $GLOBALS['s_ok']++; echo "PASS $name\n"; }
    else { $GLOBALS['s_fail']++; echo "FAIL $name $detail\n"; }
}
function sfixture(string $name): array {
    $p=__DIR__.'/../../blank-desk-core/tests/fixtures/stripe/'.$name.'.json';
    return json_decode((string)file_get_contents($p),true) ?: [];
}
function srequest(array $event,string $secret,int $ts=0): WP_REST_Request {
    $payload=wp_json_encode($event);
    $ts=$ts?:time();
    $sig=EclecticEdition\BlankDesk\StripeSignature::compute($payload,$secret,$ts);
    $r=new WP_REST_Request('POST','/blank-desk/v1/webhooks/stripe');
    $r->set_url_params(['provider'=>'stripe']); $r->set_body($payload); $r->set_header('Stripe-Signature','t='.$ts.',v1='.$sig);
    return $r;
}
function scode(array|WP_Error $out): int { return $out instanceof WP_Error?(int)($out->get_error_data()['status']??0):0; }

$secret='whsec_live_test_secret';
update_option('bd_stripe_webhook_secret',$secret,false);
update_option('bd_stripe_secret_key','sk_test_fixture',false);
update_option('bd_stripe_mode','test',false);
delete_option('bd_stripe_event_ids');

$stamp=(string)time();
$email="stripe.reader.$stamp@example.invalid";
$uid=(int)wp_insert_user(['user_login'=>'stripe.reader.'.$stamp,'user_email'=>$email,'user_pass'=>wp_generate_password(24,true,true),'role'=>'subscriber','display_name'=>'Stripe Reader']);
$customer='cus_fixture_'.$stamp;
update_user_meta($uid,'bd_customer',$customer);
scheck('stripe-test-user', $uid>0 && get_userdata($uid)!==false);

// --- config guards ---
delete_option('bd_stripe_webhook_secret');
$out=bd_rest_webhook(srequest(sfixture('checkout.session.completed'),$secret));
scheck('stripe-not-configured-503', $out instanceof WP_Error && scode($out)===503, json_encode($out instanceof WP_Error?$out->get_error_code():$out));
update_option('bd_stripe_webhook_secret',$secret,false);
update_option('bd_stripe_secret_key','sk_live_should_not_work',false);
$out=bd_rest_webhook(srequest(sfixture('checkout.session.completed'),$secret));
scheck('stripe-live-key-refused', $out instanceof WP_Error && $out->get_error_code()==='bd_stripe_live_key_in_test_mode', json_encode($out instanceof WP_Error?$out->get_error_code():$out));
update_option('bd_stripe_secret_key','sk_test_fixture',false);

// --- signature ---
$ev=sfixture('checkout.session.completed'); $ev['id']='evt_live_checkout_'.$stamp; $ev['data']['object']['customer']=$customer;
$payload=wp_json_encode($ev);
$r=new WP_REST_Request('POST','/blank-desk/v1/webhooks/stripe'); $r->set_url_params(['provider'=>'stripe']); $r->set_body($payload);
$r->set_header('Stripe-Signature','t='.time().',v1='.str_repeat('a',64));
$out=bd_rest_webhook($r);
scheck('stripe-bad-signature-400', $out instanceof WP_Error && scode($out)===400, json_encode($out instanceof WP_Error?$out->get_error_code():$out));
$r=srequest($ev,$secret); $r->set_body($payload.' '); // body changed after signing
$out=bd_rest_webhook($r);
scheck('stripe-tampered-body-400', $out instanceof WP_Error && scode($out)===400);
scheck('stripe-no-entitlement-after-bad-sig', (string)get_user_meta($uid,'bd_plan',true)==='');

// --- valid checkout ---
$out=bd_rest_webhook(srequest($ev,$secret));
scheck('stripe-checkout-applied', is_array($out) && ($out['applied']??false)===true && get_user_meta($uid,'bd_plan',true)==='digital' && get_user_meta($uid,'bd_subscription_status',true)==='active', json_encode($out));
scheck('stripe-checkout-paid-access', bd_is_paid($uid)===true);
scheck('stripe-customer-stored', get_user_meta($uid,'bd_customer',true)===$customer);
scheck('stripe-customer-not-option-map', !isset((get_option('bd_stripe_customers',[])?:[])[$customer]));
scheck('stripe-customer-meta-map', (bd_stripe_customers()[$customer]??0)===$uid);

// --- duplicate ---
$auditBefore=(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}bd_audit WHERE target=%s",'stripe:'.$ev['id']));
$out=bd_rest_webhook(srequest($ev,$secret));
$auditAfter=(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}bd_audit WHERE target=%s",'stripe:'.$ev['id']));
scheck('stripe-duplicate-replay', is_array($out) && ($out['replay']??false)===true, json_encode($out));
scheck('stripe-duplicate-no-second-audit', $auditAfter===$auditBefore, $auditBefore.'->'.$auditAfter);

// --- out of order ---
$newer=sfixture('subscription.updated.newer'); $newer['id']='evt_live_newer_'.$stamp; $newer['data']['object']['customer']=$customer;
$older=sfixture('subscription.updated.older'); $older['id']='evt_live_older_'.$stamp; $older['data']['object']['customer']=$customer;
$out=bd_rest_webhook(srequest($newer,$secret));
scheck('stripe-newer-applies', is_array($out) && ($out['applied']??false)===true && get_user_meta($uid,'bd_plan',true)==='annual', json_encode($out));
$out=bd_rest_webhook(srequest($older,$secret));
scheck('stripe-older-ignored', is_array($out) && ($out['stale']??false)===true && get_user_meta($uid,'bd_plan',true)==='annual', json_encode($out));

// --- deletion and failed payment ---
$del=sfixture('subscription.deleted'); $del['id']='evt_live_deleted_'.$stamp; $del['data']['object']['customer']=$customer;
$out=bd_rest_webhook(srequest($del,$secret));
scheck('stripe-deleted-expires', is_array($out) && get_user_meta($uid,'bd_subscription_status',true)==='expired' && !bd_is_paid($uid), json_encode($out));
update_user_meta($uid,'bd_stripe_last_event',['id'=>'x','occurred_at'=>1]);
$failEv=sfixture('invoice.payment_failed'); $failEv['id']='evt_live_failed_'.$stamp; $failEv['data']['object']['customer']=$customer;
$out=bd_rest_webhook(srequest($failEv,$secret));
scheck('stripe-payment-failed-expires', get_user_meta($uid,'bd_subscription_status',true)==='expired' && !bd_is_paid($uid));

// --- unknown and unlinked ---
$unk=sfixture('customer.created.unknown'); $unk['id']='evt_live_unknown_'.$stamp;
$out=bd_rest_webhook(srequest($unk,$secret));
scheck('stripe-unknown-ignored', is_array($out) && ($out['ignored']??false)===true, json_encode($out));
$orphan=["id"=>'evt_live_orphan_'.$stamp,"object"=>"event","type"=>"customer.subscription.updated","created"=>time(),"data"=>["object"=>["id"=>"sub_orphan","customer"=>"cus_no_user_".$stamp,"status"=>"active","metadata"=>["bd_plan"=>"premium"]]]];
$out=bd_rest_webhook(srequest($orphan,$secret));
scheck('stripe-unlinked-event-queued', is_array($out) && ($out['unlinked']??false)===true, json_encode($out));
$jobs=(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}bd_jobs WHERE kind='stripe_event' AND target=%s",'cus_no_user_'.$stamp));
scheck('stripe-unlinked-job-row', $jobs===1, 'jobs='.$jobs);

// --- fake adapter is untouched and still the CI path ---
$fake=new EclecticEdition\BlankDesk\BillingFake();
$fake->apply(['id'=>'f1','customer'=>'c1','occurred_at'=>10,'plan'=>'digital','status'=>'active']);
scheck('stripe-fake-still-works', $fake->access('c1')==='paid');

// --- constants win over options ---
define('BD_STRIPE_WEBHOOK_SECRET','whsec_const_secret');
scheck('stripe-constant-beats-option', bd_stripe_config()['webhook_secret']==='whsec_const_secret');
$unk2=sfixture('customer.created.unknown'); $unk2['id']='evt_live_const_'.$stamp;
$out=bd_rest_webhook(srequest($unk2,$secret)); // option secret no longer valid
scheck('stripe-constant-invalidates-old-secret', $out instanceof WP_Error && scode($out)===400);
$out=bd_rest_webhook(srequest($unk2,'whsec_const_secret'));
scheck('stripe-constant-secret-accepted', is_array($out) && ($out['ignored']??false)===true, json_encode($out));

// Cleanup the test config so no secret stays on the install.
delete_option('bd_stripe_webhook_secret'); delete_option('bd_stripe_secret_key'); delete_option('bd_stripe_mode');
// Cleanup test rows: the unlinked job and the reader this suite made.
$wpdb->delete($wpdb->prefix.'bd_jobs',['kind'=>'stripe_event','target'=>'cus_no_user_'.$stamp]);
if(!empty($uid)) wp_delete_user((int)$uid);
scheck('stripe-cleanup-gone', (int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}bd_jobs WHERE kind='stripe_event' AND target=%s",'cus_no_user_'.$stamp))===0 && (empty($uid)||get_userdata((int)$uid)===false));
echo "\n".$GLOBALS['s_ok']." passed, ".$GLOBALS['s_fail']." failed\n";
