# Release report — 2026-12-14
- Suite version: 0.1.0

## What exists and is tested
- 18 plugins, PHP 8.2+, no theme dependency. Prefix `bd_`, namespace `EclecticEdition\BlankDesk`, REST `blank-desk/v1`.
- Core: edition and section registries, one URL builder and resolver, `bd_story` type, article routing, redirects on route change, canonical conflict guard, audit schema.
- Editorial: desk memberships, role checks, workflow guard, approval bound to a revision hash, issues, stored bulk plan and execute, and the four desk screens (Editions, Queue, Issues, Bulk preview).
- Automation: scoped REST (search, story, revise, review, approve, publish, plan, execute, job, health, webhook, `/ai` alias list), persisted idempotency keys.
- SEO: one canonical, hreflang, NewsArticle schema, core sitemaps limited to stories, own news sitemap, paywall-safe excerpts.
- Readers: accounts, login, dashboard, cookie preferences (theme 1/2/3, language, edition), paid/free/expired access, paywall on HTML, excerpt, feed and REST, real SMTP mail, newsletter double opt-in, unsubscribe that keeps the account, consent rows, daily retention, privacy export and erase with verification, Readers/Newsletter/Retention screens.
- Billing: one `BillingAdapter` contract with two implementations. `BillingFake` for CI, `StripeBilling` for Stripe test mode. The Stripe webhook verifies the raw-body signature, applies entitlements through `bd_apply_entitlement()`, ignores duplicates and older events, and queues unlinked customers. No live Stripe account was used.
- Newsletter campaigns: queue from the Newsletter screen, send in batches by the cron runner, `List-Unsubscribe` one-click header on every mail, test send with `[TEST]`, bounces by endpoint or three strikes, suppressed addresses never mailed again. Verified to Mailpit over HTTP.
- Real cron: `bd_cron_run()` every minute from system cron or the compose `cron` service. Retention runs at most once a day from it; queued mail, webhook and other jobs are worked oldest first with attempts, timestamps and the last error recorded. No job depends on WP-Cron or page views. The Health screen and REST health show cron mode, last cron run, last retention run, last mail sent and per kind queue age and failures.
- Stripe reconciliation: a daily job lists events newer than a cursor and applies them; a manual backfill does one customer. Both use the Stripe API transport; a live key in test mode is refused. Tested with fixtures and a fake transport, no Stripe account.
- Install package: `scripts/install-package.sh` builds a clean WordPress from the 18 dist ZIPs alone — no repo checkout, no Docker Compose file, and no other script. The seed, `.htaccess` and doctor steps ship inside `blank-desk-core.zip` as `blank-desk-core/install/`. The seed gives the site administrator a `network_admin` seat on every edition, behind a guard that waits for the editions, so a fresh desk passes the desk access checks on its first load (not only after an admin page view). Each zip holds one top-level plugin folder, so it unpacks with `unzip -d wp-content/plugins`. By DEC-001 every zip leaves out `tests/` and `docs/`, so an installed release copy holds no test files; run suites from the repo copy or copy the test files beside the plugin. The script verifies every checksum (18/18 today, the count comes from `dist/checksums.txt`), checks that the package declares as many plugins as are unzipped, installs, activates every plugin of the package in order, sets `/%postname%/`, writes `.htaccess` and seeds from the installed core plugin, flushes rewrites, starts the site and a cron loop, waits for the site, then runs `scripts/doctor.php`: PHP version, plugins, tables, salts, default admin password, mail send to the catcher, cron queue probe, `bd_jobs` age, health route, pretty `/wp-json/` 200 and `/wp-json/blank-desk/v1/stories` 401 (not 404), and the Stripe webhook secret shape (`whsec_` prefix; `FAIL` on a wrong value, `INFO` when unset). Ran in a clean room that holds only `install-package.sh` and `dist/`, on a fresh WordPress core and an empty database: `INSTALL_OK`, `DOCTOR_OK`, random admin password printed and accepted at `wp-login.php` (dashboard 200). `/` 200, `/wp-json/` 200, `/wp-json/blank-desk/v1/stories` 401, `/?rest_route=/blank-desk/v1/stories` 401, `/account/` 200, 39 desks seeded (Global, 36-city local roster, Italy and Monaco). A wrong webhook secret gives `FAIL` + `DOCTOR_FAIL`; after removal, `INFO` + `DOCTOR_OK`. `sh install-package.sh --doctor NAME` repeats the check on a running desk.
- Release upgrade path: every plugin carries a `Version:` header, and `bd_versions_stamp()` records the set on the site in `bd_plugin_versions` plus a bounded `bd_upgrade_log`. `bd_migrate_run()` applies ordered, idempotent steps from `bd_migrate_steps()` when `bd_schema_version` is behind `BD_SCHEMA_TARGET`; it runs from `plugins_loaded` (shutdown), the cron runner, and the installer seed. The current step v2 fills a missing subscription status, normalises plan values, links a carried Stripe customer id into the map, and fills late options only when unset. `tests/live-upgrade.php` proves a paid reader's plan, status, customer and reader-since survive a v1→v2 run, along with newsletter, consent, job and audit rows, and that a second and a forced run change nothing: `26 passed, 0 failed` on both stacks. `scripts/restore-package.sh` builds a desk from the installer and `dist/` only, loads a dump of the staging desk into it, runs the migration, and checks paid readers (158), stories (96), editions and HTTP: `RESTORE_PACKAGE_OK` with `DOCTOR_OK`. Docs: `docs/upgrade-path.md`.
- Desk seeding: administrator desk memberships are seeded once per version on plugin load/activation (plus for new or promoted administrators), not on every request.
- Failed mail: the Readers admin screen lists failed reader mail with its reason; the Newsletter screen lists failed campaign sends per address (a bounded log), matching the reader-mail visibility.
- Failed mail screen detail: the lost-password page shows a `mail_failed` note when the send fails for an existing account.
- Media rights: stories carry a `bd_media_rights` field (owned, licensed, public_domain, none, plus a note). The Newsroom queue shows and sets it. A writer or a desk reviewer may set it; cross-desk writes are refused.
- MFA and break-glass: administrator accounts may turn on TOTP with single-use recovery codes. A logged-in admin without a fresh two-factor cookie is sent to `/account/mfa/` on every request; REST is blocked with 403 except application-password requests, which are the documented service path and need HTTPS or `WP_ENVIRONMENT_TYPE=local`. The secret is held in a transient, never in a URL. Proven over real HTTP on the plain stack: cookie REST 403 `bd_mfa_required`, challenge page 200, verify 302 with the cookie, then REST 200; an application password returns 200 with no MFA cookie. Break-glass is a one-time link minted with shell access, valid 15 minutes, audited in `bd_audit`. The runbook has the lockout drill.
- Job lookup: `GET /blank-desk/v1/jobs/{id}` returns a payload only to a site admin, the user who built the plan (`payload.actor`), a reviewer of the job's edition, or a reviewer of every story in a bulk plan. A reader mail, a webhook or a Stripe job is admin only; any other member gets 403 `bd_forbidden`. `live-cron.php` 25 passed on both stacks, and `live-acceptance.php` `bulk-job-recorded` still passes (63 checks).
- Audit: a failed login, a rate-limit hit and a REST 403 each write a `bd_audit` row. `bd_audit()` returns false on a failed insert, sets `bd_audit_last_error` and writes the error log; the Health screen shows a red "Audit write failed" notice until a write succeeds. Proven in `live-guard.php` (38 passed on both stacks) by renaming the audit table away and back.
- WordPress keys: `wp-config.php` no longer holds fixed keys. It reads the environment, then `wp-content/bd-keys.php` written by `wordpress-plain/setup.sh`, then a derived value. The plain stack ran with the random file (`AUTH_KEY` 64 characters, not hex). The doctor now checks this: `WordPress salts per install` FAILs on the derived fallback, and `no default admin password` WARNs on a local site and FAILs on any other site while an administrator uses a dev default. `scripts/doctor.php` also writes one audit probe row (`audit write ok`). Run on both stacks with `BD_SITE_PROBE=http://wp/`: every line PASS or INFO except `WARN no default admin password (change it for: deskadmin (local site: WARN))`, and both print `DOCTOR_OK` with exit 0. Forced derived run (site copy without `bd-keys.php`, read-only `wp-content`): `FAIL WordPress salts per install (derived fallback: ...)`, `DOCTOR_FAIL`, exit 1.
- Readers admin screen: a Stripe panel per reader (plan, status, customer, last event) plus the recent webhook outcomes (applied, replay, stale, unlinked, ignored, bad signature) from a bounded outcome log, so an operator can debug billing without the database.
- Docs drift: `plugins/blank-desk-core/tests/tables-check.php` fails when a `bd_` table named in `docs/architecture/03-data-model.md` is missing from the database, or a table exists that no doc lists (5 checks, both stacks).
- Checkout and Portal: `POST /billing/checkout {plan}` and `POST /billing/portal` for a logged-in reader. Prices in `BD_STRIPE_PRICES`, env or option. The reader's customer is created on first checkout. The dashboard shows Buy/Manage forms. A checkout never grants access. No live Stripe account and no Stripe CLI on this machine, so no live session was created.
- Ads, distribution, media: consent-aware campaign selection, share links, social and newsletter job queue with no live send, podcast RSS, video consent gate, YouTube upload job queue.
- Guard: audit writer and Health screen.
- Tooling: `docker-compose.staging.yml` with health checks, Mailpit and a `cli` profile; `scripts/setup-fresh.sh`, `scripts/restore-rehearsal.sh`, `scripts/build-zips.sh`; `wordpress-plain/setup.sh`; the shipped install helpers `plugins/blank-desk-core/install/{doctor,seed,htaccess}.php`; `tests/run.php`, and the root live suites `tests/live-activity.php`, `tests/live-frontpage.php`, `tests/live-perf.php`, `tests/live-wall.php` (the acceptance suite lives in the core plugin only). Dev calls to `tests/seed.php` and `tests/htaccess.php` still work: both are one-line wrappers around the shipped install helpers, so there is one copy of that logic.

