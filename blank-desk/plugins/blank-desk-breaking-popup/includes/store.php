<?php
/**
 * Breaking Popup storage and approval queue.
 * Table wp_bd_popup_queue holds every request. Per-desk rules live in the
 * bd_popup_settings option (global defaults plus desk overrides).
 */
declare(strict_types=1);
defined('ABSPATH')||exit;

use EclecticEdition\BlankDesk\BreakingPopup\Model;

function bd_popup_table(): string {
    global $wpdb;
    return $wpdb->prefix . 'bd_popup_queue';
}

function bd_popup_install(): void {
    static $done = false;
    if ($done) return;
    $schema = (string)Model::VERSION;
    global $wpdb;
    $table = bd_popup_table();
    if ((string)get_option('bd_popup_schema', '') === $schema
        && (string)$wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table)) === $table) {
        bd_popup_grant_caps();
        $done = true;
        return;
    }
    require_once ABSPATH . 'wp-admin/includes/upgrade.php';
    $charset = $wpdb->get_charset_collate();
    $sql = "CREATE TABLE $table (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 story_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
 desk VARCHAR(64) NOT NULL DEFAULT '',
 language VARCHAR(16) NOT NULL DEFAULT '',
 tier VARCHAR(20) NOT NULL DEFAULT 'breaking',
 state VARCHAR(20) NOT NULL DEFAULT 'pending',
 requested_by BIGINT UNSIGNED NOT NULL DEFAULT 0,
 requested_source VARCHAR(32) NOT NULL DEFAULT 'manual',
 requested_note TEXT NULL,
 reviewed_by BIGINT UNSIGNED NOT NULL DEFAULT 0,
 reviewed_at DATETIME NULL,
 review_note TEXT NULL,
 expires_at DATETIME NULL,
 shown_at DATETIME NULL,
 dismissed_at DATETIME NULL,
 created_at DATETIME NOT NULL,
 updated_at DATETIME NOT NULL,
 PRIMARY KEY  (id),
 KEY story_state (story_id,state),
 KEY desk_state (desk,language,state),
 KEY state_expires (state,expires_at)
) $charset;";
    dbDelta($sql);
    update_option('bd_popup_schema', $schema, false);
    bd_popup_grant_caps();
    $done = true;
}

function bd_popup_grant_caps(): void {
    $version = (string)Model::VERSION;
    if ((string)get_option('bd_popup_caps_version', '') === $version) return;
    $admin = get_role('administrator');
    if ($admin) {
        $admin->add_cap('bd_manage_popup');
        $admin->add_cap('bd_approve_popup');
    }
    $editor = get_role('editor');
    if ($editor) $editor->add_cap('bd_approve_popup');
    update_option('bd_popup_caps_version', $version, false);
}

function bd_popup_can_manage(int $uid = 0): bool {
    $uid = $uid > 0 ? $uid : get_current_user_id();
    if ($uid < 1) return false;
    return user_can($uid, 'manage_options') || user_can($uid, 'bd_manage_popup');
}

function bd_popup_can_approve(int $uid = 0): bool {
    $uid = $uid > 0 ? $uid : get_current_user_id();
    if ($uid < 1) return false;
    if (user_can($uid, 'manage_options')) return true;
    if (function_exists('bd_ai_can_approve')) return (bool)bd_ai_can_approve($uid);
    if (user_can($uid, 'bd_approve_ai') || user_can($uid, 'bd_approve_popup')) return true;
    if (function_exists('bd_memberships_for')) {
        foreach ((array)bd_memberships_for($uid) as $m) {
            $role = (string)($m['role'] ?? '');
            if (in_array($role, ['chief_editor', 'section_editor', 'network_admin', 'editor'], true)) return true;
        }
    }
    return false;
}

/** Current stored settings structure: defaults and per-desk overrides. */
function bd_popup_settings_store(): array {
    $opt = get_option('bd_popup_settings', []);
    if (!is_array($opt)) $opt = [];
    $rawDefaults = is_array($opt['defaults'] ?? null) ? $opt['defaults'] : [];
    $defaults = Model::applySettings(Model::defaultSettings(), $rawDefaults);
    $desks = [];
    if (is_array($opt['desks'] ?? null)) {
        foreach ($opt['desks'] as $code => $rules) {
            if (!is_array($rules)) continue;
            $code = sanitize_key((string)$code);
            if ($code === '') continue;
            $desks[$code] = Model::onlySettings($rules);
        }
    }
    return ['defaults' => $defaults, 'desks' => $desks];
}

