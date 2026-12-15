# Performance log (PLAN-002)

Per-request performance is recorded in the `bd_perf_last` option and a ring buffer `bd_perf_ring` (last 20 requests).

- Fields: at, queries (count), elapsed (seconds), url.
- Recorded on shutdown (bd_perf_record) for probe requests (`bd_perf_probe`), signed-in admins, or a 1-in-100
  anonymous sample; skipped on WP-CLI. `bd_perf_ring` and `bd_perf_last` writes are excluded from activity
  `settings_saved` logging.
- Query count requires SAVEQUERIES; otherwise 0.
- Admin view: bd menu -> Perf.
- No DB schema change.

## Query Monitor and database budgets (QM-PERF, 2026-12-15)

Query Monitor 4.2.0 runs on development and staging only (see `docs/query-monitor.md`). It is never in
`suite.json`, `plugins/` or `dist/`; `scripts/check-all.sh` fails if it is.

Measured on staging with the same 72 stories and 1,535 jobs:
- Desk search default: 48 -> 10 queries (81.0 -> 41.6 ms; DB 21.6 -> 3.0 ms).
- Desk search with edition+language: 45 -> 9 queries; keywords: 45 -> 9 queries.
- Front pair: 18 -> 3 queries. Front-page HTML: 8 queries for 2 or 10 real stories (constant).
- Bulk preview: 20 ids 64 -> 8 queries; 50 ids 154 -> 7 queries.
- `bd_jobs` and `bd_sched_items` gained `KEY status_id (status,id)`; `bd_jobs` schema v4 and scheduler
  schema option `bd_sched_schema=2`.
- Live checks: `tests/live-perf-db.php` (25 checks). Exact numbers: `reports/query-monitor-perf-2026-12-15.txt`.

## Whole-codebase performance review (PERF-REVIEW, 2026-12-15)

Read-only review of all 24 plugins: `docs/performance-review-2026-12-15.md`. Ranked prompts P1-P4 for
per-request work, write amplification, unbounded queries/options, N+1 loops and repeated schema work.
No runtime code changed; no new query counts measured (stacks stopped).

## P2-06 applied — subscriber count (PERF-SUBSCRIBER-SQL, 2026-12-15)

- `bd_ui_user_counts()` now counts subscribers with one SQL query on `wp_usermeta` capabilities joined to `wp_users`
  (`meta_value LIKE '%"subscriber";b:1%'`) instead of `count_users()`. The 60-second transient is unchanged.
- Measured on plain (271 subscribers, 30 CLI runs): `count_users()` avg 1.367 ms vs the new SQL count avg 0.871 ms;
  both return 271. New `live-ui.php` check `ui-user-count-sql-matches-core` (sql=271 core=271); suite 52/0.
- Limits: fixture has 271 subscribers, not millions; timing is from WP-CLI, not a loaded web server.

## P3-12 and P3-13 applied — campaign keyset and indexed maps (PERF-CAMPAIGN-STORAGE, 2026-12-15)

Plain stack, WP-CLI, same fixture before and after: 5,000 confirmed rows for `perfbench/en`, 2,000-entry legacy
option maps for suppression, soft bounce and Stripe customers, batch size 25, mail stubbed by `pre_wp_mail`.

| Check | Before | After |
|---|---|---|
| `bd_queue_newsletter()` payload | 64,957 bytes, 2,000 suppressed addresses | 108 bytes, 0 suppressed |
| Recipient page read | full list 5,000 rows, 6.938 ms | keyset page 26 rows, 0.367 ms |
| One 25-mail batch | 19.4 ms, 6 queries | 14.5 ms, 7 queries (one extra count query, once per job) |
| 100 soft bounces | 560.5 ms | 167.0 ms |
| 100 hard bounces | 1,367.8 ms | 266.2 ms |
| 100 Stripe links | 501.9 ms | 138.2 ms |
| Stripe customer lookup | 0.311 ms | 0.116 ms |
| Option map growth | +9,580 soft / +5,690 suppression / +2,790 Stripe bytes | 0 growth |

