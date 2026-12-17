<?php
/**
 * Reader account REST routes for the Eclectic Edition account panel.
 * Uses the real WordPress reader account and auth cookie. No password is
 * stored in the browser.
 */
declare(strict_types=1);
defined('ABSPATH')||exit;

function bd_reader_rest_payload(): array {
    if(!is_user_logged_in()){
        return [
            'loggedIn'=>false,
            'signInUrl'=>bd_account_url(),
            'registerUrl'=>bd_account_url(),
            'lostUrl'=>bd_account_url('lost'),
        ];
    }
    $u=wp_get_current_user();
    $access=function_exists('bd_reader_access')?bd_reader_access((int)$u->ID):['access'=>'free','plan'=>''];
    return [
        'loggedIn'=>true,
        'id'=>(int)$u->ID,
        'email'=>(string)$u->user_email,
        'name'=>(string)$u->display_name,
        'plan'=>function_exists('bd_plan_label')?bd_plan_label((int)$u->ID):(string)($access['plan']??'free'),
        'access'=>(string)($access['access']??'free'),
        'renews'=>(string)get_user_meta((int)$u->ID,'bd_access_until',true),
        'dashboardUrl'=>bd_account_url('dashboard'),
        'savedUrl'=>bd_account_url('dashboard').'#saved',
        'privacyUrl'=>bd_account_url('privacy'),
        'logoutUrl'=>html_entity_decode(wp_logout_url(home_url('/')),ENT_QUOTES,'UTF-8'),
        'logoutEndpoint'=>esc_url_raw(rest_url('blank-desk/v1/reader/logout')),
        'prefsResetEndpoint'=>esc_url_raw(rest_url('blank-desk/v1/reader/prefs/reset')),
        'nonce'=>wp_create_nonce('wp_rest'),
    ];
}

add_action('rest_api_init',function(){
    register_rest_route('blank-desk/v1','/reader/me',[
        'methods'=>'GET',
        'callback'=>fn()=>rest_ensure_response(bd_reader_rest_payload()),
        'permission_callback'=>'__return_true',
    ]);
    register_rest_route('blank-desk/v1','/reader/login',[
        'methods'=>'POST',
        'callback'=>'bd_reader_rest_login',
        'permission_callback'=>'__return_true',
    ]);
    register_rest_route('blank-desk/v1','/reader/logout',[
        'methods'=>'POST',
        'callback'=>'bd_reader_rest_logout',
        'permission_callback'=>'__return_true',
    ]);
    register_rest_route('blank-desk/v1','/reader/prefs/reset',[
        'methods'=>'POST',
        'callback'=>'bd_reader_rest_prefs_reset',
        'permission_callback'=>'__return_true',
    ]);
});

function bd_reader_rest_logout(WP_REST_Request $req){
    $nonce=(string)$req->get_header('x_wp_nonce');
    if($nonce==='' || !wp_verify_nonce($nonce,'wp_rest')){
        return new WP_Error('bd_reader_bad_nonce','Session expired. Reload the page and try again.',['status'=>403]);
    }
    wp_logout();
    $payload=bd_reader_rest_payload();
    $payload['ok']=true;
    return rest_ensure_response($payload);
}

function bd_reader_rest_prefs_reset(WP_REST_Request $req){
    $nonce=(string)$req->get_header('x_wp_nonce');
    if($nonce==='' || !wp_verify_nonce($nonce,'wp_rest')){
        return new WP_Error('bd_reader_bad_nonce','Session expired. Reload the page and try again.',['status'=>403]);
    }
    if(!is_user_logged_in()){
        return new WP_Error('bd_reader_not_logged_in','Sign in to reset saved account settings.',['status'=>401]);
    }
    $uid=get_current_user_id();
    delete_user_meta($uid,'bd_prefs');
    delete_user_meta($uid,'_eclectic_settings');
    delete_user_meta($uid,'_eclectic_profile');
    if(!headers_sent()){
        setcookie('bd_prefs','',['expires'=>time()-3600,'path'=>'/','secure'=>is_ssl(),'samesite'=>'Lax']);
    }
    if(function_exists('bd_audit')) bd_audit($uid,'reader:'.$uid,'prefs_reset','ok');
    return rest_ensure_response(['ok'=>true,'reset'=>true]);
}

function bd_reader_rest_login(WP_REST_Request $req){
    $nonce=(string)$req->get_header('x_wp_nonce');
    if($nonce==='' || !wp_verify_nonce($nonce,'wp_rest')){
        return new WP_Error('bd_reader_bad_nonce','Session expired. Reload the page and try again.',['status'=>403]);
    }
    $in=$req->get_json_params();
    if(!is_array($in)) $in=[];
    $login=sanitize_text_field((string)($in['login']??''));
    $password=(string)($in['password']??'');
    if($login===''||$password===''){
        return new WP_Error('bd_reader_missing','Enter your email and password.',['status'=>400]);
    }
    // The login form takes an email address. Resolve it to the account.
    if(is_email($login)){
        $user=get_user_by('email',$login);
        if($user) $login=(string)$user->user_login;
    }
    $out=bd_login_reader($login,$password);
    if(isset($out['error'])){
        $msg=$out['error']==='rate_limited'?'Too many tries. Wait a minute and try again.':'Email or password is not correct.';
        return new WP_Error('bd_reader_'.$out['error'],$msg,['status'=>$out['error']==='rate_limited'?429:401]);
    }
    if(function_exists('bd_prefs_cookie') && is_array(get_user_meta((int)$out['user_id'],'bd_prefs',true))){
        bd_prefs_cookie((array)get_user_meta((int)$out['user_id'],'bd_prefs',true));
    }
    $payload=bd_reader_rest_payload();
    $payload['ok']=true;
    return rest_ensure_response($payload);
}