/** Rules for one desk (or the global defaults when desk is empty or unknown). */
function bd_popup_settings(string $desk = ''): array {
    $store = bd_popup_settings_store();
    $out = $store['defaults'];
    $desk = sanitize_key($desk);
    if ($desk !== '' && isset($store['desks'][$desk])) {
        $out = Model::applySettings($out, $store['desks'][$desk]);
    }
    return $out;
}

/** Full settings payload for admin and commands. */
function bd_popup_settings_payload(string $desk = ''): array {
    $desk = sanitize_key($desk);
    $store = bd_popup_settings_store();
    return [
        'desk' => $desk,
        'settings' => bd_popup_settings($desk),
        'defaults' => $store['defaults'],
        'desks' => $store['desks'],
    ];
}

/** Save rules for one desk or for the global defaults. Partial input is kept. */
function bd_popup_save_settings(string $desk, array $input, int $actor = 0, string $source = 'manual'): array|WP_Error {
    $actor = $actor > 0 ? $actor : get_current_user_id();
    if ($actor < 1 || !bd_popup_can_manage($actor)) {
        return new WP_Error('bd_popup_denied', 'You are not allowed to change popup rules', ['status' => 403]);
    }
    $desk = sanitize_key($desk);
    $cleanInput = Model::onlySettings($input);
    if (array_key_exists('allow_level_a_auto_approve', $input) && !array_key_exists('auto_approve_level_a_breaking', $cleanInput)) {
        $cleanInput['auto_approve_level_a_breaking'] = $input['allow_level_a_auto_approve'];
    }
    $bad = Model::validateSettingsInput($cleanInput);
    if ($bad !== null) return new WP_Error('bd_popup_bad_settings', $bad, ['status' => 400]);
    $store = bd_popup_settings_store();
    if ($desk === '') {
        $resolved = Model::applySettings($store['defaults'], $cleanInput);
        $store['defaults'] = $resolved;
    } else {
        $current = Model::applySettings($store['defaults'], $store['desks'][$desk] ?? []);
        $resolved = Model::applySettings($current, $cleanInput);
        $store['desks'][$desk] = $resolved;
    }
    update_option('bd_popup_settings', ['defaults' => $store['defaults'], 'desks' => $store['desks']], false);
    $payload = bd_popup_settings_payload($desk);
    do_action('bd_popup_settings_saved', $desk, $payload['settings'], $actor, $source);
    if (function_exists('bd_audit')) bd_audit($actor, 'popup:settings:' . ($desk !== '' ? $desk : 'defaults'), 'save', 'ok');
    return $payload['settings'];
}

/** Desk list from the Blank Desk editions option, when present. */
function bd_popup_desks(): array {
    $out = [];
    $editions = get_option('bd_editions', []);
    if (!is_array($editions)) return $out;
    foreach ($editions as $edition) {
        if (!is_array($edition)) continue;
        $code = sanitize_key((string)($edition['code'] ?? ''));
        if ($code === '') continue;
        $out[$code] = Model::deskLabel($code, $editions);
    }
    return $out;
}

function bd_popup_desk_label(string $desk): string {
    $editions = get_option('bd_editions', []);
    return Model::deskLabel($desk, is_array($editions) ? $editions : []);
}

/** Story URL through the existing helper chain. */
function bd_popup_story_url(int $story_id): string {
    if ($story_id < 1) return home_url('/');
    if (function_exists('bdnr_story_url_alias')) {
        $url = bdnr_story_url_alias($story_id);
        if (is_string($url) && $url !== '') return $url;
    }
    if (function_exists('bd_story_url')) return (string)bd_story_url($story_id);
    return (string)get_permalink($story_id);
}

/** Importance tier when Story Importance is active and has a record; else ''. */
function bd_popup_importance_tier(int $story_id): string {
    if ($story_id < 1 || !function_exists('bd_importance_get')) return '';
    $rec = bd_importance_get($story_id);
    if (!is_array($rec) || empty($rec['exists'])) return '';
    $tier = (string)($rec['tier'] ?? '');
    return Model::validTier($tier) ? $tier : '';
}

