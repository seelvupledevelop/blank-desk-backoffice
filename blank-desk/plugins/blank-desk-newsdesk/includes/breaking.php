<?php
/** Breaking news banner and pinned story. */
declare(strict_types=1);
defined('ABSPATH')||exit;

function bd_breaking_banner_set(int $storyId,string $text=''): array {
    if($storyId<=0) return ['error'=>'no_story'];
    update_option('bd_breaking_story',$storyId);
    update_option('bd_breaking_text',sanitize_text_field($text!==''?$text:get_the_title($storyId)));
    update_option('bd_breaking_at',time());
    bd_audit(get_current_user_id(),'story:'.$storyId,'breaking:set','ok');
    return ['ok'=>true];
}
function bd_breaking_banner_clear(): void {
    delete_option('bd_breaking_story'); delete_option('bd_breaking_text'); delete_option('bd_breaking_at');
}
function bd_breaking_banner(): array {
    $id=(int)get_option('bd_breaking_story',0);
    if($id<=0) return [];
    return ['story_id'=>$id,'text'=>(string)get_option('bd_breaking_text',''),'url'=>get_permalink($id),'at'=>(int)get_option('bd_breaking_at',0)];
}

function bd_pinned_story_set(int $storyId): void {
    if($storyId<=0){ delete_option('bd_pinned_story'); return; }
    update_option('bd_pinned_story',$storyId);
}
function bd_pinned_story(): int { return (int)get_option('bd_pinned_story',0); }