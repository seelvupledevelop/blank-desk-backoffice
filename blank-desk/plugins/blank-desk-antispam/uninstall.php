<?php
/**
 * Uninstall Blank Desk Anti-Spam: remove tables, options, transients and comment meta.
 * This deletes quarantine logs and learned model data.
 */
declare(strict_types=1);
defined('ABSPATH')||exit;
if(!defined('WP_UNINSTALL_PLUGIN')) exit;

global $wpdb;
$log=$wpdb->prefix.'bd_spam_log';
$tokens=$wpdb->prefix.'bd_spam_tokens';
$wpdb->query("DROP TABLE IF EXISTS $log"); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
$wpdb->query("DROP TABLE IF EXISTS $tokens"); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared

foreach([
    'bd_spam_settings','bd_spam_blocklist','bd_spam_allowlist','bd_spam_stats','bd_spam_model',
    'bd_spam_db_version','bd_spam_salt','bd_spam_last_purge',
] as $option) delete_option($option);

$wpdb->query("DELETE FROM {$wpdb->options} WHERE option_name LIKE '\\_transient\\_bd\\_spam\\_rl\\_%' OR option_name LIKE '\\_transient\\_timeout\\_bd\\_spam\\_rl\\_%'"); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
$wpdb->query("DELETE FROM {$wpdb->commentmeta} WHERE meta_key IN ('bd_spam_log_id','bd_spam_verdict','bd_spam_score')"); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
wp_cache_flush();
