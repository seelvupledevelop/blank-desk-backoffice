# Statistics brainstorm — world map, heatmap, editions

Date: 2026-12-14. Status: **built** — Option A is implemented as `blank-desk-statdesk` 1.0.0 (fantasy name StatDesk, product name WordPress Global Statistics). See `docs/statdesk-plugin.md`.

## Frame

The operator wants a statistics screen on the Blank Desk backend: a world map that shows where readers arrive, a table of visits per day, an edition picker (for example "Rome Edition"), the most used edition and language, the most read article, and a heatmap plugin that can be sold later.

What exists today: `bd_stats` counts views per story per day, with desk and language, for 90 days. It stores no IP, no user agent, no cookie and no user id. The numbers are read through `GET /blank-desk/v1/stats` (admin only). There is no screen yet; a Health block is an open item (docs/architecture/15-admin-screens.md).

The map is the hard part. A map of "where people come from" needs a country. A country needs an IP address at view time. That IP must not be stored. Only the country code may be stored, and only as an aggregate count. This keeps the privacy rule and still gives the map.

## What else can be measured (brainstorm list)

- Visitors per day, per week, per month (already possible from `bd_stats`).
- Visitors per country (new; country code only, no IP stored).
- Visitors per edition (Rome, Brussels, Global...) and per language (Italian, English, French...).
- Most used edition + language pair, for example Rome/Italian vs Rome/English.
- Most read article, per day and per window (7, 30, 90 days).
- Most read section (Economy, Culture...).
- Traffic by hour of day (heatmap column) and by day of week (heatmap row).
- New vs returning readers. This needs a cookie. Today there is none, so this is a later step, and it needs a privacy note.
- Search terms that lead to a story (needs search logging; not present today).
- Referrers: direct, search, social, newsletter (needs a referrer header read at view time; no storage of the full URL).
- Devices: phone, tablet, desktop (needs user agent read at view time; store only the class).
- Paywall hits: how many readers hit the wall and how many paid (needs reader access data joined to views).
- Newsletter clicks and social posts that lead to views (needs campaign tags).
- Heatmap of the front page: which slot (top, grid, rail, bottom) gets clicked. Needs click logging.
- Bounce and read depth: needs JavaScript. Today counting is server-side only.

## Option A — Country heatmap plugin, privacy-first (recommended)

A new plugin, `blank-desk-heatmap`. It counts what `bd_stats` already counts, and adds one new table: views per country per day. Country comes from a server-side IP lookup at view time (a local GeoIP file, no outside call, no IP stored). The screen has: a world map shaded by country, a per-day table, an edition dropdown, most used edition/language, and most read article.

- Pros: map works; privacy rule holds; one new table; sellable as a standalone plugin later.
- Cons: a GeoIP file must be updated; country is only as good as the lookup; city-level detail is not allowed.
- Cost: M. Rules touched: privacy (no personal data), DEC-001 (tests stay out of the zip), stats retention.

## Option B — No geo at all: edition, language and article only

Screen over the existing `bd_stats` table. No new table, no IP lookup. Edition dropdown, per-day table, most used pair, most read article. No map.

- Pros: fastest; zero new privacy risk; no new table.
- Cons: no world map; the operator asked for a map.
- Cost: S. Rules touched: none new.

## Option C — Full analytics with cookies and sessions

JavaScript beacon, cookie id, sessions, referrers, devices, funnels, city-level geo.

- Pros: most data; true heatmaps; funnels.
- Cons: breaks the no-cookie, no-IP rule; needs a consent banner and a privacy rewrite; not sellable without that work; heaviest build.
- Cost: L. Rules touched: privacy, consent, retention, security.

## Option D — Buy a ready analytics service

Embed a hosted analytics tool (for example Plausible or Matomo) and link its numbers into the screen.

- Pros: map and heatmaps on day one; no tracking code to write.
- Cons: reader data leaves our servers; monthly cost; vendor lock-in; the screen shows another product's numbers.
- Cost: S to build, ongoing cost. Rules touched: external boundary and sovereignty.

## Comparison

| Criteria | A: Country heatmap plugin | B: No geo | C: Full analytics | D: Hosted service |
|---|---|---|---|---|
| World map | Yes, country level | No | Yes, city level | Yes |
| Per-day table | Yes | Yes | Yes | Yes |
| Edition dropdown | Yes | Yes | Yes | Needs custom work |
| Privacy rule holds | Yes | Yes | No | No (data leaves) |
| Sellable later | Yes, standalone plugin | Screen only | No | No |
| Build cost | M | S | L | S + monthly fee |
| Maintenance | GeoIP file updates | None | Consent + privacy | Vendor |

## Recommendation

Build **Option A**, in two steps:

1. First the screen over `bd_stats` (Option B part): edition dropdown, per-day table, most used edition/language, most read article. This is fast and useful on its own.
2. Then the country table and the map, in the new `blank-desk-heatmap` plugin, so the plugin can be sold later without the Blank Desk code.

Why: it gives the map the operator asked for, it keeps the privacy rule that the project already has, and the plugin stays separate from the core so it can be sold.

If approved, first step: one screen page + REST additions + one test file, about a day.

## Decision needed

Pick one: A (recommended), B, C, or D.
