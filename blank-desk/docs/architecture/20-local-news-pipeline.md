# 20 Local-News Pipeline (blank-desk-newsdesk)

One WordPress install holds the Global desk and the 36-city local roster in `bd_editions`. Each local desk is
an edition with its own URL (`/<City>/<Language>/<Section>/<slug>`). The `blank-desk-newsdesk` plugin runs the
daily automated local-news pipeline for every desk inside that single install. It reuses the core editions
registry, sections registry, routing, `bd_story` post type and `bd_story_group` translation link. It does not
create a second site, a second registry or a second translation model.

The "36 separate WordPress installs" model is out of scope. See `01-system-boundaries.md`.

## 1. Day policy (defaults)

- **Quota:** 20 stories per desk per day (`--limit=20`, option `bd_news_quota`).
- **Keep newest unique local items** up to the quota. Older items over quota are counted in `over_quota`.
- **Dedupe:** by URL hash (`source_key = sha256(url)`) and by text hash (`content_hash = sha256(title + summary)`).
  Unique keys on `bd_news_items` (desk, source_key) and (desk, content_hash) drop duplicates.
- **Shortfall fill order** (never invented news):
  1. Local source items for the desk.
  2. Nearby desks in the same country (from the editions registry; for example Milan fills Rome).
  3. Global stories already assigned to the desk through `bd_local_desks` (they appear on the desk without a copy).
  4. If the quota is still not met, the day is marked `shortfall` and the gap is written to `bd_news_days`.
     The run still exits 0. Only job failures make a run exit non-zero.
- **Languages:** taken from `bd_editions`. English is always included. One second language is added only when
  the desk already declares a non-English language (`primary_language` first, otherwise the first declared
  non-English language). Examples: Rome `it,en`; Tokyo `ja,en`; Sydney `en` only. A desk never gets an invented
  language.
- **Sections:** chosen deterministically from the sections registry so every route resolves.

## 2. Tables (seven, prefixed `bd_news_`)

| Table | What it holds |
|---|---|
| `bd_news_jobs` | One row per job: `desk`, `day`, `stage` (collect/rewrite/publish), `source_key` (URL hash), `source_url`, `state` (new/working/done/failed), `worker_id`, `claim_token`, `lease_until`, `attempts`, `max_attempts`, `available_at`, `payload`, `result`, `error`, timestamps. Unique key `(desk, stage, source_key)` so a repeated run never duplicates a job. |
| `bd_news_items` | Collected raw items for a desk/day: source URL, title, summary, source name, section, `origin` (local/nearby/global), `origin_desk`, `origin_post_id`, `published_at`, `content_hash`, status. Unique keys `(desk, source_key)` and `(desk, content_hash)`. |
| `bd_news_drafts` | One rewritten draft per `(desk, source_key, language)`: title, lead, body, section, provider id, structured `quotes_json` and `tags_json` for JSON intake, `wp_post_id`, published_at. Unique key on the three columns. |
| `bd_news_reviews` | Review list for terminal failures: `job_id` (unique), desk, day, stage, source_url, attempts, error, status open/resolved, resolved_at/by. |
| `bd_news_locks` | Per-desk publish lock: `desk` primary key, `owner`, `acquired_at`, `expires_at`, `context`. |
| `bd_news_days` | Day log per desk/day: quota, languages, fetched, dup_url, dup_text, unique_items, kept_local, from_nearby, from_global, over_quota, shortfall, published_stories, published_versions, status (complete/shortfall/collected), log JSON. |
| `bd_news_intake` | JSON intake store: desk, day, language, section, cleaned title/lead/body, `raw_json` (exact uploaded JSON), `content_hash`, optional unique `job_key`, source_url/source_key, `quotes_json`, `tags_json`, status, quote_check, source_item_id, job/draft/post ids, error. Unique keys `(desk, content_hash)` and `(desk, job_key)` make a repeat import a no-op. |

`bd_story` posts written by the publisher carry `bd_edition`, `bd_language`, `bd_primary_section`,
`bd_story_group` (shared by the two language versions), `bd_lead`, `bd_blocks`, `bd_sources`,
`bd_news_source_key` and `bd_news_day`. JSON intake also sets `bd_news_quotes` (structured quote
objects) and `bd_news_tags`.

