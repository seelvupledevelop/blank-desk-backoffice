# Blank Desk Backoffice — Eclectic Edition

Theme-independent WordPress backend. One install, many desks. Application-level isolation, not multisite.

## Quick start
The full path, from a clean machine, is in the root `README.md`. Short version:
```bash
cd blank-desk-backoffice/blank-desk
docker compose -f docker-compose.staging.yml up -d --wait
docker compose -f docker-compose.staging.yml --profile cli run --rm --entrypoint sh cli /bd-scripts/setup-fresh.sh
# site: http://127.0.0.1:8181/
```

## Checks
```bash
docker run --rm -v "$PWD:/w" -w /w wordpress:cli-php8.3 php tests/run.php   # 73 pure
docker compose -f docker-compose.staging.yml --profile cli run --rm cli \
  --allow-root eval-file wp-content/plugins/blank-desk-core/tests/live-acceptance.php   # 78 live
bash plugins/blank-desk-readers/tests/http-flow.sh
bash plugins/blank-desk-readers/tests/mail-flow.sh   # Mailpit at http://127.0.0.1:8025
bash plugins/blank-desk-readers/tests/rate-flow.sh   # 12 rate limit checks (lost password, registration, newsletter; registration creates no account when limited)
docker compose -f docker-compose.staging.yml --profile cli run --rm cli \
  --allow-root eval-file wp-content/plugins/blank-desk-readers/tests/live-stripe.php   # 25 stripe
bash plugins/blank-desk-readers/tests/stripe-flow.sh   # 12 signed HTTP
docker compose -f docker-compose.staging.yml --profile cli run --rm cli \
  --allow-root eval-file wp-content/plugins/blank-desk-automation/tests/live-cron.php   # 29 real cron
docker compose -f docker-compose.staging.yml --profile cli run --rm cli \
docker compose -f docker-compose.staging.yml --profile cli run --rm cli \
  --allow-root eval-file wp-content/plugins/blank-desk-readers/tests/live-recon.php   # 19 reconciliation
docker compose -f docker-compose.staging.yml --profile cli run --rm cli \
  --allow-root eval-file wp-content/plugins/blank-desk-readers/tests/live-checkout.php   # 15 checkout/portal
docker compose -f docker-compose.staging.yml --profile cli run --rm cli \
  --allow-root eval-file wp-content/plugins/blank-desk-readers/tests/live-campaign.php   # 26 campaign
docker compose -f docker-compose.staging.yml --profile cli run --rm cli \
  --allow-root eval-file wp-content/plugins/blank-desk-guard/tests/live-guard.php         # 38 guard (MFA, break-glass)
docker compose -f docker-compose.staging.yml --profile cli run --rm cli \
  --allow-root eval-file wp-content/plugins/blank-desk-readers/tests/live-readers.php   # 92 readers
docker compose -f docker-compose.staging.yml --profile cli run --rm cli \
  --allow-root eval-file wp-content/plugins/blank-desk-editorial/tests/live-admin.php       # 53 desk (queue, issues, media rights, front page, import)
docker compose -f docker-compose.staging.yml --profile cli run --rm cli \
  --allow-root eval-file wp-content/plugins/blank-desk-ads/tests/live-ads.php              # 9 ad slots
docker compose -f docker-compose.staging.yml --profile cli run --rm -e BD_YOUTUBE_MOCK=1 cli \
  --allow-root eval-file wp-content/plugins/blank-desk-media/tests/live-media.php          # 6 YouTube mock
docker compose -f docker-compose.staging.yml --profile cli run --rm -e BD_COWBOY_MOCK=1 cli \
  --allow-root eval-file wp-content/plugins/blank-desk-automation/tests/live-cowboy.php    # 4 Cowboy readiness
docker compose -f docker-compose.staging.yml --profile cli run --rm cli \
  --allow-root eval-file wp-content/plugins/blank-desk-core/tests/tables-check.php   # 5 docs/table drift checks

# One-command clean install from the dist ZIPs (site on 8481), then the doctor
sh scripts/install-package.sh
sh scripts/restore-rehearsal.sh   # dump + restore into a second clean stack + verify
sh scripts/build-zips.sh && (cd dist && sha256sum -c checksums.txt)
```

