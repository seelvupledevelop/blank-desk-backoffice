<?php
/**
 * Live checks: performance log (PLAN-002).
 * Run inside the stack (the repo tests folder is mounted at /bd-tests):
 *   wp eval-file /bd-tests/live-perf.php --allow-root
 * The ring rule, one real web request that is recorded, and the admin page.
 */
if (!defined('ABSPATH')) { require_once dirname(__DIR__, 3) . '/wp-load.php'; }

$GLOBALS['p_ok'] = 0;
$GLOBALS['p_fail'] = 0;
function pcheck(string $name, bool $pass, string $detail = ''): void {
    if ($pass) { $GLOBALS['p_ok']++; echo "PASS $name\n"; }
    else { $GLOBALS['p_fail']++; echo "FAIL $name $detail\n"; }
}

pcheck('perf-functions-present', function_exists('bd_perf_last') && function_exists('bd_perf_ring') && function_exists('bd_perf_record'));
pcheck('perf-ring-size-20', defined('BD_PERF_RING') && BD_PERF_RING === 20, (string) (defined('BD_PERF_RING') ? BD_PERF_RING : 'not defined'));
pcheck('perf-ring-push-present', function_exists('bd_perf_ring_push'));

// The ring keeps the newest BD_PERF_RING entries, oldest dropped first.
$ring = [];
for ($i = 1; $i <= 25; $i++) $ring = bd_perf_ring_push($ring, ['at' => '2026-12-14 00:00:00', 'n' => $i]);
pcheck('perf-ring-trims', count($ring) === 20, 'count=' . count($ring));
pcheck('perf-ring-keeps-newest', (int) ($ring[19]['n'] ?? 0) === 25 && (int) ($ring[0]['n'] ?? 0) === 6, json_encode([$ring[0]['n'] ?? null, $ring[19]['n'] ?? null]));

// A CLI call must not record: the writer is the web request, not the CLI run.
wp_cache_flush();
$beforeLast = bd_perf_last();
bd_perf_record();
pcheck('perf-cli-does-not-record', bd_perf_last() === $beforeLast);

// One real web request is recorded by the shutdown hook. The probe string in the URL
// makes the record identifiable, so a full ring cannot hide it.
global $wpdb;
$perfActivity = static fn(): int => (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}bd_activity WHERE event='settings_saved' AND target IN ('bd_perf_ring','bd_perf_last')");
$perfActivityBefore = $perfActivity();
$stamp = (string) time();
$beforeRing = bd_perf_ring();
$peerCount = count($beforeRing);
$resp = wp_remote_get('http://wp/?bd_perf_probe=' . $stamp, ['timeout' => 10, 'redirection' => 0]);
$code = is_wp_error($resp) ? 0 : (int) wp_remote_retrieve_response_code($resp);
pcheck('perf-web-request-answered', $code === 200 || $code === 301 || $code === 302, 'code=' . $code . (is_wp_error($resp) ? ' ' . $resp->get_error_message() : ''));
// The web process wrote the option; this process may still hold its old value in the
// per-request option cache, so drop the cache before reading.
wp_cache_flush();
$last = bd_perf_last();
$afterRing = bd_perf_ring();
pcheck('perf-web-request-recorded', str_contains((string) ($last['url'] ?? ''), 'bd_perf_probe=' . $stamp), json_encode($last));
pcheck('perf-probe-adds-no-activity', $perfActivity() === $perfActivityBefore, 'activity ' . $perfActivityBefore . ' -> ' . $perfActivity());
$bounded = count($afterRing) <= 20 && ($peerCount >= 20 ? count($afterRing) === 20 : count($afterRing) === $peerCount + 1);
pcheck('perf-ring-stays-bounded', $bounded, 'ring ' . $peerCount . ' -> ' . count($afterRing));
pcheck('perf-last-has-time-and-url', !empty($last['at']) && !empty($last['url']), json_encode($last));
pcheck('perf-last-has-numbers', isset($last['queries'], $last['elapsed']) && is_numeric($last['queries']) && is_numeric($last['elapsed']), json_encode($last));
pcheck('perf-should-record-helper', function_exists('bd_perf_should_record'));
$lastBeforeNoise = bd_perf_last();
wp_remote_get('http://wp/?bd_perf_noise=' . $stamp, ['timeout' => 10, 'redirection' => 0]);
wp_cache_flush();
pcheck('perf-anonymous-request-not-recorded', bd_perf_last() === $lastBeforeNoise, json_encode(bd_perf_last()));

// The admin page renders the last entry and escapes it.
wp_set_current_user((int) get_users(['role' => 'administrator', 'number' => 1, 'fields' => 'ID'])[0]);
ob_start(); bd_perf_page(); $html = (string) ob_get_clean();
pcheck('perf-page-renders', str_contains($html, 'Performance log') && str_contains($html, 'Last request'), substr($html, 0, 120));
pcheck('perf-page-shows-url', str_contains($html, (string) ($last['url'] ?? 'x')), (string) ($last['url'] ?? ''));

echo "\n" . $GLOBALS['p_ok'] . ' passed, ' . $GLOBALS['p_fail'] . " failed\n";
if ($GLOBALS['p_fail'] > 0) exit(1);
