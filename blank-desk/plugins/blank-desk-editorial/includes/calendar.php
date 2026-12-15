<?php
/** Editorial calendar: deadlines and SLAs. */
declare(strict_types=1);
defined('ABSPATH')||exit;

function bd_editorial_deadline_set(int $storyId,string $date): array {
    if($storyId<=0) return ['error'=>'no_story'];
    if(!preg_match('/^\d{4}-\d{2}-\d{2}$/',$date)) return ['error'=>'bad_date'];
    update_post_meta($storyId,'bd_deadline',$date);
    bd_audit(get_current_user_id(),'story:'.$storyId,'deadline:set','ok');
    return ['ok'=>true,'deadline'=>$date];
}
function bd_editorial_calendar(string $from='',string $to=''): array {
    global $wpdb;
    $where=["p.post_type='bd_story'","p.post_status IN ('publish','draft','pending')"];
    $params=[];
    if($from!==''){ $where[]="pm.meta_value >= %s"; $params[]=$from; }
    if($to!==''){ $where[]="pm.meta_value <= %s"; $params[]=$to; }
    $sql="SELECT p.ID, p.post_title, p.post_status, pm.meta_value AS deadline FROM {$wpdb->posts} p JOIN {$wpdb->postmeta} pm ON pm.post_id=p.ID AND pm.meta_key='bd_deadline' WHERE ".implode(' AND ',$where)." ORDER BY pm.meta_value ASC";
    $rows=$params?$wpdb->get_results($wpdb->prepare($sql,...$params),ARRAY_A):$wpdb->get_results($sql,ARRAY_A);
    return $rows?:[];
}