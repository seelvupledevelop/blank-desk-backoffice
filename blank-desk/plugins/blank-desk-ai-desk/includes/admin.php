<?php
/**
 * AI Desk admin screens: Dashboard, Roles, Skills, Queue, Approvals, Audit, Settings.
 * Works with the Blank Desk admin shell when it is active and plain WordPress
 * markup on any other theme or setup.
 */
declare(strict_types=1);
defined('ABSPATH')||exit;

use EclecticEdition\BlankDesk\AiDesk\Policy;

add_action('admin_menu','bd_ai_admin_menu',22);
add_action('admin_enqueue_scripts','bd_ai_admin_assets');
add_action('admin_notices','bd_ai_admin_notices');
add_action('admin_post_bd_ai_save_role','bd_ai_handle_save_role');
add_action('admin_post_bd_ai_save_skill','bd_ai_handle_save_skill');
add_action('admin_post_bd_ai_job_action','bd_ai_handle_job_action');
add_action('admin_post_bd_ai_save_settings','bd_ai_handle_save_settings');
add_action('admin_post_bd_ai_audit_export','bd_ai_handle_audit_export');

function bd_ai_admin_menu(): void {
    add_menu_page('AI Desk','AI Desk','edit_posts','bd-ai-desk','bd_ai_admin_dashboard','dashicons-superhero-alt',58);
    add_submenu_page('bd-ai-desk','Dashboard','Dashboard','edit_posts','bd-ai-desk','bd_ai_admin_dashboard');
    add_submenu_page('bd-ai-desk','Roles','Roles','bd_manage_ai_desk','bd-ai-desk-roles','bd_ai_admin_roles');
    add_submenu_page('bd-ai-desk','Skills','Skills','bd_manage_ai_desk','bd-ai-desk-skills','bd_ai_admin_skills');
    add_submenu_page('bd-ai-desk','Queue','Queue','edit_posts','bd-ai-desk-queue','bd_ai_admin_queue');
    add_submenu_page('bd-ai-desk','Approvals','Approvals','bd_approve_ai','bd-ai-desk-approvals','bd_ai_admin_approvals');
    add_submenu_page('bd-ai-desk','Audit','Audit','bd_view_ai_audit','bd-ai-desk-audit','bd_ai_admin_audit');
    add_submenu_page('bd-ai-desk','Settings','Settings','bd_manage_ai_desk','bd-ai-desk-settings','bd_ai_admin_settings');
}

function bd_ai_admin_assets(string $hook): void {
    if(!str_contains($hook,'bd-ai-desk')) return;
    $cssFile=BD_AI_DESK_DIR.'assets/admin.css';
    $cssVer=is_file($cssFile)?(string)filemtime($cssFile):BD_AI_DESK_VERSION;
    wp_enqueue_style('bd-ai-desk-admin',BD_AI_DESK_URL.'assets/admin.css',[],$cssVer);
}

function bd_ai_admin_notices(): void {
    if(!is_user_logged_in()) return;
    if(isset($_GET['bd_ai_error'])&&is_string($_GET['bd_ai_error'])){
        echo '<div class="notice notice-error"><p>'.esc_html(wp_unslash($_GET['bd_ai_error'])).'</p></div>';
    }
    if(isset($_GET['bd_ai_saved'])){
        echo '<div class="notice notice-success is-dismissible"><p>Saved.</p></div>';
    }
    if(!bd_ai_can_approve()) return;
    $screen=function_exists('get_current_screen')?get_current_screen():null;
    if($screen&&str_contains((string)$screen->id,'bd-ai-desk-approvals')) return;
    $counts=bd_ai_job_state_counts();
    $pending=(int)($counts['awaiting_approval']??0);
    if($pending>0){
        echo '<div class="notice notice-warning"><p><strong>AI Desk:</strong> '.esc_html((string)$pending).' job(s) are waiting for approval. '
            .'<a href="'.esc_url(admin_url('admin.php?page=bd-ai-desk-approvals')).'">Open approvals</a></p></div>';
    }
}

function bd_ai_redirect(string $page,array $args=[]): void {
    $url=add_query_arg(array_merge(['page'=>$page],$args),admin_url('admin.php'));
    wp_safe_redirect($url);
    exit;
}

