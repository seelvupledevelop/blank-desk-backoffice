<?php
/**
 * Front-page pins, the automatic mix schedule and Hermes cron jobs.
 *
 * A pin puts one story at the top of a desk front page for a limited time.
 * Each pin has a desk, a language, a rank, a reason and an expiry. At most two
 * pins are active for one desk and language at a time.
 */
declare(strict_types=1);
defined('ABSPATH')||exit;

const BD_PIN_SCHEMA = '2';
const BD_PIN_MAX_PER_SCOPE = 2;
const BD_PIN_MAX_PER_SECTION = 3;
const BD_PIN_DEFAULT_HOURS = 6;
const BD_PIN_MAX_HOURS = 24;

function bd_pin_table(): string {
    global $wpdb;
    return $wpdb->prefix.'bd_story_pins';
}

function bd_pin_reasons(): array {
    return ['major_development','public_safety','local_impact','official_decision','correction','ongoing_live'];
}

/** Canonical section keys shared with the theme section pages. */
function bd_pin_section_keys(): array {
    return ['world','public-life','economy','culture','opinion','science','sport'];
}

/** Normalize a section name, segment or theme key to the canonical key. */
function bd_pin_section_key(string $raw): string {
    $raw = strtolower(trim($raw));
    if ($raw === '') { return ''; }
    $raw = str_replace(['_',' '], '-', $raw);
    $raw = trim(preg_replace('/-+/', '-', $raw) ?? $raw, '-');
    $map = [
        'world' => 'world', 'world-news' => 'world', 'global' => 'world', 'global-politics' => 'world',
        'foreign-policy' => 'world', 'politics' => 'world', 'international' => 'world', 'geopolitics' => 'world',
        'public-life' => 'public-life', 'publiclife' => 'public-life', 'local' => 'public-life',
        'city' => 'public-life', 'society' => 'public-life', 'metro' => 'public-life',
        'economy' => 'economy', 'business' => 'economy', 'markets' => 'economy', 'market' => 'economy',
        'stocks' => 'economy', 'crypto' => 'economy', 'finance' => 'economy',
        'culture' => 'culture', 'arts' => 'culture', 'interviews' => 'culture', 'interview' => 'culture',
        'opinion' => 'opinion', 'editorial' => 'opinion', 'columns' => 'opinion',
        'science' => 'science', 'tech' => 'science', 'technology' => 'science', 'health' => 'science',
        'sport' => 'sport', 'sports' => 'sport', 'football' => 'sport',
    ];
    return $map[$raw] ?? '';
}

/** Canonical section of one story, or empty when it is unknown. */
function bd_pin_section_of_story(int $story_id): string {
    return bd_pin_section_key((string) get_post_meta($story_id, 'bd_primary_section', true));
}

/** Maximum active pins for a scope. Front pages hold two, sections hold three. */
function bd_pin_max_for_section(string $section): int {
    return $section === '' ? BD_PIN_MAX_PER_SCOPE : BD_PIN_MAX_PER_SECTION;
}

function bd_pin_install(): void {
    static $done = false;
    if ($done) return;
    global $wpdb;
    $table = bd_pin_table();
    if ((string) get_option('bd_pin_schema', '') === BD_PIN_SCHEMA
        && (string) $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table)) === $table) {
        $done = true;
        return;
    }
    require_once ABSPATH.'wp-admin/includes/upgrade.php';
    $charset = $wpdb->get_charset_collate();
    dbDelta("CREATE TABLE {$table} (
      id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
      story_id BIGINT UNSIGNED NOT NULL,
      desk VARCHAR(64) NOT NULL DEFAULT '',
      language VARCHAR(16) NOT NULL DEFAULT '',
      section VARCHAR(32) NOT NULL DEFAULT '',
      pin_rank SMALLINT UNSIGNED NOT NULL DEFAULT 1,
      reason VARCHAR(40) NOT NULL DEFAULT '',
      source VARCHAR(20) NOT NULL DEFAULT 'hermes',
      created_by BIGINT UNSIGNED NOT NULL DEFAULT 0,
      created_at DATETIME NOT NULL,
      expires_at DATETIME NOT NULL,
      active TINYINT(1) NOT NULL DEFAULT 1,
      PRIMARY KEY  (id),
      KEY scope_active (desk,language,section,active,pin_rank),
      KEY story_scope (story_id,desk,language,section,active),
      KEY expires (active,expires_at)
    ) {$charset};");
    // Upgrade older tables that were created before section scopes existed.
    $hasSection = $wpdb->get_var($wpdb->prepare("SHOW COLUMNS FROM {$table} LIKE %s", 'section'));
    if (!$hasSection) {
        $wpdb->query("ALTER TABLE {$table} ADD COLUMN section VARCHAR(32) NOT NULL DEFAULT '' AFTER language, ADD KEY scope_active (desk,language,section,active,pin_rank)");
    }
    update_option('bd_pin_schema', BD_PIN_SCHEMA, false);
    $done = true;
}

function bd_pin_now(): string {
    return gmdate('Y-m-d H:i:s');
}

/** Deactivate expired pins and pins whose story is unpublished or changed scope. */
function bd_pin_cleanup(): int {
    global $wpdb;
    bd_pin_install();
    $table = bd_pin_table();
    $n = (int) $wpdb->query($wpdb->prepare(
        "UPDATE {$table} SET active=0 WHERE active=1 AND expires_at<=%s",
        bd_pin_now()
    ));
    $rows = $wpdb->get_results("SELECT id,story_id,desk,language,section FROM {$table} WHERE active=1", ARRAY_A) ?: [];
    foreach ($rows as $row) {
        $sid = (int) $row['story_id'];
        $post = get_post($sid);
        $ok = $post && $post->post_type === 'bd_story' && $post->post_status === 'publish';
        if ($ok) {
            $desk = strtolower((string) get_post_meta($sid, 'bd_edition', true));
            $lang = strtolower((string) get_post_meta($sid, 'bd_language', true));
            $pinDesk = strtolower((string) $row['desk']);
            $deskOk = ($desk === $pinDesk);
            if (!$deskOk && $desk === 'global' && function_exists('bd_story_local_desks')) {
                $deskOk = in_array($pinDesk, array_map('strtolower', bd_story_local_desks($sid)), true);
            }
            if (!$deskOk || $lang !== strtolower((string) $row['language'])) { $ok = false; }
            $pinSection = (string) ($row['section'] ?? '');
            if ($ok && $pinSection !== '' && bd_pin_section_of_story($sid) !== $pinSection) { $ok = false; }
        }
        if (!$ok) {
            $wpdb->update($table, ['active' => 0], ['id' => (int) $row['id']]);
            $n++;
        }
    }
    return $n;
}

/** List active pins, ordered by desk, language and rank. */
function bd_pin_list(array $args = []): array {
    global $wpdb;
    bd_pin_install();
    bd_pin_cleanup();
    $where = ['active=1'];
    $params = [];
    if (isset($args['desk']) && $args['desk'] !== '') { $where[] = 'desk=%s'; $params[] = strtolower((string) $args['desk']); }
    if (isset($args['language']) && $args['language'] !== '') { $where[] = 'language=%s'; $params[] = strtolower((string) $args['language']); }
    if (!empty($args['all_sections'])) {
        // No section filter: list front-page and section pins together.
    } elseif (isset($args['section']) && (string) $args['section'] !== '') {
        $where[] = 'section=%s'; $params[] = bd_pin_section_key((string) $args['section']);
    } else {
        $where[] = "section=''";
    }
    if (!empty($args['story_id'])) { $where[] = 'story_id=%d'; $params[] = (int) $args['story_id']; }
    $sql = 'SELECT * FROM '.bd_pin_table().' WHERE '.implode(' AND ', $where).' ORDER BY desk, language, section, pin_rank, id';
    $rows = $params ? $wpdb->get_results($wpdb->prepare($sql, $params), ARRAY_A) : $wpdb->get_results($sql, ARRAY_A);
    $out = [];
    foreach ((array) $rows as $row) {
        $id = (int) $row['story_id'];
        $post = get_post($id);
        if (!$post || $post->post_status !== 'publish') { continue; }
        $row['story_id'] = $id;
        $row['section'] = (string) ($row['section'] ?? '');
        $row['pin_rank'] = (int) $row['pin_rank'];
        $row['title'] = get_the_title($id);
        $row['status'] = $post->post_status;
        $url = (string) get_permalink($id);
        if (function_exists('bdnr_story_url_alias')) {
            try { $u = bdnr_story_url_alias($id); if (is_string($u) && $u !== '') { $url = $u; } } catch (Throwable $e) { /* fall back */ }
        }
        if ($url === (string) get_permalink($id) && function_exists('bd_story_url')) {
            try { $u = bd_story_url($id); if (is_string($u) && $u !== '') { $url = $u; } } catch (Throwable $e) { /* fall back to permalink */ }
        }
        $row['url'] = $url;
        $out[] = $row;
    }
    return $out;
}