Changes: `bd_newsletter` gained `soft_bounce_count` and `KEY status_edition_language_id`; campaign jobs store
`after_id` and page with `LIMIT batch+1`; suppression is `bd_newsletter.status`; Stripe lookup uses `bd_customer`
user meta. Schema v7 `bd_migrate_v7()` copies the legacy options once; they remain read-only fallback.
Focused plain tests: `live-upgrade` 31/0, `live-campaign` 26/0, `live-stripe` 25/0, `live-recon` 20/0,
`live-distribution` 28/0, `live-readers` 92/0, `live-global-desk` 21/0, `live-acceptance` 78/0, `live-newsletter`
50/0, `live-checkout` 15/0, `live-cron` 51/0, `live-settings-capability` 38/0, `tests/live-perf-db` 25/0,
`tables-check` 5/0. Limits: CLI fixture, not millions; full two-stack gate was not rerun.

## P2-07..P2-11 applied — Readers, health, dashboard and blocks caches (PERF-P2-CACHE, 2026-12-15)

Plain stack, WP-CLI, same fixture before and after: 284 subscribers (100 listed), 1,657 jobs (120 error rows),
30,581 audit rows, 3 temporary queue stories and 3 temporary published block/shortcode items (removed after both runs).
Counts are `$wpdb->num_queries` deltas; cold runs include transient checks and writes.

| Check | Before | After |
|---|---|---|
| Readers screen cold / warm | 110 / 102 | 22 / 3 |
| Newsletter queries in Readers screen | 100 (one per listed reader) | 1 |
| `bd_job_health()` cold / warm | 2 / 2 | 5 / 0 |
| Error rows loaded by `bd_job_health()` | 120 | 3 |
| `/health` REST cold / warm | 6 / 4 | 11 / 0 |
| Health screen cold / warm | 11 / 6 | 15 / 2 |
| Health screen after `/health` | 6 | 2 |
| Dashboard cold / warm | 25 / 3 | 27 / 3 |
| Queue count helper, one status cold | 6 (`bd_queue_rows`) | 1 (`bd_queue_count`, IDs + meta only) |
| Blocks screen cold / warm | 4 / 0 | 6 / 0 |

Changes: Readers preloads newsletter rows in one query and uses cached global role cards; `bd_job_health()` bounds the
error query to the newest row per kind and caches 60 seconds (cron invalidates it); `bd_health_totals()` shares cached
audit/job counts for `/health` and Health; `bd_queue_count()` counts only `bd_story` IDs and desk meta (bounded 200,
desk rights checked) and `bd_ui_queue_counts()` caches pending/changes per user for 60 seconds; `usage_counts()` scans
published posts/pages once for all blocks and shortcodes, caches five minutes and clears on save/delete/screen save.
The old dashboard queue path returned all `bd_story` rows (9 rows for 0 pending / 0 changes) because `WP_Query` dropped
the unregistered status; the new helper returned 2 pending / 1 changes for the 3 fixture stories.
Limits: small CLI fixture (3 block items), in-memory object cache active. Cache-miss runs pay transient write queries, so
cold counts can be higher while warm polls drop. Focused tests: `live-readers.php` 96/0, `live-ui.php` 61/0,
`live-cron.php` 54/0, `live-guard.php` 53/0, `live-admin.php` 95/0, `tests/live-perf-db.php` 25/0; `php -l` clean.
No full two-stack gate, browser check or million-row test was run; no dist zip rebuild; no commit, push or deploy.

## P1-01..P1-04 applied — version scan, perf writes and schema guards (PERF-P1-FIX, 2026-12-15)

Plain stack, fresh PHP front request through `wp-load.php` (no WP-CLI), same fixture; query counts are
`$wpdb->num_queries`. The baseline ran before the edits; the after run is the second request, with schema options and
the version transient already warm (the first warm-up request paid one transient write and no schema DDL).

| Check | Before | After |
|---|---|---|
| Anonymous homepage queries before shutdown | 47 | 41 |
| Anonymous homepage queries after shutdown (including `bd_perf_record()`) | 55 | 41 |
| Queries added at shutdown by `bd_perf_record()` | 8 | 0 |
| `bd_activity` rows added by one anonymous homepage view | 2 (`bd_perf_ring`, `bd_perf_last`) | 0 |
| `bd_newsletter_table()` queries with tables present | 4 | 0 on guard hit (dbDelta only on first load/upgrade) |
| Editorial DDL queries per request | 3 (`CREATE TABLE IF NOT EXISTS`) | 0 on guard hit (installer on first load/upgrade) |
| 20 warm `bd_versions_stamp()` calls | 8.601 ms (24 header reads per call) | 2.213 ms (stat signature only) |

