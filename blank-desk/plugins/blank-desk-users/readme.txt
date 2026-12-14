=== blank-desk-users ===
Contributors: eclecticedition
Requires at least: 6.5
Requires PHP: 8.2
Stable tag: 1.0.0
License: GPL-2.0-or-later

One log for login and auth events.

== Description ==
Records login, failed login, password reset and logout in bd_login_log. The login name is stored as a SHA-256 hash and no password is stored. Admin screen Logins, REST GET /blank-desk/v1/logins (admin only), export by email, 180-day retention.

== Tests ==
wp eval-file wp-content/plugins/blank-desk-users/tests/live-user-log.php --allow-root
