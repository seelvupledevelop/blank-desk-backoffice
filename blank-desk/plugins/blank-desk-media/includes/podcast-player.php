<?php
/**
 * Podcast player widget: cover, play/pause, title, time, waveform and the
 * Save to Spotify / Share / Subscribe / Description actions.
 *
 * Shortcode: [bd_podcast_player show="main" episode="" cover=""]
 *   - `show` is the show slug. Default `main`.
 *   - `episode` is an episode GUID. Empty shows the newest episode of the show.
 *   - `cover` is an image URL that overrides the show cover.
 * The audio is a plain MP3 URL in a native <audio> element, so any browser can play it.
 * The same MP3 and the same show live in the podcast RSS feed Spotify reads.
 */
declare(strict_types=1);
defined('ABSPATH')||exit;

/** Only http and https URLs are kept, so a stored value cannot inject a javascript: link. */
function bd_podcast_safe_url(string $url): string {
    $url=trim($url);
    if($url==='') return '';
    $scheme=strtolower((string)wp_parse_url($url,PHP_URL_SCHEME));
    return in_array($scheme,['http','https'],true)?$url:'';
}

/** A Spotify show URL. Any other host is refused. */
function bd_podcast_spotify_url(string $url): string {
    $url=bd_podcast_safe_url($url);
    if($url==='') return '';
    $host=strtolower((string)wp_parse_url($url,PHP_URL_HOST));
    return in_array($host,['open.spotify.com','spotify.com','www.spotify.com','podcasters.spotify.com'],true)?$url:'';
}

/** Show settings with defaults filled in. */
function bd_podcast_show_settings(string $slug): array {
    $slug=sanitize_title($slug) ?: 'main';
    $shows=bd_podcast_shows();
    $row=is_array($shows[$slug]??null)?$shows[$slug]:[];
    $defaults=['name'=>$slug==='main'?get_bloginfo('name'):$slug,'description'=>'','cover'=>'','spotify_url'=>'','author'=>'','category'=>'','language'=>'','explicit'=>false];
    $out=array_merge($defaults,$row);
    $out['cover']=bd_podcast_cover_url((string)($out['cover']??''));
    $out['spotify_url']=bd_podcast_spotify_url((string)($out['spotify_url']??''));
    $out['explicit']=!empty($out['explicit'])&&($out['explicit']!== 'false');
    return $out;
}

/** Cover value: an attachment id or an http(s) URL. Empty when it is neither. */
function bd_podcast_cover_url(string $raw): string {
    $raw=trim($raw);
    if($raw==='') return '';
    if(ctype_digit($raw)){
        $url=(string)wp_get_attachment_image_url((int)$raw,'large');
        return bd_podcast_safe_url($url);
    }
    return bd_podcast_safe_url($raw);
}

/** Save show settings. Returns the stored settings or an error array. */
function bd_podcast_save_show(int $uid,array $in): array {
    if(!current_user_can('edit_posts')) return ['error'=>'denied'];
    $slug=sanitize_title((string)($in['show']??'main')) ?: 'main';
    $name=sanitize_text_field((string)($in['name']??''));
    if($name==='') return ['error'=>'name_required'];
    $cover=bd_podcast_cover_url((string)($in['cover']??''));
    if(trim((string)($in['cover']??''))!==''&&$cover==='') return ['error'=>'bad_cover'];
    $spotify=bd_podcast_spotify_url((string)($in['spotify_url']??''));
    if(trim((string)($in['spotify_url']??''))!==''&&$spotify==='') return ['error'=>'bad_spotify'];
    $language=sanitize_text_field((string)($in['language']??''));
    $row=[
        'name'=>$name,
        'description'=>sanitize_textarea_field((string)($in['description']??'')),
        'cover'=>$cover,
        'spotify_url'=>$spotify,
        'author'=>sanitize_text_field((string)($in['author']??'')),
        'category'=>sanitize_text_field((string)($in['category']??'')),
        'language'=>$language,
        'explicit'=>!empty($in['explicit'])&&($in['explicit']!=='false'),
    ];
    $shows=bd_podcast_shows();
    $shows[$slug]=$row;
    update_option('bd_podcast_shows',$shows,false);
    if(function_exists('bd_audit')) bd_audit($uid,'podcast:'.$slug,'show_save','ok');
    return ['ok'=>true,'show'=>$slug,'settings'=>bd_podcast_show_settings($slug)];
}

/** The newest episode for a show, or the one with the given GUID. Null when none. */
function bd_podcast_pick_episode(string $show,string $guid=''): ?array {
    $eps=array_values(array_filter(bd_episodes(),fn($e)=>(string)($e['show']??'main')===$show));
    if(!$eps) return null;
    if($guid!==''){
        foreach($eps as $e){ if((string)($e['guid']??'')===$guid) return $e; }
        return null;
    }
    return $eps[count($eps)-1];
}

/** Seconds as HH:MM:SS, the format the mock player shows. */
function bd_podcast_time(int $seconds): string {
    if($seconds<0) $seconds=0;
    return sprintf('%02d:%02d:%02d',intdiv($seconds,3600),intdiv($seconds%3600,60),$seconds%60);
}

function bd_podcast_player_assets(): void {
    $css=plugins_url('assets/podcast-player.css',dirname(__DIR__).'/plugin.php');
    $js=plugins_url('assets/podcast-player.js',dirname(__DIR__).'/plugin.php');
    wp_register_style('bd-podcast-player',$css,[],'1.0.0');
    wp_register_script('bd-podcast-player',$js,[],'1.0.0',true);
    if(is_singular()&&has_shortcode((string)get_post_field('post_content',get_queried_object_id()),'bd_podcast_player')){
        wp_enqueue_style('bd-podcast-player');
        wp_enqueue_script('bd-podcast-player');
    }
}
add_action('wp_enqueue_scripts','bd_podcast_player_assets');

