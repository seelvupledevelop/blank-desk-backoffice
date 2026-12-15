<?php
/** Full-text search upgrade: MATCH ... AGAINST with LIKE fallback. */
declare(strict_types=1);
defined('ABSPATH')||exit;

function bd_search_fulltext_enabled(): bool { return (bool)get_option('bd_search_fulltext',false); }
function bd_search_fulltext_toggle(bool $on): void { update_option('bd_search_fulltext',$on); }

function bd_public_search_fulltext(string $q,array $filters=[],int $cursor=0,int $limit=20): array {
    global $wpdb;
    $limit=max(1,min(50,$limit));
    $q=trim($q);
    $where=["p.post_type='bd_story'","p.post_status='publish'"];
    $params=[];
    if($q!==''){
        // Try FULLTEXT; on failure fall back to LIKE via bd_public_search.
        $ft="MATCH(p.post_title) AGAINST(%s IN BOOLEAN MODE)";
        $where[]=$ft; $params[]=$q.'*';
    }
    $desk=sanitize_key((string)($filters['desk']??''));
    if($desk!==''){ $where[]="EXISTS (SELECT 1 FROM {$wpdb->postmeta} m WHERE m.post_id=p.ID AND m.meta_key='bd_edition' AND m.meta_value=%s)"; $params[]=$desk; }
    if($cursor>0){ $where[]="p.ID < %d"; $params[]=$cursor; }
    $sql="SELECT p.ID FROM {$wpdb->posts} p WHERE ".implode(' AND ',$where)." ORDER BY p.ID DESC LIMIT %d";
    $params[]=$limit+1;
    $ids=$wpdb->get_col(@$wpdb->prepare($sql,...$params));
    if($wpdb->last_error!=='' || !is_array($ids)){
        // fallback
        return bd_public_search($q,$filters,$cursor,$limit);
    }
    $ids=array_map('intval',(array)$ids);
    $hasMore=count($ids)>$limit;
    $ids=array_slice($ids,0,$limit);
    $results=[];
    foreach($ids as $id){
        $results[]=['id'=>$id,'title'=>get_the_title($id),'url'=>get_permalink($id),'lead'=>(string)get_post_meta($id,'bd_lead',true)];
    }
    $next=$hasMore && $ids ? (int)end($ids) : 0;
    return ['results'=>$results,'next_cursor'=>$next,'count'=>count($results),'engine'=>'fulltext'];
}