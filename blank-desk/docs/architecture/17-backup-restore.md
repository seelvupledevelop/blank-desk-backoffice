# 17 Backup and Restore — SafeDesk

Status: built 2026-12-15. Plugin `blank-desk-backup` (SafeDesk) is live. See `docs/backup-restore-plan.md` for proof.

## 1. Name and place

New separate plugin:

- Folder: `plugins/blank-desk-backup/`
- Bootstrap: `blank-desk-backup.php`
- Sale name: `Wordpress-Backup-Restore--SafeDesk`
- Product name: `Backup Restore`
- Text domain: `wordpress-backup-restore--safedesk`
- Prefix: `bd_backup_`
- Table: one table, `bd_backups`. No other new table.
- Owner: this plugin only. No other plugin writes backups.

UpdraftPlus stays optional. SafeDesk does not replace it. SafeDesk is the
supplement for this project. It knows Blank Desk facts: editions, desks,
reader meta, `bd_*` tables, plugin versions and the schema version.

## 2. Goal

Make a full backup of a WordPress site by hand and on a schedule. Restore
the backup on the same site or on a new WordPress site. The restore must
bring back more than articles.

A full backup has five parts:

1. Database: posts, users, user meta, options, all `bd_*` tables.
2. Media: `wp-content/uploads/`.
3. Plugins: active plugin folders and their settings.
4. Themes: active theme folder, if present.
5. Config: `wp-config.php` without secrets in the file, `.htaccess`,
   `bd-keys.php` when present, and a manifest.

The manifest is a small JSON file in the backup. It lists WordPress
version, PHP version, MariaDB version, site URL, active plugins with
versions, active theme, schema version, table count, file count, byte
count and SHA-256 checksums.

## 3. What it can restore

Restore can bring back:

- Articles, pages, revisions and media files.
- Users, roles, reader registration data and reader settings.
- Plugin settings for every active plugin.
- User settings and cookie preferences.
- Editions, languages, sections, front-page plans and desk memberships.
- Newsletter lists, consent rows and job queue rows.
- Audit rows and health state.
- Ads, podcast episodes and presentation settings.

Restore never brings back secrets. It does not restore passwords from
`wp-config.php`. It does not restore API keys from options that are
marked secret. It writes a warning when a secret was skipped.

## 4. Missing plugin handling

A backup can move to another WordPress site. That site may not have all
plugins from the first site.

Before restore, SafeDesk reads the manifest. It compares the plugin list
in the backup with the plugins on the new site. It then shows three lists:

1. Present: the plugin is on the new site. Restore its settings.
2. Missing: the plugin is not on the new site. Restore shows the name
   and version from the backup. The operator can install the plugin
   first, or skip it.
3. Extra: the new site has a plugin that the backup does not have.
   Restore leaves it alone.

SafeDesk never installs a plugin by itself. SafeDesk never activates a
plugin by itself. The operator installs and activates first. Then restore
runs again and writes the settings.

Each plugin folder in the backup is kept as a zip. Restore does not unzip
a plugin folder into `wp-content/plugins/` by itself. The operator can
unzip it by hand if the plugin file is missing. This keeps SafeDesk from
running unknown code.

## 5. Backup job

One backup job runs in steps. Each step writes its state to `bd_backups`:

1. `queued`
2. `running`
3. `db` — dump the database
4. `files` — pack media, plugins and theme
5. `manifest` — write the manifest and checksums
6. `verify` — read the zip and check every checksum
7. `done` or `failed`

A failed job keeps the error text. It never shows a secret. It never
marks a bad backup as `done`.

The job runs from real cron or WP-CLI. It does not run inside a page
request for a large site. The admin screen can start one job by hand.

Long jobs use the existing job system when present. If the job system is
not present, SafeDesk runs the job in small steps with a lock. One lock
option, one job at a time.

## 6. Schedule

The operator sets:

