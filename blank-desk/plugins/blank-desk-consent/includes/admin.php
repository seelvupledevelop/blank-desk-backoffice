<?php
/**
 * Consent screen: banner texts, category texts, recent choices.
 * Counts only. No visitor detail is shown.
 */
declare(strict_types=1);
defined('ABSPATH')||exit;

add_action('admin_menu',function(){
    add_menu_page('Blank Desk Consent','Consent','manage_options','bd-consent','bd_consent_admin_page','dashicons-shield',31);
},20);

function bd_consent_admin_page(): void {
    if(!current_user_can('manage_options')){ wp_die('Not allowed.'); }
    if(isset($_POST['bd_consent_save'])&&check_admin_referer('bd_consent_settings')){
        bd_consent_save_settings(array_map('wp_unslash',(array)$_POST));
        echo '<div class="notice notice-success"><p>Settings saved.</p></div>';
    }
    $s=bd_consent_settings();
    echo '<div class="wrap"><h1>Blank Desk Consent</h1>';
    echo '<p>Functional cookies always run (login, security, this choice). Statistics, ads and media run only after consent. Scripts pass the gate in <code>includes/gate.php</code> or they are not printed. A banner alone forbids nothing.</p>';
    echo '<form method="post"><table class="form-table"><tbody>';
    foreach(['banner_title'=>'Banner title','banner_text'=>'Banner text','text_statistics'=>'Statistics text','text_ads'=>'Ads text','text_media'=>'Media text','accept_all'=>'Accept all label','reject_all'=>'Reject all label','customize'=>'Customize label','save'=>'Save label'] as $key=>$label){
        echo '<tr><th scope="row"><label for="bd_'.$key.'">'.esc_html($label).'</label></th><td><input type="text" id="bd_'.$key.'" name="'.$key.'" class="regular-text" value="'.esc_attr((string)$s[$key]).'"></td></tr>';
    }
    wp_nonce_field('bd_consent_settings');
    submit_button('Save settings');
    echo '</tbody></table></form>';
    echo '<h2>Recent choices</h2><table class="widefat striped"><thead><tr><th>ID</th><th>Version</th><th>Categories</th><th>When</th></tr></thead><tbody>';
    foreach(bd_consent_log_recent() as $r){
        echo '<tr><td>'.esc_html((string)$r['id']).'</td><td>'.esc_html((string)$r['version']).'</td><td>'.esc_html((string)$r['categories']).'</td><td>'.esc_html((string)$r['created_at']).'</td></tr>';
    }
    echo '</tbody></table><p>365-day retention. No IP, no user agent, no visitor detail.</p></div>';
}
