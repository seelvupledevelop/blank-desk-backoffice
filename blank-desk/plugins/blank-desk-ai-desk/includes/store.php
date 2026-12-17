<?php
/**
 * AI Desk storage: tables, settings, capabilities, role registry and skill registry.
 * Tables: wp_bd_ai_roles, wp_bd_ai_skills, wp_bd_ai_jobs, wp_bd_ai_audit.
 * Roles and skills are read by the policy check. Hermes owns skill prompts;
 * WordPress stores the role/skill binding, command allowlist and version.
 */
declare(strict_types=1);
defined('ABSPATH')||exit;

use EclecticEdition\BlankDesk\AiDesk\Policy;

function bd_ai_table(string $name): string {
    global $wpdb;
    $allowed=['roles','skills','jobs','audit'];
    if(!in_array($name,$allowed,true)) $name='roles';
    return $wpdb->prefix.'bd_ai_'.$name;
}

function bd_ai_now(): string {
    return gmdate('Y-m-d H:i:s');
}

function bd_ai_default_settings(): array {
    return [
        'policy_version'=>'',
        'audit_retention_days'=>365,
    ];
}

/** @return array<string,mixed> */
function bd_ai_settings(): array {
    $saved=get_option('bd_ai_settings',[]);
    if(!is_array($saved)) $saved=[];
    return array_merge(bd_ai_default_settings(),$saved);
}

function bd_ai_setting(string $key,$default=null) {
    $s=bd_ai_settings();
    return array_key_exists($key,$s)?$s[$key]:$default;
}

/** Grant the AI Desk capabilities to administrator and editor roles once. */
function bd_ai_grant_caps(): void {
    $admin=get_role('administrator');
    if($admin){
        foreach(['bd_manage_ai_desk','bd_approve_ai','bd_view_ai_audit'] as $cap) $admin->add_cap($cap);
    }
    $editor=get_role('editor');
    if($editor){
        foreach(['bd_approve_ai','bd_view_ai_audit'] as $cap) $editor->add_cap($cap);
    }
    update_option('bd_ai_caps_version',Policy::VERSION,false);
}

function bd_ai_can_manage(int $uid=0): bool {
    $uid=$uid>0?$uid:get_current_user_id();
    if($uid<1) return false;
    return user_can($uid,'manage_options')||user_can($uid,'bd_manage_ai_desk');
}

function bd_ai_can_approve(int $uid=0): bool {
    $uid=$uid>0?$uid:get_current_user_id();
    if($uid<1) return false;
    if(user_can($uid,'manage_options')||user_can($uid,'bd_approve_ai')) return true;
    if(function_exists('bd_memberships_for')){
        foreach(bd_memberships_for($uid) as $m){
            $role=(string)($m['role']??'');
            if(in_array($role,['chief_editor','section_editor','network_admin'],true)) return true;
        }
    }
    return false;
}

function bd_ai_can_view_audit(int $uid=0): bool {
    $uid=$uid>0?$uid:get_current_user_id();
    if($uid<1) return false;
    return user_can($uid,'manage_options')||user_can($uid,'bd_view_ai_audit');
}

/** The user the webhook acts as. */
function bd_ai_webhook_user(): int {
    $uid=absint(get_option('bd_ai_webhook_user',0));
    if($uid>0&&get_userdata($uid)) return $uid;
    return bd_ai_execution_user();
}

/** The user automatic level A jobs run as. */
function bd_ai_execution_user(): int {
    $uid=absint(get_option('bd_ai_execution_user',0));
    if($uid>0&&get_userdata($uid)) return $uid;
    $admins=get_users(['role'=>'administrator','number'=>1,'orderby'=>'ID','order'=>'ASC','fields'=>'ID']);
    return !empty($admins)?(int)$admins[0]:0;
}

/** The inbound webhook secret. First non-empty option wins. */
function bd_ai_webhook_secret(): string {
    foreach(['bd_ai_webhook_secret','bd_webhook_secret_ai','bd_webhook_secret_hermes','bd_webhook_secret'] as $name){
        $value=(string)get_option($name,'');
        if($value!=='') return $value;
    }
    return '';
}

