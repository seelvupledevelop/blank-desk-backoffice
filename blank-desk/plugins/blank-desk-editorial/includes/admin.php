<?php
declare(strict_types=1);
use EclecticEdition\BlankDesk\Editions;
/**
 * Admin screens: Editions and languages, Newsroom queue, Issue register, Bulk preview.
 *
 * Each form post calls the same desk service functions the REST routes call
 * (bd_save_editions, bd_queue_decision, bd_issue_create, bd_bulk_preview, bd_bulk_execute).
 * A screen never decides access by itself.
 */
defined('ABSPATH')||exit;

add_action('admin_menu',function(){
    add_submenu_page('bd','Editions','Editions','manage_options','bd-editions','bd_admin_editions');
    add_submenu_page('bd','Queue','Queue','edit_posts','bd-queue','bd_admin_queue');
    add_submenu_page('bd','Issues','Issues','edit_posts','bd-issues','bd_admin_issues');
    add_submenu_page('bd','Bulk preview','Bulk preview','edit_posts','bd-bulk','bd_admin_bulk');
    add_submenu_page('bd','Desk front page','Desk front page','edit_posts','bd-front','bd_admin_front');
    add_submenu_page('bd','Migrate','Migrate','edit_posts','bd-migrate','bd_admin_migrate');
},20); // after core registers the Blank Desk menu, so the page hook names match

function bd_admin_msg(): string {
    if(!isset($_GET['bd_msg'])) return '';
    $msg=sanitize_key((string)$_GET['bd_msg']);
    $reason=isset($_GET['bd_reason'])?sanitize_key(str_replace('.','_',(string)$_GET['bd_reason'])):'';
    $ok=in_array($msg,['saved','approved','changes','created','status','planned','done'],true);
    $text=match($msg){
        'saved'=>'Editions saved.','approved'=>'Story approved.','changes'=>'Changes requested.',
        'created'=>'Issue added.','status'=>'Issue status saved.','planned'=>'Plan ready. Review it, then execute.',
        'done'=>'Bulk run finished.','error'=>$reason!==''?'Action refused: '.$reason:'Action refused.',default=>$msg,
    };
    return '<div class="notice '.($ok?'notice-success':'notice-error').'"><p>'.esc_html($text).'</p></div>';
}
function bd_admin_redirect(string $page,string $msg,string $reason='',array $extra=[]): void {
    $args=['page'=>$page,'bd_msg'=>$msg]; if($reason!=='') $args['bd_reason']=$reason;
    wp_safe_redirect(add_query_arg(array_merge($args,$extra),admin_url('admin.php'))); exit;
}
if(!function_exists('bd_editions_opt')){ function bd_editions_opt(): array { return get_option('bd_editions',Editions::seed()); } }

// -------- Story edit screen: one true sentence about saving --------
/**
 * What really happens when a story is saved, in one sentence.
 * WordPress autosave stores a recovery copy as a revision (post_status
 * inherit); it never updates the story row, for a draft or a published story.
 * The story changes only on an explicit save (Save Draft, Submit for review,
 * Update, or bd_publish()). The sentence follows the real autosave support of
 * the post type, so it cannot promise autosave on a type that has none.
 * tests/live-admin.php proves both halves and fails when they drift apart.
 */
function bd_story_save_notice_text(?bool $autosave=null): string {
    if($autosave===null) $autosave=post_type_supports('bd_story','autosave');
    return $autosave
        ?'WordPress autosaves a recovery copy while you write; the story changes only when you press Save Draft or Update.'
        :'The story changes only when you press Save Draft or Update.';
}
/**
 * Does a sentence agree with the save behaviour?
 * False when the text is empty, claims Save is the only way (the old wrong
 * claim), does not name the save buttons, names autosave while the post type
 * has none, or leaves autosave out while the post type has it.
 */
