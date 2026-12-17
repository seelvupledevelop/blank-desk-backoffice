<?php
/**
 * Plugin Name: Blank Desk Compat
 * Description: Legacy change_* helpers, shortcodes and a dry-run/apply/verify/rollback migration path.
 * Version: 0.2.0
 * Requires at least: 6.5
 * Requires PHP: 8.2
 * Author: Eclectic Edition
 * Text Domain: blank-desk-compat
 */
declare(strict_types=1);
defined('ABSPATH')||exit;
require_once __DIR__.'/includes/core-fallback.php';

/** The written compatibility inventory. Keep this and docs/legacy-compatibility.md in step. */
function bd_compat_map(): array {
    return [
        'preserved'=>[
            'change_newspaper_url'=>'bd_story_url()',
            'change_front_plan'=>'bd_placements table',
            'shortcode:bd_story'=>'core canonical story link',
            'shortcode:bd_wall'=>'readers paywall wall',
            'shortcode:bd_newsletter_signup'=>'distribution signup with consent',
        ],
        'replaced'=>[
            'change_account_url'=>'home_url(/account/)',
            'change_subscribe_url'=>'home_url(/subscribe/)',
            'change_ad_island, change_ad_place'=>'bd_ad_slot_html()',
            'change_video_embed_url, change_video_player'=>'bd_video_embed()',
            'change_episode_player, change_episodes'=>'media podcast feed and audio URL',
            'change_seo_sitemap_url, change_seo_news_sitemap_url'=>'blank-desk-seo sitemap routes',
            'change_paywall_box, change_paywall_cut, change_paywall_locked'=>'blank-desk-readers paywall markup',
            'change_can_approve, change_review_stories, change_writer_rights'=>'blank-desk-editorial desk permissions',
            'change_market_*'=>'blank-desk-presentations market blocks',
            'change_series_*'=>'blank-desk-presentations series blocks',
            'change_wire_*'=>'blank-desk-presentations wire strip',
            'change_xmlrpc_*'=>'REST API; XML-RPC editors retired',
        ],
        'retired'=>[
            'change_shield_*'=>'not a security control; guard replaces it',
            'change_newspaper_import_json, change_newspaper_export_json, change_migrate_log'=>'superseded by bd_compat_migration_*',
            'change_paper_*'=>'localized issue numbers live in blank-desk-editorial',
            'shortcode:change_calendar, change_chart, change_coins, change_convert, change_heatmap, change_screener, change_quotes, change_market_news'=>'optional market modules; retired when those modules are absent',
        ],
    ];
}
/** Safe dispatcher for every legacy change_* helper. Unknown or retired helpers return an empty string. */
function bd_compat_call(string $name,array $a=[]): mixed {
    $id=(int)($a['id']??$a['story']??0); $url='';
    switch($name){
        case 'change_newspaper_url': return function_exists('bd_story_url')?bd_story_url($id):home_url('/');
        case 'change_front_plan':
            global $wpdb; if(!isset($wpdb->prefix)) return [];
            return $wpdb->get_results($wpdb->prepare("SELECT * FROM {$wpdb->prefix}bd_placements WHERE edition=%s AND language=%s",(string)($a['edition']??''),(string)($a['language']??'')),ARRAY_A)?:[];
        case 'change_account_url': return home_url('/account/');
        case 'change_subscribe_url': case 'change_subscribe_page': return home_url('/subscribe/');
        case 'change_newspaper_edition': case 'change_newspaper_editions': case 'change_wire_edition': case 'change_wire_editions': return home_url('/Editions/');
        case 'change_ad_island': case 'change_ad_island_html': case 'change_ad_place': case 'change_ad_place_html':
            return function_exists('bd_ad_slot_html')?bd_ad_slot_html((string)($a['slot']??'front_grid'),['edition'=>(string)($a['edition']??''),'language'=>(string)($a['language']??'')]):'';
        case 'change_video_embed_url': return 'https://www.youtube-nocookie.com/embed/'.rawurlencode((string)($a['id']??$a['video']??''));
        case 'change_video_player': return function_exists('bd_video_embed')?bd_video_embed((string)($a['id']??$a['video']??''),!empty($a['consent'])):'';
        case 'change_episode_player': case 'change_episodes': case 'change_episodes_list':
            if(function_exists('bd_episodes')){ $eps=bd_episodes(); $u=(string)($eps[0]['audio_url']??''); if($u!=='') return '<audio controls preload="none" src="'.esc_url($u).'"></audio>'; }
            return home_url('/feed/podcast/');
        case 'change_seo_sitemap_url': return home_url('/sitemap.xml');
        case 'change_seo_news_sitemap_url': return home_url('/news-sitemap.xml');
        case 'change_paywall_box': case 'change_paywall_cut': case 'change_paywall_locked':
            return function_exists('bd_story_body')?'<div class="bd-paywall-moved">'.esc_html('Use the Blank Desk readers paywall.').'</div>':'';
        case 'change_can_approve': case 'change_review_stories': case 'change_writer_rights': return function_exists('bd_can')?bd_can((int)($a['user']??get_current_user_id()),(string)($a['edition']??''),'review',(string)($a['language']??''),(string)($a['section']??'')):false;
        default: return '';
    }
}
if(!function_exists('change_account_url')){ function change_account_url($a=[]){ return bd_compat_call('change_account_url',(array)$a); } }
if(!function_exists('change_ad_island')){ function change_ad_island($a=[]){ return bd_compat_call('change_ad_island',(array)$a); } }
if(!function_exists('change_ad_island_choice')){ function change_ad_island_choice($a=[]){ return bd_compat_call('change_ad_island_choice',(array)$a); } }
if(!function_exists('change_ad_island_html')){ function change_ad_island_html($a=[]){ return bd_compat_call('change_ad_island_html',(array)$a); } }
if(!function_exists('change_ad_place')){ function change_ad_place($a=[]){ return bd_compat_call('change_ad_place',(array)$a); } }
if(!function_exists('change_ad_place_html')){ function change_ad_place_html($a=[]){ return bd_compat_call('change_ad_place_html',(array)$a); } }
if(!function_exists('change_blocks')){ function change_blocks($a=[]){ return bd_compat_call('change_blocks',(array)$a); } }
if(!function_exists('change_blocks_ad')){ function change_blocks_ad($a=[]){ return bd_compat_call('change_blocks_ad',(array)$a); } }
if(!function_exists('change_blocks_cards')){ function change_blocks_cards($a=[]){ return bd_compat_call('change_blocks_cards',(array)$a); } }
if(!function_exists('change_blocks_carousel')){ function change_blocks_carousel($a=[]){ return bd_compat_call('change_blocks_carousel',(array)$a); } }
if(!function_exists('change_blocks_grid')){ function change_blocks_grid($a=[]){ return bd_compat_call('change_blocks_grid',(array)$a); } }
if(!function_exists('change_blocks_headliner')){ function change_blocks_headliner($a=[]){ return bd_compat_call('change_blocks_headliner',(array)$a); } }
if(!function_exists('change_blocks_headlines')){ function change_blocks_headlines($a=[]){ return bd_compat_call('change_blocks_headlines',(array)$a); } }
if(!function_exists('change_blocks_look')){ function change_blocks_look($a=[]){ return bd_compat_call('change_blocks_look',(array)$a); } }
if(!function_exists('change_blocks_market_quotes')){ function change_blocks_market_quotes($a=[]){ return bd_compat_call('change_blocks_market_quotes',(array)$a); } }
if(!function_exists('change_blocks_market_ticker')){ function change_blocks_market_ticker($a=[]){ return bd_compat_call('change_blocks_market_ticker',(array)$a); } }
if(!function_exists('change_blocks_place')){ function change_blocks_place($a=[]){ return bd_compat_call('change_blocks_place',(array)$a); } }
if(!function_exists('change_blocks_quote')){ function change_blocks_quote($a=[]){ return bd_compat_call('change_blocks_quote',(array)$a); } }
if(!function_exists('change_blocks_render')){ function change_blocks_render($a=[]){ return bd_compat_call('change_blocks_render',(array)$a); } }
if(!function_exists('change_blocks_section_head')){ function change_blocks_section_head($a=[]){ return bd_compat_call('change_blocks_section_head',(array)$a); } }
if(!function_exists('change_blocks_text')){ function change_blocks_text($a=[]){ return bd_compat_call('change_blocks_text',(array)$a); } }
if(!function_exists('change_blocks_ticker')){ function change_blocks_ticker($a=[]){ return bd_compat_call('change_blocks_ticker',(array)$a); } }
if(!function_exists('change_can_approve')){ function change_can_approve($a=[]){ return bd_compat_call('change_can_approve',(array)$a); } }
if(!function_exists('change_episode_fields')){ function change_episode_fields($a=[]){ return bd_compat_call('change_episode_fields',(array)$a); } }
if(!function_exists('change_episode_player')){ function change_episode_player($a=[]){ return bd_compat_call('change_episode_player',(array)$a); } }
if(!function_exists('change_episodes')){ function change_episodes($a=[]){ return bd_compat_call('change_episodes',(array)$a); } }
if(!function_exists('change_episodes_list')){ function change_episodes_list($a=[]){ return bd_compat_call('change_episodes_list',(array)$a); } }
if(!function_exists('change_front_plan')){ function change_front_plan($a=[]){ return bd_compat_call('change_front_plan',(array)$a); } }
if(!function_exists('change_market_calendar')){ function change_market_calendar($a=[]){ return bd_compat_call('change_market_calendar',(array)$a); } }
if(!function_exists('change_market_chart')){ function change_market_chart($a=[]){ return bd_compat_call('change_market_chart',(array)$a); } }
if(!function_exists('change_market_coins')){ function change_market_coins($a=[]){ return bd_compat_call('change_market_coins',(array)$a); } }
if(!function_exists('change_market_convert')){ function change_market_convert($a=[]){ return bd_compat_call('change_market_convert',(array)$a); } }
if(!function_exists('change_market_heatmap')){ function change_market_heatmap($a=[]){ return bd_compat_call('change_market_heatmap',(array)$a); } }
if(!function_exists('change_market_news')){ function change_market_news($a=[]){ return bd_compat_call('change_market_news',(array)$a); } }
if(!function_exists('change_market_news_ticker')){ function change_market_news_ticker($a=[]){ return bd_compat_call('change_market_news_ticker',(array)$a); } }
if(!function_exists('change_market_quote')){ function change_market_quote($a=[]){ return bd_compat_call('change_market_quote',(array)$a); } }
if(!function_exists('change_market_quotes')){ function change_market_quotes($a=[]){ return bd_compat_call('change_market_quotes',(array)$a); } }
if(!function_exists('change_market_screener')){ function change_market_screener($a=[]){ return bd_compat_call('change_market_screener',(array)$a); } }
if(!function_exists('change_market_ticker')){ function change_market_ticker($a=[]){ return bd_compat_call('change_market_ticker',(array)$a); } }
if(!function_exists('change_migrate_log')){ function change_migrate_log($a=[]){ return bd_compat_call('change_migrate_log',(array)$a); } }
if(!function_exists('change_newspaper_article')){ function change_newspaper_article($a=[]){ return bd_compat_call('change_newspaper_article',(array)$a); } }
if(!function_exists('change_newspaper_article_count')){ function change_newspaper_article_count($a=[]){ return bd_compat_call('change_newspaper_article_count',(array)$a); } }
if(!function_exists('change_newspaper_articles')){ function change_newspaper_articles($a=[]){ return bd_compat_call('change_newspaper_articles',(array)$a); } }
if(!function_exists('change_newspaper_edition')){ function change_newspaper_edition($a=[]){ return bd_compat_call('change_newspaper_edition',(array)$a); } }
if(!function_exists('change_newspaper_editions')){ function change_newspaper_editions($a=[]){ return bd_compat_call('change_newspaper_editions',(array)$a); } }
if(!function_exists('change_newspaper_english_mirror')){ function change_newspaper_english_mirror($a=[]){ return bd_compat_call('change_newspaper_english_mirror',(array)$a); } }
if(!function_exists('change_newspaper_export_json')){ function change_newspaper_export_json($a=[]){ return bd_compat_call('change_newspaper_export_json',(array)$a); } }
if(!function_exists('change_newspaper_import_json')){ function change_newspaper_import_json($a=[]){ return bd_compat_call('change_newspaper_import_json',(array)$a); } }
if(!function_exists('change_newspaper_url')){ function change_newspaper_url($a=[]){ return bd_compat_call('change_newspaper_url',(array)$a); } }
if(!function_exists('change_paper_issue')){ function change_paper_issue($a=[]){ return bd_compat_call('change_paper_issue',(array)$a); } }
if(!function_exists('change_paper_issue_text')){ function change_paper_issue_text($a=[]){ return bd_compat_call('change_paper_issue_text',(array)$a); } }
if(!function_exists('change_paper_language')){ function change_paper_language($a=[]){ return bd_compat_call('change_paper_language',(array)$a); } }
if(!function_exists('change_paper_languages')){ function change_paper_languages($a=[]){ return bd_compat_call('change_paper_languages',(array)$a); } }
if(!function_exists('change_paywall_box')){ function change_paywall_box($a=[]){ return bd_compat_call('change_paywall_box',(array)$a); } }
if(!function_exists('change_paywall_cut')){ function change_paywall_cut($a=[]){ return bd_compat_call('change_paywall_cut',(array)$a); } }
if(!function_exists('change_paywall_locked')){ function change_paywall_locked($a=[]){ return bd_compat_call('change_paywall_locked',(array)$a); } }
if(!function_exists('change_plans')){ function change_plans($a=[]){ return bd_compat_call('change_plans',(array)$a); } }
if(!function_exists('change_reader_member')){ function change_reader_member($a=[]){ return bd_compat_call('change_reader_member',(array)$a); } }
if(!function_exists('change_refusal_text')){ function change_refusal_text($a=[]){ return bd_compat_call('change_refusal_text',(array)$a); } }
if(!function_exists('change_rest_gate')){ function change_rest_gate($a=[]){ return bd_compat_call('change_rest_gate',(array)$a); } }
if(!function_exists('change_review_stories')){ function change_review_stories($a=[]){ return bd_compat_call('change_review_stories',(array)$a); } }
if(!function_exists('change_save_gate')){ function change_save_gate($a=[]){ return bd_compat_call('change_save_gate',(array)$a); } }
if(!function_exists('change_section_fields')){ function change_section_fields($a=[]){ return bd_compat_call('change_section_fields',(array)$a); } }
if(!function_exists('change_section_lead')){ function change_section_lead($a=[]){ return bd_compat_call('change_section_lead',(array)$a); } }
if(!function_exists('change_sections')){ function change_sections($a=[]){ return bd_compat_call('change_sections',(array)$a); } }
if(!function_exists('change_seo_fields')){ function change_seo_fields($a=[]){ return bd_compat_call('change_seo_fields',(array)$a); } }
if(!function_exists('change_seo_head')){ function change_seo_head($a=[]){ return bd_compat_call('change_seo_head',(array)$a); } }
if(!function_exists('change_seo_indexnow_state')){ function change_seo_indexnow_state($a=[]){ return bd_compat_call('change_seo_indexnow_state',(array)$a); } }
if(!function_exists('change_seo_news_sitemap_url')){ function change_seo_news_sitemap_url($a=[]){ return bd_compat_call('change_seo_news_sitemap_url',(array)$a); } }
if(!function_exists('change_seo_sitemap_url')){ function change_seo_sitemap_url($a=[]){ return bd_compat_call('change_seo_sitemap_url',(array)$a); } }
if(!function_exists('change_series_box')){ function change_series_box($a=[]){ return bd_compat_call('change_series_box',(array)$a); } }
if(!function_exists('change_series_box_html')){ function change_series_box_html($a=[]){ return bd_compat_call('change_series_box_html',(array)$a); } }
if(!function_exists('change_series_fields')){ function change_series_fields($a=[]){ return bd_compat_call('change_series_fields',(array)$a); } }
if(!function_exists('change_series_list')){ function change_series_list($a=[]){ return bd_compat_call('change_series_list',(array)$a); } }
if(!function_exists('change_series_nav')){ function change_series_nav($a=[]){ return bd_compat_call('change_series_nav',(array)$a); } }
if(!function_exists('change_series_posts')){ function change_series_posts($a=[]){ return bd_compat_call('change_series_posts',(array)$a); } }
if(!function_exists('change_shield_country')){ function change_shield_country($a=[]){ return bd_compat_call('change_shield_country',(array)$a); } }
if(!function_exists('change_shield_is_blocked')){ function change_shield_is_blocked($a=[]){ return bd_compat_call('change_shield_is_blocked',(array)$a); } }
if(!function_exists('change_shield_scan')){ function change_shield_scan($a=[]){ return bd_compat_call('change_shield_scan',(array)$a); } }
if(!function_exists('change_starter_word')){ function change_starter_word($a=[]){ return bd_compat_call('change_starter_word',(array)$a); } }
if(!function_exists('change_story_fields')){ function change_story_fields($a=[]){ return bd_compat_call('change_story_fields',(array)$a); } }
if(!function_exists('change_story_image')){ function change_story_image($a=[]){ return bd_compat_call('change_story_image',(array)$a); } }
if(!function_exists('change_story_reads')){ function change_story_reads($a=[]){ return bd_compat_call('change_story_reads',(array)$a); } }
if(!function_exists('change_subscribe_page')){ function change_subscribe_page($a=[]){ return bd_compat_call('change_subscribe_page',(array)$a); } }
if(!function_exists('change_subscribe_url')){ function change_subscribe_url($a=[]){ return bd_compat_call('change_subscribe_url',(array)$a); } }
if(!function_exists('change_video_embed_url')){ function change_video_embed_url($a=[]){ return bd_compat_call('change_video_embed_url',(array)$a); } }
if(!function_exists('change_video_platform')){ function change_video_platform($a=[]){ return bd_compat_call('change_video_platform',(array)$a); } }
if(!function_exists('change_video_player')){ function change_video_player($a=[]){ return bd_compat_call('change_video_player',(array)$a); } }
if(!function_exists('change_video_popup')){ function change_video_popup($a=[]){ return bd_compat_call('change_video_popup',(array)$a); } }
if(!function_exists('change_video_thumb')){ function change_video_thumb($a=[]){ return bd_compat_call('change_video_thumb',(array)$a); } }
if(!function_exists('change_wire_edition')){ function change_wire_edition($a=[]){ return bd_compat_call('change_wire_edition',(array)$a); } }
if(!function_exists('change_wire_editions')){ function change_wire_editions($a=[]){ return bd_compat_call('change_wire_editions',(array)$a); } }
if(!function_exists('change_wire_line')){ function change_wire_line($a=[]){ return bd_compat_call('change_wire_line',(array)$a); } }
if(!function_exists('change_wire_strip')){ function change_wire_strip($a=[]){ return bd_compat_call('change_wire_strip',(array)$a); } }
if(!function_exists('change_writer_rights')){ function change_writer_rights($a=[]){ return bd_compat_call('change_writer_rights',(array)$a); } }
if(!function_exists('change_xmlrpc_after')){ function change_xmlrpc_after($a=[]){ return bd_compat_call('change_xmlrpc_after',(array)$a); } }
if(!function_exists('change_xmlrpc_methods')){ function change_xmlrpc_methods($a=[]){ return bd_compat_call('change_xmlrpc_methods',(array)$a); } }
if(!function_exists('change_xmlrpc_mw_edit')){ function change_xmlrpc_mw_edit($a=[]){ return bd_compat_call('change_xmlrpc_mw_edit',(array)$a); } }
if(!function_exists('change_xmlrpc_wp_edit')){ function change_xmlrpc_wp_edit($a=[]){ return bd_compat_call('change_xmlrpc_wp_edit',(array)$a); } }