## 3. Queue semantics

- **Enqueue:** `bd_news_enqueue($desk, $day, $stage, $sourceUrl, $payload, $maxAttempts, $delayMs)` uses
  `INSERT IGNORE` against the unique key. A repeat call returns the same job id and `inserted=false`.
- **Atomic claim:** `bd_news_claim()` is one conditional `UPDATE ... ORDER BY id LIMIT 1`:

  ```sql
  UPDATE wp_bd_news_jobs
  SET state='working', worker_id=?, claim_token=?, lease_until=DATE_ADD(NOW(3), INTERVAL ? MICROSECOND),
      attempts=attempts+1, updated_at=NOW()
  WHERE state IN ('new','working')
    AND ((state='new' AND available_at<=NOW(3))
      OR (state='working' AND lease_until IS NOT NULL AND lease_until<NOW(3)))
    [AND stage=?] [AND desk=?] [AND day=?]
  ORDER BY id ASC LIMIT 1
  ```

  The row lock makes the claim atomic: only one worker wins a row. `claim_token` identifies the owner.
  `attempts` goes up by one on every claim.
- **Stale-lease recovery:** a `working` row whose `lease_until` is in the past is claimable again by the
  same UPDATE. A live lease is never stolen.
- **Retry with wait:** `bd_news_fail_job()` puts the job back to `new` with
  `available_at = NOW + backoff` (2s, 4s, 8s ... cap 1h; filter `bd_news_backoff_seconds`, CLI `--backoff`).
  At `max_attempts` the job becomes `failed` and one row lands in `bd_news_reviews` (status `open`).
- **Lock contention:** when a publisher cannot take the desk lock it requeues the job without an attempt
  penalty (`bd_news_requeue_job()`, retry after `--lock-retry-ms`, default 250ms).
- **Deadlock retry:** queue and lock writes go through `bd_news_db_retry()` which retries on InnoDB
  deadlock / lock wait (up to 6 tries). This keeps a requeue from being lost under concurrency.

## 4. Stages and workers

| Stage | Process | What it does |
|---|---|---|
| collect | `bd_news_stage_collect()` | Fetch raw items from the desk source (fixture or RSS), dedupe, keep newest up to quota, fill nearby then Global, store items, enqueue one rewrite job per stored item, write the day log. |
| rewrite | `bd_news_stage_rewrite()` | Rewrite the item into every desk language through the AI provider, upsert `bd_news_drafts`, enqueue one publish job. For an intake item (`origin=intake`), the branch `bd_news_stage_rewrite_intake()` validates the stored JSON fields and quotes, writes one draft for the declared language with provider `intake-json`, and queues publish. |
| publish | `bd_news_stage_publish()` | Take the per-desk lock, check `wp_post_id` and meta `bd_news_source_key`, create `bd_story` posts once per language with a shared `bd_story_group`, record the route, update the day log, release the lock. |

Workers are separate PHP processes (`plugins/blank-desk-newsdesk/bin/worker.php`) that boot WordPress from
`BD_WP_ROOT` and call `bd_news_worker_loop()`. `wp bd-news run-desk` and `run-all` spawn them with
`proc_open` (`--concurrency`), wait for all of them, and print the run report.

### Per-desk publish lock

One row per desk in `bd_news_locks`. `bd_news_lock_acquire()` uses `INSERT ... ON DUPLICATE KEY UPDATE`
that only changes an expired or missing row, then confirms the caller is the owner. Two publishers can never
own the same desk at the same time. Different desks publish in parallel. A crashed holder is recovered when
its `expires_at` passes.

## 5. Sources and AI provider

### Sources (`BdNewsSource` interface)

- `BdNewsFixtureSource` (`fixture`): deterministic local fixture per desk and day. Default 25 unique stories,
  one text duplicate with a different URL and three repeated URLs. No network, no credentials. Test knob:
  env `BD_NEWS_FIXTURE_COUNT=N` or filter `bd_news_fixture_count`. Optional forced failure URL contains `/_fail/`.
