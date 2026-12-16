<?php
/**
 * Admin screens: dashboard, quarantine queue, settings and tools.
 * Every write needs manage_options and a nonce. All service work is in the engine.
 */
declare(strict_types=1);
defined('ABSPATH')||exit;

add_action('admin_menu','bd_spam_admin_menu',20);
add_action('admin_init','bd_spam_maybe_purge');
add_action('admin_post_bd_spam_action','bd_spam_admin_post');

function bd_spam_admin_menu(): void {
    $title='Anti-Spam'; $cap='manage_options'; $slug='bd-antispam';
    if(function_exists('bd_admin_page')||function_exists('bd_audit')){
        add_submenu_page('bd',$title,$title,$cap,$slug,'bd_spam_admin_page');
    } else {
        add_menu_page($title,$title,$cap,$slug,'bd_spam_admin_page','dashicons-shield-alt',58);
    }
}

function bd_spam_admin_nonce_fields(): string {
    return wp_nonce_field('bd_spam_action','_wpnonce',true,true)
        .'<input type="hidden" name="action" value="bd_spam_action">';
}

function bd_spam_admin_post(): void {
    if(!current_user_can('manage_options')) wp_die(esc_html__('Not allowed.','blank-desk-antispam'),'',['response'=>403]);
    check_admin_referer('bd_spam_action');
    $action=sanitize_key((string)($_POST['bd_action']??''));
    $post=wp_unslash($_POST);
    $result=bd_spam_admin_handle($action,is_array($post)?$post:[]);
    $redirect=wp_get_referer();
    if(!$redirect) $redirect=admin_url('admin.php?page=bd-antispam');
    $redirect=remove_query_arg('bd_spam_msg',$redirect);
    $redirect=add_query_arg('bd_spam_msg',sanitize_key((string)($result['msg']??'done')),$redirect);
    wp_safe_redirect($redirect);
    exit;
}

/** Handle a settings save, review decision, bulk action, reset or purge. */
function bd_spam_admin_handle(string $action,array $post): array {
    if($action==='save_settings'){
        bd_spam_save_settings($post);
        foreach(['email','domain','keyword'] as $type) bd_spam_save_list('blocklist',$type,(string)($post['blocklist_'.$type]??''));
        foreach(['email','domain'] as $type) bd_spam_save_list('allowlist',$type,(string)($post['allowlist_'.$type]??''));
        foreach(['blocklist','allowlist'] as $kind){
            if(!empty($post['clear_'.$kind.'_ips'])) bd_spam_save_list($kind,'ip','');
            $raw=trim((string)($post[$kind.'_ips']??''));
            if($raw!=='') bd_spam_add_to_list($kind,'ip',$raw);
        }
        bd_spam_audit('spam:settings','save','ok');
        return ['msg'=>'settings_saved'];
    }
    if($action==='review'){
        $id=(int)($post['log_id']??0);
        $decision=sanitize_key((string)($post['decision']??''));
        $ok=bd_spam_admin_review($id,$decision);
        return ['msg'=>$ok?'review_'.$decision:'review_failed'];
    }
    if($action==='bulk'){
        $ids=array_values(array_filter(array_map('intval',(array)($post['ids']??[])),static fn(int $id): bool=>$id>0));
        $decision=sanitize_key((string)($post['bulk_decision']??''));
        if($ids===[]||!in_array($decision,['spam','ham','delete'],true)) return ['msg'=>'bulk_empty'];
        $done=0; foreach($ids as $id){ if(bd_spam_admin_review($id,$decision)) $done++; }
        return ['msg'=>'bulk_done'];
    }
    if($action==='reset_model'){
        $ok=bd_spam_model_reset();
        return ['msg'=>$ok?'model_reset':'model_reset_failed'];
    }
    if($action==='purge'){
        bd_spam_purge_old();
        update_option('bd_spam_last_purge',time(),false);
        return ['msg'=>'purged'];
    }
    return ['msg'=>'unknown'];
}

function bd_spam_admin_pct(float $score): string {
    return number_format_i18n($score*100,1).'%';
}

function bd_spam_admin_reasons_text(string $json): string {
    $reasons=json_decode($json,true);
    if(!is_array($reasons)) return '';
    $texts=[];
    foreach($reasons as $r){ if(is_array($r)&&isset($r['text'])&&(string)$r['text']!=='') $texts[]=(string)$r['text']; }
    return implode('; ',array_slice($texts,0,5));
}

