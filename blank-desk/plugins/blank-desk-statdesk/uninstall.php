<?php
/**
 * Uninstall: runs only when the plugin is deleted from the Plugins screen.
 * Drops the two StatDesk tables and removes its options. Define
 * BD_STATDESK_KEEP_DATA true to keep the counts on delete.
 */
defined('WP_UNINSTALL_PLUGIN')||exit;

if(defined('BD_STATDESK_KEEP_DATA')&&BD_STATDESK_KEEP_DATA) return;

global $wpdb;
$wpdb->query('DROP TABLE IF EXISTS '.$wpdb->prefix.'bd_geo_stats');
$wpdb->query('DROP TABLE IF EXISTS '.$wpdb->prefix.'bd_heat_stats');
delete_option('bd_statdesk_schema');
delete_option('bd_statdesk_last_purge');
