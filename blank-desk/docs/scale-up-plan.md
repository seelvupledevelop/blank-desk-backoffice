# Scale-up plan — Redis, improved public search, supplemental logging

Status: **plan only** (SCALE-UP-PLAN, 2026-12-15). No code, service, dependency or package is added by this plan.
Owner: Blank Desk / Eclectic Edition.

These three parts stay out of the base install. Add a part only when a measured number crosses its trigger.
Never make Redis, an external search engine or an external log sink mandatory for every VPS install.

## 1. Measured baseline and current decision

Baseline from QM-PERF (2026-12-15, staging stack, 72 stories, 1,535 jobs, MariaDB 11) and the BD-703 triggers:

| Part | Trigger | Measured baseline | Decision today |
|---|---|---|---|
| Redis object cache | median home page over 300 ms for 3 days, or a page over 50 queries | home 8 queries, 1.9–3.0 ms; front pair 3 queries; desk search 9–10 queries; bulk preview 7–8 queries | **Off.** Trigger not crossed. |
| Improved public search | search p95 over 250 ms, or 5,000 published stories | 72 stories on staging; REST desk search 9–10 queries, 20–41 ms; MySQL fallback budget is the baseline. Public search route `/search` is reserved and has no measured baseline yet. | **Off for external engine.** Tier 0 DB search is the base path. |
| Supplemental logging | 1,000,000 `bd_audit` rows, or Health page over 500 ms | small tables; Health page ~2 queries | **Off.** Check retention and table size first. |

Full QM-PERF evidence: `reports/query-monitor-perf-2026-12-15.txt`.

Meta scan and write checks (2026-12-15, PERF-SCALE-01/02): staging has 44 published stories (189 filter meta
rows, 856 postmeta rows) and plain has 5 (31 filter meta rows, 283 postmeta rows); `bd_story_meta` exists but
has 0 rows. Existing `wp_postmeta` `meta_key`/`post_id` indexes serve story filters (`ref`/`ref|filter` plans);
default desk search is 9 queries (49.3 ms staging, 14.9 ms plain); `bd_manual_entitlements_expire()` is 1 query
(0.64-0.79 ms); retention `get_users` is 3 queries (8.66 ms staging, 5.95 ms plain). A consenting article page
request is 83 queries on both stacks; one real view writes 1 `bd_stats` row and 0 activity/audit rows. At the
current `minimal` data level, `bd_statdesk_record()` writes 1 `bd_geo_stats` row and 0 heat rows; at `full` it
writes 2 upserts (geo + heat) in 1.70 ms. Retention remains 90 days. Both P3-14/P3-15 triggers are **not
crossed**; no schema, index, buffering, Redis or external search change is made. Details:
`reports/perf-fix-03-06-scale-2026-12-15.txt`.

The trigger values and architecture rule stay in `docs/architecture/10-security-ops.md`.

## 2. Rules for every scale-up part

- **Default off.** No add-on runs unless the operator configures it for that VPS.
- **No mandatory dependency.** Base install still needs only WordPress, PHP, MariaDB and the 24 base plugins.
  No Redis, search server, log agent, Composer package or extra PHP extension in the base image, compose file,
  `suite.json`, `dist/`, sale copies or clean-room install.
- **One part at a time.** Add one part, measure it before and after, keep it only if it helps (BD-704).
- **Fallback is always live.** If the add-on or its service is down, the site keeps working on the base WordPress
  and MariaDB path. No fatal error, no white page, no blocked publish, no lost audit row.
- **One system of record.** WordPress/MariaDB stays the owner of stories, settings, audit, activity, mail and
  stats data. Redis, a search index and a log sink hold only copies or derived data.
- **Minimal data and privacy.** No secrets, passwords, full article bodies in logs, or new personal data.
  Keep the existing BD-708 event-routing rule: one event has one owner; an add-on copies an event, it does not
  create a second owner or a second audit row.
