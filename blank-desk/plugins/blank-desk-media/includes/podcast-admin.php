<?php
/**
 * Podcast admin: upload audio, edit metadata, see show and episode feeds.
 */
defined('ABSPATH')||exit;
add_action('admin_menu',function(){ add_submenu_page('bd','Podcast','Podcast','edit_posts','bd-podcast','bd_admin_podcast'); },22);
add_action('admin_post_bd_podcast_upload',function(){
    check_admin_referer('bd_podcast_upload');
    if(!current_user_can('upload_files')) wp_die(esc_html('Not allowed.'));
    $r=bd_podcast_upload(get_current_user_id(),[
        'show'=>(string)($_POST['show']??'main'),'title'=>(string)($_POST['title']??''),
        'duration'=>(int)($_POST['duration']??0),'description'=>(string)($_POST['description']??''),
        'transcript'=>(string)($_POST['transcript']??''),'transcript_url'=>(string)($_POST['transcript_url']??''),
        'file'=>$_FILES['bd_audio']??[],
    ]);
    $q=['page'=>'bd-podcast','bd_msg'=>isset($r['error'])?'error':'saved'];
    if(isset($r['error'])) $q['bd_reason']=$r['error'];
    wp_safe_redirect(add_query_arg($q,admin_url('admin.php'))); exit;
});
function bd_admin_podcast(): void {
    if(!current_user_can('edit_posts')) return;
    echo '<div class="wrap"><h1>Podcast</h1>';
    $msg=isset($_GET['bd_msg'])?sanitize_key((string)$_GET['bd_msg']):'';
    if($msg==='saved') echo '<div class="notice notice-success"><p>Episode uploaded.</p></div>';
    if($msg==='error') echo '<div class="notice notice-error"><p>Upload refused: '.esc_html(sanitize_key((string)($_GET['bd_reason']??''))).'</p></div>';
    echo '<p>Show feed: <code>'.esc_url(home_url('/feed/podcast/')).'</code>; per show: <code>'.esc_url(home_url('/feed/podcast/{show}/')).'</code></p>';
    echo '<form method="post" enctype="multipart/form-data" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="bd_podcast_upload">';
    wp_nonce_field('bd_podcast_upload');
    echo '<table class="form-table">';
    echo '<tr><th>Show slug</th><td><input name="show" value="main"></td></tr>';
    echo '<tr><th>Title</th><td><input name="title" required></td></tr>';
    echo '<tr><th>Audio file</th><td><input type="file" name="bd_audio" accept="audio/*" required></td></tr>';
    echo '<tr><th>Duration (seconds)</th><td><input type="number" name="duration" min="0" value="0"></td></tr>';
    echo '<tr><th>Description</th><td><textarea name="description" rows="3" cols="60"></textarea></td></tr>';
    echo '<tr><th>Transcript text</th><td><textarea name="transcript" rows="4" cols="60"></textarea><br><span class="description">Stored as a transcript file linked from the feed.</span></td></tr>';
    echo '<tr><th>Transcript URL</th><td><input type="url" name="transcript_url" placeholder="https://example.org/episode.vtt"></td></tr>';
    echo '</table><p><button class="button button-primary">Upload episode</button></p></form>';
    echo '<h2>Episodes</h2>';
    $eps=bd_episodes(); if(!$eps) { echo '<p>No episodes yet.</p></div>'; return; }
    echo '<table class="widefat striped"><thead><tr><th>Show</th><th>Title</th><th>Duration</th><th>Bytes</th><th>MIME</th><th>Transcript</th><th>Audio</th></tr></thead><tbody>';
    foreach($eps as $e) echo '<tr><td>'.esc_html((string)($e['show']??'main')).'</td><td>'.esc_html((string)($e['title']??'')).'</td><td>'.(int)($e['duration']??0).'</td><td>'.(int)($e['bytes']??0).'</td><td>'.esc_html((string)($e['mime']??'')).'</td><td>'.((string)($e['transcript_url']??'')!==''?'<a href="'.esc_url((string)$e['transcript_url']).'" rel="noopener">transcript</a>':'—').'</td><td><a href="'.esc_url((string)($e['audio_url']??'')).'" rel="noopener">audio</a></td></tr>';
    echo '</tbody></table></div>';
}
