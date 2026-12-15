<?php
/**
 * MFA for administrators: TOTP (RFC 6238) with recovery codes.
 * Storage: user meta bd_mfa = [secret (base32), enabled, recovery (hashed codes)].
 * Enforcement: a logged-in administrator without a fresh bd_mfa_ok cookie is
 * sent to the /account/mfa/ challenge page on every request. A REST request
 * from the same cookie gets a 403 with code bd_mfa_required, not a redirect.
 * An application password is a separate credential and is not blocked, so
 * scripts and CI keep a way in. WordPress only offers application passwords
 * over HTTPS, or when WP_ENVIRONMENT_TYPE is local.
 *
 * The TOTP secret and the recovery codes are never put in a URL. They are held
 * for one page view in a short transient (bd_mfa_show_<user id>, 5 minutes).
 */
declare(strict_types=1);
defined('ABSPATH')||exit;

function bd_mfa_b32_encode(string $bytes): string {
    $alphabet='ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
    $bits=''; $out='';
    $n=strlen($bytes);
    for($i=0;$i<$n;$i++) $bits.=str_pad(decbin(ord($bytes[$i])),8,'0',STR_PAD_LEFT);
    $bits=str_pad($bits,(int)(ceil(strlen($bits)/5)*5),'0');
    foreach(str_split($bits,5) as $c) $out.=$alphabet[bindec($c)];
    return $out;
}
function bd_mfa_b32_decode(string $s): string {
    $alphabet='ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
    $s=strtoupper(preg_replace('/[^A-Z2-7]/','',$s)??'');
    $bits='';
    foreach(str_split($s) as $c){ $p=strpos($alphabet,$c); if($p===false) return ''; $bits.=str_pad(decbin($p),5,'0',STR_PAD_LEFT); }
    $out='';
    foreach(str_split(substr($bits,0,intdiv(strlen($bits),8)*8),8) as $b) $out.=chr(bindec($b));
    return $out;
}
/** RFC 6238 TOTP: 6 digits, 30s period, SHA-1. */
function bd_mfa_totp(string $secretB32,int $time): string {
    $key=bd_mfa_b32_decode($secretB32);
    $counter=pack('N',0).pack('N',intdiv($time,30));
    $hash=hash_hmac('sha1',$counter,$key,true);
    $o=ord($hash[19])&0x0f;
    return str_pad((string)( ( (ord($hash[$o])&0x7f)<<24 | (ord($hash[$o+1])<<16) | (ord($hash[$o+2])<<8) | ord($hash[$o+3]) ) % 1000000 ),6,'0',STR_PAD_LEFT);
}
/** Accept the current and adjacent periods. */
function bd_mfa_totp_verify(string $secretB32,string $code,int $time): bool {
    $code=str_pad(preg_replace('/[^0-9]/','',$code)??'',6,'0',STR_PAD_LEFT);
    if($code===''||strlen($code)!==6) return false;
    foreach([$time-30,$time,$time+30] as $t){
        if(hash_equals(bd_mfa_totp($secretB32,$t),$code)) return true;
    }
    return false;
}
function bd_mfa_state(int $uid): array {
    $m=get_user_meta($uid,'bd_mfa',true);
    $m=is_array($m)?$m:[];
    return ['secret'=>(string)($m['secret']??''),'enabled'=>!empty($m['enabled']),'recovery'=>is_array($m['recovery']??null)?$m['recovery']:[]];
}
function bd_mfa_generate_secret(): string { return bd_mfa_b32_encode(random_bytes(20)); }
function bd_mfa_setup_start(int $uid): array {
    $plain=''; $hashes=[];
    for($i=0;$i<5;$i++){ $c=wp_generate_password(10,false); $plain.=$c."\n"; $hashes[]=hash('sha256',$c); }
    $state=bd_mfa_state($uid);
    $state['secret']=bd_mfa_generate_secret();
    $state['enabled']=false;
    update_user_meta($uid,'bd_mfa',$state);
    bd_audit($uid,"mfa:$uid",'setup_start','ok');
    return ['secret'=>$state['secret'],'recovery_codes'=>trim($plain)];
}
function bd_mfa_enable(int $uid,string $code): array {
    $state=bd_mfa_state($uid);
    if($state['secret']===''||!bd_mfa_totp_verify($state['secret'],$code,time())) return ['error'=>'bad_code'];
    $state['enabled']=true;
    $codes=[]; $plain='';
    for($i=0;$i<5;$i++){ $c=wp_generate_password(10,false); $plain.=$c."\n"; $codes[]=hash('sha256',$c); }
    $state['recovery']=$codes;
    update_user_meta($uid,'bd_mfa',$state);
    bd_audit($uid,"mfa:$uid",'enabled','ok');
    return ['ok'=>true,'recovery_codes'=>trim($plain)];
}
function bd_mfa_try_code(int $uid,string $code): bool {
    $state=bd_mfa_state($uid);
    if(!$state['enabled']) return true;
    if(bd_mfa_totp_verify($state['secret'],$code,time())){ do_action('bd_mfa_verified',$uid); return true; }
    $plain=preg_replace('/[^a-zA-Z0-9]/','',$code)??'';
    if($plain==='') return false;
    $h=hash('sha256',$plain);
    foreach($state['recovery'] as $i=>$stored){
        if(hash_equals((string)$stored,$h)){
            unset($state['recovery'][$i]);
            update_user_meta($uid,'bd_mfa',$state);
            bd_audit($uid,"mfa:$uid",'recovery_code','ok');
            do_action('bd_mfa_verified',$uid);
            return true;
        }
    }
    do_action('bd_mfa_failed',$uid);
    return false;
}
function bd_mfa_disable(int $uid,string $code): array {
    if(!bd_mfa_try_code($uid,$code)) return ['error'=>'bad_code'];
    update_user_meta($uid,'bd_mfa',[]);
    bd_audit(0,"mfa:$uid",'disabled','ok');
    return ['ok'=>true];
}
function bd_mfa_cookie_value(int $uid): string {
    $u=get_userdata($uid); if(!$u) return '';
    return wp_hash('bd_mfa_ok:'.$uid.':'.($u->get_session_token()??''),'auth');
}
/** True when this request may continue (no MFA, or a fresh verified cookie). */
function bd_mfa_required(): bool {
    if(!is_user_logged_in()) return false;
    $uid=get_current_user_id();
    $state=bd_mfa_state($uid);
    if(!$state['enabled']) return false;
    if(isset($_COOKIE['bd_mfa_ok'])&&hash_equals(bd_mfa_cookie_value($uid),(string)$_COOKIE['bd_mfa_ok'])) return false;
    return true;
}
function bd_mfa_current_url(): string { return (is_ssl()?'https://':'http://').(($_SERVER['HTTP_HOST']??'').($_SERVER['REQUEST_URI']??'/')); }

