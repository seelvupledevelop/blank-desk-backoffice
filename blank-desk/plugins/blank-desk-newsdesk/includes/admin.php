<?php
/** Blank Desk admin screen for JSON story intake (upload form + recent imports). */
declare(strict_types=1);
defined('ABSPATH')||exit;

add_action('admin_menu',function(): void {
    if (!function_exists('add_submenu_page')) return;
    add_submenu_page('bd','Newsdesk intake','Newsdesk intake','edit_posts','bd-newsdesk-intake','bd_news_intake_admin');
},22);

/** Testable handler for the upload form. Returns the shared importer result. */
function bd_news_intake_admin_handle(array $files, array $post): array {
    $jobKey=isset($post['job_key']) && is_scalar($post['job_key'])?trim((string)$post['job_key']):'';
    $raw='';
    if (!empty($files['story_json']) && is_array($files['story_json'])) {
        $f=$files['story_json'];
        $err=(int)($f['error']??UPLOAD_ERR_NO_FILE);
        if ($err!==UPLOAD_ERR_OK && $err!==UPLOAD_ERR_NO_FILE) {
            return bd_news_intake_result(false,'rejected',['error'=>'Upload failed (code '.$err.').','code'=>'upload_error']);
        }
        if ($err===UPLOAD_ERR_OK) {
            $tmp=(string)($f['tmp_name']??'');
            if ($tmp==='' || !is_file($tmp)) {
                return bd_news_intake_result(false,'rejected',['error'=>'Uploaded JSON file was not found.','code'=>'upload_error']);
            }
            if (!is_uploaded_file($tmp) && !defined('WP_CLI')) {
                return bd_news_intake_result(false,'rejected',['error'=>'The intake file is not a valid upload.','code'=>'upload_error']);
            }
            $size=(int)@filesize($tmp);
            if ($size>1048576) {
                return bd_news_intake_result(false,'rejected',['error'=>'JSON file is too large (max 1 MB).','code'=>'upload_too_large']);
            }
            $raw=(string)@file_get_contents($tmp);
        }
    }
    if (trim($raw)==='' && isset($post['story_json_text']) && is_scalar($post['story_json_text'])) {
        $raw=(string)$post['story_json_text'];
    }
    if (trim($raw)==='') {
        return bd_news_intake_result(false,'rejected',['error'=>'Choose a story JSON file or paste story JSON.','code'=>'no_input']);
    }
    return bd_news_intake_import($raw,['source'=>'admin','job_key'=>$jobKey]);
}

add_action('admin_post_bd_news_intake_upload',function(): void {
    if (!current_user_can('edit_posts')) wp_die(esc_html('You are not allowed to import stories.'),'Forbidden',['response'=>403]);
    check_admin_referer('bd_news_intake_upload');
    $r=bd_news_intake_admin_handle($_FILES,$_POST);
    $args=['page'=>'bd-newsdesk-intake'];
    if (!empty($r['ok'])) {
        $args['bd_msg']=(string)($r['status']??'')==='already_imported'?'already':'imported';
        $args['bd_id']=(int)($r['id']??0);
        if (!empty($r['post_id'])) $args['bd_post']=(int)$r['post_id'];
    } else {
        $args['bd_msg']='error';
        $args['bd_reason']=mb_substr((string)($r['error']??'Import failed.'),0,300);
    }
    wp_safe_redirect(add_query_arg($args,admin_url('admin.php')));
    exit;
});