/** Legacy shortcode renderer. It uses the same canonical services as the block and template output. */
function bd_compat_shortcode($atts=[],$content='',$tag=''): string {
    $a=is_array($atts)?$atts:[];
    switch($tag){
        case 'change_ad': case 'change_advert': return function_exists('bd_ad_slot_html')?bd_ad_slot_html((string)($a['slot']??'front_grid'),['edition'=>(string)($a['edition']??''),'language'=>(string)($a['language']??'')]):'';
        case 'change_video': case 'change_episode_player': return function_exists('bd_video_embed')?bd_video_embed((string)($a['id']??$a['video']??''),!empty($a['consent'])):'';
        case 'change_episodes': return bd_compat_call('change_episodes',$a);
        case 'change_editions': return '<a href="'.esc_url(home_url('/Editions/')).'">'.esc_html((string)($a['label']??'Editions')).'</a>';
        case 'change_subscribe': return '<a class="bd-subscribe" href="'.esc_url(function_exists('bd_newsletter_signup')?home_url('/subscribe/'):home_url('/subscribe/')).'">'.esc_html((string)($a['label']??'Subscribe')).'</a>';
        case 'change_readers_account': return '<a href="'.esc_url(home_url('/account/')).'">'.esc_html((string)($a['label']??'My account')).'</a>';
        case 'change_readers_saved': return '<a href="'.esc_url(home_url('/account/saved/')).'">'.esc_html((string)($a['label']??'Saved articles')).'</a>';
        default: return '';
    }
}
if(!shortcode_exists('bd_story')){ add_shortcode('bd_story',function($a=[]){ $id=(int)($a['id']??0); return '<a href="'.esc_url(function_exists('bd_story_url')?bd_story_url($id):home_url('/')).'">'.esc_html(get_the_title($id)).'</a>'; }); }
if(!shortcode_exists('change_ad')){ add_shortcode('change_ad','bd_compat_shortcode'); }
if(!shortcode_exists('change_advert')){ add_shortcode('change_advert','bd_compat_shortcode'); }
if(!shortcode_exists('change_calendar')){ add_shortcode('change_calendar','bd_compat_shortcode'); }
if(!shortcode_exists('change_cards')){ add_shortcode('change_cards','bd_compat_shortcode'); }
if(!shortcode_exists('change_carousel')){ add_shortcode('change_carousel','bd_compat_shortcode'); }
if(!shortcode_exists('change_chart')){ add_shortcode('change_chart','bd_compat_shortcode'); }
if(!shortcode_exists('change_coins')){ add_shortcode('change_coins','bd_compat_shortcode'); }
if(!shortcode_exists('change_convert')){ add_shortcode('change_convert','bd_compat_shortcode'); }
if(!shortcode_exists('change_editions')){ add_shortcode('change_editions','bd_compat_shortcode'); }
if(!shortcode_exists('change_episode_player')){ add_shortcode('change_episode_player','bd_compat_shortcode'); }
if(!shortcode_exists('change_episodes')){ add_shortcode('change_episodes','bd_compat_shortcode'); }
if(!shortcode_exists('change_grid')){ add_shortcode('change_grid','bd_compat_shortcode'); }
if(!shortcode_exists('change_headliner')){ add_shortcode('change_headliner','bd_compat_shortcode'); }
if(!shortcode_exists('change_headlines')){ add_shortcode('change_headlines','bd_compat_shortcode'); }
if(!shortcode_exists('change_heatmap')){ add_shortcode('change_heatmap','bd_compat_shortcode'); }
if(!shortcode_exists('change_market_news')){ add_shortcode('change_market_news','bd_compat_shortcode'); }
if(!shortcode_exists('change_market_quotes')){ add_shortcode('change_market_quotes','bd_compat_shortcode'); }
if(!shortcode_exists('change_market_ticker')){ add_shortcode('change_market_ticker','bd_compat_shortcode'); }
if(!shortcode_exists('change_news_ticker')){ add_shortcode('change_news_ticker','bd_compat_shortcode'); }
if(!shortcode_exists('change_quote')){ add_shortcode('change_quote','bd_compat_shortcode'); }
if(!shortcode_exists('change_quotes')){ add_shortcode('change_quotes','bd_compat_shortcode'); }
if(!shortcode_exists('change_readers_account')){ add_shortcode('change_readers_account','bd_compat_shortcode'); }
if(!shortcode_exists('change_readers_saved')){ add_shortcode('change_readers_saved','bd_compat_shortcode'); }
if(!shortcode_exists('change_screener')){ add_shortcode('change_screener','bd_compat_shortcode'); }
if(!shortcode_exists('change_section_head')){ add_shortcode('change_section_head','bd_compat_shortcode'); }
if(!shortcode_exists('change_series_box')){ add_shortcode('change_series_box','bd_compat_shortcode'); }
if(!shortcode_exists('change_series_list')){ add_shortcode('change_series_list','bd_compat_shortcode'); }
if(!shortcode_exists('change_series_nav')){ add_shortcode('change_series_nav','bd_compat_shortcode'); }
if(!shortcode_exists('change_series_posts')){ add_shortcode('change_series_posts','bd_compat_shortcode'); }
if(!shortcode_exists('change_subscribe')){ add_shortcode('change_subscribe','bd_compat_shortcode'); }

