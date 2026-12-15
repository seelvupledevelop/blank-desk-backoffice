<?php
/** Social login: Google and Apple OAuth (mock-friendly). */
declare(strict_types=1);
defined('ABSPATH')||exit;

function bd_social_login_providers(): array { return ['google','apple']; }

function bd_social_login_url(string $provider,string $redirect=''): string {
    $provider=sanitize_key($provider);
    if(!in_array($provider,bd_social_login_providers(),true)) return '';
    $redirect=$redirect!==''?$redirect:home_url('/account/');
    $state=wp_create_nonce('bd_social_'.$provider);
    $base=$provider==='google'?'https://accounts.google.com/o/oauth2/v2/auth':'https://appleid.apple.com/auth/authorize';
    return add_query_arg(['client_id'=>'bd-'.$provider,'redirect_uri'=>home_url('/bd-social-callback'),'response_type'=>'code','scope'=>'email profile','state'=>$state], $base).'&bd_redirect='.rawurlencode($redirect);
}

function bd_social_login_verify(string $provider,string $code): array {
    $provider=sanitize_key($provider);
    if(!in_array($provider,bd_social_login_providers(),true)) return ['error'=>'bad_provider'];
    $code=trim($code);
    if($code==='') return ['error'=>'no_code'];
    // Mock transport: tests filter to return a profile.
    $profile=apply_filters('bd_social_login_profile',null,$provider,$code);
    if(!is_array($profile)||empty($profile['email'])) return ['error'=>'verify_failed'];
    $email=sanitize_email((string)$profile['email']);
    $u=get_user_by('email',$email);
    if(!$u){
        $login=sanitize_user(current(explode('@',$email)),true);
        $uid=(int)wp_insert_user(['user_login'=>$login.'.'.time(),'user_pass'=>wp_generate_password(24),'user_email'=>$email,'display_name'=>(string)($profile['name']??$login)]);
        if(is_wp_error($uid)) return ['error'=>'create_failed'];
        $u=get_userdata($uid);
    }
    update_user_meta($u->ID,'bd_social_provider',$provider);
    update_user_meta($u->ID,'bd_social_id',(string)($profile['id']??''));
    wp_set_current_user($u->ID);
    bd_audit($u->ID,'reader:'.$u->ID,'social_login:'.$provider,'ok');
    return ['ok'=>true,'user_id'=>$u->ID,'provider'=>$provider];
}