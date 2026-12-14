<?php
/**
 * Plugin Name: Blank Desk Core
 * Description: Registries, routes, story type, migrations. Theme-independent.
 * Version: 0.2.3
 * Requires at least: 6.5
 * Requires PHP: 8.2
 * Author: Eclectic Edition
 * Text Domain: blank-desk-core
 */
declare(strict_types=1);
defined('ABSPATH')||exit;

/**
 * The version of the whole suite: the package of 13 plugins, not one plugin. Move it with
 * scripts/version.sh. A desk stamps it in option bd_suite_version, so an install can prove what it runs.
 */
define('BD_SUITE_VERSION','0.1.0');

require_once __DIR__.'/src/BlankDesk.php';
require_once __DIR__.'/includes/migrate.php'; // version stamps, schema/option migrations
require_once __DIR__.'/includes/stats.php'; // BD-608: server-side view counts
require_once __DIR__.'/includes/newspaper.php'; // HERMES-001: newspaper layout storage
use EclecticEdition\BlankDesk\{Editions,Sections,Routes,Slug,Canonical,Redirects};
function bd_routes(): Routes { $home=(string)get_option('bd_home_url',''); if($home==='') $home=function_exists('home_url')?home_url('/'):'https://www.eclecticedition.com'; return new Routes(get_option('bd_editions',Editions::seed()), get_option('bd_sections',Sections::seed()), rtrim($home,'/')); }
function bd_seed(): array { // Idempotent Stage 1 seeds: Global, Rome, Brussels + dev desks. Rerun makes no duplicates.
 if(!get_option('bd_editions')) update_option('bd_editions',Editions::seed());
 if(!get_option('bd_sections')) update_option('bd_sections',Sections::seed());
 $made=[];
 $stories=[
  ['title'=>'Test Article','slug'=>'test-article','edition'=>'rome','language'=>'it','section'=>'economy','status'=>'publish','lead'=>'Lead text here.','blocks'=>[['type'=>'paragraph','text'=>'Paragraph one.'],['type'=>'paragraph','text'=>'Paragraph two.'],['type'=>'paragraph','text'=>'Secret paragraph.']]],
  ['title'=>'Brussels Morning','slug'=>'brussels-morning','edition'=>'brussels','language'=>'fr','section'=>'economy','status'=>'publish','lead'=>'Brussels lead.','blocks'=>[['type'=>'paragraph','text'=>'Brussels paragraph one.'],['type'=>'paragraph','text'=>'Brussels paragraph two.']]],
  ['title'=>'Global Politics Brief','slug'=>'global-politics-brief','edition'=>'global','language'=>'en','section'=>'global-politics','status'=>'publish','lead'=>'Global lead.','blocks'=>[['type'=>'paragraph','text'=>'Global paragraph one.'],['type'=>'paragraph','text'=>'Global paragraph two.']]],
  ['title'=>'Rome Private Draft','slug'=>'rome-private-draft','edition'=>'rome','language'=>'it','section'=>'economy','status'=>'draft','lead'=>'Private.','blocks'=>[['type'=>'paragraph','text'=>'Private text.']]],
 ];
 foreach($stories as $s){ $id=bd_find_story($s['slug']); if(!$id){ $id=wp_insert_post(['post_type'=>'bd_story','post_title'=>$s['title'],'post_name'=>$s['slug'],'post_status'=>$s['status'],'post_content'=>'']); $made[]=$id; }
  update_post_meta($id,'bd_edition',$s['edition']); update_post_meta($id,'bd_language',$s['language']); update_post_meta($id,'bd_primary_section',$s['section']); update_post_meta($id,'bd_lead',$s['lead']); update_post_meta($id,'bd_blocks',$s['blocks']); update_post_meta($id,'bd_story_group',$s['slug']); bd_record_route($id); }
 if(!get_option('bd_seeded_v1')) update_option('bd_seeded_v1',1);
 return ['made'=>$made,'editions'=>count(get_option('bd_editions',[])),'sections'=>count(get_option('bd_sections',[]))];
}
function bd_find_story(string $slug): int { global $wpdb; return (int)$wpdb->get_var($wpdb->prepare("SELECT ID FROM {$wpdb->posts} WHERE post_type='bd_story' AND post_name=%s AND post_status<>'trash' ORDER BY ID ASC LIMIT 1",$slug)); }
/**
 * Head links for a desk page (BD-606). One canonical URL and one hreflang link per language of the desk.
 * Built from bd_routes() so the URL a page claims is the URL the registry builds.
 */