function bd_story_save_notice_matches(string $text,bool $autosave): bool {
    $t=strtolower(trim($text));
    if($t==='') return false;
    if(str_contains($t,'only way')) return false;
    if(!str_contains($t,'save draft')||!str_contains($t,'update')) return false;
    // A negated mention ("nothing autosaves", "does not autosave") is not a promise.
    $negated=(bool)preg_match('/(no|not|never|nothing|isn\'t|doesn\'t)[^.;]{0,25}autosave/',$t);
    $promises=str_contains($t,'autosave')&&!$negated;
    return $autosave?$promises:!$promises;
}
add_action('admin_notices',function(){
    if(!function_exists('get_current_screen')) return;
    $screen=get_current_screen();
    if(!$screen||$screen->id!=='bd_story') return;
    if(!current_user_can('edit_posts')) return;
    $autosave=post_type_supports('bd_story','autosave');
    $text=bd_story_save_notice_text($autosave);
    if(!bd_story_save_notice_matches($text,$autosave)){
        error_log('Blank Desk: the story save notice does not match the save behaviour');
        return;
    }
    echo '<div class="notice notice-info bd-story-save-notice"><p>'.esc_html($text).'</p></div>';
});

// ---------------- Handlers ----------------
add_action('admin_post_bd_editions_save',function(){
    check_admin_referer('bd_editions_save');
    if(!current_user_can('manage_options')) wp_die('Denied',403);
    $in=(array)($_POST['editions']??[]);
    $out=[];
    foreach($in as $code=>$e){
        $langs=[];
        foreach((array)($e['languages']??[]) as $lc=>$l){
            if(!empty($l['remove'])) continue;
            $langs[$lc]=['segment'=>(string)($l['segment']??''),'dir'=>(string)($l['dir']??'ltr')];
        }
        $new=(array)($e['new']??[]);
        $newCode=strtolower(trim((string)($new['code']??'')));
        if($newCode!=='') $langs[$newCode]=['segment'=>(string)($new['segment']??''),'dir'=>(string)($new['dir']??'ltr')];
        $out[$code]=['segment'=>(string)($e['segment']??''),'labels'=>(array)($e['labels']??[]),'languages'=>$langs];
    }
    $r=bd_save_editions($out,get_current_user_id());
    $r['error']??null ? bd_admin_redirect('bd-editions','error',$r['error']) : bd_admin_redirect('bd-editions','saved');
});

add_action('admin_post_bd_queue_decide',function(){
    check_admin_referer('bd_queue_decide');
    if(!current_user_can('edit_posts')) wp_die('Denied',403);
    $id=(int)($_POST['story']??0);
    $decision=(string)($_POST['decision']??'');
    $note=(string)($_POST['note']??'');
    $r=bd_queue_decision($id,get_current_user_id(),$decision,$note);
    $r['error']??null ? bd_admin_redirect('bd-queue','error',$r['error']) : bd_admin_redirect('bd-queue',$decision==='approve'?'approved':'changes');
});

add_action('admin_post_bd_story_workflow',function(){
    check_admin_referer('bd_story_workflow');
    if(!current_user_can('edit_posts')) wp_die('Denied',403);
    $id=(int)($_POST['story']??0); $op=(string)($_POST['op']??''); $arg=(string)($_POST['arg']??'');
    $uid=get_current_user_id();
    $r=match($op){
        'schedule'=>bd_schedule($id,$uid,$arg),
        'correct'=>bd_correct($id,$uid,$arg),
        'retract'=>bd_retract($id,$uid,$arg),
        'return'=>bd_return_story($id,$uid,$arg),
        default=>['error'=>'bad_op'],
    };
    $r['error']??null ? bd_admin_redirect('bd-queue','error',$r['error']) : bd_admin_redirect('bd-queue','saved');
});

add_action('admin_post_bd_media_rights',function(){
    check_admin_referer('bd_media_rights');
    if(!current_user_can('edit_posts')) wp_die('Denied',403);
    $r=bd_story_set_media_rights((int)($_POST['story']??0),get_current_user_id(),(string)($_POST['rights']??''),(string)($_POST['note']??''));
    $r['error']??null ? bd_admin_redirect('bd-queue','error',$r['error']) : bd_admin_redirect('bd-queue','saved');
});