/**
 * Pin one published story to the top of its desk front page.
 *
 * @param array{desk?:string,language?:string,pin_rank?:int,reason?:string,expires_at?:string} $args
 * @return array<string,mixed>|WP_Error
 */
function bd_pin_set(int $story_id, array $args = [], int $actor = 0, string $source = 'hermes') {
    bd_pin_install();
    $post = get_post($story_id);
    if (!$post || $post->post_type !== 'bd_story') {
        return new WP_Error('bd_pin_no_story', 'Story not found.', ['status' => 404]);
    }
    if ($post->post_status !== 'publish') {
        return new WP_Error('bd_pin_not_published', 'Only published stories can be pinned.', ['status' => 400]);
    }
    $desk = strtolower($args['desk'] ?? (string) get_post_meta($story_id, 'bd_edition', true));
    $language = strtolower($args['language'] ?? (string) get_post_meta($story_id, 'bd_language', true));
    if ($desk === '' || $language === '') {
        return new WP_Error('bd_pin_no_scope', 'The story needs a desk and a language.', ['status' => 400]);
    }
    // The story must belong to the requested desk and language.
    $ownDesk = strtolower((string) get_post_meta($story_id, 'bd_edition', true));
    $ownLang = strtolower((string) get_post_meta($story_id, 'bd_language', true));
    if ($ownDesk !== '' && $ownDesk !== $desk) {
        $assigned = ($ownDesk === 'global' && function_exists('bd_story_local_desks')) ? array_map('strtolower', bd_story_local_desks($story_id)) : [];
        if (!in_array($desk, $assigned, true)) {
            return new WP_Error('bd_pin_wrong_desk', 'The story is not from this desk.', ['status' => 400]);
        }
    }
    if ($ownLang !== '' && $ownLang !== $language) {
        return new WP_Error('bd_pin_wrong_language', 'The story is not in this language.', ['status' => 400]);
    }
    $reason = sanitize_key((string) ($args['reason'] ?? ''));
    if (!in_array($reason, bd_pin_reasons(), true)) {
        return new WP_Error('bd_pin_bad_reason', 'Reason must be one of: '.implode(', ', bd_pin_reasons()).'.', ['status' => 400]);
    }
    $rawSection = (string) ($args['section'] ?? '');
    $section = bd_pin_section_key($rawSection);
    if ($rawSection !== '' && $section === '') {
        return new WP_Error('bd_pin_bad_section', 'Section must be one of: '.implode(', ', bd_pin_section_keys()).'.', ['status' => 400]);
    }
    if ($section !== '' && bd_pin_section_of_story($story_id) !== $section) {
        return new WP_Error('bd_pin_wrong_section', 'The story is not in this section.', ['status' => 400]);
    }
    $maxRank = bd_pin_max_for_section($section);
    $rank = (int) ($args['pin_rank'] ?? 1);
    if ($rank < 1 || $rank > $maxRank) { $rank = 1; }
    $now = time();
    $expiresRaw = trim((string) ($args['expires_at'] ?? ''));
    if ($expiresRaw === '') {
        $expires = gmdate('Y-m-d H:i:s', $now + BD_PIN_DEFAULT_HOURS * 3600);
    } else {
        $parsed = function_exists('bd_importance_parse_datetime') ? bd_importance_parse_datetime($expiresRaw) : gmdate('Y-m-d H:i:s', strtotime($expiresRaw));
        if ($parsed === false || $parsed === '') {
            return new WP_Error('bd_pin_bad_expiry', 'expires_at must be a date and time.', ['status' => 400]);
        }
        if (strtotime($parsed.' UTC') <= $now) {
            return new WP_Error('bd_pin_expired', 'expires_at must be in the future.', ['status' => 400]);
        }
        $max = gmdate('Y-m-d H:i:s', $now + BD_PIN_MAX_HOURS * 3600);
        $expires = ($parsed > $max) ? $max : $parsed;
    }

    global $wpdb;
    $table = bd_pin_table();
    bd_pin_cleanup();
    // One active pin per story in one scope: replace it.
    $wpdb->query($wpdb->prepare(
        "UPDATE {$table} SET active=0 WHERE story_id=%d AND desk=%s AND language=%s AND section=%s AND active=1",
        $story_id, $desk, $language, $section
    ));
    // Keep at most the allowed number of active pins in the scope.
    $active = $wpdb->get_results($wpdb->prepare(
        "SELECT id,pin_rank,source FROM {$table} WHERE desk=%s AND language=%s AND section=%s AND active=1 ORDER BY pin_rank, id",
        $desk, $language, $section
    ), ARRAY_A);
    $active = is_array($active) ? $active : [];
    $newSource = sanitize_key($source) ?: 'hermes';
    // A human pin beats a Hermes pin with the same rank. Hermes moves to the
    // other free rank, or stops when all ranks are held by humans.
    $sameRank = null;
    foreach ($active as $row) {
        if ((int) $row['pin_rank'] === $rank) { $sameRank = $row; break; }
    }
    if ($sameRank && $newSource !== 'human' && ($sameRank['source'] ?? '') === 'human') {
        $free = null;
        for ($r = 1; $r <= $maxRank; $r++) {
            if ($r === $rank) { continue; }
            $occupied = false;
            foreach ($active as $row) { if ((int) $row['pin_rank'] === $r) { $occupied = true; break; } }
            if (!$occupied) { $free = $r; break; }
        }
        if ($free === null) {
            return new WP_Error('bd_pin_human_rank', 'A human pin already holds this rank.', ['status' => 409]);
        }
        $rank = $free;
    }
    // A new pin with the same rank replaces the older pin at that rank.
    foreach ($active as $row) {
        if ((int) $row['pin_rank'] === $rank) {
            $wpdb->update($table, ['active' => 0], ['id' => (int) $row['id']]);
        }
    }
    $active = array_values(array_filter($active, fn($r) => (int) $r['pin_rank'] !== $rank));
    while (count($active) >= $maxRank) {
        $drop = array_pop($active);
        $wpdb->update($table, ['active' => 0], ['id' => (int) $drop['id']]);
    }
    $ok = $wpdb->insert($table, [
        'story_id' => $story_id,
        'desk' => $desk,
        'language' => $language,
        'section' => $section,
        'pin_rank' => $rank,
        'reason' => $reason,
        'source' => sanitize_key($source) ?: 'hermes',
        'created_by' => $actor,
        'created_at' => bd_pin_now(),
        'expires_at' => $expires,
        'active' => 1,
    ]);
    if (!$ok) {
        return new WP_Error('bd_pin_db', 'Could not save the pin.', ['status' => 500]);
    }
    $id = (int) $wpdb->insert_id;
    if (function_exists('bd_audit')) {
        bd_audit($actor, 'pin:'.$story_id, substr('pin_set:'.$desk.':'.$language.':'.$section.':'.$rank.':'.$reason, 0, 64), 'ok');
    }
    do_action('bd_pin_changed', $story_id, $desk, $language, 'set');
    return ['id' => $id, 'story_id' => $story_id, 'desk' => $desk, 'language' => $language, 'section' => $section, 'pin_rank' => $rank, 'reason' => $reason, 'source' => $source, 'expires_at' => $expires];
}

