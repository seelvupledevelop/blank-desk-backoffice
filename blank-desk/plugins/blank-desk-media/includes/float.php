<?php
/**
 * Floating picture or SVG when a reader opens an article, and the floating video window (BD-607).
 *
 * Behaviour:
 *   - Single `bd_story` only. Nothing on the home page, a desk page, an archive or a feed.
 *   - One picture, bottom corner, shown for 3, 5 or 10 seconds (option `bd_float_seconds`, default 5).
 *   - A close button with an accessible label, Escape closes it, and it shows once per session.
 *   - `prefers-reduced-motion: reduce` hides it. Nothing shows when the option is off.
 *   - The video window is a small panel with a play link that opens the video URL in a new tab.
 *   - No theme file: the plugin owns float.css and float.js.
 */
declare(strict_types=1);
defined('ABSPATH')||exit;

/** Show time in seconds. Anything but 3, 5 or 10 falls back to 5. */
function bd_float_seconds(): int {
    $s=(int)get_option('bd_float_seconds',5);
    return in_array($s,[3,5,10],true)?$s:5;
}

function bd_float_active(): bool {
    return (bool)get_option('bd_float_active',false)&&get_option('bd_float_image','')!=='';
}

/** Only http and https URLs are used, so a stored value cannot inject a javascript: link. */
function bd_float_safe_url(string $url): string {
    $url=trim($url);
    if($url==='') return '';
    $scheme=strtolower((string)wp_parse_url($url,PHP_URL_SCHEME));
    return in_array($scheme,['http','https'],true)?$url:'';
}

/** The picture: an attachment id, or a URL to an image or SVG. */
function bd_float_image(): array {
    $raw=trim((string)get_option('bd_float_image',''));
    if($raw==='') return ['url'=>'','width'=>0,'height'=>0,'alt'=>'','svg'=>false];
    if(ctype_digit($raw)){
        $id=(int)$raw;
        $url=(string)wp_get_attachment_image_url($id,'large');
        if($url==='') return ['url'=>'','width'=>0,'height'=>0,'alt'=>'','svg'=>false];
        $meta=wp_get_attachment_metadata($id);
        $width=(int)($meta['width']??0); $height=(int)($meta['height']??0);
        return ['url'=>$url,'width'=>$width>0?$width:320,'height'=>$height>0?$height:180,'alt'=>(string)get_post_meta($id,'_wp_attachment_image_alt',true),'svg'=>preg_match('/\.svg$/i',$url)===1];
    }
    $url=bd_float_safe_url($raw);
    if($url==='') return ['url'=>'','width'=>0,'height'=>0,'alt'=>'','svg'=>false];
    // A plain URL carries no size. Use one fixed box so the picture cannot shift the page.
    return ['url'=>$url,'width'=>320,'height'=>180,'alt'=>'','svg'=>preg_match('/\.svg(\?|$)/i',$url)===1];
}

function bd_float_video_url(): string {
    return bd_float_safe_url((string)get_option('bd_float_video_url',''));
}

/** Markup for the floating picture. Empty string when the option is off or the URL is bad. */
function bd_float_html(): string {
    if(!bd_float_active()) return '';
    $img=bd_float_image(); if($img['url']==='') return '';
    $seconds=bd_float_seconds();
    // Inline SVG files are shown through <img>, so no script and no markup from the file reaches the page.
    $h='<div class="bd-float" data-seconds="'.esc_attr((string)$seconds).'" hidden>';
    $h.='<button type="button" class="bd-float-close" aria-label="'.esc_attr__('Close the picture','blank-desk-media').'">&#215;</button>';
    $h.='<img src="'.esc_url($img['url']).'" width="'.esc_attr((string)$img['width']).'" height="'.esc_attr((string)$img['height']).'" alt="'.esc_attr($img['alt']).'" loading="lazy" decoding="async">';
    $h.='</div>';
    return $h;
}

/** Markup for the floating video window. Empty string when no video URL is set. */
function bd_float_video_html(): string {
    $url=bd_float_video_url(); if($url==='') return '';
    $h='<aside class="bd-float-video" aria-label="'.esc_attr__('Video','blank-desk-media').'">';
    $h.='<a class="bd-float-video-open" href="'.esc_url($url).'" target="_blank" rel="noopener noreferrer">';
    $h.='<span class="bd-float-video-play" aria-hidden="true">&#9654;</span>';
    $h.='<span class="bd-float-video-label">'.esc_html__('Watch the video in a new tab','blank-desk-media').'</span>';
    $h.='</a></aside>';
    return $h;
}

function bd_float_should_print(): bool {
    return is_singular('bd_story')&&(bd_float_html()!==''||bd_float_video_html()!=='');
}

function bd_float_assets(): void {
    if(!bd_float_should_print()) return;
    $base=plugin_dir_url(dirname(__DIR__).'/blank-desk-media.php').'blank-desk-media/assets/';
    wp_enqueue_style('bd-float',(defined('BD_FLOAT_STYLE_URL')?BD_FLOAT_STYLE_URL:$base.'float.css'),[],'1.0.0');
    if(bd_float_html()!=='') wp_enqueue_script('bd-float',(defined('BD_FLOAT_SCRIPT_URL')?BD_FLOAT_SCRIPT_URL:$base.'float.js'),[],'1.0.0',true);
}
add_action('wp_enqueue_scripts','bd_float_assets');

function bd_float_print(): void {
    if(!bd_float_should_print()) return;
    echo bd_float_html().bd_float_video_html(); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped above
}
add_action('wp_footer','bd_float_print',20);
