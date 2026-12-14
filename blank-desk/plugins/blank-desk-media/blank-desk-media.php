<?php
/**
 * Plugin Name: Blank Desk Media
 * Description: Podcast feed, media rights, video consent, upload queue.
 * Version: 0.3.0
 * Requires at least: 6.5
 * Requires PHP: 8.2
 * Author: Eclectic Edition
 * Text Domain: blank-desk-media
 */
declare(strict_types=1);
defined('ABSPATH')||exit;

require_once dirname(__DIR__).'/blank-desk-core/src/BlankDesk.php';
use EclecticEdition\BlankDesk\{Podcast,VideoConsent};

require_once __DIR__.'/includes/youtube.php';
require_once __DIR__.'/includes/float.php'; // BD-607: floating picture and floating video window.
function bd_episodes(): array { return get_option('bd_podcast_episodes',[])?:[]; }
function bd_podcast_rss(): string { return Podcast::rss(bd_episodes(), get_bloginfo('name'), home_url('/feed/podcast/')); }
add_action('init',function(){ add_rewrite_rule('^feed/podcast/?$','index.php?bd_podcast=1','top'); add_filter('query_vars',function($v){ $v[]='bd_podcast'; return $v; }); });
add_action('template_redirect',function(){     if(!get_query_var('bd_podcast')) return; header('Content-Type: application/rss+xml; charset=UTF-8'); header('Cache-Control: public, max-age=1800'); status_header(200); echo bd_podcast_rss(); exit; });

// Video: embed only with consent, never from post save. Upload is a queued job, default non-public.
function bd_video_embed(string $providerId,bool $consent=false): string {
    if(!VideoConsent::canEmbed($consent,$providerId)) return '<div class="bd-video-consent"><a href="'.esc_url('https://www.youtube.com/watch?v='.$providerId).'" rel="noopener">Watch on YouTube</a></div>';
    return '<div class="bd-video"><iframe loading="lazy" src="'.esc_url('https://www.youtube-nocookie.com/embed/'.$providerId).'" allowfullscreen></iframe></div>';
}
function bd_queue_youtube_upload(int $mediaId,string $language): int { return bd_queue_job('youtube_upload',(string)$mediaId,['media_id'=>$mediaId,'language'=>$language,'privacy'=>'private','approval'=>null]); }
// Legacy episode GUIDs are never overwritten on migration.
function bd_import_episode(array $ep): string { $all=bd_episodes(); $existing=array_column($all,'guid'); if(in_array($ep['guid'],$existing,true)) return 'skipped'; $all[]=$ep; update_option('bd_podcast_episodes',$all,false); return 'added'; }