function bd_ai_screen_open(string $title,string $lede=''): void {
    if(function_exists('bd_ui_page_open')&&function_exists('bd_ui_header')){
        bd_ui_page_open();
        bd_ui_header($title,$lede);
    } else {
        echo '<div class="wrap bd-ai-wrap"><h1>'.esc_html($title).'</h1>';
        if($lede!=='') echo '<p class="bd-ai-lede">'.esc_html($lede).'</p>';
    }
}

function bd_ai_screen_close(): void {
    if(function_exists('bd_ui_page_close')) bd_ui_page_close(); else echo '</div>';
}

// ---------------------------------------------------------------------------
// Admin-post handlers
// ---------------------------------------------------------------------------

function bd_ai_handle_save_role(): void {
    if(!bd_ai_can_manage()) wp_die(esc_html__('Not allowed.'),'',['response'=>403]);
    check_admin_referer('bd_ai_save_role');
    $data=[
        'role_key'=>sanitize_key((string)wp_unslash($_POST['role_key']??'')),
        'label'=>sanitize_text_field((string)wp_unslash($_POST['label']??'')),
        'level'=>sanitize_text_field((string)wp_unslash($_POST['level']??'B')),
        'desk'=>sanitize_text_field((string)wp_unslash($_POST['desk']??'')),
        'allowed_commands'=>sanitize_text_field((string)wp_unslash($_POST['allowed_commands']??'')),
        'max_stories_per_day'=>(int)($_POST['max_stories_per_day']??0),
        'languages'=>sanitize_text_field((string)wp_unslash($_POST['languages']??'')),
        'dry_run_only'=>!empty($_POST['dry_run_only']),
        'publish_forbidden'=>!empty($_POST['publish_forbidden']),
        'policy_version'=>sanitize_text_field((string)wp_unslash($_POST['policy_version']??'')),
        'active'=>!empty($_POST['active']),
    ];
    $res=bd_ai_role_save($data);
    if(is_wp_error($res)) bd_ai_redirect('bd-ai-desk-roles',['bd_ai_error'=>$res->get_error_message()]);
    bd_ai_redirect('bd-ai-desk-roles',['bd_ai_saved'=>'1']);
}

function bd_ai_handle_save_skill(): void {
    if(!bd_ai_can_manage()) wp_die(esc_html__('Not allowed.'),'',['response'=>403]);
    check_admin_referer('bd_ai_save_skill');
    $data=[
        'skill_key'=>sanitize_key((string)wp_unslash($_POST['skill_key']??'')),
        'name'=>sanitize_text_field((string)wp_unslash($_POST['name']??'')),
        'description'=>sanitize_textarea_field((string)wp_unslash($_POST['description']??'')),
        'role_key'=>sanitize_key((string)wp_unslash($_POST['role_key']??'')),
        'allowed_commands'=>sanitize_text_field((string)wp_unslash($_POST['allowed_commands']??'')),
        'prompt_version'=>sanitize_text_field((string)wp_unslash($_POST['prompt_version']??'')),
        'source'=>sanitize_key((string)wp_unslash($_POST['source']??'hermes')),
        'active'=>!empty($_POST['active']),
    ];
    $res=bd_ai_skill_save($data);
    if(is_wp_error($res)) bd_ai_redirect('bd-ai-desk-skills',['bd_ai_error'=>$res->get_error_message()]);
    bd_ai_redirect('bd-ai-desk-skills',['bd_ai_saved'=>'1']);
}

function bd_ai_handle_job_action(): void {
    if(!bd_ai_can_approve()) wp_die(esc_html__('Not allowed.'),'',['response'=>403]);
    check_admin_referer('bd_ai_job_action');
    $jobId=(int)($_POST['job_id']??0);
    $decision=sanitize_key((string)wp_unslash($_POST['decision']??''));
    $note=sanitize_textarea_field((string)wp_unslash($_POST['note']??''));
    if($decision==='approve') $res=bd_ai_job_approve($jobId,get_current_user_id(),$note);
    elseif($decision==='reject') $res=bd_ai_job_reject($jobId,get_current_user_id(),$note);
    else $res=new WP_Error('bd_ai_bad_decision','Decision must be approve or reject');
    if(is_wp_error($res)) bd_ai_redirect('bd-ai-desk-approvals',['bd_ai_error'=>$res->get_error_message()]);
    bd_ai_redirect('bd-ai-desk-approvals',['bd_ai_saved'=>'1']);
}