add_action('admin_post_bd_front_save',function(){
    check_admin_referer('bd_front_save');
    if(!current_user_can('edit_posts')) wp_die('Denied',403);
    $pair=(string)($_POST['edition_language']??'');
    $edition=strtok($pair,':')?:''; $locale=substr($pair,strlen($edition)+1);
    $slots=[];
    foreach((array)($_POST['slots']??[]) as $slot=>$raw){
        if(!in_array($slot,BD_FRONT_SLOTS,true)) continue;
        $ids=array_map('intval',explode(',',(string)$raw));
        $slots[$slot]=array_values(array_filter($ids,fn($i)=>$i>0));
    }
    $r=bd_front_plan_save(get_current_user_id(),$edition,$locale,$slots);
    $r['error']??null ? bd_admin_redirect('bd-front','error',$r['error']) : bd_admin_redirect('bd-front','saved');
});

add_action('admin_post_bd_import',function(){
    check_admin_referer('bd_import');
    if(!current_user_can('manage_options')) wp_die('Denied',403);
    $raw=(string)($_POST['rows']??'');
    $rows=json_decode($raw,true);
    if(!is_array($rows)){ bd_admin_redirect('bd-migrate','error','bad_json'); }
    $r=bd_import_stories($rows,get_current_user_id());
    update_option('bd_import_last_report',$r,false);
    bd_admin_redirect('bd-migrate','saved');
});

add_action('admin_post_bd_issue_create',function(){
    check_admin_referer('bd_issue_create');
    if(!current_user_can('edit_posts')) wp_die('Denied',403);
    $pair=(string)($_POST['edition_language']??'');
    $edition=strtok($pair,':')?:''; $locale=substr($pair,strlen($edition)+1);
    $r=bd_issue_create($edition,(int)($_POST['volume']??0),(int)($_POST['issue_number']??0),(string)($_POST['issue_date']??''),$locale,get_current_user_id());
    $r['error']??null ? bd_admin_redirect('bd-issues','error',$r['error']) : bd_admin_redirect('bd-issues','created');
});

add_action('admin_post_bd_issue_status',function(){
    check_admin_referer('bd_issue_status');
    if(!current_user_can('edit_posts')) wp_die('Denied',403);
    $r=bd_issue_set_status((int)($_POST['issue']??0),(string)($_POST['status']??''),get_current_user_id());
    $r['error']??null ? bd_admin_redirect('bd-issues','error',$r['error']) : bd_admin_redirect('bd-issues','status');
});

add_action('admin_post_bd_bulk_plan',function(){
    check_admin_referer('bd_bulk_plan');
    if(!current_user_can('edit_posts')) wp_die('Denied',403);
    $ids=array_map('intval',(array)($_POST['ids']??[]));
    $r=bd_bulk_preview($ids,(string)($_POST['bulk_action']??'approve'),get_current_user_id());
    $r['error']??null ? bd_admin_redirect('bd-bulk','error',$r['error']) : bd_admin_redirect('bd-bulk','planned','',['job'=>(int)$r['job_id']]);
});

add_action('admin_post_bd_bulk_execute',function(){
    check_admin_referer('bd_bulk_execute');
    if(!current_user_can('edit_posts')) wp_die('Denied',403);
    $r=bd_bulk_execute((int)($_POST['job']??0),(string)($_POST['digest']??''),get_current_user_id());
    $r['error']??null ? bd_admin_redirect('bd-bulk','error',$r['error']) : bd_admin_redirect('bd-bulk','done','',['job'=>(int)$r['job_id'],'ran'=>1]);
});

