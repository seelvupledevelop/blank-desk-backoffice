<?php
/** SEO structured data: JSON-LD, hreflang, canonical, sitemap. */
declare(strict_types=1);
defined('ABSPATH')||exit;

function bd_seo_canonical_url(int $postId=0): string {
    if($postId<=0) $postId=get_queried_object_id();
    if($postId>0) return get_permalink($postId);
    return home_url(add_query_arg([]));
}

function bd_seo_hreflang_tags(int $postId=0): array {
    if($postId<=0) $postId=get_queried_object_id();
    $out=[];
    $langs=['en'=>'en','es'=>'es','fr'=>'fr','de'=>'de'];
    foreach($langs as $code=>$hreflang){
        $out[]=['hreflang'=>$hreflang,'href'=>add_query_arg('lang',$code,get_permalink($postId))];
    }
    $out[]=['hreflang'=>'x-default','href'=>get_permalink($postId)];
    return $out;
}

function bd_seo_jsonld_story(int $postId): array {
    $title=get_the_title($postId);
    $lead=(string)get_post_meta($postId,'bd_lead',true);
    $url=get_permalink($postId);
    $date=(string)get_post_field('post_date_gmt',$postId);
    $mod=(string)get_post_field('post_modified_gmt',$postId);
    $author=(string)get_post_meta($postId,'bd_assigned_writer',true);
    return [
        '@context'=>'https://schema.org',
        '@type'=>'NewsArticle',
        'headline'=>$title,
        'description'=>$lead,
        'url'=>$url,
        'datePublished'=>$date,
        'dateModified'=>$mod,
        'author'=>$author!==''?['@type'=>'Person','name'=>$author]:null,
        'publisher'=>['@type'=>'Organization','name'=>get_bloginfo('name')],
        'isAccessibleForFree'=>true,
    ];
}

function bd_seo_jsonld_output(int $postId): string {
    $data=bd_seo_jsonld_story($postId);
    return '<script type="application/ld+json">'.wp_json_encode($data,JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE).'</script>';
}

// Tag emission owned by blank-desk-seo main file; helpers here only.

// Sitemap endpoint.
add_action('init',function(){
    add_rewrite_rule('^sitemap\.xml$','index.php?bd_sitemap=1','top');
    add_filter('query_vars',function($v){$v[]='bd_sitemap';return $v;});
});
add_action('template_redirect',function(){
    if(!get_query_var('bd_sitemap')) return;
    header('Content-Type: application/xml; charset=UTF-8');status_header(200);
    $q=new WP_Query(['post_type'=>'bd_story','post_status'=>'publish','posts_per_page'=>1000,'fields'=>'ids']);
    echo '<?xml version="1.0" encoding="UTF-8"?>'."\n".'<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'."\n";
    foreach($q->posts as $id){
        echo '<url><loc>'.esc_url(get_permalink($id)).'</loc><lastmod>'.get_post_modified_time('c',true,$id).'</lastmod></url>'."\n";
    }
    echo '</urlset>';
    exit;
});