/**
 * REST from a cookie must pass MFA too. The old code let every REST request
 * through, so an administrator with MFA on could use the API without the code.
 */
/**
 * True only when THIS request came in with HTTP Basic auth, which is how an
 * application password is sent. WP_Application_Passwords::is_in_use() is a
 * sticky site-wide option: after one app-password request it stays true and
 * would exempt every cookie request for ever. So the header is checked instead.
 */
function bd_mfa_rest_exempt(): bool {
    $user=isset($_SERVER['PHP_AUTH_USER'])?(string)$_SERVER['PHP_AUTH_USER']:'';
    $auth=(string)($_SERVER['HTTP_AUTHORIZATION']??($_SERVER['REDIRECT_HTTP_AUTHORIZATION']??''));
    $exempt=$user!==''||stripos($auth,'Basic ')===0;
    return (bool) apply_filters('bd_mfa_rest_exempt',$exempt);
}
function bd_mfa_rest_blocked(): bool {
    if(!is_user_logged_in()) return false;
    if(!bd_mfa_required()) return false;
    if(bd_mfa_rest_exempt()) return false;
    return true;
}
// Priority 200: after rest_cookie_check_errors (100), which is what sets the
// current user for a cookie request. At 20 is_user_logged_in() is still false.
// On success REST passes true down this filter, so only a WP_Error stops here.
add_filter('rest_authentication_errors',function($result){
    if(is_wp_error($result)) return $result; // an earlier authentication error wins
    if(!bd_mfa_rest_blocked()) return $result;
    return new WP_Error('bd_mfa_required','Two-factor code required. Open /account/mfa/, enter the code, then retry.',['status'=>403]);
},200);

/**
 * The requests that must not be caught by the redirect: the challenge page
 * itself and the verify POST. The query var is not parsed yet at init, so the
 * path is checked directly. Without this the page redirects to itself.
 */