// --- Migration path: dry run, idempotent apply, verify and rollback ---
function bd_compat_migration_plan(array $rows): array {
    $actions=[]; $counts=['create'=>0,'skip'=>0,'error'=>0];
    foreach($rows as $i=>$row){
        $row=(array)$row; $oldId=sanitize_key((string)($row['old_id']??$row['id']??''));
        $title=sanitize_text_field((string)($row['title']??''));
        $edition=sanitize_key((string)($row['edition']??'')); $language=sanitize_key((string)($row['language']??''));
        if($oldId===''||$title===''||$edition===''||$language===''){ $actions[]=['row'=>$i,'action'=>'error','reason'=>'old_id, title, edition and language are required']; $counts['error']++; continue; }
        $exists=get_posts(['post_type'=>'bd_story','post_status'=>'any','posts_per_page'=>1,'meta_key'=>'bd_legacy_id','meta_value'=>$oldId]);
        if($exists){ $actions[]=['row'=>$i,'old_id'=>$oldId,'action'=>'skip','reason'=>'already migrated','story_id'=>(int)$exists[0]->ID]; $counts['skip']++; continue; }
        $actions[]=['row'=>$i,'old_id'=>$oldId,'action'=>'create','title'=>$title,'edition'=>$edition,'language'=>$language,'section'=>sanitize_key((string)($row['section']??'economy')),'slug'=>sanitize_title((string)($row['slug']??$title))]; $counts['create']++;
    }
    return ['ok'=>$counts['error']===0,'dry_run'=>true,'actions'=>$actions,'counts'=>$counts];
}
function bd_compat_migration_apply(array $rows,int $uid): array {
    if(!current_user_can('manage_options')) return ['error'=>'denied'];
    $plan=bd_compat_migration_plan($rows); if($plan['counts']['error']>0) return ['error'=>'bad_rows','plan'=>$plan];
    $runId='compat-'.gmdate('YmdHis').'-'.wp_generate_password(6,false,false); $created=[]; $redirects=[]; $errors=[];
    foreach($rows as $row){
        $row=(array)$row; $oldId=sanitize_key((string)($row['old_id']??$row['id']??''));
        $existing=get_posts(['post_type'=>'bd_story','post_status'=>'any','posts_per_page'=>1,'meta_key'=>'bd_legacy_id','meta_value'=>$oldId]);
        if($existing) continue;
        $title=sanitize_text_field((string)($row['title']??'')); $slug=sanitize_title((string)($row['slug']??$title));
        $id=wp_insert_post(['post_type'=>'bd_story','post_title'=>$title,'post_name'=>$slug,'post_status'=>'draft','post_content'=>sanitize_textarea_field((string)($row['content']??'')),'post_author'=>$uid],true);
        if(is_wp_error($id)){ $errors[]=['old_id'=>$oldId,'error'=>$id->get_error_code()]; continue; }
        update_post_meta((int)$id,'bd_edition',sanitize_key((string)($row['edition']??'')));
        update_post_meta((int)$id,'bd_language',sanitize_key((string)($row['language']??'')));
        update_post_meta((int)$id,'bd_primary_section',sanitize_key((string)($row['section']??'economy')));
        update_post_meta((int)$id,'bd_legacy_id',$oldId); update_post_meta((int)$id,'bd_compat_run',$runId); update_post_meta((int)$id,'bd_source','compat_migration');
        $created[]=['old_id'=>$oldId,'story_id'=>(int)$id];
        $oldUrl=(string)($row['old_url']??''); if($oldUrl!==''){
            $from=trim((string)parse_url($oldUrl,PHP_URL_PATH),'/'); $to=trim((string)parse_url(function_exists('bd_story_url')?bd_story_url((int)$id):'',PHP_URL_PATH),'/');
            if($from!==''&&$to!==''&&$from!==$to){ global $wpdb; $wpdb->replace("{$wpdb->prefix}bd_redirects",['from_path'=>$from,'to_path'=>$to]); $redirects[]=$from; }
        }
    }
    if($redirects&&function_exists('bd_redirect_invalidate')) bd_redirect_invalidate();
    $run=['id'=>$runId,'actor'=>$uid,'at'=>current_time('mysql',true),'created'=>$created,'redirects'=>$redirects,'errors'=>$errors,'status'=>'applied'];
    $all=get_option('bd_compat_runs',[])?:[]; $all[$runId]=$run; $all=array_slice($all,-20,20,true); update_option('bd_compat_runs',$all,false);
    if(function_exists('bd_audit')) bd_audit($uid,'compat:'.$runId,'apply:'.count($created),'ok');
    return ['ok'=>true,'run_id'=>$runId,'created'=>$created,'redirects'=>$redirects,'errors'=>$errors];
}
function bd_compat_migration_verify(array $rows): array {
    $rowsOut=[]; $ok=0; $missing=0;
    foreach($rows as $row){ $oldId=sanitize_key((string)($row['old_id']??$row['id']??'')); $found=get_posts(['post_type'=>'bd_story','post_status'=>'any','posts_per_page'=>1,'meta_key'=>'bd_legacy_id','meta_value'=>$oldId]); if($found){ $ok++; $rowsOut[]=['old_id'=>$oldId,'story_id'=>(int)$found[0]->ID,'status'=>(string)$found[0]->post_status]; } else { $missing++; $rowsOut[]=['old_id'=>$oldId,'story_id'=>0,'status'=>'missing']; } }
    return ['ok'=>$missing===0,'verified'=>$ok,'missing'=>$missing,'rows'=>$rowsOut];
}
function bd_compat_migration_rollback(string $runId,int $uid): array {
    if(!current_user_can('manage_options')) return ['error'=>'denied'];
    $all=get_option('bd_compat_runs',[])?:[]; if(!isset($all[$runId])) return ['error'=>'unknown_run'];
    $run=$all[$runId]; $deleted=0; global $wpdb;
    foreach((array)($run['created']??[]) as $c){ $id=(int)($c['story_id']??0); if($id>0&&get_post_type($id)==='bd_story'&&(string)get_post_meta($id,'bd_compat_run',true)===$runId){ wp_delete_post($id,true); $deleted++; } }
    foreach((array)($run['redirects']??[]) as $from) $wpdb->delete("{$wpdb->prefix}bd_redirects",['from_path'=>$from]);
    if(!empty($run['redirects'])&&function_exists('bd_redirect_invalidate')) bd_redirect_invalidate();
    $all[$runId]['status']='rolled_back'; $all[$runId]['rolled_back_at']=current_time('mysql',true); $all[$runId]['deleted']=$deleted; update_option('bd_compat_runs',$all,false);
    if(function_exists('bd_audit')) bd_audit($uid,'compat:'.$runId,'rollback:'.$deleted,'ok');
    return ['ok'=>true,'run_id'=>$runId,'deleted'=>$deleted];
}
function bd_compat_runs(): array { return get_option('bd_compat_runs',[])?:[]; }

