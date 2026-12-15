<?php
/** Duplicate detection: warn on near-duplicate titles. */
declare(strict_types=1);
defined('ABSPATH')||exit;

function bd_duplicate_candidates(string $title,int $excludeId=0): array {
    global $wpdb;
    $title=trim($title);
    if($title==='') return [];
    $like='%'.str_replace(['%','_'],'\\%',$title).'%';
    // fuzzy: first 40 chars
    $needle=substr($title,0,40);
    $like2='%'.str_replace(['%','_'],'\\%',$needle).'%';
    $rows=$wpdb->get_results($wpdb->prepare("SELECT ID,post_title FROM {$wpdb->posts} WHERE post_type=%s AND post_status IN ('publish','draft') AND ID<>%d AND post_title LIKE %s",'bd_story',$excludeId,$like2),ARRAY_A)?:[];
    $out=[];
    foreach($rows as $r){
        similar_text(strtolower($title),strtolower((string)$r['post_title']),$pct);
        if($pct>=70) $out[]=['id'=>(int)$r['ID'],'title'=>(string)$r['post_title'],'similarity'=>round($pct,1)];
    }
    return $out;
}

function bd_duplicate_check(int $storyId): array {
    $title=get_the_title($storyId);
    return bd_duplicate_candidates($title,$storyId);
}

add_action('transition_post_status',function($new,$old,$post){
    if($post->post_type!=='bd_story') return;
    if($new!=='publish') return;
    $dups=bd_duplicate_candidates($post->post_title,(int)$post->ID);
    if($dups){
        update_post_meta($post->ID,'bd_duplicate_warning',wp_json_encode($dups));
        bd_audit(get_current_user_id(),'story:'.$post->ID,'duplicate:warning',count($dups).' candidates');
    } else {
        delete_post_meta($post->ID,'bd_duplicate_warning');
    }
},10,3);