function bd_ai_handle_save_settings(): void {
    if(!bd_ai_can_manage()) wp_die(esc_html__('Not allowed.'),'',['response'=>403]);
    check_admin_referer('bd_ai_save_settings');
    $settings=bd_ai_settings();
    $settings['policy_version']=substr(sanitize_text_field((string)wp_unslash($_POST['policy_version']??'')),0,32);
    $settings['audit_retention_days']=max(1,min(3650,(int)($_POST['audit_retention_days']??365)));
    update_option('bd_ai_settings',$settings,false);
    $secret=trim((string)wp_unslash($_POST['webhook_secret']??''));
    if($secret!=='') update_option('bd_ai_webhook_secret',sanitize_text_field($secret),false);
    bd_ai_redirect('bd-ai-desk-settings',['bd_ai_saved'=>'1']);
}

function bd_ai_audit_filter_args(array $src): array {
    return [
        'role_key'=>sanitize_key((string)wp_unslash($src['role_key']??'')),
        'story_id'=>absint($src['story_id']??0),
        'command'=>sanitize_key((string)wp_unslash($src['command']??'')),
        'actor_type'=>sanitize_key((string)wp_unslash($src['actor_type']??'')),
        'state'=>sanitize_key((string)wp_unslash($src['state']??'')),
        'days'=>absint($src['days']??0),
    ];
}

function bd_ai_handle_audit_export(): void {
    if(!bd_ai_can_view_audit()) wp_die(esc_html__('Not allowed.'),'',['response'=>403]);
    check_admin_referer('bd_ai_audit_export');
    $args=bd_ai_audit_filter_args($_GET);
    $args['limit']=5000;
    $rows=bd_ai_audit_list($args);
    nocache_headers();
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="bd-ai-audit-'.gmdate('Ymd-His').'.csv"');
    $out=fopen('php://output','w');
    if($out===false) exit;
    fputcsv($out,['id','created_at_utc','actor_type','actor_id','role_key','skill_key','job_id','story_id','command','state','approved_by','reason','input_hash','input_json','output_json']);
    foreach($rows as $row){
        fputcsv($out,[
            $row['id'],$row['created_at'],$row['actor_type'],$row['actor_id'],$row['role_key'],$row['skill_key'],
            $row['job_id'],$row['story_id'],$row['command'],$row['state'],$row['approved_by'],$row['reason'],
            $row['input_hash'],$row['input_json'],$row['output_json'],
        ]);
    }
    fclose($out);
    exit;
}

// ---------------------------------------------------------------------------
// Screens
// ---------------------------------------------------------------------------

function bd_ai_admin_dashboard(): void {
    if(!current_user_can('edit_posts')) wp_die(esc_html__('Not allowed.'),'',['response'=>403]);
    $roles=bd_ai_role_list(['active_only'=>true]);
    $skills=bd_ai_skill_list(['active_only'=>true]);
    $counts=bd_ai_job_state_counts();
    $today=bd_ai_jobs_total_today();
    bd_ai_screen_open('AI Desk','The WordPress side of Hermes: roles, skills, jobs, approvals, audit and policy.');
    echo '<div class="bd-ai-cards">';
    $cards=[
        ['Active roles',(string)count($roles),'bd-ai-desk-roles'],
        ['Active skills',(string)count($skills),'bd-ai-desk-skills'],
        ['Waiting approval',(string)($counts['awaiting_approval']??0),'bd-ai-desk-approvals'],
        ['Jobs today',(string)$today,'bd-ai-desk-queue'],
        ['Blocked',(string)($counts['blocked']??0),'bd-ai-desk-queue&state=blocked'],
    ];
    foreach($cards as [$label,$value,$link]){
        echo '<div class="bd-ai-card"><span class="bd-ai-card-label">'.esc_html($label).'</span>';
        echo '<span class="bd-ai-card-value">'.esc_html($value).'</span>';
        echo '<a href="'.esc_url(admin_url('admin.php?page='.$link)).'">Open</a></div>';
    }
    echo '</div>';
    echo '<p>Level A roles run safe commands and write an audit row. Level B and C jobs wait for a human editor. Dangerous commands always need approval.</p>';
    echo '<h2>Latest jobs</h2>';
    $jobs=bd_ai_job_list(['limit'=>5]);
    if($jobs===[]){
        echo '<p>No jobs yet.</p>';
    } else {
        echo '<table class="widefat striped"><thead><tr><th>ID</th><th>When (UTC)</th><th>Role</th><th>Command</th><th>State</th></tr></thead><tbody>';
        foreach($jobs as $job){
            echo '<tr><td>'.(int)$job['id'].'</td><td>'.esc_html((string)$job['created_at']).'</td><td>'.esc_html((string)$job['role_key']).'</td>';
            echo '<td>'.esc_html((string)$job['command']).'</td><td>'.esc_html((string)$job['state']).'</td></tr>';
        }
        echo '</tbody></table>';
    }
    bd_ai_screen_close();
}

