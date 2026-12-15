<?php
/**
 * Live checks for the H2 core slice commands.
 *
 * These run the real HTTP path against the running site:
 *   POST/GET http://127.0.0.1/wp-json/blank-desk/v1/ai/<command>
 * with a real WordPress login cookie and REST nonce for the admin user.
 * That exercises Apache, WordPress routing, route permission checks, the
 * registry dispatch, the handler and the editorial save service.
 *
 * Commands under test:
 * - /ai/get-editions (read) via bd_rest_get_editions()
 * - /ai/save-editions (write) via bd_rest_save_editions()
 *
 * The handler for save-editions accepts the REST/Hermes wrapper shape directly:
 * body = { "editions": [ edition, ... ] }. Realistic edition rows use the
 * editorial contract fields: code, segment, labels, languages, country, city,
 * roster.
 *
 * Negative cases:
 * - missing required key -> 400
 * - anonymous HTTP request -> 401 at the route permission gate
 * - no user at the command layer -> 403
 * - cookie without a REST nonce -> 401 (treated as anonymous)
 * - cookie with an invalid REST nonce -> 403
 *
 * Run inside the stack:
 *   wp eval-file wp-content/plugins/blank-desk-automation/tests/live-h2-core.php
 */

defined('ABSPATH') || exit;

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

// Container-local Apache listens on port 80. The site URL may carry a host port
// that is only published on the host, so do not use rest_url() inside the container.
$h2_base = rtrim((string) (getenv('H2_LIVE_BASE') ?: 'http://127.0.0.1/wp-json/blank-desk/v1/ai'), '/');

$h2_auth_headers = [];
$h2_session_token = '';
$h2_session_manager = null;
$h2_snapshot = get_option('bd_editions', []);

function h2_http(string $method, string $path, ?array $body = null, ?array $headers = null): array {
    global $h2_base, $h2_auth_headers;
    $hdrs = $headers ?? $h2_auth_headers;
    $args = ['headers' => $hdrs, 'timeout' => 20];
    if ($body !== null) {
        $args['body'] = wp_json_encode($body);
    }
    $url = $h2_base . '/' . $path;
    $resp = $method === 'GET' ? wp_remote_get($url, $args) : wp_remote_post($url, $args);
    if (is_wp_error($resp)) {
        return ['status' => 0, 'data' => ['wp_error' => $resp->get_error_message()], 'raw' => ''];
    }
    $raw = wp_remote_retrieve_body($resp);
    return [
        'status' => (int) wp_remote_retrieve_response_code($resp),
        'data'   => json_decode($raw, true),
        'raw'    => $raw,
    ];
}

// One predictable admin identity, the same way the admin screen authenticates:
// login cookie + REST nonce. Resolve the user by login first, then uid 1.
$admin = 0;
$by_login = get_users(['login' => 'deskadmin', 'fields' => 'ID']);
if (is_array($by_login) && isset($by_login[0])) {
    $admin = (int) $by_login[0];
}
if ($admin < 1) {
    $by_id = get_user_by('ID', 1);
    if ($by_id) {
        $admin = (int) $by_id->ID;
    }
}
if ($admin < 1) {
    echo "H2 core slice: cannot resolve admin user, aborting.\n";
    exit(2);
}

$h2_expiration = time() + 3600;
$h2_session_manager = WP_Session_Tokens::get_instance($admin);
$h2_session_token = $h2_session_manager->create($h2_expiration);
$h2_cookie = wp_generate_auth_cookie($admin, $h2_expiration, 'logged_in', $h2_session_token);
$_COOKIE[LOGGED_IN_COOKIE] = $h2_cookie;
wp_set_current_user($admin);
$h2_nonce = wp_create_nonce('wp_rest');
$h2_auth_headers = [
    'Content-Type' => 'application/json',
    'Cookie'       => LOGGED_IN_COOKIE . '=' . $h2_cookie,
    'X-WP-Nonce'   => $h2_nonce,
];
$h2_anon_headers = ['Content-Type' => 'application/json'];
$h2_cookie_only_headers = [
    'Content-Type' => 'application/json',
    'Cookie'       => LOGGED_IN_COOKIE . '=' . $h2_cookie,
];

// Restore the edition registry and destroy the test session even if the test
// dies mid-run. Delete the option cache first, because the HTTP saves run in a
// separate PHP process and this process's cache would be stale; update_option()
// skips the write when the cached old value equals the new value.
register_shutdown_function(function () use ($h2_session_manager, $h2_session_token) {
    $snap = $GLOBALS['h2_snapshot'] ?? null;
    if (is_array($snap)) {
        wp_cache_delete('bd_editions', 'options');
        update_option('bd_editions', $snap, false);
        wp_cache_delete('bd_editions', 'options');
    }
    if ($h2_session_manager !== null && $h2_session_token !== '') {
        $h2_session_manager->destroy($h2_session_token);
    }
});

