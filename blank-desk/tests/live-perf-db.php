<?php
/**
 * Live checks: Query Monitor on dev/staging and the database performance budgets
 * (desk search, front-page queries, bulk preview, job queue indexes).
 * Run inside the stack (the repo tests folder is mounted at /bd-tests):
 *   wp eval-file /bd-tests/live-perf-db.php --allow-root
 */
if (!defined('ABSPATH')) { require_once dirname(__DIR__, 3) . '/wp-load.php'; }

global $wpdb;
$GLOBALS['pd_ok'] = 0;
$GLOBALS['pd_fail'] = 0;
function pdcheck(string $name, bool $pass, string $detail = ''): void {
    if ($pass) { $GLOBALS['pd_ok']++; echo "PASS $name\n"; }
    else { $GLOBALS['pd_fail']++; echo "FAIL $name $detail\n"; }
}
function pdreset(): void {
    wp_cache_flush();
    $GLOBALS['bd_story_translation_cache'] = [];
    if (function_exists('bd_memberships_invalidate')) bd_memberships_invalidate();
    if (function_exists('bd_front_plan_invalidate')) bd_front_plan_invalidate();
    unset($GLOBALS['bd_ad_memo']);
}
function pdmeasure(callable $fn): array {
    global $wpdb;
    pdreset();
    $start = $wpdb->num_queries;
    $t = microtime(true);
    $result = $fn();
    return [$result, $wpdb->num_queries - $start, (microtime(true) - $t) * 1000];
}
function pdrest(array $params, int $uid): array {
    wp_set_current_user($uid);
    $req = new WP_REST_Request('GET', '/blank-desk/v1/stories');
    $req->set_query_params($params);
    $res = rest_do_request($req);
    return [$res->get_status(), $res->get_data()];
}
function pdids(array $items): array {
    $ids = array_map(fn($i) => (int) ($i['id'] ?? 0), $items);
    sort($ids);
    return $ids;
}

$admin = (int) (get_users(['role' => 'administrator', 'number' => 1, 'fields' => 'ID'])[0] ?? 0);
pdcheck('perf-admin-user', $admin > 0, 'admin=' . $admin);

// 1. Query Monitor: active on dev/staging, visible to an admin, hidden from anonymous, and adding REST headers.
$active = (array) get_option('active_plugins', []);
pdcheck('qm-installed-active', defined('QM_VERSION') && in_array('query-monitor/query-monitor.php', $active, true), 'version=' . (defined('QM_VERSION') ? QM_VERSION : 'none'));
$exp = time() + 3600;
$tok = WP_Session_Tokens::get_instance($admin)->create($exp);
$li = wp_generate_auth_cookie($admin, $exp, 'logged_in', $tok);
$au = wp_generate_auth_cookie($admin, $exp, 'auth', $tok);
$cookie = 'wordpress_' . COOKIEHASH . '=' . $au . '; wordpress_logged_in_' . COOKIEHASH . '=' . $li;
$homeAdmin = wp_remote_get('http://wp/', ['timeout' => 15, 'headers' => ['Cookie' => $cookie]]);
$homeBody = wp_remote_retrieve_body($homeAdmin);
pdcheck('qm-admin-homepage', wp_remote_retrieve_response_code($homeAdmin) === 200 && (str_contains($homeBody, 'query-monitor') || str_contains($homeBody, 'id="qm"')), 'code=' . wp_remote_retrieve_response_code($homeAdmin) . ' len=' . strlen($homeBody));
$homeAnon = wp_remote_get('http://wp/', ['timeout' => 15]);
$anonBody = wp_remote_retrieve_body($homeAnon);
pdcheck('qm-anon-homepage-hidden', wp_remote_retrieve_response_code($homeAnon) === 200 && !str_contains($anonBody, 'query-monitor') && !str_contains($anonBody, 'id="qm"'), 'code=' . wp_remote_retrieve_response_code($homeAnon));
wp_set_current_user($admin);
$_COOKIE['wordpress_logged_in_' . COOKIEHASH] = $li;
$nonce = wp_create_nonce('wp_rest');
$restResp = wp_remote_get('http://wp/wp-json/blank-desk/v1/stories?limit=5', ['timeout' => 15, 'headers' => ['Cookie' => $cookie, 'X-WP-Nonce' => $nonce]]);
$rh = wp_remote_retrieve_headers($restResp);
$rh = method_exists($rh, 'getAll') ? $rh->getAll() : (array) $rh;
$qmHeaders = array_filter(array_keys($rh), fn($k) => stripos((string) $k, 'x-qm-') === 0);
pdcheck('qm-rest-headers', wp_remote_retrieve_response_code($restResp) === 200 && count($qmHeaders) > 0, 'code=' . wp_remote_retrieve_response_code($restResp) . ' headers=' . count($qmHeaders));

