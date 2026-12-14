=== blank-desk-activity ===
Contributors: eclecticedition
Requires at least: 6.5
Requires PHP: 8.2
Stable tag: 1.0.0
License: GPL-2.0-or-later

One activity log for what people click and do.

== Description ==
Records story saves, trash, media adds and front page saves in bd_activity. Uses bd_activity_record(); the old bd_activity_log() and bd_activity_recent() still work. Does not write the audit trail and does not record login events (blank-desk-users owns those).

== Tests ==
wp eval-file wp-content/plugins/blank-desk-activity/tests/live-activity-plugin.php --allow-root