- **Secrets in env only.** No credential in code, docs, git, URLs or changelog.
- **Opt-in packaging.** Optional parts live outside the base plugin set (for example under `optional/` or as a
  separately built optional package). `scripts/check-all.sh` and the clean-room install must stay green with all
  three parts unconfigured and absent. Add a guard test that the base has no hard call to an optional service.
- **Health view.** Each part shows `off`, `available`, `on and healthy`, or `degraded` on Health. A missing
  optional part is not a base-install failure; it becomes a warning only when its trigger is crossed.
- **Rollback in one step.** Turning the flag off restores the base path without data loss. Record the rollback
  command in the runbook before the part is turned on.

## 3. Workstream A — optional Redis object cache

**Goal:** cut repeated option/meta/query work on a busy VPS without making Redis required.

**Design (when triggered):**
- Optional WordPress object-cache drop-in or small optional plugin, installed only on that VPS.
  Config from env: `BD_REDIS_URL` (host, port, database, prefix, TLS/password as separate env values).
  If the value is empty, WordPress uses its normal request cache.
- The operator installs one client only when enabling it: the `php-redis` extension when present, or a bundled-free
  optional client chosen in the per-VPS setup. The base image and `setup.sh` never install either.
- Separate Redis database and key prefix per site. No shared Redis database between staging and production.
- Cache only reproducible data (options, query results, computed hints). Never keep the only copy of a job,
  audit row, membership, consent or story in Redis.
- Invalidation audit before enable: every cached value needs a clear hook on story save/trash/retract,
  front-plan save, membership seed/assign, settings save and migration. Existing request memos
  (`bd_story_translation_cache`, memberships, front plan) keep their write invalidations; persistent cache
  groups need the same invalidation path.
- Exclude request-specific or unsafe groups (for example `counts`, `plugins`, `themes`, and any authenticated
  private data) from persistence. No user session, nonce or password data in Redis.
- If Redis is down or times out: fall back to the normal WordPress cache, note the failure once to the error log
  and set Health to `degraded`. Use a short connect/read timeout so a request never hangs.

**Tests before use on a VPS (staging only):**
- All current suites/critical paths pass with Redis off and unchanged base install.
- With Redis on, staging-only compose override: front page, story route, desk search, bulk preview, cron,
  rate-limit forms, reader membership and REST work; query count drops or stays the same and response time is
  measured before/after.
- Kill/restart Redis during a request: no fatal, fallback works, Health shows `degraded`.
- Save/trash/retract story, save front plan, change membership: next read sees the new value (no stale cache).
- `redis-cli FLUSHDB` does not change site data or break login, memberships or jobs.
- No secret appears in logs or Health.

**Rollback:** clear `BD_REDIS_URL`, remove/disable the drop-in, restart PHP; site returns to WordPress object cache.

**First implementation files (plan level):** `optional/blank-desk-redis/` (optional add-on + README + tests),
`docker-compose.scale.staging.yml` (staging-only reference, never default), `docs/query-monitor.md` and
`docs/perf-log.md` updates, Health integration point, `scripts/check-all.sh` optional-off guard.

## 4. Workstream B — improved public search

**Goal:** give readers useful public search without making an external search service mandatory.

### Tier 0 — base public search on MariaDB (works on every VPS)

- Public search path is reserved (`/search`). Use the base WordPress/MariaDB stack; no new service.
- Search only `publish` stories. Never return drafts, trash, private or retracted stories.
- Search title and lead, with filters for desk/edition, language, section and optional date range.
- Use the same canonical route/label rules as the site: display labels never replace codes; results link to the
  canonical article URL; no duplicate story per route.
- Query design: indexed SQL (`bd_story` post type, meta filters, keyset pagination on `post_modified`/ID),
  bounded page size, query timeout/length limits, no full table scan on a cold cache. Reuse the existing
  SQL/cursor pattern from `bd_rest_search()` and keep parity with `Search::filter` results by a live test.
  Evaluate a MariaDB FULLTEXT index only if measurement shows `LIKE` is the bottleneck; if added, measure the
  index size and write cost first.