/** Remove active pins for one story in one scope (front page by default, or one section). */
function bd_pin_clear(int $story_id, string $desk = '', string $language = '', int $actor = 0, string $section = '*'): int {
    global $wpdb;
    bd_pin_install();
    $table = bd_pin_table();
    $section = ($section === '*') ? '*' : bd_pin_section_key($section);
    $sql = "UPDATE {$table} SET active=0 WHERE story_id=%d AND active=1";
    $params = [$story_id];
    if ($desk !== '' && $language !== '') {
        $sql .= ' AND desk=%s AND language=%s';
        $params[] = strtolower($desk);
        $params[] = strtolower($language);
    }
    if ($section !== '*') {
        $sql .= ' AND section=%s';
        $params[] = $section;
    } elseif ($desk === '' || $language === '') {
        // No section flag: keep the old clear-story-pin behaviour for front pages only.
        $sql .= " AND section=''";
    }
    $n = $wpdb->query($wpdb->prepare($sql, $params));
    if (function_exists('bd_audit')) {
        bd_audit($actor, 'pin:'.$story_id, 'pin_clear', 'ok');
    }
    do_action('bd_pin_changed', $story_id, $desk, $language, 'clear');
    return (int) $n;
}

/* ---------------- scoring and scheduled curate ---------------- */

/** Deterministic score for one story (0-100). Uses the shared rule engine. */
function bd_curate_score(int $story_id): int {
    $post = get_post($story_id);
    if (!$post) return 0;
    if (function_exists('bd_importance_rule_input_for_story')) {
        $input = bd_importance_rule_input_for_story($story_id);
        if ($input !== []) {
            try {
                $scored = \EclecticEdition\BlankDesk\StoryImportance\ScoreEngine::score($input);
                return (int) ($scored['overall_score'] ?? 0);
            } catch (\InvalidArgumentException $e) {
                // Fall through to the legacy formula only when metadata is unusable.
            }
        }
    }
    $ageH = max(0, (time() - (int) get_post_time('U', true, $story_id)) / 3600);
    $score = (int) round(100 * exp(-$ageH / 36));
    if (strtolower((string) get_post_meta($story_id, 'bd_edition', true)) !== 'global') $score += 6;
    return max(0, min(100, $score));
}

function bd_curate_tier(int $score): string {
    if ($score >= 80) return 'breaking';
    if ($score >= 60) return 'important';
    if ($score >= 35) return 'notable';
    return 'routine';
}

/** Model readiness for curate runs. The newsroom worker writes these options. */
function bd_curate_model_ready(): array {
    $filtered = apply_filters('bd_curate_model_ready', null);
    if (is_array($filtered)) {
        return ['ready' => !empty($filtered['ready']), 'detail' => (string) ($filtered['detail'] ?? '')];
    }
    $opt = get_option('bd_hermes_model_ready', null);
    if ($opt !== null && $opt !== '') {
        return ['ready' => (bool) (int) $opt, 'detail' => (string) get_option('bd_hermes_model_detail', '')];
    }
    return ['ready' => true, 'detail' => 'deterministic rules'];
}

/** Translation gap queue stored in one option. */
function bd_translation_queue_get(): array {
    $q = get_option('bd_translation_queue', []);
    return is_array($q) ? $q : [];
}

/** Merge the current gap list into the translation queue. Resolved gaps leave the queue. */
function bd_translation_queue_sync(array $gaps): array {
    $q = bd_translation_queue_get();
    $byKey = [];
    foreach ($q as $item) {
        if (is_array($item) && !empty($item['desk']) && !empty($item['language'])) {
            $byKey[strtolower((string) $item['desk']).'|'.strtolower((string) $item['language'])] = $item;
        }
    }
    $gapKeys = [];
    $added = 0;
    foreach ($gaps as $g) {
        $desk = strtolower((string) ($g['desk'] ?? ''));
        $lang = strtolower((string) ($g['language'] ?? ''));
        if ($desk === '' || $lang === '') { continue; }
        $key = $desk.'|'.$lang;
        $gapKeys[$key] = true;
        if (!isset($byKey[$key])) {
            $byKey[$key] = [
                'desk' => $desk, 'language' => $lang,
                'needs' => (string) ($g['needs'] ?? 'story_or_translation'),
                'status' => 'queued', 'queued_at' => gmdate('c'),
                'attempts' => 0, 'last_error' => '',
            ];
            $added++;
        }
    }
    foreach (array_keys($byKey) as $key) {
        if (!isset($gapKeys[$key])) { unset($byKey[$key]); }
    }
    $out = array_values($byKey);
    update_option('bd_translation_queue', $out, false);
    return ['queued' => count($out), 'added' => $added];
}

/** Drain up to $limit queued gaps. Blocked when the external model key is not ready. */
function bd_translation_queue_drain(int $limit = 3): array {
    $limit = max(1, min(10, $limit));
    $q = bd_translation_queue_get();
    $model = bd_curate_model_ready();
    $out = ['attempted' => 0, 'drained' => 0, 'blocked' => 0, 'blocked_by_model_key' => false, 'detail' => ''];
    if (!$model['ready']) {
        $out['blocked_by_model_key'] = true;
        $out['detail'] = $model['detail'] !== '' ? $model['detail'] : 'model_not_ready';
        $changed = false;
        foreach ($q as &$item) {
            if (in_array((string) ($item['status'] ?? ''), ['queued', 'blocked'], true)) {
                $item['status'] = 'blocked';
                $item['last_error'] = $out['detail'];
                $item['attempts'] = (int) ($item['attempts'] ?? 0) + 1;
                $out['blocked']++;
                $changed = true;
            }
        }
        unset($item);
        if ($changed) { update_option('bd_translation_queue', $q, false); }
        return $out;
    }
    if (!function_exists('bd_translate_localize_gap')) {
        $out['detail'] = 'translation_worker_not_available';
        return $out;
    }
    foreach ($q as &$item) {
        if ($out['attempted'] >= $limit) { break; }
        if ((string) ($item['status'] ?? '') !== 'queued') { continue; }
        $out['attempted']++;
        $res = bd_translate_localize_gap((string) $item['desk'], (string) $item['language']);
        if (is_array($res) && !empty($res['ok'])) {
            $item['status'] = 'done';
            $item['done_at'] = gmdate('c');
            $out['drained']++;
        } else {
            $item['status'] = 'blocked';
            $item['last_error'] = is_array($res) ? (string) ($res['error'] ?? 'translation_failed') : 'translation_failed';
            $out['blocked']++;
        }
        $item['attempts'] = (int) ($item['attempts'] ?? 0) + 1;
    }
    unset($item);
    update_option('bd_translation_queue', $q, false);
    return $out;
}

/**
 * One global scoring pass for all published stories.
 * Importance is a story property, not a desk or language job. The same score
 * feeds every desk/language front page where the story appears.
 */