echo "H2 core slice: get-editions and save-editions over HTTP\n";
echo "admin=$admin base=$h2_base editions_before=" . (is_array($h2_snapshot) ? count($h2_snapshot) : 0) . "\n";

// 1. get-editions over real HTTP returns the current registry.
$get = h2_http('GET', 'get-editions');
$codes = [];
$get_editions = [];
if ($get['status'] === 200 && is_array($get['data']['editions'] ?? null)) {
    $get_editions = $get['data']['editions'];
    $codes = array_map(
        fn($e) => (string) ($e['code'] ?? ''),
        $get_editions
    );
}
h2check(
    'h2-get-editions-200',
    $get['status'] === 200 && $codes !== [],
    json_encode($get['data'])
);

// 2. save-editions over real HTTP POST: send the GET result back as the
// caller sent it, plus one new edition.
$editions_payload = $get_editions;
$editions_payload[] = [
    'code'      => 'h2-http-test',
    'segment'   => 'H2 HTTP Test',
    'labels'    => ['en' => 'H2 HTTP Test'],
    'languages' => ['en' => ['code' => 'en', 'segment' => 'English', 'dir' => 'ltr']],
    'country'   => 'Testland',
    'city'      => 'Test City',
    'roster'    => 'test',
];
$first = h2_http('POST', 'save-editions', ['editions' => $editions_payload]);
$first_data = $first['data'];
$first_editions = $first_data['result']['editions'] ?? null;
$first_codes = is_array($first_editions)
    ? array_map(fn($e) => (string) ($e['code'] ?? ''), $first_editions)
    : [];
h2check(
    'h2-save-editions-200',
    $first['status'] === 200
        && ($first_data['command'] ?? '') === 'save-editions'
        && ($first_data['maps_to'] ?? '') === 'editions'
        && ($first_data['executed'] ?? false) === true
        && ($first_data['result']['ok'] ?? false) === true
        && ($first_data['result']['saved'] ?? false) === true,
    $first['raw']
);
h2check(
    'h2-save-editions-persisted',
    in_array('h2-http-test', $first_codes, true)
        && count($first_codes) === count($editions_payload),
    'codes=' . count($first_codes) . ' expected=' . count($editions_payload)
);

// Confirm the option in the database (bypass this process's stale cache).
wp_cache_delete('bd_editions', 'options');
$saved_option = get_option('bd_editions', []);
$saved_codes = is_array($saved_option)
    ? array_map(fn($e) => (string) ($e['code'] ?? ''), $saved_option)
    : [];
h2check(
    'h2-save-editions-option-written',
    in_array('h2-http-test', $saved_codes, true) && in_array('global', $saved_codes, true),
    'count=' . count($saved_codes)
);

// 3. missing required key returns 400 over real HTTP.
$missing = h2_http('POST', 'save-editions', ['segment' => 'only-segment']);
h2check(
    'h2-missing-required-key-400',
    $missing['status'] === 400,
    $missing['raw']
);

// 3b. an invalid edition row returns 400 from the editorial validation.
$bad_edition = h2_http('POST', 'save-editions', ['editions' => [[
    'code'      => 'h2-bad',
    'segment'   => 'Bad/Segment',
    'labels'    => ['en' => 'Bad'],
    'languages' => ['en' => ['code' => 'en', 'segment' => 'English', 'dir' => 'ltr']],
]]]);
h2check(
    'h2-bad-edition-400',
    $bad_edition['status'] === 400,
    $bad_edition['raw']
);

// 4a. anonymous HTTP request is rejected at the route permission gate (401).
$anon = h2_http('POST', 'save-editions', ['editions' => $editions_payload], $h2_anon_headers);
h2check(
    'h2-anon-http-401',
    $anon['status'] === 401 && ($anon['data']['code'] ?? '') === 'rest_forbidden',
    $anon['raw']
);

// 4b. command layer rejects no user with 403 (direct command call).
$direct_req = new WP_REST_Request('POST', '/blank-desk/v1/ai/save-editions');
$direct_req->set_header('content-type', 'application/json');
$direct_req->set_body(wp_json_encode(['editions' => $editions_payload]));
wp_set_current_user(0);
$direct = bd_rest_save_editions($direct_req);
$direct_status = 0;
$direct_code = '';
if (is_wp_error($direct)) {
    $edata = $direct->get_error_data();
    $direct_status = (int) ($edata['status'] ?? 0);
    $direct_code = (string) $direct->get_error_code();
}
h2check(
    'h2-command-no-user-403',
    $direct_status === 403 && $direct_code === 'bd_no_readable_user',
    'status=' . $direct_status . ' code=' . $direct_code
);
wp_set_current_user($admin);

