<?php
/** RFC 8058 one-click unsubscribe and preference centre. */
declare(strict_types=1);
defined('ABSPATH')||exit;

function bd_rfc8058_token(string $email): string {
    return hash_hmac('sha256',strtolower(trim($email)),wp_salt('auth'));
}
function bd_rfc8058_verify(string $email,string $token): bool {
    return hash_equals(bd_rfc8058_token($email),$token);
}
function bd_rfc8058_url(string $email): string {
    return add_query_arg(['bd_unsub'=>rawurlencode($email),'bd_utoken'=>bd_rfc8058_token($email)], home_url('/'));
}
function bd_rfc8058_headers(string $email): array {
    $url=bd_rfc8058_url($email);
    return ['List-Unsubscribe'=>'<'.$url.'>','List-Unsubscribe-Post'=>'List-Unsubscribe=One-Click'];
}
function bd_rfc8058_one_click(string $email,string $token): array {
    if(!bd_rfc8058_verify($email,$token)) return ['error'=>'bad_token'];
    global $wpdb;
    $wpdb->update("{$wpdb->prefix}bd_newsletter",['status'=>'unsubscribed','unsubscribed_at'=>current_time('mysql')],['email'=>strtolower(trim($email))]);
    bd_audit(0,'newsletter:unsubscribe','one_click','ok');
    return ['ok'=>true];
}

// Preference centre storage.
function bd_pref_centre_get(int $uid): array {
    if($uid<=0) return ['frequency'=>'weekly','topics'=>[]];
    $v=get_user_meta($uid,'bd_pref_centre',true);
    return is_array($v)?$v:['frequency'=>'weekly','topics'=>[]];
}
function bd_pref_centre_save(int $uid,array $prefs): array {
    if($uid<=0) return ['error'=>'no_user'];
    $clean=['frequency'=>in_array(($prefs['frequency']??''),['daily','weekly','monthly'],true)?(string)$prefs['frequency']:'weekly','topics'=>array_values(array_filter(array_map('sanitize_key',(array)($prefs['topics']??[]))))];
    update_user_meta($uid,'bd_pref_centre',$clean);
    bd_audit($uid,'reader:'.$uid,'pref_centre:saved','ok');
    return ['ok'=>true,'prefs'=>$clean];
}

// Handle one-click via query param.
add_action('init',function(){
    if(!isset($_GET['bd_unsub'],$_GET['bd_utoken'])) return;
    $email=sanitize_email((string)wp_unslash($_GET['bd_unsub']));
    $token=sanitize_text_field((string)wp_unslash($_GET['bd_utoken']));
    if($email===''||$token==='') return;
    bd_rfc8058_one_click($email,$token);
});