function bd_curate_scores_all(array $ids): array {
    $scores = [];
    $seen = [];
    foreach ($ids as $id) {
        $id = (int) $id;
        if ($id < 1 || isset($seen[$id])) { continue; }
        $seen[$id] = true;
        $score = bd_curate_score($id);
        $scores[$id] = $score;
        if (function_exists('bd_importance_auto_score_story')) {
            $saved = bd_importance_auto_score_story($id, ['source' => 'automatic', 'trigger' => 'curate']);
            if (!is_wp_error($saved)) $scores[$id] = (int) ($saved['overall_score'] ?? $score);
        } elseif (function_exists('bd_importance_get') && function_exists('bd_importance_set')) {
            $rec = bd_importance_get($id);
            if (empty($rec['exists']) || empty($rec['manual'])) {
                bd_importance_set($id, [
                    'tier' => bd_curate_tier($score),
                    'score' => $score,
                    'reasons' => ['automatic_curate'],
                    'homepage_weight' => $score,
                ], 0, 'curate');
            }
        }
    }
    return $scores;
}

/**
 * Pinpoint the most important stories on one section page.
 *
 * Scores every story in the desk + language + section scope, then fills up to
 * three free pin ranks with the highest-scoring stories. Existing pins and
 * human pins stay in place. No model is needed: the same deterministic score
 * drives the whole network. Pass dry_run=true to preview without writing.
 */
function bd_section_pinpoint(string $desk, string $language, string $section, array $opts = []): array {
    bd_pin_install();
    $desk = strtolower(trim($desk));
    $language = strtolower(trim($language));
    $section = bd_pin_section_key($section);
    $out = [
        'ok' => true, 'desk' => $desk, 'language' => $language, 'section' => $section,
        'dry_run' => !empty($opts['dry_run']), 'candidates' => [], 'pins_set' => [],
        'pins_dropped' => 0, 'degraded' => false,
    ];
    if ($desk === '' || $language === '' || $section === '') {
        $out['ok'] = false;
        $out['error'] = 'desk, language and section are required';
        return $out;
    }
    $limit = max(1, min(BD_PIN_MAX_PER_SECTION, (int) ($opts['limit'] ?? BD_PIN_MAX_PER_SECTION)));
    $minScore = max(0, min(100, (int) ($opts['min_score'] ?? 45)));
    $model = bd_curate_model_ready();
    $ids = get_posts([
        'post_type' => 'bd_story', 'post_status' => 'publish', 'numberposts' => 300,
        'orderby' => 'date', 'order' => 'DESC', 'fields' => 'ids',
        'meta_query' => [
            ['key' => 'bd_edition', 'value' => $desk],
            ['key' => 'bd_language', 'value' => $language],
        ],
    ]);
    $scores = [];
    $provided = isset($opts['scores']) && is_array($opts['scores']) ? $opts['scores'] : null;
    foreach ((array) $ids as $id) {
        $id = (int) $id;
        if (bd_pin_section_of_story($id) !== $section) { continue; }
        if ($provided !== null && isset($provided[$id])) {
            $scores[$id] = (int) $provided[$id];
        } else {
            $score = bd_curate_score($id);
            $scores[$id] = $score;
            if (empty($out['dry_run']) && function_exists('bd_importance_auto_score_story')) {
                $saved = bd_importance_auto_score_story($id, ['source' => 'automatic', 'trigger' => 'curate']);
                if (!is_wp_error($saved)) $scores[$id] = (int) ($saved['overall_score'] ?? $score);
            } elseif (empty($out['dry_run']) && function_exists('bd_importance_get') && function_exists('bd_importance_set')) {
                $rec = bd_importance_get($id);
                if (empty($rec['exists']) || empty($rec['manual'])) {
                    bd_importance_set($id, [
                        'tier' => bd_curate_tier($score), 'score' => $score,
                        'reasons' => ['automatic_curate'], 'homepage_weight' => $score,
                    ], 0, 'curate');
                }
            }
        }
    }
    arsort($scores);
    foreach (array_slice($scores, 0, 12, true) as $sid => $score) {
        $out['candidates'][] = [
            'story_id' => (int) $sid, 'title' => get_the_title((int) $sid), 'score' => (int) $score,
        ];
    }
    if (!empty($out['dry_run'])) {
        if (empty($model['ready'])) { $out['degraded'] = true; $out['model_detail'] = (string) ($model['detail'] ?? ''); }
        return $out;
    }
    if (empty($model['ready']) && empty($opts['force'])) {
        $out['degraded'] = true;
        $out['skipped'] = 'model_not_ready';
        $out['model_detail'] = (string) ($model['detail'] ?? '');
        return $out;
    }
    $out['pins_dropped'] = bd_pin_cleanup();
    $existing = bd_pin_list(['desk' => $desk, 'language' => $language, 'section' => $section]);
    $takenStories = [];
    $occupiedRanks = [];
    foreach ($existing as $pin) {
        $takenStories[(int) $pin['story_id']] = true;
        $occupiedRanks[(int) $pin['pin_rank']] = true;
    }
    $reason = sanitize_key((string) ($opts['reason'] ?? ''));
    if (!in_array($reason, bd_pin_reasons(), true)) {
        $reason = ($desk === 'global') ? 'major_development' : 'local_impact';
    }
    $setCount = 0;
    $rank = 1;
    foreach ($scores as $sid => $score) {
        if ($setCount >= $limit) { break; }
        $sid = (int) $sid;
        if ($score < $minScore) { continue; }
        if (isset($takenStories[$sid])) { continue; }
        while ($rank <= BD_PIN_MAX_PER_SECTION && isset($occupiedRanks[$rank])) { $rank++; }
        if ($rank > BD_PIN_MAX_PER_SECTION) { break; }
        $args = [
            'desk' => $desk, 'language' => $language, 'section' => $section,
            'pin_rank' => $rank, 'reason' => $reason,
        ];
        if (!empty($opts['expires_at'])) { $args['expires_at'] = (string) $opts['expires_at']; }
        $res = bd_pin_set($sid, $args, 0, (string) ($opts['source'] ?? 'hermes'));
        if (!is_wp_error($res)) {
            $out['pins_set'][] = [
                'story_id' => $sid, 'desk' => $desk, 'language' => $language, 'section' => $section,
                'rank' => (int) $res['pin_rank'], 'score' => (int) $score, 'title' => get_the_title($sid),
            ];
            $takenStories[$sid] = true;
            $occupiedRanks[(int) $res['pin_rank']] = true;
            $setCount++;
        } elseif ($res->get_error_code() === 'bd_pin_human_rank') {
            $rank++;
        }
    }
    return $out;
}

/** Score and pinpoint every desk/language/section scope in one pass. */
function bd_section_pinpoint_all(array $ids, array $scores, array $model): array {
    $scopes = [];
    foreach ($ids as $id) {
        $id = (int) $id;
        $desk = strtolower((string) get_post_meta($id, 'bd_edition', true));
        $lang = strtolower((string) get_post_meta($id, 'bd_language', true));
        $section = bd_pin_section_of_story($id);
        if ($desk === '' || $lang === '' || $section === '') { continue; }
        $key = $desk.'|'.$lang.'|'.$section;
        if (!isset($scopes[$key])) {
            $scopes[$key] = ['desk' => $desk, 'language' => $lang, 'section' => $section];
        }
    }
    $pins = [];
    $degraded = empty($model['ready']);
    if (!$degraded) {
        foreach ($scopes as $scope) {
            $res = bd_section_pinpoint($scope['desk'], $scope['language'], $scope['section'], [
                'scores' => $scores, 'force' => !empty($model['force']),
            ]);
            if (!empty($res['pins_set'])) {
                $pins = array_merge($pins, $res['pins_set']);
            }
        }
    }
    return ['scopes' => count($scopes), 'pins_set' => $pins, 'degraded' => $degraded];
}

