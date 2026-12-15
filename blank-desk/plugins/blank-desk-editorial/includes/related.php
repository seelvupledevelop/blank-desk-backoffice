<?php
/** Related stories and most-read lists (FU-010). */
declare(strict_types=1);
defined('ABSPATH') || exit;

function bd_related_stories(int $storyId,int $limit=5): array {
    $limit=max(1,min(20,$limit));
    $section=sanitize_key((string)get_post_meta($storyId,'bd_primary_section',true));
    $edition=sanitize_key((string)get_post_meta($storyId,'bd_edition',true));
    $language=sanitize_key((string)get_post_meta($storyId,'bd_language',true));
    global $wpdb;
    $where=["p.post_type='bd_story'","p.post_status='publish'","p.ID<>%d"];
    $params=[$storyId];
    if($section!==''){ $where[]="EXISTS (SELECT 1 FROM {$wpdb->postmeta} m WHERE m.post_id=p.ID AND m.meta_key='bd_primary_section' AND m.meta_value=%s)"; $params[]=$section; }
    if($edition!==''){ $where[]="EXISTS (SELECT 1 FROM {$wpdb->postmeta} m WHERE m.post_id=p.ID AND m.meta_key='bd_edition' AND m.meta_value=%s)"; $params[]=$edition; }
    if($language!==''){ $where[]="EXISTS (SELECT 1 FROM {$wpdb->postmeta} m WHERE m.post_id=p.ID AND m.meta_key='bd_language' AND m.meta_value=%s)"; $params[]=$language; }
    $sql="SELECT p.ID FROM {$wpdb->posts} p WHERE ".implode(' AND ',$where)." ORDER BY p.post_date DESC LIMIT %d";
    $params[]=$limit;
    $ids=$wpdb->get_col($wpdb->prepare($sql,...$params));
    $out=[];
    foreach((array)$ids as $id){
        $id=(int)$id;
        $out[]=['id'=>$id,'title'=>get_the_title($id),'url'=>function_exists('bd_story_url')?bd_story_url($id):get_permalink($id)];
    }
    return $out;
}

function bd_most_read_stories(int $limit=10,int $days=7): array {
    $limit=max(1,min(50,$limit));
    $days=max(1,$days);
    global $wpdb;
    $since=gmdate('Y-m-d',time()-$days*86400);
    $table=$wpdb->prefix.'bd_stats';
    if($wpdb->get_var("SHOW TABLES LIKE '$table'")!==$table) return [];
    $rows=$wpdb->get_results($wpdb->prepare(
        "SELECT story_id, SUM(views) AS v FROM $table WHERE day >= %s GROUP BY story_id ORDER BY v DESC LIMIT %d",$since,$limit
    ),ARRAY_A)?:[];
    $out=[];
    foreach($rows as $r){
        $id=(int)$r['story_id'];
        if(get_post_type($id)!=='bd_story' || get_post_status($id)!=='publish') continue;
        $out[]=['id'=>$id,'title'=>get_the_title($id),'views'=>(int)$r['v'],'url'=>function_exists('bd_story_url')?bd_story_url($id):get_permalink($id)];
    }
    return $out;
}