function bd_ai_admin_roles(): void {
    if(!bd_ai_can_manage()) wp_die(esc_html__('Not allowed.'),'',['response'=>403]);
    $editKey=isset($_GET['edit'])?sanitize_key((string)wp_unslash($_GET['edit'])):'';
    $editing=$editKey!==''?bd_ai_role_get($editKey):null;
    $form=$editing??bd_ai_role_defaults();
    $roles=bd_ai_role_list();
    bd_ai_screen_open('AI Desk Roles','Each role has a level: A runs automatically, B waits for a human, C is a human-led plan. Limits and command allowlist apply before any job runs.');
    echo '<table class="widefat striped"><thead><tr><th>Role</th><th>Label</th><th>Level</th><th>Desk</th><th>Commands</th><th>Limits</th><th>Active</th><th></th></tr></thead><tbody>';
    foreach($roles as $role){
        $limits=$role['limits'];
        $limText=(int)$limits['max_stories_per_day']===0?'unlimited':'max '.$limits['max_stories_per_day'].'/day';
        if(!empty($limits['languages'])) $limText.=' · langs '.implode(',',$limits['languages']);
        if(!empty($limits['dry_run_only'])) $limText.=' · dry-run only';
        if(!empty($limits['publish_forbidden'])) $limText.=' · publish forbidden';
        $commands=implode(', ',array_map('strval',(array)$role['allowed_commands']));
        echo '<tr><td><code>'.esc_html((string)$role['role_key']).'</code></td><td>'.esc_html((string)$role['label']).'</td>';
        echo '<td>'.esc_html((string)$role['level']).'</td><td>'.esc_html((string)$role['desk']!==''?(string)$role['desk']:'all').'</td>';
        echo '<td>'.esc_html($commands!==''?$commands:'none').'</td><td>'.esc_html($limText).'</td>';
        echo '<td>'.(!empty($role['active'])?'Yes':'No').'</td>';
        echo '<td><a href="'.esc_url(admin_url('admin.php?page=bd-ai-desk-roles&edit='.rawurlencode((string)$role['role_key']))).'">Edit</a></td></tr>';
    }
    echo '</tbody></table>';
    echo '<h2>'.($editing?'Edit role':'Add or edit role').'</h2>';
    echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'" class="bd-ai-form">';
    echo '<input type="hidden" name="action" value="bd_ai_save_role">';
    wp_nonce_field('bd_ai_save_role');
    echo '<p><label>Role key<br><input type="text" name="role_key" required value="'.esc_attr((string)$form['role_key']).'"'.($editing?' readonly':'').'></label></p>';
    echo '<p><label>Label<br><input type="text" name="label" value="'.esc_attr((string)$form['label']).'" class="regular-text"></label></p>';
    echo '<p><label>Level<br><select name="level">';
    foreach(bd_ai_levels() as $key=>$label){
        echo '<option value="'.esc_attr($key).'"'.selected((string)$form['level'],$key,false).'>'.esc_html($label).'</option>';
    }
    echo '</select></label></p>';
    echo '<p><label>Desk<br><input type="text" name="desk" value="'.esc_attr((string)$form['desk']).'" placeholder="all desks"></label></p>';
    echo '<p><label>Allowed commands<br><textarea name="allowed_commands" rows="4" class="large-text">'.esc_textarea(implode(', ',(array)$form['allowed_commands'])).'</textarea></label><br>';
    echo '<span class="description">Comma or newline separated. Prefer the professional role allowlist. * allows every command and is not recommended.</span></p>';
    echo '<p><label>Max stories per day<br><input type="number" min="0" max="10000" name="max_stories_per_day" value="'.esc_attr((string)$form['limits']['max_stories_per_day']).'"></label><br><span class="description">Default: unlimited (0 = no cap). Set a positive number to cap jobs per day.</span></p>';
    echo '<p><label>Languages<br><input type="text" name="languages" value="'.esc_attr(implode(', ',(array)$form['limits']['languages'])).'" placeholder="empty means all"></label></p>';
    echo '<p><label><input type="checkbox" name="dry_run_only" value="1"'.checked(!empty($form['limits']['dry_run_only']),true,false).'> Dry-run only</label> ';
    echo '<label><input type="checkbox" name="publish_forbidden" value="1"'.checked(!empty($form['limits']['publish_forbidden']),true,false).'> Publish forbidden</label> ';
    echo '<label><input type="checkbox" name="active" value="1"'.checked(!empty($form['active']),true,false).'> Active</label></p>';
    echo '<p><label>Policy version<br><input type="text" name="policy_version" value="'.esc_attr((string)$form['policy_version']).'" placeholder="stamp from editorial policy"></label></p>';
    echo '<p><button type="submit" class="button button-primary">Save role</button>';
    if($editing) echo ' <a class="button" href="'.esc_url(admin_url('admin.php?page=bd-ai-desk-roles')).'">Cancel</a>';
    echo '</p></form>';
    bd_ai_screen_close();
}

