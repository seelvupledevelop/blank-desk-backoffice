# Operator runbook

## Fresh install — one command
```bash
cd blank-desk-backoffice/blank-desk && sh scripts/install-package.sh
```
Builds a clean WordPress from the `dist` ZIPs only (one per plugin, 13 today) — no repo checkout is needed to reach a working desk.

1. Verifies every ZIP in `dist/checksums.txt` (`sha256sum -c dist/checksums.txt`): ten on a release build.
2. Unpacks WordPress and every ZIP into `wp-content/plugins`.
3. Starts the database, installs WordPress, activates every plugin of the package in order (13 today).
4. Sets `/%postname%/`, writes `.htaccess`, seeds editions, sections, memberships and sample stories, flushes rewrites. Those three steps travel inside `blank-desk-core.zip` as `blank-desk-core/install/{htaccess,seed}.php`, so nothing outside the package is read.
5. Starts the site and a cron loop that runs the real cron runner every minute.
6. Waits for the site, then runs the doctor shipped at `wp-content/plugins/blank-desk-core/install/doctor.php`.

WordPress core comes from `dist/wordpress.tar.gz` when that file is present, else from wordpress.org. The built `dist/` does not include the core tarball: shipping a 40 MB blob is your call. Copy the tarball in yourself for an offline install.

The admin password is random by default and printed at the end. Set `BD_ADMIN_PASS` to choose your own; the doctor then reports `FAIL no default admin password`, because the value is a known one.

Verify again any time with `sh install-package.sh --doctor NAME`. It reuses the running stack and sends `BD_SITE_PROBE` for you, so the pretty-URL checks reach the site. Ports: 8481 (site), 3487 (db), 8425 (mail catcher). Override with `BD_NAME`, `BD_HTTP_PORT`, `BD_DB_PORT`, `BD_MAIL_PORT`, `BD_ADMIN_PASS`, `BD_SITE_TITLE`. Exit code 1 when any check FAILs.

## Fresh install — staging stack (one path)
```bash
cd blank-desk-backoffice/blank-desk
docker compose -f docker-compose.staging.yml up -d --wait
docker compose -f docker-compose.staging.yml --profile cli run --rm --entrypoint sh cli /bd-scripts/setup-fresh.sh
```
Site: `http://127.0.0.1:8181/`. The script installs WordPress when needed, writes `siteurl`, `home` and `bd_home_url` from `BD_SITE_URL` (the compose default is `http://127.0.0.1:${BD_WP_PORT:-8181}`), activates all 24 plugins, sets permalinks, writes `.htaccess`, seeds Global/Rome/Brussels plus the dev desks, and flushes rewrites. Run it again at any time: it adds nothing twice and resets the three URL options to the configured port.

The `cli` service sits behind the `cli` profile, so `up` starts only `db` and `wp`. Both have health checks; `--wait` returns when the site answers.

## Upgrade an existing desk to a new release
See `docs/upgrade-path.md` for the full rules. Short form:
```bash
sh scripts/restore-package.sh                      # prove a restore from the package first
# replace the 24 plugin folders in wp-content/plugins with the new release
docker exec NAME-wp sh -c 'wp eval "bd_migrate_run();" --allow-root'   # or wait one cron tick
sh scripts/install-package.sh --doctor NAME
```
The doctor fails when a migration is still pending or a plugin version is not
stamped. `schema at target` plus `plugin versions stamped` plus `DOCTOR_OK` is the
ready state. Rollback is the dump the rehearsal made.

## Fresh install — plain WordPress download
```bash
cd wordpress-plain
sh setup.sh
```
Site: `http://127.0.0.1:8199/`. The script unpacks `wordpress.tar.gz` into `wordpress/` when that folder is missing, starts MariaDB and WordPress, copies the plugins in, installs WordPress, writes `.htaccess` from the host, activates the plugins, sets permalinks, seeds and flushes. Re-run is safe.

If `wordpress.tar.gz` is missing: `curl -L -o wordpress.tar.gz https://wordpress.org/latest.tar.gz`.