Changes: `bd_versions_stamp()` reads a 10-minute `bd_versions_scan` transient keyed by a stat-only signature of the
24 plugin main files; admin, cron, WP-CLI and `bd_migrate_run()` always scan. `bd_perf_record()` returns early unless
the request has `bd_perf_probe`, a signed-in `manage_options` admin, or the 1-in-100 anonymous sample (filter
`bd_perf_sample_rate`; loopback skipped for deterministic local checks); activity `updated_option` ignores the two
perf options. `bd_newsletter_table()` and the new `bd_editorial_install()` are guarded by `bd_newsletter_schema` and
`bd_editorial_schema` and stamp the option only after their tables exist; the editorial installer runs on
`plugins_loaded` priority 19, before the seed guard, and on activation.
Focused plain tests: `tests/live-perf.php` 16/0, `live-upgrade.php` 34/0, `live-admin.php` 95/0, `live-acceptance.php`
78/0, `live-readers.php` 96/0, `live-newsletter.php` 50/0, `tests/live-activity.php` 11/0,
`live-activity-plugin.php` 17/0, `tests/live-perf-db.php` 25/0; `php -l` clean on changed and synced files.
Limits: single front-request CLI-style measurement on the plain fixture, not a loaded web server; admin/cron scans
still read the 24 plugin headers by design; no million-row test.

Full gate (`sh scripts/check-all.sh --compose docker-compose.staging.yml --both --install --report
reports/check-all-p1-fix-2026-12-15.txt`): exit 1, 147 passed / 4 failed / 0 skipped. Staging doctor (78 PASS, 2 WARN,
0 FAIL), all P1-focused live suites (`tests/live-perf.php` 16/0, `live-upgrade.php` 34/0), zips/checksums and the
clean-room install (`INSTALL_OK`, `SELFCHECK|pass=52 fail=0`) passed. The 4 failures are outside this change: plain has
an untracked `blank-desk-sessions` plugin (doctor plain and missing `live-sessions.php` suite), and
`tables-check.php` reports undocumented `bd_conversions`, `bd_nl_ab`, `bd_session_stats` from concurrent feature work.

## P1-05 + P2-11 front article/landing budgets (PERF-FRONT-BUDGETS, 2026-12-15)

Before/after measurements for the front request path and the Layout blocks usage scan. Query counts are
`$wpdb->num_queries` with fresh cache state; article counts are Query Monitor `QueryMonitorData` `total_qs` over an
admin HTTP request on plain with the redirect map warm. Landing pages output raw HTML without `wp_footer`, so QM has
no panel there; their counts use the same query counter around `bd_landing_story_ids()`/`bd_landing_html()`.

| Check | Before | After |
|---|---|---|
| Article HTTP admin QM total (plain, warm redirect map) | 78 | 77 |
| Article `wp_bd_redirects` SQL rows | 1 | 0 |
| Article `bd_story_group` SQL rows | 1 | 1 (SEO hreflang) |
| Landing HTML, 10 fixture stories (plain and staging) | 24 | 6 (constant) |
| Landing `/Rome/Italian/Economy/` | plain 10, staging 16 | plain 7, staging 9 |
| Front pair warm call | 3 | 0 |
| Redirect map warm lookup | 1 targeted SQL | 0 SQL (compressed option, 17,291 bytes for 1,474 rows) |
| SEO hreflang 5 variants, first call / repeat | 3 SQL / 0 SQL | 3 SQL / 0 SQL; exact lines and order |
| Blocks usage fresh / cached (P2-11) | one scan pass | 4-5 / 2 counted queries in test reset |

Changes: `blank-desk-core` adds `bd_redirect_map()`/`bd_redirect_map_target()`/`bd_redirect_invalidate()` and keeps a
direct table fallback (`bd_redirect_db_target()`) for article misses and 404s; redirect lookup runs only for
article/404 routes. `bd_story_translations()` gains group-ordered output and primes posts/meta on a cache miss;
`bd_landing_html()` primes IDs with `bd_story_prime_rows()`. `bd_front_pair()` caches the pair in `bd_front_pair_v1`
and `bd_front_plan_invalidate()` clears it. `blank-desk-seo` uses `bd_story_translations($id,true)` with the same
20-row limit, language skip, x-default and output order. `blank-desk-compat` invalidates the redirect map after its
redirect insert/delete. `tests/live-perf-db.php` grows from 25 to 40 live checks and adds redirect map cold/warm,
direct-table fallback, 404/draft semantics, article QM total/row budgets, landing 10-story and N+1 delta budgets,
front pair warm/cold cache checks, SEO exact order/budget/request-cache checks, and blocks usage fresh/cache budgets.