// 2. Desk search: SQL filters, cursor order, permission, and budgets. Compare sets with the pure Search::filter.
[$data, $qDefault] = pdmeasure(fn() => pdrest(['limit' => 20], $admin));
$itemsDefault = $data[1]['items'] ?? [];
pdcheck('search-default-budget', $data[0] === 200 && $qDefault <= 20, 'queries=' . $qDefault . ' status=' . $data[0]);
pdcheck('search-default-items', count($itemsDefault) > 0 && count($itemsDefault) <= 20, 'items=' . count($itemsDefault));

$edition = (string) $wpdb->get_var("SELECT meta_value FROM {$wpdb->postmeta} WHERE meta_key='bd_edition' AND meta_value<>'' ORDER BY post_id ASC LIMIT 1");
[$data, $qEdition] = pdmeasure(fn() => pdrest(['edition' => $edition, 'limit' => 10], $admin));
$itemsEdition = $data[1]['items'] ?? [];
$editionOk = $edition !== '';
foreach ($itemsEdition as $it) if (($it['edition'] ?? '') !== $edition) $editionOk = false;
pdcheck('search-filter-budget', $data[0] === 200 && $qEdition <= 20, 'queries=' . $qEdition . ' edition=' . $edition);
pdcheck('search-filter-match', $editionOk && count($itemsEdition) <= 10, 'items=' . count($itemsEdition));

$word = '';
foreach ($itemsDefault as $it) {
    foreach (preg_split('/[^A-Za-zÀ-ÿ0-9]+/u', (string) ($it['title'] ?? '')) ?: [] as $w) {
        if (mb_strlen($w, 'UTF-8') >= 4) { $word = $w; break 2; }
    }
}
if ($word === '') $word = 'the';
[$data, $qKw] = pdmeasure(fn() => pdrest(['keywords' => $word, 'limit' => 10], $admin));
$itemsKw = $data[1]['items'] ?? [];
$kwOk = true;
foreach ($itemsKw as $it) {
    $hay = mb_strtolower(((string) ($it['title'] ?? '')) . ' ' . ((string) ($it['lead'] ?? '')), 'UTF-8');
    if (!str_contains($hay, mb_strtolower($word, 'UTF-8'))) $kwOk = false;
}
pdcheck('search-keywords-budget', $data[0] === 200 && $qKw <= 20, 'queries=' . $qKw . ' keyword=' . $word);
pdcheck('search-keywords-match', $kwOk && count($itemsKw) > 0, 'items=' . count($itemsKw));

[$page1Data] = pdmeasure(fn() => pdrest(['limit' => 5], $admin));
$page1 = $page1Data[1]['items'] ?? [];
$cursor = (int) ($page1Data[1]['next_cursor'] ?? 0);
$page2 = [];
$ordered = true; $noOverlap = true;
if ($cursor > 0) {
    [$page2Data] = pdmeasure(fn() => pdrest(['limit' => 5, 'cursor' => $cursor], $admin));
    $page2 = $page2Data[1]['items'] ?? [];
    $prev = PHP_INT_MAX;
    foreach (array_merge($page1, $page2) as $it) {
        $u = (int) ($it['updated_at'] ?? 0);
        if ($u > $prev) $ordered = false;
        $prev = $u;
    }
    foreach ($page2 as $it) if ((int) ($it['updated_at'] ?? 0) >= $cursor) $ordered = false;
    $noOverlap = array_intersect(array_map(fn($i) => (int) $i['id'], $page1), array_map(fn($i) => (int) $i['id'], $page2)) === [];
}
pdcheck('search-pagination-ordered', $ordered, 'cursor=' . $cursor . ' page1=' . count($page1) . ' page2=' . count($page2));
pdcheck('search-pagination-no-overlap', $noOverlap, 'page1=' . count($page1) . ' page2=' . count($page2));