- Basic abuse protection: max query length, rate limit per IP using the existing app limiter, escaped output,
  `<meta name="robots" content="noindex">` for search result pages (SEO rule to confirm with SEO owner).
- Search result pages need no user identity. Do not store search terms with IP or user ID. Aggregate term counts
  are a separate, opt-in statistics feature (see `docs/statistics-brainstorm.md`), not part of this tier by default.
- Base tests: published-only results, draft not found, desk/language/section filters, empty and very long
  queries, pagination/no overlap, parity with `Search::filter`, query-budget check (search <= 20 queries from
  QM-PERF budget), no PII.

### Tier 1 — optional external search engine (only when triggered)

- Enable only when search p95 is over 250 ms or published stories reach 5,000 (or MySQL search crosses the query
  budget after Tier 0). Do not install this engine on the base image.
- Candidate choice is an operator decision at that time:
  - **Meilisearch** — recommended first candidate for a single VPS: small, one binary/container, easy rebuild,
    typo tolerance and fast ranked results.
  - **OpenSearch/Elasticsearch** — only if the operator already has a cluster or needs heavy aggregations/log
    search; it adds more memory and ops work.
  - Default remains **no external engine** if Tier 0 meets the need.
- Adapter is an optional plugin/service, configured by env: `BD_SEARCH_ENGINE` (`db` default,
  `meilisearch`/`opensearch` when enabled), `BD_SEARCH_URL`, `BD_SEARCH_KEY` (env only).
- The index is a derived copy, never the system of record:
  - Full reindex from published stories by WP-CLI; idempotent and repeatable; index count/checksum checked.
  - Incremental sync on publish, edit, schedule publish, trash, retract, section/desk/language change and
    translation link change. Remove a story from the index when it leaves `publish`.
  - Index only public fields needed for results (ID, title, lead, desk, language, section, canonical URL,
    published/updated time). Do not index drafts, private notes, emails or reader data.
  - Queue sync through the existing bounded job runner; one retry policy; a failed index write never blocks the
    publish/editor save.
- If the engine is down, slow or returns errors: search falls back to Tier 0 MySQL with a short timeout and
  Health shows `degraded`. Results are never empty just because the engine is down.
- Search page output is still HTML-escaped and rate-limited; the engine stays on a private network/unix socket,
  never exposed to the public internet; credentials are env-only.
- Tests: index rebuild idempotence; publish then search finds it; retract/trash removes it; desk/language filter
  parity against Tier 0 on a fixed query set; engine timeout fallback; engine off leaves base page working;
  p95 measured before/after; no reader/private data in the index.

**Rollback:** set `BD_SEARCH_ENGINE=db`, stop/remove the optional service/index; Tier 0 stays live.

**First implementation files (plan level):** Tier 0 route/template in `blank-desk-core` (or a dedicated optional
public-search module if the base plugin stays small), core search tests; Tier 1 `optional/blank-desk-search/`
(adapter, indexer, CLI, tests), optional compose override, docs update.

## 5. Workstream C — supplemental logging

**Goal:** keep useful operational evidence when local audit/activity tables grow too large, without making an
external log service mandatory.

**First check before adding a sink:**
- Measure `bd_audit` row count, table/index size, Health page query count/time, and retention purge last run.
- If growth is from retention not running or an index missing, fix that first. Do not add a sink for a problem
  retention already solves.

**When triggered (1,000,000 `bd_audit` rows or Health > 500 ms):**
- The existing local tables stay the system of record and keep their current owners and event-routing rule
  (BD-708):
  - operational audit → `bd_audit`
  - UI/click/writer/editor/AI action → activity plugin (`bd_activity`)
  - login/auth → user management plugin
  - mail delivery → `bd_mail_log`
  - view/stat counters → `bd_stats` / `bd_geo_stats`
