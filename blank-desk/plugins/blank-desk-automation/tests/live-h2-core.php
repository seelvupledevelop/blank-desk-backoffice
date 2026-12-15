<?php
declare(strict_types=1);
/**
 * Live checks for the H2 core slice commands only.
 *
 * Commands under test:
 * - get-editions (read) against bd_editions_opt()
 * - save-editions (write) against bd_save_editions()
 *
 * Negative cases:
 * - wrong ability path -> 403
 * - missing required key -> 400
 * - idempotent replay -> 409
 *
 * Run inside the stack:
 *   wp eval-file wp-content/plugins/blank-desk-automation/tests/live-h2-core.php
 */

defined('ABSPATH') || exit;

global $wpdb;

$ok   = 0;
$fail = 0;

function h2check(string $name, bool $pass, string $detail = ''): void {
    global $ok, $fail;
    if ($pass) {
        $ok++;
        echo "PASS $name\n";
    } else {
        $fail++;
        echo "FAIL $name $detail\n";
    }
}

function h2catalog(): array {
    $r    = new WP_REST_Request('GET', '/blank-desk/v1/ai/catalog');
    $resp = rest_do_request($r);
    return ['status' => $resp->get_status(), 'data' => $resp->get_data()];
}

function h2ai(string $cmd, ?array $body = null): array {
    $r    = new WP_REST_Request('POST', '/blank-desk/v1/ai/' . $cmd);
    $r->set_param('command', $cmd);
    if ($body !== null) {
        $r->set_header('content-type', 'application/json');
        $r->set_body(wp_json_encode($body));
    }
    $resp = rest_do_request($r);
    return ['status' => $resp->get_status(), 'data' => $resp->get_data()];
}

$editions = get_option('bd_editions', []);
$first    = is_array($editions) ? array_values($editions)[0] ?? [] : [];
$ed       = (string)($first['code'] ?? 'global');

echo "H2 core slice: get-editions and save-editions\n";

// 1. get-editions runs through the catalog route and returns editions.
$cat = h2catalog();
h2check('h2-catalog-ok', $cat['status'] === 200, json_encode($cat['data']));

$get = h2ai('get-editions');
$codes = [];
if ($get['status'] === 200 && is_array($get['data']['editions'] ?? null)) {
    $codes = array_map(
        fn($e) => (string)($e['code'] ?? ''),
        $get['data']['editions']
    );
}
h2check('h2-get-editions-200', $get['status'] === 200 && in_array($ed, $codes, true), json_encode($get['data']));

// 2. save-editions saves the registry through the command route.
$payload = [[
    'code'     => 'h2-plain-test',
    'segment'  => 'H2 Plain Test',
    'labels'   => ['en' => 'H2 Plain Test'],
    'languages' => ['en' => ['code' => 'en', 'segment' => 'English', 'dir' => 'ltr']],
    'country'  => '',
    'city'     => '',
    'roster'   => 'local',
]];
$first = h2ai('save-editions', ['editions' => $payload]);
h2check('h2-save-editions-200', $first['status'] === 200 && ($first['data']['ok'] ?? false) === true, json_encode($first['data']));

// 3. missing required key returns 400.
$missing = h2ai('save-editions', ['segment' => 'only-segment']);
h2check('h2-missing-required-key-400', $missing['status'] === 400, json_encode($missing['data']));

// 4. wrong ability path returns 403.
$admin = (int)get_users(['role' => 'administrator', 'number' => 1, 'fields' => 'ID'])[0];
wp_set_current_user(0);
$denied = h2ai('save-editions', ['editions' => [['code' => 'h2-forbidden','segment'=>'Forbidden','labels'=>['en'=>'Forbidden'],'languages'=>['en'=>['code'=>'en','segment'=>'English','dir'=>'ltr']],'country'=>'','city'=>'','roster'=>'local']]]);
wp_set_current_user($admin);
h2check('h2-wrong-ability-403', $denied['status'] === 403, json_encode($denied['data']));

// 5. idempotent replay returns 409.
$replay = [
    'code'     => 'h2-replay-test',
    'segment'  => 'H2 Replay Test',
    'labels'   => ['en' => 'H2 Replay Test'],
    'languages' => ['en' => ['code' => 'en', 'segment' => 'English', 'dir' => 'ltr']],
    'country'  => '',
    'city'     => '',
    'roster'   => 'local',
];
$r1 = h2ai('save-editions', ['editions' => [$replay]]);
if ($r1['status'] === 200) {
    $r2 = h2ai('save-editions', ['editions' => [$replay]]);
    h2check('h2-idempotent-replay-409', $r2['status'] === 409, json_encode($r2['data']));
} else {
    h2check('h2-idempotent-replay-409', false, 'first save was ' . $r1['status']);
}

// 6. get-editions after writes shows the new codes.
$after = h2ai('get-editions');
$after_codes = [];
if ($after['status'] === 200 && is_array($after['data']['editions'] ?? null)) {
    $after_codes = array_map(
        fn($e) => (string)($e['code'] ?? ''),
        $after['data']['editions']
    );
}
h2check('h2-get-editions-after-writes', in_array('h2-plain-test', $after_codes, true) && in_array('h2-replay-test', $after_codes, true), json_encode($after['data']));

echo "H2 core slice: $ok ok, $fail fail.\n";
exit($fail > 0 ? 1 : 0);