## Special commands

These are the commands to use at installation, at an upgrade, and for a health proof. Each prints what works and
what does not, line by line, and ends with one exit code.

```bash
# The installation-time check, on a VPS with wp-cli (no docker needed):
sh scripts/check-all.sh --wp /var/www/html

# The same check in this repo, on the staging stack, plus the plain stack and a clean-room install:
sh scripts/check-all.sh --compose docker-compose.staging.yml --both --install

# One desk only, without the suites (this file ships inside blank-desk-core.zip):
wp eval-file wp-content/plugins/blank-desk-core/install/selfcheck.php --allow-root

# Suite version 0.1.0: show it, prove the three copies agree, or move it:
sh scripts/version.sh
sh scripts/version.sh --check
sh scripts/version.sh --bump patch      # 0.1.0 -> 0.1.1

# Release zips and the clean install by hand:
sh scripts/build-zips.sh && (cd dist && sha256sum -c checksums.txt)
sh scripts/install-package.sh
sh scripts/install-package.sh --selfcheck <name>   # self-check on a running clean-room desk

# CI/CD: the one local CI/CD environment (rule .rules/ci-cd.md); GitHub Actions runs this same script.
# A fresh checkout needs no extra token or submodule: the script downloads the gitignored dev plugins
# (Action Scheduler 4.2.0, Query Monitor 4.2.0) and the WordPress core tarballs it needs.
bash scripts/ci-local.sh              # clean stacks, check-all --both --install, teardown, one exit code
bash scripts/ci-local.sh --dry-run    # print the steps and start nothing
bash scripts/ci-test.sh               # the CI/CD file checks
```

### What the one command checks

| Area | What is proved |
|---|---|
| package, versions and settings | 24 plugins declared and on disk, suite version 0.1.0 stamped on each, schema 7 of 7, the 32 `bd_*` tables the self-check names, 39 desks (Global + 36-city local roster + Italy and Monaco dev desks), 9 sections, the 3 newsletter lists, permalinks, cron mode, mail transport, log retention |
| plugin inventory | one line per `blank-desk-*` plugin, active or not, with its version; the count must equal `suite.json` |
| doctor (both stacks) | the full doctor on the stack under test, and with `--both` on the plain stack too |
| Hermes AI setup | the 14 commands, the `/ai/` route, the `hermes.service` identity, the health payload, a 401 to an anonymous caller, and the model endpoint: none is configured, by design, because the commands run in-process (`BD_AI_ENDPOINT` makes the run fetch an endpoint and FAIL if it does not answer) |
| unit suite | `tests/run.php`, 73 checks |
| live suites | every `plugins/*/tests/*.php` and `tests/*.php` that prints its own count, found by discovery: 48 suites, 1464 checks on staging and on the plain stack. The old root copy `tests/live-acceptance.php` was deleted, so the acceptance checks are counted once, from the core plugin |
| zip build and checksums | 24 zips, 24 checksums OK, 24 declared |
| clean-room install | `dist/` alone into an empty stack, `INSTALL_OK`, then the packaged self-check `SELFCHECK|pass=52 fail=0` |

A stage that cannot run prints `SKIP` with the reason. It never prints a false `PASS`.

One test suite, `blank-desk-core/tests/tables-check.php`, compares the data model doc with the live database. It
reads the doc from `/bd-docs`. Both compose `cli` services mount the docs there. A `--wp` run on a VPS must mount
or copy `docs/` to `/bd-docs` too, or that one suite fails and the live-suite area goes FAILED. That is the honest
answer: the run cannot prove the doc matches the database without the doc.

The `--wp` run against the plain stack on 2026-12-15 ended like this (exit code 0):

