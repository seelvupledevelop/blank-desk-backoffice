<?php
/**
 * Reader social sign-in and registration: Google OAuth 2.0 and VK ID OAuth 2.1.
 * Client IDs and secrets come from environment variables:
 *   BD_GOOGLE_CLIENT_ID, BD_GOOGLE_CLIENT_SECRET
 *   BD_VK_CLIENT_ID, BD_VK_CLIENT_SECRET (the VK ID service key, sent as service_token)
 * Redirect URI for both apps: /account/social-callback/
 * When a provider has no credentials, a loopback site can use a local test profile.
 * Live credentials always win: mock mode is off as soon as both values are set.
 */
declare(strict_types=1);
defined('ABSPATH')||exit;

use EclecticEdition\BlankDesk\Prefs;

function bd_social_login_providers(): array { return ['google','vk']; }
function bd_social_provider_label(string $provider): string { return $provider==='vk'?'VK':($provider==='google'?'Google':ucfirst($provider)); }

/** Read one setting from a constant first, then the environment. Secrets are never printed. */
function bd_social_env(string $name): string {
    if(defined($name)){ $v=(string)constant($name); if($v!=='') return trim($v); }
    $v=getenv($name);
    if($v===false||$v===''){ $v=isset($_ENV[$name])?(string)$_ENV[$name]:''; }
    return trim((string)$v);
}

function bd_social_config(string $provider): array {
    $provider=sanitize_key($provider);
    $env=$provider==='vk'
        ? ['id'=>'BD_VK_CLIENT_ID','secret'=>'BD_VK_CLIENT_SECRET']
        : ['id'=>'BD_GOOGLE_CLIENT_ID','secret'=>'BD_GOOGLE_CLIENT_SECRET'];
    $cfg=['client_id'=>$env['id']!==''?bd_social_env($env['id']):'','client_secret'=>$env['secret']!==''?bd_social_env($env['secret']):''];
    $cfg=(array)apply_filters('bd_social_config',$cfg,$provider);
    $cfg['client_id']=trim((string)($cfg['client_id']??''));
    $cfg['client_secret']=trim((string)($cfg['client_secret']??''));
    return $cfg;
}

function bd_social_redirect_uri(): string {
    return (string)apply_filters('bd_social_redirect_uri',home_url('/account/social-callback/'));
}

/** Local test mode is on by default only on a loopback host, and only while a provider has no credentials. */
function bd_social_mock_enabled(): bool {
    $flag=strtolower(trim(bd_social_env('BD_SOCIAL_MOCK')));
    if(in_array($flag,['0','false','no','off'],true)) return false;
    if(in_array($flag,['1','true','yes','on'],true)) return true;
    $host=strtolower((string)wp_parse_url(home_url(),PHP_URL_HOST));
    $loopback=in_array($host,['localhost','127.0.0.1','::1','[::1]'],true) || str_ends_with($host,'.localhost');
    return (bool)apply_filters('bd_social_mock_enabled',$loopback);
}

/** live: both values set; mock: no values and local test is allowed; off: not configured. */
function bd_social_login_mode(string $provider): string {
    $provider=sanitize_key($provider);
    if(!in_array($provider,bd_social_login_providers(),true)) return 'off';
    $cfg=bd_social_config($provider);
    if($cfg['client_id']!=='' && $cfg['client_secret']!=='') $mode='live';
    elseif($cfg['client_id']==='' && $cfg['client_secret']==='') $mode=bd_social_mock_enabled()?'mock':'off';
    else $mode='off';
    return (string)apply_filters('bd_social_mode',$mode,$provider);
}

function bd_social_login_start_url(string $provider): string {
    return add_query_arg(['action'=>'bd_social_start','provider'=>sanitize_key($provider)],admin_url('admin-post.php'));
}

function bd_social_pkce_pair(): array {
    $verifier=rtrim(strtr(base64_encode(random_bytes(48)),'+/','-_'),'=');
    $challenge=rtrim(strtr(base64_encode(hash('sha256',$verifier,true)),'+/','-_'),'=');
    return [$verifier,$challenge];
}