function bd_landing_head(array $res): string {
    $r=bd_routes(); $canonical='';
    try { $canonical=$r->url((string)($res['edition']??'global'),isset($res['language'])?(string)$res['language']:null,isset($res['section'])?(string)$res['section']:null); } catch(\InvalidArgumentException $e){ $canonical=''; }
    $h='<meta charset="utf-8">';
    if($canonical!=='') $h.='<link rel="canonical" href="'.esc_url($canonical).'">';
    foreach($r->alternates($res) as $code=>$url) $h.='<link rel="alternate" hreflang="'.esc_attr((string)$code).'" href="'.esc_url($url).'">';
    return $h;
}
/** Page title for a desk page: desk label plus language label, from the registry (BD-606). */
function bd_landing_title(array $res): string {
    $r=bd_routes(); $code=(string)($res['edition']??'global'); $lang=(string)($res['language']??'');
    $title=$r->label($code,$lang);
    if($lang!=='') $title.=' '.$r->languageLabel($code,$lang);
    return $title;
}
function bd_landing_html(array $res): string { $q=['post_type'=>'bd_story','post_status'=>'publish','posts_per_page'=>20]; if(!empty($res['edition'])) $q['meta_query']=[['key'=>'bd_edition','value'=>$res['edition']]]; if(!empty($res['language'])) $q['meta_query']=[['key'=>'bd_edition','value'=>$res['edition']],['key'=>'bd_language','value'=>$res['language']]]; if(!empty($res['section'])) $q['meta_query']=[['key'=>'bd_edition','value'=>$res['edition']],['key'=>'bd_language','value'=>$res['language']],['key'=>'bd_primary_section','value'=>$res['section']]]; $items=get_posts($q); $h='<main class="bd-landing"><h1>'.esc_html(bd_landing_title($res)).(!empty($res['section'])?' '.esc_html((string)$res['section']):'').'</h1><ul>'; foreach($items as $p) $h.='<li><a href="'.esc_url(bd_story_url($p->ID)).'">'.esc_html($p->post_title).'</a></li>'; return $h.'</ul></main>'; }
register_activation_hook(__FILE__,function(){ global $wpdb; require_once ABSPATH.'wp-admin/includes/upgrade.php';
 $charset=$wpdb->get_charset_collate();
 $sql="CREATE TABLE {$wpdb->prefix}bd_story_meta (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 story_id BIGINT NOT NULL,
 meta_key VARCHAR(64) NOT NULL,
 meta_value LONGTEXT,
 PRIMARY KEY (id),
 UNIQUE KEY story_key (story_id,meta_key)
) $charset;"; dbDelta($sql);
 $sql="CREATE TABLE {$wpdb->prefix}bd_redirects (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 from_path VARCHAR(512) NOT NULL,
 to_path VARCHAR(512) NOT NULL,
 PRIMARY KEY (id),
 UNIQUE KEY from_path (from_path)
) $charset;"; dbDelta($sql);
 $sql="CREATE TABLE {$wpdb->prefix}bd_audit (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 actor BIGINT NOT NULL DEFAULT 0,
 target VARCHAR(128) NOT NULL,
 action VARCHAR(64) NOT NULL,
 outcome VARCHAR(32) NOT NULL,
 request_id VARCHAR(64) NOT NULL,
 created_at DATETIME NOT NULL,
 PRIMARY KEY (id),
 KEY target (target),
 KEY created_at (created_at)
) $charset;"; dbDelta($sql);
 if(!get_option('bd_editions')) update_option('bd_editions', Editions::seed());
 if(!get_option('bd_sections')) update_option('bd_sections', Sections::seed());
 if(!get_option('bd_schema_version')) update_option('bd_schema_version',1);
 register_post_type('bd_story',[]); flush_rewrite_rules();
});
add_action('init',function(){
 register_post_type('bd_story',['label'=>'Desk Stories','public'=>true,'show_in_rest'=>false,'supports'=>['title','editor','revisions','thumbnail'],'capability_type'=>'post','map_meta_cap'=>true,'hierarchical'=>false]);
 add_rewrite_rule('^([^/]+)/([^/]+)/([^/]+)/([^/]+)$','index.php?bd_edition=$matches[1]&bd_language=$matches[2]&bd_section=$matches[3]&bd_slug=$matches[4]','top');
 add_rewrite_rule('^([^/]+)/([^/]+)/([^/]+)/?$','index.php?bd_edition=$matches[1]&bd_language=$matches[2]&bd_section=$matches[3]','top');
 add_filter('query_vars',function($v){ return array_merge($v,['bd_edition','bd_language','bd_section','bd_slug']); });
});
add_action('template_redirect',function(){ // inbound resolution via same registry; 404 without draft leak
 $req=trim($GLOBALS['wp']->request,'/');
 // Endpoints owned by other plugins resolve their own request; do not 404 them here.
 if(get_query_var('bd_news_sitemap')||get_query_var('bd_podcast')||get_query_var('sitemap')||preg_match('#^(bd-news-sitemap\.xml|wp-sitemap.*\.xml|feed/podcast/?)$#',$req)) return;
 $res=bd_routes()->resolve('/'.$req.'/');
 if($res['type']==='redirect'){ wp_safe_redirect($res['to'],301); exit; }
 // bd_redirects table: old route -> new canonical (301)
 global $wpdb; $req=trim($GLOBALS['wp']->request,'/'); $red=$wpdb->get_var($wpdb->prepare("SELECT to_path FROM {$wpdb->prefix}bd_redirects WHERE from_path=%s OR from_path=%s",$req,'/'.$req)); if($red){ wp_safe_redirect(home_url('/'.trim((string)$red,'/')),301); exit; }
 if($res['type']==='directory'){ status_header(200); nocache_headers(); $h='<main class="bd-directory"><h1>Editions</h1><ul>'; foreach(get_option('bd_editions',Editions::seed()) as $e) $h.='<li><a href="'.esc_url(bd_routes()->url($e['code'])).'">'.esc_html($e['segment']).'</a></li>'; $h.='</ul></main>'; echo '<!doctype html><html><head><meta charset="utf-8"><title>Editions</title></head><body>'.$h.'</body></html>'; exit; }
 if(in_array($res['type'],['edition','edition-language','section'],true)){ status_header(200); nocache_headers(); echo '<!doctype html><html><head>'.bd_landing_head($res).'<title>'.esc_html(bd_landing_title($res)).'</title></head><body>'.bd_landing_html($res).'</body></html>'; exit; }
 if($res['type']==='article'){ $found=get_posts(['post_type'=>'bd_story','name'=>$res['slug'],'post_status'=>'publish','numberposts'=>20]); $found=array_values(array_filter($found,function($p)use($res){ return get_post_meta($p->ID,'bd_edition',true)===$res['edition']&&get_post_meta($p->ID,'bd_language',true)===$res['language']&&get_post_meta($p->ID,'bd_primary_section',true)===$res['section']; })); if(!$found){ global $wp_query; $wp_query->set_404(); status_header(404); nocache_headers(); include get_query_template('404'); exit; } global $post,$wp_query; $post=$found[0]; $wp_query->posts=[$post]; $wp_query->post_count=1; $wp_query->is_single=true; setup_postdata($post); $wp_query->is_singular=true; $wp_query->is_single=true; $wp_query->is_page=false; $wp_query->is_home=false; $wp_query->is_archive=false; $wp_query->is_404=false; $wp_query->post=$post; $wp_query->queried_object=$post; $wp_query->queried_object_id=$post->ID; status_header(200); include get_single_template(); exit; }
 if($res['type']==='404'){ global $wp_query; $wp_query->set_404(); status_header(404); nocache_headers(); include get_query_template('404'); exit; }
});
function bd_story_url(int $id): string { if(!$id || !get_post($id)) return home_url('/'); $e=get_post_meta($id,'bd_edition',true); $l=get_post_meta($id,'bd_language',true); $s=get_post_meta($id,'bd_primary_section',true); if(!$e) return get_permalink($id); return bd_routes()->url($e,$l?:null,$s?:null,get_post_field('post_name',$id)); }
function bd_record_route(int $id): void { global $wpdb; $e=get_post_meta($id,'bd_edition',true); if(!$e) return; $path=wp_parse_url(bd_story_url($id),PHP_URL_PATH); if(!$path) return; $new=trim($path,'/'); $old=(string)get_post_meta($id,'bd_old_route',true);
 if($old!=='' && $old!==$new) $wpdb->replace("{$wpdb->prefix}bd_redirects",['from_path'=>$old,'to_path'=>$new]);
 update_post_meta($id,'bd_old_route',$new); }