function bd_ai_admin_skills(): void {
    if(!bd_ai_can_manage()) wp_die(esc_html__('Not allowed.'),'',['response'=>403]);
    $editKey=isset($_GET['edit'])?sanitize_key((string)wp_unslash($_GET['edit'])):'';
    $editing=$editKey!==''?bd_ai_skill_get($editKey):null;
    $form=$editing??bd_ai_skill_defaults();
    $skills=bd_ai_skill_list();
    $roles=bd_ai_role_list();
    bd_ai_screen_open('AI Desk Skills','Hermes owns the skill prompt. WordPress stores the rule side: role, allowed commands, prompt version and source.');
    echo '<table class="widefat striped"><thead><tr><th>Skill</th><th>Name</th><th>Role</th><th>Commands</th><th>Prompt version</th><th>Source</th><th>Active</th><th></th></tr></thead><tbody>';
    foreach($skills as $skill){
        $commands=implode(', ',array_map('strval',(array)$skill['allowed_commands']));
        echo '<tr><td><code>'.esc_html((string)$skill['skill_key']).'</code></td><td>'.esc_html((string)$skill['name']).'</td>';
        echo '<td>'.esc_html((string)$skill['role_key']!==''?(string)$skill['role_key']:'any').'</td>';
        echo '<td>'.esc_html($commands!==''?$commands:'none').'</td><td>'.esc_html((string)$skill['prompt_version']).'</td>';
        echo '<td>'.esc_html((string)$skill['source']).'</td><td>'.(!empty($skill['active'])?'Yes':'No').'</td>';
        echo '<td><a href="'.esc_url(admin_url('admin.php?page=bd-ai-desk-skills&edit='.rawurlencode((string)$skill['skill_key']))).'">Edit</a></td></tr>';
    }
    echo '</tbody></table>';
    echo '<h2>'.($editing?'Edit skill':'Add or edit skill').'</h2>';
    echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'" class="bd-ai-form">';
    echo '<input type="hidden" name="action" value="bd_ai_save_skill">';
    wp_nonce_field('bd_ai_save_skill');
    echo '<p><label>Skill key<br><input type="text" name="skill_key" required value="'.esc_attr((string)$form['skill_key']).'"'.($editing?' readonly':'').'></label></p>';
    echo '<p><label>Name<br><input type="text" name="name" value="'.esc_attr((string)$form['name']).'" class="regular-text"></label></p>';
    echo '<p><label>Description<br><textarea name="description" rows="3" class="large-text">'.esc_textarea((string)$form['description']).'</textarea></label></p>';
    echo '<p><label>Role<br><select name="role_key"><option value="">Any role</option>';
    foreach($roles as $role){
        echo '<option value="'.esc_attr((string)$role['role_key']).'"'.selected((string)$form['role_key'],(string)$role['role_key'],false).'>'.esc_html((string)$role['role_key'].' — '.(string)$role['label']).'</option>';
    }
    echo '</select></label></p>';
    echo '<p><label>Allowed commands<br><textarea name="allowed_commands" rows="4" class="large-text">'.esc_textarea(implode(', ',(array)$form['allowed_commands'])).'</textarea></label><br>';
    echo '<span class="description">Comma or newline separated. Use * for all commands.</span></p>';
    echo '<p><label>Prompt version<br><input type="text" name="prompt_version" value="'.esc_attr((string)$form['prompt_version']).'"></label></p>';
    echo '<p><label>Source<br><select name="source">';
    foreach(['hermes','local'] as $source){
        echo '<option value="'.esc_attr($source).'"'.selected((string)$form['source'],$source,false).'>'.esc_html($source).'</option>';
    }
    echo '</select></label> <label><input type="checkbox" name="active" value="1"'.checked(!empty($form['active']),true,false).'> Active</label></p>';
    echo '<p><button type="submit" class="button button-primary">Save skill</button>';
    if($editing) echo ' <a class="button" href="'.esc_url(admin_url('admin.php?page=bd-ai-desk-skills')).'">Cancel</a>';
    echo '</p></form>';
    bd_ai_screen_close();
}

