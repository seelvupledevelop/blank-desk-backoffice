<?php
/**
 * Reader account area: /account/ (login + register), /account/dashboard/,
 * /account/lost-password/, /account/confirm/, /account/unsubscribe/.
 * Theme-neutral HTML. Works with any stock theme.
 */
declare(strict_types=1);
defined('ABSPATH')||exit;

use EclecticEdition\BlankDesk\Prefs;

function bd_account_url(string $page=''): string { return home_url('/account/'.($page!==''?$page.'/':'')); }
function bd_account_messages(): array {
    return [
        'login_required'=>'Please log in to open your dashboard.',
        'registered'=>'Your account is ready. Welcome.',
        'logged_in'=>'You are logged in.',
        'logged_out'=>'You are logged out.',
        'exists'=>'That email is already registered. Try to log in.',
        'bad_email'=>'Enter a valid email address.',
        'weak_password'=>'Use at least 8 characters for the password.',
        'no_consent'=>'Please accept the account terms.',
        'bad_login'=>'Email or password is not correct.',
        'prefs_saved'=>'Your preferences are saved in this browser.',
        'saved_added'=>'Article saved to your list.',
        'saved_removed'=>'Article removed from your saved list.',
        'saved_bad'=>'That article could not be saved.',
        'newsletter_pending'=>'Check your inbox to confirm the newsletter. The link is queued for sending.',
        'newsletter_already'=>'You are already on the newsletter list.',
        'newsletter_suppressed'=>'This address is unsubscribed. Use the newsletter form to opt in again.',
        'newsletter_confirmed'=>'Newsletter confirmed. Thank you.',
        'newsletter_unsubscribed'=>'You are unsubscribed from the newsletter. Your reader account still works.',
        'newsletter_bad_token'=>'That link is not valid or has expired.',
        'reset_queued'=>'If that email exists, a reset link is queued for sending.',
        'rate_limited'=>'Too many attempts. Wait a minute and try again.',
        'mail_failed'=>'We could not send the reset mail. The mail server may be down; please try again later.',
    ];
}

add_action('init',function(){
    add_rewrite_rule('^account/?$','index.php?bd_account=home','top');
    add_rewrite_rule('^account/dashboard/?$','index.php?bd_account=dashboard','top');
    add_rewrite_rule('^account/lost-password/?$','index.php?bd_account=lost','top');
    add_rewrite_rule('^account/confirm/?$','index.php?bd_account=confirm','top');
    add_rewrite_rule('^account/unsubscribe/?$','index.php?bd_account=unsubscribe','top');
    add_filter('query_vars',function($v){ return array_merge($v,['bd_account','bd_email','bd_token']); });
});
add_action('template_redirect',function(){
    $page=(string)get_query_var('bd_account'); if($page==='') return;
    status_header(200); nocache_headers();
    $html=bd_account_render($page);
    get_header(); echo $html; get_footer(); exit;
},5);

