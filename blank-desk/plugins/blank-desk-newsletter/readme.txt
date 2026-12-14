=== blank-desk-newsletter ===
Contributors: eclecticedition
Requires at least: 6.5
Requires PHP: 8.2
Stable tag: 1.0.0
License: GPL-2.0-or-later

Three lists, one editor, campaign facts and Morning mail.

== Description ==
Lists rome-it, rome-en and global. Subscriber rows and consent stay in blank-desk-readers, so one person is one row. Campaign drafts in bd_nl_campaign. Automatic post-to-email is off. Morning mail queues one newsletter job only when the operator turns it on.

== Tests ==
wp eval-file wp-content/plugins/blank-desk-newsletter/tests/live-newsletter.php --allow-root
