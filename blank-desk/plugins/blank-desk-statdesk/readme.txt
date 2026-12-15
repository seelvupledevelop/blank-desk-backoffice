=== blank-desk-statdesk ===
Contributors: eclecticedition
Requires at least: 6.5
Requires PHP: 8.2
Stable tag: 1.0.0
License: GPL-2.0-or-later

Global statistics and heatmap. Country-level visitor map, per-day table, edition dropdown, most used edition and language, most read article, and an hour-by-day heatmap.

== Description ==
Counts only after the visitor allowed the statistics category in blank-desk-consent. Without statistics consent the footer prints no script tag, no REST URL is emitted, and the REST endpoint refuses the write (403). No IP, no user agent, no cookie id is stored. Country is a two-letter code from a server-side lookup at view time (filter bd_statdesk_country or the Cloudflare country header); the IP address is read only in memory.

== Requires ==
blank-desk-consent (ConsentDesk) for the statistics consent gate. Without it the plugin fails closed: no script tag, no hit, no row.

== Tables ==
bd_geo_stats: country, desk, language, day, views. Unique (country, desk, language, day).
bd_heat_stats: day, hour, views. Unique (day, hour).
Retention: 90 days. Uninstall drops both tables and the options.

== REST ==
GET /blank-desk/v1/statdesk (admin only) — totals for map, tables, heatmap and top articles.
POST /blank-desk/v1/statdesk/hit — beacon; refuses without statistics consent.

== Tests ==
wp eval-file wp-content/plugins/blank-desk-statdesk/tests/live-statdesk.php --allow-root