add_filter('update_post_metadata',function($check,$object_id,$meta_key,$meta_value){ if(get_post_type($object_id)!=='bd_story') return $check; if(!in_array($meta_key,['bd_primary_section','bd_language','bd_edition'],true)) return $check; if(get_post_meta($object_id,'bd_old_route',true)===''){ $e=get_post_meta($object_id,'bd_edition',true); if($e){ $path=wp_parse_url(bd_story_url($object_id),PHP_URL_PATH); if($path) update_post_meta($object_id,'bd_old_route',trim($path,'/')); } } return $check; },10,4);
add_action('updated_post_meta',function($meta_id,$object_id,$meta_key){ if(get_post_type($object_id)!=='bd_story') return; if(in_array($meta_key,['bd_primary_section','bd_language'],true)) bd_record_route($object_id); },10,3);
function bd_story_slug(int $id): string { global $wpdb; return (string)$wpdb->get_var($wpdb->prepare("SELECT post_name FROM {$wpdb->posts} WHERE ID=%d",$id)); }
function bd_canonical_conflict(int $id): bool { global $wpdb;
 // Direct SQL: no object-cache staleness during save_post. Same canonical route = conflict.
 $n=(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->posts} p
  JOIN {$wpdb->postmeta} e ON e.post_id=p.ID AND e.meta_key='bd_edition'
  JOIN {$wpdb->postmeta} l ON l.post_id=p.ID AND l.meta_key='bd_language'
  JOIN {$wpdb->postmeta} s ON s.post_id=p.ID AND s.meta_key='bd_primary_section'
  WHERE p.post_type='bd_story' AND p.post_status='publish' AND p.ID<>%d AND p.post_name=%s
   AND e.meta_value=%s AND l.meta_value=%s AND s.meta_value=%s",
  $id,bd_story_slug($id),get_post_meta($id,'bd_edition',true),get_post_meta($id,'bd_language',true),get_post_meta($id,'bd_primary_section',true)));
 return $n>0; }
