<?php
/**
 * Uninstall Breaking Popup: drops the queue table, settings and capabilities.
 * Define BD_POPUP_KEEP_DATA true to keep the queue data on delete.
 */
declare(strict_types=1);
defined('WP_UNINSTALL_PLUGIN')||exit;

if (defined('BD_POPUP_KEEP_DATA') && BD_POPUP_KEEP_DATA) return;

global $wpdb;
$wpdb->query('DROP TABLE IF EXISTS ' . $wpdb->prefix . 'bd_popup_queue');
delete_option('bd_popup_settings');
delete_option('bd_popup_schema');
delete_option('bd_popup_caps_version');
foreach (['administrator', 'editor'] as $roleName) {
    $role = get_role($roleName);
    if (!$role) continue;
    foreach (['bd_manage_popup', 'bd_approve_popup'] as $cap) $role->remove_cap($cap);
}
