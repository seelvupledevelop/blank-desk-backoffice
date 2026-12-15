<?php
// Performance log (PLAN-002). Plugins own rendering; no theme rule.
defined('ABSPATH') || exit;

// Ring buffer size.
define('BD_PERF_RING', 20);

/** Record only probes, signed-in admins, or a 1-in-100 anonymous sample; never WP-CLI. */
function bd_perf_should_record(): bool {
    if (defined('WP_CLI') && WP_CLI) return false;
    if (isset($_GET['bd_perf_probe'])) return true;
    if (function_exists('is_user_logged_in') && is_user_logged_in() && current_user_can('manage_options')) return true;
    $rate = (int) apply_filters('bd_perf_sample_rate', 100);
    if ($rate < 1) return false;
    if ($rate === 1) return true;
    $ip = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
    if ($ip === '127.0.0.1' || $ip === '::1') return false;
    return wp_rand(1, $rate) === 1;
}

function bd_perf_record(): void {
    if (!bd_perf_should_record()) return;
    global $wpdb;
    $queries = (int) (is_array($wpdb->queries) ? count($wpdb->queries) : 0);
    // SAVEQUERIES may be off; fall back to 0.
    $elapsed = 0.0;
    if (function_exists('timer_stop')) {
        $elapsed = (float) timer_stop(0, 6);
    }
    $entry = [
        'at'      => current_time('mysql'),
        'queries' => $queries,
        'elapsed' => $elapsed,
        'url'     => isset($_SERVER['REQUEST_URI']) ? (string) $_SERVER['REQUEST_URI'] : '',
    ];
    $ring = get_option('bd_perf_ring', []);
    if (!is_array($ring)) $ring = [];
    $ring = bd_perf_ring_push($ring, $entry);
    update_option('bd_perf_ring', $ring, false);
    update_option('bd_perf_last', $entry, false);
}

add_action('shutdown', 'bd_perf_record', 999);

/** Append one entry and keep the ring at BD_PERF_RING, oldest dropped first. */
function bd_perf_ring_push(array $ring, array $entry): array {
    $ring[] = $entry;
    return count($ring) > BD_PERF_RING ? array_slice($ring, -BD_PERF_RING) : $ring;
}

function bd_perf_last(): array {
    $v = get_option('bd_perf_last', []);
    return is_array($v) ? $v : [];
}

function bd_perf_ring(): array {
    $v = get_option('bd_perf_ring', []);
    return is_array($v) ? $v : [];
}

// Admin page.
add_action('admin_menu', function () {
    add_submenu_page('bd', 'Perf', 'Perf', 'manage_options', 'bd-perf', 'bd_perf_page');
});

function bd_perf_page(): void {
    $last = bd_perf_last();
    $ring = bd_perf_ring();
    echo '<div class="wrap"><h1>Performance log</h1>';
    echo '<p>Last request: ';
    if ($last) {
        echo esc_html((string)($last['at'] ?? '')) . ' | queries=' . esc_html((string)($last['queries'] ?? 0)) . ' | elapsed=' . esc_html((string)($last['elapsed'] ?? 0)) . 's | ' . esc_html((string)($last['url'] ?? ''));
    } else {
        echo 'none';
    }
    echo '</p>';
    echo '<table class="widefat striped"><thead><tr><th>At</th><th>Queries</th><th>Elapsed (s)</th><th>URL</th></tr></thead><tbody>';
    foreach (array_reverse($ring) as $r) {
        echo '<tr><td>' . esc_html((string)($r['at'] ?? '')) . '</td><td>' . esc_html((string)($r['queries'] ?? 0)) . '</td><td>' . esc_html((string)($r['elapsed'] ?? 0)) . '</td><td>' . esc_html((string)($r['url'] ?? '')) . '</td></tr>';
    }
    echo '</tbody></table></div>';
}
