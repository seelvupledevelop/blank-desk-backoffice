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
},10,2);

/** A desk page render is not an action: there is no hook for reads here on purpose. */