/** Run one curate pass. $mode is 'hourly', 'daily' or 'sections'. */
function bd_curate_run(string $mode = 'hourly'): array {
    bd_pin_install();
    $lock = 'bd_curate_lock';
    if (get_transient($lock)) {
        return ['ok' => false, 'skipped' => 'locked', 'mode' => $mode];
    }
    set_transient($lock, time(), 300);
    $started = microtime(true);
    $model = bd_curate_model_ready();
    $summary = [
        'ok' => true, 'mode' => $mode, 'at' => gmdate('c'), 'degraded' => empty($model['ready']),
        'model' => $model, 'scopes' => 0, 'pins_set' => [], 'pins_dropped' => 0, 'gaps' => [],
        'scored_stories' => 0, 'ai_calls' => 0, 'ai_mode' => ($mode === 'hourly' ? 'global_story_pass' : 'none'),
        'section_scopes' => 0, 'section_pins_set' => [],
    ];
    try {
        $summary['pins_dropped'] = bd_pin_cleanup();

        $scopes = [];
        $ids = get_posts([
            'post_type' => 'bd_story', 'post_status' => 'publish', 'numberposts' => 200,
            'orderby' => 'date', 'order' => 'DESC', 'fields' => 'ids',
        ]);
        foreach ((array) $ids as $id) {
            $desk = strtolower((string) get_post_meta((int) $id, 'bd_edition', true));
            $lang = strtolower((string) get_post_meta((int) $id, 'bd_language', true));
            if ($desk === '' || $lang === '') continue;
            $key = $desk.'|'.$lang;
            if (!isset($scopes[$key])) $scopes[$key] = ['desk' => $desk, 'language' => $lang, 'ids' => []];
            $scopes[$key]['ids'][] = (int) $id;
        }
        $summary['scopes'] = count($scopes);

        if ($mode === 'sections') {
            $globalScores = bd_curate_scores_all((array) $ids);
            $summary['scored_stories'] = count($globalScores);
            $sectionRun = bd_section_pinpoint_all((array) $ids, $globalScores, $model);
            $summary['section_scopes'] = $sectionRun['scopes'];
            $summary['section_pins_set'] = $sectionRun['pins_set'];
            if (!empty($sectionRun['degraded'])) { $summary['degraded'] = true; }
        } elseif ($mode === 'hourly') {
            // One global pass for all stories. No per-desk or per-language AI job.
            $globalScores = bd_curate_scores_all((array) $ids);
            $summary['scored_stories'] = count($globalScores);
            foreach ($scopes as $scope) {
                $scores = [];
                foreach ($scope['ids'] as $sid) {
                    if (isset($globalScores[$sid])) { $scores[$sid] = $globalScores[$sid]; }
                }
                arsort($scores);
                // Model down: deterministic scoring still runs, but Hermes does
                // not invent new pins. The run is marked degraded.
                if (empty($model['ready'])) { continue; }
                $existing = bd_pin_list(['desk' => $scope['desk'], 'language' => $scope['language']]);
                $taken = [];
                foreach ($existing as $p) { $taken[(int) $p['story_id']] = true; }
                $rank = 1;
                foreach ($scores as $sid => $score) {
                    if ($rank > BD_PIN_MAX_PER_SCOPE) break;
                    if (isset($taken[$sid])) { $rank++; continue; }
                    if ($score < 45) continue;
                    // Do not pin a story already pinned at another rank.
                    $reason = ($scope['desk'] === 'global') ? 'major_development' : 'local_impact';
                    $res = bd_pin_set($sid, [
                        'desk' => $scope['desk'], 'language' => $scope['language'],
                        'pin_rank' => $rank, 'reason' => $reason,
                    ], 0, 'hermes');
                    if (!is_wp_error($res)) {
                        $summary['pins_set'][] = ['story_id' => $sid, 'desk' => $scope['desk'], 'language' => $scope['language'], 'rank' => $rank, 'score' => $score];
                        $taken[$sid] = true;
                        $rank++;
                    } elseif ($res->get_error_code() === 'bd_pin_human_rank') {
                        $rank++;
                    }
                }
            }
            $summary['translation_drain'] = bd_translation_queue_drain(3);
            if (!empty($summary['translation_drain']['blocked_by_model_key'])) { $summary['degraded'] = true; }
        } else {
            // Daily: mix summary per scope and language gap list.
            $mix = [];
            foreach ($scopes as $scope) {
                if (function_exists('ec_front_mix_order')) {
                    $slug = function_exists('ec_code_to_slug') ? ec_code_to_slug($scope['desk']) : $scope['desk'];
                    $o = ec_front_mix_order($slug, $scope['language']);
                    $mix[$scope['desk'].'|'.$scope['language']] = [
                        'local' => $o['local'], 'world' => $o['world'], 'pinned' => $o['pinned'], 'ids' => count($o['ids']),
                        'preset' => $o['preset'] ?? '', 'preset_label' => $o['preset_label'] ?? '',
                        'local_percent' => $o['local_percent'] ?? 50, 'world_percent' => $o['world_percent'] ?? 50,
                    ];
                }
            }
            $summary['mix'] = $mix;
            $summary['gaps'] = bd_language_gaps();
            $summary['translation_queue'] = bd_translation_queue_sync($summary['gaps']);
            update_option('bd_front_mix_daily', ['date' => gmdate('Y-m-d'), 'scopes' => $mix, 'gaps' => $summary['gaps'], 'queue' => $summary['translation_queue']], false);
        }
    } catch (Throwable $e) {
        $summary['ok'] = false;
        $summary['degraded'] = true;
        $summary['error'] = $e->getMessage();
    }
    delete_transient($lock);
    $summary['seconds'] = round(microtime(true) - $started, 3);
    update_option('bd_curate_last', $summary, false);
    $log = get_option('bd_curate_log', []);
    if (!is_array($log)) $log = [];
    $log[] = $summary;
    update_option('bd_curate_log', array_slice($log, -60), false);
    return $summary;
}

/** Required-language gaps per desk from the edition registry and live stories. */
function bd_language_gaps(): array {
    $registry = get_option('bd_editions', []);
    if (!is_array($registry)) $registry = [];
    $have = [];
    $ids = get_posts(['post_type' => 'bd_story', 'post_status' => 'publish', 'numberposts' => 300, 'fields' => 'ids']);
    foreach ((array) $ids as $id) {
        $desk = strtolower((string) get_post_meta((int) $id, 'bd_edition', true));
        $lang = strtolower((string) get_post_meta((int) $id, 'bd_language', true));
        if ($desk !== '' && $lang !== '') $have[$desk.'|'.$lang] = true;
    }
    $gaps = [];
    foreach ($registry as $e) {
        $code = strtolower((string) ($e['code'] ?? ''));
        if ($code === '') continue;
        $langs = array_keys((array) ($e['languages'] ?? []));
        if (!$langs) $langs = ['en'];
        foreach ($langs as $lc) {
            $lc = strtolower((string) $lc);
            if (!isset($have[$code.'|'.$lc])) {
                $gaps[] = ['desk' => $code, 'language' => $lc, 'needs' => 'story_or_translation'];
            }
        }
    }
    return $gaps;
}

/* ---------------- schedule (hourly and daily) ---------------- */

add_action('init', function () {
    if (!wp_next_scheduled('bd_curate_hourly')) {
        wp_schedule_event(time() + 300, 'hourly', 'bd_curate_hourly');
    }
    if (!wp_next_scheduled('bd_section_curate_hourly')) {
        wp_schedule_event(time() + 900, 'hourly', 'bd_section_curate_hourly');
    }
    if (!wp_next_scheduled('bd_curate_daily')) {
        wp_schedule_event(strtotime('tomorrow 00:10 UTC'), 'daily', 'bd_curate_daily');
    }
}, 30);
add_action('bd_curate_hourly', function () { bd_curate_run('hourly'); });
add_action('bd_curate_daily', function () { bd_curate_run('daily'); });
add_action('bd_section_curate_hourly', function () { bd_curate_run('sections'); });

/* ---------------- admin: Front-page pins ---------------- */

add_action('admin_menu', function () {
    $title = 'Front-page pins';
    if (function_exists('bd_admin_page')) {
        add_submenu_page('bd', $title, $title, 'edit_posts', 'bd-story-pins', 'bd_pins_admin_page');
    } else {
        add_menu_page($title, $title, 'edit_posts', 'bd-story-pins', 'bd_pins_admin_page', 'dashicons-sticky', 58);
    }
}, 22);