function bd_social_state_key(string $state): string { return 'bd_social_state_'.hash('sha256',$state); }
function bd_social_state_store(array $rec): string {
    $state=bin2hex(random_bytes(24));
    $rec['state']=$state;
    $rec['created']=time();
    set_transient(bd_social_state_key($state),$rec,10*MINUTE_IN_SECONDS);
    return $state;
}
function bd_social_state_get(string $state): ?array {
    $state=trim($state);
    if(strlen($state)<32||!preg_match('/^[A-Za-z0-9_-]+$/',$state)) return null;
    $rec=get_transient(bd_social_state_key($state));
    return is_array($rec)?$rec:null;
}
function bd_social_state_forget(string $state): void { delete_transient(bd_social_state_key($state)); }

function bd_social_authorize_url(string $provider,string $state,string $challenge): string {
    $cfg=bd_social_config($provider);
    $redirect=bd_social_redirect_uri();
    if($provider==='google'){
        return add_query_arg([
            'client_id'=>$cfg['client_id'],
            'redirect_uri'=>$redirect,
            'response_type'=>'code',
            'scope'=>'openid email profile',
            'state'=>$state,
            'code_challenge'=>$challenge,
            'code_challenge_method'=>'S256',
            'access_type'=>'online',
            'prompt'=>'select_account',
        ],'https://accounts.google.com/o/oauth2/v2/auth');
    }
    if($provider==='vk'){
        return add_query_arg([
            'response_type'=>'code',
            'client_id'=>$cfg['client_id'],
            'redirect_uri'=>$redirect,
            'state'=>$state,
            'code_challenge'=>$challenge,
            'code_challenge_method'=>'S256',
            'scope'=>'vkid.personal_info email',
        ],'https://id.vk.ru/authorize');
    }
    return '';
}