// ---------------- Editions and languages ----------------
function bd_admin_editions(): void {
    if(!current_user_can('manage_options')) return;
    $eds=bd_editions_opt(); $labels=['en'=>'English','it'=>'Italian','fr'=>'French','de'=>'German','nl'=>'Dutch','hu'=>'Hungarian'];
    echo '<div class="wrap"><h1>Editions and languages</h1>'.bd_admin_msg();
    echo '<p>One row per edition. The code is the machine name and cannot change. The segment is the public URL part. Each language has a segment and a direction.</p>';
    echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="bd_editions_save">';
    wp_nonce_field('bd_editions_save');
    foreach($eds as $e){
        $code=(string)($e['code']??'');
        echo '<h2>'.esc_html($code).'</h2>';
        echo '<table class="form-table"><tr><th>Public segment</th><td><input type="text" name="editions['.esc_attr($code).'][segment]" value="'.esc_attr((string)$e['segment']).'" required></td></tr>';
        echo '<tr><th>Languages</th><td><table class="widefat striped" style="max-width:820px"><thead><tr><th>Code</th><th>Segment</th><th>Direction</th><th>Label</th><th>Remove</th></tr></thead><tbody>';
        foreach((array)$e['languages'] as $lc=>$l){
            $f='editions['.esc_attr($code).'][languages]['.esc_attr($lc).']';
            echo '<tr><td><code>'.esc_html($lc).'</code></td>'
                .'<td><input type="text" name="'.esc_attr($f).'[segment]" value="'.esc_attr((string)$l['segment']).'"></td>'
                .'<td><select name="'.esc_attr($f).'[dir]"><option value="ltr"'.selected($l['dir']??'ltr','ltr',false).'>ltr</option><option value="rtl"'.selected($l['dir']??'ltr','rtl',false).'>rtl</option></select></td>'
                .'<td><input type="text" name="editions['.esc_attr($code).'][labels]['.esc_attr($lc).']" value="'.esc_attr((string)($e['labels'][$lc]??'')).'" placeholder="'.esc_attr((string)$l['segment']).'"></td>'
                .'<td><input type="checkbox" name="'.esc_attr($f).'[remove]" value="1"></td></tr>';
        }
        echo '</tbody></table>';
        $nf='editions['.esc_attr($code).'][new]';
        echo '<p><strong>Add a language</strong><br><input type="text" size="4" name="'.esc_attr($nf).'[code]" placeholder="code"> '
            .'<input type="text" name="'.esc_attr($nf).'[segment]" placeholder="segment"> '
            .'<select name="'.esc_attr($nf).'[dir]"><option value="ltr">ltr</option><option value="rtl">rtl</option></select></p>';
        echo '</td></tr></table>';
    }
    echo '<p><button class="button button-primary">Save editions</button></p></form>';
    echo '<p class="description">Known language codes: '.esc_html(implode(', ',array_map(fn($k,$v)=>$k.' = '.$v,array_keys($labels),$labels))).'.</p></div>';
}