function bd_pins_admin_notice(string $msg): string {
    if ($msg === 'pinned') return '<div class="notice notice-success"><p>Story pinned.</p></div>';
    if ($msg === 'cleared') return '<div class="notice notice-success"><p>Pin removed.</p></div>';
    if ($msg === 'preset') return '<div class="notice notice-success"><p>Mix preset saved.</p></div>';
    if ($msg === 'rule') return '<div class="notice notice-success"><p>Required rule saved.</p></div>';
    if ($msg === 'rule_cleared') return '<div class="notice notice-success"><p>Required rule removed.</p></div>';
    if ($msg !== '') return '<div class="notice notice-error"><p>'.esc_html(urldecode($msg)).'</p></div>';
    return '';
}

/** Admin slot plan table: editor pin, required, probability and gaps. */
function bd_pins_render_slot_plan(string $desk, string $lang, string $page = 'front'): void {
    $code = function_exists('ec_slug_to_code') ? ec_slug_to_code($desk) : $desk;
    $pageKey = function_exists('bd_required_rules_page_key') ? bd_required_rules_page_key($page) : 'front';
    if ($pageKey === '') $pageKey = 'front';
    if ($pageKey === 'front') {
        $plan = function_exists('ec_front_mix_order') ? ec_front_mix_order($desk, $lang) : [];
    } else {
        $sec = function_exists('ec_section_page_data') ? ec_section_page_data($desk, $lang, $pageKey, true) : [];
        $plan = $sec + ['preset_label' => '', 'local' => 0, 'world' => 0, 'pinned' => isset($sec['pinned']) ? (int) $sec['pinned'] : 0, 'slots' => [], 'gaps' => []];
    }
    echo '<h2>Slot plan — '.esc_html($pageKey === 'front' ? 'front page' : $pageKey).'</h2>';
    echo '<p class="description">Desk <b>'.esc_html($desk).'</b> / <b>'.esc_html($lang).'</b>: pins first, required rules next, then probability fills. Preset <b>'.esc_html((string) ($plan['preset_label'] ?? '')).'</b> · local '.(int) ($plan['local'] ?? 0).' · world '.(int) ($plan['world'] ?? 0).' · pinned '.(int) ($plan['pinned'] ?? 0).'</p>';
    $slots = isset($plan['slots']) && is_array($plan['slots']) ? $plan['slots'] : [];
    if (!$slots) {
        echo '<p>No slots. There are no published stories for this front page yet.</p>';
    } else {
        echo '<table class="widefat striped"><thead><tr><th>#</th><th>Slot</th><th>Scope</th><th>Story</th><th>Category required</th><th>Overall</th><th>Category score</th><th>Probability</th><th>Reason</th><th>Preset</th></tr></thead><tbody>';
        foreach ($slots as $i => $s) {
            $sid = (int) ($s['story_id'] ?? 0);
            echo '<tr><td>'.($i + 1).'</td>';
            echo '<td>'.esc_html((string) ($s['slot_type'] ?? '')).'</td>';
            echo '<td>'.esc_html((string) ($s['scope'] ?? '')).'</td>';
            echo '<td><a href="'.esc_url(admin_url('post.php?post='.$sid.'&action=edit')).'">'.esc_html(get_the_title($sid) ?: '#'.$sid).'</a></td>';
            echo '<td>'.esc_html((string) ($s['category_required'] ?? '')).'</td>';
            echo '<td>'.(int) ($s['overall_score'] ?? 0).'</td>';
            echo '<td>'.(int) ($s['category_score'] ?? 0).'</td>';
            echo '<td>'.esc_html((string) ($s['probability'] ?? 0)).'</td>';
            echo '<td>'.esc_html((string) ($s['reason'] ?? '')).'</td>';
            echo '<td>'.esc_html((string) ($s['preset'] ?? '')).'</td></tr>';
        }
        echo '</tbody></table>';
    }
    $gaps = isset($plan['gaps']) && is_array($plan['gaps']) ? $plan['gaps'] : [];
    if ($gaps) {
        echo '<p><strong>Empty required slots:</strong> ';
        $parts = [];
        foreach ($gaps as $g) { $parts[] = (string) ($g['rule'] ?? '').' ('.(string) ($g['reason'] ?? '').')'; }
        echo esc_html(implode(', ', $parts)).'</p>';
    }
    if (function_exists('bd_required_rules_entries_for_page')) {
        $entries = bd_required_rules_entries_for_page($code, $lang, $pageKey);
        echo '<h3>Required rules for this scope</h3>';
        echo '<table class="widefat striped" style="max-width:900px"><thead><tr><th>Rule</th><th>Source</th><th>Reason</th><th>Expires (UTC)</th><th></th></tr></thead><tbody>';
        foreach ($entries as $e) {
            echo '<tr><td>'.esc_html((string) $e['rule']).'</td><td>'.esc_html((string) $e['source']).'</td><td>'.esc_html((string) $e['reason']).'</td><td>'.esc_html((string) $e['expires_at']).'</td><td>';
            if (($e['source'] ?? '') !== 'fixed' && current_user_can('manage_options')) {
                echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'" style="display:inline">';
                echo '<input type="hidden" name="action" value="bd_required_rule_clear"><input type="hidden" name="id" value="'.esc_attr((string) $e['id']).'">';
                echo '<input type="hidden" name="mix_desk" value="'.esc_attr($desk).'"><input type="hidden" name="mix_lang" value="'.esc_attr($lang).'">';
                wp_nonce_field('bd_required_rule_clear');
                echo '<button class="button" type="submit">Remove</button></form>';
            }
            echo '</td></tr>';
        }
        echo '</tbody></table>';
    }
    if (current_user_can('manage_options') && function_exists('bd_required_rules_allowed')) {
        $sections = ['front' => 'Front page', 'world' => 'World', 'publicLife' => 'Public life', 'economy' => 'Economy', 'culture' => 'Culture', 'opinion' => 'Opinion', 'science' => 'Science', 'sport' => 'Sport'];
        echo '<h3>Add a required rule</h3><form method="post" action="'.esc_url(admin_url('admin-post.php')).'">';
        echo '<input type="hidden" name="action" value="bd_required_rule_save"><input type="hidden" name="desk" value="'.esc_attr($desk).'"><input type="hidden" name="language" value="'.esc_attr($lang).'">';
        wp_nonce_field('bd_required_rule_save');
        echo '<label>Page <select name="page">';
        foreach ($sections as $k => $label) { echo '<option value="'.esc_attr($k).'"'.selected($pageKey, $k, false).'>'.esc_html($label).'</option>'; }
        echo '</select></label> <label>Rule <select name="rule">';
        foreach (bd_required_rules_allowed() as $rule) { echo '<option value="'.esc_attr($rule).'">'.esc_html($rule).'</option>'; }
        echo '</select></label> <label>Reason <input name="reason" type="text" required class="regular-text"></label> <label>Expires (UTC) <input name="expires_at" type="text" placeholder="YYYY-MM-DD HH:MM:SS" class="regular-text"></label> ';
        echo '<button class="button button-primary" type="submit">Add rule</button><p class="description">Empty expiry = 24 hours from now. Expiry must be in the future.</p></form>';
    }
}