### Measured run of this state, both installs

`bash scripts/check-all.sh` on staging and on the plain stack, from the same tree content
(plugin set hash `b633f9e519a3d2dc98596d69dadfa513d7a147e536a65e2708ffd403bff5f487`, unchanged during
each run): exit 0, `PASS  suite totals — 39 suites, 1027 passed, 0 failed` on staging and `39 suites, 1028 passed, 0 failed` on the plain stack
per-suite names and counts, `plugin count — 18 reported, 18 declared`, `zips and checksums — 18 zips,
18 OK`, `blank-desk-core/tables-check.php — 5 passed, 0 failed`. Reports:
`reports/check-all-staging-v0.1.0.txt` and `reports/check-all-plain-v0.1.0.txt`.

### Earlier per-area numbers (history, superseded by the run above)
| Check | Staging 8181 | Plain 8199 |
|---|---|---|
| Pure (`tests/run.php`) | 63 passed, 0 failed | — |
| Core acceptance | 63 passed | 63 passed |
| Reader logic | 41 passed | 41 passed |
| Reader HTTP flow | 17 passed | 17 passed |
| Reader mail flow (Mailpit inbox) | 22 passed | 22 passed |
| Stripe adapter logic | 22 passed | 22 passed |
| Stripe webhook over HTTP | 12 passed | 12 passed |
| Real cron runner | 20 passed | 20 passed |
| Campaign sender logic | 17 passed | 17 passed |
| Stripe reconciliation and backfill | 19 passed | 19 passed |
| Checkout and Portal sessions | 15 passed | 15 passed |
| Campaign over HTTP (headers) | 12 checks | 12 checks |
| Desk admin services | 33 passed | 33 passed |
| Desk admin screens over HTTP | 28 passed | 28 passed |

