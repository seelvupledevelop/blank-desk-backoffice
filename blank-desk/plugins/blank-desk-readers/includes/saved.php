<?php
/**
 * Saved articles and the local-to-Global news mix.
 * One meta key per reader: bd_saved (ordered story ids). The mix preference lives in bd_prefs.
 */
declare(strict_types=1);
defined('ABSPATH')||exit;

function bd_saved_ids(int $uid): array {
    if($uid<=0) return [];
    $v=get_user_meta($uid,'bd_saved',true);
    if(!is_array($v)) return [];
    $out=[];
    foreach($v as $id){ $id=(int)$id; if($id>0 && !in_array($id,$out,true)) $out[]=$id; }
    return $out;
}
function bd_saved_toggle(int $uid,int $storyId): array {
    if($uid<=0) return ['ok'=>false,'error'=>'login_required'];
    if($storyId<=0 || get_post_type($storyId)!=='bd_story') return ['ok'=>false,'error'=>'not_story'];
    $ids=bd_saved_ids($uid);
    $has=in_array($storyId,$ids,true);
    if($has) $ids=array_values(array_diff($ids,[$storyId]));
    else $ids[]=$storyId;
    if($ids===[]) delete_user_meta($uid,'bd_saved'); else update_user_meta($uid,'bd_saved',$ids);
    if(function_exists('bd_audit')) bd_audit($uid,"reader:$uid",($has?'unsave:':'save:').$storyId,'ok');
    return ['ok'=>true,'saved'=>!$has,'story_id'=>$storyId,'count'=>count($ids),'ids'=>$ids];
}
function bd_saved_list(int $uid,int $limit=50): array {
    $ids=array_slice(bd_saved_ids($uid),0,max(1,$limit));
    if(!$ids) return [];
    $posts=get_posts(['post_type'=>'bd_story','post_status'=>'publish','post__in'=>$ids,'posts_per_page'=>count($ids),'orderby'=>'post__in','fields'=>'ids']);
    $out=[];
    foreach($posts as $sid){
        $sid=(int)$sid;
        $out[]=['id'=>$sid,'title'=>get_the_title($sid),'url'=>function_exists('bd_story_url')?bd_story_url($sid):get_permalink($sid),
            'edition'=>(string)get_post_meta($sid,'bd_edition',true),'language'=>(string)get_post_meta($sid,'bd_language',true)];
    }
    return $out;
}
/**
 * Order story ids by the reader's local-to-Global mix.
 * local: local desk first, then Global. global: Global first. balanced: alternate.
 */
function bd_saved_mix_order(int $uid,string $localDesk,array $storyIds): array {
    $mix=function_exists('bd_prefs_for_user')?bd_prefs_for_user($uid)['mix']:'balanced';
    $localDesk=sanitize_key($localDesk);
    $local=[]; $global=[]; $other=[];
    foreach($storyIds as $id){
        $id=(int)$id; if($id<=0) continue;
        $e=(string)get_post_meta($id,'bd_edition',true);
        if($e==='global') $global[]=$id;
        elseif($localDesk!=='' && $e===$localDesk) $local[]=$id;
        else $other[]=$id;
    }
    if($mix==='local') return array_merge($local,$other,$global);
    if($mix==='global') return array_merge($global,$local,$other);
    $out=[]; $i=0; $j=0;
    while($i<count($local)||$j<count($global)){
        if($i<count($local)) $out[]=$local[$i++];
        if($j<count($global)) $out[]=$global[$j++];
    }
    return array_merge($out,$other);
}
function bd_handle_saved_toggle(): void {
    if(!is_user_logged_in()){ wp_safe_redirect(bd_account_url()); exit; }
    check_admin_referer('bd_saved');
    $out=bd_saved_toggle(get_current_user_id(),(int)($_POST['story_id']??0));
    $msg=!empty($out['ok'])?(!empty($out['saved'])?'saved_added':'saved_removed'):'saved_bad';
    wp_safe_redirect(add_query_arg('bd_msg',$msg,bd_account_url('dashboard')));
    exit;
}
add_action('admin_post_bd_saved','bd_handle_saved_toggle');
add_action('admin_post_nopriv_bd_saved',function(){ wp_safe_redirect(bd_account_url()); exit; });

add_action('rest_api_init',function(): void {
    register_rest_route('blank-desk/v1','/saved',[
        ['methods'=>'GET','callback'=>function(){ $uid=get_current_user_id(); return ['saved'=>bd_saved_list($uid),'mix'=>bd_prefs_for_user($uid)['mix']]; },'permission_callback'=>fn()=>is_user_logged_in()],
        ['methods'=>'POST','callback'=>function(WP_REST_Request $r){ $out=bd_saved_toggle(get_current_user_id(),(int)$r->get_param('story_id')); if(empty($out['ok'])) return new WP_Error('bd_saved',$out['error']??'bad',['status'=>400]); return $out; },'permission_callback'=>fn()=>is_user_logged_in()],
    ]);
});
