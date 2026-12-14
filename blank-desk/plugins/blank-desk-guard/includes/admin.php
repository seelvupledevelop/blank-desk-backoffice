<?php
/**
 * Desk admin: MFA setup, enable, disable and recovery codes.
 * The setup page lives under the Blank Desk menu (manage_options only).
 */
declare(strict_types=1);
defined('ABSPATH')||exit;

add_action('admin_menu',function(){ add_submenu_page('bd','MFA','MFA','manage_options','bd-mfa','bd_admin_mfa'); });

add_action('admin_post_bd_mfa_setup',function(){
    check_admin_referer('bd_mfa_setup');
    $uid=get_current_user_id();
    $r=bd_mfa_setup_start($uid);
    bd_mfa_show_once($uid,['secret'=>$r['secret'],'codes'=>$r['recovery_codes']]);
    wp_safe_redirect(bd_mfa_screen_url('setup')); exit;
});
add_action('admin_post_bd_mfa_enable',function(){
    check_admin_referer('bd_mfa_enable');
    $uid=get_current_user_id();
    $r=bd_mfa_enable($uid,(string)($_POST['bd_mfa_code']??''));
    if(isset($r['error'])){ wp_safe_redirect(bd_mfa_screen_url('bad_code')); exit; }
    bd_mfa_show_once($uid,['codes'=>$r['recovery_codes']]);
    wp_safe_redirect(bd_mfa_screen_url('enabled')); exit;
});
add_action('admin_post_bd_mfa_disable',function(){
    check_admin_referer('bd_mfa_disable');
    $r=bd_mfa_disable(get_current_user_id(),(string)($_POST['bd_mfa_code']??''));
    wp_safe_redirect(bd_mfa_screen_url(isset($r['error'])?'bad_code':'disabled')); exit;
});

function bd_admin_mfa(): void {
    if(!current_user_can('manage_options')) return;
    $uid=get_current_user_id();
    $state=bd_mfa_state($uid);
    echo '<div class="wrap"><h1>Two-factor authentication</h1>';
    $msg=isset($_GET['bd_msg'])?sanitize_key((string)$_GET['bd_msg']):'';
    // The secret and the codes come from a one-view transient, never from the URL.
    $shown=in_array($msg,['setup','enabled'],true)?bd_mfa_take_once($uid):[];
    if($msg==='enabled'||$msg==='setup'){
        $codes=(string)($shown['codes']??'');
        if($codes===''){
            echo '<div class="notice notice-warning"><p>The recovery codes were shown once and the 5 minute window has passed. Start setup again to get new ones.</p></div>';
        } else {
            echo '<div class="notice notice-success"><p>Save these recovery codes now. They are shown once and cannot be read again.</p><pre>'.esc_html($codes).'</pre></div>';
        }
    }
    if($msg==='setup'){
        $secret=(string)($shown['secret']??'');
        if($secret!=='') echo '<p>Secret: <code>'.esc_html($secret).'</code>. Enter it in your authenticator app, then confirm with the current code.</p>';
    }
    if($msg==='bad_code') echo '<div class="notice notice-error"><p>That code is not correct.</p></div>';
    if($state['enabled']){
        echo '<p><strong>On.</strong> '.count($state['recovery']).' recovery code(s) left.</p>';
        echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="bd_mfa_disable">'; wp_nonce_field('bd_mfa_disable');
        echo '<p><input type="text" name="bd_mfa_code" placeholder="current code" required> <button class="button button-primary">Turn off</button></p></form>';
    } else {
        echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="bd_mfa_setup">'; wp_nonce_field('bd_mfa_setup');
        echo '<p><button class="button button-primary">Start setup</button></p></form>';
        if($state['secret']!==''){
            echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="bd_mfa_enable">'; wp_nonce_field('bd_mfa_enable');
            echo '<p><input type="text" name="bd_mfa_code" placeholder="current code" required> <button class="button">Confirm and turn on</button></p></form>';
        }
    }
    echo '<p class="description">MFA checks a 6-digit code from an authenticator app on every request, with single-use recovery codes as the fallback. The secret is stored in your user meta; it never leaves the site.</p></div>';
}