Clean-state evidence earlier on this package: `setup-fresh.sh` printed `SEED_OK`, `editions=6 sections=9 stories=4 memberships=5`, `SETUP_OK`; the plain path printed `UNPACKED`, `COPIED`, `INSTALLED`, `WROTE wordpress/.htaccess`, `PLAIN_SETUP_OK`; HTTP 200 on `/`, `/Editions/`, every desk/language landing page, articles, `/wp-sitemap.xml`, `/feed/podcast/`, `/bd-news-sitemap.xml`; 301 for a lowercase route; 404 for an unknown language.
Backup and restore: 155,913 byte dump restored into a second clean stack, `VERIFY_OK` with `stories=5 published=4 memberships=5 jobs=5 audit=10 redirects=9 episodes=1 billing_rows=1 assets=0`. `billing_rows=1` means one user meta `bd_plan` row; there is no billing table.

## Present but not tested end to end
The code exists and local checks pass, but no external account was used:
- SMTP with a real provider. The dev catcher is tested; production needs the `BD_SMTP_*` constants and a sender.
- Webhook intake with a real provider signature. The HMAC check is tested locally with a local secret.
- A real Stripe test-mode account sending webhooks. Fixture events and local signatures are tested; no Stripe account was used.
- Entitlement changes from a live payment provider. The adapter is tested with fixtures and signed HTTP requests.