function bd_spam_admin_tabs(string $tab): void {
    $tabs=['dashboard'=>'Dashboard','quarantine'=>'Quarantine','settings'=>'Settings','tools'=>'Tools'];
    echo '<nav class="nav-tab-wrapper" aria-label="Anti-Spam sections">';
    foreach($tabs as $key=>$label){
        echo '<a class="nav-tab'.($tab===$key?' nav-tab-active':'').'" href="'.esc_url(admin_url('admin.php?page=bd-antispam&tab='.$key)).'">'.esc_html($label).'</a>';
    }
    echo '</nav>';
}

function bd_spam_admin_notices(): void {
    $msg=sanitize_key((string)($_GET['bd_spam_msg']??''));
    if($msg==='') return;
    $messages=[
        'settings_saved'=>['success','Settings saved.'],
        'review_spam'=>['success','Item marked as spam. The model learned from this decision.'],
        'review_ham'=>['success','Item marked as not spam. The model learned from this decision.'],
        'review_delete'=>['success','Log entry deleted.'],
        'bulk_done'=>['success','Bulk action finished.'],
        'bulk_empty'=>['warning','Select at least one item and an action.'],
        'model_reset'=>['success','Model reset. The built-in training data was loaded again.'],
        'model_reset_failed'=>['error','Model reset failed. Check the database and try again.'],
        'purged'=>['success','Old log entries purged according to the retention setting.'],
        'review_failed'=>['error','The review action could not be completed.'],
    ];
    $hit=$messages[$msg]??['info','Action finished.'];
    echo '<div class="notice notice-'.esc_attr($hit[0]).' is-dismissible"><p>'.esc_html($hit[1]).'</p></div>';
}

function bd_spam_admin_page(): void {
    if(!current_user_can('manage_options')) wp_die(esc_html__('Not allowed.','blank-desk-antispam'),'',['response'=>403]);
    $tab=sanitize_key((string)($_GET['tab']??'dashboard'));
    if(!in_array($tab,['dashboard','quarantine','settings','tools'],true)) $tab='dashboard';
    $settings=bd_spam_settings();
    echo '<div class="wrap bdsp-wrap">';
    echo '<style>.bdsp-cards{display:flex;flex-wrap:wrap;gap:12px;margin:16px 0}.bdsp-card{background:#fff;border:1px solid #c3c4c7;border-radius:4px;padding:12px 16px;min-width:150px;flex:1 1 160px}.bdsp-card b{display:block;font-size:24px;line-height:1.35}.bdsp-card span{color:#50575e}.bdsp-ok{color:#007017;font-weight:600}.bdsp-off{color:#b32d2e;font-weight:600}.bdsp-muted{color:#646970}.bdsp-table-wrap{overflow-x:auto;margin:0 0 8px}.bdsp-table{width:100%;min-width:920px;table-layout:fixed}.bdsp-table th,.bdsp-table td{box-sizing:border-box;vertical-align:top;padding:8px;overflow-wrap:anywhere}.bdsp-table .check-column{width:28px;padding-left:8px;padding-right:4px}.bdsp-table .bdsp-col-id{width:38px}.bdsp-table .bdsp-col-source{width:104px}.bdsp-table .bdsp-col-verdict{width:72px}.bdsp-table .bdsp-col-from{width:140px}.bdsp-table .bdsp-col-reasons{width:185px}.bdsp-table .bdsp-col-status{width:96px}.bdsp-table .bdsp-col-when{width:100px}.bdsp-table .bdsp-col-actions{width:108px}.bdsp-nowrap{white-space:nowrap}.bdsp-email{display:block;color:#50575e;font-size:12px}.bdsp-reasons{font-size:12px;color:#50575e}.bdsp-actions form{display:block;margin:0 0 4px}.bdsp-actions form:last-child{margin-bottom:0}.bdsp-actions .button{width:100%;padding:0 8px;text-align:center}</style>';
    echo '<h1>Blank Desk Anti-Spam</h1>';
    bd_spam_admin_notices();
    bd_spam_admin_tabs($tab);
    if($tab==='quarantine') bd_spam_admin_render_quarantine();
    elseif($tab==='settings') bd_spam_admin_render_settings($settings);
    elseif($tab==='tools') bd_spam_admin_render_tools();
    else bd_spam_admin_render_dashboard($settings);
    echo '</div>';
}

