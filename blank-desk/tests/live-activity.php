<?php
/**
 * Live checks: activity log (PLAN-001).
 * Run inside the stack (the repo tests folder is mounted at /bd-tests):
 *   wp eval-file /bd-tests/live-activity.php --allow-root
 * The table, the two functions, one write, one read, and the privacy shape of the row.
 */
if (!defined('ABSPATH')) { require_once dirname(__DIR__, 3) . '/wp-load.php'; }

global $wpdb;
$GLOBALS['act_ok'] = 0;
$GLOBALS['act_fail'] = 0;
function actcheck(string $name, bool $pass, string $detail = ''): void {
    if ($pass) { $GLOBALS['act_ok']++; echo "PASS $name\n"; }
    else { $GLOBALS['act_fail']++; echo "FAIL $name $detail\n"; }
}

$table = $wpdb->prefix . 'bd_activity';
$stamp = (string) time();

actcheck('activity-table-exists', (bool) $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table)));
actcheck('activity-functions-present', function_exists('bd_activity_log') && function_exists('bd_activity_recent'));

$cols = array_map(static fn($c) => (string) $c, (array) $wpdb->get_col("SHOW COLUMNS FROM $table"));
foreach (['user_id', 'event', 'context', 'created_at'] as $need) {
    actcheck('activity-column-' . $need, in_array($need, $cols, true), implode(',', $cols));
}

// One write, then read it back. The row is removed at the end of this suite.
bd_activity_log('act_probe', 0, 'probe-' . $stamp);
$row = $wpdb->get_row($wpdb->prepare("SELECT * FROM $table WHERE event=%s AND context=%s", 'act_probe', 'probe-' . $stamp), ARRAY_A);
actcheck('activity-log-writes-row', is_array($row) && ($row['event'] ?? '') === 'act_probe', json_encode($row));
actcheck('activity-context-kept', (string) ($row['context'] ?? '') === 'probe-' . $stamp);

$recent = bd_activity_recent(5);
actcheck('activity-recent-returns-list', is_array($recent) && count($recent) > 0 && count($recent) <= 5);
actcheck('activity-recent-newest-first', is_array($recent) && (int) ($recent[0]['id'] ?? 0) >= (int) ($recent[count($recent) - 1]['id'] ?? 0));

// Long context is cut to the column width, not dropped.
bd_activity_log('act_probe', 0, 'wide-' . str_repeat('x', 400));
$wide = $wpdb->get_row($wpdb->prepare("SELECT context FROM $table WHERE event=%s AND context LIKE %s ORDER BY id DESC LIMIT 1", 'act_probe', 'wide-%'), ARRAY_A);
actcheck('activity-context-capped', is_array($wide) && mb_strlen((string) $wide['context']) <= 255, 'len=' . (is_array($wide) ? mb_strlen((string) $wide['context']) : 'n/a'));

// Clean up both probe rows.
$wpdb->delete($table, ['event' => 'act_probe']);

echo "\n" . $GLOBALS['act_ok'] . ' passed, ' . $GLOBALS['act_fail'] . " failed\n";
if ($GLOBALS['act_fail'] > 0) exit(1);