/** Remove old daily caps on existing roles. 0 means unlimited. */
function bd_ai_upgrade_role_limits(): void {
    if((string)get_option('bd_ai_role_limits_version','')==='unlimited') return;
    global $wpdb;
    $table=bd_ai_table('roles');
    $rows=$wpdb->get_results("SELECT id, limits FROM $table",ARRAY_A)?:[];
    foreach($rows as $row){
        $limits=json_decode((string)($row['limits']??'{}'),true);
        if(!is_array($limits)) $limits=[];
        if((int)($limits['max_stories_per_day']??0)>0){
            $limits['max_stories_per_day']=0;
            $wpdb->update($table,['limits'=>wp_json_encode($limits)],['id'=>(int)$row['id']]);
        }
    }
    update_option('bd_ai_role_limits_version','unlimited',false);
}

/** Professional command allowlist for each seeded newsroom role. No role gets '*'. */
function bd_ai_role_command_map(): array {
    return [
        'archive-librarian'=>['find-duplicate-stories','get-editions','list-corrections','list-crowdfund','list-editorial-templates','list-flags','list-issues','list-revisions','list-series','search-stories'],
        'audience-analyst'=>['dunning-status','headline-ab','list-important-stories','list-job-queue','list-referrals','list-social-jobs','market-status','newsletter-status','readers-summary','seo-status','site-stats','site-status','wire-status'],
        'breaking-news-editor'=>['cancel-popup','get-popup-settings','get-story-importance','list-popup-queue','preview-popup','request-popup','save-popup-settings','search-stories','set-story-importance'],
        'corrections-editor'=>['list-corrections','list-issues','list-revisions','propose-revision','search-stories'],
        'data-reporter'=>['desk-directory','find-duplicate-stories','get-ai-job','get-editions','list-job-queue','list-jobs','newsdesk-status','run-newsdesk','search-stories','submit-ai-job'],
        'desk-editor'=>['desk-directory','editorial-queue','find-duplicate-stories','get-editions','list-crowdfund','list-flags','list-issues','list-memberships','list-revisions','search-stories'],
        'duty-editor'=>['approve-story','bulk-approve','bulk-publish','create-draft','editorial-queue','execute-plan','list-corrections','list-revisions','propose-revision','publish-story','search-stories'],
        'editor-in-chief'=>['approve-ai-job','audit-tail','cancel-job','consent-purge','consent-settings-save','consent-status','get-ai-audit','get-ai-job','get-ai-role','get-ai-skill','list-ai-jobs','list-ai-roles','list-ai-skills','list-backups','list-compat-runs','list-failed-deliveries','list-job-queue','list-memberships','list-plugins','list-privacy-requests','list-webhooks','mail-status','migration-status','reject-ai-job','replay-delivery','retry-job','run-migration','save-ai-role','save-ai-skill','save-editions','save-popup-settings','save-series','security-status','set-plugin-state','site-status','submit-ai-job','sync-ai-skills','trigger-backup'],
        'fact-checker'=>['editorial-queue','find-duplicate-stories','get-ai-audit','get-story-importance','list-corrections','list-revisions','preview-popup','search-stories'],
        'headline-editor'=>['find-duplicate-stories','headline-ab','list-editorial-templates','list-revisions','propose-revision','search-stories'],
        'layout-assistant'=>['blocks-status','eclectic-layout-read','eclectic-layout-restore','eclectic-layout-save','eclectic-layout-stories','eclectic-layout-undo','eclectic-layout-versions','front-page-placements','get-global-front-page','get-newspaper-layout','get-presentations','get-story-importance','grid-autoplan','grid-list','grid-plan','grid-worksheet','list-editorial-templates','list-important-stories','list-layout-versions','plan-front-page','search-stories'],
        'moderation-worker'=>['activity-tail','comment-queue','list-flags','search-stories'],
        'newsletter-editor'=>['draft-newsletter','list-jobs','list-social-jobs','newsletter-status','queue-morning-mail','queue-newsletter','search-stories'],
        'opinion-editor'=>['create-draft','editorial-queue','list-editorial-templates','list-revisions','propose-revision','search-stories'],
        'page-editor'=>['blocks-status','eclectic-layout-read','eclectic-layout-restore','eclectic-layout-save','eclectic-layout-stories','eclectic-layout-undo','eclectic-layout-versions','front-page-placements','get-global-front-page','get-newspaper-layout','get-presentations','get-story-importance','grid-apply','grid-autoplan','grid-create','grid-list','grid-plan','grid-restore','grid-worksheet','list-important-stories','list-layout-versions','plan-front-page','restore-layout-version','save-blocks-settings','save-global-front-page','save-newspaper-layout','save-presentation','search-stories'],
        'photo-editor'=>['get-ai-job','list-job-queue','list-jobs','list-revisions','media-rights-set','media-status','queue-media-upload','search-stories'],
        'podcast-producer'=>['get-ai-job','list-job-queue','list-jobs','list-revisions','media-status','queue-media-upload','queue-youtube-upload','search-stories'],
        'reporter'=>['create-draft','find-duplicate-stories','get-editions','list-editorial-templates','list-revisions','propose-revision','search-stories'],
        'research-assistant'=>['desk-directory','editorial-calendar','editorial-queue','get-ai-audit','get-ai-job','get-ai-role','get-ai-skill','get-editions','get-story-importance','list-ai-jobs','list-ai-roles','list-ai-skills','list-corrections','list-editorial-templates','list-flags','list-important-stories','list-issues','list-revisions','search-stories','site-status'],
        'section-editor'=>['approve-story','bulk-approve','bulk-publish','editorial-queue','execute-plan','find-duplicate-stories','headline-ab','list-corrections','list-flags','list-issues','list-revisions','propose-revision','search-stories'],
        'seo-editor'=>['create-redirect','desk-directory','get-editions','get-newspaper-layout','list-redirects','search-stories','seo-settings-save','seo-status','site-status'],
        'social-editor'=>['get-ai-job','list-jobs','list-social-jobs','queue-post','search-stories'],
        'translator'=>['create-draft','desk-directory','get-editions','list-revisions','propose-revision','search-stories'],
    ];
}

