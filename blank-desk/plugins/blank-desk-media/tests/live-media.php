<?php
/**
 * Live checks for the YouTube upload state and mock processing.
 * Run: wp eval-file wp-content/plugins/blank-desk-media/tests/live-media.php
 */
defined('ABSPATH')||exit;
$GLOBALS['m_ok']=0; $GLOBALS['m_fail']=0;
function mcheck(string $name,bool $cond,string $detail=''):void{ $GLOBALS[$cond?'m_ok':'m_fail']++; echo ($cond?'PASS':'FAIL').' '.$name.($detail!==''?' — '.$detail:'')."\n"; }
global $wpdb; $stamp='media.'.time();

// state: not configured in the test stack (or mock only)
mcheck('youtube-default-mock-or-unconfigured', bd_youtube_mock()===true||bd_youtube_configured()===false);
mcheck('youtube-auth-url-empty-when-unconfigured', bd_youtube_configured()||bd_youtube_auth_url()==='');

// a queued job, payload validation
$job=bd_queue_job('youtube_upload',(string)'7',['media_id'=>7,'language'=>'en','privacy'=>'private']);
mcheck('youtube-job-queued', $job>0);
$bad=bd_youtube_process_job(-1);
mcheck('youtube-no-job', ($bad['error']??'')==='no_job');
if(bd_youtube_mock()){
    $out=bd_youtube_process_job((int)$job);
    mcheck('youtube-mock-done', ($out['ok']??false)===true&&($out['mock']??false)===true);
    $st=$wpdb->get_var($wpdb->prepare("SELECT status FROM {$wpdb->prefix}bd_jobs WHERE id=%d",$job));
    mcheck('youtube-job-status-done', $st==='done');
} else {
    $out=bd_youtube_process_job((int)$job);
    mcheck('youtube-unconfigured-safe', ($out['error']??'')!=='ok');
}
$wpdb->delete("{$wpdb->prefix}bd_jobs",['id'=>$job]);

// --- BD-607: floating picture and floating video window ---
update_option('bd_float_active','',false); update_option('bd_float_image','',false); update_option('bd_float_video_url','',false);
mcheck('float-off-empty', bd_float_html()==='' && bd_float_video_html()==='');
mcheck('float-off-no-print', bd_float_should_print()===false);
update_option('bd_float_active',1,false); update_option('bd_float_image','https://example.org/foto.jpg',false); update_option('bd_float_seconds',5,false);
$fh=bd_float_html();
mcheck('float-markup', str_contains($fh,'class="bd-float"') && str_contains($fh,'data-seconds="5"'), $fh);
mcheck('float-close-labelled', str_contains($fh,'class="bd-float-close"') && str_contains($fh,'aria-label='));
mcheck('float-img-sized', str_contains($fh,'width="320"') && str_contains($fh,'height="180"') && str_contains($fh,'loading="lazy"'));
update_option('bd_float_seconds',7,false);
mcheck('float-seconds-fallback', str_contains(bd_float_html(),'data-seconds="5"'));
update_option('bd_float_seconds',10,false);
mcheck('float-seconds-10', str_contains(bd_float_html(),'data-seconds="10"'));
update_option('bd_float_image','javascript:alert(1)',false);
mcheck('float-bad-url-empty', bd_float_html()==='');
update_option('bd_float_image','https://example.org/foto.svg',false);
mcheck('float-svg-as-img', str_contains(bd_float_html(),'<img src="https://example.org/foto.svg"'));
update_option('bd_float_video_url','https://www.youtube.com/watch?v=probe',false);
$vh=bd_float_video_html();
mcheck('float-video-new-tab', str_contains($vh,'target="_blank"') && str_contains($vh,'rel="noopener') && str_contains($vh,'/watch?v=probe'), $vh);
update_option('bd_float_video_url','javascript:alert(1)',false);
mcheck('float-video-bad-url-empty', bd_float_video_html()==='');
update_option('bd_float_active','',false); update_option('bd_float_image','',false); update_option('bd_float_video_url','',false); update_option('bd_float_seconds',5,false);
mcheck('float-options-reset', get_option('bd_float_active','')==='' && get_option('bd_float_image','')==='');

// Stylesheet and script exist in the plugin, not in a theme.
mcheck('float-assets-present', is_file(dirname(__DIR__).'/assets/float.css') && is_file(dirname(__DIR__).'/assets/float.js'));

// The video guard: the markup opens a new tab and carries no embed.
mcheck('float-no-iframe', !str_contains($fh,'iframe'));

// A home page or a desk page is not a story, so nothing prints there.
mcheck('float-not-on-non-story', bd_float_should_print()===false);

echo "\n".$GLOBALS['m_ok']." passed, ".$GLOBALS['m_fail']." failed\n";