## Checks
```bash
# 71 pure checks
docker run --rm -v "$PWD:/w" -w /w wordpress:cli-php8.3 php tests/run.php

# 63 live core checks, staging
docker compose -f docker-compose.staging.yml --profile cli run --rm cli \
  --allow-root eval-file wp-content/plugins/blank-desk-core/tests/live-acceptance.php

# 25 Query Monitor visibility + database budget checks (staging and plain)
docker compose -f docker-compose.staging.yml --profile cli run --rm cli \
  --allow-root eval-file /bd-tests/live-perf-db.php

# 5 docs/database table drift checks (fails on any undocumented or missing bd_ table)
docker compose -f docker-compose.staging.yml --profile cli run --rm cli \
  --allow-root eval-file wp-content/plugins/blank-desk-core/tests/tables-check.php

# 8 lost-password rate limit checks over HTTP
bash plugins/blank-desk-readers/tests/rate-flow.sh

# 63 live core checks, plain
cd ../wordpress-plain
docker compose -f docker-compose.yml --profile cli run --rm cli \
  --allow-root eval-file wp-content/plugins/blank-desk-core/tests/live-acceptance.php
```

## Desk admin screens
- Blank Desk, then Editions, Queue, Issues, Bulk preview.
- Editions: change a public segment, add or remove a language, set labels. The machine code is fixed. Bad input is refused and nothing is saved.
- Queue: approve or request changes with a note. A site administrator is a network admin on every desk after the first request.
- Issues: add one issue per edition, volume and number; move it between draft and published.
- Bulk: select stories, build the preview, read the allowed and denied list, then execute. The plan expires after 15 minutes.
- Details: `docs/architecture/15-admin-screens.md`.

## Real cron (not WP-Cron)
No daily job depends on page views. `bd_cron_run()` runs once a minute from system cron or from the compose service:
```bash
docker compose -f docker-compose.staging.yml --profile cron up -d
# or system cron on a bare install:
* * * * * cd /var/www/html && wp eval-file wp-content/plugins/blank-desk-automation/cron-run.php --allow-root
```
- One run runs retention at most once a day, then works queued `bd_jobs`, oldest first, one attempt per run.
- Each job records attempts, start and finish times and the last error. Newsletter and social jobs are accepted; a live campaign sender is not built. Unlinked Stripe customers fail with a reason; YouTube uploads fail because no client exists.
- Health: the Blank Desk Health screen and `GET /wp-json/blank-desk/v1/health` show cron mode, the last cron run, the last retention run, the last mail sent, and per kind: queued, oldest queue age in minutes, failed, last finished, last error. The screen also shows a red "Audit write failed" notice when an audit insert fails, and keeps it until a write succeeds. Treat that notice as an incident: high value changes are not being recorded.
- Doctor: `sh install-package.sh --doctor NAME` (or `wp eval-file wp-content/plugins/blank-desk-core/install/doctor.php` inside the site) writes one audit probe row (`audit write ok`), and the `no default admin password` line fails on a dev default. From a compose cli container, add `-e BD_SITE_PROBE=http://wp/` (the packaged installer does this), else the two `pretty /wp-json/` lines fail on the site's public port, which the container cannot reach. The doctor also prints `test data clean`: `WARN` with the count while test rows stay, `PASS` when none. Remove them with `wp eval-file wp-content/plugins/blank-desk-core/install/clean-test-data.php --allow-root`; it deletes only test-shaped rows and refuses to run when the site is not local or development.
- On production, define `DISABLE_WP_CRON` in `wp-config.php`. The compose loop also runs due WP-Cron events once a minute, but nothing in Blank Desk needs them.
- System cron on a bare install is documented here. Only the compose cron service was run and verified. A bare install needs the one-line crontab above plus `DISABLE_WP_CRON`.

## Newsdesk production schedule (systemd or cron)
The daily local-news roster and the per-stage worker services have checked-in production units and a cron wrapper. Full unit text, files and install steps are in `docs/architecture/20-local-news-pipeline.md` section 8.

