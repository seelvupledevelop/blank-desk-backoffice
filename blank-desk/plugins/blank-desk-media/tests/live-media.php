<?php
/**
 * Live checks for the YouTube upload state and mock processing.
 * Run: wp eval-file wp-content/plugins/blank-desk-media/tests/live-media.php
 */
defined('ABSPATH')||exit;
$GLOBALS['m_ok']=0; $GLOBALS['m_fail']=0;
function mcheck(string $name,bool $cond,string $detail=''):void{ $GLOBALS[$cond?'m_ok':'m_fail']++; echo ($cond?'PASS':'FAIL').' '.$name.($detail!==''?' — '.$detail:'')."\n"; }
global $wpdb; $stamp='media.'.time();
$adminId=(int)(get_users(['role'=>'administrator','number'=>1,'fields'=>'ID'])[0]??0); wp_set_current_user($adminId);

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

// --- Podcast upload, audio metadata, show and episode transcript feeds ---
$oldEps=get_option('bd_podcast_episodes',null); $oldShows=get_option('bd_podcast_shows',null);
delete_option('bd_podcast_episodes'); update_option('bd_podcast_shows',['media-test-show'=>['name'=>'Media Test Show','description'=>'']],false);
$tmp=tempnam(sys_get_temp_dir(),'bdpod'); file_put_contents($tmp,str_repeat("\x00",2048));
$tmpUpload=sys_get_temp_dir().'/bd-podcast-upload-'.time(); @mkdir($tmpUpload,0777,true);
$uploadFilter=function($u) use($tmpUpload){ $u['path']=$tmpUpload; $u['basedir']=$tmpUpload; $u['url']=home_url('/bd-podcast-test'); $u['baseurl']=home_url('/bd-podcast-test'); $u['error']=false; return $u; };
add_filter('upload_dir',$uploadFilter);
$up=bd_podcast_upload($adminId,['show'=>'media-test-show','title'=>'Episode One','duration'=>95,'description'=>'A test episode.','transcript'=>'Speaker: hello world.','file'=>['name'=>'episode.mp3','tmp_name'=>$tmp,'error'=>0,'size'=>2048,'type'=>'audio/mpeg']]);
@unlink($tmp);
$ep=is_array($up['episode']??null)?$up['episode']:[];
mcheck('podcast-upload-ok', ($up['ok']??false)===true && str_contains((string)($ep['audio_url']??''),'/podcast') || str_contains((string)($up['audio_url']??''),'.mp3'), json_encode($up));
mcheck('podcast-audio-metadata', ($ep['duration']??0)===95 && (int)($ep['bytes']??0)>=2048 && str_starts_with((string)($ep['mime']??''),'audio/'), json_encode(['duration'=>$ep['duration']??null,'bytes'=>$ep['bytes']??null,'mime'=>$ep['mime']??null]));
mcheck('podcast-transcript-stored', (string)($ep['transcript_url']??'')!=='' && str_contains((string)$ep['transcript_url'],'podcast-transcript'));
$showFeed=bd_podcast_rss('media-test-show');
mcheck('podcast-show-feed-item', str_contains($showFeed,'Episode One') && str_contains($showFeed,'enclosure') && str_contains($showFeed,'<itunes:duration>95</itunes:duration>'));
mcheck('podcast-transcript-feed', str_contains($showFeed,'podcast:transcript') && str_contains($showFeed,(string)$ep['transcript_url']));
mcheck('podcast-root-feed', str_contains(bd_podcast_rss(),'Episode One'));
mcheck('podcast-bad-audio', (bd_podcast_upload($adminId,['show'=>'media-test-show','title'=>'Bad','file'=>['name'=>'x.txt','tmp_name'=>$tmp,'error'=>0]])['error']??'')==='bad_audio');

// --- Front-end player shortcode and Spotify feed tags ---
update_option('bd_podcast_shows',['media-test-show'=>['name'=>'Media Test Show','description'=>'A test show.','cover'=>'https://example.org/cover.jpg','spotify_url'=>'https://open.spotify.com/show/abc','author'=>'Test Author','category'=>'News','language'=>'en','explicit'=>false]],false);
$ph=bd_podcast_player_html(['show'=>'media-test-show']);
mcheck('player-markup', str_contains($ph,'class="bd-podcast"') && str_contains($ph,'<audio') && str_contains($ph,'Episode One') && str_contains($ph,'Media Test Show'), $ph);
mcheck('player-audio-mp3', str_contains($ph,'class="bd-podcast-audio"') && str_contains((string)($ep['audio_url']??''),'.mp3'));
mcheck('player-actions', str_contains($ph,'open.spotify.com/show/abc') && str_contains($ph,'Save to Spotify') && str_contains($ph,'bd-podcast-share') && str_contains($ph,'bd-podcast-subscribe') && str_contains($ph,'bd-podcast-desc-toggle'));
mcheck('player-cover-time-wave', str_contains($ph,'https://example.org/cover.jpg') && str_contains($ph,'00:01:35') && str_contains($ph,'bd-podcast-wave'));
mcheck('player-missing-episode-empty', bd_podcast_player_html(['show'=>'media-test-show','episode'=>'nope'])==='');
mcheck('player-unknown-show-empty', bd_podcast_player_html(['show'=>'no-such-show'])==='');
$sf=bd_podcast_rss('media-test-show');
mcheck('spotify-feed-tags', str_contains($sf,'<itunes:image href="https://example.org/cover.jpg"/>') && str_contains($sf,'<itunes:author>Test Author</itunes:author>') && str_contains($sf,'<itunes:category text="News"/>') && str_contains($sf,'<language>en</language>') && str_contains($sf,'<itunes:explicit>false</itunes:explicit>') && str_contains($sf,'<itunes:summary>'));
$bad1=bd_podcast_save_show($adminId,['show'=>'media-safe-show','name'=>'Safe Show','cover'=>'javascript:alert(1)']);
mcheck('show-bad-cover-refused', ($bad1['error']??'')==='bad_cover');
$bad2=bd_podcast_save_show($adminId,['show'=>'media-safe-show','name'=>'Safe Show','spotify_url'=>'https://evil.example/show']);
mcheck('show-bad-spotify-refused', ($bad2['error']??'')==='bad_spotify');
$saved=bd_podcast_save_show($adminId,['show'=>'media-safe-show','name'=>'Safe Show','cover'=>'https://example.org/c.jpg','spotify_url'=>'https://open.spotify.com/show/xyz','language'=>'hu']);
mcheck('show-save-ok', ($saved['ok']??false)===true && (bd_podcast_show_settings('media-safe-show')['spotify_url']??'')==='https://open.spotify.com/show/xyz');
mcheck('player-assets-present', is_file(dirname(__DIR__).'/assets/podcast-player.css') && is_file(dirname(__DIR__).'/assets/podcast-player.js'));
remove_filter('upload_dir',$uploadFilter); foreach((array)glob($tmpUpload.'/*') as $tf) @unlink($tf); @rmdir($tmpUpload);
if($oldEps===null) delete_option('bd_podcast_episodes'); else update_option('bd_podcast_episodes',$oldEps,false);
if($oldShows===null) delete_option('bd_podcast_shows'); else update_option('bd_podcast_shows',$oldShows,false);

