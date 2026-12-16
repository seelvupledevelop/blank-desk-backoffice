<?php
/**
 * Tables, install and upgrade for Blank Desk Anti-Spam.
 * Two tables: the quarantine log and the token counts of the local classifier.
 */
declare(strict_types=1);
defined('ABSPATH')||exit;

function bd_spam_table_log(): string {
    global $wpdb;
    return $wpdb->prefix.'bd_spam_log';
}

function bd_spam_table_tokens(): string {
    global $wpdb;
    return $wpdb->prefix.'bd_spam_tokens';
}

function bd_spam_schema_tables(): array {
    global $wpdb;
    $charset=$wpdb->get_charset_collate();
    $log=bd_spam_table_log();
    $tokens=bd_spam_table_tokens();
    return [
        "CREATE TABLE $log (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            source varchar(32) NOT NULL DEFAULT '',
            source_ref bigint(20) unsigned NOT NULL DEFAULT 0,
            form_ref varchar(64) NOT NULL DEFAULT '',
            verdict varchar(16) NOT NULL DEFAULT 'spam',
            status varchar(16) NOT NULL DEFAULT 'new',
            score decimal(5,4) NOT NULL DEFAULT 0.0000,
            reasons text NOT NULL,
            author varchar(190) NOT NULL DEFAULT '',
            email varchar(190) NOT NULL DEFAULT '',
            excerpt text NOT NULL,
            ip_hash char(64) NOT NULL DEFAULT '',
            learned tinyint(1) NOT NULL DEFAULT 0,
            created_at datetime NOT NULL,
            updated_at datetime NOT NULL,
            PRIMARY KEY  (id),
            KEY status_created (status,created_at),
            KEY source_created (source,created_at),
            KEY source_ref (source_ref),
            KEY verdict_created (verdict,created_at)
        ) $charset;",
        "CREATE TABLE $tokens (
            token varchar(64) NOT NULL,
            spam int(10) unsigned NOT NULL DEFAULT 0,
            ham int(10) unsigned NOT NULL DEFAULT 0,
            updated_at datetime NOT NULL,
            PRIMARY KEY  (token)
        ) $charset;",
    ];
}

/** Create tables, defaults, salt and the seed model. Safe to call again. */
function bd_spam_install(): void {
    require_once ABSPATH.'wp-admin/includes/upgrade.php';
    foreach(bd_spam_schema_tables() as $sql) dbDelta($sql);
    bd_spam_install_defaults();
    bd_spam_seed_if_empty();
    update_option('bd_spam_db_version',BD_SPAM_VERSION,false);
}

/** Run install when files were copied but the activation hook did not run. */
function bd_spam_maybe_upgrade(): void {
    if((string)get_option('bd_spam_db_version','')!==BD_SPAM_VERSION) bd_spam_install();
}
