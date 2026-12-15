<?php
/** Story versioning: snapshot on update, public revision history. */
declare(strict_types=1);
defined('ABSPATH')||exit;

function bd_story_revisions(int $storyId): array {
    $v=get_post_meta($storyId,'bd_revisions',true);
    return is_array($v)?$v:[];
}
function bd_story_revision_add(int $storyId,string $note=''): void {
    if($storyId<=0) return;
    $revs=bd_story_revisions($storyId);
    $revs[]=['at'=>current_time('mysql'),'title'=>get_the_title($storyId),'lead'=>(string)get_post_meta($storyId,'bd_lead',true),'note'=>sanitize_text_field($note),'by'=>get_current_user_id()];
    if(count($revs)>20) $revs=array_slice($revs,-20);
    update_post_meta($storyId,'bd_revisions',$revs);
}

add_action('save_post_bd_story',function($postId,$post,$update){
    if(wp_is_post_autosave($postId)||wp_is_post_revision($postId)) return;
    if(!$update) return;
    bd_story_revision_add($postId,'update');
},10,3);

add_action('init',function(){
    add_rewrite_rule('^story/([0-9]+)/revisions/?$','index.php?bd_revisions=$matches[1]','top');
    add_filter('query_vars',function($v){$v[]='bd_revisions';return $v;});
});
add_action('template_redirect',function(){
    $id=(int)get_query_var('bd_revisions');
    if($id<=0) return;
    header('Content-Type: application/json');status_header(200);
    echo wp_json_encode(['story_id'=>$id,'revisions'=>bd_story_revisions($id)]);exit;
});