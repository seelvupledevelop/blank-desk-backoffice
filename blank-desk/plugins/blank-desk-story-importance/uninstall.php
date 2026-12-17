<?php
/**
 * Uninstall Story Importance: drops the table and removes options and story meta.
 * Define BD_IMPORTANCE_KEEP_DATA true to keep the records on delete.
 */
declare(strict_types=1);
defined('WP_UNINSTALL_PLUGIN')||exit;

if(defined('BD_IMPORTANCE_KEEP_DATA')&&BD_IMPORTANCE_KEEP_DATA) return;

global $wpdb;
$wpdb->query('DROP TABLE IF EXISTS '.$wpdb->prefix.'bd_story_importance');
foreach([
    'bd_importance_score','bd_importance_tier','bd_importance_reasons',
    'bd_importance_evidence','bd_popup_allowed','bd_popup_priority',
    'bd_popup_expires_at','bd_homepage_weight','bd_importance_version',
    'bd_importance_updated_at','bd_importance_revision',
    'bd_importance_scope','bd_importance_category','bd_importance_category_score',
    'bd_importance_overall_score','bd_importance_probability_weight',
    'bd_importance_scored_revision','bd_importance_source','bd_importance_manual',
] as $key){
    delete_post_meta_by_key($key);
}
delete_option('bd_importance_schema');
delete_option('bd_importance_settings');
delete_option('bd_importance_backfill_version');
delete_option('bd_required_rules');