/** Markup for one player. Empty string when the show or episode is missing. */
function bd_podcast_player_html(array $args=[]): string {
    $show=sanitize_title((string)($args['show']??'main')) ?: 'main';
    $guid=(string)($args['episode']??'');
    $ep=bd_podcast_pick_episode($show,$guid);
    if($ep===null) return '';
    $audio=bd_podcast_safe_url((string)($ep['audio_url']??''));
    if($audio==='') return '';
    $settings=bd_podcast_show_settings($show);
    $cover=bd_podcast_cover_url((string)($args['cover']??'')) ?: bd_podcast_cover_url((string)($ep['cover']??'')) ?: (string)$settings['cover'];
    $title=(string)($ep['title']??'');
    $showName=(string)$settings['name'];
    $duration=(int)($ep['duration']??0);
    $feed=$show==='main'?home_url('/feed/podcast/'):home_url('/feed/podcast/'.$show.'/');
    $desc=(string)($ep['description']??'');
    $transcript=bd_podcast_safe_url((string)($ep['transcript_url']??''));
    $spotify=(string)$settings['spotify_url'];
    $share=bd_podcast_safe_url((string)($args['share_url']??''));
    $epGuid=(string)($ep['guid']??'');

    $h='<div class="bd-podcast" data-guid="'.esc_attr($epGuid).'" data-duration="'.esc_attr((string)$duration).'"'.($share!==''?' data-share-url="'.esc_url($share).'"':'').'>';
    $h.='<audio class="bd-podcast-audio" preload="metadata" src="'.esc_url($audio).'"></audio>';
    $h.='<div class="bd-podcast-art">';
    if($cover!==''){
        $h.='<img src="'.esc_url($cover).'" alt="'.esc_attr($showName).'" loading="lazy" decoding="async">';
    } else {
        $h.='<div class="bd-podcast-art-fallback" aria-hidden="true"><span>'.esc_html($showName).'</span></div>';
    }
    $h.='</div>';
    $h.='<div class="bd-podcast-main">';
    $h.='<div class="bd-podcast-head">';
    $h.='<button type="button" class="bd-podcast-play" aria-label="'.esc_attr__('Play episode','blank-desk-media').'" aria-pressed="false"><span class="bd-podcast-play-icon" aria-hidden="true"></span></button>';
    $h.='<div class="bd-podcast-titles"><span class="bd-podcast-show">'.esc_html($showName).'</span><span class="bd-podcast-title">'.esc_html($title).'</span></div>';
    $h.='<span class="bd-podcast-time" aria-live="off">'.esc_html(bd_podcast_time(0)).' / '.esc_html(bd_podcast_time($duration)).'</span>';
    $h.='</div>';
    $h.='<div class="bd-podcast-wave" role="slider" tabindex="0" aria-label="'.esc_attr__('Seek in episode','blank-desk-media').'" aria-valuemin="0" aria-valuemax="'.esc_attr((string)$duration).'" aria-valuenow="0" aria-valuetext="'.esc_attr(bd_podcast_time(0)).'"><span class="bd-podcast-bars" aria-hidden="true"></span><span class="bd-podcast-wave-empty" aria-hidden="true"></span></div>';
    if($desc!==''||$transcript!==''){
        $h.='<div class="bd-podcast-desc" hidden>';
        if($desc!=='') $h.='<p>'.nl2br(esc_html($desc)).'</p>';
        if($transcript!=='') $h.='<p><a href="'.esc_url($transcript).'" rel="noopener">'.esc_html__('Read the transcript','blank-desk-media').'</a></p>';
        $h.='</div>';
    }
    $h.='<div class="bd-podcast-actions">';
    if($spotify!==''){
        $h.='<a class="bd-podcast-action bd-podcast-action-spotify" href="'.esc_url($spotify).'" target="_blank" rel="noopener noreferrer">'.esc_html__('Save to Spotify','blank-desk-media').'</a>';
    }
    $h.='<button type="button" class="bd-podcast-action bd-podcast-share">'.esc_html__('Share','blank-desk-media').'</button>';
    $h.='<a class="bd-podcast-action bd-podcast-subscribe" href="'.esc_url($feed).'" target="_blank" rel="noopener">'.esc_html__('Subscribe','blank-desk-media').'</a>';
    if($desc!==''||$transcript!==''){
        $h.='<button type="button" class="bd-podcast-action bd-podcast-desc-toggle" aria-expanded="false">'.esc_html__('Description','blank-desk-media').'</button>';
    }
    $h.='<span class="bd-podcast-eq" aria-hidden="true"><i></i><i></i><i></i><i></i></span>';
    $h.='</div>';
    $h.='</div></div>';
    return $h;
}

/** Shortcode: [bd_podcast_player show="main" episode="" cover=""] */
function bd_podcast_player_shortcode(array $atts=[]): string {
    $atts=shortcode_atts(['show'=>'main','episode'=>'','cover'=>'','share_url'=>''],is_array($atts)?$atts:[],'bd_podcast_player');
    $html=bd_podcast_player_html($atts);
    if($html==='') return '';
    wp_enqueue_style('bd-podcast-player');
    wp_enqueue_script('bd-podcast-player');
    return $html;
}
add_shortcode('bd_podcast_player','bd_podcast_player_shortcode');