function bd_ai_admin_queue(): void {
    if(!current_user_can('edit_posts')) wp_die(esc_html__('Not allowed.'),'',['response'=>403]);
    $state=isset($_GET['state'])?sanitize_key((string)wp_unslash($_GET['state'])):'';
    $role=isset($_GET['role_key'])?sanitize_key((string)wp_unslash($_GET['role_key'])):'';
    $jobs=bd_ai_job_list(['state'=>$state,'role_key'=>$role,'limit'=>100]);
    bd_ai_screen_open('AI Desk Queue','Recent AI jobs. A job runs once per idempotency key and keeps its result or error.');
    echo '<form method="get" class="bd-ai-filter"><input type="hidden" name="page" value="bd-ai-desk-queue">';
    echo '<label>State <select name="state"><option value="">All states</option>';
    foreach(['queued','running','awaiting_approval','done','rejected','failed','blocked'] as $s){
        echo '<option value="'.esc_attr($s).'"'.selected($state,$s,false).'>'.esc_html($s).'</option>';
    }
    echo '</select></label> <label>Role <input type="text" name="role_key" value="'.esc_attr($role).'"></label> <button class="button">Filter</button></form>';
    if($jobs===[]){
        echo '<p>No jobs found.</p>';
    } else {
        echo '<table class="widefat striped"><thead><tr><th>ID</th><th>When (UTC)</th><th>Role</th><th>Skill</th><th>Command</th><th>State</th><th>Story</th><th>Requested by</th><th>Result / error</th></tr></thead><tbody>';
        foreach($jobs as $job){
            $storyId=bd_ai_job_story_id((array)$job['payload']);
            $outLine=$job['state']==='failed'?(string)$job['error']:(is_array($job['result'])?(string)wp_json_encode($job['result']):(string)($job['result']??''));
            if(mb_strlen($outLine)>160) $outLine=mb_substr($outLine,0,160).'…';
            echo '<tr><td>'.(int)$job['id'].'</td><td>'.esc_html((string)$job['created_at']).'</td><td>'.esc_html((string)$job['role_key']).'</td>';
            echo '<td>'.esc_html((string)$job['skill_key']).'</td><td>'.esc_html((string)$job['command']).'</td><td>'.esc_html((string)$job['state']).'</td>';
            echo '<td>'.($storyId>0?(int)$storyId:'—').'</td><td>'.(int)$job['requested_by'].'</td><td><code>'.esc_html($outLine).'</code></td></tr>';
            echo '<tr class="bd-ai-detail-row"><td colspan="9"><details><summary>Payload and policy</summary><pre>'.esc_html((string)wp_json_encode(['payload'=>$job['payload'],'policy_reasons'=>$job['policy_reasons']],JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES)).'</pre></details></td></tr>';
        }
        echo '</tbody></table>';
    }
    bd_ai_screen_close();
}