// ---------------- Newsroom queue ----------------
function bd_admin_queue(): void {
    if(!current_user_can('edit_posts')) return;
    $uid=get_current_user_id();
    $pending=bd_queue_rows($uid,'pending_review');
    $changes=bd_queue_rows($uid,'changes_requested');
    bd_ui_page_open();
    bd_ui_header('Newsroom queue','Review stories waiting for a decision and stories sent back to writers.');
    echo bd_admin_msg();
    echo '<div class="bd-ui-toolbar"><a class="button" href="'.esc_url(admin_url('admin.php?page=bd-bulk')).'">Bulk preview</a><span class="description">'.esc_html('Global selector: '.bd_ui_pref_edition().' / '.bd_ui_pref_language()).'</span></div>';
    echo '<div class="bd-ui-tabs"><a class="bd-ui-tab bd-ui-tab-active" href="#bd-queue-pending">'.esc_html('Waiting for a decision').' '.bd_ui_badge((string)count($pending),'warn').'</a><a class="bd-ui-tab" href="#bd-queue-changes">'.esc_html('Changes requested').' '.bd_ui_badge((string)count($changes),'warn').'</a></div>';
    foreach([['pending_review','Waiting for a decision',$pending,'bd-queue-pending','No stories waiting for a decision.'],['changes_requested','Sent back to the writer',$changes,'bd-queue-changes','No stories sent back for changes.']] as [$status,$heading,$rows,$anchor,$empty]){
        echo '<h2 id="'.esc_attr($anchor).'">'.esc_html($heading.' ('.count($rows).')').'</h2>';
        if(!$rows){ echo bd_ui_empty($empty); continue; }
        bd_ui_table_open();
        echo '<thead><tr><th>Story</th><th>Desk</th><th>Revision</th><th>Updated</th><th>Media rights</th><th>Decision</th></tr></thead><tbody>';
        foreach($rows as $r){
            echo '<tr><td><strong>'.esc_html($r['title']).'</strong><br><a href="'.esc_url($r['url']).'" target="_blank" rel="noopener">'.esc_html($r['url']).'</a>';
            if($r['note']){ echo '<br><em>'.esc_html('Last note: '.$r['note']['note']).'</em>'; }
            echo '</td><td>'.esc_html($r['edition'].' / '.$r['language'].' / '.$r['section']).'</td><td>'.esc_html((string)$r['revision']).'</td><td>'.esc_html(gmdate('Y-m-d H:i',$r['updated'])).'</td><td>';
            $rights=(array)($r['rights']??[]);
            echo '<span data-bd-rights="'.esc_attr((string)($rights['rights']??'')).'">'.esc_html($rights['rights']!==''?$rights['rights']:'not set').'</span>';
            if($status==='pending_review'){
                echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="bd_media_rights"><input type="hidden" name="story" value="'.esc_attr((string)$r['id']).'">';
                wp_nonce_field('bd_media_rights');
                echo '<select name="rights"><option value="">Select</option>';
                foreach(BD_MEDIA_RIGHTS as $rv){ echo '<option value="'.esc_attr($rv).'"'.selected($rights['rights']??'',$rv,false).'>'.esc_attr($rv).'</option>'; }
                echo '</select><br><input type="text" name="note" value="'.esc_attr((string)($rights['note']??'')).'" placeholder="note (optional)"><br><button class="button">Save rights</button></form>';
            }
            echo '</td><td>';
            if($status==='pending_review'){
                echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="bd_queue_decide"><input type="hidden" name="story" value="'.esc_attr((string)$r['id']).'">';
                wp_nonce_field('bd_queue_decide');
                echo '<textarea name="note" rows="2" cols="30" placeholder="Note for changes"></textarea><br>'
                    .'<div class="bd-ui-row-actions"><button class="button button-primary" name="decision" value="approve">Approve</button>'
                    .'<button class="button" name="decision" value="request_changes">Request changes</button></div></form>';
            } else { echo 'Waiting for the writer.'; }
            echo '</td></tr>';
        }
        echo '</tbody>';
        bd_ui_table_close();
    }
    echo '<p class="description">Approve and request changes call the same desk service functions as the REST review and approve routes. Access is checked per desk, language and section.</p>';
    bd_ui_page_close();
}