- `BdNewsRssSource` (`rss`): real HTTP collection with `wp_remote_get`, RSS 2.0 and Atom parsing
  (`parse()` is pure and testable), day filter, bad feed throws and becomes a retry/review entry.
- Default feeds: `bd_news_default_feeds()` holds one real HTTPS RSS feed URL per edition desk (39 desks:
  Global + 36-city roster + Italy/Monaco). Local desks use a Google News RSS search for the city with its
  country/language locale and `when:1d`; Global uses the Google News WORLD topic feed. On staging 39/39 URLs
  returned HTTP 200 valid RSS on 2026-12-15.
- Selection (`bd_news_source_for`): env `BD_NEWS_SOURCE=auto|fixture|rss` or option `bd_news_source`.
  `auto` picks `rss` when the desk has feeds (default feeds count), else `fixture`. Use
  `BD_NEWS_SOURCE=fixture` for deterministic offline tests.
- Feed config: option `bd_news_feeds` (`['rome' => ['https://example.org/rss.xml']]`) replaces the default
  URL for that desk; env `BD_NEWS_FEEDS='{"rome":["https://example.org/rss.xml"]}'` adds URLs. Filter
  `bd_news_default_feeds` can also replace the default map.

### AI provider (`BdNewsAiProvider` interface)

Env vars (also in `docker-compose.staging.yml` and `wordpress-plain/docker-compose.yml`) or WordPress options
(env wins when both are set):

| Env var | Option | Meaning |
|---|---|---|
| `BD_AI_PROVIDER` | `bd_ai_provider` | `auto` (default), `http`, or `stub` |
| `BD_AI_BASE_URL` | `bd_ai_base_url` | OpenAI-compatible base URL, e.g. `https://api.example.com/v1` (posts to `/chat/completions`) |
| `BD_AI_MODEL` | `bd_ai_model` | model name |
| `BD_AI_API_KEY` | `bd_ai_api_key` | bearer key |
| `BD_AI_TIMEOUT` | `bd_ai_timeout` | seconds, default 45 |

Staging options set for the live proof: `bd_ai_provider=http`, `bd_ai_base_url=https://api.apiaifree.com/v1`,
`bd_ai_model=free-ai`, `bd_ai_api_key=free` (the public endpoint ignores the placeholder), `bd_ai_timeout=45`.
The run on Rome on 2026-12-15 wrote all 18 drafts with provider `http:free-ai`. Set real provider env vars
or options in production; no paid key is committed.

- `BdNewsHttpAiProvider`: POST `/chat/completions`, asks for JSON `{title, lead, body}`, validates and throws on
  HTTP error, missing fields or non-JSON. Errors go through the retry/review path.
- `BdNewsStubAiProvider` (`stub`): deterministic local stub, no network, no key. Output is marked with the
  language label (e.g. `Cronaca locale — ...`). Used when no key/base URL is configured or when
  `BD_AI_PROVIDER=stub`. It throws on `/_fail/` URLs so failure drills can run offline.
- Filters: `bd_ai_config`, `bd_news_ai_provider`.

## 6. Commands (WP-CLI)

Run from the WordPress root or through the compose cli service.

```sh
# One desk, one day (20 stories, 6 concurrent worker processes)
wp bd-news run-desk --desk=rome --day=2026-12-15 --limit=20 --concurrency=6

# Same with options for tests:
wp bd-news run-desk --desk=rome --day=2026-12-15 --limit=20 --concurrency=6 \
  --lease=120 --backoff=2 --latency-ms=0 --timeout=300

# Whole 36-desk roster (staggered starts, shared worker pool)
wp bd-news run-all --desks=roster --day=2026-12-15 --limit=20 --concurrency=12 --stagger-ms=30000
wp bd-news run-all --desks=rome,milan --day=2026-12-15 --limit=20 --concurrency=6 --stagger-ms=1000

# Separate stage worker process (for systemd, see below)
wp bd-news worker --stage=rewrite --desk=rome --day=2026-12-15
wp bd-news worker --stage=any --idle-timeout=300

# Status and inspection
wp bd-news status --desk=rome --day=2026-12-15
wp bd-news reviews --desk=rome --day=2026-12-15
wp bd-news reviews --resolve=<review-id>
wp bd-news roster

# Rollback one desk and day
wp bd-news purge --desk=rome --day=2026-12-15

# Create/repair tables
wp bd-news install [--force]
```