function bd_ai_admin_approvals(): void {
    if(!bd_ai_can_approve()) wp_die(esc_html__('Not allowed.'),'',['response'=>403]);
    $jobs=bd_ai_job_list(['state'=>'awaiting_approval','limit'=>100]);
    bd_ai_screen_open('AI Desk Approvals','Review the change before it runs. Approve runs the stored command as you; Reject closes the job without running it.');
    if($jobs===[]){
        echo '<p>No jobs wait for approval.</p>';
        bd_ai_screen_close();
        return;
    }
    foreach($jobs as $job){
        $diff=bd_ai_job_diff($job);
        echo '<div class="bd-ai-approval">';
        echo '<h2>Job #'.(int)$job['id'].' — '.esc_html((string)$job['command']).'</h2>';
        echo '<p><strong>Role:</strong> '.esc_html((string)$job['role_key']).' · <strong>Skill:</strong> '.esc_html((string)$job['skill_key']!==''?(string)$job['skill_key']:'none');
        if((string)$job['skill_version']!=='') echo ' (v'.esc_html((string)$job['skill_version']).')';
        echo ' · <strong>Requested by:</strong> user #'.(int)$job['requested_by'].' · <strong>Created:</strong> '.esc_html((string)$job['created_at']).' UTC</p>';
        if(!empty($job['policy_reasons'])){
            echo '<p><strong>Policy:</strong> '.esc_html(implode(', ',array_map('strval',(array)$job['policy_reasons']))).'</p>';
        }
        if($diff!==[]){
            echo '<table class="widefat striped bd-ai-diff"><thead><tr><th>Field</th><th>Before</th><th>After</th></tr></thead><tbody>';
            foreach($diff as $row){
                echo '<tr><td><code>'.esc_html((string)$row['field']).'</code></td><td><pre>'.esc_html((string)$row['before']).'</pre></td><td><pre>'.esc_html((string)$row['after']).'</pre></td></tr>';
            }
            echo '</tbody></table>';
        }
        echo '<details><summary>Payload JSON</summary><pre>'.esc_html((string)wp_json_encode($job['payload'],JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES)).'</pre></details>';
        echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'" class="bd-ai-approval-form">';
        echo '<input type="hidden" name="action" value="bd_ai_job_action">';
        wp_nonce_field('bd_ai_job_action');
        echo '<input type="hidden" name="job_id" value="'.(int)$job['id'].'">';
        echo '<p><label>Note (optional)<br><input type="text" name="note" class="regular-text"></label></p>';
        echo '<p><button type="submit" name="decision" value="approve" class="button button-primary">Approve and run</button> ';
        echo '<button type="submit" name="decision" value="reject" class="button">Reject</button></p>';
        echo '</form></div>';
    }
    bd_ai_screen_close();
}

