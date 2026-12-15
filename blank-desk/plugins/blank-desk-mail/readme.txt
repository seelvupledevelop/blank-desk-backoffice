=== blank-desk-mail ===
Contributors: eclecticedition
Requires at least: 6.5
Requires PHP: 8.2
Stable tag: 1.0.0
License: GPL-2.0-or-later

Transactional mail delivery. Verification, password reset and account mail stay apart from newsletter mail.

== Description ==
Two streams. Transactional (verification, password_reset, account, receipt, admin) sends from the transactional From address. Newsletter (campaign, morning) sends from the newsletter From address. Each stream has its own delivery log. Retention is 90 days. No mail body is stored.

Delivery goes through wp_mail. When FluentSMTP is active it picks the mail up, with free logs, failover and alerts. When it is not active, PHPMailer SMTP settings pick it up. The fake transport writes to a local box only.

Recommended engine: FluentSMTP. It is free, with no paid tier. It logs every mail, routes by From address, and has a fallback connection. WP Mail SMTP puts logs, failover and alerts behind a paid tier, so it was not picked. See docs/mail-plugin.md.

== Tests ==
wp eval-file wp-content/plugins/blank-desk-mail/tests/live-mail.php --allow-root