## Absent: no code exists
Do not describe these as untested features. They are not built:
- Payment provider session creation: no Stripe Checkout or Portal call, no refunds, no price lookup. The webhook adapter exists; the outbound API client does not. Live mode was never run.
- Social posting: no live send; social jobs are accepted by the cron runner only.
- YouTube OAuth upload: only a private job row (a mock processor validates and finishes jobs locally; live upload needs your OAuth credentials).
- Cowboy client or session: only a service role name, the `/ai` alias list and the readiness status route (the client itself is external).
- Rate limits: login, registration and newsletter are limited per IP (10/60s); lost password is limited at 20/60s. A limited registration creates no account.
- Anonymised readers stop being identified by their plain email everywhere: retention and the privacy eraser rename the email in the newsletter row and the consent record too.
- Mail transport: a small adapter. Newsletter confirmation and password reset jobs are queued; the cron worker sends them through the adapter (wp transport to the catcher in dev, fake transport with BD_MAIL_TRANSPORT=fake in tests). Failures land as failed jobs on the Failed mail screen.
- Ad slots block-boundary insertion and `ads.txt`.
- Saved stories: the `bd_saved` key is deleted on erase but nothing writes it.
- Edge rate limits.
- 36-desk production roster: manifest only.
- Production deployment, TLS and the external VPS.

## Fixed when the documented path did not work
- Plain WordPress had no setup script and no `.htaccess`, so every pretty URL returned 404. Added `wordpress-plain/setup.sh` and the `.htaccess` writer that now ships as `blank-desk-core/install/htaccess.php`.
- `docker compose up -d --wait` failed because `cli` started and exited. `cli` is now behind a profile.
- `wp` and `db` needed health checks for `--wait` to mean "serving". Added.
- Ports are `BD_WP_PORT` / `BD_DB_PORT`, so a second stack can run beside the first.
- `restore-rehearsal.sh` needed a source stack that might not exist. It now dumps the staging project and restores into its own project.
- Root `README.md` did not exist. Added.
- The four desk screens returned 404: submenus were registered before the Blank Desk menu, so page hook names did not match. Fixed at `admin_menu` priority 20.
- Reader mail was queue-only. Now SMTP with a dev catcher and production constants.

## Deferred
- Front-page editor and media screen.
- Issue archive and lock.
- Translated UI labels; the model separates codes, segments and labels.
- Media library attachments.

## Rollback (BD-305)
Each release states how to undo the change:
1. Keep the pre-release database dump (scripts/restore-rehearsal.sh produces /tmp/bd-backup.sql).
2. To roll back: stop the new stack, restore the dump into a clean stack, point it at its URL, run verify.php (must print VERIFY_OK), then run the doctor (must print DOCTOR_OK).
3. Revert the code change (git revert the release commit) and rebuild ZIPs (sh scripts/build-zips.sh) before re-deploying.
4. Never roll back by editing live data by hand. Use the dump + verify path.

## 2026-12-14 Global Desk release
- `blank-desk-presentations` 1.0.0 added as the 18th plugin and one of the 15 sellable plugins (PageDesk): `bd_presentations` (22nd table), structured front-page settings, admin screen and shared REST route.
- Core schema 5: Global desk + 36 local city desks + Italy/Monaco dev desks, `country`/`city`, directory, translations, local appearance meta `bd_local_desks`; Global story on local landing keeps its Global URL with no copy.
- Readers: saved articles (`bd_saved`, dashboard and `/saved` REST) and local-to-Global `mix` preference (balanced/local/global).
- SEO: social preview metadata (og + twitter) and paywall markup (`isAccessibleForFree`, `hasPart`, `bd-paywall`).
- Proofs: install-package two clean rooms (INSTALL_OK, DOCTOR_OK, 133 smoke checks each, 26 admin screens HTTP 200 each, selfcheck 42/0), check-all --both 39 suites 1027/0 staging and 1028/0 plain, dist 18 zips, sale 15 zips.