```
PER-AREA SUMMARY
WORKING  package, versions and settings — plugins, suite version, schema, tables, desks, sections, lists, permalinks, cron, mail, retention
WORKING  plugin inventory — 24 blank-desk plugins, each listed above
WORKING  doctor (wp) — 79 PASS, 2 WARN, 0 FAIL
WORKING  suite smoke — 19 submenu checks, top menus, REST OPTIONS/GET under 500, no PHP notices
WORKING  hermes ai setup — commands, route, service identity, health payload, anonymous refused, endpoint
WORKING  unit suite — tests/run.php
WORKING  live suites — 48 suites, 1464 passed, 0 failed
WORKING  zip build and checksums — 24 zips, 24 checksum OK, 24 declared
SKIPPED  clean-room install — installs dist/ into an empty stack, then runs the packaged self-check

passed 133, failed 0, skipped 1
```

The one skip is the clean-room install: it needs docker, and a wp-cli VPS does not run it.

### What the report looks like

The real end of the staging run on 2026-12-15 (`--both --install`, exit code 0):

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

Above that block the report lists every check on its own line, the doctor warnings, and the whole installer log.
The current proofs are `reports/check-all-staging-docs-sync-2026-12-15.txt` (staging, both stacks and the
clean-room install), `reports/check-all-plain-docs-sync-2026-12-15.txt` (plain, both stacks and the clean-room
install) and `reports/check-all-plain-wp-2026-12-15.txt` (the `--wp` run on the plain stack).

The header of every report names the tree it measured: `tree: <sha> on <branch>, N uncommitted file(s)`. A run
with uncommitted files says so, so a report can never be read as a proof of a commit it did not measure. The
report's own file is not counted, since every run rewrites it. On a package with no git checkout the line reads
`tree: no git checkout beside this script`; with a `.git` folder but no git binary the sha is read from
`.git/HEAD` and the uncommitted count is left out.

### The exit code

- `0` — every area WORKING or SKIPPED, nothing FAILED.
- `1` — at least one area FAILED; the report names it and the run says `CHECK FAILED`.
- `2` — bad options, or no report file could be written.

Proof that a failure really comes out red: one zip in `dist/` was corrupted for one run, and the same command
printed this and exited 1:

```
PER-AREA SUMMARY
WORKING  package, versions and settings — plugins, suite version, schema, tables, desks, sections, lists, permalinks, cron, mail, retention
WORKING  plugin inventory — 24 blank-desk plugins, each listed above
WORKING  doctor (staging) — 56 PASS, 2 WARN, 0 FAIL
WORKING  hermes ai setup — commands, route, service identity, health payload, anonymous refused, endpoint
WORKING  unit suite — tests/run.php
SKIPPED  live suites — 0 suites, 0 passed, 0 failed
FAILED   zip build and checksums — 24 zips, 22 checksum OK, 24 declared
SKIPPED  clean-room install — INSTALL_OK from dist/ plus the packaged self-check

passed 47, failed 1, skipped 2
```

The zip was rebuilt, `sha256sum -c` showed 24 of 24 again, and the next run was green.

A broken Hermes AI setting fails the same way. With a model endpoint that does not answer, the run prints this and
exits 1:

```
FAIL  hermes ai endpoint — FAIL cURL error 7: Failed to connect to 127.0.0.1:9 after 0 ms: Could not connect to server — http://127.0.0.1:9/v1/chat
FAILED   hermes ai setup — commands, route, service identity, health payload, anonymous refused, endpoint
```

Remove `BD_AI_ENDPOINT` and the same area reads WORKING again, because no external model is configured.

### Where the reports land

- `reports/check-all-<UTC>.txt` by default, with every stage, its PASS/FAIL/SKIP lines and the full installer log.
- `--report FILE` writes to a path you choose.
- Paths in a report are relative (`plugins`, `reports/...`, `./scripts/../dist`), so a committed report does not
  show the folder of the machine that made it. In `--wp` mode, paths inside the desk are relative to the
  WordPress root.
- When the user that runs `wp-cli` cannot write the report path, the run says so in a `WARN` line and writes to
  `/tmp` instead of failing silently.

