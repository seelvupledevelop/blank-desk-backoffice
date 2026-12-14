<?php
/**
 * Live checks: front page plan (BD-502).
 * Run inside the stack (the repo tests folder is mounted at /bd-tests):
 *   wp eval-file /bd-tests/live-frontpage.php --allow-root
 * The plan round-trips, bad input is filtered, and the old plan is put back.
 */
if (!defined('ABSPATH')) { require_once dirname(__DIR__, 3) . '/wp-load.php'; }

global $wpdb;
$GLOBALS['fp_ok'] = 0;
$GLOBALS['fp_fail'] = 0;
function fpcheck(string $name, bool $pass, string $detail = ''): void {
    if ($pass) { $GLOBALS['fp_ok']++; echo "PASS $name\n"; }
    else { $GLOBALS['fp_fail']++; echo "FAIL $name $detail\n"; }
}

fpcheck('frontpage-functions-present', function_exists('bd_front_page_ids') && function_exists('bd_front_page_set'));

$before = bd_front_page_ids();
fpcheck('frontpage-reads-list', is_array($before));

// A real story, so the plan carries a real id.
$story = (int) $wpdb->get_var("SELECT ID FROM {$wpdb->posts} WHERE post_type='bd_story' ORDER BY ID ASC LIMIT 1");
fpcheck('frontpage-has-a-story', $story > 0, 'story=' . $story);

bd_front_page_set([$story]);
fpcheck('frontpage-set-roundtrip', bd_front_page_ids() === [$story], json_encode(bd_front_page_ids()));

// Duplicates, zeros and strings that are not ids are dropped, not stored.
bd_front_page_set([$story, $story, 0, (string) $story]);
fpcheck('frontpage-drops-duplicates', bd_front_page_ids() === [$story], json_encode(bd_front_page_ids()));
bd_front_page_set([]);
fpcheck('frontpage-empty-plan', bd_front_page_ids() === [], json_encode(bd_front_page_ids()));

// Put the old plan back, whatever it was.
bd_front_page_set($before);
fpcheck('frontpage-restored', bd_front_page_ids() === $before, json_encode(bd_front_page_ids()));

echo "\n" . $GLOBALS['fp_ok'] . ' passed, ' . $GLOBALS['fp_fail'] . " failed\n";
if ($GLOBALS['fp_fail'] > 0) exit(1);