// ---------------- Front page ----------------
function bd_admin_front(): void {
    if(!current_user_can('edit_posts')) return;
    $uid=get_current_user_id();
    $eds=bd_editions_opt();
    $pairs=[];
    foreach($eds as $e){ $code=(string)($e['code']??''); if(!bd_can($uid,$code,'manage_front')) continue; foreach((array)($e['languages']??[]) as $lc=>$l) $pairs[]=$code.':'.$lc; }
    echo '<div class="wrap"><h1>Desk front page</h1><p>This is the per-desk front-page plan. The global story list is separate, under Global front page.</p>'.bd_admin_msg();
    if(!$pairs){ echo '<p>You have no desk where you may manage the front page.</p></div>'; return; }
    $filter=isset($_GET['edition_language'])?sanitize_text_field((string)$_GET['edition_language']):(string)$pairs[0];
    $edition=strtok($filter,':')?:''; $locale=substr($filter,strlen($edition)+1);
    $plan=bd_front_plan($edition,$locale);
    echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="bd_front_save">'; wp_nonce_field('bd_front_save');
    echo '<p><select name="edition_language">';
    foreach($pairs as $p){ echo '<option value="'.esc_attr($p).'"'.selected($filter,$p,false).'>'.esc_html($p).'</option>'; }
    echo '</select> <button class="button">Choose</button></p>';
    foreach(BD_FRONT_SLOTS as $slot){
        $ids=implode(',',$plan[$slot]['stories']??[]);
        echo '<h2>'.esc_html($slot).' slot</h2><p><input type="text" size="60" name="slots['.esc_attr($slot).']" value="'.esc_attr($ids).'" placeholder="story ids, comma separated"></p>';
    }
    echo '<p><button class="button button-primary">Save front page</button></p></form>';
    echo '<p class="description">Each slot holds story ids in display order. Empty slots render nothing. The root front page serves the first desk pair, or the global desk when it exists.</p></div>';
}

// ---------------- Migrate (import stories) ----------------
function bd_admin_migrate(): void {
    if(!current_user_can('edit_posts')) return;
    $report=get_option('bd_import_last_report',null);
    echo '<div class="wrap"><h1>Migrate: import stories</h1>'.bd_admin_msg();
    if(is_array($report)){
        echo '<h2>Last run</h2><p>Added: '.esc_html((string)$report['added']).' · Skipped: '.esc_html((string)$report['skipped']).' · Errors: '.esc_html((string)count($report['errors'])).'</p>';
        if($report['errors']){ echo '<table class="widefat striped"><thead><tr><th>Row</th><th>Error</th></tr></thead><tbody>';
            foreach($report['errors'] as $e) echo '<tr><td>'.esc_html((string)$e['row']).'</td><td>'.esc_html((string)$e['error']).'</td></tr>';
            echo '</tbody></table>'; }
    }
    echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="bd_import">'; wp_nonce_field('bd_import');
    echo '<p><label>JSON list of rows, one object per story. Re-running the same list skips stories that already exist (idempotent).</label><br><textarea name="rows" rows="16" cols="90" placeholder="[{&quot;edition&quot;:&quot;rome&quot;,&quot;language&quot;:&quot;it&quot;,&quot;title&quot;:&quot;Example&quot;,&quot;slug&quot;:&quot;example&quot;,&quot;content&quot;:&quot;...&quot;,&quot;section&quot;:&quot;economy&quot;}]"></textarea></p>';
    echo '<p><button class="button button-primary">Import</button></p></form>';
    echo '<p class="description">Each row needs edition, language and title. Optional: slug (defaults to the title), content, section. Rows for a desk you may edit are imported as drafts; other rows are reported as denied. The legacy dump (blank.sql.gz) must never be imported into a live site.</p></div>';
}