// Same shape and same result set as the old in-PHP filter, now with SQL filters and primed rows.
$allIds = array_map('intval', $wpdb->get_col("SELECT ID FROM {$wpdb->posts} WHERE post_type='bd_story' AND post_status NOT IN ('trash','auto-draft','inherit') ORDER BY ID ASC"));
$allRows = bd_story_rows($allIds);
$allowedRows = [];
foreach ($allRows as $row) {
    if ($row['status'] !== 'publish' && !bd_can($admin, $row['edition'], 'read_private', $row['language'], $row['primary_section'])) continue;
    $allowedRows[] = $row;
}
$legacy = ['default' => ['limit' => 100], 'edition' => ['edition' => $edition, 'limit' => 100], 'status' => ['status' => 'publish', 'limit' => 100], 'keywords' => ['keywords' => $word, 'limit' => 100]];
$legacyResults = [];
foreach ($legacy as $name => $params) {
    $expected = \EclecticEdition\BlankDesk\Search::filter($allowedRows, $params);
    [$status, $data] = pdrest($params, $admin);
    $got = $data['items'] ?? [];
    $legacyResults[$name] = pdids($expected['items'] ?? []) === pdids($got);
    pdcheck('search-matches-legacy-' . $name, $legacyResults[$name], 'expected=' . count($expected['items'] ?? []) . ' got=' . count($got));
}

// 3. Homepage: one query to pick the pair, primed story rows, Query Monitor output over HTTP.
[$pair, $qPair] = pdmeasure(fn() => bd_front_pair());
pdcheck('homepage-pair-budget', is_array($pair) && count($pair) === 2 && $qPair <= 6, 'queries=' . $qPair . ' pair=' . json_encode($pair));
$pairWarmBefore = $wpdb->num_queries;
$pairWarm = bd_front_pair();
$pairWarmQ = $wpdb->num_queries - $pairWarmBefore;
pdcheck('homepage-pair-cache-hit', $pairWarm === $pair && $pairWarmQ === 0, 'queries=' . $pairWarmQ);
bd_front_plan_invalidate();
pdcheck('homepage-pair-cache-cleared', get_option('bd_front_pair_v1', null) === null);

$ed = (string) ($pair[0] ?? 'global');
$lang = (string) ($pair[1] ?? 'en');
$table = $wpdb->prefix . 'bd_placements';
$oldRows = $wpdb->get_results($wpdb->prepare("SELECT * FROM {$table} WHERE edition=%s AND language=%s ORDER BY id ASC", $ed, $lang), ARRAY_A) ?: [];
$frontStories = array_values(array_filter($allRows, fn($r) => ($r['title'] ?? '') !== ''));
$pick = array_map(fn($r) => (int) $r['id'], array_slice($frontStories, 0, 2));
$savedPlan = ['top' => [$pick[0] ?? 0]];
if (!empty($pick[1])) $savedPlan['grid'] = [$pick[1]];
// The plan rows are written directly here: this test measures rendering cost, not the save permission path.
$savedOk = true;
foreach ($savedPlan as $slot => $ids) {
    $existing = $wpdb->get_row($wpdb->prepare("SELECT id FROM {$table} WHERE edition=%s AND language=%s AND slot=%s", $ed, $lang, $slot), ARRAY_A);
    $vals = ['story_ids' => wp_json_encode(array_map('intval', $ids)), 'layout_token' => 'grid'];
    if ($existing) { if ($wpdb->update($table, $vals, ['id' => (int) $existing['id']]) === false) $savedOk = false; }
    else { if ($wpdb->insert($table, $vals + ['edition' => $ed, 'language' => $lang, 'slot' => $slot]) === false) $savedOk = false; }
}
if (function_exists('bd_front_plan_invalidate')) bd_front_plan_invalidate();
[$html, $qFront] = pdmeasure(fn() => bd_frontpage_html($ed, $lang));
$title = $pick ? (string) get_the_title($pick[0]) : '';
pdcheck('homepage-html-budget', $savedOk && $qFront <= 15, 'queries=' . $qFront . ' saved=' . ($savedOk ? 'yes' : 'no'));
pdcheck('homepage-html-title', $html !== '' && $title !== '' && str_contains($html, $title), 'title=' . $title);

