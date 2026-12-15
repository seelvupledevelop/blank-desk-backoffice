# Query Monitor and database performance (QM-PERF, 2026-12-15)

Query Monitor (QM 4.2.0) is a **development and staging diagnostic only**. It is never part of the
package: it is not in `suite.json`, not in `plugins/`, not in `dist/`, not in the sale copies and not in
the clean-room install. `scripts/check-all.sh` fails if QM appears in any of those places.

## Install and use (dev/staging)

- Staging: `dev-plugins/query-monitor/` is gitignored. `docker-compose.staging.yml` mounts it into the
  `wp`, `cli` and `cron` services. `scripts/setup-fresh.sh` activates it when the folder is present.
- Plain dev stack: the same plugin folder is copied to
  `wordpress-plain/wordpress/wp-content/plugins/query-monitor/` and activated. `wordpress-plain/setup.sh`
  activates it when present.
- Admin view: log in as an administrator and open the site. The QM toolbar and the QM panel show
  queries, hooks, HTTP/REST calls, errors and plugin conflicts. Anonymous requests never get QM output.
- REST view: with the admin cookie and `X-WP-Nonce`, every REST response carries the QM headers
  (`X-QM-Overview-Time-Taken`, `X-QM-Overview-Memory`, and others; 8 headers measured on
  `/wp-json/blank-desk/v1/stories?limit=5`).
- Custom front page: `template_include` in `blank-desk-editorial.php` now calls the standard
  `wp_head()` and `wp_footer()` in its fallback HTML, so QM assets and the HTML dispatcher run on the
  custom front page too.

To stop QM on a stack, deactivate `query-monitor` with WP-CLI or remove the mount/copy. Do not add it
to `suite.json`, `dist/`, `plugins/` or `Plugin/`.

## Changes measured on staging (2026-12-15)

| Path | Before | After |
|---|---|---|
| Desk search, default (limit 20) | 48 queries, 81.0 ms, DB 21.6 ms | 10 queries, 41.6 ms, DB 3.0 ms |
| Desk search, `edition=rome&language=it` (limit 10) | 45 queries, 86.6 ms, DB 19.0 ms | 9 queries, 20.3 ms, DB 3.8 ms |
| Desk search, `keywords=a` (limit 10) | 45 queries, 70.3 ms, DB 16.7 ms | 9 queries, 28.0 ms, DB 3.0 ms |
| Front-page pair (`bd_front_pair`) | 18 queries | 3 queries, 0.9 ms |
| Front-page HTML, 2 real stories | grew with each story (post + meta per story) | 8 queries, 1.9 ms |
| Front-page HTML, 10 real stories | grew with each story | 8 queries, 3.0 ms (constant) |
| Bulk preview, 20 ids | 64 queries, 18 ms | 8 queries, 7.4 ms |
| Bulk preview, 50 ids | 154 queries, 36 ms | 7 queries, 9.8 ms |
| Cron `bd_jobs` claim (`status='queued' ORDER BY id LIMIT 50`) | scan + filesort | `EXPLAIN` key `status_id`, Extra `Using where` |

Before numbers were taken with the same query counter on the staging stack (MariaDB 11, 72 stories,
1,535 jobs). The exact raw run is in `reports/query-monitor-perf-2026-12-15.txt`.

What changed:
- `blank-desk-core`: `bd_story_translation_cache`, `bd_story_preload_translations` and
  `bd_story_prime_rows` (one `_prime_post_caches` call for posts and meta) so translations and story
  meta are not fetched one query per story or key.
- `blank-desk-automation`: `bd_story_rows()` helper; `bd_rest_search()` now filters and orders in SQL,
  uses a cursor on `post_modified`, and batches the permission filter; `bd_has_service()` uses the
  cached memberships. `Search::filter` result sets and the old in-PHP filter are compared by
  `tests/live-perf-db.php`.
- `blank-desk-editorial`: memo caches for memberships and front plan with invalidation on write;
  `bd_front_pair` uses one `SELECT DISTINCT`; `bd_frontpage_html`, `bd_bulk_plan`, `bd_bulk_preview`,
  `bd_bulk_execute` and `bd_bulk_move_section` prime story rows; front-page fallback calls
  `wp_head()`/`wp_footer()`.
- `blank-desk-distribution`: `bd_jobs` schema v4 adds `KEY status_id (status,id)`
  (`bd_jobs_table_v4` option).
- `blank-desk-scheduler`: schema option `bd_sched_schema = 2` adds `KEY status_id (status,id)` to
  `bd_sched_items`.
- `scripts/check-all.sh`: fails if QM is in `suite.json`, `plugins/query-monitor` or `dist/`.
- `tests/live-perf-db.php`: 40 live checks for QM visibility/headers, query budgets and result parity,
  cursor pagination, homepage/front pair cache, redirect map, article QM rows, landing N+1, SEO hreflang,
  blocks usage and both `status_id` indexes.

## Front article and landing budgets (P1-05, P2-11, 2026-12-15)

| Path | Before | After |
|---|---|---|
| Article HTTP admin QM (warm redirect map): total queries | 78 | 77 |
| Article HTTP admin QM: `wp_bd_redirects` SQL rows | 1 | 0 |
| Article HTTP admin QM: `bd_story_group` SQL rows | 1 | 1 (SEO hreflang) |
| Landing HTML, 10 fixture stories (plain and staging) | 24 queries | 6 queries (constant) |
| Landing `/Rome/Italian/Economy/` | plain 10, staging 16 | plain 7, staging 9 |
| Front pair warm call (`bd_front_pair`) | 3 queries | 0 queries |
| Redirect map warm lookup | 1 targeted SQL | 0 SQL (compressed map option, 17,291 bytes for 1,474 rows) |
| SEO hreflang 5 variants, first call / repeat | 3 SQL / 0 SQL | 3 SQL / 0 SQL; exact lines and order |
| Blocks usage fresh / cached (P2-11) | one scan pass | 4-5 / 2 counted queries in test reset |

Landing pages output raw HTML without `wp_footer`, so QM does not render a panel; their counts use the same
`SAVEQUERIES`/`$wpdb->num_queries` counter. Raw evidence: `reports/query-monitor-front-budgets-2026-12-15.txt`.
Redirect map is read only for article/404 routes; article misses and 404s keep a direct table fallback.
Front pair cache is invalidated by `bd_front_plan_invalidate()`. SEO hreflang uses `bd_story_translations($id,true)`
and keeps the 20-row limit, language skip, x-default and output order.

## Guardrails and triggers

- QM must stay on development and staging. Production and release installs must not include it.
- Query budget expectations from `tests/live-perf-db.php`: desk search ≤ 20 queries per request,
  `bd_front_pair` cold ≤ 6 and warm 0, front-page HTML ≤ 15, bulk preview ≤ 15 regardless of batch size
  (up to 50), redirect map cold ≤ 4 and warm 0, article QM total ≤ 85 with 0 redirect SQL rows,
  landing 10 stories ≤ 10 and 10-story minus empty ≤ 4, SEO hreflang ≤ 10 and repeat ≤ 1,
  blocks usage fresh ≤ 6 and cached ≤ 2.
- Add an index or a cache only when a measured query path crosses its trigger; measure again after
  the change. The scale-up triggers stay in `docs/architecture/10-security-ops.md`.
- See `docs/perf-log.md` for the in-app per-request log (`bd_perf_last`, `bd_perf_ring`).
