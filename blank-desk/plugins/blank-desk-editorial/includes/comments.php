<?php
/** Comments moderation queue, block list, reader identity link (FU-009). */
declare(strict_types=1);
defined('ABSPATH') || exit;

function bd_comment_block_list(): array {
    $v=get_option('bd_comment_block_list',[]);
    if(!is_array($v)) return [];
    $out=[];
    foreach($v as $x){ $x=trim((string)$x); if($x!=='') $out[]=strtolower($x); }
    return array_values(array_unique($out));
}
function bd_comment_block_add(string $value): void {
    $value=trim($value); if($value==='') return;
    $list=bd_comment_block_list(); $list[]=strtolower($value);
    update_option('bd_comment_block_list',array_values(array_unique($list)),false);
}
function bd_comment_block_remove(string $value): void {
    $value=strtolower(trim($value));
    $list=array_values(array_filter(bd_comment_block_list(),fn($x)=>$x!==$value));
    update_option('bd_comment_block_list',$list,false);
}
function bd_comment_is_blocked(string $email,string $ip='',string $content=''): bool {
    $list=bd_comment_block_list();
    $email=strtolower(trim($email));
    foreach($list as $b){
        if($b===$email) return true;
        if(str_starts_with($b,'@') && str_ends_with($email,$b)) return true;
        if(str_contains($b,'.')===false && $ip!=='' && $b===$ip) return true;
        if($content!=='' && str_contains(strtolower($content),$b)) return true;
    }
    return false;
}

// Link a comment to a reader account when the commenter is logged in.
add_action('comment_post',function(int $commentId,int $approved,$commentdata){
    $uid=(int)get_current_user_id();
    if($uid>0) update_comment_meta($commentId,'bd_reader_uid',$uid);
},10,3);

// Block list gate: hold for moderation or reject.
add_filter('pre_comment_approved',function($approved,$commentdata){
    $email=(string)($commentdata['comment_author_email']??'');
    $ip=isset($_SERVER['REMOTE_ADDR'])?(string)$_SERVER['REMOTE_ADDR']:'';
    $content=(string)($commentdata['comment_content']??'');
    if(bd_comment_is_blocked($email,$ip,$content)) return 'spam';
    return $approved;
},10,2);

// Moderation queue helpers.
function bd_comment_queue(int $status=0): array {
    $args=['status'=>'hold','number'=>50,'orderby'=>'comment_date_gmt','order'=>'DESC'];
    if($status===1) $args['status']='approve';
    if($status===2) $args['status']='spam';
    return get_comments($args)?:[];
}
function bd_comment_moderate(int $commentId,string $action): bool {
    if($action==='approve'){ wp_set_comment_status($commentId,'approve'); return true; }
    if($action==='reject'||$action==='spam'){ wp_set_comment_status($commentId,'spam'); return true; }
    if($action==='trash'){ wp_trash_comment($commentId); return true; }
    return false;
}