Stage names: `collect`, `rewrite`, `publish`, or `any`. `--max-jobs=N` stops a worker after N jobs.
`--stagger-ms` delays each desk's collect job in registry order using `available_at`.

Exit code: 0 when no job is pending and no job is `failed` (shortfall days are 0). 2 otherwise.
`status` prints `stale_leases`, `jobs_failed`, `reviews_open`, `locks_held`.

## 7. Run procedure

1. Make sure the plugin is active and tables exist: `wp plugin activate blank-desk-newsdesk` and
   `wp bd-news install` (idempotent; also runs on activation).
2. Check the roster and languages: `wp bd-news roster` (must print 36 desks, `ok=yes`).
3. Default feeds run out of the box. Set AI settings with `BD_AI_*` env vars or `bd_ai_*` options for real
   rewrites; with no key/base URL the stub provider runs the same queue, DB and WordPress publish path. Use
   `BD_NEWS_SOURCE=fixture` or option `bd_news_source=fixture` for offline fixture runs.
4. Run one desk for the day: `wp bd-news run-desk --desk=rome --limit=20 --concurrency=6`.
5. Read the output (quota, kept_local, nearby, global, shortfall, stories_published, versions_published, jobs,
   workers_seen, reviews_open) and the day log row in `bd_news_days`.
6. Run all 36 desks: `wp bd-news run-all --desks=roster --limit=20 --concurrency=12 --stagger-ms=30000`.
7. Re-running the same desk and day is safe: the collect job already exists (`inserted=false`), jobs are done,
   drafts hold `wp_post_id`, and the publisher checks it before creating any post. No new posts or jobs.

## 8. Production systemd units, timer and cron wrapper

Checked-in production files (key directives below match them; hardening lines are in the files):

- `deploy/systemd/bd-news-worker@.service` — one service per stage (`collect`, `rewrite`, `publish`).
- `deploy/systemd/bd-news-daily.service` — daily roster run (`run-all`), 2 hour timeout.
- `deploy/systemd/bd-news-daily.timer` — daily at 05:00, `Persistent=true`.
- `deploy/systemd/bd-news-alert@.service` — `OnFailure` alert unit, calls the wrapper in `alert` mode.
- `deploy/default/bd-news` — `/etc/default/bd-news` template (paths, log file, roster defaults, alert webhook).
- `deploy/cron/bd-news` — `/etc/cron.d/bd-news` for the cron alternative.
- `deploy/logrotate/bd-news` — rotation for `/var/log/bd-news.log`.
- `scripts/bd-news-cron.sh` — cron wrapper: loads `/etc/default/bd-news`, timestamps and appends output to
  `/var/log/bd-news.log`, and sends failure alerts. Supports `daily`, `worker <stage>` and `alert <unit>`.

Paths assume WordPress at `/var/www/html` and WP-CLI at `/usr/local/bin/wp`. Adjust the user (`www-data` or
the site owner) and the paths if the site differs. Do not run the systemd timer and the cron entry together.

### Install (from the repo root on the VPS)

```sh
sudo install -m 0755 scripts/bd-news-cron.sh /usr/local/bin/bd-news-cron.sh
sudo install -m 0644 deploy/systemd/bd-news-worker@.service \
  deploy/systemd/bd-news-alert@.service \
  deploy/systemd/bd-news-daily.service \
  deploy/systemd/bd-news-daily.timer /etc/systemd/system/
sudo install -m 0640 -g www-data deploy/default/bd-news /etc/default/bd-news
sudo install -o www-data -g adm -m 0640 /dev/null /var/log/bd-news.log
sudo install -m 0644 deploy/logrotate/bd-news /etc/logrotate.d/bd-news
sudo editor /etc/default/bd-news   # add AI keys and BD_NEWS_ALERT_WEBHOOK
sudo systemctl daemon-reload
```