- Install from the repo root: `scripts/bd-news-cron.sh` to `/usr/local/bin/bd-news-cron.sh`, `deploy/systemd/*` to `/etc/systemd/system/`, `deploy/default/bd-news` to `/etc/default/bd-news` (mode `0640`, owner `root`, group `www-data`), and create `/var/log/bd-news.log` owned by `www-data`. Then `systemctl daemon-reload`, enable `bd-news-worker@collect|rewrite|publish.service` and `bd-news-daily.timer`.
- Cron alternative: install `deploy/cron/bd-news` as `/etc/cron.d/bd-news`. Use either the timer or cron, not both. The wrapper runs the same `run-all --desks=roster --limit=20 --concurrency=12 --stagger-ms=30000 --allow-root --path=/var/www/html` command, logs to `/var/log/bd-news.log` (rotate with `deploy/logrotate/bd-news`), and alerts on failure.
- Logs: `journalctl -u bd-news-daily -u 'bd-news-worker@*' -u 'bd-news-alert@*' -f` for systemd; `/var/log/bd-news.log` for the cron wrapper.
- Alerts: `BD_NEWS_ALERT_WEBHOOK` in `/etc/default/bd-news` receives a JSON POST on a non-zero roster/worker exit or a failed systemd unit (`OnFailure=bd-news-alert@%N.service`). The payload has `text` and `content` fields for Slack/Discord-style endpoints plus `source`, `host`, `service`, `exit_code`, `message` and `timestamp`. With no webhook, alerts are logged only. A shortfall day exits 0 and does not alert.

## Newsletter campaigns
- Queue from Blank Desk, Newsletter: pick edition, language and published stories, then Queue send. The cron runner sends in batches (option `bd_campaign_batch`, default 25), and the job keeps its progress.
- Recipients: confirmed subscribers for that edition and language, minus unsubscribed, bounced and suppressed addresses.
- Every campaign mail has a `List-Unsubscribe` header with a one-click unsubscribe link (RFC 8058). The link is signed, so double opt-in tokens are not needed for it.
- Test send: the same screen sends one `[TEST]` mail to one address, with the header included.
- Bounces: a failed send counts as a soft bounce; three soft bounces, or one hard bounce from `POST /wp-json/blank-desk/v1/newsletter/bounce` (HMAC, header `X-BD-Secret`, secret in `BD_MAIL_BOUNCE_SECRET` or option `bd_mail_bounce_secret`), suppress the address. Never mail a suppressed address again.
- Limit: no automatic suppression from SMTP result codes is possible. Hard and soft is decided by the bounce endpoint or by the three-strike rule. A provider bounce webhook (Mailgun, SES) should post here.

## Stripe reconciliation and backfill
- `bd_cron_run()` lists Stripe events newer than the cursor once a day and applies them. A reader who paid while the site was down is caught up without a webhook.
- Manual backfill for one customer:
```bash
BD_STRIPE_CUSTOMER=cus_... docker compose -f docker-compose.staging.yml --profile cli run --rm -e BD_STRIPE_CUSTOMER cli --allow-root eval-file wp-content/plugins/blank-desk-readers/stripe-backfill.php
```
or `POST /wp-json/blank-desk/v1/billing/backfill` with `{customer}` as an admin.
- Both need `BD_STRIPE_SECRET_KEY`. A live key in test mode is refused. The API transport is unchanged when no key is set: reconciliation reports `not_configured`.

## Checkout and Portal (test mode)
- `POST /wp-json/blank-desk/v1/billing/checkout` with `{plan}` as a logged-in reader returns a Stripe-hosted payment page URL. The dashboard shows a Buy form when prices are set, and a Manage form for paid readers. A checkout never grants access: the webhook does.
- Checkout creates a recurring Stripe subscription session (`mode=subscription`) with an inline price. The recurring interval comes from `bd_stripe_periods` (plan to `month` or `year`); without it `annual` is yearly and other plans are monthly. No `payment_method_types` filter is sent; the Stripe dashboard payment methods apply.
- Prices: option `bd_stripe_prices` (JSON plan to cents, e.g. `{"digital":600,"premium":1200,"annual":12000}`), or constant `BD_STRIPE_PRICES`, or env `BD_STRIPE_PRICES`. Currency: `bd_stripe_currency` or `BD_STRIPE_CURRENCY` (default usd).
- Settings screen: Blank Desk, Readers, Stripe settings. It saves mode, prices, periods, currency and write-only key fields into the `bd_stripe_*` options. Empty key fields keep the stored value. Keys are never shown again. `wp-config.php` constants and environment variables win over the form. Use the old test setup (test mode, test key, webhook secret, EUR 6/12/120) only in test mode.
- `POST /wp-json/blank-desk/v1/billing/portal` manages the subscription.
- A reader has no account on this site yet: one is created on first checkout and stored in `bd_customer`.
- Real test-mode smoke (creates a temporary customer, Checkout Session and Portal Session, then removes them): `wp eval-file wp-content/plugins/blank-desk-readers/stripe-smoke.php --allow-root`. It refuses mode `live` and prints JSON.
- Stripe CLI round trip: with `stripe` installed and `stripe login` done, `stripe listen --forward-to http://127.0.0.1:8181/wp-json/blank-desk/v1/webhooks/stripe`, then pay once with card `4242 4242 4242 4242` (any future date, any three digits).