Focused results: `tests/live-perf-db.php` 40/0 on plain and staging; `live-seo.php` 22/0 both; `live-acceptance.php`
78/0 both; `live-global-desk.php` 21/0 both; `live-compat.php` 26/0 both; `live-admin.php` 95/0 plain; `live-ui.php`
61/0 plain; `tests/live-frontpage.php` 7/0 plain; `php -l` clean. Raw report:
`reports/query-monitor-front-budgets-2026-12-15.txt`.
Full gate: `sh scripts/check-all.sh --compose docker-compose.staging.yml --both --install --report
reports/check-all-front-budgets-2026-12-15.txt` -> exit 0, CHECK OK — 92 suites, 1,746 passed, 0 failed;
24 zips / 24 checksums OK; clean-room INSTALL_OK and SELFCHECK pass=52 fail=0.
Limits: landing counts use the query counter (no QM panel on raw HTML); fixture stories/redirects were removed;
redirect map uses a compressed autoloaded option (raw 152,295 -> 17,291 bytes on the 1,474-row plain fixture).

## Queue status filter fix (PERF-QUEUE-FILTER, 2026-12-15)

Plain stack, WP-CLI probe with 4 temporary stories (one each `pending_review`, `changes_requested`, `draft`, `publish`)
on the 9-story fixture (4 draft, 5 publish). The old `get_posts(post_status=...)` path dropped unregistered custom statuses
and returned every `bd_story` row on both Queue tabs.

| Check | Before | After |
|---|---|---|
| `bd_queue_rows()` for `pending_review` | 13 rows: 1 pending, 1 changes, 5 draft, 6 publish; 4 queries | 1 row `pending_review`; 3 queries |
| `bd_queue_rows()` for `changes_requested` | 13 rows with the same wrong status mix | 1 row `changes_requested` |
| `bd_queue_count()` for `pending_review` | 1 row, 1 query | 1 row, 1 query |

Changes: new `bd_queue_meta_rows()` runs the prepared SQL query with
`WHERE p.post_type='bd_story' AND p.post_status=%s`, bounds the limit and applies `bd_can()` review rights.
`bd_queue_rows()` primes the matched posts and keeps the existing row fields and modified order; `bd_queue_count()`
uses the same helper, so the Queue screen tabs and dashboard counts agree. Tests: `live-admin.php` 99/0 on both stacks
(added pending/changes/status-move/screen checks with draft, approved and published fixtures), `live-ui.php` 63/0 on
both stacks (added pending/changes row filter checks), `tests/live-perf-db.php` 40/0 plain; `http-admin.py` checks the
real Queue page hides a draft story. Full gate: `sh scripts/check-all.sh --compose docker-compose.staging.yml --both
--install --report reports/check-all-queue-filter-2026-12-15.txt` -> exit 0, CHECK OK — 94 suites, 1,772 passed,
0 failed; 24 zips / 24 checksums OK; clean-room INSTALL_OK and SELFCHECK pass=52 fail=0. No commit, push or deploy.

## Performance fix worker plan (PERF-FIX-PLAN, 2026-12-15)

Worker plan for the open findings in `docs/performance-review-2026-12-15.md`:
`docs/performance-fix-plan-2026-12-15.md`. It maps all P1-P4 findings, records what earlier tasks
already applied (P1/P2/P3-12/P3-13 and P4-21), and lists 8 open task cards in `concurrent-working/AI/`:

- `PERF-FIX-01` P4-16 scheduler health cache
- `PERF-FIX-02` P4-17 login log `(login_hash, created_at)` index
- `PERF-FIX-03` P4-18 standalone fallback membership memo
- `PERF-FIX-04` P4-19 admin count cache table-existence check
- `PERF-FIX-05` P4-20 activity internal option exclusions
- `PERF-FIX-06` P4-22 newsletter installer name
- `PERF-SCALE-01` P3-14 meta scan trigger (measure first)
- `PERF-SCALE-02` P3-15 per-view write trigger (measure first)

The log system is the existing `concurrent-working/registry.md`, `LOG.md`, task cards and the three
`Mainchangelog-2026-12-14.txt` copies. Plan only: no runtime code changed and no tests were run in this pass.