Keep `/etc/default/bd-news` at mode `0640`, owner `root`, group `www-data`. Do not commit real keys or webhook
URLs. The file is read by systemd (`EnvironmentFile=-/etc/default/bd-news`) and by the wrapper's simple
`KEY=VALUE` parser (no shell expansion). Variables include `BD_WP_ROOT`, `BD_NEWS_WP_CLI`, `BD_NEWS_LOG_FILE`,
`BD_NEWS_DESKS`, `BD_NEWS_LIMIT`, `BD_NEWS_CONCURRENCY`, `BD_NEWS_STAGGER_MS`, optional `BD_NEWS_DAY`,
`BD_NEWS_ALERT_WEBHOOK`, `BD_NEWS_ALERT_TIMEOUT`, plus the existing `BD_AI_*` and `BD_NEWS_SOURCE`/`BD_NEWS_FEEDS` settings.

### Worker service (`/etc/systemd/system/bd-news-worker@.service`)

```ini
[Unit]
Description=Blank Desk newsdesk worker %i
After=network-online.target mariadb.service
Wants=network-online.target
OnFailure=bd-news-alert@%N.service
StartLimitIntervalSec=300
StartLimitBurst=5

[Service]
Type=simple
User=www-data
Group=www-data
WorkingDirectory=/var/www/html
Environment=BD_WP_ROOT=/var/www/html
EnvironmentFile=-/etc/default/bd-news
ExecStart=/usr/local/bin/wp bd-news worker --stage=%i --idle-timeout=300 --allow-root --path=/var/www/html
Restart=always
RestartSec=5
StandardOutput=journal
StandardError=journal
SyslogIdentifier=bd-news-worker
```

Enable one worker per stage (or several rewrite/publish workers):

```sh
sudo systemctl enable --now bd-news-worker@collect.service
sudo systemctl enable --now bd-news-worker@rewrite.service
sudo systemctl enable --now bd-news-worker@publish.service
```

### Daily service and timer

`/etc/systemd/system/bd-news-daily.service` — daily roster run:

```ini
[Unit]
Description=Blank Desk newsdesk daily roster
After=network-online.target mariadb.service
Wants=network-online.target
OnFailure=bd-news-alert@%N.service

[Service]
Type=oneshot
User=www-data
Group=www-data
WorkingDirectory=/var/www/html
Environment=BD_WP_ROOT=/var/www/html
EnvironmentFile=-/etc/default/bd-news
ExecStart=/usr/local/bin/wp bd-news run-all --desks=roster --limit=20 --concurrency=12 --stagger-ms=30000 --allow-root --path=/var/www/html
TimeoutStartSec=2h
TimeoutStopSec=30
StandardOutput=journal
StandardError=journal
SyslogIdentifier=bd-news-daily
```

`/etc/systemd/system/bd-news-daily.timer`:

```ini
[Unit]
Description=Run the local-news roster every morning

[Timer]
OnCalendar=*-*-* 05:00:00
Persistent=true
AccuracySec=1min
Unit=bd-news-daily.service

[Install]
WantedBy=timers.target
```

```sh
sudo systemctl enable --now bd-news-daily.timer
```

### Alert unit (`/etc/systemd/system/bd-news-alert@.service`)

Both `bd-news-daily.service` and `bd-news-worker@.service` set `OnFailure=bd-news-alert@%N.service`. On a
failed state systemd runs the alert unit, which calls `bd-news-cron.sh alert %i`:

```ini
[Unit]
Description=Blank Desk newsdesk failure alert for %i
After=network-online.target
Wants=network-online.target

[Service]
Type=oneshot
User=www-data
Group=www-data
EnvironmentFile=-/etc/default/bd-news
ExecStart=/usr/local/bin/bd-news-cron.sh alert %i
StandardOutput=journal
StandardError=journal
SyslogIdentifier=bd-news-alert
```

### Cron alternative

Install `/etc/cron.d/bd-news` from `deploy/cron/bd-news` instead of enabling the timer:

```sh
sudo install -m 0644 deploy/cron/bd-news /etc/cron.d/bd-news
```