function bd_pins_admin_page(): void {
    if (!current_user_can('edit_posts')) { wp_die('Not allowed.', '', ['response' => 403]); }
    $rows = bd_pin_list();
    $last = get_option('bd_curate_last', []);
    $msg = isset($_GET['bd_msg']) ? sanitize_text_field(wp_unslash((string) $_GET['bd_msg'])) : '';
    echo '<div class="wrap"><h1>Front-page pins</h1>';
    echo bd_pins_admin_notice($msg);
    echo '<p>Pinned stories lead the front page for their desk and language. At most '.BD_PIN_MAX_PER_SCOPE.' active pins per desk and language. Hermes checks pins every hour and rebuilds the mix every day.</p>';
    if (is_array($last) && !empty($last['at'])) {
        echo '<p class="description">Last curate run: '.esc_html((string) $last['at']).' ('.esc_html((string) ($last['mode'] ?? '')).') · pins set: '.count((array) ($last['pins_set'] ?? [])).' · gaps: '.count((array) ($last['gaps'] ?? [])).' · degraded: '.(!empty($last['degraded']) ? 'yes' : 'no').'</p>';
    }
    $model = bd_curate_model_ready();
    $queue = bd_translation_queue_get();
    $gaps = bd_language_gaps();
    $blocked = 0;
    foreach ($queue as $q) { if (($q['status'] ?? '') === 'blocked') { $blocked++; } }
    echo '<p class="description">Model: '.($model['ready'] ? 'ready' : 'not ready').' ('.esc_html((string) $model['detail']).') · Language gaps: '.count($gaps).' · Translation queue: '.count($queue).' ('.(int) $blocked.' blocked)</p>';
    echo '<p class="description">Scoring: one global pass for all stories. No per-desk or per-language AI job. Scored stories in last run: '.(int) ($last['scored_stories'] ?? 0).' · AI calls: '.(int) ($last['ai_calls'] ?? 0).'</p>';
    $mixDesk = isset($_GET['mix_desk']) ? sanitize_key(wp_unslash((string) $_GET['mix_desk'])) : 'world';
    $mixLang = isset($_GET['mix_lang']) ? sanitize_key(wp_unslash((string) $_GET['mix_lang'])) : 'en';
    $mixPage = isset($_GET['mix_page']) ? sanitize_key(wp_unslash((string) $_GET['mix_page'])) : 'front';
    if ($mixDesk === '') { $mixDesk = 'world'; }
    if ($mixLang === '') { $mixLang = 'en'; }
    if ($mixPage === '') { $mixPage = 'front'; }
    if (function_exists('ec_front_mix_order')) {
        $mix = ec_front_mix_order($mixDesk, $mixLang);
        $presets = function_exists('ec_front_mix_presets') ? ec_front_mix_presets() : [];
        $defaultKey = function_exists('ec_front_mix_default_key') ? ec_front_mix_default_key() : 'balanced';
        $presetMap = function_exists('ec_front_mix_preset_map') ? ec_front_mix_preset_map() : [];
        $scopeKey = $mixDesk.'|'.$mixLang;
        $scopePreset = $presetMap[$scopeKey] ?? '';
        echo '<h2>Mix presets</h2>';
        if ($presets) {
            echo '<table class="widefat striped" style="max-width:760px"><thead><tr><th>Preset</th><th>Balance</th></tr></thead><tbody>';
            foreach ($presets as $p) {
                echo '<tr><td><b>'.esc_html((string) $p['label']).'</b></td><td>'.esc_html((string) $p['short']).'</td></tr>';
            }
            echo '</tbody></table>';
            if (function_exists('ec_front_mix_matrix')) {
                $matrix = ec_front_mix_matrix();
                echo '<p class="description">Preconfigured matrix: '.count((array) $matrix['scopes']).' desk/language scopes × '.count((array) $matrix['pages']).' pages. Hermes uses only these four presets.</p>';
            }
            $defaultOpts = '';
            foreach ($presets as $pk => $p) {
                $defaultOpts .= '<option value="'.esc_attr((string) $pk).'"'.($defaultKey === $pk ? ' selected' : '').'>'.esc_html((string) $p['label']).'</option>';
            }
            $scopeOpts = '<option value="">Use site default ('.esc_html((string) ($presets[$defaultKey]['label'] ?? $defaultKey)).')</option>';
            foreach ($presets as $pk => $p) {
                $scopeOpts .= '<option value="'.esc_attr((string) $pk).'"'.($scopePreset === $pk ? ' selected' : '').'>'.esc_html((string) $p['label']).'</option>';
            }
            echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'" style="margin:.8rem 0">';
            echo '<input type="hidden" name="action" value="bd_mix_preset_save"><input type="hidden" name="mode" value="default">';
            wp_nonce_field('bd_mix_preset_save');
            echo '<label>Site default <select name="preset">'.$defaultOpts.'</select></label> ';
            echo '<button class="button" type="submit">Save site default</button></form>';
            echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'" style="margin:.8rem 0">';
            echo '<input type="hidden" name="action" value="bd_mix_preset_save"><input type="hidden" name="mode" value="scope">';
            echo '<input type="hidden" name="desk" value="'.esc_attr($mixDesk).'"><input type="hidden" name="language" value="'.esc_attr($mixLang).'">';
            wp_nonce_field('bd_mix_preset_save');
            echo '<label>Preset for <b>'.esc_html($mixDesk).'</b> / <b>'.esc_html($mixLang).'</b> <select name="preset">'.$scopeOpts.'</select></label> ';
            echo '<button class="button" type="submit">Save for this desk and language</button></form>';
        }
        echo '<h2>Current mix</h2>';
        echo '<form method="get" action="'.esc_url(admin_url('admin.php')).'" style="margin-bottom:.6rem">';
        echo '<input type="hidden" name="page" value="bd-story-pins">';
        echo '<label>Desk <input name="mix_desk" value="'.esc_attr($mixDesk).'" class="regular-text" style="width:8rem"></label> ';
        echo '<label>Language <input name="mix_lang" value="'.esc_attr($mixLang).'" class="small-text" style="width:4rem"></label> ';
        echo '<label>Page <select name="mix_page">';
        foreach (['front'=>'Front page','world'=>'World','publicLife'=>'Public life','economy'=>'Economy','culture'=>'Culture','opinion'=>'Opinion','science'=>'Science','sport'=>'Sport'] as $pk => $pl) { echo '<option value="'.esc_attr($pk).'"'.selected($mixPage, $pk, false).'>'.esc_html($pl).'</option>'; }
        echo '</select></label> <button class="button" type="submit">Show mix</button></form>';
        echo '<p>Desk <b>'.esc_html($mixDesk).'</b> / <b>'.esc_html($mixLang).'</b>: preset <b>'.esc_html((string) ($mix['preset_label'] ?? '')).'</b> ('.(int) ($mix['local_percent'] ?? 0).'% local · '.(int) ($mix['world_percent'] ?? 0).'% world) · local '.(int) $mix['local'].' · world '.(int) $mix['world'].' · pinned '.(int) $mix['pinned'].' · total '.(int) count($mix['ids']).'</p>';
        bd_pins_render_slot_plan($mixDesk, $mixLang, $mixPage);
    }
    echo '<h2>Active pins</h2>';
    if (!$rows) {
        echo '<p>No active pins.</p>';
    } else {
        echo '<table class="widefat striped"><thead><tr><th>Story</th><th>Desk</th><th>Language</th><th>Rank</th><th>Reason</th><th>Source</th><th>Expires (UTC)</th><th></th></tr></thead><tbody>';
        foreach ($rows as $r) {
            echo '<tr><td><a href="'.esc_url(admin_url('post.php?post='.(int) $r['story_id'].'&action=edit')).'">'.esc_html((string) $r['title']).'</a></td>';
            echo '<td>'.esc_html((string) $r['desk']).'</td><td>'.esc_html((string) $r['language']).'</td><td>'.(int) $r['pin_rank'].'</td>';
            echo '<td>'.esc_html((string) $r['reason']).'</td><td>'.esc_html((string) $r['source']).'</td><td>'.esc_html((string) $r['expires_at']).'</td>';
            echo '<td>';
            if (current_user_can('manage_options')) {
                echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'" style="display:inline">';
                echo '<input type="hidden" name="action" value="bd_pin_clear">';
                echo '<input type="hidden" name="story_id" value="'.(int) $r['story_id'].'">';
                echo '<input type="hidden" name="desk" value="'.esc_attr((string) $r['desk']).'">';
                echo '<input type="hidden" name="language" value="'.esc_attr((string) $r['language']).'">';
                wp_nonce_field('bd_pin_clear');
                echo '<button class="button" type="submit">Remove</button></form>';
            }
            echo '</td></tr>';
        }
        echo '</tbody></table>';
    }
    if (current_user_can('manage_options')) {
        echo '<h2>Add a pin</h2><form method="post" action="'.esc_url(admin_url('admin-post.php')).'">';
        echo '<input type="hidden" name="action" value="bd_pin_save">';
        wp_nonce_field('bd_pin_save');
        echo '<table class="form-table"><tbody>';
        echo '<tr><th><label for="bd-pin-story">Story ID</label></th><td><input id="bd-pin-story" name="story_id" type="number" min="1" required class="small-text"></td></tr>';
        echo '<tr><th><label for="bd-pin-desk">Desk code</label></th><td><input id="bd-pin-desk" name="desk" type="text" placeholder="rome" class="regular-text"></td></tr>';
        echo '<tr><th><label for="bd-pin-lang">Language</label></th><td><input id="bd-pin-lang" name="language" type="text" placeholder="it" class="small-text"></td></tr>';
        echo '<tr><th><label for="bd-pin-rank">Rank</label></th><td><select id="bd-pin-rank" name="pin_rank"><option value="1">1 (first)</option><option value="2">2</option></select></td></tr>';
        echo '<tr><th><label for="bd-pin-reason">Reason</label></th><td><select id="bd-pin-reason" name="reason">';
        foreach (bd_pin_reasons() as $reason) { echo '<option value="'.esc_attr($reason).'">'.esc_html($reason).'</option>'; }
        echo '</select></td></tr>';
        echo '<tr><th><label for="bd-pin-expires">Expires (UTC)</label></th><td><input id="bd-pin-expires" name="expires_at" type="text" placeholder="YYYY-MM-DD HH:MM:SS" class="regular-text"><p class="description">Empty = 6 hours from now. Maximum 24 hours.</p></td></tr>';
        echo '</tbody></table><p><button class="button button-primary" type="submit">Pin story</button></p></form>';
    }
    echo '</div>';
}