function bd_account_render(string $page): string {
    $msg=isset($_GET['bd_msg'])?sanitize_key((string)$_GET['bd_msg']):'';
    $note=$msg!==''?('<p class="bd-account-note" data-bd-msg="'.esc_attr($msg).'">'.esc_html(bd_account_messages()[$msg]??'').'</p>'):'';
    $prefs=bd_prefs_get();
    $wrap=function(string $inner)use($prefs){ return '<div class="bd-account" data-bd-theme="'.esc_attr($prefs['theme']).'" data-bd-lang="'.esc_attr($prefs['language']).'">'.$inner.'</div>'; };

    if($page==='confirm'||$page==='unsubscribe'){
        $email=isset($_GET['bd_email'])?sanitize_email(rawurldecode((string)$_GET['bd_email'])):'';
        $token=isset($_GET['bd_token'])?preg_replace('/[^a-f0-9]/','',(string)$_GET['bd_token']):'';
        $out=$page==='confirm'?bd_newsletter_confirm($email,(string)$token):bd_newsletter_unsubscribe($email,(string)$token);
        $key=$page==='confirm'?($out['status']==='confirmed'?'newsletter_confirmed':($out['status']==='already'?'newsletter_already':'newsletter_bad_token')):($out['status']==='unsubscribed'?'newsletter_unsubscribed':'newsletter_bad_token');
        return $wrap('<h1>'.esc_html($page==='confirm'?'Newsletter confirmation':'Newsletter unsubscribe').'</h1><p data-bd-newsletter="'.esc_attr((string)$out['status']).'">'.esc_html(bd_account_messages()[$key]).'</p><p><a href="'.esc_url(bd_account_url('dashboard')).'">'.esc_html('Open your dashboard').'</a></p>');
    }
    if($page==='lost'){
        return $wrap('<h1>'.esc_html('Reset your password').'</h1>'.$note.bd_account_lost_form());
    }
    if($page==='dashboard'){
        if(!is_user_logged_in()){ wp_safe_redirect(add_query_arg('bd_msg','login_required',bd_account_url())); exit; }
        return $wrap(bd_account_dashboard_html());
    }
    if(is_user_logged_in()){
        return $wrap('<h1>'.esc_html('Your account').'</h1><p>'.esc_html('You are logged in as '.wp_get_current_user()->display_name.'.').'</p><p><a class="bd-btn" href="'.esc_url(bd_account_url('dashboard')).'">'.esc_html('Open your dashboard').'</a></p>'.$note);
    }
    return $wrap('<h1>'.esc_html('Log in').'</h1>'.$note.bd_account_login_form().'<h2>'.esc_html('Create a reader account').'</h2>'.bd_account_register_form());
}

function bd_account_login_form(): string {
    $h='<form class="bd-form" method="post" action="'.esc_url(admin_url('admin-post.php')).'">';
    $h.='<input type="hidden" name="action" value="bd_login">';
    $h.=wp_nonce_field('bd_login','_wpnonce',true,false);
    $h.='<p><label>'.esc_html('Email or user name').'<br><input type="text" name="bd_login" required autocomplete="username"></label></p>';
    $h.='<p><label>'.esc_html('Password').'<br><input type="password" name="bd_password" required autocomplete="current-password"></label></p>';
    $h.='<p><button type="submit">'.esc_html('Log in').'</button></p></form>';
    $h.='<p class="bd-prefs-note"><a href="'.esc_url(bd_account_url('lost')).'">'.esc_html('Forgot your password?').'</a></p>';
    return $h;
}
function bd_account_register_form(): string {
    $prefs=bd_prefs_get();
    $h='<form class="bd-form" method="post" action="'.esc_url(admin_url('admin-post.php')).'">';
    $h.='<input type="hidden" name="action" value="bd_register">';
    $h.=wp_nonce_field('bd_register','_wpnonce',true,false);
    $h.='<p><label>'.esc_html('Email').'<br><input type="email" name="bd_email" required autocomplete="email"></label></p>';
    $h.='<p><label>'.esc_html('Display name').'<br><input type="text" name="bd_display_name" required></label></p>';
    $h.='<p><label>'.esc_html('Password (8 characters or more)').'<br><input type="password" name="bd_password" minlength="8" required autocomplete="new-password"></label></p>';
    $h.='<p><label><input type="checkbox" name="bd_consent" value="1" required> '.esc_html('I accept the account terms and the privacy policy.').'</label></p>';
    $h.='<p><label><input type="checkbox" name="bd_newsletter" value="1"> '.esc_html('Send me the newsletter (you confirm by email).').'</label></p>';
    $h.='<p><label>'.esc_html('Theme').'<br><select name="bd_theme">'.bd_theme_options($prefs['theme']).'</select></label></p>';
    $h.='<p><label>'.esc_html('Language').'<br><select name="bd_language">'.bd_language_options($prefs['language']).'</select></label></p>';
    $h.='<p><button type="submit">'.esc_html('Create account').'</button></p></form>';
    return $h;
}
function bd_account_lost_form(): string {
    $h='<form class="bd-form" method="post" action="'.esc_url(admin_url('admin-post.php')).'">';
    $h.='<input type="hidden" name="action" value="bd_lost">'.wp_nonce_field('bd_lost','_wpnonce',true,false);
    $h.='<p><label>'.esc_html('Your email').'<br><input type="email" name="bd_email" required></label></p>';
    $h.='<p><button type="submit">'.esc_html('Send reset link').'</button></p></form>';
    return $h;
}
function bd_mix_options(string $current): string {
    $names=['balanced'=>'Balanced (local and Global)','local'=>'Local desk first','global'=>'Global first'];
    $out=''; foreach($names as $value=>$name){ $out.='<option value="'.esc_attr($value).'"'.selected($current,$value,false).'>'.esc_html($name).'</option>'; } return $out;
}
function bd_theme_options(string $current): string {
    $out=''; foreach(Prefs::THEMES as $value=>$name){ $out.='<option value="'.esc_attr($value).'"'.selected($current,$value,false).'>'.esc_html(ucfirst($name)).'</option>'; } return $out;
}
function bd_language_options(string $current): string {
    $langs=[]; foreach(get_option('bd_editions',[]) as $e){ foreach(($e['languages']??[]) as $code=>$l){ $langs[$code]=$l['segment']??$code; } }
    if(!$langs) $langs=['en'=>'English','it'=>'Italian'];
    $out='<option value="">'.esc_html('Site default').'</option>';
    foreach($langs as $code=>$name){ $out.='<option value="'.esc_attr($code).'"'.selected($current,$code,false).'>'.esc_html($name).'</option>'; }
    return $out;
}

