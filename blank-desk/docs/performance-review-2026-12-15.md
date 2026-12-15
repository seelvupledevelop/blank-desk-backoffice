# Blank Desk performance review — whole codebase

Date: 2026-12-15 (read at 11:15 UTC).
Worker: Buffy. Task: `PERF-REVIEW`.
Scope: the 24 suite plugins in `blank-desk-backoffice/blank-desk/plugins/` (runtime PHP, not tests).
The `wordpress-plain` copy and the older `Plugin/` folders are copies of the same code and are not separate findings.
Method: static code review of queries, hooks, options, loops and schema work, plus the existing measured report
`reports/query-monitor-perf-2026-12-15.txt` (QM-PERF). **No runtime code changed.**
Limit: the Docker stacks were stopped, so this review did **not** run new query counts, benchmarks or HTTP tests.
Line numbers are from the read at 11:15 UTC and can move with later edits; function names are the stable key.

The example pattern to copy:

> Replace `count_users()` in `bd_ui_user_counts()` with a cheap SQL count for subscribers so the 60-second cache miss
> does not scan millions of readers.

The findings below are the same kind of option in other programs: per-request work, write amplification, unbounded
queries, growing options, N+1 loops and schema work that repeats on every request. Each finding has a ready fix prompt,
a risk note and the check to run after the fix (rule `.rules/performance.md`: measure before and after).

---

## P1 — cost on every request (front, admin, REST, cron)

### P1-01 — `bd_versions_stamp()` reads 24 plugin files on every request

- Where: `plugins/blank-desk-core/includes/migrate.php:46-58` (`bd_plugin_version()` uses `get_file_data()`),
  `:84-105` (`bd_versions_stamp()` calls `bd_versions_current()` for all 24 dirs), `:270-275` (`plugins_loaded` hook).
- Now: every request runs `bd_versions_stamp()`. It opens the main PHP file of all 24 plugins and reads the first 8 KB
  to compare Version headers with option `bd_plugin_versions`. On a normal request nothing has changed, so the whole scan
  is overhead.
- Fix prompt: "Skip the full plugin version scan on normal requests. Cache the version list for 10 minutes (transient)
  or key it on a cheap directory `filemtime` signature, and always scan in admin, cron, WP-CLI and upgrade paths.
  Keep `bd_versions_stamp()` correct after a plugin file changes."
- Risk: low. `live-upgrade.php` and doctor/selfcheck expect version stamps; run them.
- Verify: profile one anonymous front request and one admin request before/after; confirm `bd_plugin_versions` and
  `bd_suite_version` still update after a version change.
- Status: applied 2026-12-15 in task `PERF-P1-FIX`. Normal requests read a 10-minute transient (`bd_versions_scan`) keyed
  by a stat-only signature of the 24 plugin main files; a signature change or TTL expiry rescans headers. Admin, cron,
  WP-CLI and `bd_migrate_run()` always scan. Plain fixture: 20 warm `bd_versions_stamp()` calls 8.601 -> 2.213 ms with
  no plugin-header reads on cache hits.

### P1-02 — `bd_perf_record()` writes two options per request; activity hook adds two inserts

- Where: `plugins/blank-desk-guard/includes/perf.php:8-30`; `plugins/blank-desk-activity/includes/hooks.php:55-61`.
- Now: `bd_perf_record()` runs on `shutdown` of every non-CLI web request and runs `update_option('bd_perf_ring')` plus
  `update_option('bd_perf_last')`. Both start with `bd_`, and the activity `updated_option` hook only excludes
  `bd_cron_last_run`, `bd_retention_last_run`, `bd_last_mail_at` and `bd_audit_last_error`. So every page view also
  inserts two `settings_saved` rows into `bd_activity`. A visitor page view therefore adds 2 option UPDATEs + 2 activity
  INSERTs (before stats writes), and the activity log fills with perf noise.
- Fix prompt: "Exclude `bd_perf_ring` and `bd_perf_last` from the activity `settings_saved` logger. Record perf only for
  requests with `bd_perf_probe`, signed-in admins, or a small sample (for example 1 in 100); keep the existing
  `tests/live-perf.php` probe test green."