/** Token and profile check for Google and VK ID. Returns a verified profile or an error key. */
function bd_social_exchange_code(string $provider,string $code,array $rec,array $extra=[]): array {
    $provider=sanitize_key($provider);
    $cfg=bd_social_config($provider);
    $redirect=bd_social_redirect_uri();
    $verifier=(string)($rec['code_verifier']??'');
    $state=(string)($rec['state']??'');
    $http=['timeout'=>15,'redirection'=>0,'user-agent'=>'EclecticEdition-ReaderLogin/1.0'];
    $code=trim($code);
    if($code===''||$verifier==='') return ['error'=>'social_failed'];

    if($provider==='google'){
        $r=wp_remote_post('https://oauth2.googleapis.com/token',array_merge($http,['body'=>[
            'code'=>$code,
            'client_id'=>$cfg['client_id'],
            'client_secret'=>$cfg['client_secret'],
            'redirect_uri'=>$redirect,
            'grant_type'=>'authorization_code',
            'code_verifier'=>$verifier,
        ]]));
        if(is_wp_error($r)) return ['error'=>'social_failed'];
        $status=(int)wp_remote_retrieve_response_code($r);
        $data=json_decode((string)wp_remote_retrieve_body($r),true);
        if($status<200||$status>=300||!is_array($data)||empty($data['access_token'])) return ['error'=>'social_failed'];
        $u=wp_remote_get('https://openidconnect.googleapis.com/v1/userinfo',array_merge($http,['headers'=>['Authorization'=>'Bearer '.(string)$data['access_token']]]));
        if(is_wp_error($u)) return ['error'=>'social_failed'];
        $ustatus=(int)wp_remote_retrieve_response_code($u);
        $profile=json_decode((string)wp_remote_retrieve_body($u),true);
        if($ustatus<200||$ustatus>=300||!is_array($profile)) return ['error'=>'social_failed'];
        $email=sanitize_email((string)($profile['email']??''));
        if($email===''||!is_email($email)) return ['error'=>'social_no_email'];
        $verified=$profile['email_verified']??false;
        if(!($verified===true||$verified===1||$verified==='true'||$verified==='1')) return ['error'=>'social_failed'];
        $id=sanitize_text_field((string)($profile['sub']??''));
        if($id==='') return ['error'=>'social_failed'];
        $name=trim((string)($profile['name']??''));
        if($name==='') $name=trim(((string)($profile['given_name']??'')).' '.((string)($profile['family_name']??'')));
        if($name==='') $name=(string)strstr($email,'@',true);
        return ['id'=>$id,'email'=>$email,'name'=>$name,'email_verified'=>true,'provider'=>$provider];
    }

    if($provider==='vk'){
        $device=trim((string)($extra['device_id']??''));
        if($device==='') return ['error'=>'social_failed'];
        $body=[
            'grant_type'=>'authorization_code',
            'code'=>$code,
            'code_verifier'=>$verifier,
            'client_id'=>$cfg['client_id'],
            'redirect_uri'=>$redirect,
            'state'=>$state,
            'device_id'=>$device,
        ];
        if($cfg['client_secret']!=='') $body['service_token']=$cfg['client_secret'];
        $r=wp_remote_post('https://id.vk.ru/oauth2/auth',array_merge($http,['body'=>$body]));
        if(is_wp_error($r)) return ['error'=>'social_failed'];
        $status=(int)wp_remote_retrieve_response_code($r);
        $data=json_decode((string)wp_remote_retrieve_body($r),true);
        if($status<200||$status>=300||!is_array($data)||isset($data['error'])||empty($data['access_token'])) return ['error'=>'social_failed'];
        if(isset($data['state'])&&(string)$data['state']!==''&&!hash_equals($state,(string)$data['state'])) return ['error'=>'social_bad_state'];
        $tokenUser=(string)($data['user_id']??'');
        $u=wp_remote_post('https://id.vk.ru/oauth2/user_info',array_merge($http,['body'=>[
            'client_id'=>$cfg['client_id'],
            'access_token'=>(string)$data['access_token'],
        ]]));
        if(is_wp_error($u)) return ['error'=>'social_failed'];
        $ustatus=(int)wp_remote_retrieve_response_code($u);
        $info=json_decode((string)wp_remote_retrieve_body($u),true);
        if($ustatus<200||$ustatus>=300||!is_array($info)) return ['error'=>'social_failed'];
        $user=is_array($info['user']??null)?$info['user']:(is_array($info['response']??null)?(array)($info['response'][0]??[]):[]);
        if(!$user) return ['error'=>'social_failed'];
        $uid=(string)($user['user_id']??'');
        if($uid===''||($tokenUser!==''&&!hash_equals($tokenUser,$uid))) return ['error'=>'social_failed'];
        $email=sanitize_email((string)($user['email']??''));
        if($email===''||!is_email($email)) return ['error'=>'social_no_email'];
        $name=trim(((string)($user['first_name']??'')).' '.((string)($user['last_name']??'')));
        if($name==='') $name=(string)strstr($email,'@',true);
        return ['id'=>$uid,'email'=>$email,'name'=>$name,'email_verified'=>true,'provider'=>$provider];
    }
    return ['error'=>'social_failed'];
}