/** Replace old '*' or empty allowlists, and add new theme layout commands to layout roles. */
function bd_ai_upgrade_role_commands(): void {
    $version='2026-12-17';
    if((string)get_option('bd_ai_role_commands_version','')===$version) return;
    global $wpdb;
    $table=bd_ai_table('roles');
    foreach(bd_ai_role_command_map() as $role_key=>$commands){
        $row=$wpdb->get_row($wpdb->prepare("SELECT id, allowed_commands FROM $table WHERE role_key=%s",$role_key),ARRAY_A);
        if(!is_array($row)) continue;
        $current=Policy::normalizeCommands(json_decode((string)($row['allowed_commands']??'[]'),true));
        if($current===['*']||$current===[]){
            $wpdb->update($table,['allowed_commands'=>wp_json_encode($commands),'updated_at'=>bd_ai_now()],['id'=>(int)$row['id']]);
        } elseif(in_array($role_key,['layout-assistant','page-editor'],true)){
            $themeCommands=array_values(array_filter($commands,fn($c)=>str_starts_with($c,'eclectic-layout-')));
            $merged=array_values(array_unique(array_merge($current,$themeCommands)));
            if($merged!==$current){
                $wpdb->update($table,['allowed_commands'=>wp_json_encode($merged),'updated_at'=>bd_ai_now()],['id'=>(int)$row['id']]);
            }
        }
    }
    update_option('bd_ai_role_commands_version',$version,false);
}