- Risk: medium. `tests/live-perf.php` requires an anonymous `?bd_perf_probe=...` request to be recorded, so keep the probe
  exception (or update that test in the same change). `bd-perf` admin page must still show entries.
- Verify: measure `bd_activity` row delta and query count for one anonymous homepage request; expect 0 activity rows and
  fewer queries after the fix.
- Status: applied 2026-12-15 in task `PERF-P1-FIX`. `bd_perf_ring` and `bd_perf_last` are excluded from the activity
  `settings_saved` logger. `bd_perf_record()` records only `bd_perf_probe`, signed-in admins (`manage_options`), or a
  1-in-100 anonymous sample (`bd_perf_sample_rate` filter; loopback skipped for deterministic local checks). Plain
  anonymous homepage: shutdown queries 8 -> 0, activity rows added 2 -> 0; `tests/live-perf.php` 16/0.

### P1-03 — `bd_newsletter_table()` runs two `dbDelta()` calls on every request

- Where: `plugins/blank-desk-readers/includes/newsletter.php:10-41`.
- Now: `add_action('plugins_loaded','bd_newsletter_table',7)` calls `dbDelta()` for `bd_newsletter` and `bd_consent`
  with no schema-version guard. `dbDelta()` asks MySQL for the table structure and indexes each time, so every request
  carries schema-check queries even when nothing changed.
- Fix prompt: "Guard `bd_newsletter_table()` with an option like `bd_newsletter_schema` (set after the first successful
  `dbDelta`), the same pattern used by `bd_stats_install()`, `bd_consent_install()` and `bd_news_install()`. Keep the
  first-load and upgrade path creating both tables."
- Risk: low. Fresh install and existing install must both end with tables present; test `live-newsletter.php` and
  `live-readers.php`.
- Status: applied 2026-12-15 in task `PERF-P1-FIX`. `bd_newsletter_table()` is guarded by option `bd_newsletter_schema`
  (`BD_NEWSLETTER_SCHEMA='1'`); `dbDelta` runs only when the option is missing or stale, and the option is set only after
  both tables exist. `live-upgrade.php` deletes the option and proves the install path creates both tables.

### P1-04 — Three `CREATE TABLE IF NOT EXISTS` on editorial `init`

- Where: `plugins/blank-desk-editorial/blank-desk-editorial.php:16-20`.
- Now: an `init` callback runs three DDL statements (`bd_memberships`, `bd_placements`, `bd_issues`) on every request:
  front, admin, REST, cron and WP-CLI. DDL checks cost more than a normal query and are pure overhead after install.
- Fix prompt: "Move the three `CREATE TABLE IF NOT EXISTS` statements into a guarded installer (option
  `bd_editorial_schema`), called on first load and on upgrade; normal requests read one option and return."
- Risk: low. `bd_admin_desk_seed_guard()` runs on `plugins_loaded` before `init`; make sure the table exists before seeding
  or let the seed guard retry. Run `live-admin.php`, `live-upgrade.php`, `live-acceptance.php`.
- Status: applied 2026-12-15 in task `PERF-P1-FIX`. New `bd_editorial_install()` is guarded by option
  `bd_editorial_schema` (`BD_EDITORIAL_SCHEMA='1'`), hooked on `plugins_loaded` priority 19 before the seed guard and on
  activation; it runs the three `CREATE TABLE IF NOT EXISTS` statements only when the option is missing or stale and
  stamps the option after all three tables exist.

### P1-05 — Front request path: redirect query, front-pair query, landing N+1, SEO query

- Where:
  - `plugins/blank-desk-core/blank-desk-core.php:277` — every front request resolves route, then runs
    `SELECT to_path FROM bd_redirects WHERE from_path=%s OR from_path=%s` before checking the route type.
  - `plugins/blank-desk-editorial/blank-desk-editorial.php:455` area (`bd_front_pair()`) — every home page runs
    `SELECT DISTINCT edition,language FROM bd_placements`.
  - `plugins/blank-desk-core/blank-desk-core.php:208-222` and `:224-231` (`bd_landing_story_ids()`,
    `bd_landing_html()`) — two `get_posts` meta queries, then `get_post($sid)` inside the render loop without priming:
    up to 100 extra queries for one desk landing page.
  - `plugins/blank-desk-core/blank-desk-core.php:280` area (`template_redirect` article branch) — `get_posts` by slug
    (up to 20) and meta compare in PHP on every article view.
  - `plugins/blank-desk-seo/blank-desk-seo.php:43` — every singular story `wp_head` runs a `get_posts` meta query on
    `bd_story_group` to print hreflang links.
