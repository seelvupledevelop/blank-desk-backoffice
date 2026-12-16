<?php
/**
 * Admin status page and warning notice for site users.
 */
declare(strict_types=1);
defined('ABSPATH')||exit;

add_action('admin_menu','bd_atn_admin_menu',21);
add_action('admin_enqueue_scripts','bd_atn_admin_assets');
add_action('admin_notices','bd_atn_admin_notice');
add_action('admin_init','bd_atn_dismiss_setup_advice');

function bd_atn_admin_menu(): void {
    $title='Ad & Tracker'; $cap='manage_options'; $slug='bd-ad-tracker-notice';
    if(function_exists('bd_admin_page')){
        add_submenu_page('bd',$title,$title,$cap,$slug,'bd_atn_admin_page');
    } else {
        add_menu_page($title,$title,$cap,$slug,'bd_atn_admin_page','dashicons-warning',59);
    }
}

function bd_atn_admin_assets(string $hook): void {
    if(!str_contains($hook,'bd-ad-tracker-notice')) return;
    wp_enqueue_style('bd-atn-notice',BD_ATN_URL.'assets/notice.css',[],BD_ATN_VERSION);
    wp_enqueue_style('bd-atn-admin',BD_ATN_URL.'assets/admin.css',['bd-atn-notice'],BD_ATN_VERSION);
}

/** Dismiss the one-time setup advice for the current admin. */
function bd_atn_dismiss_setup_advice(): void {
    if(!is_user_logged_in()||!current_user_can('manage_options')) return;
    if(!isset($_GET['bd_atn_dismiss_setup'])) return;
    $nonce=isset($_GET['_wpnonce'])&&is_string($_GET['_wpnonce'])?sanitize_text_field(wp_unslash($_GET['_wpnonce'])):'';
    if(!wp_verify_nonce($nonce,'bd_atn_dismiss_setup')) return;
    update_user_meta(get_current_user_id(),'bd_atn_setup_advice_dismissed',1);
    wp_safe_redirect(remove_query_arg(['bd_atn_dismiss_setup','_wpnonce']));
    exit;
}

/** Warning notice for logged-in site users on admin screens. */
function bd_atn_admin_notice(): void {
    if(!current_user_can('manage_options')) return;
    $screen=function_exists('get_current_screen')?get_current_screen():null;
    if($screen&&str_contains((string)$screen->id,'bd-ad-tracker-notice')) return;
    $status=bd_atn_status();
    if(empty($status['warn'])) return;
    $on=[];
    if(!empty($status['advert_block']['enabled'])) $on[]='the Advert block';
    if(!empty($status['tracker']['enabled'])) $on[]='the statistics tracker';
    if($on===[]) return;
    $verb=count($on)>1?'are':'is';
    echo '<div class="notice notice-warning is-dismissible"><p><strong>'.esc_html__('Ad & tracker notice:','blank-desk-ad-tracker-notice').'</strong> '
        .esc_html(implode(' and ',$on)).' '.esc_html($verb).' '.esc_html__('on. Readers see a floating notice on the front end.','blank-desk-ad-tracker-notice')
        .' <a href="'.esc_url(admin_url('admin.php?page=bd-ad-tracker-notice')).'">'.esc_html__('Open status','blank-desk-ad-tracker-notice').'</a></p></div>';
    if(get_user_meta(get_current_user_id(),'bd_atn_setup_advice_dismissed',true)) return;
    $dismiss=wp_nonce_url(add_query_arg('bd_atn_dismiss_setup','1'),'bd_atn_dismiss_setup');
    echo '<div class="notice notice-info"><p><strong>'.esc_html__('Setup advice:','blank-desk-ad-tracker-notice').'</strong> '
        .esc_html__('This website has ads or tracking on. If this website should not use them, turn off the Advert block and the statistics tracker.','blank-desk-ad-tracker-notice')
        .' <a href="'.esc_url(admin_url('admin.php?page=change-blocks')).'">'.esc_html__('Layout blocks','blank-desk-ad-tracker-notice').'</a>'
        .' · <a href="'.esc_url(admin_url('admin.php?page=bd-consent')).'">'.esc_html__('Consent','blank-desk-ad-tracker-notice').'</a>'
        .' · <a href="'.esc_url($dismiss).'">'.esc_html__('Dismiss this advice','blank-desk-ad-tracker-notice').'</a></p></div>';
}

