<?php
/**
 * Required-slot rules and helpers for page slot plans.
 *
 * Fixed rules apply to every page. Editors can add a rule for one desk,
 * language and page with a reason and expiry. Hermes can use only the fixed
 * rule keys in SlotEngine::REQUIRED_RULES.
 */
declare(strict_types=1);
defined('ABSPATH')||exit;

use EclecticEdition\BlankDesk\StoryImportance\Model;
use EclecticEdition\BlankDesk\StoryImportance\SlotEngine;

function bd_required_rules_allowed(): array {
    return SlotEngine::REQUIRED_RULES;
}

function bd_required_rules_page_key(string $page): string {
    $page = trim($page);
    if ($page === '' || strtolower($page) === 'front') return 'front';
    $cat = Model::normalizeCategory($page);
    return $cat ?: '';
}

function bd_required_rules_desk_code(string $desk): string {
    $desk = strtolower(trim($desk));
    if ($desk === 'world') return 'global';
    if ($desk === 'new-york') return 'newyork';
    return $desk;
}

function bd_required_rules_defaults(string $page): array {
    $page = bd_required_rules_page_key($page);
    if ($page === 'front') return ['require_local', 'require_world', 'breaking_80'];
    if ($page === '') return [];
    return ['require_section', 'breaking_80'];
}

function bd_required_rules_store(): array {
    $raw = get_option('bd_required_rules', []);
    if (!is_array($raw)) return [];
    $out = [];
    foreach ($raw as $entry) {
        if (!is_array($entry)) continue;
        $rule = (string)($entry['rule'] ?? '');
        if (!in_array($rule, bd_required_rules_allowed(), true)) continue;
        $page = bd_required_rules_page_key((string)($entry['page'] ?? 'front'));
        if ($page === '') continue;
        $out[] = [
            'id' => (string)($entry['id'] ?? ''),
            'desk' => bd_required_rules_desk_code((string)($entry['desk'] ?? '')),
            'language' => strtolower(trim((string)($entry['language'] ?? ''))),
            'page' => $page,
            'rule' => $rule,
            'reason' => (string)($entry['reason'] ?? ''),
            'source' => (string)($entry['source'] ?? 'human'),
            'created_by' => (int)($entry['created_by'] ?? 0),
            'created_at' => (string)($entry['created_at'] ?? ''),
            'expires_at' => (string)($entry['expires_at'] ?? ''),
        ];
    }
    return $out;
}

function bd_required_rules_cleanup(): int {
    $entries = bd_required_rules_store();
    $now = time();
    $keep = [];
    $removed = 0;
    foreach ($entries as $e) {
        $exp = $e['expires_at'] !== '' ? strtotime($e['expires_at'].' UTC') : false;
        if ($exp !== false && $exp <= $now) { $removed++; continue; }
        $keep[] = $e;
    }
    if ($removed > 0) update_option('bd_required_rules', $keep, false);
    return $removed;
}

function bd_required_rules_list(array $args = []): array {
    bd_required_rules_cleanup();
    $desk = isset($args['desk']) && $args['desk'] !== '' ? bd_required_rules_desk_code((string)$args['desk']) : '';
    $lang = isset($args['language']) && $args['language'] !== '' ? strtolower(trim((string)$args['language'])) : '';
    $page = isset($args['page']) && $args['page'] !== '' ? bd_required_rules_page_key((string)$args['page']) : '';
    $out = [];
    foreach (bd_required_rules_store() as $e) {
        if ($desk !== '' && $e['desk'] !== $desk) continue;
        if ($lang !== '' && $e['language'] !== $lang) continue;
        if ($page !== '' && $e['page'] !== $page) continue;
        $out[] = $e;
    }
    return $out;
}

/**
 * Add an editor required rule for one desk+language+page scope.
 *
 * @param array{desk?:string,language?:string,page?:string,rule?:string,reason?:string,expires_at?:string} $args
 * @return array<string,mixed>|WP_Error
 */