function bd_mfa_self_request(): bool {
    $path=(string)parse_url((string)($_SERVER['REQUEST_URI']??''),PHP_URL_PATH);
    if($path!==''&&preg_match('#/account/mfa/?$#',$path)) return true;
    $action=isset($_POST['action'])?sanitize_key((string)$_POST['action']):'';
    return $action==='bd_mfa_verify';
}
/** True for a REST request, early enough for init (REST_REQUEST is defined later). */
function bd_mfa_is_rest_request(): bool {
    if(defined('REST_REQUEST')&&REST_REQUEST) return true;
    $path=(string)parse_url((string)($_SERVER['REQUEST_URI']??''),PHP_URL_PATH);
    if($path!==''&&preg_match('#/wp-json(/|$)#',$path)) return true;
    return isset($_GET['rest_route'])&&str_starts_with((string)$_GET['rest_route'],'/');
}

/** The MFA screen URL. It never carries a secret or a recovery code. */
function bd_mfa_screen_url(string $msg=''): string {
    $args=['page'=>'bd-mfa']; if($msg!=='') $args['bd_msg']=$msg;
    return add_query_arg($args,admin_url('admin.php'));
}

/** Hold the one-time secret or codes for the next page view. Never in a URL. */
function bd_mfa_show_once(int $uid,array $data): void {
    set_transient('bd_mfa_show_'.$uid,$data,5*MINUTE_IN_SECONDS);
}

/** Read the held secret or codes once and delete them. */
function bd_mfa_take_once(int $uid): array {
    $key='bd_mfa_show_'.$uid;
    $v=get_transient($key);
    if($v!==false) delete_transient($key);
    return is_array($v)?$v:[];
}
add_action('init',function(){
    if(is_admin()&&isset($_GET['page'])&&$_GET['page']==='bd-mfa') return;
    if(bd_mfa_required()){
        if(get_query_var('bd_mfa')==='challenge') return;              // the challenge page itself
        if(bd_mfa_self_request()) return;                               // path check: the query var is empty at init
        if(bd_mfa_is_rest_request()) return;                            // the REST filter above answers with 403
        wp_safe_redirect(home_url('/account/mfa/?next='.rawurlencode(esc_url_raw(bd_mfa_current_url()))));
        exit;
    }
},20);
add_action('admin_post_bd_mfa_verify',function(){
    check_admin_referer('bd_mfa_verify');
    $uid=get_current_user_id();
    if(!is_user_logged_in()){ wp_safe_redirect(home_url('/account/mfa/')); exit; }
    if(bd_mfa_try_code($uid,(string)($_POST['bd_mfa_code']??''))){
        $domain=(defined('COOKIE_DOMAIN')&&COOKIE_DOMAIN)?COOKIE_DOMAIN:'';
        setcookie('bd_mfa_ok',bd_mfa_cookie_value($uid),time()+12*HOUR_IN_SECONDS,'/',$domain,is_ssl(),true);
        bd_audit($uid,"mfa:$uid",'verified','ok');
        $next=esc_url_raw(sanitize_url((string)($_POST['next']??'')));
        $next=$next!==''&&str_starts_with($next,home_url('/'))?$next:admin_url();
        wp_safe_redirect($next); exit;
    }
    wp_safe_redirect(home_url('/account/mfa/')); exit;
});
add_action('admin_post_nopriv_bd_mfa_verify',function(){ wp_safe_redirect(home_url('/account/mfa/')); exit; });
add_action('init',function(){
    add_rewrite_rule('^account/mfa/?$','index.php?bd_mfa=challenge','top');
    add_filter('query_vars',function($v){ return array_merge($v,['bd_mfa']); });
},20);
add_action('template_redirect',function(){
    if(get_query_var('bd_mfa')!=='challenge') return;
    status_header(200); nocache_headers();
    $msg=isset($_GET['bd_msg'])?sanitize_key((string)$_GET['bd_msg']):'';
    $note=$msg==='bad_code'?'<p class="bd-account-note" data-bd-msg="bad_code">That code is not correct. Try again.</p>':'';
    $next=esc_url_raw(sanitize_url((string)($_GET['next']??'')));
    get_header();
    echo '<div class="bd-account"><h1>'.esc_html('Two-factor check').'</h1>'.$note
        .'<p>Enter the 6-digit code from your authenticator app, or one of your recovery codes.</p>'
        .'<form class="bd-form" method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="bd_mfa_verify">';
    wp_nonce_field('bd_mfa_verify');
    echo '<input type="hidden" name="next" value="'.esc_attr($next).'"><p><label>'.esc_html('Code').'<br><input type="text" name="bd_mfa_code" autocomplete="one-time-code" required></label></p><p><button type="submit">Verify</button></p></form></div>';
    get_footer(); exit;
},5);