$restore = function () use ($wpdb, $table, $ed, $lang, $oldRows) {
    $wpdb->delete($table, ['edition' => $ed, 'language' => $lang]);
    foreach ($oldRows as $r) { unset($r['id']); $wpdb->insert($table, $r); }
    if (function_exists('bd_front_plan_invalidate')) bd_front_plan_invalidate();
};
$homeAdmin = wp_remote_get('http://wp/', ['timeout' => 15, 'headers' => ['Cookie' => $cookie]]);
$homeBody = wp_remote_retrieve_body($homeAdmin);
$homeTitle = $title !== '' && str_contains($homeBody, $title);
$homeQm = str_contains($homeBody, 'query-monitor') || str_contains($homeBody, 'id="qm"');
$restore();
pdcheck('homepage-http-admin-qm', wp_remote_retrieve_response_code($homeAdmin) === 200 && $homeQm && $homeTitle, 'code=' . wp_remote_retrieve_response_code($homeAdmin) . ' qm=' . ($homeQm ? 'yes' : 'no') . ' title=' . ($homeTitle ? 'yes' : 'no'));

// 3b. Redirect map cache, stale-map fallback, and 404/draft semantics.
$perfStamp = getmypid() . '-' . substr((string) time(), -6);
$mapFrom = 'old-map-' . $perfStamp;
$mapTo = 'Rome/Italian/Economy/test-article';
$wpdb->insert($wpdb->prefix . 'bd_redirects', ['from_path' => $mapFrom, 'to_path' => $mapTo]);
if (function_exists('bd_redirect_invalidate')) bd_redirect_invalidate();
[$redMap, $qRedCold] = pdmeasure(fn() => bd_redirect_map());
pdcheck('redirect-map-cold-budget', is_array($redMap) && isset($redMap[$mapFrom]) && $redMap[$mapFrom] === $mapTo && $qRedCold <= 4, 'queries=' . $qRedCold . ' rows=' . count($redMap));
unset($GLOBALS['bd_redirect_map_memo']);
$redBefore = $wpdb->num_queries;
$redTarget = bd_redirect_map_target($mapFrom);
$redWarmQ = $wpdb->num_queries - $redBefore;
pdcheck('redirect-map-warm-budget', $redTarget === $mapTo && $redWarmQ === 0, 'queries=' . $redWarmQ . ' target=' . (string) $redTarget);
$staleFrom = 'old-perf-' . $perfStamp;
$wpdb->insert($wpdb->prefix . 'bd_redirects', ['from_path' => $staleFrom, 'to_path' => $mapTo]);
$redHttp = wp_remote_get('http://wp/' . $staleFrom . '/', ['timeout' => 15, 'redirection' => 0, 'headers' => ['Cookie' => $cookie]]);
$redHeaders = wp_remote_retrieve_headers($redHttp);
$redHeaders = method_exists($redHeaders, 'getAll') ? $redHeaders->getAll() : (array) $redHeaders;
$redLoc = '';
foreach ($redHeaders as $hk => $hv) {
    if (strtolower((string) $hk) === 'location') { $redLoc = is_array($hv) ? (string) reset($hv) : (string) $hv; break; }
}
$redPath = trim((string) parse_url($redLoc, PHP_URL_PATH), '/');
pdcheck('redirect-table-fallback', wp_remote_retrieve_response_code($redHttp) === 301 && $redPath === $mapTo, 'code=' . wp_remote_retrieve_response_code($redHttp) . ' loc=' . $redLoc);
$wpdb->delete($wpdb->prefix . 'bd_redirects', ['from_path' => $mapFrom]);
$wpdb->delete($wpdb->prefix . 'bd_redirects', ['from_path' => $staleFrom]);
if (function_exists('bd_redirect_invalidate')) bd_redirect_invalidate();
$notFound = wp_remote_get('http://wp/Rome/Italian/Economy/no-such-perf-' . $perfStamp . '/', ['timeout' => 15, 'redirection' => 0, 'headers' => ['Cookie' => $cookie]]);
$draftResp = wp_remote_get('http://wp/Rome/Italian/Economy/rome-private-draft/', ['timeout' => 15, 'redirection' => 0, 'headers' => ['Cookie' => $cookie]]);
pdcheck('article-404-draft-semantics', wp_remote_retrieve_response_code($notFound) === 404 && wp_remote_retrieve_response_code($draftResp) === 404, 'notfound=' . wp_remote_retrieve_response_code($notFound) . ' draft=' . wp_remote_retrieve_response_code($draftResp));

