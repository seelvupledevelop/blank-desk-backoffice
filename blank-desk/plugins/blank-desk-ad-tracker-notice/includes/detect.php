<?php
/**
 * Detection: is the Advert block enabled, and is the statistics tracker on?
 * The checks read the real switches of the installed Blank Desk plugins.
 */
declare(strict_types=1);
defined('ABSPATH')||exit;

/** Is a plugin active on this site or on the network? */
function bd_atn_plugin_active(string $file): bool {
    $active=(array)get_option('active_plugins',[]);
    if(in_array($file,$active,true)) return true;
    if(is_multisite()){
        $network=(array)get_site_option('active_sitewide_plugins',[]);
        if(isset($network[$file])) return true;
    }
    return false;
}

/**
 * Status of the Advert block (change/blocks-ad) from Blank Desk Blocks.
 * It is on when the Blocks plugin is active, the block is registered and the
 * block is not switched off on the Layout blocks screen.
 */
function bd_atn_advert_block_status(): array {
    $active=bd_atn_plugin_active('blank-desk-blocks/blank-desk-blocks.php');
    $off=false;
    if(function_exists('ChangeBlocks\\block_is_off')){
        $off=(bool)call_user_func('ChangeBlocks\\block_is_off','change/blocks-ad');
    } else {
        $list=get_option('change_blocks_off',[]);
        $off=is_array($list)&&in_array('change/blocks-ad',$list,true);
    }
    $available=false;
    if($active){
        if(class_exists('WP_Block_Type_Registry')){
            $available=WP_Block_Type_Registry::get_instance()->is_registered('change/blocks-ad');
        }
        if(!$available&&function_exists('ChangeBlocks\\block_specs')){
            $specs=call_user_func('ChangeBlocks\\block_specs');
            $available=is_array($specs)&&isset($specs['change/blocks-ad']);
        }
    }
    $enabled=$active&&!$off&&$available;
    if(!$active){
        $detail='Blank Desk Blocks is not active, so the Advert block is off.';
    } elseif($off){
        $detail='The Advert block is switched off on the Layout blocks screen.';
    } elseif(!$available){
        $detail='Blank Desk Blocks is active, but the Advert block is not registered.';
    } else {
        $detail='The Advert block is on. Pages can show advertising or a house advertisement.';
    }
    $enabled=(bool)apply_filters('bd_atn_advert_block_enabled',$enabled,$active,$off,$available);
    $detail=(string)apply_filters('bd_atn_advert_block_detail',$detail,$enabled);
    return [
        'key'=>'advert_block',
        'label'=>'Advert block',
        'enabled'=>$enabled,
        'detail'=>$detail,
    ];
}

/**
 * Status of the statistics tracker (Blank Desk StatDesk).
 * StatDesk fails closed without the consent gate, so the tracker is on only
 * when the plugin, the consent gate and the beacon script are present.
 */
function bd_atn_tracker_status(): array {
    $active=bd_atn_plugin_active('blank-desk-statdesk/blank-desk-statdesk.php');
    $gate=function_exists('bd_consent_gate')&&function_exists('bd_consent_allows')&&function_exists('bd_consent_settings');
    $asset=false;
    if(defined('BD_STATDESK_FILE')){
        $asset=is_readable(dirname((string)BD_STATDESK_FILE).'/assets/statdesk.js');
    }
    $enabled=$active&&$gate&&$asset;
    if(!$active){
        $detail='The statistics tracker (StatDesk) is not active.';
    } elseif(!$gate){
        $detail='StatDesk is active, but the consent gate is missing, so no tracker runs.';
    } elseif(!$asset){
        $detail='StatDesk is active, but the tracker script is missing.';
    } else {
        $detail='The statistics tracker (StatDesk) is on. It sends an anonymous page view only after the reader allows statistics.';
    }
    $enabled=(bool)apply_filters('bd_atn_tracker_enabled',$enabled,$active,$gate,$asset);
    $detail=(string)apply_filters('bd_atn_tracker_detail',$detail,$enabled);
    return [
        'key'=>'tracker',
        'label'=>'Statistics tracker',
        'enabled'=>$enabled,
        'detail'=>$detail,
    ];
}

/** Both checks and the final warning flag. */
function bd_atn_status(): array {
    $ad=bd_atn_advert_block_status();
    $tracker=bd_atn_tracker_status();
    return [
        'advert_block'=>$ad,
        'tracker'=>$tracker,
        'warn'=>!empty($ad['enabled'])||!empty($tracker['enabled']),
    ];
}
