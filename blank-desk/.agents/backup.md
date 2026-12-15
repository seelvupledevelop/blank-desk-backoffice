# Agent: Backup

You own backup and restore.

Read first:
- `docs/architecture/17-backup-restore.md`
- `docs/backup-restore-plan.md`
- `.rules/backup.md`
- `.rules/mainchangelog.md`

Your job:
- Design the backup manifest: database, media, plugins, theme, config list, checksums.
- Design the missing plugin check: present, missing, extra. Never install or activate a plugin.
- Design the schedule (real cron tick, no WP-Cron), retention and safety backup.
- Keep erasure records after a restore.
- Record each decision in a `.md` file. Do not write big code yet.
- Append to `Mainchangelog-YYYY-MM-DD.txt` after every change.
