<?php
/**
 * Consent screen: banner texts, category texts, recent choices.
 * Counts only. No visitor detail is shown.
 */
declare(strict_types=1);
defined('ABSPATH')||exit;

add_action('admin_menu',function(){
    // UI phase 1: Consent is a submenu of Blank Desk. The slug and capability do not change.
    add_submenu_page('bd','Consent','Consent','manage_options','bd-consent','bd_consent_admin_page');
},20);

function bd_consent_admin_page(): void {
    if(!current_user_can('manage_options')){ wp_die('Not allowed.'); }
    if(isset($_POST['bd_consent_save'])&&check_admin_referer('bd_consent_settings')){
        bd_consent_save_settings(array_map('wp_unslash',(array)$_POST));
        echo '<div class="notice notice-success"><p>Settings saved.</p></div>';
    }
    if(isset($_POST['bd_retention_save'])&&check_admin_referer('bd_retention_settings')){
        $days=(int)($_POST['bd_retention_days']??90);
        if($days<1) $days=1; if($days>3650) $days=3650;
        update_option('bd_retention_days',$days,false);
        $level=sanitize_key((string)($_POST['bd_data_level']??'minimal'));
        if(!in_array($level,BD_CONSENT_DATA_LEVELS,true)) $level='minimal';
        update_option('bd_data_level',$level,false);
        if(function_exists('bd_consent_trim_to_level')) bd_consent_trim_to_level($level);
        echo '<div class="notice notice-success"><p>Retention and data level saved.</p></div>';
    }
    if(isset($_POST['bd_purge_now'])&&check_admin_referer('bd_retention_settings')){
        $n=0;
        if(function_exists('bd_consent_purge_old')) $n+=bd_consent_purge_old();
        if(function_exists('bd_stats_purge_old')) $n+=bd_stats_purge_old();
        if(function_exists('bd_statdesk_purge_old')) $n+=bd_statdesk_purge_old();
        echo '<div class="notice notice-success"><p>Purged '.$n.' rows.</p></div>';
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
    echo '</tbody></table><p>Consent log: 365 days. Statistics, geo and heat: '.(int)bd_retention_days().' days (shared policy). No IP, no user agent, no visitor detail.</p>';
    echo '<h2>Data retention and collection level</h2>';
    echo '<form method="post"><table class="form-table"><tbody>';
    echo '<tr><th scope="row"><label for="bd_retention_days">Retention (days)</label></th><td><input type="number" id="bd_retention_days" name="bd_retention_days" min="1" max="3650" value="'.esc_attr((string)bd_retention_days()).'"> <span class="description">Shared by statistics, country map and heatmap. Consent log keeps 365 days.</span></td></tr>';
    echo '<tr><th scope="row"><label for="bd_data_level">Data collection level</label></th><td><select id="bd_data_level" name="bd_data_level">';
    foreach(BD_CONSENT_DATA_LEVELS as $lvl){
        echo '<option value="'.esc_attr($lvl).'"'.selected(bd_data_level(),$lvl,false).'>'.esc_html($lvl).'</option>';
    }
    echo '</select> <span class="description">minimal = country + day. standard = + desk + language. full = + hour heatmap. Default is minimal; raise here for more detail.</span></td></tr>';
    echo '</tbody></table>';
    wp_nonce_field('bd_retention_settings');
    submit_button('Save retention','secondary','bd_retention_save');
    echo ' ';
    submit_button('Purge now','secondary','bd_purge_now');
    echo '</form></div>';
}
