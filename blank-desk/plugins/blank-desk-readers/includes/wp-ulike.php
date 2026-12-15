<?php
/**
 * WP ULike compatibility for Blank Desk story pages.
 *
 * WP ULike adds its auto-display filter to the_content at priority 15.
 * Blank Desk replaces story content at priority 20. Move WP ULike after the
 * story renderer so articles show the vote button too.
 *
 * Native reader votes take precedence. When the native votes flag is on,
 * suppress all WP ULike auto-display controls so one page never shows both.
 */
defined('ABSPATH')||exit;

function bd_ulike_auto_display_enabled($enabled, $type=''){
    if(function_exists('bd_votes_enabled') && bd_votes_enabled()) return false;
    return $enabled;
}
add_filter('wp_ulike_enable_auto_display','bd_ulike_auto_display_enabled',99,2);

add_action('plugins_loaded', function(){
    if(!function_exists('wp_ulike_put_posts')) return;
    remove_filter('the_content','wp_ulike_put_posts',15);
    add_filter('the_content','wp_ulike_put_posts',25);
}, 30);