function bd_account_dashboard_html(): string {
    $uid=get_current_user_id(); $u=wp_get_current_user(); $access=bd_reader_access($uid); $prefs=bd_prefs_get();
    $row=bd_newsletter_row($u->user_email); $nl=$row['status']??'none';
    $h='<h1>'.esc_html('Your dashboard').'</h1>';
    $h.='<p class="bd-reader-name" data-bd-reader="'.esc_attr($u->display_name).'">'.esc_html($u->display_name).'</p>';
    $h.='<p class="bd-plan" data-bd-access="'.esc_attr($access['access']).'" data-bd-plan="'.esc_attr((string)$access['plan']).'">'.esc_html(bd_plan_label($uid)).'</p>';
    if($access['access']==='paid') $h.='<p class="bd-prefs-note">'.esc_html('You can read every story in full.').'</p>';
    elseif($access['access']==='expired') $h.='<p class="bd-prefs-note">'.esc_html('Your subscription ended. Renew to read full stories again.').'</p>';
    else $h.='<p class="bd-prefs-note">'.esc_html('Free account: you read the teaser of paid stories.').'</p>';

    $h.='<h2>'.esc_html('Look and language').'</h2>';
    $h.='<form class="bd-form" method="post" action="'.esc_url(admin_url('admin-post.php')).'">';
    $h.='<input type="hidden" name="action" value="bd_prefs">'.wp_nonce_field('bd_prefs','_wpnonce',true,false);
    $h.='<p><label>'.esc_html('Theme').'<br><select name="bd_theme">'.bd_theme_options($prefs['theme']).'</select></label></p>';
    $h.='<p><label>'.esc_html('Language').'<br><select name="bd_language">'.bd_language_options($prefs['language']).'</select></label></p>';
    $h.='<p><label>'.esc_html('Home edition').'<br><input type="text" name="bd_edition" value="'.esc_attr($prefs['edition']).'" placeholder="rome"></label></p>';
    $h.='<p><label>'.esc_html('Local to Global news mix').'<br><select name="bd_mix">'.bd_mix_options($prefs['mix']).'</select></label></p>';
    $h.='<p><button type="submit">'.esc_html('Save preferences').'</button></p></form>';
    $h.='<p class="bd-prefs-note" data-bd-prefs="'.esc_attr($prefs['theme'].'|'.$prefs['language']).'">'.esc_html('Saved in this browser: theme '.Prefs::themeName($prefs['theme']).($prefs['language']!==''?', language '.$prefs['language']:'')).'</p>';
    $h.='<h2>'.esc_html('Saved articles').'</h2>';
    $saved=function_exists('bd_saved_list')?bd_saved_list($uid):[];
    if(!$saved) $h.='<p>'.esc_html('No saved articles yet.').'</p>';
    else {
        $h.='<ul class="bd-saved">';
        foreach($saved as $row){
            $h.='<li><a href="'.esc_url((string)$row['url']).'">'.esc_html((string)$row['title']).'</a>';
            $h.=' <form method="post" action="'.esc_url(admin_url('admin-post.php')).'" style="display:inline"><input type="hidden" name="action" value="bd_saved"><input type="hidden" name="story_id" value="'.(int)$row['id'].'">'.wp_nonce_field('bd_saved','_wpnonce',true,false).'<button type="submit">'.esc_html('Remove').'</button></form></li>';
        }
        $h.='</ul>';
    }

    $h.='<h2>'.esc_html('Newsletter').'</h2>';
    $h.='<p class="bd-newsletter-status" data-bd-newsletter="'.esc_attr($nl).'">'.esc_html('Status: '.$nl).'</p>';
    if($nl!=='confirmed'){
        $h.='<form class="bd-form" method="post" action="'.esc_url(admin_url('admin-post.php')).'">';
        $h.='<input type="hidden" name="action" value="bd_newsletter">'.wp_nonce_field('bd_newsletter','_wpnonce',true,false);
        $h.='<input type="hidden" name="bd_email" value="'.esc_attr($u->user_email).'">';
        $h.='<p><label>'.esc_html('Language').'<br><select name="bd_language">'.bd_language_options($prefs['language']).'</select></label></p>';
        $h.='<p><button type="submit">'.esc_html($nl==='unsubscribed'?'Subscribe again':'Subscribe to the newsletter').'</button></p></form>';
    }
    if(function_exists('bd_billing_checkout')){
        $prices=bd_stripe_config()['prices']??[];
        if(!empty($_GET['bd_checkout'])){
            $co=sanitize_key((string)$_GET['bd_checkout']);
            $h.='<p class="bd-billing-note" data-bd-checkout="'.esc_attr($co).'">'.esc_html($co==='paid'?'Payment received. Full access is on once the webhook lands.':($co==='cancelled'?'Checkout cancelled.':'Checkout failed. Try again or write to us.')).'</p>';
        }
        if($access['access']==='paid'){
            $h.='<form class="bd-form" method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="bd_manage">'.wp_nonce_field('bd_manage');
            $h.='<p><button type="submit">'.esc_html('Manage subscription').'</button></p></form>';
        } elseif($prices){
            $h.='<form class="bd-form" method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="bd_buy">'.wp_nonce_field('bd_buy');
            $h.='<p><label>'.esc_html('Buy a plan').'<br><select name="plan">';
            foreach($prices as $plan=>$cents) $h.='<option value="'.esc_attr($plan).'">'.esc_html($plan).' ('.esc_html((string)$cents).' cents)</option>';
            $h.='</select></label></p><p><button type="submit">'.esc_html('Pay').'</button></p></form>';
        }
    }
    $h.='<p><a href="'.esc_url(wp_logout_url(add_query_arg('bd_msg','logged_out',bd_account_url()))).'">'.esc_html('Log out').'</a></p>';
    return $h;
}