- Fix prompt: "On front requests, remove avoidable queries: cache the redirect map and check it only where it can match;
  cache `bd_front_pair()` and invalidate in `bd_front_plan_invalidate()`; prime landing page IDs with
  `bd_story_prime_rows()` before the render loop; reuse `bd_story_translations()`/request cache for SEO hreflang instead
  of a new `get_posts`; measure article route query count with Query Monitor."
- Risk: medium. Redirect order and 404 semantics must not change; hreflang output must stay identical.
- Verify: `tests/live-perf-db.php` (front pair <= 6 queries, front HTML <= 15) plus new before/after numbers for one
  landing page and one article page.
- Status: applied 2026-12-15 in task `PERF-FRONT-BUDGETS`. `bd_redirect_map()` caches the old-path map in a compressed
  autoloaded option (17,291 bytes for 1,474 fixture rows vs 152,295 raw) and is read only for article/404 routes; article
  misses and 404s keep a direct table fallback so a stale map cannot hide a redirect. `bd_front_pair()` caches the pair
  in `bd_front_pair_v1` and `bd_front_plan_invalidate()` clears it. `bd_landing_html()` primes IDs with
  `bd_story_prime_rows()`. SEO hreflang uses `bd_story_translations($id,true)` group order (20 limit) and keeps the exact
  lines and order. Live budgets in `tests/live-perf-db.php` cover redirect map, article QM total/redirect/SEO rows,
  landing N+1, front pair cache, SEO hreflang order/cache, and blocks usage scans (40/0 both stacks). Report:
  `reports/query-monitor-front-budgets-2026-12-15.txt`.

---

## P2 — cache misses, admin screens and health

### P2-06 — `count_users()` on the user-count cache miss (the example)

- Where: `plugins/blank-desk-core/includes/admin-ui.php:140-157` (`bd_ui_user_counts()`, `count_users()` at line 145).
- Now: the 60-second transient hides this from most admin loads, but every miss runs `count_users()`. That queries all
  capability rows of the site, evaluates `LIKE` for every role and joins `wp_users`, then only the `subscriber` count is
  used.
- Fix prompt: "Replace `count_users()` in `bd_ui_user_counts()` with a single SQL count for subscribers:
  `SELECT COUNT(*) FROM {$wpdb->usermeta} WHERE meta_key = %s AND meta_value LIKE %s` with the blog capabilities key
  (`$wpdb->get_blog_prefix().'capabilities'`) and `%\"subscriber\";b:1%`. Keep the same 60-second transient and return
  keys `readers`, `paid`, `newsletter`."
- Risk: low. The LIKE matches the serialized subscriber role even when a user has more roles. Verify the value equals
  `count_users()['avail_roles']['subscriber']` on a fixture in `live-ui.php`. The paid and newsletter counts still scan
  on a miss; consider caching table existence too.
- Status: applied 2026-12-15 in task `PERF-SUBSCRIBER-SQL`. One SQL count with the users join replaces `count_users()`;
  the 60-second transient stays. New `live-ui.php` check `ui-user-count-sql-matches-core` (sql 271 = core 271 on plain).

### P2-07 — Readers screen runs one newsletter query per listed reader

- Where: `plugins/blank-desk-readers/includes/admin.php:16-39` (line 37 calls `bd_newsletter_row($u->user_email)` inside
  the 100-user loop), `:86-99` (`bd_manual_entitlements_expire()` meta query with 3 conditions), `:149` (loads the full
  `bd_stripe_customers` option for one reader state).
- Now: the Readers screen loads 100 users with `get_users`, then runs `SELECT * FROM bd_newsletter WHERE email=%s`
  100 times. The Paid/Free/Expired cards also count only those 100 listed users, not all readers.
