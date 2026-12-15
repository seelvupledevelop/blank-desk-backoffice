<?php
/**
 * The events this plugin owns (BD-701).
 *
 * Each hook here records an event that bd_audit does not already record. Publish, approve and break-glass stay
 * in bd_audit; login stays in blank-desk-users. That is how one event keeps one home.
 *
 * Future plugins record an event with one call: bd_activity_record([...]).
 */
defined('ABSPATH')||exit;

/** A story saved from the editor screen. Title and body are not stored. */
add_action('save_post_bd_story',function(int $post_id,\WP_Post $post,bool $update): void {
    if(wp_is_post_autosave($post_id)||wp_is_post_revision($post_id)) return;
    if(($post->post_status??'')==='auto-draft') return;
    $desk=(string)get_post_meta($post_id,'bd_edition',true);
    bd_activity_record([
        'event'=>'story_saved',
        'target'=>$post_id,
        'description'=>$update?'story updated in the editor':'story created in the editor',
        'desk'=>$desk,
        'context'=>get_current_user_id()>0?'admin':'system',
    ]);
},10,3);

/** A story moved to the trash or deleted. */
add_action('trashed_post',function(int $post_id): void {
    if(get_post_type($post_id)!=='bd_story') return;
    bd_activity_record(['event'=>'story_trashed','target'=>$post_id,'description'=>'story moved to the trash','desk'=>(string)get_post_meta($post_id,'bd_edition',true)]);
});

/** A media item added to the library. */
add_action('add_attachment',function(int $post_id): void {
    bd_activity_record(['event'=>'media_added','target'=>$post_id,'description'=>'media added to the library']);
});

/** The front page slots changed: what the operator clicked and saved. */
add_action('update_option_bd_front_page',function($old,$new): void {
    if(!is_array($new)) return;
    bd_activity_record(['event'=>'front_saved','target'=>'','description'=>'front page plan saved','context'=>count($new).' slots']);
},10,3);

/** A desk page render is not an action: there is no hook for reads here on purpose. */

/* --- Review workflow: status changes on a story (submit, request changes, approve, publish). --- */
add_action('transition_post_status',function(string $new_status,string $old_status,$post): void {
    if(!$post instanceof \WP_Post||($post->post_type??'')!=='bd_story') return;
    if($new_status===$old_status) return;
    $map=['pending_review'=>'story_submitted','changes_requested'=>'review_changes','approved'=>'story_approved','publish'=>'story_published','draft'=>'story_unpublished','retracted'=>'story_retracted'];
    if(!isset($map[$new_status])) return;
    bd_activity_record(['event'=>$map[$new_status],'target'=>$post->ID,'description'=>'story status '.$old_status.' to '.$new_status,'desk'=>(string)get_post_meta($post->ID,'bd_edition',true)]);
},10,3);

/* --- Settings saves: real bd_* option updates only. Only the option name is stored, never the value. --- */
if(!function_exists('bd_activity_option_is_internal')){
    /** True for operational/cache/seed/schema/version/purge/queue options that are not operator settings. */
    function bd_activity_option_is_internal(string $option): bool {
        if(!str_starts_with($option,'bd_')||str_contains($option,'transient')) return true;
        static $exact=[
            'bd_activity_purged_at','bd_admin_desk_seed_version','bd_audit_last_error',
            'bd_backup_last_daily','bd_backup_last_weekly','bd_breaking_at',
            'bd_campaign_batch','bd_campaign_failures','bd_compat_runs',
            'bd_consent_applied_policy_version','bd_core_audit_index_v1','bd_cron_last_run',
            'bd_cwv_log','bd_front_pair_v1','bd_funnel_log','bd_home_url','bd_import_last_report',
            'bd_last_mail_at','bd_login_purged_at','bd_magic_links','bd_mail_fake_outbox',
            'bd_micropay_grants','bd_micropay_links','bd_newsletter_soft_bounce','bd_newsletter_suppression',
            'bd_newspaper_last_run','bd_perf_last','bd_perf_ring','bd_plugin_versions',
            'bd_privacy_requests','bd_restore_checkpoint','bd_retention_last_run',
            'bd_seeded_v1','bd_statdesk_last_purge','bd_stats_last_purge',
            'bd_stripe_customers','bd_stripe_event_ids','bd_stripe_last_backfill',
            'bd_stripe_last_reconcile','bd_stripe_outcomes','bd_stripe_reconcile_cursor',
            'bd_suite_version','bd_upgrade_log','bd_webhook_seen',
        ];
        if(in_array($option,$exact,true)) return true;
        foreach(['_schema','_version','_last_run','_last_purge','_purged_at','_probe'] as $suffix){
            if(str_ends_with($option,$suffix)) return true;
        }
        if(str_starts_with($option,'bd_jobs_table_v')) return true;
        if(str_starts_with($option,'bd_nl_morning_last_')||str_starts_with($option,'bd_nl_morning_job_')) return true;
        return false;
    }
}
add_action('updated_option',function(string $option,$old,$new): void {
    if(bd_activity_option_is_internal($option)) return;
    bd_activity_record(['event'=>'settings_saved','target'=>$option,'description'=>'setting saved: '.$option,'context'=>'settings']);
},10,3);

/* --- AI commands: command name and surface only. Arguments are never stored. --- */
add_action('bd_ai_command',function(string $cmd,int $uid,string $surface): void {
    bd_activity_record(['event'=>'ai_command','user_id'=>$uid,'target'=>$cmd,'description'=>'AI command '.$cmd.' via '.$surface,'context'=>$surface]);
},10,3);

/* --- Clicks on desk, settings, media and admin screens. Only ids from the request are stored. --- */
$bd_clicks=[
    'bd_queue_decide'=>'review_decision','bd_story_workflow'=>'story_workflow','bd_media_rights'=>'media_rights',
    'bd_import'=>'story_import','bd_issue_create'=>'issue_created','bd_issue_status'=>'issue_status',
    'bd_bulk_plan'=>'bulk_plan','bd_bulk_execute'=>'bulk_execute','bd_social_decide'=>'social_decision',
    'bd_ad_save'=>'ad_saved','bd_ad_placement_save'=>'ad_placement','bd_ad_placement_approve'=>'ad_placement_approved',
    'bd_ad_placement_reject'=>'ad_placement_rejected','bd_ad_placement_delete'=>'ad_placement_deleted',
    'bd_ads_txt_save'=>'ads_txt_saved','bd_guard_scopes_save'=>'scopes_saved','bd_pres_save'=>'presentation_saved',
    'bd_nl_save'=>'newsletter_saved','bd_automation_run'=>'ai_command_clicked','bd_newsletter_queue'=>'newsletter_queued',
    'bd_newsletter_test'=>'newsletter_test','bd_retention_save'=>'retention_saved','bd_retention_now'=>'retention_run',
    'bd_reader_entitlement'=>'entitlement_changed','bd_mail_test'=>'mail_test','bd_podcast_upload'=>'podcast_uploaded',
    'bd_editions_save'=>'editions_saved','bd_front_save'=>'front_saved','bd_manage'=>'billing_portal',
];
foreach($bd_clicks as $action=>$event){
    add_action('admin_post_'.$action,function() use ($action,$event): void {
        $target='';
        foreach(['story','id','issue','job','user_id','edition_language','edition','slot','name'] as $k){
            if(isset($_POST[$k])&&(is_string($_POST[$k])||is_int($_POST[$k]))){ $target=(string)$_POST[$k]; break; }
        }
        bd_activity_record(['event'=>$event,'target'=>substr($target,0,64),'description'=>'clicked '.$action,'context'=>'admin']);
    },1);
}