function bd_ai_admin_audit(): void {
    if(!bd_ai_can_view_audit()) wp_die(esc_html__('Not allowed.'),'',['response'=>403]);
    $filters=bd_ai_audit_filter_args($_GET);
    $args=$filters;
    $args['limit']=200;
    $rows=bd_ai_audit_list($args);
    bd_ai_screen_open('AI Desk Audit','Append-only record of AI actions, approvals, rejections and blocks. Rows are removed only by the retention setting.');
    echo '<form method="get" class="bd-ai-filter"><input type="hidden" name="page" value="bd-ai-desk-audit">';
    echo '<label>Role <input type="text" name="role_key" value="'.esc_attr((string)$filters['role_key']).'"></label> ';
    echo '<label>Story <input type="number" name="story_id" value="'.esc_attr((string)($filters['story_id']?:'')).'"></label> ';
    echo '<label>Command <input type="text" name="command" value="'.esc_attr((string)$filters['command']).'"></label> ';
    echo '<label>Actor <select name="actor_type"><option value="">Any</option>';
    foreach(['ai','human','system'] as $a){
        echo '<option value="'.esc_attr($a).'"'.selected((string)$filters['actor_type'],$a,false).'>'.esc_html($a).'</option>';
    }
    echo '</select></label> ';
    echo '<label>State <input type="text" name="state" value="'.esc_attr((string)$filters['state']).'"></label> ';
    echo '<label>Days <input type="number" min="0" max="3650" name="days" value="'.esc_attr((string)($filters['days']?:'')).'" style="width:80px"></label> ';
    echo '<button class="button">Filter</button>';
    $exportArgs=array_merge(['action'=>'bd_ai_audit_export'],$filters);
    $exportUrl=wp_nonce_url(admin_url('admin-post.php?'.http_build_query($exportArgs)),'bd_ai_audit_export');
    echo ' <a class="button" href="'.esc_url($exportUrl).'">Export CSV</a></form>';
    if($rows===[]){
        echo '<p>No audit rows found.</p>';
    } else {
        echo '<table class="widefat striped"><thead><tr><th>ID</th><th>Time (UTC)</th><th>Actor</th><th>Role / skill</th><th>Job / story</th><th>Command</th><th>State</th><th>Approved by</th><th>Reason</th><th>Details</th></tr></thead><tbody>';
        foreach($rows as $row){
            $details=trim((string)$row['input_json'])!==''?(string)$row['input_json']:'';
            $out=trim((string)$row['output_json'])!==''?(string)$row['output_json']:'';
            echo '<tr><td>'.(int)$row['id'].'</td><td>'.esc_html((string)$row['created_at']).'</td>';
            echo '<td>'.esc_html((string)$row['actor_type'].' #'.(int)$row['actor_id']).'</td>';
            echo '<td>'.esc_html((string)$row['role_key'].((string)$row['skill_key']!==''?' / '.(string)$row['skill_key']:'')).'</td>';
            echo '<td>'.esc_html('#'.(int)$row['job_id'].' / story '.(int)$row['story_id']).'</td>';
            echo '<td>'.esc_html((string)$row['command']).'</td><td>'.esc_html((string)$row['state']).'</td>';
            echo '<td>'.((int)$row['approved_by']>0?'#'.(int)$row['approved_by']:'—').'</td>';
            echo '<td>'.esc_html((string)$row['reason']).'</td>';
            echo '<td><details><summary>JSON</summary><pre>'.esc_html('hash: '.$row['input_hash']."\n".$details."\n".$out).'</pre></details></td></tr>';
        }
        echo '</tbody></table>';
    }
    bd_ai_screen_close();
}

function bd_ai_admin_settings(): void {
    if(!bd_ai_can_manage()) wp_die(esc_html__('Not allowed.'),'',['response'=>403]);
    $settings=bd_ai_settings();
    $secretSet=bd_ai_webhook_secret()!=='';
    bd_ai_screen_open('AI Desk Settings','Policy version, audit retention and the Hermes webhook secret.');
    echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'" class="bd-ai-form">';
    echo '<input type="hidden" name="action" value="bd_ai_save_settings">';
    wp_nonce_field('bd_ai_save_settings');
    echo '<p><label>Policy version<br><input type="text" name="policy_version" value="'.esc_attr((string)$settings['policy_version']).'" placeholder="for example 2026-12-16.2"></label><br>';
    echo '<span class="description">If a role has a policy version, it must match this value or the job is blocked as stale.</span></p>';
    echo '<p><label>Audit retention (days)<br><input type="number" min="1" max="3650" name="audit_retention_days" value="'.esc_attr((string)$settings['audit_retention_days']).'"></label></p>';
    echo '<p><label>Webhook secret<br><input type="password" name="webhook_secret" value="" placeholder="'.($secretSet?'Secret is set — leave blank to keep':'Set a secret').'" class="regular-text" autocomplete="new-password"></label><br>';
    echo '<span class="description">Used to check the x-signature HMAC-SHA256 on incoming Hermes webhook posts. Leave blank to keep the current secret.</span></p>';
    echo '<p><strong>Webhook URL:</strong> <code>'.esc_html(rest_url('blank-desk/v1/ai-desk/webhook')).'</code></p>';
    echo '<p><button type="submit" class="button button-primary">Save settings</button></p></form>';
    bd_ai_screen_close();
}
