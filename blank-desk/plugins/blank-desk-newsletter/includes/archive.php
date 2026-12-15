<?php
/** Public newsletter archive page. */
declare(strict_types=1);
defined('ABSPATH')||exit;

function bd_newsletter_archive(int $limit=50): array {
    global $wpdb;
    $rows=$wpdb->get_results($wpdb->prepare("SELECT id,subject,sent_at,status FROM {$wpdb->prefix}bd_nl_campaign WHERE status=%s ORDER BY sent_at DESC LIMIT %d",'sent',$limit),ARRAY_A)?:[];
    return $rows;
}

add_action('init',function(){
    add_rewrite_rule('^newsletter/archive/?$','index.php?bd_nl_archive=1','top');
    add_filter('query_vars',function($v){$v[]='bd_nl_archive';return $v;});
});
add_action('template_redirect',function(){
    if(!get_query_var('bd_nl_archive')) return;
    header('Content-Type: text/html; charset=UTF-8');status_header(200);
    echo '<h1>Newsletter archive</h1><ul>';
    foreach(bd_newsletter_archive() as $c){
        echo '<li>'.esc_html((string)$c['subject']).' <em>'.esc_html((string)$c['sent_at']).'</em></li>';
    }
    echo '</ul>';exit;
});