// 3c. Front article over HTTP with Query Monitor: no redirect SQL, bounded total and one SEO group query.
if (function_exists('bd_redirect_invalidate')) bd_redirect_invalidate();
bd_redirect_map();
$articleResp = wp_remote_get('http://wp/Rome/Italian/Economy/test-article/', ['timeout' => 20, 'headers' => ['Cookie' => $cookie]]);
$articleBody = wp_remote_retrieve_body($articleResp);
$qmTotal = null; $qmRedirect = null; $qmGroup = null;
if (preg_match('/var QueryMonitorData = (\{.*?\});/s', $articleBody, $qmMatch)) {
    $qmData = json_decode($qmMatch[1], true);
    $qmQueries = $qmData['data']['db_queries']['data'] ?? null;
    if (is_array($qmQueries)) {
        $qmTotal = (int) ($qmQueries['total_qs'] ?? 0);
        $qmRedirect = 0; $qmGroup = 0;
        foreach ((array) ($qmQueries['rows'] ?? []) as $qr) {
            $sql = (string) ($qr['sql'] ?? '');
            if (str_contains($sql, 'wp_bd_redirects')) $qmRedirect++;
            if (str_contains($sql, 'bd_story_group')) $qmGroup++;
        }
    }
}
$testStory = bd_find_story('test-article');
$testUrl = $testStory ? bd_story_url($testStory) : '';
$artHreflang = $testStory && str_contains($articleBody, '<link rel="alternate" hreflang="it" href="' . esc_url($testUrl) . '">')
    && str_contains($articleBody, '<link rel="alternate" hreflang="x-default" href="' . esc_url($testUrl) . '">');
pdcheck('article-qm-redirect-budget', wp_remote_retrieve_response_code($articleResp) === 200 && $qmTotal !== null && $qmTotal <= 90 && $qmRedirect === 0, 'code=' . wp_remote_retrieve_response_code($articleResp) . ' total=' . (string) $qmTotal . ' redirect_rows=' . (string) $qmRedirect);
pdcheck('article-qm-seo-hreflang', $artHreflang && $qmGroup !== null && $qmGroup <= 2, 'group_rows=' . (string) $qmGroup . ' hreflang=' . ($artHreflang ? 'yes' : 'no'));

// 3d. Landing page fixtures: 10 stories stay at a constant query count and render all links.
$landRes = ['edition' => 'monaco', 'language' => 'fr', 'section' => 'culture'];
$landPrefix = 'perf-land-' . $perfStamp;
[$landEmptyHtml, $qLandEmpty] = pdmeasure(fn() => bd_landing_html($landRes));
$landIds = [];
for ($i = 1; $i <= 10; $i++) {
    $slug = $landPrefix . '-' . $i;
    $lid = (int) wp_insert_post(['post_type' => 'bd_story', 'post_title' => 'Perf Landing ' . $i . ' ' . $perfStamp, 'post_name' => $slug, 'post_status' => 'publish', 'post_content' => '']);
    if ($lid > 0) {
        $landIds[] = $lid;
        update_post_meta($lid, 'bd_edition', 'monaco');
        update_post_meta($lid, 'bd_language', 'fr');
        update_post_meta($lid, 'bd_primary_section', 'culture');
    }
}
[$landHtml, $qLand10] = pdmeasure(fn() => bd_landing_html($landRes));
$landAll = count($landIds) === 10;
for ($i = 1; $i <= 10; $i++) {
    if (!str_contains($landHtml, 'Perf Landing ' . $i . ' ' . $perfStamp)) $landAll = false;
    if (!str_contains($landHtml, '/Monaco/French/Culture/' . $landPrefix . '-' . $i)) $landAll = false;
}
pdcheck('landing-10-stories-budget', $landAll && $qLand10 <= 10, 'queries=' . $qLand10 . ' empty=' . $qLandEmpty . ' len=' . strlen($landHtml));
pdcheck('landing-n-plus-one-budget', $qLand10 - $qLandEmpty <= 4, 'empty=' . $qLandEmpty . ' ten=' . $qLand10);
foreach ($landIds as $lid) wp_delete_post($lid, true);
$wpdb->query($wpdb->prepare("DELETE FROM {$wpdb->prefix}bd_redirects WHERE from_path LIKE %s OR to_path LIKE %s", '%' . $landPrefix . '%', '%' . $landPrefix . '%'));
if (function_exists('bd_redirect_invalidate')) bd_redirect_invalidate();

