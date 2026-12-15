# Backup and Restore Plan — SafeDesk

Status: built 2026-12-15. Proof below.
Date: 2026-12-15.

## Why a new plugin

The project already has two restore scripts:

- `scripts/restore-rehearsal.sh` — dumps the staging database and loads
  it into a second clean stack.
- `scripts/restore-package.sh` — restores from the release package and
  keeps paid reader state.

These scripts work, but they are scripts. They need a shell. They do not
run on a schedule. They do not pack media files. They do not show a
missing plugin list in the admin screen.

UpdraftPlus is an optional external tool for a full WordPress backup.
SafeDesk is the supplement for this project. It is small and it knows
Blank Desk facts. It does not need to copy UpdraftPlus.

## Name

- Plugin folder: `blank-desk-backup`
- Sale name: `Wordpress-Backup-Restore--SafeDesk`
- Product name: `Backup Restore`

The name is separate from every other plugin. One folder, one zip, one
product. It can be sold on its own. It must load on a plain WordPress
site without any sibling plugin.

## Build stages

### Stage 1 — Manifest and backup job

- One table `bd_backups`.
- One job type: full backup.
- Parts: database dump, media folder, plugin list, theme name, config
  list, manifest with checksums.
- State per job: queued, running, done, failed.
- Admin screen: list, back up now, delete.
- Live tests: admin can back up, checksum passes, subscriber refused,
  failed job is not `done`.

### Stage 2 — Schedule and retention

- Daily and weekly schedule from system cron.
- Keep last N, daily for N days, weekly for N weeks.
- Minimum free disk check before a job starts.
- Live tests: schedule runs one backup, retention deletes old backups.

### Stage 3 — Restore with missing plugin check

- Read the manifest before restore.
- List present, missing and extra plugins.
- Operator installs missing plugins by hand.
- Restore writes database and media, re-applies erasure records, flushes
  rewrites, runs the doctor.
- Live tests: restore brings back a user setting and an article,
  missing plugin is named, erased reader stays erased.

### Stage 4 — Safety and release

- Safety backup before every restore.
- Maintenance mode during restore.
- Typed confirmation before restore.
- Audit row per backup, restore and delete.
- Release zip, sale zip, checksums, runbook section.
- Full two-stack gate and clean-room install.

## Size estimate

- One plugin folder, about 12 PHP files.
- One live test file, about 15 checks.
- One admin screen.
- One doc file: this plan, plus `docs/architecture/17-backup-restore.md`.

## Rules for the build

- Read `.rules/backup.md` before work.
- One system of record: `bd_backups` in this plugin only.
- No second backup owner. `restore-rehearsal.sh` stays a script.
- Every write: capability `manage_options` plus nonce.
- No secrets in the zip manifest, the admin screen or the changelog.
- Append to `Mainchangelog-YYYY-MM-DD.txt` after every change.
- No push, no production, no live payment or email without approval.

## Decision needed from the operator

1. Off-site storage: not built. Copy zips by hand for now.
2. Encrypted backups: not built. Protect the folder and the server.
3. One-click restore: WP-CLI first. Admin restore in Stage 3.

## Proof (2026-12-15, plain stack 8199 and staging 8181)

- `tests/live-backup.php` on plain: 28 passed, 0 failed. Covers: table, schedule registration, subscriber denied on create/delete/settings, backup created with checksummed manifest (plugins, schema, tables, files), verify OK, missing plugin report, restore never installs, restore brings back option setting, media file, user setting and user, plugin list intact, retention.
- CLI: `wp bd-backup list` shows rows; `wp cron event list` shows `bd_backup_daily`.
- Sandbox: a 9.4 MB backup from plain (id 7) was copied into the staging stack and restored there. Staging then showed `bd_backup_probe=sandbox-probe-123`, user count and 20 active plugins from the plain backup, and the uploads folder returned. Missing plugin detection was shown with a ghost plugin in the live test.
- The live test restore runs in place; the sandbox restore above is the isolated-copy proof.

## Verification pass (2026-12-15)

- Erased reader: backup taken before erase, reader erased, restore run. Reader stayed `deleted+`, plan and prefs did not return. Fix: read the user row direct from the database on restore (the user cache held the pre-restore row), and re-insert the safety backup row after the database restore.
- Safety backup: restore with safety on wrote a `safety` row and a zip file before the restore.
- Cron: no WP-Cron event. `bd_backup_tick` on `bd_cron_tick` makes a backup when due. First full gate failed on this (doctor rule) and on the missing `bd_backups` table in the data model and self-check. All three fixed.
- Retention: old dummy rows past keep-days were deleted; real backups kept.
- Admin UI: page renders title, Back up now, schedule form, list and RESTORE confirm for an admin.
- CLI: `wp bd-backup create|list|verify|schedule` work. Verify uses the same checksum check as the admin screen.
- UpdraftPlus 1.24.10 installed and activated next to SafeDesk on plain: both active, SafeDesk backup OK, home page 200. UpdraftPlus then removed so the gate stays clean.
- Plugin report: present, missing and extra lists work. No plugin folder was created for the ghost plugin.
