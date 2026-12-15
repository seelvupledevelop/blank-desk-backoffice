<?php
/** Tier 0 public search on MariaDB: title + lead, filters, keyset pagination, rate limit. */
declare(strict_types=1);
defined('ABSPATH') || exit;

function bd_search_rate_limit_ok(): bool {
    $ip = (string) ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0');
    $ip = preg_replace('/[^0-9a-f:.]/', '', $ip);
    $key = 'bd_search_rl_' . md5($ip);
    $count = (int) get_transient($key);
    if ($count >= 30) return false;
    set_transient($key, $count + 1, 60);
    return true;
}

/**
 * Run the search. Returns ['results'=>[...], 'next_cursor'=>int, 'total_shown'=>int].
 * $cursor is the last post ID from the previous page (0 for first page).
 */
function bd_public_search(string $q, array $filters, int $cursor = 0, int $limit = 20): array {
    global $wpdb;
    $limit = max(1, min(50, $limit));
    $q = trim($q);
    $where = ["p.post_type='bd_story'", "p.post_status='publish'"];
    $params = [];
    if ($q !== '') {
        $like = '%' . $wpdb->esc_like($q) . '%';
        $where[] = "(p.post_title LIKE %s OR EXISTS (SELECT 1 FROM {$wpdb->postmeta} m WHERE m.post_id=p.ID AND m.meta_key='bd_lead' AND m.meta_value LIKE %s))";
        $params[] = $like; $params[] = $like;
    }
    // desk filter (edition)
    $desk = sanitize_key((string) ($filters['desk'] ?? ''));
    if ($desk !== '') { $where[] = "EXISTS (SELECT 1 FROM {$wpdb->postmeta} m WHERE m.post_id=p.ID AND m.meta_key='bd_edition' AND m.meta_value=%s)"; $params[] = $desk; }
    $lang = sanitize_key((string) ($filters['language'] ?? ''));
    if ($lang !== '') { $where[] = "EXISTS (SELECT 1 FROM {$wpdb->postmeta} m WHERE m.post_id=p.ID AND m.meta_key='bd_language' AND m.meta_value=%s)"; $params[] = $lang; }
    $section = sanitize_key((string) ($filters['section'] ?? ''));
    if ($section !== '') { $where[] = "EXISTS (SELECT 1 FROM {$wpdb->postmeta} m WHERE m.post_id=p.ID AND m.meta_key='bd_primary_section' AND m.meta_value=%s)"; $params[] = $section; }
    $from = (string) ($filters['from'] ?? '');
    if ($from !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $from)) { $where[] = "p.post_date >= %s"; $params[] = $from . ' 00:00:00'; }
    $to = (string) ($filters['to'] ?? '');
    if ($to !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $to)) { $where[] = "p.post_date <= %s"; $params[] = $to . ' 23:59:59'; }
    if ($cursor > 0) { $where[] = "p.ID < %d"; $params[] = $cursor; }
    $sql = "SELECT p.ID FROM {$wpdb->posts} p WHERE " . implode(' AND ', $where) . " ORDER BY p.ID DESC LIMIT %d";
    $params[] = $limit + 1;
    $ids = $wpdb->get_col($wpdb->prepare($sql, ...$params));
    $ids = array_map('intval', (array) $ids);
    $hasMore = count($ids) > $limit;
    $ids = array_slice($ids, 0, $limit);
    $results = [];
    foreach ($ids as $id) {
        $results[] = [
            'id' => $id,
            'title' => get_the_title($id),
            'url' => (function() use ($id) { try { return function_exists('bd_story_url') ? bd_story_url($id) : get_permalink($id); } catch (\Throwable $e) { return get_permalink($id); } })(),
            'lead' => (string) get_post_meta($id, 'bd_lead', true),
            'edition' => (string) get_post_meta($id, 'bd_edition', true),
            'language' => (string) get_post_meta($id, 'bd_language', true),
            'section' => (string) get_post_meta($id, 'bd_primary_section', true),
            'date' => (string) get_post_field('post_date', $id),
        ];
    }
    $next = $hasMore && $ids ? (int) end($ids) : 0;
    return ['results' => $results, 'next_cursor' => $next, 'count' => count($results)];
}

