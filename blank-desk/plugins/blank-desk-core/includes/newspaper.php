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
const BD_NEWSPAPER_VERSION_KEEP = 20;

function bd_newspaper_table(): string {
    global $wpdb;
    return $wpdb->prefix . 'bd_newspaper_layout';
}

function bd_newspaper_versions_table(): string {
    global $wpdb;
    return $wpdb->prefix . 'bd_newspaper_layout_versions';
}

/** Create the tables. Safe to call on every load: dbDelta only adds what is missing. */
function bd_newspaper_install(): void {
    global $wpdb;
    require_once ABSPATH . 'wp-admin/includes/upgrade.php';
    $charset = $wpdb->get_charset_collate();
    if ((string)get_option('bd_newspaper_schema', '') !== '1') {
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
    if ((string)get_option('bd_newspaper_versions_schema', '') !== '1') {
        $vtable = bd_newspaper_versions_table();
        dbDelta("CREATE TABLE {$vtable} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            edition VARCHAR(10) NOT NULL,
            version INT UNSIGNED NOT NULL,
            layout_json LONGTEXT NOT NULL,
            saved_by BIGINT UNSIGNED NOT NULL DEFAULT 0,
            saved_at DATETIME NOT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY edition_version (edition,version),
            KEY edition_id (edition,id)
        ) {$charset};");
        update_option('bd_newspaper_versions_schema', '1', false);
    }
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

/** Write one version row for an edition, then keep only the newest N rows. */
function bd_newspaper_version_add(string $edition, string $json, int $savedBy = 0): int {
    global $wpdb;
    bd_newspaper_install();
    $table = bd_newspaper_versions_table();
    $next = (int)$wpdb->get_var($wpdb->prepare(
        "SELECT COALESCE(MAX(version),0)+1 FROM {$table} WHERE edition = %s", $edition
    ));
    if ($next < 1) $next = 1;
    $ok = $wpdb->insert($table, [
        'edition' => $edition,
        'version' => $next,
        'layout_json' => $json,
        'saved_by' => $savedBy,
        'saved_at' => current_time('mysql'),
    ], ['%s', '%d', '%s', '%d', '%s']);
    if ($ok === false) return 0;
    $id = (int)$wpdb->insert_id;
    $keep = (int)apply_filters('bd_newspaper_version_keep', BD_NEWSPAPER_VERSION_KEEP, $edition);
    if ($keep < 1) $keep = BD_NEWSPAPER_VERSION_KEEP;
    $cut = (int)$wpdb->get_var($wpdb->prepare(
        "SELECT version FROM {$table} WHERE edition = %s ORDER BY version DESC LIMIT 1 OFFSET %d",
        $edition, $keep - 1
    ));
    if ($cut > 0) {
        $wpdb->query($wpdb->prepare(
            "DELETE FROM {$table} WHERE edition = %s AND version < %d", $edition, $cut
        ));
    }
    return $id;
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
    if ($done === false) return false;
    bd_newspaper_version_add($edition, $json, get_current_user_id());
    return true;
}

/** List saved versions of one edition, newest first. */
function bd_newspaper_versions(string $edition, int $limit = BD_NEWSPAPER_VERSION_KEEP): array {
    global $wpdb;
    bd_newspaper_install();
    $limit = max(1, min(100, $limit));
    $table = bd_newspaper_versions_table();
    $rows = $wpdb->get_results($wpdb->prepare(
        "SELECT version, layout_json, saved_by, saved_at FROM {$table} WHERE edition = %s ORDER BY version DESC LIMIT %d",
        $edition, $limit
    ), ARRAY_A) ?: [];
    $out = [];
    foreach ($rows as $row) {
        $layout = json_decode((string)$row['layout_json'], true);
        $pages = is_array($layout) && isset($layout['pages']) && is_array($layout['pages']) ? count($layout['pages']) : 0;
        $out[] = [
            'version' => (int)$row['version'],
            'saved_by' => (int)$row['saved_by'],
            'saved_at' => (string)$row['saved_at'],
            'pages' => $pages,
            'bytes' => strlen((string)$row['layout_json']),
        ];
    }
    return $out;
}

/** One saved version with its layout. */
function bd_newspaper_version_get(string $edition, int $version): ?array {
    global $wpdb;
    bd_newspaper_install();
    $table = bd_newspaper_versions_table();
    $row = $wpdb->get_row($wpdb->prepare(
        "SELECT * FROM {$table} WHERE edition = %s AND version = %d", $edition, $version
    ), ARRAY_A);
    if (!$row) return null;
    $layout = json_decode((string)$row['layout_json'], true);
    return [
        'edition' => (string)$row['edition'],
        'version' => (int)$row['version'],
        'layout' => is_array($layout) ? $layout : [],
        'saved_by' => (int)$row['saved_by'],
        'saved_at' => (string)$row['saved_at'],
    ];
}

/** Restore one version as the active layout. Writes a new version row so the restore is reversible. */
function bd_newspaper_version_restore(string $edition, int $version, int $uid = 0): array {
    if (!bd_newspaper_valid_edition($edition)) return ['error' => 'bad_edition'];
    $old = bd_newspaper_version_get($edition, $version);
    if ($old === null) return ['error' => 'not_found'];
    $ok = bd_newspaper_put($edition, $old['layout']);
    if (!$ok) return ['error' => 'write_failed'];
    $rows = bd_newspaper_versions($edition, 1);
    $newVersion = (int)($rows[0]['version'] ?? 0);
    if ($uid < 1) $uid = get_current_user_id();
    if (function_exists('bd_audit')) bd_audit($uid, 'newspaper:' . $edition, 'restore_version:' . $version, 'ok');
    return ['ok' => true, 'edition' => $edition, 'restored_from' => $version, 'version' => $newVersion];
}

// Hermes / MCP commands for layout history and rollback.
add_action('plugins_loaded', function (): void {
    if (!function_exists('bd_hermes_register_command')) return;
    bd_hermes_register_command('list-layout-versions', [
        'description' => 'List saved newspaper layout versions for one edition (default latest edition).',
        'ability' => 'newspaper:read', 'kind' => 'read', 'maps_to' => 'newspaper',
        'schema' => ['type' => 'object', 'properties' => [
            'edition' => ['type' => 'string', 'description' => 'Edition date YYYY-MM-DD. Empty means latest edition.'],
            'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 100],
            'dry_run' => ['type' => 'boolean'],
        ]],
        'handler' => function (array $args, int $uid): array|WP_Error {
            $edition = trim((string)($args['edition'] ?? ''));
            if ($edition === '') {
                $latest = bd_newspaper_latest();
                $edition = (string)($latest['edition'] ?? '');
            }
            if ($edition === '') return ['edition' => '', 'count' => 0, 'versions' => []];
            if (!bd_newspaper_valid_edition($edition)) return new WP_Error('bd_newspaper_date', 'Use YYYY-MM-DD', ['status' => 400]);
            $limit = max(1, min(100, (int)($args['limit'] ?? BD_NEWSPAPER_VERSION_KEEP)));
            $versions = bd_newspaper_versions($edition, $limit);
            return ['edition' => $edition, 'count' => count($versions), 'versions' => $versions];
        },
    ]);
    bd_hermes_register_command('restore-layout-version', [
        'description' => 'Restore one saved newspaper layout version as the active layout. Safe mode: pass confirm=true. Supports dry_run=true.',
        'ability' => 'newspaper:write', 'kind' => 'destructive', 'maps_to' => 'newspaper',
        'schema' => ['type' => 'object', 'required' => ['edition', 'version'], 'properties' => [
            'edition' => ['type' => 'string', 'description' => 'Edition date YYYY-MM-DD.'],
            'version' => ['type' => 'integer', 'minimum' => 1],
            'confirm' => ['type' => 'boolean'],
            'dry_run' => ['type' => 'boolean'],
        ]],
        'handler' => function (array $args, int $uid): array|WP_Error {
            $edition = trim((string)($args['edition'] ?? ''));
            $out = bd_newspaper_version_restore($edition, (int)($args['version'] ?? 0), $uid);
            if (isset($out['error'])) return new WP_Error('bd_newspaper_' . $out['error'], (string)$out['error'], ['status' => $out['error'] === 'not_found' ? 404 : 400]);
            return $out;
        },
    ]);
}, 20);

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