/** Read one queue row as an array, or null. */
function bd_popup_row(int $id): ?array {
    if ($id < 1) return null;
    global $wpdb;
    $row = $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . bd_popup_table() . ' WHERE id=%d', $id), ARRAY_A);
    return is_array($row) ? $row : null;
}

/** Format a queue row with story details for admin, commands and hooks. */
function bd_popup_format_record(array $row): array {
    $id = (int)($row['id'] ?? 0);
    $storyId = (int)($row['story_id'] ?? 0);
    $state = (string)($row['state'] ?? 'pending');
    $expiresAt = (string)($row['expires_at'] ?? '');
    $expired = $state === 'approved' && $expiresAt !== '' && $expiresAt <= gmdate('Y-m-d H:i:s');
    $tier = (string)($row['tier'] ?? 'breaking');
    return [
        'id' => $id,
        'story_id' => $storyId,
        'title' => $storyId > 0 ? (string)get_the_title($storyId) : '',
        'url' => bd_popup_story_url($storyId),
        'desk' => (string)($row['desk'] ?? ''),
        'desk_label' => bd_popup_desk_label((string)($row['desk'] ?? '')),
        'language' => (string)($row['language'] ?? ''),
        'tier' => $tier,
        'tier_label' => (string)(Model::TIERS[$tier] ?? $tier),
        'state' => $state,
        'state_label' => (string)(Model::STATES[$state] ?? $state),
        'requested_by' => (int)($row['requested_by'] ?? 0),
        'requested_source' => (string)($row['requested_source'] ?? 'manual'),
        'requested_note' => (string)($row['requested_note'] ?? ''),
        'reviewed_by' => (int)($row['reviewed_by'] ?? 0),
        'reviewed_at' => (string)($row['reviewed_at'] ?? '') !== '' ? (string)$row['reviewed_at'] : null,
        'review_note' => (string)($row['review_note'] ?? ''),
        'expires_at' => $expiresAt !== '' ? $expiresAt : null,
        'shown_at' => (string)($row['shown_at'] ?? '') !== '' ? (string)$row['shown_at'] : null,
        'dismissed_at' => (string)($row['dismissed_at'] ?? '') !== '' ? (string)$row['dismissed_at'] : null,
        'created_at' => (string)($row['created_at'] ?? ''),
        'updated_at' => (string)($row['updated_at'] ?? ''),
        'expired' => $expired,
    ];
}

/** Read one queue record by id. */
function bd_popup_get(int $id): ?array {
    $row = bd_popup_row($id);
    return $row ? bd_popup_format_record($row) : null;
}

/** Parse a UTC datetime string for storage. Empty input returns ''. Invalid returns false. */
function bd_popup_parse_datetime(string $raw): string|false {
    $raw = trim($raw);
    if ($raw === '') return '';
    try {
        $dt = new DateTime($raw, new DateTimeZone('UTC'));
    } catch (Throwable $e) {
        return false;
    }
    return $dt->format('Y-m-d H:i:s');
}

/** Move approved rows whose expiry time has passed to the expired state. */
function bd_popup_expire_due(): int {
    global $wpdb;
    $now = gmdate('Y-m-d H:i:s');
    $table = bd_popup_table();
    $n = $wpdb->query($wpdb->prepare(
        "UPDATE $table SET state='expired', updated_at=%s WHERE state='approved' AND expires_at IS NOT NULL AND expires_at<>'' AND expires_at<=%s",
        $now, $now
    ));
    return is_numeric($n) ? (int)$n : 0;
}

/** Emit a popup webhook event when Blank Desk Automation is active. */
function bd_popup_emit_event(string $event, array $payload): int {
    if (!function_exists('bd_event_emit')) return 0;
    return (int)bd_event_emit($event, $payload);
}

/**
 * Create a popup request for one story. A request goes to the pending queue
 * unless the desk rule allows a level A breaking request to show at once.
 */