// --- Video embeds: no iframe before consent, safe id after consent ---
$noConsent=bd_video_embed('dQw4w9WgXcQ',false);
mcheck('video-consent-link-only', str_contains($noConsent,'Watch on YouTube') && !str_contains($noConsent,'iframe'));
$withConsent=bd_video_embed('dQw4w9WgXcQ',true);
mcheck('video-embed-with-consent', str_contains($withConsent,'youtube-nocookie.com/embed/dQw4w9WgXcQ') && str_contains($withConsent,'iframe'));
mcheck('video-embed-bad-id-empty', bd_video_embed('<script>alert(1)</script>',true)==='');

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


// HG-202: queue-media-upload and media-rights-set commands.
wp_set_current_user($adminId);
$cmdAtt=(int)wp_insert_attachment(['post_title'=>'cmd media '.$stamp,'post_mime_type'=>'image/png','post_status'=>'inherit'],'',0);
$jobsTable=$wpdb->prefix.'bd_jobs';
$beforeMediaJobs=(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $jobsTable WHERE kind=%s AND target=%s",'media_upload',(string)$cmdAtt));
$mediaDry=bd_automation_run_ai_command('queue-media-upload',$adminId,['media_id'=>$cmdAtt,'language'=>'en','dry_run'=>true]);
$afterMediaDry=(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $jobsTable WHERE kind=%s AND target=%s",'media_upload',(string)$cmdAtt));
mcheck('media-queue-command-dry-run', !is_wp_error($mediaDry) && ($mediaDry['dry_run']??false)===true && $afterMediaDry===$beforeMediaJobs, is_wp_error($mediaDry)?$mediaDry->get_error_code():'jobs '.$afterMediaDry);
$mediaQ=bd_automation_run_ai_command('queue-media-upload',$adminId,['media_id'=>$cmdAtt,'language'=>'en']);
$mediaJobId=(int)($mediaQ['job_id']??0);
$mediaJob=$mediaJobId>0?$wpdb->get_row($wpdb->prepare("SELECT * FROM $jobsTable WHERE id=%d",$mediaJobId),ARRAY_A):null;
mcheck('media-queue-command-queues', !is_wp_error($mediaQ) && $mediaJob!==null && ($mediaJob['kind']??'')==='media_upload' && ($mediaJob['status']??'')==='queued', is_wp_error($mediaQ)?$mediaQ->get_error_code():json_encode($mediaJob));
$rightsDry=bd_automation_run_ai_command('media-rights-set',$adminId,['attachment_id'=>$cmdAtt,'rights'=>'owned','dry_run'=>true]);
mcheck('media-rights-command-dry-run', !is_wp_error($rightsDry) && ($rightsDry['dry_run']??false)===true && bd_media_rights($cmdAtt)==='unknown', is_wp_error($rightsDry)?$rightsDry->get_error_code():bd_media_rights($cmdAtt));
$rightsSet=bd_automation_run_ai_command('media-rights-set',$adminId,['attachment_id'=>$cmdAtt,'rights'=>'licensed','licence'=>'CC-BY 4.0']);
mcheck('media-rights-command-sets', !is_wp_error($rightsSet) && ($rightsSet['rights']??'')==='licensed' && bd_media_rights($cmdAtt)==='licensed', is_wp_error($rightsSet)?$rightsSet->get_error_code():bd_media_rights($cmdAtt));
$mediaAudit1=(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}bd_audit WHERE target=%s AND outcome='ok'",'command:queue-media-upload'));
$mediaAudit2=(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}bd_audit WHERE target=%s AND outcome='ok'",'command:media-rights-set'));
mcheck('media-commands-audited', $mediaAudit1>0 && $mediaAudit2>0, 'queue '.$mediaAudit1.' rights '.$mediaAudit2);
if($mediaJobId>0) $wpdb->delete($jobsTable,['id'=>$mediaJobId]);
$wpdb->query($wpdb->prepare("DELETE FROM $jobsTable WHERE kind=%s AND target=%s",'media_upload',(string)$cmdAtt));
if($cmdAtt>0) wp_delete_post($cmdAtt,true);

echo "\n".$GLOBALS['m_ok']." passed, ".$GLOBALS['m_fail']." failed\n";