## Billing webhook (Stripe test mode)
- Endpoint: `POST /wp-json/blank-desk/v1/webhooks/stripe`. Stripe must send the raw body; do not put a proxy in front that rewrites it.
- Configure with `BD_STRIPE_SECRET_KEY`, `BD_STRIPE_WEBHOOK_SECRET`, `BD_STRIPE_MODE=test` in `wp-config.php` or the environment, or on the Readers Stripe settings screen (stored in options `bd_stripe_*`). Constants and environment variables win.
- A test-mode setup refuses a `sk_live_`/`rk_live_` key and a secret that does not start with `whsec_`. A live-mode setup refuses a test key.
- Handled: checkout completed (and async payment succeeded), subscription created/updated/deleted, invoice paid/payment succeeded (renewal, sets `bd_access_until` from the period end), invoice payment failed (expires), full charge refunded (expires). Partial refunds and unknown types are ignored.
- Metadata is read from `metadata`, `subscription_details.metadata`, `parent.subscription_details.metadata` and the first price line. `bd_plan` (or legacy `plan`) sets the plan; plan fallback is the current reader plan.
- Duplicate event id is a replay. An older event is stale. A customer with no user becomes a `stripe_event` job. Two users with one customer is refused and audited.
- Checks: `live-stripe.php` for the adapter, `stripe-flow.sh` for signed HTTP requests, `stripe-smoke.php` for the real Stripe test API.

## Reader accounts, newsletter and retention
- Front end: `/account/` (log in or register), `/account/dashboard/` (plan, theme and language, newsletter, log out), `/account/lost-password/`, `/account/confirm/`, `/account/unsubscribe/`.
- Admin: Blank Desk, then Readers, Newsletter, Retention.
- Paid status is written only by `bd_apply_entitlement()`. The Stripe test-mode adapter is wired (recurring checkout, portal, webhook, reconciliation, backfill). Use test keys first, then live keys. A checkout redirect never grants access.
- Newsletter is double opt-in. The confirmation link goes to the job queue (`newsletter_confirm`); this module does not send email.
- Retention runs daily (`bd_retention_daily`). Defaults: audit 180 days, finished jobs 30 days, unconfirmed newsletter 7 days, privacy request records 30 days, inactive account anonymisation off. Change it on the Retention screen or run it by hand there.
- Account deletion needs a verified privacy request. Unsubscribe never deletes the account.

Mail in dev: the stack starts Mailpit. Open `http://127.0.0.1:8025` (plain stack `8026`) to read the inbox. Every reader email is sent for real over SMTP to it.
Production: define `BD_SMTP_HOST`, `BD_SMTP_PORT`, `BD_SMTP_ENCRYPTION` (`tls` or `ssl`), `BD_SMTP_USER`, `BD_SMTP_PASS`, `BD_MAIL_FROM`, `BD_MAIL_FROM_NAME` in `wp-config.php`, or set the `BD_MAIL_*` environment variables. No code change is needed. An outbox row per mail is in `bd_jobs` with status `sent` or `failed`.
Lost password: `/account/lost-password/` sends a one-time link. The reader sets a new password on `wp-login.php` and then logs in at `/account/`.

Checks:
```bash
docker compose -f docker-compose.staging.yml --profile cli run --rm cli \
  --allow-root eval-file wp-content/plugins/blank-desk-readers/tests/live-readers.php
bash plugins/blank-desk-readers/tests/http-flow.sh   # real HTTP, needs the stack up
bash plugins/blank-desk-readers/tests/mail-flow.sh   # reads the Mailpit inbox
```

