<?php
/**
 * Front-end floating notice. It appears only when the Advert block or the
 * statistics tracker is on. The theme supplies the colours and fonts.
 */
declare(strict_types=1);
defined('ABSPATH')||exit;

/** Where the floating notice may show. */
function bd_atn_should_show(): bool {
    if(is_admin()) return false;
    if(defined('REST_REQUEST')&&REST_REQUEST) return false;
    if(defined('WP_CLI')&&WP_CLI) return false;
    if(function_exists('is_feed')&&is_feed()) return false;
    if(function_exists('is_preview')&&is_preview()) return false;
    if(function_exists('is_404')&&is_404()) return false;
    if(function_exists('bd_consent_allows')&&!bd_consent_allows('ads')) return false;
    $status=bd_atn_status();
    return !empty($status['warn']);
}

/** Styles and script, only on pages that show the notice. */
function bd_atn_enqueue_assets(): void {
    if(!bd_atn_should_show()) return;
    wp_enqueue_style('bd-atn-notice',BD_ATN_URL.'assets/notice.css',[],BD_ATN_VERSION);
    wp_enqueue_script('bd-atn-notice',BD_ATN_URL.'assets/notice.js',[],BD_ATN_VERSION,true);
}
add_action('wp_enqueue_scripts','bd_atn_enqueue_assets',30);

/** Link to reopen the cookie choice. */
function bd_atn_consent_url(): string {
    if(function_exists('bd_consent_reopen_url')) return (string)bd_consent_reopen_url();
    return add_query_arg('bd_consent','reopen',home_url('/'));
}

/** Advice shown in the floating window and in the admin preview. */
function bd_atn_help_html(): string {
    $steps=[
        __('Open the Chrome menu (three dots, top right) and choose <strong>Settings</strong>.','blank-desk-ad-tracker-notice'),
        __('Go to <strong>Privacy and security</strong> → <strong>Third-party cookies</strong> → select <strong>Block third-party cookies</strong>.','blank-desk-ad-tracker-notice'),
        __('Go to <strong>Privacy and security</strong> → <strong>Site settings</strong> → <strong>Additional content settings</strong> → <strong>Intrusive ads</strong> → select <strong>Block ads on sites that show intrusive or misleading ads</strong>.','blank-desk-ad-tracker-notice'),
    ];
    $badger='https://chromewebstore.google.com/detail/privacy-badger/pkehgijcmpdhfbdbbnkijodmdjhbjlgp';
    $ghostery='https://chromewebstore.google.com/detail/ghostery-tracker-ad-block/mlomiejdfkolichcflejclcbmpeaniij';

    $h='<div class="bd-atn__section">';
    $h.='<div class="bd-atn__section-head">';
    $h.='<img class="bd-atn__section-logo" src="'.esc_url(BD_ATN_URL.'assets/img/chrome.svg').'" width="28" height="28" alt="" aria-hidden="true">';
    $h.='<h3>'.esc_html__('Limit ads and tracking in Google Chrome','blank-desk-ad-tracker-notice').'</h3>';
    $h.='</div>';
    $h.='<ol class="bd-atn__steps">';
    foreach($steps as $step){
        $h.='<li>'.wp_kses($step,['strong'=>[]]).'</li>';
    }
    $h.='</ol>';
    $h.='<p class="bd-atn__fine">'.esc_html__('Shortcuts: type','blank-desk-ad-tracker-notice').' <code>chrome://settings/cookies</code> '.esc_html__('and','blank-desk-ad-tracker-notice').' <code>chrome://settings/content/ads</code> '.esc_html__('in the Chrome address bar. Chrome does not block all ads or trackers.','blank-desk-ad-tracker-notice').'</p>';
    $h.='</div>';

    $h.='<div class="bd-atn__section">';
    $h.='<h3 class="bd-atn__subhead">'.esc_html__('Block more with add-ons','blank-desk-ad-tracker-notice').'</h3>';
    $h.='<ul class="bd-atn__addons">';
    $h.='<li class="bd-atn__addon">';
    $h.='<img class="bd-atn__addon-logo" src="'.esc_url(BD_ATN_URL.'assets/img/privacy-badger.png').'" width="26" height="26" alt="" aria-hidden="true">';
    $h.='<div class="bd-atn__addon-body">';
    $h.='<p class="bd-atn__addon-title"><strong>'.esc_html__('Privacy Badger','blank-desk-ad-tracker-notice').'</strong><span class="bd-atn__tag">'.esc_html__('By EFF','blank-desk-ad-tracker-notice').'</span></p>';
    $h.='<p class="bd-atn__addon-link">'.esc_html__('Blocks hidden trackers.','blank-desk-ad-tracker-notice').' <a href="'.esc_url($badger).'" target="_blank" rel="noopener noreferrer" aria-label="'.esc_attr__('Get Privacy Badger for Chrome on the Chrome Web Store (opens in a new tab)','blank-desk-ad-tracker-notice').'">'.esc_html__('Get for Chrome','blank-desk-ad-tracker-notice').' <span aria-hidden="true">↗</span></a></p>';
    $h.='</div></li>';
    $h.='<li class="bd-atn__addon">';
    $h.='<img class="bd-atn__addon-logo" src="'.esc_url(BD_ATN_URL.'assets/img/ghostery.svg').'" width="26" height="26" alt="" aria-hidden="true">';
    $h.='<div class="bd-atn__addon-body">';
    $h.='<p class="bd-atn__addon-title"><strong>'.esc_html__('Ghostery','blank-desk-ad-tracker-notice').'</strong><span class="bd-atn__tag">'.esc_html__('By Ghostery GmbH','blank-desk-ad-tracker-notice').'</span></p>';
    $h.='<p class="bd-atn__addon-link">'.esc_html__('Blocks ads and trackers.','blank-desk-ad-tracker-notice').' <a href="'.esc_url($ghostery).'" target="_blank" rel="noopener noreferrer" aria-label="'.esc_attr__('Get Ghostery for Chrome on the Chrome Web Store (opens in a new tab)','blank-desk-ad-tracker-notice').'">'.esc_html__('Get for Chrome','blank-desk-ad-tracker-notice').' <span aria-hidden="true">↗</span></a></p>';
    $h.='</div></li>';
    $h.='</ul>';
    $h.='<p class="bd-atn__fine">'.esc_html__('Privacy Badger is an EFF add-on. Ghostery is from Ghostery GmbH. Both help protect your information across the web.','blank-desk-ad-tracker-notice').'</p>';
    $h.='</div>';

    return $h;
}

