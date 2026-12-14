<?php
/**
 * Custom table schema for the newspaper editions and articles.
 *
 * @package ChangeNewspaper
 */

declare( strict_types = 1 );

namespace ChangeNewspaper\Schema;

defined( 'ABSPATH' ) || exit;

const SCHEMA_VERSION = '1';

function table_editions(): string {
    global $wpdb;
    return $wpdb->prefix . 'change_newspaper_editions';
}

function table_articles(): string {
    global $wpdb;
    return $wpdb->prefix . 'change_newspaper_articles';
}

function install_or_upgrade(): void {
    global $wpdb;
    $charset = $wpdb->get_charset_collate();

    $editions = table_editions();
    $articles = table_articles();

    $sql_editions = "CREATE TABLE {$editions} (
        id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
        slug varchar(64) NOT NULL,
        city varchar(128) NOT NULL,
        country varchar(64) NOT NULL DEFAULT '',
        language_code varchar(16) NOT NULL DEFAULT 'en',
        mix_local int(11) NOT NULL DEFAULT 50,
        pinned_ids longtext NOT NULL,
        settings longtext NOT NULL,
        created_at datetime NOT NULL,
        updated_at datetime NOT NULL,
        PRIMARY KEY (id),
        UNIQUE KEY slug (slug),
        KEY language_code (language_code)
    ) {$charset};";

    $sql_articles = "CREATE TABLE {$articles} (
        id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
        edition_id bigint(20) unsigned NOT NULL,
        language_code varchar(16) NOT NULL DEFAULT 'en',
        title varchar(512) NOT NULL,
        slug varchar(255) NOT NULL,
        content longtext NOT NULL,
        excerpt text NOT NULL,
        author varchar(128) NOT NULL DEFAULT '',
        status varchar(32) NOT NULL DEFAULT 'draft',
        published_at datetime DEFAULT NULL,
        updated_at datetime NOT NULL,
        meta longtext NOT NULL,
        url_path varchar(512) NOT NULL DEFAULT '',
        PRIMARY KEY (id),
        KEY edition_id (edition_id),
        KEY language_code (language_code),
        KEY status (status),
        KEY published_at (published_at),
        KEY url_path (url_path(191))
    ) {$charset};";

    require_once ABSPATH . 'wp-admin/includes/upgrade.php';
    dbDelta( $sql_editions );
    dbDelta( $sql_articles );

    update_option( 'change_newspaper_schema_version', SCHEMA_VERSION );
}

function current_version(): string {
    return (string) get_option( 'change_newspaper_schema_version', '0' );
}

function needs_upgrade(): bool {
    return version_compare( current_version(), SCHEMA_VERSION, '<' );
}