When two checks share one machine, give each its own stack and its own clean room, so one run cannot pull the
containers out from under the other:

```bash
BD_COMPOSE_PROJECT=bdverify BD_WP_PORT=8282 BD_DB_PORT=3601 BD_MAIL_UI_PORT=8081 \
BD_ROOM=bdcheck-one BD_ROOM_HTTP_PORT=8592 BD_ROOM_DB_PORT=3691 BD_ROOM_MAIL_PORT=8631 \
sh scripts/check-all.sh --compose docker-compose.staging.yml --both --install
```

`BD_COMPOSE_PROJECT` names the compose project to use. `BD_ROOM` names the clean room. The three `BD_ROOM_*_PORT`
values keep the clean room off the ports of the stack under test. `BD_PLAIN_DIR` names the plain stack folder for
`--both` when it is not beside this repo; `scripts/ci-local.sh` uses it for its private plain stack.

### Version 0.1, and the next version

This is the **v0.1 baseline**: `VERSION`, `suite.json` and `BD_SUITE_VERSION` all say `0.1.0`, and
`sh scripts/version.sh --check` prints `VERSION_OK 0.1.0`. The number covers the whole package of 24 plugins, not
one plugin. To make the next version: `sh scripts/version.sh --bump patch` (0.1.0 to 0.1.1) or
`--set X.Y.Z`, then rebuild with `sh scripts/build-zips.sh` and run the one command again. The steps a desk takes
to upgrade are in `docs/upgrade-path.md`.

## Package
- Plugins in `plugins/`: core, editorial, automation, seo, readers, ads, distribution, media, guard, compat, activity, users, newsletter, mail, consent, statdesk, scheduler, presentations, backup, market, wire, series, blocks, newsdesk.
- Docs in `docs/`: architecture 00–20, route contract, permission matrix, operator runbook, upgrade path, release report.
- Scripts in `scripts/`: `install-package.sh`, `doctor.php`, `htaccess.php`, `seed.php`, `setup-fresh.sh`, `restore-rehearsal.sh`, `restore-package.sh`, `build-zips.sh`. `doctor.php`, `seed.php` and `htaccess.php` are one-line wrappers; the real files ship in `plugins/blank-desk-core/install/` so the ZIPs carry everything the install needs.
- Tests: `tests/run.php` (pure), plus the five root live suites `tests/live-activity.php`, `tests/live-frontpage.php`, `tests/live-perf-db.php` (Query Monitor + search/homepage/bulk query budgets), `tests/live-perf.php` and `tests/live-wall.php`. Query Monitor 4.2.0 is dev/staging only (`docs/query-monitor.md`) and `scripts/check-all.sh` fails if it leaks into `suite.json`, `plugins/` or `dist/`. The acceptance suite lives in the core plugin only (`plugins/blank-desk-core/tests/live-acceptance.php`, 78 checks); a root copy was deleted because it repeated 63 of those checks. `tests/verify.php` is a read-only report. `tests/seed.php` and `tests/htaccess.php` are one-line wrappers around the shipped `blank-desk-core/install/` helpers.
- Release zips: `sh scripts/build-zips.sh`, then `cd dist && sha256sum -c checksums.txt`. Copy `dist/` and `scripts/install-package.sh` anywhere: that pair installs a desk by itself. Each zip holds one top-level plugin folder, so `unzip dist/blank-desk-core.zip -d wp-content/plugins` is all a site needs. No zip carries a `tests/` or `docs/` path.

Ports: staging `127.0.0.1:8181`, database `127.0.0.1:3307`. Override with `BD_WP_PORT` and `BD_DB_PORT`.

Prefix `bd_`, namespace `EclecticEdition\BlankDesk`, REST namespace `blank-desk/v1`.

Legacy audit: `../manifest.txt`, `../change-*/`, 144 PHP files, 12 modules. Adapter is `blank-desk-compat`; the 36-city roster is now seeded in `blank-desk-core` with `country`/`city` metadata; each local desk allows its own language plus English (multi-language desks keep their full language sets).