- Fix prompt: "Preload newsletter status for all listed reader emails in one query (`WHERE email IN (...)`), map by
  lowercase email, and use the map in the loop. For the cards, use cached global counts instead of counting one page.
  Replace the `bd_manual_entitlements_expire()` multi-meta `get_users` query with a bounded SQL query or a reader-state
  table if measurement shows it is slow."
- Risk: low for the preload; medium for the retention query.
- Status: applied 2026-12-15 in task `PERF-P2-CACHE` (preload and global cards). `bd_newsletter_rows_for_emails()` loads the listed emails in one query keyed by lowercase email; Readers cards use cached `bd_ui_reader_role_counts()`. `bd_manual_entitlements_expire()` is unchanged (no slow measurement shown).

### P2-08 — `bd_job_health()` scans all jobs and loads every failed error row

- Where: `plugins/blank-desk-automation/includes/cron.php:147-160`; callers:
  `plugins/blank-desk-guard/blank-desk-guard.php:152` (Health screen, uncached),
  `plugins/blank-desk-automation/blank-desk-automation.php:467` (`/health` REST route, uncached),
  `plugins/blank-desk-core/includes/admin-ui.php:119` (cached 60 s only for chip/dashboard).
- Now: one `GROUP BY kind,status` over `bd_jobs`, plus `SELECT kind,last_error FROM bd_jobs WHERE status IN
  ('failed','refused') AND last_error <> '' ORDER BY id DESC` with **no LIMIT**. Every failed row is fetched into PHP.
- Fix prompt: "Cache `bd_job_health()` in a 60-second transient (or bounded counter table) and bound the error query to
  the newest row per kind (for example join on `MAX(id)` per kind) instead of loading every failed row. Use the cached
  result in Health, `/health` and the top-bar chip."
- Risk: medium. Health page must still show the last error per kind; tests `live-cron.php`, `live-guard.php` depend on `bd_job_health()` output shape.
- Status: applied 2026-12-15 in task `PERF-P2-CACHE`. `bd_job_health(bool $fresh=false)` caches rows 60 seconds and loads only the newest failed/refused error row per kind via a `MAX(id)` join; `bd_cron_run()` invalidates the cache. Health, `/health` and the top-bar chip use the cached result.

### P2-09 — Health counts `COUNT(*)` on growing audit/job tables

- Where: `plugins/blank-desk-automation/blank-desk-automation.php:466` (two `COUNT(*)` per `/health` call),
  `plugins/blank-desk-guard/blank-desk-guard.php:127-128` (two `COUNT(*)` on the Health screen),
  `plugins/blank-desk-core/includes/admin-ui.php:302` (`target LIKE 'ai:%' ORDER BY id DESC LIMIT 1` on the dashboard).
- Now: `bd_audit` can grow to millions of rows (retention is 180 days by default). InnoDB `COUNT(*)` scans the whole
  table/covering index; players that poll `/health` pay it each call.
- Fix prompt: "Cache health totals for 60 seconds (one transient shared by `/health` and Health), or maintain counters on
  insert/delete. Keep the exact numbers where the screen says exact; expose `cached_at` if useful."
- Risk: low. `selfcheck.php:69` calls `bd_rest_health()` and only checks the presence/shape of `ok` and key fields.
- Status: applied 2026-12-15 in task `PERF-P2-CACHE`. Shared `bd_health_totals()` transient (60 seconds) for `bd_audit` and `bd_jobs` counts; `/health` exposes `cached_at`; Health screen uses the same cached totals.

### P2-10 — Dashboard loads up to 400 queue stories just to count them

- Where: `plugins/blank-desk-core/includes/admin-ui.php:286-317` (lines 289-290).
- Now: `bd_ui_dashboard_data()` calls `bd_queue_rows($uid,'pending_review',200)` and
  `bd_queue_rows($uid,'changes_requested',200)`, which load full post objects and meta for each row, then only
  `count()` the result. It also runs today's stats `GROUP BY` and the `LIKE 'ai:%'` audit query.
