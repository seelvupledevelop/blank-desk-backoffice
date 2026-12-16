<?php
/**
 * Plugin Name: Blank Desk SEO
 * Description: Canonical, hreflang, sitemaps, NewsArticle schema. One producer.
 * Version: 0.2.0
 * Requires at least: 6.5
 * Requires PHP: 8.2
 * Author: Eclectic Edition
 * Text Domain: blank-desk-seo
 */
declare(strict_types=1);
defined('ABSPATH')||exit;

require_once __DIR__.'/includes/core-fallback.php';
require_once __DIR__.'/includes/search.php';
require_once __DIR__.'/includes/structured.php';
require_once __DIR__.'/includes/feeds.php';
require_once __DIR__.'/includes/fulltext.php';
use EclecticEdition\BlankDesk\Sitemaps;

// One producer: remove core canonical/description so we do not emit duplicates.
remove_action('wp_head','rel_canonical');
add_action('wp_head',function(){
    if(!is_singular('bd_story')) return;
    $id=get_queried_object_id(); $url=bd_story_url($id);
    echo '<link rel="canonical" href="'.esc_url($url).'">'."\n";
    echo '<meta property="og:url" content="'.esc_url($url).'">'."\n";
    echo '<meta property="og:type" content="article">'."\n";
    echo '<meta property="og:site_name" content="'.esc_attr(get_bloginfo('name')).'">'."\n";
    echo '<meta property="og:title" content="'.esc_attr(get_the_title($id)).'">'."\n";
    $lead=(string)get_post_meta($id,'bd_lead',true);
    if($lead!=='') echo '<meta name="description" content="'.esc_attr($lead).'">'."\n";
    if($lead!=='') echo '<meta property="og:description" content="'.esc_attr($lead).'">'."\n";
    $image=(string)get_post_meta($id,'bd_social_image',true);
    if($image===''){ $thumb=get_the_post_thumbnail_url($id,'large'); if(is_string($thumb)) $image=$thumb; }
    if($image!=='') echo '<meta property="og:image" content="'.esc_url($image).'">'."\n";
    echo '<meta name="twitter:card" content="'.($image!==''?'summary_large_image':'summary').'">'."\n";
    echo '<meta name="twitter:title" content="'.esc_attr(get_the_title($id)).'">'."\n";
    if($lead!=='') echo '<meta name="twitter:description" content="'.esc_attr($lead).'">'."\n";
    if($image!=='') echo '<meta name="twitter:image" content="'.esc_url($image).'">'."\n";
    $paywall=(string)get_post_meta($id,'bd_paywall_status',true);
    $restricted=in_array($paywall,['paid','subscriber','subscribers','metered','paywall'],true);
    echo '<meta name="bd-paywall" content="'.($restricted?'restricted':'open').'">'."\n";
    // Reciprocal hreflang among published variants of the same story group.
    $group=(string)get_post_meta($id,'bd_story_group',true);
    if($group!==''){
        $alt=bd_story_translations($id,true);
        $alt=array_values(array_filter($alt,fn($t)=>get_post_status((int)($t['id']??0))==='publish'));
        foreach(array_slice($alt,0,20) as $t){ $lang=(string)($t['language']??''); if($lang==='') continue; echo '<link rel="alternate" hreflang="'.esc_attr($lang).'" href="'.esc_url((string)($t['url']??'')).'">'."\n"; }
        echo '<link rel="alternate" hreflang="x-default" href="'.esc_url($url).'">'."\n";
    }
    $schema=['@context'=>'https://schema.org','@type'=>'NewsArticle','headline'=>get_the_title($id),'url'=>$url,
        'datePublished'=>gmdate('c',strtotime(get_post_field('post_date_gmt',$id))?:time()),
        'dateModified'=>gmdate('c',strtotime(get_post_field('post_modified_gmt',$id))?:time()),
        'inLanguage'=>(string)get_post_meta($id,'bd_language',true),
        'articleSection'=>(string)get_post_meta($id,'bd_primary_section',true),
        'isAccessibleForFree'=>!$restricted];
    if($restricted) $schema['hasPart']=[['@type'=>'WebPageElement','isAccessibleForFree'=>false,'cssSelector'=>'.bd-paywall']];
    if($lead!=='') $schema['description']=$lead;
    if($image!=='') $schema['image']=$image;
    echo '<script type="application/ld+json">'.wp_json_encode($schema).'</script>'."\n";
},1);
add_filter('wp_robots',function($r){ if(is_singular('bd_story')&&get_post_status(get_queried_object_id())!=='publish'){ $r['noindex']=true; $r['nofollow']=true; } return $r; });

// Sitemaps: owned here. Drafts, redirects and noindex stay out.
add_filter('wp_sitemaps_post_types',function($t){ unset($t['post'],$t['page']); return $t; });
add_filter('wp_sitemaps_posts_query_args',function($a,$post_type){ if($post_type==='bd_story'){ $a['post_status']='publish'; $a['meta_query']=[['key'=>'bd_noindex','compare'=>'NOT EXISTS']]; } return $a; },10,2);
add_filter('wp_sitemaps_taxonomies',function($t){ return []; });