function bd_spam_admin_render_dashboard(array $settings): void {
    global $wpdb;
    $stats=bd_spam_stats();
    $counts=bd_spam_log_counts();
    $model=bd_spam_model();
    $vocab=(int)$wpdb->get_var('SELECT COUNT(*) FROM '.bd_spam_table_tokens());
    if(empty($settings['enabled'])){
        echo '<div class="notice notice-warning"><p><strong>Protection is off.</strong> Turn it on in Settings.</p></div>';
    } elseif($settings['mode']==='test'){
        echo '<div class="notice notice-warning"><p><strong>Test mode is on.</strong> Items are classified and logged, but nothing is blocked.</p></div>';
    }
    $akismetActive=false;
    if(function_exists('is_plugin_active')&&is_plugin_active('akismet/akismet.php')) $akismetActive=true;
    elseif(!function_exists('is_plugin_active')&&file_exists(WP_PLUGIN_DIR.'/akismet/akismet.php')){
        $active=(array)get_option('active_plugins',[]);
        if(in_array('akismet/akismet.php',$active,true)) $akismetActive=true;
    }
    if($akismetActive){
        echo '<div class="notice notice-info"><p><strong>Akismet is also active.</strong> Two anti-spam plugins will check every message. Deactivate Akismet on the <a href="'.esc_url(admin_url('plugins.php')).'">Plugins screen</a> to use this plugin alone.</p></div>';
    }
    echo '<p>Local spam protection for comments and contact forms. No API key, no cloud calls and no visitor tracking. Your moderation decisions train this site\'s own model.</p>';
    echo '<div class="bdsp-cards">';
    $cards=[
        ['Protection',!empty($settings['enabled'])?'On':'Off'],
        ['Checked',$stats['checked']],
        ['Caught as spam',$stats['spam']],
        ['Held for review',$stats['hold']],
        ['Blocked or spammed',$stats['blocked']],
        ['Ready to review',$counts['new']],
        ['Learned from you',$stats['learned_spam']+$stats['learned_ham']],
        ['Model vocabulary',$vocab],
    ];
    foreach($cards as $card){
        echo '<div class="bdsp-card"><b>'.esc_html((string)$card[1]).'</b><span>'.esc_html((string)$card[0]).'</span></div>';
    }
    echo '</div>';
    echo '<p>Mode: <strong>'.esc_html($settings['mode']==='live'?'Live (blocking)':'Test (log only)').'</strong>. Spam threshold: <strong>'.esc_html(bd_spam_admin_pct((float)$settings['spam_threshold'])).'</strong>. Review threshold: <strong>'.esc_html(bd_spam_admin_pct((float)$settings['hold_threshold'])).'</strong>. Model: <strong>'.(int)$model['doc_spam'].'</strong> spam and <strong>'.(int)$model['doc_ham'].'</strong> safe examples' . ($model['updated_at']!==''?' (last update '.esc_html((string)$model['updated_at']).' UTC)':'').'.</p>';
    echo '<p><a class="button button-primary" href="'.esc_url(admin_url('admin.php?page=bd-antispam&tab=quarantine')).'">Open quarantine</a> <a class="button" href="'.esc_url(admin_url('admin.php?page=bd-antispam&tab=settings')).'">Settings</a> <a class="button" href="'.esc_url(admin_url('admin.php?page=bd-antispam&tab=tools')).'">Test and tools</a></p>';

    echo '<h2>Form and comment integrations</h2>';
    echo '<table class="widefat striped"><thead><tr><th>Source</th><th>Status</th><th>Hook</th><th>Protection</th></tr></thead><tbody>';
    foreach(bd_spam_integrations() as $key=>$row){
        $active=!empty($row['active']);
        $on=$key==='comments'?!empty($settings['protect_comments']):!empty($settings['protect_forms']);
        if(!$active) $state='<span class="bdsp-muted">Not installed</span>';
        elseif(!empty($settings['enabled'])&&$on) $state='<span class="bdsp-ok">Protected</span>';
        else $state='<span class="bdsp-off">Off</span>';
        echo '<tr><td><strong>'.esc_html((string)$row['label']).'</strong></td><td>'.($active?'<span class="bdsp-ok">Detected</span>':'<span class="bdsp-muted">Not detected</span>').'</td><td><code>'.esc_html((string)$row['detail']).'</code></td><td>'.$state.'</td></tr>';
    }
    echo '</tbody></table>';
    echo '<p class="description">Detected means the plugin is active on this site right now. The hooks are always registered, so a form plugin is protected as soon as it is activated.</p>';

    echo '<h2>How a message is checked</h2>';
    echo '<ol><li><strong>Allowlist and hard rules.</strong> Trusted emails, domains or IPs pass. A filled hidden field, an instant submit, a blocklisted entry or too many sends from one sender stops the message.</li>';
    echo '<li><strong>Local machine learning.</strong> A Naive Bayes model scores the wording using a built-in multilingual spam corpus plus every decision you make in Quarantine or on the Comments screen.</li>';
    echo '<li><strong>Clue checks.</strong> Links, link shorteners, risky domains, promotional phrases, capital letters, repeated characters, disposable email addresses and script-like browser signatures add or support the score.</li>';
    echo '<li><strong>Action.</strong> Comments above the spam threshold go to Spam, and mid-score comments are held for moderation. Form messages at or above the spam threshold are blocked before email is sent. Mid-score form messages are logged in Quarantine for review but are still delivered, so a real enquiry is not lost.</li></ol>';
    echo '<p class="description">Retention: quarantine rows are deleted after '.(int)$settings['retention_days'].' days. Raw IP addresses are never stored; only a keyed one-way hash is kept.</p>';
}

