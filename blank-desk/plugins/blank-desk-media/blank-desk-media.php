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

require_once __DIR__.'/includes/core-fallback.php';
use EclecticEdition\BlankDesk\{Podcast,VideoConsent};

require_once __DIR__.'/includes/youtube.php';
require_once __DIR__.'/includes/float.php'; // BD-607: floating picture and floating video window.
require_once __DIR__.'/includes/podcast-player.php'; // Front-end player shortcode [bd_podcast_player].
function bd_episodes(): array { return get_option('bd_podcast_episodes',[])?:[]; }
function bd_podcast_shows(): array {
    $shows=get_option('bd_podcast_shows',[]); if(!is_array($shows)||!$shows) $shows=['main'=>['name'=>get_bloginfo('name'),'description'=>'']];
    return $shows;
}
function bd_podcast_rss(?string $show=null): string {
    $eps=bd_episodes();
    if($show!==null){ $show=sanitize_title($show); $eps=array_values(array_filter($eps,fn($e)=>(string)($e['show']??'main')===$show)); $meta=bd_podcast_show_settings($show); $name=(string)$meta['name']; $feed=home_url('/feed/podcast/'.$show.'/'); }
    else { $name=get_bloginfo('name'); $meta=bd_podcast_show_settings('main'); $meta['name']=$name; $feed=home_url('/feed/podcast/'); }
    return Podcast::rss($eps,$name,$feed,$meta);
}
add_action('init',function(){
    add_rewrite_rule('^feed/podcast/?$','index.php?bd_podcast=1','top');
    add_rewrite_rule('^feed/podcast/([a-z0-9-]+)/?$','index.php?bd_podcast=1&bd_podcast_show=$matches[1]','top');
    add_filter('query_vars',function($v){ $v[]='bd_podcast'; $v[]='bd_podcast_show'; return $v; });
});
add_action('template_redirect',function(){
    if(!get_query_var('bd_podcast')) return;
    $show=(string)get_query_var('bd_podcast_show');
    header('Content-Type: application/rss+xml; charset=UTF-8'); header('Cache-Control: public, max-age=1800'); status_header(200);
    echo bd_podcast_rss($show!==''?$show:null); exit;
});
/**
 * Upload one podcast episode. It accepts a real upload array ($_FILES file item)
 * or an existing audio attachment id. Audio metadata, duration and transcript
 * are stored with the episode; the feed reads the same fields.
 */