function bd_required_rule_set(array $args, int $actor = 0, string $source = 'human') {
    $desk = bd_required_rules_desk_code((string)($args['desk'] ?? ''));
    $lang = strtolower(trim((string)($args['language'] ?? '')));
    $page = bd_required_rules_page_key((string)($args['page'] ?? 'front'));
    $rule = sanitize_key((string)($args['rule'] ?? ''));
    if ($desk === '' || $lang === '') {
        return new WP_Error('bd_rule_scope', 'desk and language are required.', ['status' => 400]);
    }
    if ($page === '') {
        return new WP_Error('bd_rule_page', 'page must be front or one of the seven section categories.', ['status' => 400]);
    }
    if (!in_array($rule, bd_required_rules_allowed(), true)) {
        return new WP_Error('bd_rule_rule', 'rule must be one of: '.implode(', ', bd_required_rules_allowed()).'.', ['status' => 400]);
    }
    $reason = sanitize_text_field((string)($args['reason'] ?? ''));
    if ($reason === '') {
        return new WP_Error('bd_rule_reason', 'A reason is required.', ['status' => 400]);
    }
    $now = time();
    $expiresRaw = trim((string)($args['expires_at'] ?? ''));
    if ($expiresRaw === '') {
        $expires = gmdate('Y-m-d H:i:s', $now + 24 * 3600);
    } else {
        $parsed = function_exists('bd_importance_parse_datetime') ? bd_importance_parse_datetime($expiresRaw) : gmdate('Y-m-d H:i:s', strtotime($expiresRaw));
        if ($parsed === false || $parsed === '') {
            return new WP_Error('bd_rule_bad_expiry', 'expires_at must be a date and time.', ['status' => 400]);
        }
        if (strtotime($parsed.' UTC') <= $now) {
            return new WP_Error('bd_rule_expired', 'expires_at must be in the future.', ['status' => 400]);
        }
        $expires = $parsed;
    }
    $entries = bd_required_rules_store();
    $kept = [];
    foreach ($entries as $e) {
        if ($e['desk'] === $desk && $e['language'] === $lang && $e['page'] === $page && $e['rule'] === $rule) {
            continue;
        }
        $kept[] = $e;
    }
    $entry = [
        'id' => substr(bin2hex(random_bytes(8)), 0, 16),
        'desk' => $desk,
        'language' => $lang,
        'page' => $page,
        'rule' => $rule,
        'reason' => $reason,
        'source' => sanitize_key($source) ?: 'human',
        'created_by' => $actor,
        'created_at' => gmdate('Y-m-d H:i:s'),
        'expires_at' => $expires,
    ];
    $kept[] = $entry;
    update_option('bd_required_rules', $kept, false);
    if (function_exists('bd_audit')) {
        bd_audit($actor, 'required_rule:'.$desk.':'.$lang.':'.$page, 'rule_set:'.$rule, 'ok');
    }
    do_action('bd_required_rule_changed', $entry, 'set');
    return $entry;
}

function bd_required_rule_clear(string $id, int $actor = 0): int {
    $entries = bd_required_rules_store();
    $keep = [];
    $removed = 0;
    foreach ($entries as $e) {
        if ($id !== '' && $e['id'] === $id) { $removed++; continue; }
        $keep[] = $e;
    }
    if ($removed > 0) {
        update_option('bd_required_rules', $keep, false);
        if (function_exists('bd_audit')) bd_audit($actor, 'required_rule:'.$id, 'rule_clear', 'ok');
    }
    return $removed;
}

/** Rule keys active for one page: fixed defaults plus unexpired custom rules. */
function bd_required_rules_for_page(string $deskCode, string $language, string $page): array {
    $desk = bd_required_rules_desk_code($deskCode);
    $lang = strtolower(trim($language));
    $page = bd_required_rules_page_key($page);
    $rules = bd_required_rules_defaults($page);
    if ($page === '' || $lang === '') return $rules;
    foreach (bd_required_rules_list(['desk' => $desk, 'language' => $lang, 'page' => $page]) as $e) {
        $rules[] = $e['rule'];
    }
    return array_values(array_unique($rules));
}

/** Active fixed and custom entries for one page (for admin display). */
function bd_required_rules_entries_for_page(string $deskCode, string $language, string $page): array {
    $desk = bd_required_rules_desk_code($deskCode);
    $lang = strtolower(trim($language));
    $page = bd_required_rules_page_key($page);
    $out = [];
    foreach (bd_required_rules_defaults($page) as $rule) {
        $out[] = ['id' => '', 'desk' => $desk, 'language' => $lang, 'page' => $page, 'rule' => $rule,
            'reason' => 'fixed server rule', 'source' => 'fixed', 'expires_at' => ''];
    }
    foreach (bd_required_rules_list(['desk' => $desk, 'language' => $lang, 'page' => $page]) as $e) {
        $out[] = $e;
    }
    return $out;
}