function bd_spam_admin_render_quarantine(): void {
    $allowedStatuses=['new','spam','ham','trash','all'];
    $status=sanitize_key((string)($_GET['status']??'new'));
    if(!in_array($status,$allowedStatuses,true)) $status='new';
    $source=sanitize_key((string)($_GET['source']??''));
    $paged=max(1,(int)($_GET['paged']??1));
    $result=bd_spam_log_query(['status'=>$status,'source'=>$source,'page'=>$paged,'per_page'=>20]);
    $counts=bd_spam_log_counts();
    $sources=bd_spam_log_sources();
    $statusLabels=['new'=>'Ready to review','spam'=>'Spam','ham'=>'Not spam','trash'=>'Trash','all'=>'All'];
    echo '<h2>Quarantine</h2>';
    echo '<p>Messages caught as spam or held for review. Marking an item as <strong>Spam</strong> or <strong>Not spam</strong> trains the model. Comments are moved in the normal WordPress comment queue too.</p>';
    echo '<p>';
    foreach($allowedStatuses as $s){
        $url=add_query_arg(['page'=>'bd-antispam','tab'=>'quarantine','status'=>$s,'source'=>$source],admin_url('admin.php'));
        echo '<a href="'.esc_url($url).'" class="button'.($status===$s?' button-primary':'').'" style="margin:0 4px 4px 0">'.esc_html($statusLabels[$s]).' ('.(int)$counts[$s].')</a>';
    }
    echo '</p>';
    echo '<form method="get" action="'.esc_url(admin_url('admin.php')).'" style="margin:12px 0"><input type="hidden" name="page" value="bd-antispam"><input type="hidden" name="tab" value="quarantine"><input type="hidden" name="status" value="'.esc_attr($status).'">';
    echo '<label for="bdsp-source-filter">Source</label> <select id="bdsp-source-filter" name="source"><option value="">All sources</option>';
    foreach($sources as $s) echo '<option value="'.esc_attr($s).'"'.selected($source,$s,false).'>'.esc_html($s).'</option>';
    echo '</select> <button class="button">Filter</button>';
    $reset=add_query_arg(['page'=>'bd-antispam','tab'=>'quarantine','status'=>$status],admin_url('admin.php'));
    echo ' <a class="button-link" href="'.esc_url($reset).'">Reset source</a></form>';

    // Bulk form: checkboxes in the table point back to this form with the form attribute.
    echo '<form id="bdsp-bulk-form" method="post" action="'.esc_url(admin_url('admin-post.php')).'">'.bd_spam_admin_nonce_fields().'<input type="hidden" name="bd_action" value="bulk">';
    echo '<div class="tablenav top"><div class="alignleft actions"><label class="screen-reader-text" for="bdsp-bulk-decision">Bulk action</label><select id="bdsp-bulk-decision" name="bulk_decision"><option value="">Bulk action</option><option value="spam">Mark as spam</option><option value="ham">Mark as not spam</option><option value="delete">Delete log entries</option></select> <button class="button">Apply</button></div></div>';
    echo '</form>';

    echo '<div class="bdsp-table-wrap"><table class="widefat striped bdsp-table"><thead><tr>';
    echo '<td class="manage-column column-cb check-column"><input type="checkbox" aria-label="Select all" onclick="document.querySelectorAll(\'.bdsp-cb\').forEach(function(c){c.checked=this.checked;}.bind(this));"></td>';
    echo '<th scope="col" class="manage-column bdsp-col-id">ID</th><th scope="col" class="manage-column bdsp-col-source">Source</th><th scope="col" class="manage-column bdsp-col-verdict">Verdict / score</th><th scope="col" class="manage-column bdsp-col-from">From</th><th scope="col" class="manage-column bdsp-col-message">Message</th><th scope="col" class="manage-column bdsp-col-reasons">Reasons</th><th scope="col" class="manage-column bdsp-col-status">Status</th><th scope="col" class="manage-column bdsp-col-when">When (UTC)</th><th scope="col" class="manage-column bdsp-col-actions">Actions</th></tr></thead><tbody>';
    if($result['rows']===[]){
        echo '<tr><td colspan="10">No items in this view.</td></tr>';
    }
    $verdictLabels=['spam'=>'Spam','hold'=>'Review','ham'=>'Safe'];
    foreach($result['rows'] as $row){
        $id=(int)$row['id'];
        $reasons=bd_spam_admin_reasons_text((string)$row['reasons']);
        $excerpt=bd_spam_truncate((string)$row['excerpt'],280);
        $sourceLabel=(string)$row['source'];
        if($sourceLabel==='comment'&&(int)$row['source_ref']>0){
            $edit=get_edit_comment_link((int)$row['source_ref']);
            if(is_string($edit)&&$edit!=='') $sourceLabel='<a href="'.esc_url($edit).'">comment #'.(int)$row['source_ref'].'</a>';
            else $sourceLabel='comment #'.(int)$row['source_ref'];
        } else $sourceLabel=esc_html($sourceLabel);
        $author=trim((string)$row['author']);
        $email=trim((string)$row['email']);
        $whenBits=preg_split('/\s+/',trim((string)$row['created_at']),2);
        $verdict=(string)$row['verdict'];
        echo '<tr>';
        echo '<th scope="row" class="check-column"><input class="bdsp-cb" type="checkbox" name="ids[]" value="'.esc_attr((string)$id).'" form="bdsp-bulk-form" aria-label="Select item '.esc_attr((string)$id).'"></th>';
        echo '<td class="bdsp-col-id">'.esc_html((string)$id).'</td>';
        echo '<td class="bdsp-col-source">'.$sourceLabel.'</td>';
        echo '<td class="bdsp-col-verdict"><strong>'.esc_html($verdictLabels[$verdict]??$verdict).'</strong><br>'.esc_html(bd_spam_admin_pct((float)$row['score'])).'</td>';
        echo '<td class="bdsp-col-from">';
        if($author!=='') echo esc_html($author);
        if($email!=='') echo '<span class="bdsp-email">'.esc_html($email).'</span>';
        if($author===''&&$email==='') echo '-';
        echo '</td>';
        echo '<td class="bdsp-excerpt bdsp-col-message">'.esc_html($excerpt).'</td>';
        echo '<td class="bdsp-reasons bdsp-col-reasons">'.esc_html($reasons!==''?$reasons:'-').'</td>';
        echo '<td class="bdsp-col-status">'.esc_html($statusLabels[$row['status']]??(string)$row['status']).'</td>';
        echo '<td class="bdsp-col-when">'.(is_array($whenBits)&&($whenBits[0]??'')!==''?'<span class="bdsp-nowrap">'.esc_html((string)$whenBits[0]).'</span>'.(isset($whenBits[1])?'<br><span class="bdsp-nowrap">'.esc_html((string)$whenBits[1]).'</span>':''):'-').'</td>';
        echo '<td class="bdsp-col-actions"><div class="bdsp-actions">';
        foreach(['spam'=>'Mark spam','ham'=>'Not spam'] as $decision=>$label){
            echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'">'.bd_spam_admin_nonce_fields().'<input type="hidden" name="bd_action" value="review"><input type="hidden" name="log_id" value="'.esc_attr((string)$id).'"><input type="hidden" name="decision" value="'.esc_attr($decision).'"><button class="button button-small'.($decision==='ham'?' button-primary':'').'">'.esc_html($label).'</button></form>';
        }
        echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'" onsubmit="return confirm(\'Delete this log entry? This does not delete a comment.\');">'.bd_spam_admin_nonce_fields().'<input type="hidden" name="bd_action" value="review"><input type="hidden" name="log_id" value="'.esc_attr((string)$id).'"><input type="hidden" name="decision" value="delete"><button class="button button-small button-link-delete">Delete entry</button></form>';
        echo '</div></td></tr>';
    }
    echo '</tbody></table></div>';
    if($result['pages']>1){
        $base=admin_url('admin.php').'?page=bd-antispam&tab=quarantine&status='.rawurlencode($status).'&source='.rawurlencode($source).'&paged=%#%';
        $links=paginate_links(['base'=>$base,'format'=>'','current'=>$result['page'],'total'=>$result['pages'],'prev_text'=>'&laquo;','next_text'=>'&raquo;','add_args'=>false]);
        if(is_array($links)&&$links!==[]) echo '<div class="tablenav bottom"><div class="tablenav-pages">'.wp_kses_post(implode(' ',$links)).'</div></div>';
    }
    echo '<p class="description">Showing '.(int)count($result['rows']).' of '.(int)$result['total'].' item(s). Log entries are kept for '.(int)bd_spam_settings()['retention_days'].' days. Raw IPs are not shown because only one-way hashes are stored.</p>';
}

