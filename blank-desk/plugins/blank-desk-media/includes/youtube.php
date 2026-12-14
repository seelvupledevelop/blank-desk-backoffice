<?php
/**
 * YouTube upload via OAuth 2.0.
 * Credentials: BD_YOUTUBE_CLIENT_ID / BD_YOUTUBE_CLIENT_SECRET (wp-config.php
 * or env). BD_YOUTUBE_MOCK=1 runs the processor against a local mock: the job
 * payload is validated and the job is marked done; nothing reaches YouTube.
 */
declare(strict_types=1);
defined('ABSPATH')||exit;

function bd_youtube_config(): array {
    $pick=function(string $constant,string $env,string $fallback=''){
        if(defined($constant)){ $v=constant($constant); return $v===''||$v===null?$fallback:(string)$v; }
        $v=getenv($env); return $v===false||$v===''?$fallback:(string)$v;
    };
    return [
        'client_id'=>$pick('BD_YOUTUBE_CLIENT_ID','BD_YOUTUBE_CLIENT_ID'),
        'client_secret'=>$pick('BD_YOUTUBE_CLIENT_SECRET','BD_YOUTUBE_CLIENT_SECRET'),
        'mock'=> ($pick('BD_YOUTUBE_MOCK','BD_YOUTUBE_MOCK')==='1'),
    ];
}
function bd_youtube_configured(): bool { $c=bd_youtube_config(); return $c['client_id']!==''&&$c['client_secret']!==''; }
function bd_youtube_mock(): bool { return bd_youtube_config()['mock']; }

/** OAuth authorize URL (desktop app flow). Only the public client id travels. */
function bd_youtube_auth_url(string $redirect=''): string {
    $c=bd_youtube_config();
    if($c['client_id']==='') return '';
    $q=http_build_query([
        'client_id'=>$c['client_id'],
        'redirect_uri'=>$redirect!==''?$redirect:home_url('/wp-admin/admin-post.php?action=bd_youtube_callback'),
        'response_type'=>'code',
        'scope'=>'https://www.googleapis.com/auth/youtube.upload',
        'access_type'=>'offline',
        'prompt'=>'consent',
    ]);
    return 'https://accounts.google.com/o/oauth2/v2/auth?'.$q;
}
/**
 * Process one youtube_upload job. Mock mode: validate the payload and mark
 * the job done with a mock marker. Real mode: not configured -> error.
 */
function bd_youtube_process_job(int $jobId): array {
    global $wpdb;
    $row=$wpdb->get_row($wpdb->prepare("SELECT * FROM {$wpdb->prefix}bd_jobs WHERE id=%d",$jobId),ARRAY_A);
    if(!$row||$row['kind']!=='youtube_upload') return ['error'=>'no_job'];
    $p=json_decode((string)($row['payload']??''),true)?:[];
    if((int)($p['media_id']??0)<1||($p['language']??'')==='') return ['error'=>'bad_payload'];
    if(bd_youtube_mock()){
        $wpdb->update("{$wpdb->prefix}bd_jobs",['status'=>'done','finished_at'=>current_time('mysql')],['id'=>$jobId]);
        return ['ok'=>true,'mock'=>true];
    }
    if(!bd_youtube_configured()) return ['error'=>'not_configured'];
    // Credentials alone do not upload: the client is not built, so the job is refused, never failed.
    return ['error'=>'client_not_built'];
}

add_action('admin_menu',function(){ add_submenu_page('bd','YouTube','YouTube','edit_posts','bd-youtube','bd_admin_youtube'); });
function bd_admin_youtube(): void {
    if(!current_user_can('edit_posts')) return;
    $c=bd_youtube_config();
    echo '<div class="wrap"><h1>YouTube upload</h1>';
    if(!$c['mock']&&!bd_youtube_configured()) echo '<p class="notice notice-warning">Not configured. Set BD_YOUTUBE_CLIENT_ID and BD_YOUTUBE_CLIENT_SECRET.</p>';
    elseif($c['mock']) echo '<p class="notice notice-info">Mock mode: jobs are validated locally; nothing is sent to YouTube.</p>';
    else echo '<p class="notice notice-success">Configured.</p>';
    if(bd_youtube_configured()) echo '<p>Authorize URL: <code>'.esc_html(bd_youtube_auth_url()).'</code></p>';
    global $wpdb;
    $refused=(int)$wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}bd_jobs WHERE kind='youtube_upload' AND status='refused'");
    if($refused>0) echo '<p class="description">'.esc_html((string)$refused).' upload job(s) refused: the upload client is not built yet. A refusal is not a failure and is not retried.</p>';
    $rows=$wpdb->get_results("SELECT id,target,status,created_at FROM {$wpdb->prefix}bd_jobs WHERE kind='youtube_upload' ORDER BY id DESC LIMIT 20",ARRAY_A)?:[];
    echo '<h2>Upload jobs</h2>';
    if(!$rows) echo '<p class="description">No jobs queued.</p>';
    else {
        echo '<table class="widefat striped"><thead><tr><th>ID</th><th>Target</th><th>Status</th><th>Created</th></tr></thead><tbody>';
        foreach($rows as $r) echo '<tr><td>'.(int)$r['id'].'</td><td>'.esc_html((string)$r['target']).'</td><td>'.esc_html((string)$r['status']).'</td><td>'.esc_html((string)$r['created_at']).'</td></tr>';
        echo '</tbody></table>';
    }
    echo '<p class="description">Uploads run as private jobs via the cron runner. A job needs a media id and a language.</p></div>';
}