- Fix prompt: "Cache the dashboard data for 60 seconds per user, or add a count helper that reads only IDs and desk meta
  and stops at 201 rows. Keep the new-story and changes counts correct for the user's desk rights."
- Risk: low.
- Status: applied 2026-12-15 in task `PERF-P2-CACHE`. New `bd_queue_count()` reads only IDs and desk meta (bounded to 200 rows, filtered by `bd_can()` review rights); `bd_ui_queue_counts()` caches pending/changes counts for 60 seconds per user; the dashboard uses it.
- Queue screen follow-up (2026-12-15, `PERF-QUEUE-FILTER`): `bd_queue_rows()` now uses the same prepared SQL helper (`bd_queue_meta_rows()`), so both Queue tabs return only real `pending_review` or `changes_requested` stories. Plain probe: 13 mixed rows -> 1 correct row per tab; `live-admin.php` 99/0 and `live-ui.php` 63/0 on both stacks.

### P2-11 — Layout blocks screen scans all posts and pages once per block

- Where: `plugins/blank-desk-blocks/inc/screen.php:205-233` (`screen_usage()` uses `get_posts` with `numberposts => -1`
  and `get_post()`/`has_block()` per post), called inside `foreach (block_specs() as ...)` at line 329;
  `:470-486` (`screen_pages_with_block()` scans all pages again); `plugins/blank-desk-blocks/inc/command.php:1412-1436`
  (`command_pages_with_block()` scans all posts/pages on status calls).
- Now: for every block in the table, the screen fetches all published posts and pages, then loads every post and parses
  its content. A site with tens of thousands of posts repeats that scan many times for one screen render.
- Fix prompt: "Do one pass over published posts/pages per screen render and count every block/shortcode in that pass, or
  count with a bounded SQL query/cached value. Never call `get_posts(..., 'numberposts' => -1)` inside a per-block loop.
  Cache the counts for a few minutes and clear on save."
- Risk: medium. `has_block()`/`has_shortcode()` semantics must match count results; add a fixture test with a few
  posts/pages holding blocks and shortcodes.
- Status: applied 2026-12-15 in task `PERF-P2-CACHE`. `usage_counts()` scans published posts/pages once for all blocks and shortcodes, caches for five minutes and clears on save/delete/screen save; screen usage, pages-with-block and command status use it. `live-ui.php` adds block and shortcode fixtures and cache tests. Live budgets added in `tests/live-perf-db.php` (`blocks-usage-scan-budget` fresh ≤ 6 queries, `blocks-usage-cache-budget` cached ≤ 2).

---

## P3 — scale blockers (millions of readers or subscribers)

### P3-12 — Campaign batch loads the whole confirmed list on every batch

- Where: `plugins/blank-desk-readers/includes/campaign.php:80-91` (`bd_campaign_recipients()` selects all confirmed
  emails for the desk/language), `:164-190` (`bd_campaign_send_batch()` slices the full array by `offset` in batches of
  25 by default); `plugins/blank-desk-distribution/blank-desk-distribution.php:174` puts
  `array_keys(get_option('bd_newsletter_suppression'))` into the job payload.
- Now: a campaign to 1,000,000 subscribers loads 1,000,000 emails and the whole suppression option map on **every**
  25-mail batch (O(n²) work). The suppression list is also copied into the queued job payload.
- Fix prompt: "Page recipients by keyset: add `after_id` to the job payload and query
  `WHERE status='confirmed' AND edition=%s AND language=%s AND id > %d ORDER BY id ASC LIMIT %d` with the batch size.
  Filter unsubscribed/bounced recipients in SQL by status, not with an option map. Remove the suppression list from the
  job payload."
- Risk: medium. Progress fields (`offset`, `sent`, `failed`, `total`) and existing tests `live-campaign.php`,
  `live-newsletter.php` expect campaign behavior; keep `total` accurate or count once per job.