function bd_spam_admin_render_settings(array $settings): void {
    $block=bd_spam_lists_all('blocklist'); $allow=bd_spam_lists_all('allowlist');
    echo '<h2>Settings</h2>';
    echo '<form id="bdsp-settings-form" method="post" action="'.esc_url(admin_url('admin-post.php')).'">'.bd_spam_admin_nonce_fields().'<input type="hidden" name="bd_action" value="save_settings">';
    echo '<h2>Protection</h2><table class="form-table" role="presentation"><tbody>';
    $checkbox=static function(string $name,string $label,bool $checked,string $help): void {
        $parts=explode('. ',$help,2);
        $checkLabel=$parts[0]??$label;
        $helpText=$parts[1]??$help;
        echo '<tr><th scope="row">'.esc_html($label).'</th><td><input type="hidden" name="'.esc_attr($name).'" value="0"><label for="bdsp-'.esc_attr($name).'"><input type="checkbox" id="bdsp-'.esc_attr($name).'" name="'.esc_attr($name).'" value="1"'.checked($checked,true,false).'> '.esc_html($checkLabel).'</label><p class="description">'.esc_html($helpText).'</p></td></tr>';
    };
    $checkbox('enabled','Protection',$settings['enabled'],'Turn protection on. The master switch. Off means no checks, no logs and no blocks.');
    $checkbox('protect_comments','Comments',$settings['protect_comments'],'Protect comments. Applies to the comment form, replies and REST comments. Comments from users who can moderate are skipped.');
    $checkbox('protect_forms','Contact forms',$settings['protect_forms'],'Protect contact forms. Applies to Contact Form 7, WPForms, Elementor Pro Forms, Jetpack Contact Form and custom calls to bd_spam_check_form().');
    echo '<tr><th scope="row"><label for="bdsp-mode">Mode</label></th><td><select id="bdsp-mode" name="mode"><option value="live"'.selected($settings['mode'],'live',false).'>Live: block spam and hold review items</option><option value="test"'.selected($settings['mode'],'test',false).'>Test: classify and log only, block nothing</option></select><p class="description">Use Test mode first on a busy site to see what the classifier catches before it blocks anything.</p></td></tr>';
    echo '</tbody></table>';

    echo '<h2>Thresholds, rate limit and retention</h2><table class="form-table" role="presentation"><tbody>';
    $numbers=[
        ['spam_threshold','Spam threshold','0.50','0.999','0.01','Score at or above this value is spam and is blocked (or sent to the comment spam queue).'],
        ['hold_threshold','Review threshold','0.10','0.99','0.01','Score at or above this value but below the spam threshold is held for moderation on comments. Form messages in this band are logged for review but still delivered. Must be lower than the spam threshold.'],
        ['rate_limit','Submissions allowed per sender','0','1000','1','Maximum checks from one sender in the window before further submissions are blocked. 0 turns the rate limit off.'],
        ['rate_window','Rate limit window (seconds)','60','86400','60','Time window for the per-sender rate limit.'],
        ['retention_days','Keep quarantine log (days)','1','3650','1','Older quarantine rows are deleted automatically by housekeeping.'],
    ];
    foreach($numbers as $n){
        echo '<tr><th scope="row"><label for="bdsp-'.$n[0].'">'.esc_html($n[1]).'</label></th><td><input type="number" id="bdsp-'.$n[0].'" name="'.$n[0].'" min="'.$n[2].'" max="'.$n[3].'" step="'.$n[4].'" value="'.esc_attr((string)$settings[$n[0]]).'" class="small-text"><p class="description">'.esc_html($n[5]).'</p></td></tr>';
    }
    echo '</tbody></table>';

    echo '<h2>Blocklist</h2><p>Entries are matched before the classifier. One entry per line. Emails can be exact (<code>name@example.com</code>) or a whole domain (<code>@example.com</code>). Domains also match subdomains. Keywords are plain case-insensitive text.</p>';
    echo '<table class="form-table" role="presentation"><tbody>';
    foreach(['email'=>'Blocked emails','domain'=>'Blocked domains','keyword'=>'Blocked keywords'] as $type=>$label){
        echo '<tr><th scope="row"><label for="bdsp-blocklist-'.$type.'">'.esc_html($label).'</label></th><td><textarea id="bdsp-blocklist-'.$type.'" name="blocklist_'.$type.'" rows="4" class="large-text code" spellcheck="false">'.esc_textarea(implode("\n",(array)($block[$type]??[]))).'</textarea></td></tr>';
    }
    echo '<tr><th scope="row"><label for="bdsp-blocklist-ips">Add blocked IP addresses</label></th><td><textarea id="bdsp-blocklist-ips" name="blocklist_ips" rows="2" class="large-text code" spellcheck="false" placeholder="203.0.113.10"></textarea><p class="description">Existing: '.(int)count($block['ip']).' address(es), stored as one-way hashes. Enter new IPs to add. <label><input type="checkbox" name="clear_blocklist_ips" value="1"> Clear the existing IP blocklist</label></p></td></tr>';
    echo '</tbody></table>';

    echo '<h2>Allowlist</h2><p>Trusted senders skip all checks, including the classifier. Use this for regular columnists, known contacts and your own test address. Allowlist keywords are not used.</p>';
    echo '<table class="form-table" role="presentation"><tbody>';
    foreach(['email'=>'Allowed emails','domain'=>'Allowed domains'] as $type=>$label){
        echo '<tr><th scope="row"><label for="bdsp-allowlist-'.$type.'">'.esc_html($label).'</label></th><td><textarea id="bdsp-allowlist-'.$type.'" name="allowlist_'.$type.'" rows="3" class="large-text code" spellcheck="false">'.esc_textarea(implode("\n",(array)($allow[$type]??[]))).'</textarea></td></tr>';
    }
    echo '<tr><th scope="row"><label for="bdsp-allowlist-ips">Add allowed IP addresses</label></th><td><textarea id="bdsp-allowlist-ips" name="allowlist_ips" rows="2" class="large-text code" spellcheck="false" placeholder="198.51.100.20"></textarea><p class="description">Existing: '.(int)count($allow['ip']).' address(es), stored as one-way hashes. Enter new IPs to add. <label><input type="checkbox" name="clear_allowlist_ips" value="1"> Clear the existing IP allowlist</label></p></td></tr>';
    echo '</tbody></table>';
    echo '<p><button type="submit" class="button button-primary">Save settings</button></p></form>';
    echo '<p class="description">Saving writes an audit row when the Blank Desk audit service is active.</p>';
}