/** Install or update the four AI Desk tables, caps, seed roles and retention cron. */
function bd_ai_install(): void {
    static $done=false;
    if($done) return;
    $schema=(string)Policy::VERSION;
    if((string)get_option('bd_ai_schema_version','')===$schema){
        global $wpdb;
        $ok=true;
        foreach(['roles','skills','jobs','audit'] as $name){
            if((string)$wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s',bd_ai_table($name)))!==bd_ai_table($name)){ $ok=false; break; }
        }
        if($ok){
            if((string)get_option('bd_ai_caps_version','')!==$schema) bd_ai_grant_caps();
            bd_ai_upgrade_role_limits();
            bd_ai_upgrade_role_commands();
            $done=true;
            return;
        }
    }
    global $wpdb;
    require_once ABSPATH.'wp-admin/includes/upgrade.php';
    $charset=$wpdb->get_charset_collate();
    $roles=bd_ai_table('roles');
    dbDelta("CREATE TABLE $roles (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 role_key VARCHAR(64) NOT NULL,
 label VARCHAR(128) NOT NULL DEFAULT '',
 level CHAR(1) NOT NULL DEFAULT 'B',
 desk VARCHAR(64) NOT NULL DEFAULT '',
 allowed_commands LONGTEXT NULL,
 limits LONGTEXT NULL,
 active TINYINT(1) NOT NULL DEFAULT 1,
 policy_version VARCHAR(32) NOT NULL DEFAULT '',
 created_at DATETIME NOT NULL,
 updated_at DATETIME NOT NULL,
 PRIMARY KEY  (id),
 UNIQUE KEY role_key (role_key),
 KEY active_level (active,level)
) $charset;");
    $skills=bd_ai_table('skills');
    dbDelta("CREATE TABLE $skills (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 skill_key VARCHAR(64) NOT NULL,
 name VARCHAR(191) NOT NULL DEFAULT '',
 description TEXT NULL,
 role_key VARCHAR(64) NOT NULL DEFAULT '',
 allowed_commands LONGTEXT NULL,
 prompt_version VARCHAR(32) NOT NULL DEFAULT '',
 source VARCHAR(32) NOT NULL DEFAULT 'hermes',
 active TINYINT(1) NOT NULL DEFAULT 1,
 created_at DATETIME NOT NULL,
 updated_at DATETIME NOT NULL,
 PRIMARY KEY  (id),
 UNIQUE KEY skill_key (skill_key),
 KEY role_active (role_key,active)
) $charset;");
    $jobs=bd_ai_table('jobs');
    dbDelta("CREATE TABLE $jobs (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 role_key VARCHAR(64) NOT NULL DEFAULT '',
 skill_key VARCHAR(64) NOT NULL DEFAULT '',
 skill_version VARCHAR(32) NOT NULL DEFAULT '',
 command VARCHAR(128) NOT NULL DEFAULT '',
 payload LONGTEXT NULL,
 state VARCHAR(32) NOT NULL DEFAULT 'queued',
 result LONGTEXT NULL,
 error TEXT NULL,
 policy_reasons LONGTEXT NULL,
 idempotency_key VARCHAR(191) NULL,
 requested_by BIGINT UNSIGNED NOT NULL DEFAULT 0,
 approved_by BIGINT UNSIGNED NOT NULL DEFAULT 0,
 approval_note TEXT NULL,
 created_at DATETIME NOT NULL,
 updated_at DATETIME NOT NULL,
 completed_at DATETIME NULL,
 PRIMARY KEY  (id),
 UNIQUE KEY idempotency_key (idempotency_key),
 KEY state_created (state,created_at),
 KEY role_created (role_key,created_at)
) $charset;");
    $audit=bd_ai_table('audit');
    dbDelta("CREATE TABLE $audit (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 created_at DATETIME NOT NULL,
 actor_type VARCHAR(16) NOT NULL DEFAULT 'ai',
 actor_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
 role_key VARCHAR(64) NOT NULL DEFAULT '',
 skill_key VARCHAR(64) NOT NULL DEFAULT '',
 job_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
 story_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
 command VARCHAR(128) NOT NULL DEFAULT '',
 input_hash CHAR(64) NOT NULL DEFAULT '',
 input_json LONGTEXT NULL,
 output_json LONGTEXT NULL,
 state VARCHAR(32) NOT NULL DEFAULT '',
 approved_by BIGINT UNSIGNED NOT NULL DEFAULT 0,
 reason TEXT NULL,
 PRIMARY KEY  (id),
 KEY role_time (role_key,created_at),
 KEY job (job_id),
 KEY story (story_id),
 KEY created (created_at)
) $charset;");
    bd_ai_grant_caps();
    update_option('bd_ai_schema_version',$schema,false);
    bd_ai_seed_roles();
    bd_ai_upgrade_role_limits();
    bd_ai_upgrade_role_commands();
    if(function_exists('wp_next_scheduled')&&!wp_next_scheduled('bd_ai_audit_retention_cron')){
        wp_schedule_event(time()+3600,'daily','bd_ai_audit_retention_cron');
    }
    $done=true;
}

/** Make sure capabilities exist for an already-installed AI Desk. */
add_action('admin_init',function(): void {
    if((string)get_option('bd_ai_caps_version','')!==Policy::VERSION||(string)get_option('bd_ai_schema_version','')!==Policy::VERSION) bd_ai_install();
},1);

// ---------------------------------------------------------------------------
// Role registry
// ---------------------------------------------------------------------------

/** @return array<string,string> */
function bd_ai_levels(): array {
    return [
        'A'=>'A — automatic with audit',
        'B'=>'B — AI draft, human approves',
        'C'=>'C — human decides, AI assists',
    ];
}

/** @return array<string,mixed> */
function bd_ai_role_defaults(): array {
    return [
        'role_key'=>'',
        'label'=>'',
        'level'=>'B',
        'desk'=>'',
        'allowed_commands'=>['search-stories','get-editions','desk-directory','editorial-queue'],
        'limits'=>[
            'max_stories_per_day'=>0,
            'languages'=>[],
            'dry_run_only'=>false,
            'publish_forbidden'=>true,
        ],
        'active'=>true,
        'policy_version'=>'',
    ];
}

/** @return array<string,mixed> */
function bd_ai_role_from_row(array $row): array {
    $commands=json_decode((string)($row['allowed_commands']??'[]'),true);
    $limits=json_decode((string)($row['limits']??'{}'),true);
    $out=bd_ai_role_defaults();
    $out['role_key']=(string)($row['role_key']??'');
    $out['label']=(string)($row['label']??'');
    $level=strtoupper(trim((string)($row['level']??'B')));
    $out['level']=Policy::validLevel($level)?$level:'B';
    $out['desk']=(string)($row['desk']??'');
    $out['allowed_commands']=Policy::normalizeCommands(is_array($commands)?$commands:[]);
    if(is_array($limits)){
        $out['limits']['max_stories_per_day']=max(0,min(10000,(int)($limits['max_stories_per_day']??0)));
        $out['limits']['languages']=array_values(array_filter(array_map(fn($v)=>strtolower(trim((string)$v)),is_array($limits['languages']??null)?$limits['languages']:[])));
        $out['limits']['dry_run_only']=!empty($limits['dry_run_only']);
        $out['limits']['publish_forbidden']=!empty($limits['publish_forbidden']);
    }
    $out['active']=(int)($row['active']??0)===1;
    $out['policy_version']=(string)($row['policy_version']??'');
    $out['created_at']=(string)($row['created_at']??'');
    $out['updated_at']=(string)($row['updated_at']??'');
    return $out;
}

/** @return array<string,mixed>|null */
function bd_ai_role_get(string $role_key): ?array {
    $role_key=sanitize_key($role_key);
    if($role_key==='') return null;
    bd_ai_install();
    global $wpdb;
    $row=$wpdb->get_row($wpdb->prepare('SELECT * FROM '.bd_ai_table('roles').' WHERE role_key=%s',$role_key),ARRAY_A);
    return is_array($row)?bd_ai_role_from_row($row):null;
}

/** @return list<array<string,mixed>> */
function bd_ai_role_list(array $args=[]): array {
    bd_ai_install();
    global $wpdb;
    $where=['1=1'];
    $params=[];
    if(!empty($args['active_only'])) $where[]='active=1';
    $level=strtoupper(trim((string)($args['level']??'')));
    if($level!==''&&Policy::validLevel($level)){ $where[]='level=%s'; $params[]=$level; }
    $sql='SELECT * FROM '.bd_ai_table('roles').' WHERE '.implode(' AND ',$where).' ORDER BY role_key ASC';
    if($params!==[]) $sql=$wpdb->prepare($sql,...$params);
    $rows=$wpdb->get_results($sql,ARRAY_A)?:[];
    return array_map('bd_ai_role_from_row',$rows);
}

/**
 * Create or update one role. Partial input keeps the other fields.
 * Limits can be given as fields: max_stories_per_day, languages, dry_run_only, publish_forbidden.
 *
 * @return array<string,mixed>|WP_Error
 */
function bd_ai_role_save(array $data) {
    $raw=trim((string)($data['role_key']??$data['key']??''));
    if($raw===''||strlen($raw)>64||preg_match('/^[a-z0-9][a-z0-9_-]*$/',$raw)!==1){
        return new WP_Error('bd_ai_bad_role_key','role_key must use lower-case letters, numbers, hyphen or underscore',['status'=>400]);
    }
    $key=$raw;
    $existing=bd_ai_role_get($key);
    $base=$existing??bd_ai_role_defaults();
    $base['role_key']=$key;
    if(array_key_exists('label',$data)) $base['label']=sanitize_text_field((string)$data['label']);
    if($base['label']==='') $base['label']=ucwords(str_replace(['-','_'],' ',$key));
    if(array_key_exists('level',$data)){
        $level=strtoupper(trim((string)$data['level']));
        if(!Policy::validLevel($level)) return new WP_Error('bd_ai_bad_level','level must be A, B or C',['status'=>400]);
        $base['level']=$level;
    }
    if(array_key_exists('desk',$data)){
        $desk=strtolower(trim((string)$data['desk']));
        if($desk==='all') $desk='';
        $desk=preg_replace('/[^a-z0-9_-]/','',$desk)??'';
        $base['desk']=substr($desk,0,64);
    }
    if(array_key_exists('allowed_commands',$data)) $base['allowed_commands']=Policy::normalizeCommands($data['allowed_commands']);
    if(array_key_exists('max_stories_per_day',$data)) $base['limits']['max_stories_per_day']=max(0,min(10000,(int)$data['max_stories_per_day']));
    if(array_key_exists('languages',$data)){
        $langs=is_string($data['languages'])?preg_split('/[\s,]+/',$data['languages']):(is_array($data['languages'])?$data['languages']:[]);
        $base['limits']['languages']=array_values(array_unique(array_filter(array_map(fn($v)=>substr(strtolower(trim((string)$v)),0,16),is_array($langs)?$langs:[]))));
    }
    if(array_key_exists('dry_run_only',$data)) $base['limits']['dry_run_only']=!empty($data['dry_run_only'])&&!in_array($data['dry_run_only'],['0','false',0,false],true);
    if(array_key_exists('publish_forbidden',$data)) $base['limits']['publish_forbidden']=!empty($data['publish_forbidden'])&&!in_array($data['publish_forbidden'],['0','false',0,false],true);
    if(array_key_exists('active',$data)) $base['active']=!empty($data['active'])&&!in_array($data['active'],['0','false',0,false],true);
    if(array_key_exists('policy_version',$data)) $base['policy_version']=substr(sanitize_text_field((string)$data['policy_version']),0,32);

    global $wpdb;
    $now=bd_ai_now();
    $row=[
        'role_key'=>$key,
        'label'=>(string)$base['label'],
        'level'=>(string)$base['level'],
        'desk'=>(string)$base['desk'],
        'allowed_commands'=>wp_json_encode(array_values($base['allowed_commands'])),
        'limits'=>wp_json_encode($base['limits']),
        'active'=>!empty($base['active'])?1:0,
        'policy_version'=>(string)$base['policy_version'],
        'updated_at'=>$now,
    ];
    if($existing){
        $wpdb->update(bd_ai_table('roles'),$row,['role_key'=>$key]);
    } else {
        $row['created_at']=$now;
        $wpdb->insert(bd_ai_table('roles'),$row);
    }
    $role=bd_ai_role_get($key);
    if(!is_array($role)) return new WP_Error('bd_ai_role_save_failed','Could not save the role',['status'=>500]);
    do_action('bd_ai_role_saved',$role,$existing);
    return $role;
}

/** Seed the 23 newsroom worker roles on a fresh desk. Existing roles stay. */
function bd_ai_seed_roles(): int {
    global $wpdb;
    $table=bd_ai_table('roles');
    $count=(int)$wpdb->get_var("SELECT COUNT(*) FROM $table");
    if($count>0) return 0;
    $seed=[
        ['editor-in-chief','Editor-in-chief','C'],
        ['duty-editor','Duty editor','B'],
        ['page-editor','Page editor','B'],
        ['desk-editor','Desk editor','B'],
        ['section-editor','Section editor','B'],
        ['breaking-news-editor','Breaking news editor','B'],
        ['headline-editor','Headline editor','B'],
        ['corrections-editor','Corrections editor','B'],
        ['opinion-editor','Opinion editor','B'],
        ['reporter','Reporter','B'],
        ['fact-checker','Fact checker','B'],
        ['translator','Translator','B'],
        ['social-editor','Social editor','B'],
        ['newsletter-editor','Newsletter editor','B'],
        ['seo-editor','SEO editor','B'],
        ['data-reporter','Data reporter','B'],
        ['photo-editor','Photo editor','B'],
        ['podcast-producer','Podcast producer','B'],
        ['audience-analyst','Audience analyst','A'],
        ['archive-librarian','Archive librarian','A'],
        ['moderation-worker','Moderation worker','A'],
        ['layout-assistant','Layout assistant','B'],
        ['research-assistant','Research assistant','A'],
    ];
    $made=0;
    $now=bd_ai_now();
    $commandMap=bd_ai_role_command_map();
    foreach($seed as [$key,$label,$level]){
        $commands=$commandMap[$key]??bd_ai_role_defaults()['allowed_commands'];
        $ok=$wpdb->insert($table,[
            'role_key'=>$key,'label'=>$label,'level'=>$level,'desk'=>'',
            'allowed_commands'=>wp_json_encode(array_values($commands)),
            'limits'=>wp_json_encode(bd_ai_role_defaults()['limits']),
            'active'=>1,'policy_version'=>'','created_at'=>$now,'updated_at'=>$now,
        ]);
        if($ok) $made++;
    }
    do_action('bd_ai_roles_seeded',$made);
    return $made;
}

// ---------------------------------------------------------------------------
// Skill registry
// ---------------------------------------------------------------------------

/** @return array<string,mixed> */
function bd_ai_skill_defaults(): array {
    return [
        'skill_key'=>'',
        'name'=>'',
        'description'=>'',
        'role_key'=>'',
        'allowed_commands'=>['*'],
        'prompt_version'=>'',
        'source'=>'hermes',
        'active'=>true,
    ];
}

/** @return array<string,mixed> */
function bd_ai_skill_from_row(array $row): array {
    $commands=json_decode((string)($row['allowed_commands']??'[]'),true);
    $out=bd_ai_skill_defaults();
    $out['skill_key']=(string)($row['skill_key']??'');
    $out['name']=(string)($row['name']??'');
    $out['description']=(string)($row['description']??'');
    $out['role_key']=(string)($row['role_key']??'');
    $out['allowed_commands']=Policy::normalizeCommands(is_array($commands)?$commands:[]);
    $out['prompt_version']=(string)($row['prompt_version']??'');
    $source=strtolower(trim((string)($row['source']??'hermes')));
    $out['source']=in_array($source,['hermes','local'],true)?$source:'hermes';
    $out['active']=(int)($row['active']??0)===1;
    $out['created_at']=(string)($row['created_at']??'');
    $out['updated_at']=(string)($row['updated_at']??'');
    return $out;
}

/** @return array<string,mixed>|null */
function bd_ai_skill_get(string $skill_key): ?array {
    $skill_key=sanitize_key($skill_key);
    if($skill_key==='') return null;
    bd_ai_install();
    global $wpdb;
    $row=$wpdb->get_row($wpdb->prepare('SELECT * FROM '.bd_ai_table('skills').' WHERE skill_key=%s',$skill_key),ARRAY_A);
    return is_array($row)?bd_ai_skill_from_row($row):null;
}

/** @return list<array<string,mixed>> */
function bd_ai_skill_list(array $args=[]): array {
    bd_ai_install();
    global $wpdb;
    $where=['1=1'];
    $params=[];
    if(!empty($args['active_only'])) $where[]='active=1';
    $role=sanitize_key((string)($args['role_key']??''));
    if($role!==''){ $where[]='role_key=%s'; $params[]=$role; }
    $sql='SELECT * FROM '.bd_ai_table('skills').' WHERE '.implode(' AND ',$where).' ORDER BY skill_key ASC';
    if($params!==[]) $sql=$wpdb->prepare($sql,...$params);
    $rows=$wpdb->get_results($sql,ARRAY_A)?:[];
    return array_map('bd_ai_skill_from_row',$rows);
}

/**
 * Create or update one skill. Partial input keeps the other fields.
 *
 * @return array<string,mixed>|WP_Error
 */
function bd_ai_skill_save(array $data) {
    $raw=trim((string)($data['skill_key']??$data['key']??''));
    if($raw===''||strlen($raw)>64||preg_match('/^[a-z0-9][a-z0-9_-]*$/',$raw)!==1){
        return new WP_Error('bd_ai_bad_skill_key','skill_key must use lower-case letters, numbers, hyphen or underscore',['status'=>400]);
    }
    $key=$raw;
    $existing=bd_ai_skill_get($key);
    $base=$existing??bd_ai_skill_defaults();
    $base['skill_key']=$key;
    if(array_key_exists('name',$data)) $base['name']=sanitize_text_field((string)$data['name']);
    if($base['name']==='') $base['name']=ucwords(str_replace(['-','_'],' ',$key));
    if(array_key_exists('description',$data)) $base['description']=sanitize_textarea_field((string)$data['description']);
    if(array_key_exists('role_key',$data)){
        $role=sanitize_key((string)$data['role_key']);
        if($role!==''&&!bd_ai_role_get($role)) return new WP_Error('bd_ai_unknown_role','Role does not exist',['status'=>400]);
        $base['role_key']=$role;
    }
    if(array_key_exists('allowed_commands',$data)) $base['allowed_commands']=Policy::normalizeCommands($data['allowed_commands']);
    if(array_key_exists('prompt_version',$data)) $base['prompt_version']=substr(sanitize_text_field((string)$data['prompt_version']),0,32);
    if(array_key_exists('source',$data)){
        $source=strtolower(trim((string)$data['source']));
        $base['source']=in_array($source,['hermes','local'],true)?$source:'hermes';
    }
    if(array_key_exists('active',$data)) $base['active']=!empty($data['active'])&&!in_array($data['active'],['0','false',0,false],true);

    global $wpdb;
    $now=bd_ai_now();
    $row=[
        'skill_key'=>$key,
        'name'=>(string)$base['name'],
        'description'=>(string)$base['description'],
        'role_key'=>(string)$base['role_key'],
        'allowed_commands'=>wp_json_encode(array_values($base['allowed_commands'])),
        'prompt_version'=>(string)$base['prompt_version'],
        'source'=>(string)$base['source'],
        'active'=>!empty($base['active'])?1:0,
        'updated_at'=>$now,
    ];
    if($existing){
        $wpdb->update(bd_ai_table('skills'),$row,['skill_key'=>$key]);
    } else {
        $row['created_at']=$now;
        $wpdb->insert(bd_ai_table('skills'),$row);
    }
    $skill=bd_ai_skill_get($key);
    if(!is_array($skill)) return new WP_Error('bd_ai_skill_save_failed','Could not save the skill',['status'=>500]);
    do_action('bd_ai_skill_saved',$skill,$existing);
    return $skill;
}

/**
 * Upsert a list of skills sent by Hermes.
 * Each item needs skill_key; other fields are optional.
 *
 * @return array{created:int,updated:int,invalid:int,errors:list<string>}
 */
function bd_ai_skills_sync(array $skills): array {
    $out=['created'=>0,'updated'=>0,'invalid'=>0,'errors'=>[]];
    foreach($skills as $index=>$item){
        if(!is_array($item)){
            $out['invalid']++;
            if(count($out['errors'])<20) $out['errors'][]='item '.$index.': not an object';
            continue;
        }
        $key=sanitize_key((string)($item['skill_key']??$item['key']??''));
        if($key===''){
            $out['invalid']++;
            if(count($out['errors'])<20) $out['errors'][]='item '.$index.': skill_key is required';
            continue;
        }
        $existing=bd_ai_skill_get($key);
        $data=$item;
        $data['skill_key']=$key;
        if(!array_key_exists('source',$data)) $data['source']='hermes';
        if($existing&&!array_key_exists('active',$data)) $data['active']=$existing['active'];
        $saved=bd_ai_skill_save($data);
        if(is_wp_error($saved)){
            $out['invalid']++;
            if(count($out['errors'])<20) $out['errors'][]='item '.$index.' ('.$key.'): '.$saved->get_error_message();
            continue;
        }
        if($existing) $out['updated']++; else $out['created']++;
    }
    return $out;
}