- Optional sink is a **copy/exporter** of selected existing events to an operator-chosen destination outside the
  base install: systemd journal/NDJSON file read by the host's log collector, or an HTTP log sink if the operator
  has one. No specific vendor is required and no log agent is added to `setup.sh`.
- Env configuration only: `BD_LOG_SINK` (`off` default, `file`/`journal`/`http`), destination path/URL and token
  in env. Empty means off.
- Bounded and non-blocking: copy through the existing job queue with a cap, batch and retry limit. A slow or
  down sink must not block a publish, login, mail send or REST call. When the queue is full, drop the oldest
  sink copy and record one error metric; the local row is already written.
- Redaction allowlist: event name, time, actor ID when already stored, target ID/type, outcome and request ID.
  Never ship passwords, nonces, cookies, tokens, full content, reader emails or argument values. Do not create a
  second audit row for the copy itself.
- Retention: local tables keep their retention rules (90 days for stats/mail/geo, audit rule as documented);
  the sink has its own operator retention; no automatic deletion of local audit rows by the add-on.
- Tests: sink off → no change; event schema and redaction snapshot; sink down/slow → request still succeeds,
  bounded queue drops copies without losing local rows; no duplicate audit row; retry idempotent by event ID;
  opt-out removes sink cleanly; Health shows `off`/`degraded`.

**Rollback:** set `BD_LOG_SINK=off`, let the queue drain or clear copies; local tables and retention stay intact.

**First implementation files (plan level):** `optional/blank-desk-log-sink/` (exporter/hook, tests), optional
compose/example collector config, docs update, Health state, retention check.

## 6. Rollout order and acceptance

1. **Plan (this file).** No dependency or code changes.
2. **Tier 0 / base work first, only when needed.** Public search on MariaDB and retention/index check for audit
   tables; measure baseline and add live budgets. No optional service.
3. **Optional add-on contract (one per task):** env flag off by default, fallback, Health state, tests, docs,
   rollback, clean-room and check-all proof with the add-on absent. Add only the one whose trigger crossed.
4. **Staging proof** with a separate staging-only compose override (never the default compose). Measure query
   count, p95 and table/queue behavior before and after; save the report under `reports/` and update
   `docs/perf-log.md`.
5. **One VPS pilot** chosen by the operator. Measure for 3 days; keep only if the trigger metric improves and
   no fallback/error regression appears. Record decision in the changelog and registry.

Acceptance for every part:
- With all parts unset/off, the base install is unchanged: 24 plugins, 24 zips, clean-room install OK, no
  Redis/search/log service or PHP extension required, both stacks pass check-all.
- With the part on for one VPS: the trigger number was recorded before and after, fallback works with the service
  stopped, no secrets or new PII leak, docs and runbook updated, rollback tested.
- No mandatory dependency in `suite.json`, `plugins/`, `dist/`, sale copies, default compose or setup scripts.

## 7. Open operator decisions (needed before implementation, not now)

- Public search: build Tier 0 now, or only when a reader-facing search page is requested? (Recommended: build
  Tier 0 when the search page is wanted; keep external engine off until the trigger.)
- If the search engine is ever needed: Meilisearch first for a single VPS, unless an OpenSearch cluster already
  exists. (Recommended default.)
- Redis client on the VPS: `php-redis` extension if already available; otherwise an optional client selected at
  install time. (Recommended default.)
- Log sink destination: host journal/NDJSON collector first; external HTTP sink only if the operator has one.
- Review cadence for triggers: run the measurement check after every release and after any traffic change.
  (Recommended: at each release and monthly on a busy site.)

## 8. Not in this plan pass

No Redis, search engine, log agent, new plugin, schema change, compose change, zip rebuild, VPS install or
production change. This document only defines the measured triggers, optional design, tests and rollout order.
