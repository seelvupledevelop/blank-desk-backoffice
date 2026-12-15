<?php
/** Uninstall Blank Desk Presentations. BD_PRES_KEEP_DATA keeps the table. */
defined('WP_UNINSTALL_PLUGIN')||exit;
if(defined('BD_PRES_KEEP_DATA') && BD_PRES_KEEP_DATA) return;
global $wpdb;
$wpdb->query("DROP TABLE IF EXISTS {$wpdb->prefix}bd_presentations");
delete_option('bd_pres_schema');