function bd_podcast_upload(int $uid,array $in): array {
    if(!current_user_can('upload_files')) return ['error'=>'denied'];
    $show=sanitize_title((string)($in['show']??'main')) ?: 'main';
    $title=sanitize_text_field((string)($in['title']??''));
    if($title==='') return ['error'=>'title_required'];
    $duration=(int)($in['duration']??0); if($duration<0) $duration=0;
    $description=sanitize_textarea_field((string)($in['description']??''));
    $mediaId=(int)($in['media_id']??0); $audioUrl=''; $mime=''; $bytes=0; $attachmentId=$mediaId;
    if($mediaId>0){
        $att=get_post($mediaId);
        if(!$att||$att->post_type!=='attachment') return ['error'=>'not_found'];
        $mime=(string)get_post_mime_type($mediaId);
        if(!str_starts_with($mime,'audio/')) return ['error'=>'bad_audio'];
        $audioUrl=(string)wp_get_attachment_url($mediaId);
        $path=(string)get_attached_file($mediaId); if($path!==''&&is_file($path)) $bytes=(int)filesize($path);
    } else {
        $file=(array)($in['file']??[]);
        if(!$file||!empty($file['error'])) return ['error'=>'bad_audio'];
        $name=sanitize_file_name((string)($file['name']??'episode.mp3'));
        $type=(string)wp_check_filetype($name)['type'];
        if($type===''||!str_starts_with($type,'audio/')) return ['error'=>'bad_audio'];
        $tmp=(string)($file['tmp_name']??''); if($tmp===''||!is_file($tmp)) return ['error'=>'bad_audio'];
        $size=(int)filesize($tmp); if($size<1||$size>104857600) return ['error'=>'bad_size'];
        require_once ABSPATH.'wp-admin/includes/file.php';
        $up=wp_upload_bits($name,null,file_get_contents($tmp));
        if(!empty($up['error'])) return ['error'=>'upload_failed','detail'=>(string)$up['error']];
        $mime=(string)($up['type']?:$type); $audioUrl=(string)$up['url']; $bytes=$size;
        $attachmentId=(int)wp_insert_attachment(['post_mime_type'=>$mime,'post_title'=>$title,'post_content'=>'','post_status'=>'inherit'],(string)$up['file']);
        if($attachmentId>0){ require_once ABSPATH.'wp-admin/includes/image.php'; wp_update_attachment_metadata($attachmentId,wp_generate_attachment_metadata($attachmentId,(string)$up['file'])); update_post_meta($attachmentId,'bd_podcast_audio',1); }
    }
    if($audioUrl==='') return ['error'=>'bad_audio'];
    $transcript=sanitize_textarea_field((string)($in['transcript']??''));
    $transcriptUrl=esc_url_raw((string)($in['transcript_url']??''));
    $transcriptType='text/plain';
    if($transcript!==''){
        require_once ABSPATH.'wp-admin/includes/file.php';
        $t=wp_upload_bits('podcast-transcript-'.$show.'-'.gmdate('YmdHis').'.txt',null,$transcript);
        if(empty($t['error'])) $transcriptUrl=(string)$t['url'];
    }
    if($transcriptUrl!==''&&!preg_match('#^https?://#i',$transcriptUrl)) return ['error'=>'bad_transcript'];
    $ep=[
        'show'=>$show,'title'=>$title,'guid'=>'bd-podcast-'.$show.'-'.gmdate('YmdHis').'-'.wp_generate_password(6,false,false),
        'audio_url'=>$audioUrl,'bytes'=>$bytes,'mime'=>$mime!==''?$mime:'audio/mpeg','duration'=>$duration,
        'description'=>$description,'transcript'=>'','transcript_url'=>$transcriptUrl,'transcript_type'=>$transcriptType,
        'media_id'=>$attachmentId,'published_at'=>current_time('mysql',true),'uploaded_by'=>$uid,
    ];
    $all=bd_episodes(); $all[]=$ep; update_option('bd_podcast_episodes',$all,false);
    if(function_exists('bd_audit')) bd_audit($uid,'podcast:'.$show,'upload','ok');
    return ['ok'=>true,'episode'=>$ep,'media_id'=>$attachmentId,'audio_url'=>$audioUrl,'feed_url'=>home_url('/feed/podcast/'.$show.'/')];
}
// Video: embed only with consent, never from post save. Upload is a queued job, default non-public.
function bd_video_embed(string $providerId,bool $consent=false): string {
    $providerId=trim($providerId);
    if(!preg_match('/^[A-Za-z0-9_-]{6,}$/',$providerId)) return '';
    if(!VideoConsent::canEmbed($consent,$providerId)) return '<div class="bd-video-consent"><a href="'.esc_url('https://www.youtube.com/watch?v='.$providerId).'" rel="noopener">Watch on YouTube</a></div>';
    return '<div class="bd-video"><iframe loading="lazy" src="'.esc_url('https://www.youtube-nocookie.com/embed/'.$providerId).'" allowfullscreen></iframe></div>';
}
function bd_queue_youtube_upload(int $mediaId,string $language): int { return bd_queue_job('youtube_upload',(string)$mediaId,['media_id'=>$mediaId,'language'=>$language,'privacy'=>'private','approval'=>null]); }
// Legacy episode GUIDs are never overwritten on migration.
function bd_import_episode(array $ep): string { $all=bd_episodes(); $existing=array_column($all,'guid'); if(in_array($ep['guid'],$existing,true)) return 'skipped'; $all[]=$ep; update_option('bd_podcast_episodes',$all,false); return 'added'; }
require_once __DIR__.'/includes/podcast-admin.php';
require_once __DIR__.'/includes/rights.php';
require_once __DIR__.'/includes/rights-auto.php';

