<?php
/** GDPR data portability: portable JSON export. */
declare(strict_types=1);
defined('ABSPATH')||exit;

function bd_gdpr_export_json(int $uid): string {
    if($uid<=0) return '{}';
    $u=get_userdata($uid);
    if(!$u) return '{}';
    $data=[
        'user'=>['id'=>$uid,'login'=>$u->user_login,'email'=>$u->user_email,'display_name'=>$u->display_name,'registered'=>$u->user_registered],
        'plan'=>(string)get_user_meta($uid,'bd_plan',true),
        'subscription_status'=>(string)get_user_meta($uid,'bd_subscription_status',true),
        'preferences'=>bd_prefs_for_user($uid),
        'saved'=>(array)get_user_meta($uid,'bd_saved',true),
        'votes'=>function_exists('bd_vote_export_for_user')?bd_vote_export_for_user($uid):[],
        'onboarding'=>bd_onboarding_get($uid),
        'push_prefs'=>bd_push_prefs($uid),
        'pref_centre'=>bd_pref_centre_get($uid),
        'metered_reads'=>bd_metered_reads($uid),
    ];
    return wp_json_encode($data,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE);
}