function bd_popup_request(int $story_id, array $input = [], int $actor = 0, string $source = 'manual'): array|WP_Error {
    $actor = $actor > 0 ? $actor : get_current_user_id();
    if ($actor < 1) return new WP_Error('bd_popup_denied', 'Login required', ['status' => 403]);
    if ($story_id < 1 || !get_post($story_id)) {
        return new WP_Error('bd_popup_no_story', 'Story not found', ['status' => 404]);
    }
    $post = get_post($story_id);
    if (!$post || in_array($post->post_type, ['revision', 'attachment', 'nav_menu_item'], true) || wp_is_post_revision($story_id)) {
        return new WP_Error('bd_popup_no_story', 'Story not found', ['status' => 404]);
    }
    if ($post->post_status !== 'publish') {
        return new WP_Error('bd_popup_not_published', 'Story must be published before a popup request', ['status' => 409]);
    }
    $desk = isset($input['desk']) && trim((string)$input['desk']) !== ''
        ? sanitize_key((string)$input['desk'])
        : sanitize_key((string)get_post_meta($story_id, 'bd_edition', true));
    $language = isset($input['language']) && trim((string)$input['language']) !== ''
        ? sanitize_key((string)$input['language'])
        : sanitize_key((string)get_post_meta($story_id, 'bd_language', true));
    if ($desk === '') $desk = 'global';
    if ($language === '') $language = 'en';

    $tier = bd_popup_importance_tier($story_id);
    if ($tier === '' && isset($input['tier']) && Model::validTier((string)$input['tier'])) {
        $tier = (string)$input['tier'];
    }
    if ($tier === '') $tier = 'breaking';

    $settings = bd_popup_settings($desk);
    if (empty($settings['enabled'])) {
        return new WP_Error('bd_popup_disabled', 'Popup is turned off for this desk', ['status' => 409]);
    }
    if (!Model::meetsMinimumTier($tier, (string)$settings['min_tier'])) {
        return new WP_Error('bd_popup_tier_low', 'Story tier is below the desk minimum tier', ['status' => 409]);
    }

    bd_popup_expire_due();
    global $wpdb;
    $table = bd_popup_table();
    $existing = $wpdb->get_row($wpdb->prepare(
        "SELECT * FROM $table WHERE story_id=%d AND state IN ('pending','approved') ORDER BY id DESC LIMIT 1",
        $story_id
    ), ARRAY_A);
    if (is_array($existing)) {
        if ((string)$existing['state'] === 'pending') {
            return new WP_Error('bd_popup_exists', 'A popup request for this story is already pending', ['status' => 409]);
        }
        $exp = (string)($existing['expires_at'] ?? '');
        if ($exp === '' || $exp > gmdate('Y-m-d H:i:s')) {
            return new WP_Error('bd_popup_exists', 'An approved popup for this story is already active', ['status' => 409]);
        }
    }

    $expires = '';
    if (isset($input['expires_at']) && trim((string)$input['expires_at']) !== '') {
        $parsed = bd_popup_parse_datetime((string)$input['expires_at']);
        if ($parsed === false) return new WP_Error('bd_popup_bad_expiry', 'expires_at is not a valid date', ['status' => 400]);
        $expires = (string)$parsed;
    }

    $level = strtoupper(trim((string)($input['role_level'] ?? $input['level'] ?? '')));
    $roleKey = sanitize_key((string)($input['role_key'] ?? ''));
    if ($level === '' && $roleKey !== '' && function_exists('bd_ai_role_get')) {
        $role = bd_ai_role_get($roleKey);
        if (is_array($role) && !empty($role['level'])) $level = strtoupper((string)$role['level']);
    }
    $auto = Model::shouldAutoApprove($settings, $tier, $level);

    $now = gmdate('Y-m-d H:i:s');
    if ($auto && $expires === '') {
        $expires = gmdate('Y-m-d H:i:s', time() + ((int)$settings['expiry_minutes'] * 60));
    }
    $note = isset($input['note']) ? sanitize_textarea_field((string)$input['note']) : '';
    $source = sanitize_key($source) ?: 'manual';
    $ok = $wpdb->insert($table, [
        'story_id' => $story_id,
        'desk' => $desk,
        'language' => $language,
        'tier' => $tier,
        'state' => $auto ? 'approved' : 'pending',
        'requested_by' => $actor,
        'requested_source' => $source,
        'requested_note' => $note,
        'reviewed_by' => $auto ? $actor : 0,
        'reviewed_at' => $auto ? $now : null,
        'review_note' => $auto ? 'Auto-approved level A breaking request' : '',
        'expires_at' => $expires !== '' ? $expires : null,
        'shown_at' => null,
        'dismissed_at' => null,
        'created_at' => $now,
        'updated_at' => $now,
    ]);
    if (!$ok) return new WP_Error('bd_popup_save', 'Could not save the popup request', ['status' => 500]);
    $id = (int)$wpdb->insert_id;
    $record = bd_popup_get($id);
    if (!$record) return new WP_Error('bd_popup_save', 'Could not read the popup request', ['status' => 500]);
    do_action('bd_popup_requested', $record, $auto ? 'auto' : $source);
    if ($auto) do_action('bd_popup_approved', $record, $actor, 'auto');
    bd_popup_emit_event('popup.requested', [
        'popup_id' => $id,
        'story_id' => $story_id,
        'desk' => $desk,
        'language' => $language,
        'tier' => $tier,
        'state' => $record['state'],
        'auto_approved' => $auto,
        'expires_at' => $record['expires_at'],
        'title' => $record['title'],
        'url' => $record['url'],
    ]);
    if (function_exists('bd_audit')) bd_audit($actor, 'popup:' . $id, 'request', 'ok');
    return $record;
}

