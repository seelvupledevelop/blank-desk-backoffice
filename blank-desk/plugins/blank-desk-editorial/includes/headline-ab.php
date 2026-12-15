<?php
/** Headline A/B testing: variants per story. */
declare(strict_types=1);
defined('ABSPATH')||exit;

function bd_headline_ab_variants(int $storyId): array {
    $v=get_post_meta($storyId,'bd_headline_variants',true);
    return is_array($v)?$v:[];
}
function bd_headline_ab_set(int $storyId,array $variants): void {
    $clean=[];
    foreach($variants as $h){ $h=sanitize_text_field((string)$h); if($h!=='') $clean[]=$h; }
    update_post_meta($storyId,'bd_headline_variants',$clean);
    if(get_post_meta($storyId,'bd_headline_winner',true)==='') update_post_meta($storyId,'bd_headline_winner',0);
}
function bd_headline_ab_pick(int $storyId): string {
    $variants=bd_headline_ab_variants($storyId);
    if(!$variants) return (string)get_the_title($storyId);
    $winner=(int)get_post_meta($storyId,'bd_headline_winner',true);
    if($winner>0 && isset($variants[$winner-1])) return (string)$variants[$winner-1];
    // deterministic pick by request
    $idx=abs(crc32((string)($_SERVER['REMOTE_ADDR']??'').time())) % count($variants);
    return (string)$variants[$idx];
}
function bd_headline_ab_record_click(int $storyId,int $variantIndex): void {
    $key='bd_headline_clicks_'.$storyId;
    $v=get_option($key,[])?:[]; if(!is_array($v)) $v=[];
    $i=(string)$variantIndex; $v[$i]=(int)($v[$i]??0)+1; update_option($key,$v,false);
}
function bd_headline_ab_set_winner(int $storyId,int $variantIndex): void {
    update_post_meta($storyId,'bd_headline_winner',$variantIndex);
    bd_audit(get_current_user_id(),'headline:'.$storyId,'ab_winner','ok');
}