<?php
/**
 * Newspaper layout storage for Hermes AI (HERMES-001).
 *
 * One row per edition in `bd_newspaper_layout`. The layout JSON holds
 * position, size, effect, diagram type, currency ticker and quotation.
 * Article text is NOT stored here; it lives in the `bd_story` post.
 */
declare(strict_types=1);
defined('ABSPATH')||exit;

const BD_NEWSPAPER_RETENTION_DAYS = 90;

function bd_newspaper_table(): string {
    global $wpdb;
    return $wpdb->prefix . 'bd_newspaper_layout';
}

/** Create the table. Safe to call on every load: dbDelta only adds what is missing. */
function bd_newspaper_install(): void {
    global $wpdb;
    if ((string)get_option('bd_newspaper_schema', '') === '1') return;
    require_once ABSPATH . 'wp-admin/includes/upgrade.php';
    $charset = $wpdb->get_charset_collate();
    $table = bd_newspaper_table();
    dbDelta("CREATE TABLE {$table} (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        edition VARCHAR(10) NOT NULL,
        layout_json LONGTEXT NOT NULL,
        created_at DATETIME NOT NULL,
        updated_at DATETIME NOT NULL,
        PRIMARY KEY (id),
        UNIQUE KEY edition (edition)
    ) {$charset};");
    update_option('bd_newspaper_schema', '1', false);
}
add_action('init', 'bd_newspaper_install', 5);

/** Read one layout by edition date. Returns null when none exists. */
function bd_newspaper_get(string $edition): ?array {
    global $wpdb;
    $table = bd_newspaper_table();
    $row = $wpdb->get_row($wpdb->prepare(
        "SELECT edition, layout_json, created_at, updated_at FROM {$table} WHERE edition = %s",
        $edition
    ), ARRAY_A);
    if (!$row) return null;
    $json = json_decode((string)$row['layout_json'], true);
    if (!is_array($json)) $json = [];
    return [
        'edition' => (string)$row['edition'],
        'layout' => $json,
        'created_at' => (string)$row['created_at'],
        'updated_at' => (string)$row['updated_at'],
    ];
}

/** Read the latest layout (most recent edition). Returns null when none exists. */
function bd_newspaper_latest(): ?array {
    global $wpdb;
    $table = bd_newspaper_table();
    $edition = $wpdb->get_var("SELECT edition FROM {$table} ORDER BY edition DESC LIMIT 1");
    if ($edition === null) return null;
    return bd_newspaper_get((string)$edition);
}

/** Write or update a layout for one edition. Returns true on success. */
function bd_newspaper_put(string $edition, array $layout): bool {
    global $wpdb;
    $table = bd_newspaper_table();
    $json = wp_json_encode($layout);
    if ($json === false) return false;
    $now = current_time('mysql');
    $existing = $wpdb->get_var($wpdb->prepare(
        "SELECT id FROM {$table} WHERE edition = %s", $edition
    ));
    if ($existing) {
        $done = $wpdb->update($table, [
            'layout_json' => $json,
            'updated_at' => $now,
        ], ['edition' => $edition], ['%s', '%s'], ['%s']);
    } else {
        $done = $wpdb->insert($table, [
            'edition' => $edition,
            'layout_json' => $json,
            'created_at' => $now,
            'updated_at' => $now,
        ], ['%s', '%s', '%s', '%s']);
    }
    return $done !== false;
}

/** Remove layouts older than the retention window. Returns the deleted count. */
function bd_newspaper_purge_old(?string $today = null): int {
    global $wpdb;
    $today = $today ?? current_time('Y-m-d');
    $cut = gmdate('Y-m-d', strtotime($today . ' 00:00:00 UTC') - BD_NEWSPAPER_RETENTION_DAYS * 86400);
    return (int)$wpdb->query($wpdb->prepare(
        'DELETE FROM ' . bd_newspaper_table() . ' WHERE edition < %s', $cut
    ));
}

/** Validate an edition date string (YYYY-MM-DD). */
function bd_newspaper_valid_edition(string $edition): bool {
    return (bool)preg_match('/^\d{4}-\d{2}-\d{2}$/', $edition);
}