add_action('save_post_bd_story',function($id,$post){ static $busy=false; if($busy||wp_is_post_autosave($id)||wp_is_post_revision($id))return;
 bd_record_route($id);
 if($post->post_status==='publish'&&bd_canonical_conflict($id)){ $busy=true; wp_update_post(['ID'=>$id,'post_status'=>'draft']); $busy=false; bd_audit(0,"story:$id",'canonical_conflict','denied'); } },10,2);
add_filter('redirect_canonical',function($r,$u){ return false; },10,2); // keep article no-trailing-slash convention
add_filter('post_link',function($u,$id){ return get_post_type($id)==='bd_story'?bd_story_url($id):$u; },10,2);
add_action('admin_menu',function(){ add_menu_page('Blank Desk','Blank Desk','manage_options','bd','bd_admin_page','dashicons-admin-site',26); });
function bd_admin_page(){ echo '<div class="wrap"><h1>Blank Desk</h1><p>Editions, sections and health are managed by the core registries. See docs/ in the package. Mutations go through the REST application service, not direct post edits.</p><p>Schema version: '.esc_html(get_option('bd_schema_version','?')).'</p></div>'; }

add_action('plugins_loaded', function () {
    if (get_option('bd_core_audit_index_v1')) return;
    global $wpdb;
    require_once ABSPATH . 'wp-admin/includes/upgrade.php';
    $charset = $wpdb->get_charset_collate();
    $sql = "CREATE TABLE {$wpdb->prefix}bd_audit (
     id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
     actor BIGINT NOT NULL DEFAULT 0,
     target VARCHAR(128) NOT NULL,
     action VARCHAR(64) NOT NULL,
     outcome VARCHAR(32) NOT NULL,
     request_id VARCHAR(64) NOT NULL,
     created_at DATETIME NOT NULL,
     PRIMARY KEY (id),
     KEY target (target),
     KEY created_at (created_at)
    ) $charset;";
    dbDelta($sql);
    update_option('bd_core_audit_index_v1', 1, false);
}, 20);

// Front page editor (BD-502). Plugins own rendering; no theme rule.
function bd_front_page_ids(): array {
    $v = get_option('bd_front_page', []);
    return is_array($v) ? array_values(array_filter(array_map('intval', $v))) : [];
}
function bd_front_page_set(array $ids): void {
    update_option('bd_front_page', array_values(array_unique(array_filter(array_map('intval', $ids)))), false);
}
add_action('admin_menu', function () {
    add_submenu_page('bd', 'Front page', 'Front page', 'manage_options', 'bd-front-page', 'bd_front_page_admin');
});
function bd_front_page_admin(): void {
    if (isset($_POST['bd_fp_save'])) {
        check_admin_referer('bd_fp_save');
        $ids = isset($_POST['ids']) ? array_map('intval', (array) $_POST['ids']) : [];
        bd_front_page_set($ids);
        echo '<div class="notice notice-success"><p>Saved.</p></div>';
    }
    $current = bd_front_page_ids();
    $stories = get_posts(['post_type' => 'bd_story', 'post_status' => 'publish', 'posts_per_page' => 100, 'orderby' => 'title', 'order' => 'ASC']);
    echo '<div class="wrap"><h1>Front page</h1><form method="post">';
    wp_nonce_field('bd_fp_save');
    echo '<input type="hidden" name="bd_fp_save" value="1">';
    echo '<table class="widefat striped"><thead><tr><th>Pick</th><th>Title</th><th>ID</th></tr></thead><tbody>';
    foreach ($stories as $s) {
        $checked = in_array((int) $s->ID, $current, true) ? ' checked' : '';
        echo '<tr><td><input type="checkbox" name="ids[]" value="' . esc_attr((string) $s->ID) . '"' . $checked . '></td><td>' . esc_html($s->post_title) . '</td><td>' . esc_html((string) $s->ID) . '</td></tr>';
    }
    echo '</tbody></table><p><button class="button button-primary">Save front page</button></p></form>';
    echo '<p>Selected IDs: ' . esc_html(implode(', ', $current)) . '</p></div>';
}
