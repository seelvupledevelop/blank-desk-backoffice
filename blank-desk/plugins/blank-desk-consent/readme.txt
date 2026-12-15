=== blank-desk-consent ===
Contributors: eclecticedition
Requires at least: 6.5
Requires PHP: 8.2
Stable tag: 1.0.0
License: GPL-2.0-or-later

Cookie and consent management. Functional, statistics, ads and third-party media categories, with script gating so scripts load only after consent.

== Description ==
The banner asks. The gate enforces. Ad scripts pass bd_consent_gate('ads',...), YouTube embeds pass bd_consent_allows('media'), statistics include their flag in the privacy review. Functional cookies (login, MFA, reader prefs, this choice) always run.

Choice storage: one cookie, versioned, 365 days. Choice log: one row per choice, no IP, no user agent. Withdrawal: one link in the footer.

Evaluate this against your own providers and markets. This plugin is the mechanism, not the legal answer.

== Tests ==
wp eval-file wp-content/plugins/blank-desk-consent/tests/live-consent.php --allow-root
