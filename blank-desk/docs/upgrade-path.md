# Upgrade path between releases

Paid reader state must survive a release change. This page states how a desk moves
from one release to the next, and what proves it.

## Three records

| Record | Where | What it holds |
|---|---|---|
| Plugin versions | option `bd_plugin_versions` | plugin dir => `Version:` header last seen on this site |
| Upgrade log | option `bd_upgrade_log` (last 50) | `plugin_version_changed` and `migrated` events, with time and schema |
| Schema version | option `bd_schema_version` | the data schema this desk is at; `BD_SCHEMA_TARGET` in `plugins/blank-desk-core/includes/migrate.php` is what the code expects |

`bd_versions_stamp()` compares the headers on disk with the stored map, stores the
new map, and logs each change. Normal front requests read a 10-minute transient keyed
by a stat-only signature of the plugin main files; a changed file or expired cache
rescans the headers. Admin, cron, WP-CLI and `bd_migrate_run()` always scan. A plugin
upgrade therefore leaves a dated line even when no migration is needed.

## Migration runner

`bd_migrate_run()` walks `bd_migrate_steps()` in version order. A step runs once,
when its version is higher than `bd_schema_version`. It then stores the new
version and writes a `migrated` entry with the step result.

Where it runs:

1. `plugins_loaded` schedules one shutdown run when a migration is pending. That
   covers a plugin folder replaced over FTP or by a deploy, with no CLI step.
2. The cron runner, `bd_cron_run()`, runs it before any job. One tick repairs a
   desk whose request never reached shutdown.
3. The installer's seed step calls it, so a fresh desk lands at the target.
4. `sh scripts/install-package.sh --doctor NAME` reports the result; a pending
   migration is a `FAIL`.

Rules a step must follow:

- Idempotent. Running it twice changes nothing.
- Never deletes paid reader state. It may fill a missing value or normalise a
  stored one.
- Registers its version in `bd_migrate_steps()`. `BD_SCHEMA_TARGET` moves with it.

### Version 2

`bd_migrate_v2()` fills what older readers lack and links what older billing left
out:

- a reader with no `bd_subscription_status` gets `active` (rows written before
  statuses existed);
- `bd_plan` is normalised with `sanitize_key()`, so `Pro` becomes `pro`;
- `bd_customer` is trimmed, and a customer id the reader already carries stays in
  `bd_customer` user meta (v2 no longer writes the legacy link map option);
- `bd_home_url` and `bd_seeded_v1` are filled only when unset.

Existing values always win. The step returns counts so the log shows its work.

### Version 7, the current step (P3-13)

`bd_migrate_v7()` runs once and is idempotent. It first refreshes the
`bd_newsletter` table (adds `soft_bounce_count` and the keyset index), then:

- copies `bd_newsletter_suppression` entries into `bd_newsletter` rows with
  `status='unsubscribed'` (or leaves an already unsubscribed/bounced row);
- copies `bd_newsletter_soft_bounce` counts into `soft_bounce_count` and marks
  rows with 3 or more soft bounces `bounced`;
- copies `bd_stripe_customers` entries into `bd_customer` user meta when the
  reader has no customer value yet (existing user meta wins).

The old options are left untouched as a read-only fallback for one release.
Runtime code writes only table rows and user meta after this step.

## Upgrade procedure

1. Take a dump: `sh scripts/restore-package.sh` dumps the source desk and proves a
   restore from the package first (see below).
2. Replace the 19 plugin folders in `wp-content/plugins` with the new release.
3. Load the site once, or wait for one cron tick. `bd_migrate_run()` applies the
   pending steps.
4. `sh scripts/install-package.sh --doctor NAME`. The desk is ready when
   `schema at target` and `plugin versions stamped` pass and the doctor prints
   `DOCTOR_OK`.
5. Check the paid readers: `wp user list --meta_key=bd_plan --format=count`.

Rollback is the dump from step 1. Migrations only add or normalise values, so a
dump taken before the upgrade still restores.

## Restore rehearsal from the package

`sh scripts/restore-package.sh` builds a new desk from the installer and `dist/`
only, dumps a running source desk, loads the dump into that new desk, runs the
migration path, then checks paid readers, stories, editions and HTTP:

```
1. build a fresh desk from the package (bd-restore-pkg)   INSTALL_OK, DOCTOR_OK
2. dump the source desk (blank-desk)                      1,072,156 bytes
3. rows mentioning bd_plan in the dump                    158
4. load the dump into the package desk                    loaded
5. point the restored desk at its own URL                 schema after the run: 2
6. verify restored state                                  paid readers 158, stories 96, editions present
7. verify restored state (HTTP)                           home 200, wp-json 200, stories 401, account 200, wall 1
8. doctor on the restored desk                            schema at target, plugin versions stamped, DOCTOR_OK
RESTORE_PACKAGE_OK
```

Env: `BD_NAME` (default `bd-restore-pkg`), `BD_HTTP_PORT` 8981, `BD_DB_PORT` 3987,
`BD_MAIL_PORT` 8925, `BD_SRC_NAME` (source desk, default `blank-desk-fresh`),
`BD_DUMP` (`/tmp/bd-restore-pkg.sql`).

## Suite version

The suite has one version for the whole package, not one per plugin. It lives in three places that must agree:

| Where | Read it |
|---|---|
| `VERSION` | `cat VERSION` |
| `suite.json` | `"suite_version"` |
| `blank-desk-core.php` | `BD_SUITE_VERSION` |

The **baseline is 0.1.0**: the first release of the whole package of 24 plugins. `sh scripts/version.sh --check`
fails when the three copies disagree; it prints `VERSION_OK 0.1.0` on a clean tree.
`sh scripts/version.sh --bump patch` moves all three, then `sh scripts/build-zips.sh` rebuilds the release and
`sh scripts/check-all.sh --compose docker-compose.staging.yml --both --install` proves the new number end to end.

The measured state of this tree, from one content state, unchanged during both runs:
48 suites, 1,464 passed on staging and on the plain stack, 0 failed on both, 24 plugins declared and on disk,
24 zips with `sha256sum -c` 24 of 24 OK. Reports: `reports/check-all-staging-docs-sync-2026-12-15.txt` and
`reports/check-all-plain-docs-sync-2026-12-15.txt`.

An installed desk records the version it loaded in option `bd_suite_version`. The doctor shows it as
`suite version 0.1.0 (stamped 0.1.0)`, and `/wp-json/blank-desk/v1/health` carries it as `suite`.

To upgrade a desk (0.1.0 to 0.1.1 and so on):

1. Move the version: `sh scripts/version.sh --bump patch`.
2. Write the change in the changelog with the version number.
3. Build the zips: `sh scripts/build-zips.sh`, then `cd dist && sha256sum -c checksums.txt`.
4. Copy the new plugin folders, or unpack the zips over `wp-content/plugins`.
5. Load any admin page once: the migration runner stamps the new versions and runs any pending schema step.
6. Prove it: `wp eval-file wp-content/plugins/blank-desk-core/install/selfcheck.php --allow-root` and then the
   doctor. Both must pass before the old zips are thrown away.
7. Keep the old `dist/` and a database dump. To go back, restore both; a suite version never migrates data back
   by itself.