- Status: applied 2026-12-15 in task `PERF-CAMPAIGN-STORAGE`. `bd_campaign_send_batch()` pages with
  `bd_campaign_recipient_rows()` (`id > after_id ORDER BY id ASC LIMIT batch+1`); `total` is counted once per job;
  `bd_queue_newsletter()` no longer copies suppression addresses. Plain fixture (5,000 confirmed, 2,000 suppression
  entries): queue payload 64,957 -> 108 bytes (2,000 -> 0 suppressed); one keyset page fetches 26 rows in 0.367 ms
  vs the old full-list read of 5,000 rows in 6.938 ms; one 25-mail batch 19.4 -> 14.5 ms.

### P3-13 — Option maps that grow without a bound

- Where:
  - `bd_newsletter_suppression`: `plugins/blank-desk-readers/includes/newsletter.php:59,100`,
    `plugins/blank-desk-readers/includes/campaign.php:22,64`;
  - `bd_newsletter_soft_bounce`: `campaign.php:57-58`;
  - `bd_stripe_customers`: `plugins/blank-desk-readers/includes/billing.php:61,78,83`, `admin.php:149`,
    `plugins/blank-desk-core/includes/migrate.php:127-148`.
- Now: each unsubscribe, bounce or new paid customer appends one entry to an option array and rewrites the whole option.
  Every read loads the whole map. The newsletter table already has `status` (`confirmed`, `unsubscribed`, `bounced`) and
  `bd_customer` already lives in user meta, so the option maps duplicate state and grow with the audience.
- Fix prompt: "Move growing maps out of options: use the existing `bd_newsletter.status` for suppression/bounce state
  (plus a small indexed table or column for soft-bounce counts), and find Stripe customers by `bd_customer` user meta
  or a small `customer_id -> user_id` table with an index. Migrate existing option rows once, then stop writing the
  options."
- Risk: high (data migration). Keep old option reads as a read-only fallback during one release; test
  `live-newsletter.php`, `live-campaign.php`, `live-stripe.php`, `live-upgrade.php`.
- Status: applied 2026-12-15 in task `PERF-CAMPAIGN-STORAGE`. Suppression/bounce state lives in
  `bd_newsletter.status`; `soft_bounce_count` is a new column; Stripe links use `bd_customer` user meta. Schema v7
  (`bd_migrate_v7()`) copies the legacy option maps once; the options stay read-only fallback and get no new writes.
  Plain fixture (2,000-entry maps): 100 soft bounces 560.5 -> 167.0 ms, 100 hard bounces 1,367.8 -> 266.2 ms;
  100 Stripe links 501.9 -> 138.2 ms and lookup 0.311 -> 0.116 ms. Option maps that grew by 9,580 / 5,690 / 2,790
  bytes in the old code stayed unchanged.

### P3-14 — User meta and post meta scans; `bd_story_meta` exists but is unused

- Where: `plugins/blank-desk-readers/includes/retention.php:34` (`get_users` with `bd_last_login` meta query),
  `includes/admin.php:88-93` (`bd_manual_entitlements_expire()` with 3 meta conditions);
  `plugins/blank-desk-automation/blank-desk-automation.php:331-334` and `plugins/blank-desk-editorial/blank-desk-editorial.php:208-222`
  story filters use `EXISTS` on `wp_postmeta` for `bd_edition`, `bd_language`, `bd_primary_section`, `bd_story_group`;
  `bd_story_meta` is created at `plugins/blank-desk-core/blank-desk-core.php:232` but no runtime code reads or writes it.
- Now: WordPress indexes `meta_key` but not `meta_value`, so matching meta values scans all rows with that key. That is
  acceptable at current size (72 stories, measured search budgets in `reports/query-monitor-perf-2026-12-15.txt`) but
  both the reader meta queries and the story meta filters grow linearly with readers/stories.
- Fix prompt: "On the scale-up trigger (5,000 stories or measured slow query), add an indexed lookup route for story
  filters (populate the existing `bd_story_meta` table with `UNIQUE (story_id, meta_key)` plus a `(meta_key, meta_value)`
  index, or add composite postmeta indexes after measuring write cost). For readers, replace retention/expiry meta
  `get_users` queries with a bounded SQL keyset or a small reader-state table."