/** Find the reader by provider id, then by verified email. Create the reader when neither exists. */
function bd_social_complete_login(string $provider,array $profile): array {
    $provider=sanitize_key($provider);
    if(!in_array($provider,bd_social_login_providers(),true)) return ['error'=>'social_failed'];
    $email=sanitize_email((string)($profile['email']??''));
    $sid=sanitize_text_field((string)($profile['id']??''));
    $name=sanitize_text_field((string)($profile['name']??''));
    if($email===''||!is_email($email)) return ['error'=>'social_no_email'];
    if($sid===''||empty($profile['email_verified'])) return ['error'=>'social_failed'];
    $metaKey='bd_social_'.$provider.'_id';
    $found=get_users(['meta_key'=>$metaKey,'meta_value'=>$sid,'number'=>1,'fields'=>'all']);
    $u=is_array($found)&&$found?$found[0]:get_user_by('email',$email);
    $created=false;
    if(!$u){
        $uid=wp_insert_user([
            'user_login'=>bd_unique_login($email),
            'user_email'=>$email,
            'user_pass'=>wp_generate_password(32,true,true),
            'display_name'=>$name!==''?$name:'Reader',
            'role'=>'subscriber',
        ]);
        if(is_wp_error($uid)) return ['error'=>'social_failed'];
        $u=get_userdata((int)$uid);
        if(!$u) return ['error'=>'social_failed'];
        $created=true;
        bd_consent_record($email,'terms','v1',(int)$uid);
        update_user_meta((int)$uid,'bd_plan','free');
        update_user_meta((int)$uid,'bd_subscription_status','none');
        update_user_meta((int)$uid,'bd_email_verified',1);
        bd_audit((int)$uid,'reader:'.$uid,'social_register:'.$provider,'ok');
        do_action('bd_reader_registered',(int)$uid);
    } else {
        if(get_user_meta((int)$u->ID,$metaKey,true)==='') update_user_meta((int)$u->ID,$metaKey,$sid);
        if(!bd_email_verified((int)$u->ID)) update_user_meta((int)$u->ID,'bd_email_verified',1);
        bd_audit((int)$u->ID,'reader:'.$u->ID,'social_login:'.$provider,'ok');
    }
    $providers=get_user_meta((int)$u->ID,'bd_social_providers',true);
    $providers=is_array($providers)?$providers:[];
    if(!in_array($provider,$providers,true)) $providers[]=$provider;
    update_user_meta((int)$u->ID,'bd_social_providers',$providers);
    update_user_meta((int)$u->ID,'bd_social_provider',$provider);
    update_user_meta((int)$u->ID,$metaKey,$sid);
    update_user_meta((int)$u->ID,'bd_last_login',current_time('mysql'));
    wp_set_current_user((int)$u->ID);
    wp_set_auth_cookie((int)$u->ID,true);
    if(!isset($_COOKIE[Prefs::COOKIE])){
        $saved=get_user_meta((int)$u->ID,'bd_prefs',true);
        if(is_array($saved)&&$saved) bd_prefs_cookie($saved);
    }
    return ['ok'=>true,'user_id'=>(int)$u->ID,'created'=>$created,'email'=>$email];
}

function bd_social_handle_start(): void {
    $provider=isset($_REQUEST['provider'])?sanitize_key(wp_unslash((string)$_REQUEST['provider'])):'';
    if(!in_array($provider,bd_social_login_providers(),true)){
        wp_safe_redirect(add_query_arg('bd_msg','social_failed',bd_account_url())); exit;
    }
    if(bd_rate_limited('social_start',30,60)){ wp_safe_redirect(add_query_arg('bd_msg','rate_limited',bd_account_url())); exit; }
    $mode=bd_social_login_mode($provider);
    if($mode==='off'){ wp_safe_redirect(add_query_arg('bd_msg','social_not_configured',bd_account_url())); exit; }
    if($mode==='mock'){
        $state=bd_social_state_store(['provider'=>$provider,'mock'=>true]);
        wp_safe_redirect(add_query_arg(['bd_provider'=>$provider,'bd_mock'=>'1','state'=>$state],bd_social_redirect_uri())); exit;
    }
    [$verifier,$challenge]=bd_social_pkce_pair();
    $state=bd_social_state_store(['provider'=>$provider,'mock'=>false,'code_verifier'=>$verifier]);
    $url=bd_social_authorize_url($provider,$state,$challenge);
    if($url===''){ wp_safe_redirect(add_query_arg('bd_msg','social_failed',bd_account_url())); exit; }
    wp_redirect($url,302); exit;
}
add_action('admin_post_bd_social_start','bd_social_handle_start');
add_action('admin_post_nopriv_bd_social_start','bd_social_handle_start');

function bd_social_callback_route(): void {
    add_rewrite_rule('^account/social-callback/?$','index.php?bd_social_callback=1','top');
    add_filter('query_vars',function(array $v): array { $v[]='bd_social_callback'; return $v; });
    if(get_option('bd_social_routes_version')!=='1'){
        flush_rewrite_rules(false);
        update_option('bd_social_routes_version','1',false);
    }
}
add_action('init','bd_social_callback_route');

function bd_social_render_account_page(string $inner): void {
    get_header();
    echo '<div class="bd-account">'.$inner.'</div>';
    get_footer();
    exit;
}

