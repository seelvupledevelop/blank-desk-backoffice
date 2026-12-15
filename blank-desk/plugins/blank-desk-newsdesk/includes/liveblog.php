<?php
/** Live blog: timestamped updates appended to a running story (FU-012). */
declare(strict_types=1);
defined('ABSPATH') || exit;

function bd_live_blog_enabled(int $id): bool { return (bool)get_post_meta($id,'bd_live_blog',true); }
function bd_live_blog_enable(int $id): void { update_post_meta($id,'bd_live_blog',1); }
function bd_live_blog_updates(int $id): array {
    $v=get_post_meta($id,'bd_live_blog_updates',true);
    if(!is_array($v)) return [];
    // ensure sorted by time asc
    usort($v,fn($a,$b)=>(int)($a['at']??0)<=>(int)($b['at']??0));
    return $v;
}
function bd_live_blog_append(int $id,string $text,int $uid=0): array {
    if(get_post_type($id)!=='bd_story') return ['error'=>'not_story'];
    $text=trim($text); if($text==='') return ['error'=>'empty'];
    $updates=bd_live_blog_updates($id);
    $entry=['at'=>time(),'text'=>sanitize_textarea_field($text),'by'=>$uid>0?$uid:get_current_user_id()];
    $updates[]=$entry;
    update_post_meta($id,'bd_live_blog_updates',$updates);
    if(!bd_live_blog_enabled($id)) bd_live_blog_enable($id);
    if(function_exists('bd_audit')) bd_audit($entry['by'],"story:$id",'liveblog_append','ok');
    return ['ok'=>true,'count'=>count($updates),'entry'=>$entry];
}
function bd_live_blog_render(int $id): string {
    if(!bd_live_blog_enabled($id)) return '';
    $updates=bd_live_blog_updates($id);
    if(!$updates) return '';
    $out='<div class="bd-live-blog" data-bd-live-blog="1"><h2>Live updates</h2><ol class="bd-live-blog-list">';
    foreach($updates as $u){
        $out.='<li class="bd-live-blog-item"><time datetime="'.esc_attr(gmdate('c',(int)($u['at']??0))).'">'.esc_html(wp_date('Y-m-d H:i',(int)($u['at']??0))).'</time> <span>'.esc_html((string)($u['text']??'')).'</span></li>';
    }
    $out.='</ol></div>';
    return $out;
}

// Append live blog block to story content when enabled.
add_filter('the_content',function($c){
    if(!is_singular('bd_story')) return $c;
    $id=(int)get_queried_object_id();
    $block=bd_live_blog_render($id);
    return $block!=='' ? $c.$block : $c;
},25);