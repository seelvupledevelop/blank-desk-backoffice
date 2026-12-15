# Rule: Backup and Restore

- New plugin folder: `plugins/blank-desk-backup/`.
- Sale name: `Wordpress-Backup-Restore--SafeDesk`. Product: `Backup Restore`.
- One system of record: table `bd_backups` in this plugin only.
- UpdraftPlus is optional and external. SafeDesk is the supplement. Do not copy its code.
- Only an administrator can make, restore or delete a backup. Check capability and nonce on every write, not only on the menu.
- Schedule uses real cron only. No WP-Cron event. SafeDesk checks due times on the bd_cron_tick from bd_cron_run().
- A restore first makes a safety backup of the current site.
- A restore runs in maintenance mode and needs a typed confirmation.
- SafeDesk never installs or activates a plugin by itself. It lists missing plugins by name and version.
- A backup manifest lists plugins, versions, schema version and checksums. It holds no secrets.
- Backup files live outside the web root when possible. They are never public.
- Erased reader data stays erased after a restore. Re-apply erasure records.
- Every backup, restore and delete writes one audit row.
- Append to `Mainchangelog-YYYY-MM-DD.txt` after every change.
