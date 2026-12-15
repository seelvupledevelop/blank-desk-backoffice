# StatDesk — global statistics and heatmap (BD-609)

Date: 2026-12-14. Working plugin: `blank-desk-statdesk` 1.0.0.
Product name: **WordPress Global Statistics**. Fantasy name: **StatDesk**.
Export: `Plugin/Wordpress-Plugins/Wordpress-Global-Statistics--StatDesk/`.
Brainstorm: `docs/statistics-brainstorm.md`, Option A.

## What it does

- Country-level visitor map data: visitors per two-letter country code.
- Per-day table of visits.
- Edition dropdown (All editions, or one edition: Rome, Italy, Brussels, Global...).
- Most used edition and most used language.
- Most read article (from the core `bd_stats` table).
- Hour-by-day heatmap table over the website.
- Admin screen: Statistics (menu `bd-statdesk`), REST: `GET /blank-desk/v1/statdesk` (admin only).
- Public beacon: `POST /blank-desk/v1/statdesk/hit`.

## Consent gate (mandatory)

The plugin is wired to `blank-desk-consent`:

- `bd_statdesk_consent_ok()` returns `bd_consent_allows('statistics')`. If the consent plugin is absent, it returns false (fail closed).
- Page output: the footer prints the beacon script tag only through `bd_consent_gate('statistics', $tag)`. Without consent there is no script tag and no REST URL in the page.
- `bd_statdesk_record()` returns false and writes nothing without statistics consent.
- The REST beacon checks consent again and answers 403 `consent_required` without it.
- `bd_consent_gate('statistics')` was proved over real HTTP on both stacks (see below).

## Dependency for a standalone sale copy

The gate needs `blank-desk-consent` (ConsentDesk). Without that plugin the gate fails closed: no script tag, no hit, no row. The sale copy ships without a copy of the consent plugin; sell or install ConsentDesk next to StatDesk.

## Privacy note

- No IP address is stored, logged or echoed. The IP is read in memory only to pick a two-letter country code (`bd_statdesk_country` filter or the Cloudflare `CF-IPCOUNTRY` header; otherwise `ZZ`).
- No user agent, no cookie id, no user id, no page URL, no session id.
- Tables: `bd_geo_stats` (country, desk, language, day, views) and `bd_heat_stats` (day, hour, views). Only counters.
- `bd_geo_stats` has no PHP-side caller in core; the REST beacon writes it. Old rows are removed after 90 days (`bd_statdesk_purge_old()`).
- Uninstall (`uninstall.php`) drops both tables and the options. Define `BD_STATDESK_KEEP_DATA` true to keep the counts.
- A consent text change should bump the policy version in `blank-desk-consent`, so the banner asks again.

## Real gate proof (observed)

Banner script execution: the served consent banner script ran in Node 26 with a DOM/cookie stub (`plugins/blank-desk-consent/tests/consent-flow.mjs`). Clicking Accept all produced the cookie value used below unchanged; clicking Customize + Ads only produced a statistics-off cookie. Full harness prints four scenarios: accept-all, reject-all, custom-ads-only, custom-statistics-only.

Staging 8181, story `/Rome/Italian/Economy/hermes-idempotent-story`:
- Fresh visitor, no cookie: page has 0 `statdesk` markers, beacon POST 403 `consent_required`, no rows.
- Statistics-denied visitor (banner custom ads-only cookie): 0 markers, beacon 403, no rows.
- Accepted visitor (exact cookie value from the banner script Accept all): page carries exactly one `id="bd-statdesk-hit"` tag pointing at `/wp-json/blank-desk/v1/statdesk/hit`; beacon POST 200 `recorded:true`; row `{country:IT,desk:rome,language:it,day:2026-12-14,views:1}` and heat `{hour:23,views:1}`; no IP, no cookie value in stored rows; no personal columns.
- Statistics-only custom cookie: one script tag.

Plain 8199, story `/Global/English/Global Politics/global-politics-brief`:
- Same result: no-consent 0/403; denied 0/403; consent 1 marker, beacon 200, row `{country:DE,desk:global,language:en,views:1}`, heat `{hour:23,views:1}`.

23 checks per stack, 0 failed. Proof rows and consent log rows were deleted after the run.

Fixes found during the proof: WordPress adds slashes to `$_COOKIE` (wp_magic_quotes), so `bd_consent_read()` in `blank-desk-consent` calls `wp_unslash()` before JSON decode; the banner JS writes the `bd_consent` cookie itself; the banner div now prints `data-version`.

## Tests

`wp eval-file wp-content/plugins/blank-desk-statdesk/tests/live-statdesk.php --allow-root` — 30 passed, 0 failed on 8181 and 8199.
- tables, columns, no personal column, unique keys
- fail-closed without consent, no write, beacon 403
- record with consent, geo+heat rows count, beacon with consent, country from lookup filter
- totals by country/desk/language, desk filter, other desk empty
- REST totals refused to guest (401/403), 200 to admin
- retention purge and keep
- uninstall guard, gate passes script with consent
- test cleans up its own rows
