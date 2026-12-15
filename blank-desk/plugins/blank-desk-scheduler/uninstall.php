<?php
/**
 * Uninstall: runs only when the plugin is deleted from the Plugins screen.
 * Drops the JobDesk item table and removes its options. Define
 * BD_SCHED_KEEP_DATA true to keep the history on delete.
 */
defined('WP_UNINSTALL_PLUGIN')||exit;

if(defined('BD_SCHED_KEEP_DATA')&&BD_SCHED_KEEP_DATA) return;

global $wpdb;
$wpdb->query('DROP TABLE IF EXISTS '.$wpdb->prefix.'bd_sched_items');
delete_option('bd_sched_schema');
delete_option('bd_sched_last_purge');