/** Approve one pending request and set its expiry (UTC). */
function bd_popup_approve(int $id, int $actor, string $expires_at = '', string $note = ''): array|WP_Error {
    $actor = $actor > 0 ? $actor : get_current_user_id();
    if ($actor < 1 || !bd_popup_can_approve($actor)) {
        return new WP_Error('bd_popup_denied', 'You are not allowed to approve popup requests', ['status' => 403]);
    }
    $row = bd_popup_row($id);
    if (!$row) return new WP_Error('bd_popup_not_found', 'Popup request not found', ['status' => 404]);
    if ((string)$row['state'] !== 'pending') {
        return new WP_Error('bd_popup_bad_state', 'Only pending requests can be approved', ['status' => 409]);
    }
    $expires = '';
    if (trim($expires_at) !== '') {
        $parsed = bd_popup_parse_datetime($expires_at);
        if ($parsed === false) return new WP_Error('bd_popup_bad_expiry', 'expires_at is not a valid date', ['status' => 400]);
        $expires = (string)$parsed;
    } else {
        $settings = bd_popup_settings((string)$row['desk']);
        $expires = gmdate('Y-m-d H:i:s', time() + ((int)$settings['expiry_minutes'] * 60));
    }
    global $wpdb;
    $now = gmdate('Y-m-d H:i:s');
    $ok = $wpdb->update(bd_popup_table(), [
        'state' => 'approved',
        'reviewed_by' => $actor,
        'reviewed_at' => $now,
        'review_note' => sanitize_textarea_field($note),
        'expires_at' => $expires,
        'updated_at' => $now,
    ], ['id' => $id]);
    if ($ok === false) return new WP_Error('bd_popup_save', 'Could not approve the popup request', ['status' => 500]);
    $record = bd_popup_get($id);
    if (!$record) return new WP_Error('bd_popup_save', 'Could not read the popup request', ['status' => 500]);
    do_action('bd_popup_approved', $record, $actor, 'editor');
    if (function_exists('bd_audit')) bd_audit($actor, 'popup:' . $id, 'approve', 'ok');
    return $record;
}

/** Reject one pending request. */
function bd_popup_reject(int $id, int $actor, string $note = ''): array|WP_Error {
    $actor = $actor > 0 ? $actor : get_current_user_id();
    if ($actor < 1 || !bd_popup_can_approve($actor)) {
        return new WP_Error('bd_popup_denied', 'You are not allowed to reject popup requests', ['status' => 403]);
    }
    $row = bd_popup_row($id);
    if (!$row) return new WP_Error('bd_popup_not_found', 'Popup request not found', ['status' => 404]);
    if ((string)$row['state'] !== 'pending') {
        return new WP_Error('bd_popup_bad_state', 'Only pending requests can be rejected', ['status' => 409]);
    }
    global $wpdb;
    $now = gmdate('Y-m-d H:i:s');
    $ok = $wpdb->update(bd_popup_table(), [
        'state' => 'rejected',
        'reviewed_by' => $actor,
        'reviewed_at' => $now,
        'review_note' => sanitize_textarea_field($note),
        'updated_at' => $now,
    ], ['id' => $id]);
    if ($ok === false) return new WP_Error('bd_popup_save', 'Could not reject the popup request', ['status' => 500]);
    $record = bd_popup_get($id);
    if (!$record) return new WP_Error('bd_popup_save', 'Could not read the popup request', ['status' => 500]);
    do_action('bd_popup_rejected', $record, $actor, $note);
    if (function_exists('bd_audit')) bd_audit($actor, 'popup:' . $id, 'reject', 'ok');
    return $record;
}