function bd_search_render(array $filters): string {
    $q = (string) ($filters['q'] ?? '');
    $desk = (string) ($filters['desk'] ?? '');
    $lang = (string) ($filters['language'] ?? '');
    $section = (string) ($filters['section'] ?? '');
    $from = (string) ($filters['from'] ?? '');
    $to = (string) ($filters['to'] ?? '');
    $cursor = (int) ($filters['cursor'] ?? 0);
    $out = '<div class="bd-search">';
    $out .= '<h1>Search</h1>';
    $out .= '<form method="get" action="' . esc_url(home_url('/search/')) . '">';
    $out .= '<p><label>Query <input type="search" name="q" value="' . esc_attr($q) . '"></label></p>';
    $out .= '<p><label>Desk <input type="text" name="desk" value="' . esc_attr($desk) . '"></label> ';
    $out .= '<label>Language <input type="text" name="language" value="' . esc_attr($lang) . '"></label> ';
    $out .= '<label>Section <input type="text" name="section" value="' . esc_attr($section) . '"></label></p>';
    $out .= '<p><label>From <input type="date" name="from" value="' . esc_attr($from) . '"></label> ';
    $out .= '<label>To <input type="date" name="to" value="' . esc_attr($to) . '"></label></p>';
    $out .= '<p><button type="submit">Search</button></p>';
    $out .= '</form>';
    if (!bd_search_rate_limit_ok()) {
        $out .= '<p class="bd-search-rate">Too many searches. Please wait a minute.</p></div>';
        return $out;
    }
    $res = bd_public_search($q, ['desk' => $desk, 'language' => $lang, 'section' => $section, 'from' => $from, 'to' => $to], $cursor, 20);
    $out .= '<p class="bd-search-count">' . (int) $res['count'] . ' result(s)</p>';
    $out .= '<ul class="bd-search-results">';
    foreach ($res['results'] as $r) {
        $out .= '<li><a href="' . esc_url($r['url']) . '">' . esc_html($r['title']) . '</a>';
        if ($r['lead'] !== '') $out .= '<br><span class="bd-search-lead">' . esc_html($r['lead']) . '</span>';
        $out .= '<br><small>' . esc_html($r['edition']) . ' / ' . esc_html($r['language']) . ' / ' . esc_html($r['section']) . ' / ' . esc_html($r['date']) . '</small></li>';
    }
    $out .= '</ul>';
    if ($res['next_cursor'] > 0) {
        $qs = http_build_query(array_filter(['q' => $q, 'desk' => $desk, 'language' => $lang, 'section' => $section, 'from' => $from, 'to' => $to, 'cursor' => $res['next_cursor']], fn($v) => $v !== '' && $v !== 0 && $v !== null));
        $out .= '<p><a href="' . esc_url(home_url('/search/?' . $qs)) . '">Next page</a></p>';
    }
    $out .= '</div>';
    return $out;
}

add_action('init', function () {
    add_rewrite_rule('^search/?$', 'index.php?bd_search=1', 'top');
    add_filter('query_vars', function ($v) { $v[] = 'bd_search'; $v[] = 'bd_search_cursor'; return $v; });
});

add_action('template_redirect', function () {
    if (!get_query_var('bd_search')) return;
    // collect filters from query string
    $filters = [
        'q' => isset($_GET['q']) ? sanitize_text_field(wp_unslash((string) $_GET['q'])) : '',
        'desk' => isset($_GET['desk']) ? sanitize_key((string) $_GET['desk']) : '',
        'language' => isset($_GET['language']) ? sanitize_key((string) $_GET['language']) : '',
        'section' => isset($_GET['section']) ? sanitize_key((string) $_GET['section']) : '',
        'from' => isset($_GET['from']) ? sanitize_text_field((string) $_GET['from']) : '',
        'to' => isset($_GET['to']) ? sanitize_text_field((string) $_GET['to']) : '',
        'cursor' => isset($_GET['cursor']) ? (int) $_GET['cursor'] : 0,
    ];
    status_header(200); nocache_headers();
    get_header();
    echo bd_search_render($filters);
    get_footer();
    exit;
}, 5);