// 3e. SEO hreflang: date order preserved, request cache reused, query budget bounded.
$seoClosure = null;
foreach (($GLOBALS['wp_filter']['wp_head']->callbacks[1] ?? []) as $cb) {
    $fn = $cb['function'] ?? null;
    if ($fn instanceof Closure) {
        $rf = new ReflectionFunction($fn);
        if (str_contains((string) $rf->getFileName(), 'blank-desk-seo')) $seoClosure = $fn;
    }
}
$seoIds = [];
$seoGroup = 'perf-seo-group-' . $perfStamp;
$seoSpecs = [
    ['en', 'global', '2026-12-14 10:00:00', 'Perf SEO EN'],
    ['fr', 'paris', '2026-12-13 10:00:00', 'Perf SEO FR'],
    ['it', 'rome', '2026-12-12 10:00:00', 'Perf SEO IT'],
    ['de', 'berlin', '2026-12-11 10:00:00', 'Perf SEO DE'],
    ['es', 'madrid', '2026-12-10 10:00:00', 'Perf SEO ES'],
];
foreach ($seoSpecs as [$langCode, $edCode, $date, $title]) {
    $slug = $seoGroup . '-' . $langCode;
    $sid = (int) wp_insert_post(['post_type' => 'bd_story', 'post_title' => $title, 'post_name' => $slug, 'post_status' => 'publish', 'post_date' => $date, 'post_content' => '']);
    if ($sid > 0) {
        $seoIds[$langCode] = $sid;
        update_post_meta($sid, 'bd_edition', $edCode);
        update_post_meta($sid, 'bd_language', $langCode);
        update_post_meta($sid, 'bd_primary_section', 'economy');
        update_post_meta($sid, 'bd_story_group', $seoGroup);
    }
}
$seoSource = (int) ($seoIds['it'] ?? 0);
$seoHead = ''; $qSeo = 0; $qSeoCached = 0; $seoLines = []; $seoExpected = [];
if ($seoClosure && $seoSource > 0 && count($seoIds) === 5) {
    $oldQuery = $GLOBALS['wp_query'] ?? null;
    $oldPost = $GLOBALS['post'] ?? null;
    $GLOBALS['wp_query'] = new WP_Query(['p' => $seoSource, 'post_type' => 'bd_story', 'post_status' => 'any']);
    $GLOBALS['wp_query']->the_post();
    [$seoHead, $qSeo] = pdmeasure(function () use ($seoClosure) { ob_start(); $seoClosure(); return (string) ob_get_clean(); });
    $seoBefore = $wpdb->num_queries;
    ob_start(); $seoClosure(); ob_end_clean();
    $qSeoCached = $wpdb->num_queries - $seoBefore;
    $GLOBALS['wp_query'] = $oldQuery;
    $GLOBALS['post'] = $oldPost;
    wp_reset_postdata();
    preg_match_all('#<link rel="alternate" hreflang="([^"]+)" href="([^"]+)">#', $seoHead, $seoMatch, PREG_SET_ORDER);
    foreach ($seoMatch as $mm) $seoLines[] = [$mm[1], $mm[2]];
    foreach ($seoSpecs as [$langCode]) $seoExpected[] = [$langCode, esc_url(bd_story_url((int) $seoIds[$langCode]))];
    $seoExpected[] = ['x-default', esc_url(bd_story_url($seoSource))];
}
pdcheck('seo-hreflang-exact-order', $seoLines === $seoExpected && count($seoExpected) === 6, 'lines=' . json_encode($seoLines));
pdcheck('seo-hreflang-budget', $seoClosure !== null && $qSeo <= 10, 'queries=' . $qSeo . ' cached_queries=' . $qSeoCached);
pdcheck('seo-hreflang-request-cache', $qSeoCached <= 1, 'cached_queries=' . $qSeoCached);
foreach ($seoIds as $sid) wp_delete_post((int) $sid, true);
$wpdb->query($wpdb->prepare("DELETE FROM {$wpdb->prefix}bd_redirects WHERE from_path LIKE %s OR to_path LIKE %s", '%' . $seoGroup . '%', '%' . $seoGroup . '%'));
if (function_exists('bd_redirect_invalidate')) bd_redirect_invalidate();
$GLOBALS['bd_story_translation_cache'] = [];

