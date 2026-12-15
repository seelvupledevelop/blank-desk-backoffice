<?php
/**
 * Stripe test-mode smoke: creates a temporary reader, Stripe customer, Checkout
 * Session and Portal Session through the real Stripe API, then removes the
 * temporary customer and reader. Test mode only; no real money moves.
 *
 *   wp eval-file wp-content/plugins/blank-desk-readers/stripe-smoke.php --allow-root
 *
 * Needs a test secret key and prices configured (options or env).
 */
if(!defined('ABSPATH')) exit("WordPress is not loaded.\n");
if(!function_exists('bd_billing_checkout')) exit("Billing code is not loaded.\n");
$c=bd_stripe_config();
if((string)($c['secret_key']??'')==='') exit("Stripe secret key is not configured.\n");
if(($c['mode']??'test')!=='test') exit("Stripe smoke test runs in test mode only.\n");
$bad=bd_stripe_misconfigured(); if($bad!=='') exit("Stripe config refused: $bad\n");
$prices=(array)($c['prices']??[]);
if($prices===[]) exit("Stripe prices are not configured.\n");
$plan=(string)array_key_first($prices);
$stamp=(string)time();
$email="stripe.smoke.$stamp@example.invalid";
$uid=(int)wp_insert_user(['user_login'=>'stripe.smoke.'.$stamp,'user_email'=>$email,'user_pass'=>wp_generate_password(24,true,true),'role'=>'subscriber','display_name'=>'Stripe Smoke']);
if($uid<1) exit("Could not create the smoke reader.\n");
$result=['mode'=>'test','plan'=>$plan,'price_cents'=>(int)($prices[$plan]??0),'currency'=>(string)($c['currency']??'')];
$out=bd_billing_checkout($uid,$plan);
$host=(string)parse_url((string)($out['url']??''),PHP_URL_HOST);
$result['checkout_ok']=!isset($out['error']) && !empty($out['url']) && str_ends_with($host,'stripe.com');
$result['checkout_error']=(string)($out['error']??'');
$result['checkout_session_prefix']=substr((string)($out['id']??''),0,8);
$portal=bd_billing_portal($uid);
$result['portal_ok']=!isset($portal['error']) && !empty($portal['url']);
$result['portal_error']=(string)($portal['error']??'');
$customer=(string)get_user_meta($uid,'bd_customer',true);
$result['customer_linked']=str_starts_with($customer,'cus_');
if(!empty($out['id'])) bd_stripe_api_post('checkout/sessions/'.rawurlencode((string)$out['id']).'/expire',[]);
if($result['customer_linked']){
    $res=wp_remote_request('https://api.stripe.com/v1/customers/'.rawurlencode($customer),['method'=>'DELETE','timeout'=>20,'headers'=>['Authorization'=>'Basic '.base64_encode(bd_stripe_client().':')]]);
    $result['customer_removed']=!is_wp_error($res)&&(int)wp_remote_retrieve_response_code($res)===200;
} else $result['customer_removed']=true;
require_once ABSPATH.'wp-admin/includes/user.php';
wp_delete_user($uid);
$result['reader_removed']=get_userdata($uid)===false;
$result['ok']=$result['checkout_ok']&&$result['portal_ok']&&$result['customer_linked']&&$result['customer_removed']&&$result['reader_removed'];
echo wp_json_encode($result)."\n";
exit($result['ok']?0:1);