/** Importance metadata for a story used by page slot allocation. */
function bd_slot_story_meta(int $story_id): array {
    $rec = function_exists('bd_importance_get') ? bd_importance_get($story_id) : [];
    $rawSection = (string)get_post_meta($story_id, 'bd_primary_section', true);
    $category = (string)($rec['category'] ?? '');
    if ($category === '') $category = Model::normalizeCategory($rawSection) ?: '';
    $scope = (string)($rec['scope'] ?? '');
    if (!in_array($scope, ['local', 'world'], true)) $scope = '';
    $overall = !empty($rec['exists']) ? (int)($rec['overall_score'] ?? 0) : (int)get_post_meta($story_id, 'bd_importance_score', true);
    $catScore = !empty($rec['exists']) ? (int)($rec['category_score'] ?? 0) : (int)get_post_meta($story_id, 'bd_importance_category_score', true);
    return [
        'story_id' => $story_id,
        'scope' => $scope,
        'manual_scope' => !empty($rec['manual']) || (string)($rec['source'] ?? '') === 'editor',
        'category' => $category,
        'section' => $rawSection,
        'overall_score' => max(0, min(100, $overall)),
        'category_score' => max(0, min(100, $catScore)),
        'title' => get_the_title($story_id),
    ];
}

/**
 * Page scope for one story. Editor-corrected scope wins. Otherwise use the
 * site rule: own city desk is local; global story on a city desk is world;
 * on the world desk (global code) a global story counts as local.
 */
function bd_slot_story_scope(int $story_id, string $pageDeskCode): string {
    $meta = bd_slot_story_meta($story_id);
    if ($meta['manual_scope'] && in_array($meta['scope'], ['local', 'world'], true)) {
        return $meta['scope'];
    }
    $edition = strtolower((string)get_post_meta($story_id, 'bd_edition', true));
    $code = bd_required_rules_desk_code($pageDeskCode);
    if ($code === 'global') {
        return $edition === 'global' ? 'local' : ($meta['scope'] ?: 'world');
    }
    if ($edition === $code) return 'local';
    if ($edition === 'global') return 'world';
    return $meta['scope'] ?: 'local';
}

/**
 * Complete page selection plan for admin and Hermes: front page or one section.
 *
 * @return array<string,mixed>|WP_Error
 */
function bd_page_selection_plan(string $desk, string $language, string $page = 'front', bool $detail = true) {
    $desk = strtolower(trim($desk));
    $language = strtolower(trim($language));
    if ($desk === '') $desk = 'world';
    if ($language === '') $language = 'en';
    $slug = function_exists('ec_code_to_slug') ? ec_code_to_slug($desk) : ($desk === 'global' ? 'world' : $desk);
    $code = function_exists('ec_slug_to_code') ? ec_slug_to_code($slug) : bd_required_rules_desk_code($slug);
    $pageKey = bd_required_rules_page_key($page);
    if ($pageKey === '') {
        return new WP_Error('bd_page_bad_page', 'page must be front or one of the seven section categories.', ['status' => 400]);
    }
    if ($pageKey === 'front') {
        if (!function_exists('ec_front_mix_order')) return new WP_Error('bd_page_no_theme', 'Page selection builder is not loaded.', ['status' => 500]);
        $plan = ec_front_mix_order($slug, $language);
        if (!$detail && function_exists('ec_front_mix_plan_view')) $plan = ec_front_mix_plan_view($plan, false);
        return array_merge(['ok' => true, 'desk' => $slug, 'desk_code' => $code, 'language' => $language, 'page' => 'front'], $plan);
    }
    if (!function_exists('ec_section_page_data')) return new WP_Error('bd_page_no_theme', 'Section page builder is not loaded.', ['status' => 500]);
    $data = ec_section_page_data($slug, $language, $pageKey, $detail);
    return array_merge(['ok' => true, 'desk' => $slug, 'desk_code' => $code, 'language' => $language, 'page' => $pageKey], $data);
}