- Risk: high (schema). Do not add indexes without a measured trigger and `EXPLAIN`; rule `.rules/performance.md`.
- Status (2026-12-15, PERF-SCALE-01): **not triggered**. Staging 44 published stories (189 filter meta rows, 518 story postmeta, 856 postmeta total); plain 5 stories (31 filter rows, 77 story postmeta, 283 total). `bd_story_meta` exists but has 0 rows. EXPLAIN shows existing `meta_key`/`post_id` indexes (`ref` / `ref|filter`); default desk search 9 queries / 49.3 ms staging and 9 / 14.9 ms plain. `bd_manual_entitlements_expire()` 1 query / 0.64-0.79 ms; retention `get_users` 3 queries / 8.66 ms staging (63 rows) and 5.95 ms plain (45 rows). No schema or index change.

### P3-15 — Per-view write amplification (stats, geo, heat, perf)

- Where: `plugins/blank-desk-core/includes/stats.php:55-72` (one `INSERT ... ON DUPLICATE KEY UPDATE` per story view in
  `bd_stats_record()`), `plugins/blank-desk-statdesk/includes/geo.php:88-118` (two upserts per consenting hit in
  `bd_statdesk_record()`), plus P1-02 perf writes.
- Now: a consenting article view can write `bd_stats` + `bd_geo_stats` + `bd_heat_stats` + two perf options + two
  activity rows. At millions of readers, each view is several write transactions on small counter rows.
- Fix prompt: "Measure writes per view first. If write pressure crosses the trigger, buffer counters for a short window
  (APCu/Redis optional path from `docs/scale-up-plan.md`, or one request-level batch flushed by cron) and keep MariaDB as
  the system of record. Do not make Redis mandatory."
- Risk: medium/high. Must keep consent gating and 90-day retention; verify counters and no data loss on flush failure.
- Status (2026-12-15, PERF-SCALE-02): **not triggered**. Consenting front article request = 83 queries on staging and plain; one real HTTP view added 1 `bd_stats` row (views +1), 0 activity/audit rows. `data_level` is `minimal`: 1 `bd_geo_stats` upsert and 0 heat upserts; at `full`, 2 upserts (geo + heat, 1.70 ms). Perf write 0 queries on CLI/anonymous fixture; forced activity write is not on the view path. Consent off returns false with 0 queries; retention stays 90 days (`bd_retention_days()` default, `BD_STATS_RETENTION_DAYS=90`). Purges stay option-guarded once per day. No buffering, Redis or schema change.

---

## P4 — smaller findings and hygiene

- **P4-16** `bd_sched_health()` runs two `GROUP BY` queries over `bd_sched_items` on every call
  (`plugins/blank-desk-scheduler/includes/queue.php:281-292`). Cache 60 s or use the existing `status_id` index with
  bounded totals; it is called by the Background Jobs admin screen and the REST items route.
- **P4-17** `bd_users_fail_count()` filters `bd_login_log` on `login_hash` and `created_at` with no index on
  `login_hash` (`plugins/blank-desk-users/includes/login-log.php:126-130`). It is only called in tests today; before it
  goes on the login/lockout path, add a `(login_hash, created_at)` index.
- **P4-18** Every standalone `includes/core-fallback.php` defines `bd_memberships_for()` with a `SHOW TABLES LIKE`
  query and no request memo (for example `plugins/blank-desk-automation/includes/core-fallback.php:30`). In the base
  suite the editorial version with `$GLOBALS['bd_memberships_memo']` is used, so this only affects a plugin sold or
  run alone. Add the same memo and a one-time table check.
  - Status (2026-12-15, PERF-FIX-03): applied. All 8 standalone fallbacks memoize `bd_memberships_for()` in `$GLOBALS['bd_memberships_memo']` and the table check in `$GLOBALS['bd_memberships_table_ok']`; standalone 2-call probe 4 -> 2 queries (2 + 0), missing table 2 -> 1 (1 + 0). `live-perf-db.php` 42/0, `live-acceptance.php` fallback checks pass.
