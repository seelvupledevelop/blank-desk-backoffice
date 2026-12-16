<?php
/**
 * Uninstall AI Desk: drops the four tables and removes options, cron and caps.
 * Define BD_AI_KEEP_DATA true to keep the records on delete.
 */
declare(strict_types=1);
defined('WP_UNINSTALL_PLUGIN')||exit;

if(defined('BD_AI_KEEP_DATA')&&BD_AI_KEEP_DATA) return;

global $wpdb;
foreach(['bd_ai_roles','bd_ai_skills','bd_ai_jobs','bd_ai_audit'] as $table){
    $wpdb->query('DROP TABLE IF EXISTS '.$wpdb->prefix.$table);
}
foreach(['bd_ai_schema_version','bd_ai_caps_version','bd_ai_settings','bd_ai_webhook_secret','bd_ai_webhook_seen','bd_ai_webhook_user','bd_ai_execution_user'] as $option){
    delete_option($option);
}
if(function_exists('wp_clear_scheduled_hook')) wp_clear_scheduled_hook('bd_ai_audit_retention_cron');
foreach(['administrator','editor'] as $roleName){
    $role=get_role($roleName);
    if(!$role) continue;
    foreach(['bd_manage_ai_desk','bd_approve_ai','bd_view_ai_audit'] as $cap) $role->remove_cap($cap);
}