function bd_social_mock_page(string $provider,string $state,string $note=''): string {
    $label=bd_social_provider_label($provider);
    $defEmail=$provider==='vk'?'vk.reader@example.test':'google.reader@example.test';
    $h='<h1>'.esc_html('Test sign-in with '.$label).'</h1>';
    $h.='<p class="bd-account-note" data-bd-social-mock="1">'.esc_html('Local test mode is on. No real '.$label.' account is used. Set the client ID and secret to turn on live sign-in.').'</p>';
    if($note!=='') $h.='<p class="bd-account-note" data-bd-social-error="1">'.esc_html($note).'</p>';
    $h.='<form class="bd-form" method="post" action="'.esc_url(bd_social_redirect_uri()).'">';
    $h.='<input type="hidden" name="bd_provider" value="'.esc_attr($provider).'">';
    $h.='<input type="hidden" name="bd_state" value="'.esc_attr($state).'">';
    $h.=wp_nonce_field('bd_social_mock','_wpnonce',true,false);
    $h.='<p><label>'.esc_html('Test email').'<br><input type="email" name="bd_email" required value="'.esc_attr($defEmail).'"></label></p>';
    $h.='<p><label>'.esc_html('Test display name').'<br><input type="text" name="bd_display_name" value="'.esc_attr('Test '.$label.' Reader').'"></label></p>';
    $h.='<p><button type="submit">'.esc_html('Continue as test reader').'</button></p></form>';
    $h.='<p class="bd-prefs-note">'.esc_html('By continuing, you accept the account terms and privacy policy.').'</p>';
    $h.='<p><a href="'.esc_url(bd_account_url()).'">'.esc_html('Back to account').'</a></p>';
    return $h;
}