/** Cancel one pending or approved request. */
function bd_popup_cancel(int $id, int $actor = 0, string $note = ''): array|WP_Error {
    $actor = $actor > 0 ? $actor : get_current_user_id();
    if ($actor < 1) return new WP_Error('bd_popup_denied', 'Login required', ['status' => 403]);
    $row = bd_popup_row($id);
    if (!$row) return new WP_Error('bd_popup_not_found', 'Popup request not found', ['status' => 404]);
    $mayCancel = bd_popup_can_approve($actor) || (int)$row['requested_by'] === $actor || user_can($actor, 'manage_options');
    if (!$mayCancel) return new WP_Error('bd_popup_denied', 'You are not allowed to cancel this popup request', ['status' => 403]);
    if (!in_array((string)$row['state'], ['pending', 'approved'], true)) {
        return new WP_Error('bd_popup_bad_state', 'Only pending or approved requests can be cancelled', ['status' => 409]);
    }
    global $wpdb;
    $now = gmdate('Y-m-d H:i:s');
    $ok = $wpdb->update(bd_popup_table(), [
        'state' => 'cancelled',
        'reviewed_by' => $actor,
        'reviewed_at' => $now,
        'review_note' => sanitize_textarea_field($note),
        'updated_at' => $now,
    ], ['id' => $id]);
    if ($ok === false) return new WP_Error('bd_popup_save', 'Could not cancel the popup request', ['status' => 500]);
    $record = bd_popup_get($id);
    if (!$record) return new WP_Error('bd_popup_save', 'Could not read the popup request', ['status' => 500]);
    do_action('bd_popup_cancelled', $record, $actor, $note);
    if (function_exists('bd_audit')) bd_audit($actor, 'popup:' . $id, 'cancel', 'ok');
    return $record;
}

/** Cancel the newest pending or approved request for one story. */
function bd_popup_cancel_for_story(int $story_id, int $actor = 0, string $note = ''): array|WP_Error {
    global $wpdb;
    $id = (int)$wpdb->get_var($wpdb->prepare(
        'SELECT id FROM ' . bd_popup_table() . " WHERE story_id=%d AND state IN ('pending','approved') ORDER BY id DESC LIMIT 1",
        $story_id
    ));
    if ($id < 1) return new WP_Error('bd_popup_not_found', 'No active popup request for this story', ['status' => 404]);
    return bd_popup_cancel($id, $actor, $note);
}

/** List queue records with filters. */
function bd_popup_list(array $args = []): array {
    bd_popup_expire_due();
    global $wpdb;
    $table = bd_popup_table();
    $where = ['1=1'];
    $params = [];
    if (!empty($args['id'])) {
        $where[] = 'id=%d';
        $params[] = (int)$args['id'];
    }
    if (!empty($args['story_id'])) {
        $where[] = 'story_id=%d';
        $params[] = (int)$args['story_id'];
    }
    if (isset($args['desk']) && trim((string)$args['desk']) !== '') {
        $where[] = 'desk=%s';
        $params[] = sanitize_key((string)$args['desk']);
    }
    if (isset($args['language']) && trim((string)$args['language']) !== '') {
        $where[] = 'language=%s';
        $params[] = sanitize_key((string)$args['language']);
    }
    if (isset($args['tier']) && Model::validTier((string)$args['tier'])) {
        $where[] = 'tier=%s';
        $params[] = (string)$args['tier'];
    }
    if (isset($args['state']) && Model::validState((string)$args['state'])) {
        $where[] = 'state=%s';
        $params[] = (string)$args['state'];
    }
    if (!empty($args['pending_only'])) {
        $where[] = "state='pending'";
    }
    if (!empty($args['active_only'])) {
        $where[] = "state IN ('pending','approved')";
    }
    if (!empty($args['history_only'])) {
        $where[] = "state<>'pending'";
    }
    if (!empty($args['days'])) {
        $days = max(1, min(365, (int)$args['days']));
        $where[] = 'created_at>=%s';
        $params[] = gmdate('Y-m-d H:i:s', time() - $days * 86400);
    }
    $limit = isset($args['limit']) ? (int)$args['limit'] : 50;
    $limit = max(1, min(200, $limit));
    $sql = "SELECT * FROM $table WHERE " . implode(' AND ', $where) . " ORDER BY id DESC LIMIT %d";
    $params[] = $limit;
    $rows = $wpdb->get_results($wpdb->prepare($sql, $params), ARRAY_A) ?: [];
    $out = [];
    foreach ($rows as $row) $out[] = bd_popup_format_record($row);
    return $out;
}