// --- Handlers. All POST to admin-post.php. ---
function bd_rate_limited(string $bucket,int $max=10,int $window=60,string $target=''): bool {
    $key='bd_rl_'.$bucket.'_'.md5((string)($_SERVER['REMOTE_ADDR']??'cli'));
    $hit=get_transient($key);
    if($hit!==false && (int)$hit>=$max){
        if(function_exists('bd_audit')) bd_audit(get_current_user_id(),'rate:'.$bucket.($target!==''?':'.substr($target,0,100):''),'rate_limited','denied');
        return true;
    }
    set_transient($key,(int)$hit+1,$window); return false;
}
function bd_register_reader(array $in): array {
    $email=sanitize_email((string)($in['email']??''));
    $password=(string)($in['password']??'');
    $name=sanitize_text_field((string)($in['display_name']??''));
    if(!is_email($email)) return ['error'=>'bad_email'];
    if(strlen($password)<8) return ['error'=>'weak_password'];
    if(empty($in['consent'])) return ['error'=>'no_consent'];
    if(get_user_by('email',$email)) return ['error'=>'exists'];
    $uid=wp_insert_user(['user_login'=>bd_unique_login($email),'user_email'=>$email,'user_pass'=>$password,'display_name'=>$name!==''?$name:'Reader','role'=>'subscriber']);
    if(is_wp_error($uid)) return ['error'=>'bad_email'];
    bd_consent_record($email,'terms','v1',(int)$uid);
    update_user_meta((int)$uid,'bd_plan','free'); update_user_meta((int)$uid,'bd_subscription_status','none');
    update_user_meta((int)$uid,'bd_last_login',current_time('mysql'));
    bd_prefs_save(['theme'=>(string)($in['theme']??'1'),'language'=>(string)($in['language']??''),'edition'=>(string)($in['edition']??'')],(int)$uid);
    $nl=null; if(!empty($in['newsletter'])) $nl=bd_newsletter_subscribe($email,(string)($in['edition']??''),(string)($in['language']??''),(int)$uid);
    bd_audit((int)$uid,"reader:$uid",'register','ok');
    return ['user_id'=>(int)$uid,'email'=>$email,'newsletter'=>$nl];
}
function bd_unique_login(string $email): string {
    $base=sanitize_user(strstr($email,'@',true)?:$email,true); if($base==='') $base='reader';
    $login=$base; $i=1; while(username_exists($login)){ $i++; $login=$base.$i; } return $login;
}
function bd_login_reader(string $login,string $password): array {
    if(bd_rate_limited('login',10,60,substr(sanitize_text_field($login),0,100))) return ['error'=>'rate_limited'];
    $user=wp_authenticate($login,$password);
    if(is_wp_error($user)){
        if(function_exists('bd_audit')) bd_audit(0,'login:'.substr(sanitize_text_field($login),0,100),'login_failed','denied');
        return ['error'=>'bad_login'];
    }
    wp_set_current_user($user->ID); wp_set_auth_cookie($user->ID,true);
    update_user_meta($user->ID,'bd_last_login',current_time('mysql'));
    if(!isset($_COOKIE[Prefs::COOKIE])){ $saved=get_user_meta($user->ID,'bd_prefs',true); if(is_array($saved)&&$saved) bd_prefs_cookie($saved); }
    bd_audit($user->ID,"reader:{$user->ID}",'login','ok');
    return ['user_id'=>(int)$user->ID];
}
function bd_send_password_reset(string $email): bool {
    $u=get_user_by('email',sanitize_email($email)); if(!$u) return false;
    $key=get_password_reset_key($u); if(is_wp_error($key)) return false;
    $link=network_site_url('wp-login.php?action=rp&key='.$key.'&login='.rawurlencode($u->user_login),'login');
    $html=bd_mail_wrap('Reset your password',
        '<p>Hello '.esc_html($u->display_name).',</p><p>Use the button below to choose a new password.</p>'
        .'<p><a href="'.esc_url($link).'" style="display:inline-block;padding:10px 16px;background:#0b5cad;color:#fff;text-decoration:none">Choose a new password</a></p>'
        .'<p>If the button does not work, open this link:<br>'.esc_html($link).'</p>'
        .'<p>If you did not ask for this, you can ignore this email.</p>');
    $text="Reset your password: $link\n";
    $mail=bd_mail_outbox('password_reset',$u->user_email,'Reset your password',$text,$html,['email'=>$u->user_email,'link'=>$link]);
    return $mail['ok'];
}
function bd_queue_password_reset(string $email): bool { return bd_send_password_reset($email); }
function bd_handle_register(): void {
    check_admin_referer('bd_register');
    if(bd_rate_limited('register',10)){ wp_safe_redirect(add_query_arg('bd_msg','rate_limited',bd_account_url())); exit; }
    $out=bd_register_reader([
        'email'=>$_POST['bd_email']??'',
        'password'=>$_POST['bd_password']??'',
        'display_name'=>$_POST['bd_display_name']??'',
        'consent'=>$_POST['bd_consent']??'',
        'newsletter'=>$_POST['bd_newsletter']??'',
        'theme'=>$_POST['bd_theme']??'1',
        'language'=>$_POST['bd_language']??'',
        'edition'=>$_POST['bd_edition']??'',
    ]);
    if(isset($out['error'])){ wp_safe_redirect(add_query_arg('bd_msg',$out['error'],bd_account_url())); exit; }
    wp_set_current_user($out['user_id']); wp_set_auth_cookie($out['user_id'],true);
    $msg=(is_array($out['newsletter']??null) && ($out['newsletter']['status']??'')==='pending')?'registered':'registered';
    wp_safe_redirect(add_query_arg('bd_msg',$msg,bd_account_url('dashboard'))); exit;
}
function bd_handle_login(): void {
    check_admin_referer('bd_login');
    $out=bd_login_reader((string)($_POST['bd_login']??''),(string)($_POST['bd_password']??''));
    if(isset($out['error'])){ wp_safe_redirect(add_query_arg('bd_msg',$out['error'],bd_account_url())); exit; }
    wp_safe_redirect(add_query_arg('bd_msg','logged_in',bd_account_url('dashboard'))); exit;
}
function bd_handle_logout(): void {
    check_admin_referer('bd_logout');
    wp_logout();
    wp_safe_redirect(add_query_arg('bd_msg','logged_out',bd_account_url())); exit;
}
function bd_handle_lost(): void {
    check_admin_referer('bd_lost');
    $email=sanitize_email((string)($_POST['bd_email']??''));
    if(bd_rate_limited('password_reset',20,60,$email)){ wp_safe_redirect(add_query_arg('bd_msg','rate_limited',bd_account_url('lost'))); exit; }
    $user_exists=get_user_by('email',$email)!==false;
    $sent=bd_queue_password_reset($email);
    if($user_exists&&!$sent){ wp_safe_redirect(add_query_arg('bd_msg','mail_failed',bd_account_url('lost'))); exit; }
    wp_safe_redirect(add_query_arg('bd_msg','reset_queued',bd_account_url('lost'))); exit;
}
function bd_handle_newsletter(): void {
    check_admin_referer('bd_newsletter');
    $email=(string)($_POST['bd_email']??(is_user_logged_in()?wp_get_current_user()->user_email:''));
    if(bd_rate_limited('newsletter',10,60,$email)){ wp_safe_redirect(add_query_arg('bd_msg','rate_limited',bd_account_url('dashboard'))); exit; }
    $out=bd_newsletter_subscribe($email,(string)($_POST['bd_edition']??''),(string)($_POST['bd_language']??''),get_current_user_id());
    $msg=match($out['status']){ 'pending'=>'newsletter_pending','already'=>'newsletter_already','suppressed'=>'newsletter_suppressed',default=>'bad_email' };
    wp_safe_redirect(add_query_arg('bd_msg',$msg,is_user_logged_in()?bd_account_url('dashboard'):bd_account_url())); exit;
}
add_action('admin_post_bd_register','bd_handle_register');
add_action('admin_post_nopriv_bd_register','bd_handle_register');
add_action('admin_post_bd_login','bd_handle_login');
add_action('admin_post_nopriv_bd_login','bd_handle_login');
add_action('admin_post_bd_logout','bd_handle_logout');
add_action('admin_post_nopriv_bd_logout','bd_handle_logout');
add_action('admin_post_bd_lost','bd_handle_lost');
add_action('admin_post_nopriv_bd_lost','bd_handle_lost');
add_action('admin_post_bd_newsletter','bd_handle_newsletter');
add_action('admin_post_nopriv_bd_newsletter','bd_handle_newsletter');
add_action('wp_login',function($login,$user){ update_user_meta($user->ID,'bd_last_login',current_time('mysql')); },10,2);