function bd_spam_admin_render_tools(): void {
    global $wpdb;
    $model=bd_spam_model();
    $settings=bd_spam_settings();
    $stats=$wpdb->get_row('SELECT COUNT(*) AS vocab, COALESCE(SUM(spam),0) AS spam_tokens, COALESCE(SUM(ham),0) AS ham_tokens FROM '.bd_spam_table_tokens(),ARRAY_A);
    $vocab=(int)($stats['vocab']??0); $spamTokens=(int)($stats['spam_tokens']??0); $hamTokens=(int)($stats['ham_tokens']??0);
    echo '<h2>Test a message</h2>';
    echo '<p>Run the classifier on sample text without saving a log row, changing counters or training the model. Rate limits and browser-signature clues are skipped here.</p>';
    $in=[];
    if(isset($_POST['bd_spam_test'])&&check_admin_referer('bd_spam_tools')){
        $in=wp_unslash($_POST);
        $payload=[
            'source'=>'preview','context'=>'form','skip_ua'=>true,
            'content'=>sanitize_textarea_field((string)($in['content']??'')),
            'author'=>sanitize_text_field((string)($in['author']??'')),
            'email'=>sanitize_email((string)($in['email']??'')),
            'url'=>esc_url_raw((string)($in['url']??'')),
            'subject'=>sanitize_text_field((string)($in['subject']??'')),
        ];
        $res=bd_spam_preview($payload);
        echo '<div class="notice notice-info"><p><strong>Result: '.esc_html(strtoupper((string)$res['verdict'])).'</strong> at score '.esc_html(bd_spam_admin_pct((float)$res['score'])).'. The live threshold is '.esc_html(bd_spam_admin_pct((float)$settings['spam_threshold'])).' for spam and '.esc_html(bd_spam_admin_pct((float)$settings['hold_threshold'])).' for review. On forms, only the spam band blocks; the review band is logged and delivered.</p>';
        if(!empty($res['reasons'])){
            echo '<ul style="margin-left:20px;list-style:disc">';
            foreach($res['reasons'] as $r){ if(is_array($r)) echo '<li>'.esc_html((string)($r['text']??'')).' <span class="description">(+'.esc_html((string)($r['weight']??'0')).')</span></li>'; }
            echo '</ul>';
        } else echo '<p>No spam clue or suspicious wording was found.</p>';
        echo '</div>';
    }
    echo '<form method="post" action="'.esc_url(admin_url('admin.php?page=bd-antispam&tab=tools')).'">';
    wp_nonce_field('bd_spam_tools');
    echo '<input type="hidden" name="bd_spam_test" value="1">';
    echo '<table class="form-table" role="presentation"><tbody>';
    echo '<tr><th scope="row"><label for="bdsp-test-subject">Subject</label></th><td><input type="text" id="bdsp-test-subject" name="subject" class="regular-text" value="'.esc_attr((string)($in['subject']??'')).'"></td></tr>';
    echo '<tr><th scope="row"><label for="bdsp-test-author">Name</label></th><td><input type="text" id="bdsp-test-author" name="author" class="regular-text" value="'.esc_attr((string)($in['author']??'')).'"></td></tr>';
    echo '<tr><th scope="row"><label for="bdsp-test-email">Email</label></th><td><input type="email" id="bdsp-test-email" name="email" class="regular-text" value="'.esc_attr((string)($in['email']??'')).'"></td></tr>';
    echo '<tr><th scope="row"><label for="bdsp-test-url">Website</label></th><td><input type="url" id="bdsp-test-url" name="url" class="regular-text" value="'.esc_attr((string)($in['url']??'')).'"></td></tr>';
    echo '<tr><th scope="row"><label for="bdsp-test-content">Message</label></th><td><textarea id="bdsp-test-content" name="content" rows="5" class="large-text">'.esc_textarea((string)($in['content']??'')).'</textarea></td></tr>';
    echo '</tbody></table><p><button type="submit" class="button button-primary">Test message</button></p></form>';

    echo '<h2>Model</h2>';
    echo '<table class="widefat striped" style="max-width:720px"><tbody>';
    foreach([
        'Spam examples'=>(int)$model['doc_spam'],
        'Safe examples'=>(int)$model['doc_ham'],
        'Spam token occurrences'=>$spamTokens,
        'Safe token occurrences'=>$hamTokens,
        'Vocabulary size'=>$vocab,
        'Seed version'=>(int)$model['seed_version'],
        'Last trained (UTC)'=>((string)$model['updated_at']!==''?(string)$model['updated_at']:'never'),
    ] as $label=>$value){ echo '<tr><td>'.esc_html((string)$label).'</td><td><strong>'.esc_html((string)$value).'</strong></td></tr>'; }
    echo '</tbody></table>';
    echo '<p>Moderation decisions in Quarantine and on the Comments screen add labelled examples to this model. Reset removes everything the site learned and loads the built-in corpus again.</p>';
    echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'" onsubmit="return confirm(\'Reset the model and lose all learned examples?\');" style="display:inline-block;margin-right:12px">'.bd_spam_admin_nonce_fields().'<input type="hidden" name="bd_action" value="reset_model"><button class="button">Reset model</button></form>';
    echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'" style="display:inline-block">'.bd_spam_admin_nonce_fields().'<input type="hidden" name="bd_action" value="purge"><button class="button">Purge old log entries now</button></form>';
    echo '<p class="description">Retention is '.(int)$settings['retention_days'].' days. Purging uses that setting and keeps newer rows. On forms, only the spam threshold blocks; a review-band form message is logged and delivered.</p>';
}