## P4-18..P4-22 and P3-14/P3-15 checks (PERF-FIX-03..06, PERF-SCALE-01/02, 2026-12-15)

Staging fixture: 44 published stories, 189 filter meta rows, 518 story postmeta rows, 856 postmeta total, 456
subscribers. Plain fixture: 5 published stories, 31 filter meta rows, 77 story postmeta rows, 283 postmeta total,
315 subscribers. Both have `bd_story_meta` with 0 rows, `data_level=minimal`, and 90-day retention.

| Check | Before | After |
|---|---|---|
| Standalone fallback `bd_memberships_for()` twice (ads, 39 rows) | 4 queries (2 + 2) | 2 queries (2 + 0); missing table 2 -> 1 (1 + 0) |
| `bd_ui_user_counts()` cold / repeat cold / warm | 7 / 6 / 0 queries | 5 / 5 / 0; `SHOW TABLES LIKE` 0 |
| `bd_ui_failed_deliveries_count()` cold / warm | 4 / 0 queries | 3 / 0; `SHOW TABLES LIKE` 0 |
| Activity row on internal `bd_statdesk_last_purge` update | +1 row | +0 rows |
| Activity row on real `bd_retention` setting update | +1 row | +1 `settings_saved` row |
| Newsletter installer | `bd_newsletter_table()` hooked at 7 | `bd_newsletter_install()` hooked at 7; `bd_newsletter_table()` alias |

Changes: all 8 standalone `core-fallback.php` files memoize `bd_memberships_for()` in
`$GLOBALS['bd_memberships_memo']` and the table check in `$GLOBALS['bd_memberships_table_ok']`; guarded
`bd_memberships_invalidate()` clears the memo. `bd_ui_table_exists()` trusts `bd_newsletter_schema` and
`bd_schema_version >= 6`, memoizes per request in `$GLOBALS['bd_ui_table_exists']`, and runs `SHOW TABLES LIKE`
only for an absent/stale schema option; count queries suppress DB errors for a missing table. The activity
`updated_option` hook uses `bd_activity_option_is_internal()` (all 167 `update_option('bd_*')` occurrences audited).
`bd_newsletter_install()` is the installer/index hook and `bd_newsletter_table()` is a compatibility alias; the
schema guard and stamp-after-both-tables behavior are unchanged.

Scale checks: **P3-14 NOT TRIGGERED** — staging 44 / plain 5 published stories vs the 5,000 trigger; story filter
EXPLAIN uses existing `meta_key`/`post_id` indexes; default desk search 9 queries (49.3 ms staging, 14.9 ms plain),
filtered 1 query; `bd_manual_entitlements_expire()` 1 query (0.64 / 0.79 ms); retention `get_users` 3 queries
(8.66 ms / 63 rows staging, 5.95 ms / 45 rows plain). **P3-15 NOT TRIGGERED** — fresh consenting article request
83 queries on both stacks; one HTTP view adds 1 `bd_stats` view and 0 activity/audit rows; direct writes: stats 1
query (0.88 / 1.77 ms), geo 1 query at `minimal` (heat 0; 2 queries at `full`, 1.70 ms), perf 0 queries, forced
activity write is not on the view path; consent off = false / 0 queries; purges stay once a day; 90-day retention
unchanged. No schema, index, buffering, Redis or external search change. Full numbers:
`reports/perf-fix-03-06-scale-2026-12-15.txt`.

Focused results: `live-ui.php` 66/0, `live-activity-plugin.php` 19/0, `tests/live-perf-db.php` 42/0,
`live-upgrade.php` 36/0, `live-readers.php` 96/0 on both stacks; `live-newsletter.php` 50/0 staging;
`live-acceptance.php` staging 77/3 (new fallback checks pass; 3 paywall failures come from another worker's
uncommitted `first-click-free.php` change); `php -l` clean; 15 plain plugin files synced with matching md5.
Full gate: `sh scripts/check-all.sh --compose docker-compose.staging.yml --both --install --report reports/check-all-perf-fix-03-06-2026-12-15.txt` -> exit 1, 181 passed / 3 failed checked items, 96 suites 1816 passed / 4 failed. Failures are outside these tasks: `live-acceptance.php` 77/3 (paywall checks from another worker's uncommitted `first-click-free.php` change) and `live-gifts.php` fatal (`bd_gift_create()` undefined because another worker deleted `includes/gifts.php`). All other suites, 24 zips and clean-room install/self-check pass.