/** Inner content shared by the floating window and the admin preview. */
function bd_atn_content_html(array $status,bool $with_actions=true,bool $open_help=false): string {
    $items=[];
    if(!empty($status['advert_block']['enabled'])){
        $items[]='<li><strong>'.esc_html__('Advert block is on.','blank-desk-ad-tracker-notice').'</strong> '.esc_html__('Pages on this site can show advertising or a house advertisement.','blank-desk-ad-tracker-notice').'</li>';
    }
    if(!empty($status['tracker']['enabled'])){
        $items[]='<li><strong>'.esc_html__('Statistics tracker is on.','blank-desk-ad-tracker-notice').'</strong> '.esc_html__('StatDesk counts page views only after you allow statistics in the cookie choice. It does not store your IP address or a cookie id.','blank-desk-ad-tracker-notice').'</li>';
    }
    if($items===[]) return '';

    $h='<p class="bd-atn__eyebrow">'.esc_html__('Site notice','blank-desk-ad-tracker-notice').'</p>';
    $h.='<h2 id="bd-atn-title">'.esc_html__('Ads and tracking on this site','blank-desk-ad-tracker-notice').'</h2>';
    $h.='<p>'.esc_html__('This site uses the following:','blank-desk-ad-tracker-notice').'</p>';
    $h.='<ul class="bd-atn__list">'.implode('',$items).'</ul>';
    $h.='<details class="bd-atn__more"'.($open_help?' open':'').'>';
    $h.='<summary>'.esc_html__('How to limit ads and tracking','blank-desk-ad-tracker-notice').'</summary>';
    $h.='<div class="bd-atn__more-body">'.bd_atn_help_html().'</div>';
    $h.='</details>';
    if($with_actions){
        $link='';
        if(function_exists('bd_consent_gate')&&function_exists('bd_consent_read')){
            $link='<a class="bd-atn__link" href="'.esc_url(bd_atn_consent_url()).'">'.esc_html__('Change cookie choice','blank-desk-ad-tracker-notice').'</a>';
        }
        $h.='<div class="bd-atn__actions"><button type="button" class="bd-atn__btn" data-bd-atn-dismiss>'.esc_html__('I understand','blank-desk-ad-tracker-notice').'</button>'.$link.'</div>';
    }
    return $h;
}

/** Markup of the floating notice. Empty string when both checks are off. */
function bd_atn_notice_html(): string {
    if(!bd_atn_should_show()) return '';
    $content=bd_atn_content_html(bd_atn_status());
    if($content==='') return '';
    $h='<aside id="bd-atn-notice" class="bd-atn" role="region" aria-labelledby="bd-atn-title" data-bd-atn data-version="'.esc_attr(BD_ATN_VERSION).'" data-dismiss-days="7" hidden>';
    $h.='<button type="button" class="bd-atn__close" data-bd-atn-dismiss aria-label="'.esc_attr__('Close this notice','blank-desk-ad-tracker-notice').'">&#215;</button>';
    $h.=$content;
    $h.='</aside>';
    return $h;
}

function bd_atn_print_notice(): void {
    echo bd_atn_notice_html(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in bd_atn_notice_html().
}
add_action('wp_footer','bd_atn_print_notice',15);
