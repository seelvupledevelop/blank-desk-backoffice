<?php
/** Reader onboarding: capture topic and desk preferences on first sign-up. */
declare(strict_types=1);
defined('ABSPATH')||exit;

function bd_onboarding_prefs(int $uid,array $topics=[],array $desks=[]): array {
    if($uid<=0) return ['error'=>'no_user'];
    $topics=array_values(array_filter(array_map('sanitize_key',$topics)));
    $desks=array_values(array_filter(array_map('sanitize_key',$desks)));
    update_user_meta($uid,'bd_onboarding_topics',$topics);
    update_user_meta($uid,'bd_onboarding_desks',$desks);
    update_user_meta($uid,'bd_onboarded_at',time());
    bd_audit($uid,'reader:'.$uid,'onboarding:saved','ok');
    return ['ok'=>true,'topics'=>$topics,'desks'=>$desks];
}

function bd_onboarding_done(int $uid): bool {
    if($uid<=0) return false;
    return (int)get_user_meta($uid,'bd_onboarded_at',true)>0;
}

function bd_onboarding_get(int $uid): array {
    if($uid<=0) return ['topics'=>[],'desks'=>[]];
    $t=get_user_meta($uid,'bd_onboarding_topics',true);
    $d=get_user_meta($uid,'bd_onboarding_desks',true);
    return ['topics'=>is_array($t)?$t:[],'desks'=>is_array($d)?$d:[]];
}