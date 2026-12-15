<?php
/** Per-desk and per-author RSS feeds. */
declare(strict_types=1);
defined('ABSPATH')||exit;

function bd_rss_feed_for(array $args): string {
    $q=new WP_Query(array_merge(['post_type'=>'bd_story','post_status'=>'publish','posts_per_page'=>20,'orderby'=>'date','order'=>'DESC'],$args));
    $site=get_bloginfo('name'); $url=home_url('/');
    $out='<?xml version="1.0" encoding="UTF-8"?>'."\n".'<rss version="2.0"><channel><title>'.esc_html($site).'</title><link>'.esc_url($url).'</link><description>'.esc_html(get_bloginfo('description')).'</description>';
    foreach($q->posts as $p){
        $out.='<item><title>'.esc_html(get_the_title($p->ID)).'</title><link>'.esc_url(get_permalink($p->ID)).'</link><guid>'.esc_html(get_permalink($p->ID)).'</guid><pubDate>'.esc_html(get_post_time('r',true,$p->ID)).'</pubDate><description>'.esc_html((string)get_post_meta($p->ID,'bd_lead',true)).'</description></item>';
    }
    $out.='</channel></rss>';
    return $out;
}

function bd_rss_desk_feed(string $desk): string {
    return bd_rss_feed_for(['meta_query'=>[['key'=>'bd_primary_section','value'=>sanitize_key($desk)]]]);
}
function bd_rss_author_feed(int $authorId): string {
    return bd_rss_feed_for(['author'=>$authorId]);
}

add_action('init',function(){
    add_rewrite_rule('^feed/desk/([a-z0-9-]+)/?$','index.php?bd_desk_feed=$matches[1]','top');
    add_rewrite_rule('^feed/author/([0-9]+)/?$','index.php?bd_author_feed=$matches[1]','top');
    add_filter('query_vars',function($v){$v[]='bd_desk_feed';$v[]='bd_author_feed';return $v;});
});
add_action('template_redirect',function(){
    if(get_query_var('bd_desk_feed')){
        header('Content-Type: application/rss+xml; charset=UTF-8');status_header(200);
        echo bd_rss_desk_feed((string)get_query_var('bd_desk_feed'));exit;
    }
    if(get_query_var('bd_author_feed')){
        header('Content-Type: application/rss+xml; charset=UTF-8');status_header(200);
        echo bd_rss_author_feed((int)get_query_var('bd_author_feed'));exit;
    }
});