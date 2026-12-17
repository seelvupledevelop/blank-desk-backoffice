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
 * The version of the whole suite: the package of 24 plugins, not one plugin. Move it with
 * scripts/version.sh. A desk stamps it in option bd_suite_version, so an install can prove what it runs.
 */
define('BD_SUITE_VERSION','0.4.0');

require_once __DIR__.'/src/BlankDesk.php';
require_once __DIR__.'/includes/migrate.php'; // version stamps, schema/option migrations
require_once __DIR__.'/includes/stats.php'; // BD-608: server-side view counts
require_once __DIR__.'/includes/story-image.php'; // Story Picture Rule: one bound picture per story group
require_once __DIR__.'/includes/newspaper.php'; // HERMES-001: newspaper layout storage
require_once __DIR__.'/includes/admin-ui.php'; // UI phase 1: shared shell, grouped menu, dashboard
require_once __DIR__.'/includes/i18n.php'; // FU-018: translated UI labels
require_once __DIR__.'/includes/a11y.php'; // FU-042: accessibility helpers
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
/** All allowed languages across the desk registry: code => label. */
function bd_allowed_languages(): array {
    $out=[];
    foreach((array)get_option('bd_editions',Editions::seed()) as $e){
        foreach((array)($e['languages']??[]) as $code=>$l){
            if(!isset($out[$code])) $out[(string)$code]=(string)($l['segment']??$code);
        }
    }
    ksort($out);
    return $out;
}
/** Country/city directory built from the desk registry. No extra table. */
function bd_directory(): array {
    $eds=(array)get_option('bd_editions',Editions::seed());
    $countries=[]; $desks=[]; $global=null;
    foreach($eds as $e){
        $code=(string)($e['code']??''); if($code==='') continue;
        $langs=array_keys((array)($e['languages']??[]));
        if($code==='global'){
            $global=['code'=>'global','segment'=>(string)($e['segment']??'Global'),'languages'=>$langs];
            continue;
        }
        $country=trim((string)($e['country']??'')); if($country==='') $country='Other';
        $city=trim((string)($e['city']??'')); if($city==='') $city=(string)($e['segment']??$code);
        $countries[$country][$city][]=$code;
        $desks[]=['code'=>$code,'segment'=>(string)($e['segment']??$code),'country'=>$country,'city'=>$city,'languages'=>$langs,'primary_language'=>(string)($e['primary_language']??'')];
    }
    ksort($countries);
    foreach($countries as &$cities) ksort($cities);
    unset($cities);
    usort($desks,fn($a,$b)=>[$a['country'],$a['city']]<=>[$b['country'],$b['city']]);
    return ['global'=>$global,'countries'=>$countries,'desks'=>$desks,'roster_count'=>Editions::local_count(),'desk_count'=>count($desks),'languages'=>bd_allowed_languages(),'sections'=>(array)get_option('bd_sections',Sections::seed())];
}
/** Directory screen under Blank Desk. */
add_action('admin_menu',function(): void {
    if(function_exists('add_submenu_page') && function_exists('bd_admin_page')){
        add_submenu_page('bd','Directory','Directory','edit_posts','bd-directory','bd_directory_admin_page');
    }
},20);
function bd_directory_admin_page(): void {
    if(!current_user_can('edit_posts')) wp_die(esc_html('Not allowed.'));
    $d=bd_directory();
    echo '<div class="wrap"><h1>'.esc_html('Desk Directory').'</h1>';
    echo '<p>'.esc_html('Global desk: ').esc_html((string)($d['global']['segment']??'Global')).' ('.esc_html(implode(', ', (array)($d['global']['languages']??[]))).')</p>';
    echo '<p>'.esc_html('Local desks: ').(int)$d['desk_count'].' · '.esc_html('36-city production roster: ').(int)$d['roster_count'].'</p>';
    echo '<h2>'.esc_html('Countries and cities').'</h2><table class="widefat striped"><thead><tr><th>Country</th><th>City</th><th>Desk</th><th>Languages</th></tr></thead><tbody>';
    foreach($d['countries'] as $country=>$cities){
        foreach($cities as $city=>$codes){
            $langs=[];
            foreach($d['desks'] as $row) if(in_array($row['code'],$codes,true)) $langs[]=$row['code'].': '.implode(', ',$row['languages']);
            echo '<tr><td>'.esc_html((string)$country).'</td><td>'.esc_html((string)$city).'</td><td>'.esc_html(implode(', ',$codes)).'</td><td>'.esc_html(implode(' | ',$langs)).'</td></tr>';
        }
    }
    echo '</tbody></table>';
    echo '<h2>'.esc_html('Allowed languages').'</h2><p>'.esc_html(implode(', ', array_map(fn($c,$l)=>$c.' ('.$l.')', array_keys($d['languages']), $d['languages']))).'</p>';
    echo '<h2>'.esc_html('Sections').'</h2><p>'.esc_html(implode(', ', array_map(fn($s)=>$s['code'], $d['sections']))).'</p></div>';
}
add_action('rest_api_init',function(): void {
    register_rest_route('blank-desk/v1','/directory',['methods'=>'GET','callback'=>fn()=>bd_directory(),'permission_callback'=>'__return_true']);
});
/** Local desks where a story may appear without a copy. Its URL stays on its own desk. */
function bd_story_local_desks(int $id): array {
    $v=get_post_meta($id,'bd_local_desks',true);
    if(is_string($v)){ $d=json_decode($v,true); $v=is_array($d)?$d:[]; }
    $v=is_array($v)?$v:[];
    $codes=[]; foreach((array)get_option('bd_editions',Editions::seed()) as $e) $codes[(string)($e['code']??'')]=true;
    $out=[]; foreach($v as $x){ $c=sanitize_key((string)$x); if($c!=='' && isset($codes[$c]) && !in_array($c,$out,true)) $out[]=$c; }
    return $out;
}
function bd_story_set_local_desks(int $id,array $desks): array {
    if(get_post_type($id)!=='bd_story') return ['error'=>'not_story'];
    $codes=[]; foreach((array)get_option('bd_editions',Editions::seed()) as $e) $codes[(string)($e['code']??'')]=true;
    $clean=[]; foreach($desks as $x){ $c=sanitize_key((string)$x); if($c!=='' && isset($codes[$c]) && !in_array($c,$clean,true)) $clean[]=$c; }
    if($clean===[]) delete_post_meta($id,'bd_local_desks'); else update_post_meta($id,'bd_local_desks',$clean);
    if(function_exists('bd_audit')) bd_audit(0,"story:$id",'local_desks:'.implode(',',$clean),'ok');
    return ['local_desks'=>$clean];
}
/** Request cache for story-group translations: group => published story ids. */
function bd_story_translation_cache(?array $set=null): array {
    $cache=is_array($GLOBALS['bd_story_translation_cache']??null)?$GLOBALS['bd_story_translation_cache']:[];
    if($set!==null){ $GLOBALS['bd_story_translation_cache']=$set; $cache=$set; }
    return $cache;
}
/** Load the published translations for a list of story ids with one query, not one query per story. */
function bd_story_preload_translations(array $ids): void {
    $ids=array_values(array_unique(array_filter(array_map('intval',$ids),fn($i)=>$i>0)));
    if(!$ids) return;
    $cache=bd_story_translation_cache(); $groups=[]; $more=[];
    foreach($ids as $id){
        $g=(string)get_post_meta($id,'bd_story_group',true);
        if($g==='') continue;
        if(isset($cache[$g])){ foreach($cache[$g] as $sid) $more[]=(int)$sid; }
        else $groups[$g]=true;
    }
    if($groups){
        global $wpdb;
        $ph=implode(',',array_fill(0,count($groups),'%s'));
        $rows=$wpdb->get_results($wpdb->prepare("SELECT p.ID, pm.meta_value AS grp FROM {$wpdb->posts} p INNER JOIN {$wpdb->postmeta} pm ON pm.post_id=p.ID AND pm.meta_key='bd_story_group' WHERE p.post_type='bd_story' AND p.post_status='publish' AND pm.meta_value IN ($ph)",...array_keys($groups)),ARRAY_A)?:[];
        foreach(array_keys($groups) as $g) $cache[(string)$g]=[];
        foreach($rows as $r){
            $g=(string)$r['grp']; $sid=(int)$r['ID'];
            if(!isset($cache[$g])) $cache[$g]=[];
            if(!in_array($sid,$cache[$g],true)) $cache[$g][]=$sid;
            $more[]=$sid;
        }
        bd_story_translation_cache($cache);
    }
    if($more) _prime_post_caches(array_values(array_unique($more)),true,true);
}
/** Prime posts and post meta for a page of story ids in two queries, plus one translation query. */
function bd_story_prime_rows(array $ids): void {
    $ids=array_values(array_unique(array_filter(array_map('intval',$ids),fn($i)=>$i>0)));
    if(!$ids) return;
    _prime_post_caches($ids,true,true);
    bd_story_preload_translations($ids);
}
/** Published translations of a story (same bd_story_group), each with its own language URL. */
function bd_story_translations(int $id,bool $group_order=false): array {
    if(get_post_type($id)!=='bd_story') return [];
    $group=(string)get_post_meta($id,'bd_story_group',true);
    $ids=[$id];
    if($group!==''){
        $cache=bd_story_translation_cache();
        if(!isset($cache[$group])){
            $q=get_posts(['post_type'=>'bd_story','post_status'=>'publish','posts_per_page'=>50,'meta_query'=>[['key'=>'bd_story_group','value'=>$group]],'fields'=>'ids']);
            $cache[$group]=array_values(array_unique(array_map('intval',(array)$q)));
            bd_story_translation_cache($cache);
            _prime_post_caches(array_values(array_unique(array_merge($ids,$cache[$group]))),false,true);
        }
        if($group_order&&in_array($id,$cache[$group],true)) $ids=$cache[$group];
        else $ids=array_values(array_unique(array_merge($ids,$cache[$group])));
    }
    $out=[];
    foreach($ids as $sid){
        if(get_post_type($sid)!=='bd_story') continue;
        $out[]=['id'=>(int)$sid,'edition'=>(string)get_post_meta($sid,'bd_edition',true),'language'=>(string)get_post_meta($sid,'bd_language',true),'title'=>get_the_title($sid),'url'=>bd_story_url((int)$sid)];
    }
    return $out;
}
function bd_story_link_translation(int $id,int $sourceId): array {
    if(get_post_type($id)!=='bd_story'||get_post_type($sourceId)!=='bd_story'||$id===$sourceId) return ['error'=>'bad_story'];
    $group=(string)get_post_meta($sourceId,'bd_story_group',true);
    if($group===''){ $group=(string)(get_post_field('post_name',$sourceId)?:('story-'.$sourceId)); update_post_meta($sourceId,'bd_story_group',$group); }
    update_post_meta($id,'bd_story_group',$group);
    if(function_exists('bd_audit')) bd_audit(0,"story:$id",'translation_of:'.$sourceId,'ok');
    return ['group'=>$group,'translations'=>bd_story_translations($sourceId)];
}
/** Story ids for a desk landing page: its own stories plus Global stories assigned to the desk. */
function bd_landing_story_ids(array $res): array {
    $edition=(string)($res['edition']??'global'); $language=(string)($res['language']??''); $section=(string)($res['section']??'');
    $args=['post_type'=>'bd_story','post_status'=>'publish','posts_per_page'=>50,'orderby'=>'date','order'=>'DESC','fields'=>'ids'];
    $mq=[['key'=>'bd_edition','value'=>$edition]];
    if($language!=='') $mq[]=['key'=>'bd_language','value'=>$language];
    if($section!=='') $mq[]=['key'=>'bd_primary_section','value'=>$section];
    $args['meta_query']=$mq;
    $ids=array_map('intval',(array)get_posts($args));
    if($edition!=='global'){
        $gq=['post_type'=>'bd_story','post_status'=>'publish','posts_per_page'=>50,'orderby'=>'date','order'=>'DESC','fields'=>'ids',
            'meta_query'=>[['key'=>'bd_edition','value'=>'global'],['key'=>'bd_local_desks','value'=>'"'.$edition.'"','compare'=>'LIKE']]];
        if($section!=='') $gq['meta_query'][]=['key'=>'bd_primary_section','value'=>$section];
        foreach(array_map('intval',(array)get_posts($gq)) as $gid) if(!in_array($gid,$ids,true)) $ids[]=$gid;
    }
    return array_values(array_unique(array_filter($ids)));
}
function bd_landing_html(array $res): string {
    $ids=bd_landing_story_ids($res);
    if($ids&&function_exists('bd_story_prime_rows')) bd_story_prime_rows($ids);
    $h='<main class="bd-landing"><h1>'.esc_html(bd_landing_title($res)).(!empty($res['section'])?' '.esc_html((string)$res['section']):'').'</h1><ul>';
    foreach($ids as $sid){ $p=get_post($sid); if(!$p) continue; $h.='<li><a href="'.esc_url(bd_story_url($sid)).'">'.esc_html($p->post_title).'</a></li>'; }
    return $h.'</ul></main>';
}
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
const BD_REDIRECT_MAP_OPTION='bd_redirects_map_v1';
function bd_redirect_map_encode(array $map): string {
    $raw=serialize($map);
    if(function_exists('gzcompress')){ $gz=gzcompress($raw,6); if(is_string($gz)) return 'gz:'.base64_encode($gz); }
    return 'raw:'.base64_encode($raw);
}
function bd_redirect_map_decode($cached): ?array {
    if(is_array($cached)) return $cached;
    if(!is_string($cached)||$cached==='') return null;
    if(str_starts_with($cached,'gz:')){ $raw=@gzuncompress(base64_decode(substr($cached,3),true)); if($raw===false) return null; }
    elseif(str_starts_with($cached,'raw:')){ $raw=base64_decode(substr($cached,4),true); if($raw===false) return null; }
    else return null;
    $map=@unserialize($raw,['allowed_classes'=>false]);
    return is_array($map)?$map:null;
}
/** Cached redirect map: old path => canonical path, compressed in an autoloaded option. */
function bd_redirect_map(bool $fresh=false): array {
    if(!$fresh){
        $memo=$GLOBALS['bd_redirect_map_memo']??null;
        if(is_array($memo)) return $memo;
        $cached=bd_redirect_map_decode(get_option(BD_REDIRECT_MAP_OPTION,null));
        if(is_array($cached)){ $GLOBALS['bd_redirect_map_memo']=$cached; return $cached; }
    }
    global $wpdb;
    $rows=$wpdb->get_results("SELECT from_path,to_path FROM {$wpdb->prefix}bd_redirects",ARRAY_A)?:[];
    $map=[];
    foreach($rows as $r){
        $from=(string)($r['from_path']??'');
        if($from==='') continue;
        $map[$from]=(string)($r['to_path']??'');
    }
    $GLOBALS['bd_redirect_map_memo']=$map;
    update_option(BD_REDIRECT_MAP_OPTION,bd_redirect_map_encode($map),true);
    return $map;
}
function bd_redirect_invalidate(): void {
    unset($GLOBALS['bd_redirect_map_memo']);
    delete_option(BD_REDIRECT_MAP_OPTION);
}
/** Add or replace one old-path to new-path redirect. Returns the saved pair or an error code. */
function bd_redirect_add(string $from,string $to,int $uid=0): array {
    $from=trim(sanitize_text_field($from),'/');
    $to=trim(sanitize_text_field($to),'/');
    if($from===''||$to===''||strlen($from)>191||strlen($to)>191) return ['error'=>'bad_redirect'];
    if($from===$to) return ['error'=>'same_path'];
    global $wpdb;
    $table=$wpdb->prefix.'bd_redirects';
    if((string)$wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s',$table))!==$table) return ['error'=>'no_table'];
    $ok=$wpdb->replace($table,['from_path'=>$from,'to_path'=>$to]);
    if($ok===false) return ['error'=>'write_failed'];
    bd_redirect_invalidate();
    return ['ok'=>true,'from'=>$from,'to'=>$to];
}
/** Look up one old path in the cached map (zero SQL when the map is warm). */
function bd_redirect_map_target(string $req): ?string {
    $req=trim($req,'/');
    $map=bd_redirect_map();
    foreach([$req,'/'.$req] as $key){
        if(isset($map[$key])&&$map[$key]!=='') return (string)$map[$key];
    }
    return null;
}
/** Direct table lookup for article misses and 404s, so a stale map never hides a redirect. */
function bd_redirect_db_target(string $req): ?string {
    global $wpdb;
    $req=trim($req,'/');
    $red=$wpdb->get_var($wpdb->prepare("SELECT to_path FROM {$wpdb->prefix}bd_redirects WHERE from_path=%s OR from_path=%s",$req,'/'.$req));
    return $red!==null&&(string)$red!==''?(string)$red:null;
}
function bd_redirect_for_path(string $req,bool $fallback=false): ?string {
    $red=bd_redirect_map_target($req);
    if($red!==null) return $red;
    return $fallback?bd_redirect_db_target($req):null;
}
add_action('template_redirect',function(){ // inbound resolution via same registry; 404 without draft leak
 $req=trim($GLOBALS['wp']->request,'/');
 // Endpoints owned by other plugins resolve their own request; do not 404 them here.
 if(get_query_var('bd_news_sitemap')||get_query_var('bd_podcast')||get_query_var('sitemap')||preg_match('#^(bd-news-sitemap\.xml|wp-sitemap.*\.xml|feed/podcast/?)$#',$req)) return;
 $res=bd_routes()->resolve('/'.$req.'/');
 if($res['type']==='redirect'){ wp_safe_redirect($res['to'],301); exit; }
 // bd_redirects table: old story routes resolve as article or 404; read the cached map only there.
 if(in_array($res['type'],['article','404'],true)){
     $red=bd_redirect_for_path($req);
     if($red!==null){ wp_safe_redirect(home_url('/'.trim((string)$red,'/')),301); exit; }
 }
 if($res['type']==='directory'){ status_header(200); nocache_headers(); $h='<main class="bd-directory"><h1>Editions</h1><ul>'; foreach(get_option('bd_editions',Editions::seed()) as $e) $h.='<li><a href="'.esc_url(bd_routes()->url($e['code'])).'">'.esc_html($e['segment']).'</a></li>'; $h.='</ul></main>'; echo '<!doctype html><html><head><meta charset="utf-8"><title>Editions</title></head><body>'.$h.'</body></html>'; exit; }
 if(in_array($res['type'],['edition','edition-language','section'],true)){ status_header(200); nocache_headers(); echo '<!doctype html><html><head>'.bd_landing_head($res).'<title>'.esc_html(bd_landing_title($res)).'</title></head><body>'.bd_landing_html($res).'</body></html>'; exit; }
 if($res['type']==='article'){ $found=get_posts(['post_type'=>'bd_story','name'=>$res['slug'],'post_status'=>'publish','numberposts'=>20]); $found=array_values(array_filter($found,function($p)use($res){ return get_post_meta($p->ID,'bd_edition',true)===$res['edition']&&get_post_meta($p->ID,'bd_language',true)===$res['language']&&get_post_meta($p->ID,'bd_primary_section',true)===$res['section']; })); if(!$found){ $red=bd_redirect_db_target($req); if($red!==null){ wp_safe_redirect(home_url('/'.trim((string)$red,'/')),301); exit; } global $wp_query; $wp_query->set_404(); status_header(404); nocache_headers(); include get_query_template('404'); exit; } global $post,$wp_query; $post=$found[0]; $wp_query->posts=[$post]; $wp_query->post_count=1; $wp_query->is_single=true; setup_postdata($post); $wp_query->is_singular=true; $wp_query->is_single=true; $wp_query->is_page=false; $wp_query->is_home=false; $wp_query->is_archive=false; $wp_query->is_404=false; $wp_query->post=$post; $wp_query->queried_object=$post; $wp_query->queried_object_id=$post->ID; status_header(200); include get_single_template(); exit; }
 if($res['type']==='404'){ $red=bd_redirect_db_target($req); if($red!==null){ wp_safe_redirect(home_url('/'.trim((string)$red,'/')),301); exit; } global $wp_query; $wp_query->set_404(); status_header(404); nocache_headers(); include get_query_template('404'); exit; }
});
function bd_story_url(int $id): string { if(!$id || !get_post($id)) return home_url('/'); $e=get_post_meta($id,'bd_edition',true); $l=get_post_meta($id,'bd_language',true); $s=get_post_meta($id,'bd_primary_section',true); if(!$e) return get_permalink($id); return bd_routes()->url($e,$l?:null,$s?:null,get_post_field('post_name',$id)); }
function bd_record_route(int $id): void { global $wpdb; $e=get_post_meta($id,'bd_edition',true); if(!$e) return; $path=wp_parse_url(bd_story_url($id),PHP_URL_PATH); if(!$path) return; $new=trim($path,'/'); $old=(string)get_post_meta($id,'bd_old_route',true);
 if($old!=='' && $old!==$new){ $wpdb->replace("{$wpdb->prefix}bd_redirects",['from_path'=>$old,'to_path'=>$new]); if(function_exists('bd_redirect_invalidate')) bd_redirect_invalidate(); }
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
// Priority 1: register the parent menu before sibling plugins add submenus under 'bd' (BD-620).
add_action('admin_menu',function(){ add_menu_page('Blank Desk','Blank Desk','edit_posts','bd','bd_admin_page','dashicons-admin-site',26); },1);
add_action('load-toplevel_page_bd',function(){
    if(!current_user_can('manage_options')) wp_die(esc_html__('Sorry, you are not allowed to access this page.'),'',array('response'=>403));
});
function bd_admin_page(){
    if(!current_user_can('manage_options')) wp_die(esc_html__('Sorry, you are not allowed to access this page.'),'',array('response'=>403));
    bd_ui_dashboard();
}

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
    add_submenu_page('bd', 'Global front page', 'Global front page', 'manage_options', 'bd-front-page', 'bd_front_page_admin');
});
function bd_front_page_admin(): void {
    if(!current_user_can('manage_options')) wp_die('Denied',403);
    if (isset($_POST['bd_fp_save'])) {
        check_admin_referer('bd_fp_save');
        $ids = isset($_POST['ids']) ? array_map('intval', (array) $_POST['ids']) : [];
        bd_front_page_set($ids);
        echo '<div class="notice notice-success"><p>Saved.</p></div>';
    }
    $current = bd_front_page_ids();
    $stories = get_posts(['post_type' => 'bd_story', 'post_status' => 'publish', 'posts_per_page' => 100, 'orderby' => 'title', 'order' => 'ASC']);
    echo '<div class="wrap"><h1>Global front page</h1><p>These story IDs are the global front-page list. Desk front pages are separate and are edited under Desk front page.</p><form method="post">';
    wp_nonce_field('bd_fp_save');
    echo '<input type="hidden" name="bd_fp_save" value="1">';
    echo '<table class="widefat striped"><thead><tr><th>Pick</th><th>Title</th><th>ID</th></tr></thead><tbody>';
    foreach ($stories as $s) {
        $checked = in_array((int) $s->ID, $current, true) ? ' checked' : '';
        echo '<tr><td><input type="checkbox" name="ids[]" value="' . esc_attr((string) $s->ID) . '"' . $checked . '></td><td>' . esc_html($s->post_title) . '</td><td>' . esc_html((string) $s->ID) . '</td></tr>';
    }
    echo '</tbody></table><p><button class="button button-primary">Save global front page</button></p></form>';
    echo '<p>Selected IDs: ' . esc_html(implode(', ', $current)) . '</p></div>';
}