// News sitemap: 2 day window, max 1000 per file (Search Central rules, tested in tests/run.php).
add_action('init',function(){ add_rewrite_rule('^bd-news-sitemap\.xml$','index.php?bd_news_sitemap=1','top'); add_filter('query_vars',function($v){ $v[]='bd_news_sitemap'; return $v; }); });
add_action('template_redirect',function(){
    if(!get_query_var('bd_news_sitemap')) return;
    $cut=time()-Sitemaps::NEWS_WINDOW_DAYS*86400;
    $items=get_posts(['post_type'=>'bd_story','post_status'=>'publish','posts_per_page'=>Sitemaps::NEWS_MAX_PER_FILE,'date_query'=>[['after'=>gmdate('c',$cut),'inclusive'=>true]]]);
    header('Content-Type: application/xml; charset=UTF-8'); header('Cache-Control: public, max-age=300'); status_header(200);
    echo '<?xml version="1.0" encoding="UTF-8"?>'."\n".'<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:news="http://www.google.com/schemas/sitemap-news/0.9">';
    foreach($items as $p){ if(!Sitemaps::eligible(['status'=>$p->post_status==='publish'?'published':'draft','noindex'=>get_post_meta($p->ID,'bd_noindex',true)])) continue;
        echo '<url><loc>'.esc_url(bd_story_url($p->ID)).'</loc><news:news><news:publication><news:name>'.esc_html(get_bloginfo('name')).'</news:name><news:language>'.esc_html((string)get_post_meta($p->ID,'bd_language',true)).'</news:language></news:publication><news:publication_date>'.esc_html(gmdate('c',strtotime($p->post_date_gmt)?:time())).'</news:publication_date><news:title>'.esc_html(get_the_title($p->ID)).'</news:title></news:news></url>';
    }
    echo '</urlset>'; exit;
});

/** SEO settings with defaults. */
function bd_seo_settings(): array {
    $defaults=['canonical_base'=>'','hreflang_enabled'=>true,'sitemap_enabled'=>true,'noindex_drafts'=>true];
    $saved=get_option('bd_seo_settings',[]);
    if(!is_array($saved)) $saved=[];
    $out=$defaults;
    foreach($defaults as $k=>$v){
        if(!array_key_exists($k,$saved)) continue;
        $out[$k]=is_bool($v)?(bool)$saved[$k]:esc_url_raw((string)$saved[$k]);
    }
    return $out;
}
/** Save SEO settings from the given subset. */
function bd_seo_save_settings(array $in): array {
    $cur=bd_seo_settings();
    foreach(['canonical_base'=>false,'hreflang_enabled'=>true,'sitemap_enabled'=>true,'noindex_drafts'=>true] as $k=>$isBool){
        if(!array_key_exists($k,$in)) continue;
        $cur[$k]=$isBool?filter_var($in[$k],FILTER_VALIDATE_BOOLEAN):esc_url_raw((string)$in[$k]);
    }
    update_option('bd_seo_settings',$cur,false);
    return $cur;
}

// Hermes / MCP commands for SEO settings and redirects.
add_action('plugins_loaded', function (): void {
    if (!function_exists('bd_hermes_register_command')) return;
    bd_hermes_register_command('seo-settings-save', [
        'description' => 'Save SEO settings: canonical base URL, hreflang, sitemap and draft noindex flags.',
        'ability' => 'seo:write', 'kind' => 'write', 'maps_to' => 'seo',
        'schema' => ['type' => 'object', 'properties' => [
            'canonical_base' => ['type' => 'string'],
            'hreflang_enabled' => ['type' => 'boolean'],
            'sitemap_enabled' => ['type' => 'boolean'],
            'noindex_drafts' => ['type' => 'boolean'],
            'dry_run' => ['type' => 'boolean'],
        ]],
        'handler' => function (array $args, int $uid): array {
            $saved = bd_seo_save_settings($args);
            return ['ok' => true, 'settings' => $saved];
        },
    ]);
    bd_hermes_register_command('create-redirect', [
        'description' => 'Create or replace one old-path to new-path redirect and refresh the redirect map.',
        'ability' => 'redirects:write', 'kind' => 'write', 'maps_to' => 'redirects',
        'schema' => ['type' => 'object', 'required' => ['from_path', 'to_path'], 'properties' => [
            'from_path' => ['type' => 'string', 'description' => 'Old path without a leading slash.'],
            'to_path' => ['type' => 'string', 'description' => 'New path without a leading slash.'],
            'dry_run' => ['type' => 'boolean'],
        ]],
        'handler' => function (array $args, int $uid): array|WP_Error {
            if (!function_exists('bd_redirect_add')) return new WP_Error('bd_core_missing', 'Core redirect service is not active', ['status' => 501]);
            $out = bd_redirect_add((string)($args['from_path'] ?? ''), (string)($args['to_path'] ?? ''), $uid);
            if (isset($out['error'])) return new WP_Error('bd_redirect_' . $out['error'], (string)$out['error'], ['status' => 400]);
            return $out;
        },
    ]);
}, 20);