## Backup and restore rehearsal
```bash
cd blank-desk-backoffice/blank-desk
sh scripts/restore-rehearsal.sh
```
Steps: start the staging stack, dump its database, start a second clean stack (`blankdesk-restore`, ports 8282 and 3407), load the dump, point that stack at its own URL, run `tests/verify.php`, then check HTTP. Override with `BD_SRC_PROJECT`, `BD_DST_PROJECT`, `BD_DST_WP_PORT`, `BD_DST_DB_PORT`, `BD_DUMP`.

Last observed: dump `155913` bytes, `VERIFY_OK`, HTTP `200 / 200 / 200`, bad combo `404`, wall present.

## Stop, and wipe
```bash
cd blank-desk-backoffice/blank-desk && docker compose -f docker-compose.staging.yml down -v
docker compose -p blankdesk-restore -f docker-compose.staging.yml down -v
cd ../wordpress-plain && docker compose -f docker-compose.yml down -v
```

## Release artefacts
```bash
cd blank-desk-backoffice/blank-desk && sh scripts/build-zips.sh
cd dist && sha256sum -c checksums.txt   # 24 zips, all OK
```

## Migration from legacy
`blank-desk-compat` now has a real migration path: `bd_compat_migration_plan()` (dry run), `bd_compat_migration_apply()` (idempotent draft import with old-id meta and optional redirect), `bd_compat_migration_verify()` and `bd_compat_migration_rollback()`. The last 20 runs are in option `bd_compat_runs`. The legacy helper and shortcode inventory is in `docs/legacy-compatibility.md`. Dry run, then apply, then verify, then rollback or export. Never run this on production without a database backup. Map old ids to new ids, keep old URLs or add validated redirects, quarantine unknown desk or language. Never import `blank.sql.gz` into a live site. Never move test payment ids to live. Never run old and new route, billing or sitemap owners at the same time.

## Break-glass and lockout
Admin-only and audited in `bd_audit`. `change-shield` is not reused as a firewall.

**MFA.** Blank Desk > MFA turns on TOTP for administrator accounts. The admin enters the secret in an authenticator app, confirms with the current code, and keeps 5 single-use recovery codes. A logged-in admin without a fresh two-factor cookie is sent to `/account/mfa/` on every request. REST is blocked with 403 except application-password requests. An application password is the documented service path for scripts and CI: WordPress offers application passwords over HTTPS, or when `WP_ENVIRONMENT_TYPE` is `local`. On a plain-HTTP dev box without that setting the app-password call answers 401, and the code path is the one to use instead. The exemption is `bd_mfa_rest_exempt` (true for an application password); a filter on that name can allow or refuse another case. The secret and the recovery codes are held for one page view in a 5 minute transient, so they never appear in a URL.

**Break-glass.** If every admin is locked out, the server operator mints a one-time link with shell access:

```bash
docker compose -f docker-compose.staging.yml --profile cli run --rm cli \
  --allow-root eval 'echo bd_break_glass_mint(1);'   # 1 = the admin user id
```

The link signs the admin in once, within 15 minutes, then redirects to wp-admin. The token is stored only as a hash in user meta `bd_break_glass` and is deleted on use. Mint and use are audited in `bd_audit` as `breakglass:<uid>`.

**Lockout drill (run quarterly).**
1. Enable MFA on a test admin and confirm the `/account/mfa/` challenge appears after a password login.
2. Mint a break-glass link for that admin. Redeem it in an incognito window. Confirm you land in wp-admin and that `bd_audit` has `breakglass:<uid>` `used` = `ok`.
3. Redeem the same link again. Confirm it is refused (one-time).
4. Delete the test admin and its user meta (`bd_mfa`, `bd_break_glass`) and audit rows.