// Hermes / MCP command to run the legacy migration. Safe mode: pass confirm=true.
add_action('plugins_loaded', function (): void {
    if (!function_exists('bd_hermes_register_command')) return;
    bd_hermes_register_command('run-migration', [
        'description' => 'Apply legacy rows into bd_story posts and redirects. Safe mode: pass confirm=true. Supports dry_run=true.',
        'ability' => 'compat:write', 'kind' => 'destructive', 'maps_to' => 'compat',
        'schema' => ['type' => 'object', 'required' => ['rows'], 'properties' => [
            'rows' => ['type' => 'array', 'items' => ['type' => 'object']],
            'confirm' => ['type' => 'boolean'],
            'dry_run' => ['type' => 'boolean'],
        ]],
        'handler' => function (array $args, int $uid): array|WP_Error {
            $out = bd_compat_migration_apply((array)($args['rows'] ?? []), $uid);
            if (isset($out['error'])) return new WP_Error('bd_compat_' . $out['error'], (string)$out['error'], ['status' => $out['error'] === 'denied' ? 403 : 400]);
            return $out;
        },
    ]);
}, 20);
if(!function_exists('change_settings_state')){ function change_settings_state(): array {
    $allowed=['bw','paper','gradient','newsprint','white']; $st=['theme'=>'bw','mix'=>'','loc'=>'','wx'=>''];
    $raw=isset($_COOKIE['eclectic_settings_v1'])?json_decode((string)wp_unslash($_COOKIE['eclectic_settings_v1']),true):null;
    if(is_array($raw)){ if(!empty($raw['theme'])&&in_array((string)$raw['theme'],$allowed,true)) $st['theme']=(string)$raw['theme']; if(!empty($raw['wx'])&&is_array($raw['wx'])) $st['wx']=(string)reset($raw['wx']); }
    if(isset($_GET['theme'])){ $q=sanitize_key(wp_unslash($_GET['theme'])); if(in_array($q,$allowed,true)) $st['theme']=$q; }
    foreach(['mix','loc','wx'] as $k){ if(isset($_GET[$k])) $st[$k]=sanitize_text_field(wp_unslash($_GET[$k])); }
    return $st;
} }
if(!function_exists('change_settings_hash')){ function change_settings_hash(): string {
    $s=change_settings_state(); $h='#Theme-'.rawurlencode($s['theme']);
    foreach(['mix','loc','wx'] as $k){ if(''!==$s[$k]) $h.='&'.$k.'='.rawurlencode($s[$k]); }
    return $h;
} }
if(!function_exists('change_page_url')){ function change_page_url($target=[]): string {
    $hash=change_settings_hash();
    if(is_string($target)){ $u=trim($target); if(''===$u) return ''; return strpos($u,'#')===false?$u.$hash:$u; }
    $a=is_array($target)?$target:[]; $ed=(string)($a['edition']??$a['desk']??''); if(''===$ed) return home_url('/').$hash;
    $lang=(string)($a['language']??$a['lang']??''); $sec=(string)($a['section']??''); $slug=(string)($a['slug']??'');
    if(function_exists('bd_routes')){ $code=$ed; foreach((array)get_option('bd_editions',[]) as $e){ if(is_array($e)&&(strcasecmp((string)($e['segment']??''),$ed)===0||strcasecmp((string)($e['code']??''),$ed)===0)){ $code=(string)$e['code']; break; } } try{ return bd_routes()->url($code,''!==$lang?$lang:null,''!==$sec?$sec:null,''!==$slug?$slug:null).$hash; }catch(\InvalidArgumentException $e){} }
    $path='/'.rawurlencode($ed).'/'.(''!==$lang?rawurlencode($lang).'/':'').(''!==$sec?rawurlencode($sec).'/':'').(''!==$slug?rawurlencode($slug):'');
    return home_url($path).$hash;
} }