function bd_social_handle_callback(): void {
    status_header(200); nocache_headers();
    $method=strtoupper((string)($_SERVER['REQUEST_METHOD']??'GET'));

    if($method==='POST' && isset($_POST['bd_provider'])){
        $provider=sanitize_key(wp_unslash((string)$_POST['bd_provider']));
        $state=sanitize_text_field(wp_unslash((string)($_POST['bd_state']??'')));
        $nonce=isset($_POST['_wpnonce'])?sanitize_text_field(wp_unslash((string)$_POST['_wpnonce'])):'';
        $note='';
        if(!wp_verify_nonce($nonce,'bd_social_mock')){
            wp_safe_redirect(add_query_arg('bd_msg','social_bad_state',bd_account_url())); exit;
        }
        if(!in_array($provider,bd_social_login_providers(),true)||bd_social_login_mode($provider)!=='mock'){
            wp_safe_redirect(add_query_arg('bd_msg','social_not_configured',bd_account_url())); exit;
        }
        $rec=bd_social_state_get($state);
        if(!is_array($rec)||empty($rec['mock'])||(string)($rec['provider']??'')!==$provider){
            wp_safe_redirect(add_query_arg('bd_msg','social_bad_state',bd_account_url())); exit;
        }
        bd_social_state_forget($state);
        if(bd_rate_limited('social_callback',30,60)){ wp_safe_redirect(add_query_arg('bd_msg','rate_limited',bd_account_url())); exit; }
        $email=sanitize_email(wp_unslash((string)($_POST['bd_email']??'')));
        $name=sanitize_text_field(wp_unslash((string)($_POST['bd_display_name']??'')));
        if(!is_email($email)){ bd_social_render_account_page(bd_social_mock_page($provider,'','Enter a valid test email.')); return; }
        $profile=[
            'id'=>'mock-'.$provider.'-'.substr(hash('sha256',strtolower($email)),0,24),
            'email'=>$email,
            'name'=>$name!==''?$name:'Test '.bd_social_provider_label($provider).' Reader',
            'email_verified'=>true,
            'provider'=>$provider,
        ];
        $res=bd_social_complete_login($provider,$profile);
        if(isset($res['error'])){ wp_safe_redirect(add_query_arg('bd_msg',(string)$res['error'],bd_account_url())); exit; }
        wp_safe_redirect(add_query_arg('bd_msg',!empty($res['created'])?'registered':'logged_in',bd_account_url('dashboard'))); exit;
    }

    if(isset($_GET['error'])){
        $err=sanitize_key(wp_unslash((string)$_GET['error']));
        wp_safe_redirect(add_query_arg('bd_msg',$err==='access_denied'?'social_cancelled':'social_failed',bd_account_url())); exit;
    }

    $state=isset($_GET['state'])?sanitize_text_field(wp_unslash((string)$_GET['state'])):'';
    $rec=bd_social_state_get($state);
    $provider=is_array($rec)?sanitize_key((string)($rec['provider']??'')):'';
    if(!is_array($rec)||!in_array($provider,bd_social_login_providers(),true)){
        wp_safe_redirect(add_query_arg('bd_msg','social_bad_state',bd_account_url())); exit;
    }
    $claimedProvider=isset($_GET['bd_provider'])?sanitize_key(wp_unslash((string)$_GET['bd_provider'])):'';
    if($claimedProvider!==''&&$claimedProvider!==$provider){
        bd_social_state_forget($state);
        wp_safe_redirect(add_query_arg('bd_msg','social_bad_state',bd_account_url())); exit;
    }

    if(!empty($rec['mock'])){
        if(bd_social_login_mode($provider)!=='mock'){
            bd_social_state_forget($state);
            wp_safe_redirect(add_query_arg('bd_msg','social_not_configured',bd_account_url())); exit;
        }
        bd_social_render_account_page(bd_social_mock_page($provider,$state));
        return;
    }

    bd_social_state_forget($state);
    if(bd_social_login_mode($provider)!=='live'){
        wp_safe_redirect(add_query_arg('bd_msg','social_not_configured',bd_account_url())); exit;
    }
    if(bd_rate_limited('social_callback',30,60)){ wp_safe_redirect(add_query_arg('bd_msg','rate_limited',bd_account_url())); exit; }
    $code=isset($_GET['code'])?sanitize_text_field(wp_unslash((string)$_GET['code'])):'';
    if($code===''){ wp_safe_redirect(add_query_arg('bd_msg','social_failed',bd_account_url())); exit; }
    $extra=[];
    if($provider==='vk') $extra['device_id']=isset($_GET['device_id'])?sanitize_text_field(wp_unslash((string)$_GET['device_id'])):'';
    $profile=bd_social_exchange_code($provider,$code,$rec,$extra);
    if(isset($profile['error'])){
        if(function_exists('bd_audit')) bd_audit(0,'social:'.$provider,'social_failed:'.sanitize_key((string)$profile['error']),'denied');
        wp_safe_redirect(add_query_arg('bd_msg',sanitize_key((string)$profile['error']),bd_account_url())); exit;
    }
    $res=bd_social_complete_login($provider,$profile);
    if(isset($res['error'])){
        if(function_exists('bd_audit')) bd_audit(0,'social:'.$provider,'social_failed:'.sanitize_key((string)$res['error']),'denied');
        wp_safe_redirect(add_query_arg('bd_msg',sanitize_key((string)$res['error']),bd_account_url())); exit;
    }
    wp_safe_redirect(add_query_arg('bd_msg',!empty($res['created'])?'registered':'logged_in',bd_account_url('dashboard'))); exit;
}
add_action('template_redirect',function(): void {
    if((string)get_query_var('bd_social_callback')!=='1') return;
    bd_social_handle_callback();
},4);

/** Buttons for the /account/ home page. */
function bd_account_social_login_html(): string {
    $h='<div class="bd-social-login" data-bd-social-login="1">';
    $h.='<p class="bd-social-title">'.esc_html('Continue with').'</p>';
    $h.='<div class="bd-social-buttons">';
    foreach(bd_social_login_providers() as $provider){
        $label=bd_social_provider_label($provider);
        $h.='<a class="bd-btn bd-social-btn" data-bd-social-provider="'.esc_attr($provider).'" rel="nofollow" href="'.esc_url(bd_social_login_start_url($provider)).'">'.esc_html('Continue with '.$label).'</a>';
    }
    $h.='</div>';
    $mock=false;
    foreach(bd_social_login_providers() as $provider){ if(bd_social_login_mode($provider)==='mock'){ $mock=true; break; } }
    if($mock) $h.='<p class="bd-prefs-note" data-bd-social-mock="1">'.esc_html('Local test mode: Google and VK sign-in use a test profile until real credentials are set.').'</p>';
    $h.='<p class="bd-prefs-note">'.esc_html('By continuing with Google or VK, you accept the account terms and privacy policy.').'</p>';
    $h.='</div>';
    return $h;
}
