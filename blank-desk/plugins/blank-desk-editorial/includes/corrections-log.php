<?php
/** Public corrections log. */
declare(strict_types=1);
defined('ABSPATH')||exit;

function bd_corrections_log(int $limit=50): array {
    global $wpdb;
    $rows=$wpdb->get_results($wpdb->prepare("SELECT post_id, meta_value FROM {$wpdb->postmeta} WHERE meta_key=%s ORDER BY meta_id DESC LIMIT %d",'bd_correction',$limit),ARRAY_A)?:[];
    $out=[];
    foreach($rows as $r){
        $pid=(int)$r['post_id'];
        $meta=maybe_unserialize($r['meta_value']);
        if(!is_array($meta)||empty($meta['note'])) continue;
        $out[]=['story_id'=>$pid,'title'=>get_the_title($pid),'note'=>(string)$meta['note'],'at'=>(string)($meta['at']??''),'url'=>get_permalink($pid)];
    }
    return $out;
}

add_action('init',function(){
    add_rewrite_rule('^corrections/?$','index.php?bd_corrections=1','top');
    add_filter('query_vars',function($v){$v[]='bd_corrections';return $v;});
});
add_action('template_redirect',function(){
    if(!get_query_var('bd_corrections')) return;
    header('Content-Type: text/html; charset=UTF-8');status_header(200);
    echo '<h1>Corrections</h1><ul>';
    foreach(bd_corrections_log() as $c){
        echo '<li><a href="'.esc_url($c['url']).'">'.esc_html($c['title']).'</a>: '.esc_html($c['note']).' <em>'.esc_html($c['at']).'</em></li>';
    }
    echo '</ul>';exit;
});