- On or off.
- Daily, weekly or both.
- Time of day.
- Keep last N backups.
- Keep daily backups for N days.
- Keep weekly backups for N weeks.
- Minimum free disk space before a job starts.

The schedule uses system cron. It does not use WP-Cron for the dump.
WP-Cron can miss a run when no one visits the site. SafeDesk hooks bd_cron_tick, fired by bd_cron_run() every minute. It registers no WP-Cron event. Doctor and check-all require no bd_ WP-Cron event.

## 7. Storage

Backup files live outside the web root when possible. Default path:

`wp-content/bd-backups/`

The folder has an `index.html` and a `.htaccess` file that blocks web
access. Each backup is one zip file:

`bd-backup-YYYYMMDD-HHMMSS.zip`

The zip has a checksum file next to it:

`bd-backup-YYYYMMDD-HHMMSS.zip.sha256`

Off-site copy is a later step. It is not built in this plan. The runbook
must say where the operator copies the zip.

## 8. Safety rules

- Only an administrator can make, restore or delete a backup.
- Every write checks capability and nonce.
- A restore asks for a typed confirmation. The operator types the site
  name or the backup date.
- A restore first makes a safety backup of the current site. The safety
  backup is kept when the restore fails.
- A restore runs in maintenance mode. Public pages show a maintenance
  message during restore.
- A restore never runs on a live payment site without a fresh manual
  backup.
- Erased reader data stays erased. After a restore, SafeDesk re-applies
  the deletion records in `bd_consent` and the privacy erasure list. A
  restore must not bring back a reader who asked for erasure.

## 9. Privacy

Backups hold personal data. Users, emails and reader meta are in the
database part.

- Backup files are never public.
- Backup files are never stored in a public folder.
- The admin screen never shows a download link to a non-admin.
- Retention deletes old backups. The operator sets the retention limit.
- The runbook says how to delete a backup and how to prove deletion.

## 10. Admin screen

One screen: Blank Desk, then Backup.

The screen shows:

- Schedule on or off, with the schedule form.
- Back up now button.
- List of backups: date, size, state, what is in it, checksum OK or bad.
- Restore button per backup.
- Delete button per backup.
- Missing plugin list before restore.
- Last job error.

The screen does not show file paths with secrets. It does not show
database passwords.

## 11. Restore steps

1. Operator picks a backup.
2. SafeDesk checks the zip and every checksum.
3. SafeDesk lists present, missing and extra plugins.
4. Operator installs missing plugins, or skips them.
5. Operator types the confirmation text.
6. SafeDesk makes a safety backup of the current site.
7. SafeDesk turns on maintenance mode.
8. SafeDesk restores the database.
9. SafeDesk restores media files.
10. SafeDesk restores plugin settings from the database part.
11. SafeDesk re-applies erasure records.
12. SafeDesk flushes rewrites and runs the doctor.
13. SafeDesk turns off maintenance mode and writes an audit row.

## 12. Tests to build

Live tests in `plugins/blank-desk-backup/tests/live-backup.php`:

1. An admin can make a backup. The zip exists. The manifest is valid.
2. The checksum check passes for a good zip.
3. The checksum check fails for a changed zip.
4. A subscriber is refused on every write, not only on the menu.
5. A backup holds user meta and plugin settings, not only articles.
6. Restore brings back a deleted user setting.
7. Restore brings back a deleted article and its media file.
8. Restore lists a missing plugin by name and version.
9. Restore does not install or activate a plugin by itself.
10. Restore does not bring back an erased reader.
11. A failed job is `failed`, not `done`.
12. Retention deletes backups past the limit.
13. The schedule runs one backup and then keeps the limit.

## 13. Open items, not built

- Off-site storage (S3, SFTP, cloud drive).
- Encrypted backups with a password.
- Incremental backups.
- One-click restore from the admin screen without WP-CLI.
- Automatic install of missing plugins.

These items need an operator decision. They are not in the first build.