The cron file runs `0 5 * * * www-data /usr/local/bin/bd-news-cron.sh daily` and sets `MAILTO=""` because the wrapper writes the log file and sends alerts itself. The wrapper replaces the old
raw `wp ... >> /var/log/bd-news.log 2>&1` line: it loads `/etc/default/bd-news`, runs the same `run-all`
command as the systemd unit, timestamps every output line, appends to `BD_NEWS_LOG_FILE` (default
`/var/log/bd-news.log`), and alerts on a non-zero exit. It can also run a worker from cron with
`bd-news-cron.sh worker <stage>`.

### Logging and failure alerts

- **systemd logging:** the units write stdout/stderr to journald (`StandardOutput=journal`,
  `SyslogIdentifier=bd-news-daily|bd-news-worker|bd-news-alert`). Read logs with
  `journalctl -u bd-news-daily -u 'bd-news-worker@*' -u 'bd-news-alert@*' -f`.
- **Cron logging:** `scripts/bd-news-cron.sh` prints UTC timestamped lines to stdout and appends them to
  `/var/log/bd-news.log` (create the file as `www-data`; rotate with `deploy/logrotate/bd-news`). If the file
  is not writable, the wrapper warns on stderr and continues with stdout/journal logging.
- **Alerts:** a non-zero `run-all`/worker exit (including exit 2 for failed or pending jobs) logs an `ALERT`
  line and POSTs JSON to `BD_NEWS_ALERT_WEBHOOK` when configured: `source`, `event`, `host`, `service`,
  `status`, `exit_code`, `duration_seconds`, `message`, `log`, `timestamp`, plus `text` and `content` fields
  for Slack/Discord-style endpoints. The original exit code is preserved. A shortfall day exits 0 and is not
  an alert. With no webhook, the alert is logged only; a webhook delivery failure is logged and does not hide
  the command exit code.
- **Systemd failure alerts:** a failed daily run (including the 2 hour timeout) or a worker unit that hits
  the start limit enters the failed state and triggers `bd-news-alert@%N.service`. The alert service logs to
  the journal and uses the same `BD_NEWS_ALERT_WEBHOOK` delivery. `Restart=always` keeps worker services
  polling every 5 seconds; the start limit (`5` starts in `300s`) prevents a restart loop from going unnoticed.
- **Manual alert check:** `SERVICE_RESULT=exit-code EXIT_CODE=exited EXIT_STATUS=2 \
  /usr/local/bin/bd-news-cron.sh alert bd-news-daily` logs and delivers a test alert.

## 9. Shortfall and review handling

- **Shortfall:** a `bd_news_days` row with `status='shortfall'` and `shortfall > 0`. The log JSON lists
  `kept_local`, `from_nearby`, `from_global`, `over_quota`, `warnings` (a nearby desk whose feed failed).
  The published stories are the ones that exist. Nothing is invented. The run exits 0.
- **Review list:** terminal failures only (after `max_attempts`). Read with `wp bd-news reviews`; fix the
  cause (feed URL, API key, quota), then either re-run after resolving:
  `wp bd-news reviews --resolve=<id>`, or roll the day back with `purge` and run again.
  Example forced-failure drill: `BD_NEWS_FORCE_FAIL=rewrite wp bd-news run-desk --desk=rome --day=YYYY-MM-DD --limit=2 --concurrency=2 --backoff=0`
  exits 2 and leaves two open review rows with the forced-failure error.

## 10. Rollback

- **One desk and day:** `wp bd-news purge --desk=<code> --day=YYYY-MM-DD`.
  It deletes the pipeline `bd_story` posts for that desk and day (by `bd_news_day` + `bd_edition` meta and
  by `bd_news_drafts.wp_post_id`), then deletes the day's rows from `bd_news_reviews`, `bd_news_jobs`,
  `bd_news_drafts`, `bd_news_items` and `bd_news_days`. Output: `posts_deleted`, `drafts`, `items`, `jobs`,
  `reviews`, `days`. Run it when the desk is idle; lock rows expire on their own.
- **Stop automation:** stop/disable `bd-news-daily.timer` and `bd-news-worker@*` services, then purge the
  affected days. Pending jobs stay in place if you only stop workers; `wp bd-news status` shows them.
- **Uninstall:** `uninstall.php` keeps the seven tables and options by default.

## 11. Tests and proof

Live test (real queue, MariaDB, worker processes, WordPress publish path; cleans up after itself):

