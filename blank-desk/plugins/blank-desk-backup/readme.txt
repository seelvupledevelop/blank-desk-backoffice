=== blank-desk-backup ===
Contributors: eclecticedition
Requires at least: 6.5
Requires PHP: 8.2
Stable tag: 1.0.0
License: GPL-2.0-or-later

Full backup and restore for a Blank Desk WordPress site. Works alongside UpdraftPlus.

== Description ==
Backs up database, media, plugins, theme and config with a checksummed manifest. Manual and scheduled backups with retention. Restore lists missing plugins and never installs them. Restore always makes a safety backup first.

== Tests ==
wp eval-file wp-content/plugins/blank-desk-backup/tests/live-backup.php --allow-root
wp bd-backup create --allow-root
wp bd-backup list --allow-root
wp bd-backup verify <id> --allow-root
