<?php
/** Reading history: track stories read. */
declare(strict_types=1);
defined('ABSPATH')||exit;

function bd_reading_history(int $uid,int $limit=50): array {
    if($uid<=0) return [];
    $v=get_user_meta($uid,'bd_reading_history',true);
    if(!is_array($v)) $v=[];
    return array_slice(array_reverse($v),0,$limit);
}
function bd_reading_history_record(int $uid,int $storyId): void {
    if($uid<=0||$storyId<=0) return;
    $v=get_user_meta($uid,'bd_reading_history',true);
    if(!is_array($v)) $v=[];
    // dedup consecutive
    if(!empty($v) && (int)end($v)['story_id']===$storyId) return;
    $v[]=['story_id'=>$storyId,'at'=>time()];
    if(count($v)>200) $v=array_slice($v,-200);
    update_user_meta($uid,'bd_reading_history',$v);
}