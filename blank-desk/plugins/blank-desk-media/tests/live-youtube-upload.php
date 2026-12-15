<?php
/**
 * Live checks for the YouTube upload path via local mock capture.
 * No network: a `bd_youtube_upload_capture` filter returns a mock video id.
 * Run inside the stack:
 *   wp eval-file wp-content/plugins/blank-desk-media/tests/live-youtube-upload.php
 */
defined('ABSPATH')||exit;
$GLOBALS['y_ok']=0; $GLOBALS['y_fail']=0;
function ycheck(string $name,bool $cond,string $detail=''):void{ $GLOBALS[$cond?'y_ok':'y_fail']++; echo ($cond?'PASS':'FAIL').' '.$name.($detail!==''?' — '.$detail:'')."\n"; }
global $wpdb;

// --- unconfigured state (no constants defined yet) ---
ycheck('yt-unconfigured', bd_youtube_configured()===false);
ycheck('yt-mock-off', bd_youtube_mock()===false);

// --- bad payload ---
$badJob=bd_queue_job('youtube_upload',(string)'yt_bad_'.time(),['media_id'=>0,'language'=>'']);
ycheck('yt-bad-payload-job', $badJob>0);
$badOut=bd_youtube_process_job((int)$badJob);
ycheck('yt-bad-payload-refused', ($badOut['error']??'')==='bad_payload');
$wpdb->delete("{$wpdb->prefix}bd_jobs",['id'=>$badJob]);

// --- configure with test credentials ---
if(!defined('BD_YOUTUBE_CLIENT_ID')) define('BD_YOUTUBE_CLIENT_ID','yt_test_client_id');
if(!defined('BD_YOUTUBE_CLIENT_SECRET')) define('BD_YOUTUBE_CLIENT_SECRET','yt_test_client_secret');
ycheck('yt-configured', bd_youtube_configured()===true);
ycheck('yt-auth-url-nonempty', bd_youtube_auth_url()!=='');

// --- configured but no capture filter: client_not_built ---
$job1=bd_queue_job('youtube_upload',(string)'yt_nocapture_'.time(),['media_id'=>7,'language'=>'en','privacy'=>'private']);
ycheck('yt-nocapture-job', $job1>0);
$out1=bd_youtube_process_job((int)$job1);
ycheck('yt-nocapture-client-not-built', ($out1['error']??'')==='client_not_built');
$st1=$wpdb->get_var($wpdb->prepare("SELECT status FROM {$wpdb->prefix}bd_jobs WHERE id=%d",$job1));
ycheck('yt-nocapture-job-not-done', $st1!=='done');
$wpdb->delete("{$wpdb->prefix}bd_jobs",['id'=>$job1]);

// --- configured with capture filter: upload captured, job done ---
$job2=bd_queue_job('youtube_upload',(string)'yt_capture_'.time(),['media_id'=>8,'language'=>'fr','privacy'=>'unlisted']);
ycheck('yt-capture-job', $job2>0);
add_filter('bd_youtube_upload_capture',function($via,$jobId,$payload){
    return ['ok'=>true,'video_id'=>'yt_mock_video_'.(int)$jobId];
},10,3);
$out2=bd_youtube_process_job((int)$job2);
ycheck('yt-capture-ok', ($out2['ok']??false)===true);
ycheck('yt-capture-flag', ($out2['captured']??false)===true);
ycheck('yt-capture-video-id', str_starts_with((string)($out2['video_id']??''),'yt_mock_video_'));
$st2=$wpdb->get_var($wpdb->prepare("SELECT status FROM {$wpdb->prefix}bd_jobs WHERE id=%d",$job2));
ycheck('yt-capture-job-done', $st2==='done');
$ext=$wpdb->get_var($wpdb->prepare("SELECT external_id FROM {$wpdb->prefix}bd_jobs WHERE id=%d",$job2));
ycheck('yt-capture-external-id', str_starts_with((string)$ext,'yt_mock_video_'));

// --- filter receives correct payload ---
$job3=bd_queue_job('youtube_upload',(string)'yt_payload_'.time(),['media_id'=>9,'language'=>'de','privacy'=>'private']);
$GLOBALS['yt_payload_seen']=null;
add_filter('bd_youtube_upload_capture',function($via,$jobId,$payload){
    $GLOBALS['yt_payload_seen']=$payload;
    return ['ok'=>true,'video_id'=>'yt_payload_check'];
},10,3);
$out3=bd_youtube_process_job((int)$job3);
ycheck('yt-payload-media-id', (int)($GLOBALS['yt_payload_seen']['media_id']??0)===9);
ycheck('yt-payload-language', ($GLOBALS['yt_payload_seen']['language']??'')==='de');

// --- filter returning null: falls through to client_not_built ---
$job4=bd_queue_job('youtube_upload',(string)'yt_null_'.time(),['media_id'=>10,'language'=>'en','privacy'=>'private']);
add_filter('bd_youtube_upload_capture',function($via,$jobId,$payload){ return null; },10,3);
$out4=bd_youtube_process_job((int)$job4);
ycheck('yt-null-filter-refused', ($out4['error']??'')==='client_not_built');

// --- public publication is a separate operator decision from upload permission ---
$adminId=(int)(get_users(['role'=>'administrator','number'=>1,'fields'=>'ID'])[0]??0);
$pubJob=bd_queue_job('youtube_upload',(string)'yt_public_'.time(),['media_id'=>11,'language'=>'en','privacy'=>'private']);
$pubState=bd_youtube_public_state((int)$pubJob);
ycheck('yt-public-default-false', ($pubState['public_allowed']??true)===false && ($pubState['privacy']??'')==='private');
wp_set_current_user(0);
ycheck('yt-public-needs-operator', (bd_youtube_request_public((int)$pubJob,0)['error']??'')==='denied');
wp_set_current_user($adminId);
$pub=bd_youtube_request_public((int)$pubJob,$adminId);
$pubState=bd_youtube_public_state((int)$pubJob);
ycheck('yt-public-operator-approves', ($pub['ok']??false)===true && ($pubState['public_allowed']??false)===true);
ycheck('yt-public-keeps-upload-private', ($pubState['privacy']??'')==='private');
$wpdb->delete("{$wpdb->prefix}bd_jobs",['id'=>$pubJob]);

// --- cleanup ---
remove_all_filters('bd_youtube_upload_capture');
foreach([$job2,$job3,$job4] as $jid) $wpdb->delete("{$wpdb->prefix}bd_jobs",['id'=>$jid]);

echo "\n".$GLOBALS['y_ok']." passed, ".$GLOBALS['y_fail']." failed\n";