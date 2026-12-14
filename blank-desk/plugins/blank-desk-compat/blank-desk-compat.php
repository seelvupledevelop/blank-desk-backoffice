<?php
/**
 * Plugin Name: Blank Desk Compat
 * Description: Legacy change_* shims and shortcode map.
 * Version: 0.1.0
 * Requires at least: 6.5
 * Requires PHP: 8.2
 * Author: Eclectic Edition
 * Text Domain: blank-desk-compat
 */
declare(strict_types=1);
defined('ABSPATH')||exit;

// Supported shims delegate to the new registry. Full map: docs/legacy-compatibility.md.
if(!function_exists('change_newspaper_url')){ function change_newspaper_url($a=[]){ return bd_story_url((int)($a['id']??0)); } }
if(!function_exists('change_front_plan')){ function change_front_plan($a=[]){ global $wpdb; return $wpdb->get_results($wpdb->prepare("SELECT * FROM {$wpdb->prefix}bd_placements WHERE edition=%s AND language=%s",$a['edition']??'',$a['language']??''),ARRAY_A)?:[]; } }
add_shortcode('bd_story',function($a){ return '<a href="'.esc_url(bd_story_url((int)($a['id']??0))).'">'.esc_html(get_the_title((int)($a['id']??0))).'</a>'; });