/** Status screen. */
function bd_atn_admin_page(): void {
    if(!current_user_can('manage_options')){
        wp_die(esc_html__('Not allowed.','blank-desk-ad-tracker-notice'),'',['response'=>403]);
    }
    $status=bd_atn_status();
    $rows=[$status['advert_block'],$status['tracker']];
    echo '<div class="wrap bd-atn-admin">';
    echo '<h1>'.esc_html__('Ad & Tracker Notice','blank-desk-ad-tracker-notice').'</h1>';
    echo '<p class="bd-atn-lede">'.esc_html__('This plugin checks if the Advert block and the statistics tracker are on. When either one is on, readers see a floating notice in the active site theme.','blank-desk-ad-tracker-notice').'</p>';
    if(empty($status['warn'])){
        echo '<div class="notice notice-success inline"><p>'.esc_html__('Both checks are off. No floating notice is shown.','blank-desk-ad-tracker-notice').'</p></div>';
    } else {
        echo '<div class="notice notice-warning inline"><p>'.esc_html__('The floating notice is on because at least one check is on.','blank-desk-ad-tracker-notice').'</p></div>';
    }
    echo '<div class="bd-atn-cards">';
    foreach($rows as $row){
        $on=!empty($row['enabled']);
        echo '<div class="bd-atn-card'.($on?' is-on':' is-off').'">';
        echo '<span class="bd-atn-badge">'.esc_html($on?__('On','blank-desk-ad-tracker-notice'):__('Off','blank-desk-ad-tracker-notice')).'</span>';
        echo '<h2>'.esc_html((string)$row['label']).'</h2>';
        echo '<p>'.esc_html((string)$row['detail']).'</p>';
        echo '</div>';
    }
    echo '</div>';
    echo '<h2>'.esc_html__('What the reader sees','blank-desk-ad-tracker-notice').'</h2>';
    echo '<p>'.esc_html__('The notice sits in the bottom-right corner on top of the page. It lists what is on and has an expandable "How to limit ads and tracking" section with Chrome settings and two add-ons. It has a close button, closes with Escape, and stays hidden for 7 days on that device. It uses the active theme colours and fonts.','blank-desk-ad-tracker-notice').'</p>';
    echo '<div class="bd-atn bd-atn-preview">';
    echo bd_atn_content_html($status,false,true); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in bd_atn_content_html().
    echo '</div>';
    echo '<h2>'.esc_html__('Where to change the checks','blank-desk-ad-tracker-notice').'</h2><ul>';
    echo '<li><a href="'.esc_url(admin_url('admin.php?page=change-blocks')).'">'.esc_html__('Layout blocks','blank-desk-ad-tracker-notice').'</a> '.esc_html__('has the Advert block switch.','blank-desk-ad-tracker-notice').'</li>';
    echo '<li><a href="'.esc_url(admin_url('admin.php?page=bd-ads')).'">'.esc_html__('Ads','blank-desk-ad-tracker-notice').'</a> '.esc_html__('controls ad slots and placements.','blank-desk-ad-tracker-notice').'</li>';
    echo '<li><a href="'.esc_url(admin_url('admin.php?page=bd-statdesk')).'">'.esc_html__('Statistics','blank-desk-ad-tracker-notice').'</a> '.esc_html__('shows the StatDesk screen.','blank-desk-ad-tracker-notice').'</li>';
    echo '<li><a href="'.esc_url(admin_url('admin.php?page=bd-consent')).'">'.esc_html__('Consent','blank-desk-ad-tracker-notice').'</a> '.esc_html__('controls the statistics choice.','blank-desk-ad-tracker-notice').'</li>';
    echo '</ul>';
    echo '</div>';
}