// ---------------- Issue register ----------------
function bd_admin_issues(): void {
    if(!current_user_can('edit_posts')) return;
    $uid=get_current_user_id(); $eds=bd_editions_opt();
    $filter=isset($_GET['edition'])?sanitize_key((string)$_GET['edition']):'';
    bd_ui_page_open();
    bd_ui_header('Issue register','Add an issue or change its status. Volume and number are unique per edition.');
    echo bd_admin_msg();
    echo '<div class="bd-ui-toolbar"><form method="get"><input type="hidden" name="page" value="bd-issues"><label class="screen-reader-text" for="bd-issues-edition">Edition</label><select id="bd-issues-edition" name="edition"><option value="">All editions</option>';
    foreach($eds as $e){ $code=(string)($e['code']??''); echo '<option value="'.esc_attr($code).'"'.selected($filter,$code,false).'>'.esc_html((string)$e['segment']).'</option>'; }
    echo '</select> <button class="button">Filter</button></form><span class="description">'.esc_html('Global selector: '.bd_ui_pref_edition().' / '.bd_ui_pref_language()).'</span></div>';
    $pairs=[];
    foreach($eds as $e){ $code=(string)($e['code']??''); if(!bd_can($uid,$code,'manage_issue')) continue; foreach((array)$e['languages'] as $lc=>$l) $pairs[]=$code.':'.$lc; }
    echo '<div class="bd-ui-form-section"><h2>Add an issue</h2>';
    if(!$pairs){ echo bd_ui_empty('You have no desk where you may manage issues.'); }
    else {
        echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="bd_issue_create">';
        wp_nonce_field('bd_issue_create');
        echo '<div class="bd-ui-toolbar"><label for="bd-issue-pair">Desk and language</label><select id="bd-issue-pair" name="edition_language">';
        foreach($pairs as $p){ echo '<option value="'.esc_attr($p).'">'.esc_html($p).'</option>'; }
        echo '</select> <label for="bd-issue-volume">Volume</label><input id="bd-issue-volume" type="number" min="1" name="volume" value="1" required> <label for="bd-issue-number">Number</label><input id="bd-issue-number" type="number" min="1" name="issue_number" value="1" required> <label for="bd-issue-date">Date</label><input id="bd-issue-date" type="date" name="issue_date" value="'.esc_attr(gmdate('Y-m-d')).'" required> <button class="button button-primary">Add issue</button></div></form>';
    }
    echo '</div>';
    $rows=bd_issue_rows($filter);
    echo '<h2>Issues ('.count($rows).')</h2>';
    if(!$rows){ echo bd_ui_empty('No issues yet. Add the first issue above.'); bd_ui_page_close(); return; }
    bd_ui_table_open();
    echo '<thead><tr><th>Desk</th><th>Volume</th><th>Number</th><th>Date</th><th>Display string</th><th>Status</th><th>Action</th></tr></thead><tbody>';
    foreach($rows as $r){
        $can=bd_can($uid,$r['edition'],'manage_issue');
        $next=$r['status']==='published'?'draft':'published';
        echo '<tr><td>'.esc_html($r['edition']).'</td><td>'.esc_html((string)$r['volume']).'</td><td>'.esc_html((string)$r['number']).'</td><td>'.esc_html($r['date']).'</td><td>'.esc_html($r['display']).'</td><td>'.bd_ui_badge((string)$r['status']).'</td><td>';
        if($can){ echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="bd_issue_status"><input type="hidden" name="issue" value="'.esc_attr((string)$r['id']).'"><input type="hidden" name="status" value="'.esc_attr($next).'">';
            wp_nonce_field('bd_issue_status');
            echo '<button class="button">'.esc_html($next==='published'?'Mark published':'Back to draft').'</button></form>'; }
        echo '</td></tr>';
    }
    echo '</tbody>';
    bd_ui_table_close();
    echo '<p class="description">Display strings come from Issues::display(), the same function the API uses. Volume and number are unique per edition.</p>';
    bd_ui_page_close();
}