/** Queue counts by state for the admin cards. */
function bd_popup_counts(): array {
    bd_popup_expire_due();
    global $wpdb;
    $rows = $wpdb->get_results('SELECT state, COUNT(*) AS n FROM ' . bd_popup_table() . ' GROUP BY state', ARRAY_A) ?: [];
    $out = array_fill_keys(array_keys(Model::STATES), 0);
    foreach ($rows as $r) $out[(string)$r['state']] = (int)$r['n'];
    $out['total'] = array_sum($out);
    return $out;
}

/** Newest approved, unexpired popup for one story, or null. */
function bd_popup_active_for_story(int $story_id): ?array {
    if ($story_id < 1) return null;
    global $wpdb;
    $now = gmdate('Y-m-d H:i:s');
    $row = $wpdb->get_row($wpdb->prepare(
        'SELECT * FROM ' . bd_popup_table() . " WHERE story_id=%d AND state='approved' AND (expires_at IS NULL OR expires_at='' OR expires_at>%s) ORDER BY id DESC LIMIT 1",
        $story_id, $now
    ), ARRAY_A);
    return is_array($row) ? bd_popup_format_record($row) : null;
}

/**
 * Record a reader-side popup event (shown or dismissed) and emit the webhook
 * event. Only approved requests for their own published story accept events.
 */
function bd_popup_record_event(int $popup_id, int $story_id, string $event): array|WP_Error {
    $event = strtolower(trim($event));
    if (!in_array($event, ['shown', 'dismissed'], true)) {
        return new WP_Error('bd_popup_bad_event', 'Event must be shown or dismissed', ['status' => 400]);
    }
    $row = bd_popup_row($popup_id);
    if (!$row) return new WP_Error('bd_popup_not_found', 'Popup request not found', ['status' => 404]);
    if ((int)$row['story_id'] !== $story_id) {
        return new WP_Error('bd_popup_story_mismatch', 'Story does not match the popup request', ['status' => 400]);
    }
    if ((string)$row['state'] !== 'approved') {
        return new WP_Error('bd_popup_bad_state', 'Only approved popups accept reader events', ['status' => 409]);
    }
    $expires = (string)($row['expires_at'] ?? '');
    if ($event === 'shown' && $expires !== '' && $expires <= gmdate('Y-m-d H:i:s')) {
        return new WP_Error('bd_popup_expired', 'Popup has expired', ['status' => 409]);
    }
    $post = get_post($story_id);
    if (!$post || $post->post_status !== 'publish') {
        return new WP_Error('bd_popup_not_published', 'Story is not published', ['status' => 409]);
    }
    global $wpdb;
    $now = gmdate('Y-m-d H:i:s');
    $data = ['updated_at' => $now];
    if ($event === 'shown' && (string)($row['shown_at'] ?? '') === '') $data['shown_at'] = $now;
    if ($event === 'dismissed' && (string)($row['dismissed_at'] ?? '') === '') $data['dismissed_at'] = $now;
    $wpdb->update(bd_popup_table(), $data, ['id' => $popup_id]);
    $record = bd_popup_get($popup_id);
    if (!$record) return new WP_Error('bd_popup_not_found', 'Popup request not found', ['status' => 404]);
    bd_popup_emit_event('popup.' . $event, [
        'popup_id' => $popup_id,
        'story_id' => $story_id,
        'desk' => $record['desk'],
        'language' => $record['language'],
        'tier' => $record['tier'],
        'title' => $record['title'],
        'url' => $record['url'],
        'occurred_at' => $now,
    ]);
    do_action('bd_popup_' . $event, $record);
    return $record;
}