add_action('admin_post_bd_pin_save', function () {
    check_admin_referer('bd_pin_save');
    if (!current_user_can('manage_options')) wp_die('Denied', 403);
    $res = bd_pin_set((int) ($_POST['story_id'] ?? 0), [
        'desk' => sanitize_key(wp_unslash((string) ($_POST['desk'] ?? ''))),
        'language' => sanitize_key(wp_unslash((string) ($_POST['language'] ?? ''))),
        'pin_rank' => (int) ($_POST['pin_rank'] ?? 1),
        'reason' => sanitize_key(wp_unslash((string) ($_POST['reason'] ?? ''))),
        'expires_at' => sanitize_text_field(wp_unslash((string) ($_POST['expires_at'] ?? ''))),
    ], get_current_user_id(), 'human');
    $msg = is_wp_error($res) ? rawurlencode($res->get_error_message()) : 'pinned';
    wp_safe_redirect(add_query_arg(['page' => 'bd-story-pins', 'bd_msg' => $msg], admin_url('admin.php')));
    exit;
});

add_action('admin_post_bd_pin_clear', function () {
    check_admin_referer('bd_pin_clear');
    if (!current_user_can('manage_options')) wp_die('Denied', 403);
    bd_pin_clear(
        (int) ($_POST['story_id'] ?? 0),
        sanitize_key(wp_unslash((string) ($_POST['desk'] ?? ''))),
        sanitize_key(wp_unslash((string) ($_POST['language'] ?? ''))),
        get_current_user_id()
    );
    wp_safe_redirect(add_query_arg(['page' => 'bd-story-pins', 'bd_msg' => 'cleared'], admin_url('admin.php')));
    exit;
});

add_action('admin_post_bd_required_rule_save', function () {
    check_admin_referer('bd_required_rule_save');
    if (!current_user_can('manage_options')) wp_die('Denied', 403);
    $desk = sanitize_key(wp_unslash((string) ($_POST['desk'] ?? '')));
    $lang = sanitize_key(wp_unslash((string) ($_POST['language'] ?? '')));
    $res = bd_required_rule_set([
        'desk' => $desk,
        'language' => $lang,
        'page' => sanitize_key(wp_unslash((string) ($_POST['page'] ?? 'front'))),
        'rule' => sanitize_key(wp_unslash((string) ($_POST['rule'] ?? ''))),
        'reason' => sanitize_text_field(wp_unslash((string) ($_POST['reason'] ?? ''))),
        'expires_at' => sanitize_text_field(wp_unslash((string) ($_POST['expires_at'] ?? ''))),
    ], get_current_user_id(), 'human');
    $msg = is_wp_error($res) ? rawurlencode($res->get_error_message()) : 'rule';
    wp_safe_redirect(add_query_arg(['page' => 'bd-story-pins', 'bd_msg' => $msg, 'mix_desk' => $desk, 'mix_lang' => $lang], admin_url('admin.php')));
    exit;
});

add_action('admin_post_bd_required_rule_clear', function () {
    check_admin_referer('bd_required_rule_clear');
    if (!current_user_can('manage_options')) wp_die('Denied', 403);
    $desk = sanitize_key(wp_unslash((string) ($_POST['mix_desk'] ?? '')));
    $lang = sanitize_key(wp_unslash((string) ($_POST['mix_lang'] ?? '')));
    bd_required_rule_clear(sanitize_text_field(wp_unslash((string) ($_POST['id'] ?? ''))), get_current_user_id());
    wp_safe_redirect(add_query_arg(['page' => 'bd-story-pins', 'bd_msg' => 'rule_cleared', 'mix_desk' => $desk, 'mix_lang' => $lang], admin_url('admin.php')));
    exit;
});

add_action('admin_post_bd_mix_preset_save', function () {
    check_admin_referer('bd_mix_preset_save');
    if (!current_user_can('manage_options')) wp_die('Denied', 403);
    $mode = sanitize_key(wp_unslash((string) ($_POST['mode'] ?? 'default')));
    $preset = sanitize_key(wp_unslash((string) ($_POST['preset'] ?? '')));
    if ($preset !== '' && function_exists('ec_front_mix_preset_key_valid') && !ec_front_mix_preset_key_valid($preset)) {
        $preset = '';
    }
    $desk = sanitize_key(wp_unslash((string) ($_POST['desk'] ?? '')));
    $lang = sanitize_key(wp_unslash((string) ($_POST['language'] ?? '')));
    if ($mode === 'scope') {
        if ($desk !== '' && $lang !== '') {
            if ($preset === '' && function_exists('ec_front_mix_clear_preset')) {
                ec_front_mix_clear_preset($desk, $lang);
            } elseif ($preset !== '' && function_exists('ec_front_mix_set_preset')) {
                ec_front_mix_set_preset($desk, $lang, $preset);
            } else {
                $map = function_exists('ec_front_mix_preset_map') ? ec_front_mix_preset_map() : [];
                $key = strtolower($desk.'|'.$lang);
                if ($preset === '') { unset($map[$key]); } else { $map[$key] = $preset; }
                update_option('bd_front_mix_presets', $map, false);
            }
        }
    } elseif ($preset !== '') {
        update_option('bd_front_mix_default_preset', $preset, false);
    }
    $args = ['page' => 'bd-story-pins', 'bd_msg' => 'preset'];
    if ($desk !== '') { $args['mix_desk'] = $desk; }
    if ($lang !== '') { $args['mix_lang'] = $lang; }
    wp_safe_redirect(add_query_arg($args, admin_url('admin.php')));
    exit;
});