function bd_news_intake_admin(): void {
    if (!current_user_can('edit_posts')) {
        wp_die(esc_html('You are not allowed to see story intake.'),'Forbidden',['response'=>403]);
    }
    $msg=isset($_GET['bd_msg'])?sanitize_key((string)$_GET['bd_msg']):'';
    echo '<div class="wrap"><h1>'.esc_html('Newsdesk intake').'</h1>';
    echo '<p>'.esc_html('Import a finished AI story JSON file. The importer checks and cleans the JSON, stores the raw JSON and hash, and queues the normal rewrite then publish jobs in MariaDB. Quotes stay structured data.').'</p>';
    if ($msg==='imported') {
        $post=(int)($_GET['bd_post']??0);
        echo '<div class="notice notice-success"><p>'.esc_html('Story JSON imported.').($post>0?' '.esc_html('Post ID:').' <strong>'.esc_html((string)$post).'</strong>':'').'</p></div>';
    } elseif ($msg==='already') {
        echo '<div class="notice notice-info"><p>'.esc_html('Already imported. No new job, draft or post was created.').'</p></div>';
    } elseif ($msg==='error') {
        $reason=mb_substr(trim((string)($_GET['bd_reason']??'Import failed.')),0,300);
        echo '<div class="notice notice-error"><p>'.esc_html('Import rejected: '.$reason).'</p></div>';
    }
    echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'" enctype="multipart/form-data">';
    echo '<input type="hidden" name="action" value="bd_news_intake_upload">';
    wp_nonce_field('bd_news_intake_upload');
    echo '<table class="form-table" role="presentation"><tbody>';
    echo '<tr><th scope="row"><label for="bd-news-intake-file">'.esc_html('Story JSON file').'</label></th><td>';
    echo '<input id="bd-news-intake-file" type="file" name="story_json" accept=".json,application/json,text/plain">';
    echo '<p class="description">'.esc_html('Fields: desk, language, section, title, lead, body, quotes, tags, source_url, date, content_hash. Max 1 MB.').'</p></td></tr>';
    echo '<tr><th scope="row"><label for="bd-news-intake-jobkey">'.esc_html('Job key (optional)').'</label></th><td>';
    echo '<input id="bd-news-intake-jobkey" class="regular-text" type="text" name="job_key" maxlength="190" value="">';
    echo '<p class="description">'.esc_html('A repeated job key or repeated content hash returns the already-imported result.').'</p></td></tr>';
    echo '<tr><th scope="row"><label for="bd-news-intake-text">'.esc_html('Or paste JSON').'</label></th><td>';
    echo '<textarea id="bd-news-intake-text" name="story_json_text" rows="10" cols="80" class="large-text code"></textarea></td></tr>';
    echo '</tbody></table>';
    submit_button('Import story JSON');
    echo '</form>';

    global $wpdb;
    $rows=(array)$wpdb->get_results(
        'SELECT id,desk,day,language,section,status,quote_check,content_hash,job_id,draft_id,post_id,error,created_at FROM '.bd_news_intake_table().' ORDER BY id DESC LIMIT 20',
        ARRAY_A
    );
    echo '<h2>'.esc_html('Recent imports').'</h2>';
    echo '<table class="widefat striped"><thead><tr>';
    foreach (['ID','Desk','Day','Language','Section','Status','Quotes','Hash','Post','Error','Created (UTC)'] as $h) echo '<th>'.esc_html($h).'</th>';
    echo '</tr></thead><tbody>';
    if ($rows===[]) {
        echo '<tr><td colspan="11">'.esc_html('No story JSON imported yet.').'</td></tr>';
    }
    foreach ($rows as $r) {
        echo '<tr>';
        echo '<td>'.esc_html((string)($r['id']??'')).'</td>';
        echo '<td>'.esc_html((string)($r['desk']??'')).'</td>';
        echo '<td>'.esc_html((string)($r['day']??'')).'</td>';
        echo '<td>'.esc_html((string)($r['language']??'')).'</td>';
        echo '<td>'.esc_html((string)($r['section']??'')).'</td>';
        echo '<td>'.esc_html((string)($r['status']??'')).'</td>';
        echo '<td>'.esc_html((string)($r['quote_check']??'')).'</td>';
        echo '<td><code>'.esc_html(substr((string)($r['content_hash']??''),0,12)).'</code></td>';
        echo '<td>'.esc_html((string)((int)($r['post_id']??0)?:'-')).'</td>';
        echo '<td>'.esc_html((string)($r['error']??'')).'</td>';
        echo '<td>'.esc_html((string)($r['created_at']??'')).'</td>';
        echo '</tr>';
    }
    echo '</tbody></table></div>';
}