- **P4-19** `bd_ui_user_counts()` and `bd_ui_failed_deliveries_count()` run `SHOW TABLES LIKE` on every cache miss
  (`plugins/blank-desk-core/includes/admin-ui.php:132,150`). Minor; cache table existence in an option/static after
  install.
  - Status (2026-12-15, PERF-FIX-04): applied. `bd_ui_table_exists()` trusts `bd_newsletter_schema` and `bd_schema_version >= 6`, then memoizes per request and falls back to `SHOW TABLES LIKE` only when the option is absent/stale. Staging cold `bd_ui_user_counts()` 7 -> 5 queries, deliveries 4 -> 3; warm 0; `SHOW TABLES LIKE` 0 on cold/warm with current schema. Stale option still checks once; missing table is false and memoized (1 then 0 queries). `live-ui.php` 66/0 both stacks.
- **P4-20** The activity `updated_option` logger treats every `bd_*` option change as "settings saved"
  (`plugins/blank-desk-activity/includes/hooks.php:55-61`). Besides the perf options in P1-02, internal operational
  options (`bd_stripe_outcomes`, `bd_stripe_event_ids`, `bd_statdesk_last_purge`, `bd_stats_last_purge`,
  `bd_login_purged_at`, `bd_activity_purged_at`, seed/schema/version stamps, privacy requests) write activity rows that
  are not user settings changes. Prefer an exclusion list for internal/cache options and keep true settings events.
  - Status (2026-12-15, PERF-FIX-05): applied. `bd_activity_option_is_internal()` excludes operational/cache/seed/schema/version/purge/queue options; all 167 `update_option('bd_*')` occurrences were audited and real settings stay logged. Internal option update added 1 -> 0 activity rows; real `bd_retention` save still adds 1 `settings_saved` row. `live-activity-plugin.php` 19/0 both stacks.
- **P4-21** `bd_admin_readers()` label "Paid / Free / Expired" counts only the current 100-user page; the dashboard
  shows global counts from the cache. Align both to the global cached counts so the numbers do not disagree.
- **P4-22** `blank-desk-readers/includes/newsletter.php` registers `bd_newsletter_table()` (a function that returns
  nothing) as the table installer. If P1-03 adds a schema option, keep a clear installer name or wrapper to avoid
  confusion with the table-name helpers.
  - Status (2026-12-15, PERF-FIX-06): applied. `bd_newsletter_install(bool $force=false)` is the installer and is hooked on `plugins_loaded` priority 7; `bd_newsletter_table()` is a thin compatibility alias. Schema guard and stamp-after-both-tables behavior unchanged. `live-upgrade.php` 36/0 both stacks.

---

## Already good (keep these)

- `bd_story_prime_rows()` and `bd_story_rows()` prime posts/meta/translations once; desk search uses SQL filters, cursor
  and bounded batches (`live-perf-db.php` budgets: search <= 20, front pair <= 6, front HTML <= 15, bulk preview <= 15).
- `bd_memberships_memo`, `bd_front_plan_memo`, story translation request cache and market transients already remove
  repeated reads on hot paths.
- Dashboard/health-chip user and job counts already use 60-second transients (`UI-COUNT-CACHE`, 52 checks in
  `live-ui.php`).
- `bd_jobs` and `bd_sched_items` have `status_id (status,id)` indexes; `bd_audit`, `bd_activity`, `bd_login_log`,
  `bd_stats`, `bd_geo_stats` carry day/time indexes and retention purges.
- Query Monitor is dev/staging only and the gate fails if it leaks into a release.

## Suggested order of work

1. P1-02 (perf write + activity chain) and P1-01 (24 file reads per request) — biggest per-request savings, small diffs.
2. P1-03 and P1-04 (schema work on every request) — small diffs, clear query savings.
3. P2-06 (`count_users` example), P2-08/P2-09 (health caches and bounded errors), P2-07 (readers N+1).
4. P2-11 (blocks scan), P2-10 (dashboard queue counts), P1-05 (front N+1/SEO).
5. P3-12 and P3-13 (campaign keyset + option maps) — plan the migration and tests before touching data.
6. P3-14 and P3-15 — only when the measured trigger is crossed, per `docs/scale-up-plan.md`.

For every item: run the focused live suite plus `tests/live-perf-db.php`; record before/after query counts and write
counts in `docs/perf-log.md` or a file under `reports/` (`.rules/performance.md`). No runtime change is made by this
review; no commit, push or deploy.