// 3f. Blocks usage scan: one pass fresh, transient cache hit without a scan.
if (function_exists('ChangeBlocks\\usage_counts')) {
    delete_transient('change_blocks_usage_v1');
    [$blocksFresh, $qBlocksFresh] = pdmeasure(fn() => ChangeBlocks\usage_counts(true));
    [$blocksWarm, $qBlocksWarm] = pdmeasure(fn() => ChangeBlocks\usage_counts());
    pdcheck('blocks-usage-scan-budget', is_array($blocksFresh) && isset($blocksFresh['blocks'], $blocksFresh['all_with_block']) && $qBlocksFresh <= 6, 'queries=' . $qBlocksFresh);
    pdcheck('blocks-usage-cache-budget', $blocksWarm === $blocksFresh && $qBlocksWarm <= 2, 'queries=' . $qBlocksWarm);
    delete_transient('change_blocks_usage_v1');
}

// 4. Bulk jobs: preview primes the whole batch, independent of the number of stories.
$bulkIds = array_slice($allIds, 0, 50);
$bulkIds = array_values(array_filter($bulkIds, fn($id) => get_post_type($id) === 'bd_story'));
[$plan, $qBulk] = pdmeasure(fn() => bd_bulk_preview($bulkIds, 'approve', $admin));
if (!empty($plan['job_id'])) $wpdb->delete($wpdb->prefix . 'bd_jobs', ['id' => (int) $plan['job_id']]);
pdcheck('bulk-preview-budget', !isset($plan['error']) && $qBulk <= 15, 'queries=' . $qBulk . ' ids=' . count($bulkIds));
pdcheck('bulk-preview-items', count($plan['items'] ?? []) === count($bulkIds) && count($bulkIds) > 0, 'items=' . count($plan['items'] ?? []) . ' ids=' . count($bulkIds));

// 5. Job queue indexes: cron claims queued jobs by status in id order.
foreach (['bd_jobs' => 'jobs', 'bd_sched_items' => 'sched'] as $tbl => $label) {
    $n = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM information_schema.statistics WHERE table_schema=DATABASE() AND table_name=%s AND index_name='status_id'", $wpdb->prefix . $tbl));
    pdcheck('index-' . $label . '-status-id', $n >= 2, 'table=' . $wpdb->prefix . $tbl . ' columns=' . $n);
}

// 6. Memberships memo: all 8 standalone fallbacks memoize reads and table existence; editorial repeat is free.
$fallbackDirs = ['ads', 'automation', 'compat', 'distribution', 'editorial', 'media', 'readers', 'seo'];
$fallbackBad = [];
foreach ($fallbackDirs as $d) {
    $f = WP_PLUGIN_DIR . '/blank-desk-' . $d . '/includes/core-fallback.php';
    $src = is_file($f) ? (string) file_get_contents($f) : '';
    if (!str_contains($src, "\$GLOBALS['bd_memberships_memo']") || !str_contains($src, "\$GLOBALS['bd_memberships_table_ok']")) $fallbackBad[] = $d;
}
pdcheck('fallback-memberships-memo-all-8', count($fallbackBad) === 0, implode(',', $fallbackBad));
if (function_exists('bd_memberships_invalidate')) bd_memberships_invalidate();
$beforeQ = $wpdb->num_queries;
$mRows1 = bd_memberships_for($admin);
$firstQ = $wpdb->num_queries - $beforeQ;
$beforeQ = $wpdb->num_queries;
$mRows2 = bd_memberships_for($admin);
$secondQ = $wpdb->num_queries - $beforeQ;
pdcheck('memberships-memo-repeat-no-query', $mRows1 === $mRows2 && $firstQ >= 1 && $secondQ === 0, 'queries=' . $firstQ . '/' . $secondQ);

WP_Session_Tokens::get_instance($admin)->destroy($tok);

echo "\n" . $GLOBALS['pd_ok'] . ' passed, ' . $GLOBALS['pd_fail'] . " failed\n";
if ($GLOBALS['pd_fail'] > 0) exit(1);