// Hermes / MCP commands for media upload queue and rights.
add_action('plugins_loaded', function (): void {
    if (!function_exists('bd_hermes_register_command')) return;
    bd_hermes_register_command('queue-media-upload', [
        'description' => 'Queue one media attachment for upload as a background job. Does not send bytes.',
        'ability' => 'media:write', 'kind' => 'write', 'maps_to' => 'media',
        'schema' => ['type' => 'object', 'required' => ['media_id'], 'properties' => [
            'media_id' => ['type' => 'integer', 'minimum' => 1],
            'language' => ['type' => 'string'],
            'dry_run' => ['type' => 'boolean'],
        ]],
        'handler' => function (array $args, int $uid): array|WP_Error {
            $mediaId = (int)($args['media_id'] ?? 0);
            if ($mediaId < 1 || get_post_type($mediaId) !== 'attachment') return new WP_Error('bd_media_not_found', 'Attachment not found', ['status' => 404]);
            if (!function_exists('bd_queue_job')) return new WP_Error('bd_jobs_missing', 'Job queue is not active', ['status' => 501]);
            $language = sanitize_key((string)($args['language'] ?? ''));
            $jobId = bd_queue_job('media_upload', (string)$mediaId, ['media_id' => $mediaId, 'language' => $language]);
            if ($jobId < 1) return new WP_Error('bd_queue_failed', 'Could not queue job', ['status' => 500]);
            return ['ok' => true, 'job_id' => $jobId, 'media_id' => $mediaId, 'queued' => true];
        },
    ]);
    bd_hermes_register_command('bind-story-image', [
        'description' => 'Bind one picture to a story. Every language and desk variant in the story group then loads the same attachment.',
        'ability' => 'media:write', 'kind' => 'write', 'maps_to' => 'media',
        'schema' => ['type' => 'object', 'required' => ['story_id', 'attachment_id'], 'properties' => [
            'story_id' => ['type' => 'integer', 'minimum' => 1],
            'attachment_id' => ['type' => 'integer', 'minimum' => 1],
            'name' => ['type' => 'string'],
            'dry_run' => ['type' => 'boolean'],
        ]],
        'handler' => function (array $args, int $uid): array|WP_Error {
            $storyId = (int)($args['story_id'] ?? 0);
            $attachmentId = (int)($args['attachment_id'] ?? 0);
            if (!function_exists('bd_story_image_bind')) return new WP_Error('bd_core_missing', 'Story picture binding is not active', ['status' => 501]);
            if (!empty($args['dry_run'])) return ['ok' => true, 'dry_run' => true, 'story_id' => $storyId, 'attachment_id' => $attachmentId, 'story_group' => function_exists('bd_story_image_group') ? bd_story_image_group($storyId) : ''];
            $out = bd_story_image_bind($storyId, $attachmentId, $uid, sanitize_key((string)($args['name'] ?? '')));
            if (isset($out['error'])) return new WP_Error('bd_story_image_' . $out['error'], (string)$out['error'], ['status' => 400]);
            return $out;
        },
    ]);
    bd_hermes_register_command('media-rights-set', [
        'description' => 'Set the rights state (and optional licence) of one media attachment.',
        'ability' => 'media:write', 'kind' => 'write', 'maps_to' => 'media',
        'schema' => ['type' => 'object', 'required' => ['attachment_id', 'rights'], 'properties' => [
            'attachment_id' => ['type' => 'integer', 'minimum' => 1],
            'rights' => ['type' => 'string', 'enum' => ['unknown', 'owned', 'licensed', 'creative_commons', 'public_domain', 'press_agency']],
            'licence' => ['type' => 'string'],
            'dry_run' => ['type' => 'boolean'],
        ]],
        'handler' => function (array $args, int $uid): array|WP_Error {
            $out = bd_media_rights_set((int)($args['attachment_id'] ?? 0), (string)($args['rights'] ?? ''), (string)($args['licence'] ?? ''));
            if (isset($out['error'])) return new WP_Error('bd_media_' . $out['error'], (string)$out['error'], ['status' => 400]);
            return $out;
        },
    ]);
}, 20);