// 4c. cookie without a REST nonce is treated as anonymous (401).
$no_nonce = h2_http('POST', 'save-editions', ['editions' => $editions_payload], $h2_cookie_only_headers);
h2check(
    'h2-cookie-nonce-missing-401',
    $no_nonce['status'] === 401 && ($no_nonce['data']['code'] ?? '') === 'rest_forbidden',
    $no_nonce['raw']
);

// 4d. cookie with a bad REST nonce is rejected (403 cookie check).
$bad_nonce_headers = $h2_cookie_only_headers;
$bad_nonce_headers['X-WP-Nonce'] = 'invalid-nonce';
$bad_nonce = h2_http('POST', 'save-editions', ['editions' => $editions_payload], $bad_nonce_headers);
h2check(
    'h2-cookie-nonce-invalid-403',
    $bad_nonce['status'] === 403 && ($bad_nonce['data']['code'] ?? '') === 'rest_cookie_invalid_nonce',
    $bad_nonce['raw']
);

// 5. replaying the same save over real HTTP is idempotent: same 200 result, no duplicate.
$replay = h2_http('POST', 'save-editions', ['editions' => $editions_payload]);
$replay_data = $replay['data'];
$replay_codes = is_array($replay_data['result']['editions'] ?? null)
    ? array_map(fn($e) => (string) ($e['code'] ?? ''), $replay_data['result']['editions'])
    : [];
h2check(
    'h2-idempotent-replay-200',
    $replay['status'] === 200
        && ($replay_data['result']['ok'] ?? false) === true
        && count($replay_codes) === count($editions_payload)
        && count(array_keys($replay_codes, 'h2-http-test', true)) === 1,
    $replay['raw']
);

// 6. get-editions after writes over real HTTP shows the new code.
$after = h2_http('GET', 'get-editions');
$after_codes = [];
if ($after['status'] === 200 && is_array($after['data']['editions'] ?? null)) {
    $after_codes = array_map(
        fn($e) => (string) ($e['code'] ?? ''),
        $after['data']['editions']
    );
}
h2check(
    'h2-get-editions-after-writes',
    in_array('h2-http-test', $after_codes, true) && in_array('global', $after_codes, true),
    'codes=' . count($after_codes)
);

// 7. A GET then POST round trip keeps country, city and roster for every
// edition, including the newly added one.
$before_map = [];
foreach ($get_editions as $e) {
    $before_map[(string) ($e['code'] ?? '')] = $e;
}
$after_map = [];
foreach (($after['data']['editions'] ?? []) as $e) {
    $after_map[(string) ($e['code'] ?? '')] = $e;
}
$roundtrip_ok = true;
$roundtrip_detail = '';
foreach ($before_map as $code => $row) {
    if (!isset($after_map[$code])) {
        $roundtrip_ok = false;
        $roundtrip_detail = $code . ' missing after save';
        break;
    }
    foreach (['country', 'city', 'roster'] as $field) {
        if ((string) ($after_map[$code][$field] ?? '') !== (string) ($row[$field] ?? '')) {
            $roundtrip_ok = false;
            $roundtrip_detail = $code . '.' . $field . ' before=' . (string) ($row[$field] ?? '') . ' after=' . (string) ($after_map[$code][$field] ?? '');
            break 2;
        }
    }
}
if ($roundtrip_ok) {
    foreach (['country', 'city', 'roster'] as $field) {
        if ((string) ($after_map['h2-http-test'][$field] ?? '') !== (string) $editions_payload[count($editions_payload) - 1][$field]) {
            $roundtrip_ok = false;
            $roundtrip_detail = 'h2-http-test.' . $field . ' lost';
            break;
        }
    }
}
h2check(
    'h2-roundtrip-preserves-fields',
    $roundtrip_ok,
    $roundtrip_detail
);

// Restore the original editions so this test does not pollute the registry.
if (is_array($h2_snapshot)) {
    wp_cache_delete('bd_editions', 'options');
    update_option('bd_editions', $h2_snapshot, false);
    wp_cache_delete('bd_editions', 'options');
}

echo "H2 core slice: $ok ok, $fail fail.\n";
exit($fail > 0 ? 1 : 0);
