<?php
/**
 * JobDesk + real Action Scheduler (BD-610).
 * Needs the real action-scheduler plugin active. Both dev stacks ship it:
 *   blank-desk/dev-plugins/action-scheduler (staging mounts) and
 *   wordpress-plain/wordpress/wp-content/plugins/action-scheduler (plain copy).
 * It is a counted suite: it fails, it does not skip, when Action Scheduler is missing.
 */
defined('ABSPATH') || exit;

if (!function_exists('as_schedule_single_action') || !class_exists('ActionScheduler')) {
    echo "FAIL action-scheduler is not active; activate dev-plugins/action-scheduler in this stack.\n";
    echo "\nACTION_SCHEDULER_FAIL pass=0 fail=1\n";
    echo "0 passed, 1 failed\n";
    exit(1);
}

$pass = 0; $fail = 0;
$ok = function (string $name, bool $cond, string $extra = '') use (&$pass, &$fail): void {
    if ($cond) { $pass++; echo "PASS $name" . ($extra !== '' ? " ($extra)" : '') . "\n"; }
    else { $fail++; echo "FAIL $name" . ($extra !== '' ? " ($extra)" : '') . "\n"; }
};

global $wpdb;
$admins = get_users(['role' => 'administrator', 'number' => 1]);
$admin = $admins ? (int) $admins[0]->ID : 0;
wp_set_current_user($admin);

$key = 'jdtest:as:' . time() . ':' . wp_generate_password(4, false);
$providers = static function (array $map): array {
    $map['as_probe'] = static fn(array $item, array $p): array => ['status' => 'done', 'outcome' => 'action scheduler ran job ' . (int) $item['id'], 'error' => ''];
    return $map;
};
add_filter('bd_sched_provider_handlers', $providers);

$r = bd_sched_enqueue('provider_work', ['provider' => 'as_probe', 'task' => 'real-as-proof'], ['key' => $key, 'actor' => 'user', 'target' => 'as-probe']);
$ok('enqueue accepted', !empty($r['ok']) && !empty($r['id']), json_encode($r));
$id = (int) ($r['id'] ?? 0);
$asId = (int) ($r['as_action_id'] ?? 0);
$ok('action scheduler id stored', $asId > 0, 'as_action_id=' . $asId);

$row = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$wpdb->prefix}bd_sched_items WHERE id=%d", $id), ARRAY_A);
$ok('item queued with stored id', $row && $row['status'] === 'queued' && (int) $row['as_action_id'] === $asId, $row ? 'status=' . $row['status'] . ' as=' . $row['as_action_id'] . ' attempts=' . $row['attempts'] : 'no row');

$asTable = $wpdb->prefix . 'actionscheduler_actions';
$as = $wpdb->get_row($wpdb->prepare("SELECT action_id, hook, status FROM {$asTable} WHERE action_id=%d", $asId), ARRAY_A);
$ok('action scheduler row exists', (bool) $as, $as ? 'hook=' . $as['hook'] . ' status=' . $as['status'] : 'missing');
$ok('action hook is bd_sched_process_item', $as && $as['hook'] === 'bd_sched_process_item');
$ok('action scheduler status pending', $as && in_array($as['status'], ['pending', 'in-progress'], true), (string) ($as['status'] ?? ''));

// The own runner must skip an Action Scheduler-owned item.
bd_sched_run_due(20, true);
$row = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$wpdb->prefix}bd_sched_items WHERE id=%d", $id), ARRAY_A);
$ok('own runner skips AS-owned item', $row && $row['status'] === 'queued' && (int) $row['attempts'] === 0, $row ? 'status=' . $row['status'] . ' attempts=' . $row['attempts'] : 'no row');

// Real Action Scheduler queue runner.
do_action('action_scheduler_run_queue', 'Single');

$row = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$wpdb->prefix}bd_sched_items WHERE id=%d", $id), ARRAY_A);
$ok('item done through Action Scheduler', $row && $row['status'] === 'done', $row ? 'status=' . $row['status'] . ' outcome=' . $row['outcome'] : 'no row');
$ok('per-item outcome recorded', $row && str_contains((string) $row['outcome'], 'action scheduler ran job ' . $id), (string) ($row['outcome'] ?? ''));
$ok('attempts recorded', $row && (int) $row['attempts'] === 1, $row ? 'attempts=' . $row['attempts'] : '');
$ok('stored action id still matches', $row && (int) $row['as_action_id'] === $asId);
$as = $wpdb->get_row($wpdb->prepare("SELECT action_id, status FROM {$asTable} WHERE action_id=%d", $asId), ARRAY_A);
$ok('action scheduler action complete', $as && $as['status'] === 'complete', $as ? 'status=' . $as['status'] : 'missing');

// Duplicate key returns the same row and does not create a new AS action.
$r2 = bd_sched_enqueue('provider_work', ['provider' => 'as_probe', 'task' => 'real-as-proof'], ['key' => $key, 'actor' => 'user', 'target' => 'as-probe']);
$ok('duplicate key returns same item', !empty($r2['duplicate']) && (int) $r2['id'] === $id, json_encode($r2));
$cnt = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$asTable} WHERE hook=%s AND status='pending'", 'bd_sched_process_item'));
$ok('no extra pending AS action from duplicate', $cnt === 0, 'pending=' . $cnt);

// Cleanup this test's rows.
$wpdb->delete($wpdb->prefix . 'bd_sched_items', ['id' => $id], ['%d']);
$wpdb->delete($asTable, ['action_id' => $asId], ['%d']);
$wpdb->delete($wpdb->prefix . 'actionscheduler_logs', ['action_id' => $asId], ['%d']);
remove_filter('bd_sched_provider_handlers', $providers);

echo "\n" . ($fail === 0 ? 'ACTION_SCHEDULER_OK' : 'ACTION_SCHEDULER_FAIL') . " pass=$pass fail=$fail\n";
// Canonical line so check-all discovery counts this suite like every other one.
echo "$pass passed, $fail failed\n";
exit($fail > 0 ? 1 : 0);