```sh
wp eval-file wp-content/plugins/blank-desk-newsdesk/tests/live-newsdesk.php
wp eval-file wp-content/plugins/blank-desk-newsdesk/tests/live-intake.php
wp eval-file wp-content/plugins/blank-desk-newsdesk/tests/live-intake-install.php
```

It checks: table creation, queue columns, 36-desk roster resolution and language policy, enqueue
idempotency, stale-lease recovery vs active lease protection, a small real run with translations, shared
`bd_story_group` and route resolve, the quota-20 day with dedupe/newest/keeps and single claim per job under
concurrency, idempotent re-run, shortfall day with gap logged and exit 0, fill order local -> nearby -> Global
via `bd_local_desks`, retry with wait and terminal failure landing in the review list, per-desk lock
exclusivity/handover/expiry, stub and HTTP provider selection and error path, fixture/RSS/Atom parsing, and
purge rollback. `tests/live-intake.php` covers the JSON intake table/columns, valid import via the shared
importer (queue jobs, draft, published `bd_story`, meta, route, raw JSON/hash), duplicate hash and job-key
idempotency, invalid/missing field rejection, quote-in-source pass and rejection, unsafe HTML cleaning and
escaped output, queue-only then worker publish, CLI, capability-checked REST, the Blank Desk upload form,
terminal failure landing in the review list, and cleanup. `tests/live-intake-install.php` covers clean
activation (no prior newsdesk tables) in an isolated table prefix, v1 -> v2 schema upgrade with v1 rows
preserved, intake unique keys and draft columns in both cases, a story JSON import immediately after clean
activation publishing a `bd_story` post with normal meta, and the real admin upload POST path: a real
cookie login, GET of the rendered intake screen, nonce parsed from the form, multipart POST to
`wp-admin/admin-post.php` with a valid nonce creating the intake row/jobs/published post, while an anonymous
POST and a logged-in POST with a wrong nonce are refused and create no rows.

Read-only day check (counts, translations, routes, meta, day log):

```sh
BD_VERIFY_DESK=rome BD_VERIFY_DAY=2026-12-15 wp eval-file wp-content/plugins/blank-desk-newsdesk/bin/verify-day.php
```

The staging proof run commands and outputs are recorded in `reports/newsdesk-proof-2026-12-15.txt`.
The staging WordPress options `siteurl`, `home` and `bd_home_url` must use the stack's own web port
(staging `http://127.0.0.1:8181`) so generated desk URLs match the reachable host. `docker-compose.staging.yml`
sets `BD_SITE_URL=http://127.0.0.1:${BD_WP_PORT:-8181}` on the cli service, and `scripts/setup-fresh.sh` writes
that value to `siteurl`, `home` and `bd_home_url` on both a fresh install and a rerun; `wordpress-plain/setup.sh`
does the same for the plain stack with its own port. Section 8 of the report shows HTTP 200 requests through
the staging web container for the Italian and English paths of a Rome 2026-12-15 story with the
correct-language title and lead in each body.

Full gate on staging (selfcheck, doctor, suite smoke, unit suite, every plugin test, tables-check, newsdesk
live test, release zips):

```sh
sh scripts/check-all.sh --compose docker-compose.staging.yml --report reports/check-all-staging-newsdesk-2026-12-15.txt
```

## 12. Files

| File | Role |
|---|---|
| `plugins/blank-desk-newsdesk/blank-desk-newsdesk.php` | Plugin header, constants, loads includes |
| `includes/schema.php` | Seven-table schema and `bd_news_install()` |
| `includes/queue.php` | Enqueue, atomic claim, complete/fail/requeue, backoff, pending counts, day log |
| `includes/locks.php` | Per-desk publish lock |
| `includes/sources.php` | Desk/language helpers, fixture source, RSS/Atom source, dedupe |
| `includes/ai.php` | Provider config, HTTP provider, deterministic stub |
| `includes/pipeline.php` | Collect/rewrite/publish stages (with intake rewrite branch), worker loop, runners, purge, roster check |
| `includes/intake.php` | Shared JSON importer, validation/cleaning, quote-in-source check, intake queue drain, REST route, escaped quote renderer |
| `includes/admin.php` | Blank Desk "Newsdesk intake" upload screen and admin-post handler |
| `includes/cli.php` | `wp bd-news` commands (including `intake`) |
| `bin/worker.php` | Standalone worker process |
| `bin/verify-day.php` | Read-only proof helper for one desk and day |
| `tests/live-newsdesk.php` | Live pipeline test |
| `tests/live-intake.php` | Live JSON intake test |
| `tests/live-intake-install.php` | Clean activation, v1 -> v2 upgrade, and real admin POST tests |