## Going to production (steps that remain)
1. WordPress keys: `wp-config.php` ships with the project, so it has no fixed keys. Set `WORDPRESS_*` values in the environment, or let `wordpress-plain/setup.sh` write `wp-content/bd-keys.php` (random, mode 644). Keep that file out of git. Without either, the keys are derived from the install path and database, which is weaker: the doctor line `WordPress salts per install` FAILs then. Change the default admin password (`deskadmin` / `local_test_only` in the dev scripts): the doctor line `no default admin password` WARNs on a local or development site, and FAILs on any other site while a dev default still works.
2. System cron, not WP-Cron: the one-line crontab from the Real cron section, plus `DISABLE_WP_CRON` in `wp-config.php`.
3. Real mail: `BD_SMTP_*` constants from a provider, SPF/DKIM/DMARC for the sender domain.
4. Real Stripe: test keys first, then live keys. Prices in `BD_STRIPE_PRICES` and periods in `BD_STRIPE_PERIODS` (or the Readers Stripe settings form). Webhook URL points at your domain. The Readers > Configuration block shows the state; keys live in wp-config.php, the environment, or the masked settings form, never on screen in plain text.
5. YouTube: create the OAuth client in Google Cloud, set `BD_YOUTUBE_CLIENT_ID` and `BD_YOUTUBE_CLIENT_SECRET`, then open the authorize URL on the Media > YouTube screen and approve.
6. Cowboy: create the service user with the `cowboy` membership role, set `BD_COWBOY_TOKEN` for it, and the `/cowboy` status route answers `ready`.
7. TLS and a server: the installer proves Docker. Production needs a reverse proxy with certificates and the external VPS.
8. Backups: run `scripts/restore-rehearsal.sh` before you go live and keep the dump off-box.

## Configured vs not (read the state, do not guess)
- The Readers screen Configuration block always says which it is: SMTP, Stripe, YouTube and Cowboy. A state is: `not_configured` (nothing set — safe refusals), `mock` (local validation only), or `ready`. Keys never appear on screen and never go in the repository.
- Test-mail safety: the "Send test to catcher" button runs only when the SMTP host is the local catcher (`mail`, `localhost`, `127.0.0.1` or `mailpit`), or `BD_MAIL_TEST` is defined. It cannot send to the internet.

## Stop rules
- No push, no production deploy, no real article, email, newsletter or payment without operator approval.
- No secret in code, docs or URLs.

## Media rights (BD-502)
Video embeds require explicit consent (VideoConsent::canEmbed). No embed runs without consent. Attachments are standard WP media. No rights changes beyond the consent gate.

## Measure before you scale

Take the numbers before you add a service. Inside a stack:

```
docker compose -f docker-compose.staging.yml run --rm cli wp eval-file /bd-scripts/<measure>.php --allow-root
```

A measure script counts `$wpdb->num_queries` and `microtime()` around one call:

- `bd_frontpage_html($edition,$language)` — home page render
- `bd_landing_html(['type'=>'edition-language','edition'=>'italy','language'=>'it'])` — desk page
- `get_posts(['post_type'=>'bd_story','s'=>'<word>','posts_per_page'=>20])` — story search
- `bd_job_health()` and `bd_cron_run(10)` — Health screen data and bulk jobs
- `bd_stats_totals($from,$to)` — view counts

Baseline on staging on 2026-12-14: home 27–32 ms and 1–9 queries, desk 1 query, search 3 queries 0.8 ms,
cron 10 jobs 9 queries 3.5 ms. Triggers and what to add are in `docs/architecture/10-security-ops.md`.

Query Monitor 4.2.0 runs on development and staging only (see `docs/query-monitor.md`); it is never
shipped. `tests/live-perf-db.php` checks its visibility, the search/front-page/bulk budgets and the
`status_id` indexes after QM-PERF (2026-12-15): desk search 48→10 queries, bulk preview 50 ids 154→7 queries.

## One command to check a whole desk (suite 0.1.0)

```bash
sh scripts/check-all.sh --wp /var/www/html                              # a VPS with wp-cli, no docker
sh scripts/check-all.sh --compose docker-compose.staging.yml            # this repo, staging stack
sh scripts/check-all.sh --compose docker-compose.staging.yml --both --install   # both stacks, plus a clean-room install
```

