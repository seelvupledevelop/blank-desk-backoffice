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

/* --- Settings saves: any bd_* option update. Only the option name is stored, never the value. --- */
add_action('updated_option',function(string $option,$old,$new): void {
    if(!str_starts_with($option,'bd_')) return;
    if(str_contains($option,'transient')) return;
    if(in_array($option,['bd_cron_last_run','bd_retention_last_run','bd_last_mail_at','bd_audit_last_error','bd_perf_ring','bd_perf_last'],true)) return;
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