## 13. JSON story intake (AI-written story to published story)

A finished story can enter the pipeline without a collect step. All three front doors call the same
function `bd_news_intake_import($jsonOrArray, $opts)`:

- **WP-CLI:** `wp bd-news intake --file=story.json [--job-key=<key>] [--no-run]`
- **REST:** `POST /wp-json/blank-desk/v1/newsdesk/intake` with `Content-Type: application/json` and the story
  JSON as the body (or `{"story": {...}, "job_key": "..."}`). Requires `edit_posts`; anonymous gets 401/403.
- **Blank Desk admin:** submenu `Newsdesk intake` (`bd-newsdesk-intake`), file upload or paste, optional job key;
  the form uses `admin-post.php` action `bd_news_intake_upload`, nonce `bd_news_intake_upload` and `edit_posts`.

Story JSON fields:

```json
{
  "desk": "rome", "language": "it", "section": "economy",
  "title": "...", "lead": "...", "body": "Paragraph one.\n\nParagraph two.",
  "quotes": [{"text": "...", "speaker": "...", "role": "...", "source": "https://..."}],
  "tags": ["Rome", "Budget"],
  "source_url": "https://source.example/story.html",
  "date": "2026-12-15",
  "content_hash": "<64 hex sha256, optional: computed when omitted>"
}
```

Required fields: `desk`, `language`, `section`, `title`, `lead`, `body`, `source_url`, `date`. Desk must exist in
`bd_editions`; language must be allowed by that desk's language policy; section must be in `bd_sections`; date
must be `YYYY-MM-DD`; source_url must be http or https. Optional `quotes` must be objects with text and speaker
(role and source optional); optional `tags` is a list of names. Text fields are stripped of tags and cleaned.
Quotes stay structured arrays in `bd_news_intake.quotes_json`, `bd_news_drafts.quotes_json`, post meta
`bd_news_quotes` and quote blocks in `bd_blocks`. On output `bd_render_blocks()` and `bd_news_render_quotes()`
escape quote text and attribution with `esc_html()`; raw HTML is never stored in a cleaned field. The exact
uploaded JSON is kept in `bd_news_intake.raw_json` for audit.

Quote check: if a collected source item (`bd_news_items`, `origin` not `intake`) already exists for the same desk
and `source_url`, every quote text must appear (case-insensitive, tags/whitespace stripped) in that item's title
or summary. A quote that is not found is rejected with code `quote_not_in_source`; no job, draft or post is made.
The rewrite stage repeats this check before publishing.

Idempotency: `(desk, content_hash)` and `(desk, job_key)` are unique. A repeat import returns
`status=already_imported` with the original ids and creates no new job, draft or post. The supplied
`content_hash` is used when valid; otherwise a stable hash of the cleaned story is computed.

Flow: the importer stores the intake row and an `origin=intake` item with a stable intake `source_key`, enqueues
the normal `rewrite` job with payload `intake=1`, and `bd_news_stage_rewrite_intake()` writes one draft for the
declared language and enqueues the normal `publish` job. Publish takes the desk lock, creates the `bd_story` post
once with the common meta (`bd_edition`, `bd_language`, `bd_primary_section`, `bd_story_group`, `bd_news_day`,
`bd_lead`, `bd_blocks`, `bd_sources`), records the route, sets `bd_news_quotes`/`bd_news_tags`, and updates the
intake row to `published`. By default the importer drains only this story's queue jobs immediately; pass
`--no-run` or `['process'=>false]` to leave the job queued for a normal worker. Terminal failures after retries
use the normal queue failure path and land in `bd_news_reviews`; the intake row shows `failed` with the error.