This is the installation-time check. One invocation covers: the package, the versions and the settings; the
plugin inventory, one line per plugin; the doctor, and with `--both` the doctor on the plain stack too; the
Hermes AI setup (14 commands, the `/ai/` route, the `hermes.service` identity, the health payload, a 401 to an
anonymous caller, and the model endpoint — none is configured, by design, because the commands run in-process;
set `BD_AI_ENDPOINT` to make the run fetch one and FAIL when it does not answer); the unit suite; every test file
that prints its own count (48 suites, 1,464 checks on staging and on the plain stack); the release zips with their checksums; and with `--install`
the clean-room install from `dist/` alone plus the packaged self-check (`SELFCHECK|pass=52 fail=0`).

One test needs a dev dependency that is not part of the package: `tests/live-action-scheduler.php`
asserts the real Action Scheduler bridge. The staging stack mounts it from `dev-plugins/action-scheduler`
(wp, cli, cron) and the plain stack has it in `wordpress-plain/wordpress/wp-content/plugins/action-scheduler`;
both setup scripts activate it when it is installed. Without it that suite fails (`0 passed, 1 failed`),
it does not skip.

The report ends with one line per area — `WORKING`, `FAILED` or `SKIPPED` with the reason — then `WHAT WORKS`,
then `CHECK OK` or `CHECK FAILED`:

```
PER-AREA SUMMARY
WORKING  package, versions and settings — plugins, suite version, schema, tables, desks, sections, lists, permalinks, cron, mail, retention
WORKING  plugin inventory — 24 blank-desk plugins, each listed above
WORKING  doctor (staging) — 78 PASS, 2 WARN, 0 FAIL
WORKING  suite smoke — 19 submenu checks, top menus, REST OPTIONS/GET under 500, no PHP notices
WORKING  doctor (plain) — 79 PASS, 2 WARN, 0 FAIL
WORKING  hermes ai setup — commands, route, service identity, health payload, anonymous refused, endpoint
WORKING  unit suite — tests/run.php
WORKING  live suites — 48 suites, 1464 passed, 0 failed
WORKING  zip build and checksums — 24 zips, 24 checksum OK, 24 declared
WORKING  clean-room install — installs dist/ into an empty stack, then runs the packaged self-check

passed 136, failed 0, skipped 0
```

Exit codes: `0` when every area is WORKING or SKIPPED; `1` when one area is FAILED (the report names it);
`2` when the options are wrong or no report can be written. A `SKIP` never causes exit 1.

Reports land in `reports/check-all-<UTC>.txt`, or at the path given with `--report`. The current proofs are
`reports/check-all-staging-docs-sync-2026-12-15.txt`, `reports/check-all-plain-docs-sync-2026-12-15.txt` and
`reports/check-all-plain-wp-2026-12-15.txt`. Paths inside a report are
relative, so a committed report does not show the folder of the machine that made it.

The report header names the tree it measured: `tree: <sha> on <branch>, N uncommitted file(s)`. Read that line
before you compare two reports. A run made while files were uncommitted is not a proof of the commit. The
report file itself is not counted, because every run rewrites it.

Two runs at the same time need their own stack and clean room: set `BD_COMPOSE_PROJECT`, `BD_ROOM` and the three
`BD_ROOM_*_PORT` values (see README "Where the reports land"). Without them, one run's clean-room teardown can
break the other.

A `--wp` run needs `docs/` at `/bd-docs` for the data-model drift suite (`tables-check.php`). Both compose `cli`
services mount it there; on a VPS copy or mount it, or that suite fails and the live-suite area goes FAILED.

A `--wp` run that joins another stack's container needs that stack's database settings in the environment
(`WORDPRESS_DB_HOST`, `WORDPRESS_DB_NAME`, `WORDPRESS_DB_USER`, `WORDPRESS_DB_PASSWORD`) and `BD_SITE_PROBE` for
the pretty-REST checks. On a real VPS the `wp-config.php` already holds them.

For one desk only, without the suites:

```bash
wp eval-file wp-content/plugins/blank-desk-core/install/selfcheck.php --allow-root
```

That file ships inside `blank-desk-core.zip`. Last line: `SELFCHECK|pass=N fail=M`.

The suite version moves with `sh scripts/version.sh --bump patch`; `sh scripts/version.sh --check` proves the
three copies agree; the upgrade steps are in `docs/upgrade-path.md`.