// ---------------- Bulk preview ----------------
function bd_admin_bulk(): void {
    if(!current_user_can('edit_posts')) return;
    $uid=get_current_user_id();
    bd_ui_page_open();
    bd_ui_header('Bulk preview','Select stories, choose an action, then read the preview before you execute it.');
    echo bd_admin_msg();
    global $wpdb;
    if(isset($_GET['job'])){
        $row=$wpdb->get_row($wpdb->prepare("SELECT * FROM {$wpdb->prefix}bd_jobs WHERE id=%d",(int)$_GET['job']),ARRAY_A);
        if($row){
            $plan=json_decode((string)$row['payload'],true)?:[];
            $ran=!empty($_GET['ran']);
            echo '<h2>'.esc_html($ran?'Run results':'Preview only').'</h2>';
            bd_ui_table_open();
            echo '<thead><tr><th>Story</th><th>Desk</th><th>Allowed</th><th>Result</th></tr></thead><tbody>';
            foreach((array)($plan['items']??[]) as $i=>$it){
                $res=$plan['results'][$i]['status']??'';
                echo '<tr><td>'.esc_html(get_the_title((int)$it['id'])).' <code>#'.esc_html((string)$it['id']).'</code></td>'
                    .'<td>'.esc_html((string)get_post_meta((int)$it['id'],'bd_edition',true)).'</td>'
                    .'<td>'.bd_ui_badge(!empty($it['allowed'])?'yes':'no ('.$it['block'].')',!empty($it['allowed'])?'ok':'bad').'</td>'
                    .'<td>'.($res!==''?bd_ui_badge($res):'—').'</td></tr>';
            }
            echo '</tbody>';
            bd_ui_table_close();
            echo '<div class="bd-ui-form-section">';
            if(!$ran){
                echo '<p>'.esc_html('Plan action: '.($plan['action']??'?').'. Checked at '.gmdate('Y-m-d H:i',$plan['expires']??time()).' (UTC).').'</p>';
                echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="bd_bulk_execute"><input type="hidden" name="job" value="'.esc_attr((string)$row['id']).'"><input type="hidden" name="digest" value="'.esc_attr((string)($plan['digest']??'')).'">';
                wp_nonce_field('bd_bulk_execute');
                echo '<div class="bd-ui-row-actions"><button class="button button-primary">Execute this plan</button><a class="button" href="'.esc_url(admin_url('admin.php?page=bd-bulk')).'">Start over</a></div></form>';
            } else {
                echo '<p><a class="button" href="'.esc_url(admin_url('admin.php?page=bd-bulk')).'">New run</a></p>';
            }
            echo '</div>';
            echo '<p class="description">Every item is rechecked on execute: a changed revision becomes stale, a lost permission becomes denied, and the rest still run.</p>';
            bd_ui_page_close();
            return;
        }
    }
    $posts=get_posts(['post_type'=>'bd_story','post_status'=>'pending_review','posts_per_page'=>200,'orderby'=>'modified','order'=>'DESC']);
    echo '<div class="bd-ui-form-section">';
    if(!$posts){ echo bd_ui_empty('No stories are waiting for review. Queue another story or return to the queue.'); bd_ui_page_close(); return; }
    echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="bd_bulk_plan">';
    wp_nonce_field('bd_bulk_plan');
    echo '<div class="bd-ui-toolbar"><label><input type="radio" name="bulk_action" value="approve" checked> Approve</label> <label><input type="radio" name="bulk_action" value="publish"> Publish</label></div>';
    bd_ui_table_open();
    echo '<thead><tr><th><span class="screen-reader-text">Select</span></th><th>Story</th><th>Desk</th><th>Revision</th><th>Approval</th></tr></thead><tbody>';
    foreach($posts as $p){
        $edition=(string)get_post_meta($p->ID,'bd_edition',true); $lang=(string)get_post_meta($p->ID,'bd_language',true); $section=(string)get_post_meta($p->ID,'bd_primary_section',true);
        echo '<tr><td><input type="checkbox" name="ids[]" value="'.esc_attr((string)$p->ID).'" aria-label="'.esc_attr('Select '.get_the_title($p->ID)).'"></td><td>'.esc_html(get_the_title($p->ID)).'</td>'
            .'<td>'.esc_html($edition.' / '.$lang.' / '.$section).'</td><td>'.esc_html((string)(int)get_post_meta($p->ID,'bd_revision',true)).'</td>'
            .'<td>'.bd_ui_badge(bd_approval_valid($p->ID)?'current':'none or stale').'</td></tr>';
    }
    echo '</tbody>';
    bd_ui_table_close();
    echo '<p><button class="button button-primary">Build preview</button></p></form></div>';
    echo '<p class="description">The plan expires after 15 minutes and is stored as a job, so the run is audit-able.</p>';
    bd_ui_page_close();
}
