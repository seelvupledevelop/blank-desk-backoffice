<?php
/**
 * Full-suite smoke check for a Blank Desk install (BD-620).
 * Run: wp eval-file wp-content/plugins/blank-desk-core/install/../../../../smoke? No:
 * copy or mount this file and run `wp eval-file suite-smoke.php`.
 * Checks: all 26 plugins active, all required tables exist, admin menus registered without
 * slug collisions, every blank-desk REST route answers OPTIONS/GET under 500,
 * and no PHP warnings/notices surface during the run.
 */
defined('ABSPATH') || exit;

$pass = 0; $fail = 0; $notes = [];
$ok = function (string $name, bool $cond, string $extra = '') use (&$pass, &$fail): void {
    if ($cond) { $pass++; echo "PASS $name" . ($extra !== '' ? " ($extra)" : '') . "\n"; }
    else { $fail++; echo "FAIL $name" . ($extra !== '' ? " ($extra)" : '') . "\n"; }
};

$admins = get_users(['role' => 'administrator', 'number' => 1]);
$admin = $admins ? (int) $admins[0]->ID : 0;
wp_set_current_user($admin);

$php = [];
set_error_handler(function (int $no, string $msg, string $file, int $line) use (&$php): bool {
    if (!(error_reporting() & $no)) return false;
    if (in_array($no, [E_WARNING, E_NOTICE, E_DEPRECATED, E_USER_WARNING, E_USER_NOTICE, E_USER_DEPRECATED], true)) {
        $php[] = "[$no] $msg @ " . basename($file) . ":$line";
        return true;
    }
    return false;
});

// 1. Plugins
$dirs = function_exists('bd_plugin_dirs') ? bd_plugin_dirs() : [];
$ok('plugin list declared 26', count($dirs) === 26, (string) count($dirs));
require_once ABSPATH . 'wp-admin/includes/plugin.php';
$active = (array) get_option('active_plugins', []);
foreach ($dirs as $dir) {
    $hit = false;
    foreach ($active as $a) { if (str_starts_with($a, $dir . '/')) { $hit = true; break; } }
    $ok("plugin active $dir", $hit);
}

// 2. Tables
global $wpdb;
$want = ['bd_story_meta','bd_redirects','bd_audit','bd_activity','bd_login_log','bd_nl_campaign','bd_memberships','bd_placements','bd_ad_placements','bd_issues','bd_jobs','bd_idempotency','bd_newsletter','bd_consent','bd_stats','bd_cookie_consent','bd_geo_stats','bd_heat_stats','bd_mail_log','bd_sched_items','bd_newspaper_layout','bd_newspaper_layout_versions','bd_presentations','bd_backups','bd_news_jobs','bd_news_items','bd_news_drafts','bd_news_reviews','bd_news_locks','bd_news_days','bd_news_intake','bd_webhook_endpoints','bd_webhook_outbox','bd_mcp_keys','bdg_grids','bdg_revisions'];
foreach ($want as $t) {
    $ok("table $t", (bool) $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->prefix . $t)));
}

// 3. Admin menus
require_once ABSPATH . 'wp-admin/includes/admin.php';
do_action('admin_menu');
global $menu, $submenu;
$top = []; $bdSub = [];
foreach ((array) $menu as $m) {
    $slug = (string) ($m[2] ?? '');
    if ($slug === '' || (strpos($slug, 'bd') !== 0 && stripos((string) ($m[0] ?? ''), 'Blank Desk') === false && stripos((string) ($m[0] ?? ''), 'Statistics') === false && stripos((string) ($m[0] ?? ''), 'Background Jobs') === false)) continue;
    if (isset($top[$slug])) $ok("menu slug unique $slug", false, 'duplicate');
    $top[$slug] = (string) ($m[0] ?? '');
}
$ok('one Blank Desk top menu', count($top) === 1 && isset($top['bd']), implode(',', array_keys($top)));
foreach ((array) ($submenu['bd'] ?? []) as $s) {
    $slug = (string) ($s[2] ?? '');
    if ($slug === '') continue;
    if (isset($bdSub[$slug])) $ok("submenu slug unique $slug", false, 'duplicate');
    $bdSub[$slug] = (string) ($s[0] ?? '');
}
$ok('bd submenus count', count($bdSub) >= 23, (string) count($bdSub) . ' ' . implode(',', array_keys($bdSub)));
foreach (['bd-activity','bd-ads','bd-automation','bd-bulk','bd-editions','bd-front','bd-front-page','bd-health','bd-issues','bd-logins','bd-mfa','bd-migrate','bd-newsletter','bd-readers-newsletter','bd-perf','bd-podcast','bd-presentations','bd-directory','bd-distribution','bd-queue','bd-readers','bd-retention','bd-youtube','bd-mail','bd-mail-log','bd-consent','bd-backup','bd-jobdesk','bd-statdesk','change-blocks'] as $need) {
    $ok("submenu $need registered", isset($bdSub[$need]));
}
$ok('top menu bd registered', isset($top['bd']));

// 4. REST routes
$routes = rest_get_server()->get_routes();
$ns = [];
foreach ($routes as $route => $handlers) {
    if (strpos($route, '/blank-desk/') !== 0) continue;
    $ns[] = $route;
    $methods = [];
    foreach ($handlers as $h) { $methods = array_merge($methods, array_keys((array) ($h['methods'] ?? []))); }
    $methods = array_values(array_unique($methods));
    // OPTIONS must always answer < 500.
    $req = new WP_REST_Request('OPTIONS', $route);
    $res = rest_do_request($req);
    $st = (int) $res->get_status();
    $ok("REST OPTIONS $route", $st < 500, 'status ' . $st);
    if (in_array('GET', $methods, true)) {
        $path = preg_replace('#\(\?P<[^>]+>[^)]+\)#', '1', $route);
        $greq = new WP_REST_Request('GET', $path);
        $gres = rest_do_request($greq);
        $gst = (int) $gres->get_status();
        $ok("REST GET $path", $gst < 500, 'status ' . $gst);
    }
}
$ok('REST routes count', count($ns) >= 25, (string) count($ns));
foreach (['/blank-desk/v1/health','/blank-desk/v1/queue/items','/blank-desk/v1/statdesk','/blank-desk/v1/consent','/blank-desk/v1/activity','/blank-desk/v1/logins','/blank-desk/v1/newsletter/lists','/blank-desk/v1/newsletter/campaigns','/blank-desk/v1/stories','/blank-desk/v1/newspaper-layout'] as $need) {
    $ok("route $need", strpos(implode(' ', $ns), $need) !== false);
}

// 5. PHP warnings/notices from this run
$ok('no PHP notices/warnings during smoke', count($php) === 0, count($php) ? implode(' | ', array_slice(array_unique($php), 0, 8)) : 'clean');
restore_error_handler();

echo "\nSUITE_SMOKE pass=$pass fail=$fail\n";
exit($fail > 0 ? 1 : 0);
