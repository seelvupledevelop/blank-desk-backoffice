# Work-to-do plan — privacy, consent and monetization

Date: 2026-12-15. Status: **planned, not started**. Owner picks one item at a time. Each item is a separate task with its own task ID and file list. Keep each item out of the base suite until it is measured and needed.

## Standing rules for every item

- Follow the strict privacy default: minimal level means country + day only.
- No new personal data without a consent category and a gate.
- Keep each feature in its own plugin when it can be sold later.
- Add a live test for each new behavior.
- Update this plan when an item starts or finishes.

## Item 1 — Consent analytics dashboard

Why: uses the existing consent log, little work, shows how to improve consent rates and revenue.

Goal: show accept and reject rates by day and category on an admin screen.

Scope:
- Read from `bd_cookie_consent` (version, categories, created_at).
- Add one admin page under the consent plugin.
- Show totals per day: accept all, reject all, custom. Show per-category allow rates.
- Add filters for date range.

Files: `plugins/blank-desk-consent/includes/admin-analytics.php` (new), nav map update in core admin-ui.

Acceptance: page loads, numbers match the log, no personal data shown.

Dependencies: none. Effort: small.

## Item 2 — Ad-blocker detection with a fallback path

Why: protects ad revenue. Research guide already exists.

Goal: detect an ad blocker and show a fallback (house ads or a polite notice) without breaking the page.

Scope:
- Add a small script that checks whether an ad asset loaded.
- On block, swap ad slots for house content or a notice.
- Log counts only (no per-user data).
- Keep it behind the ads consent category.

Files: `plugins/blank-desk-ads/includes/adblock.php` (new), `assets/adblock.js` (new).

Acceptance: with an ad blocker on, slots show fallback; counts recorded.

Dependencies: Item 1 optional. Effort: medium.

## Item 3 — Data-sale policy and privacy policy finalization

Why: reduces legal risk and sets clear rules for what may be sold or shared.

Goal: write the final privacy policy and data-sale policy text, and wire the policy version to them.

Scope:
- Update `docs/privacy-policy.md` with data-sale rules.
- Add a policy version constant and bump flow in consent.
- Add an admin screen to view and edit policy text per market.

Files: `docs/privacy-policy.md`, `plugins/blank-desk-consent/includes/policy.php` (new).

Acceptance: policy text reviewable in admin; version bump asks visitors again.

Dependencies: none. Effort: medium.

## Item 4 — Returning-reader detection (Phase 2 of sessions)

Why: builds on read-depth data and gives retention insight without new tracking.

Goal: mark a reader as returning when they have prior views, using only anonymous aggregate buckets.

Scope:
- Add a returning flag derived from story+day buckets over time.
- No cookie, no reader id, no IP.
- Show returning vs new counts in the sessions admin screen.

Files: `plugins/blank-desk-sessions/includes/returning.php` (new), admin update.

Acceptance: returning count shown; no new personal data.

Dependencies: sessions plugin (done). Effort: medium.

## Item 5 — Cookie domain and SSO policy for the 36 desks

Why: makes cross-desk login work and supports scale.

Goal: define and implement a cookie domain policy so login works across desks.

Scope:
- Document the policy in docs.
- Set cookie domain per desk group.
- Test login flow across two desks.

Files: `docs/cookie-sso-policy.md` (new), small changes in guard.

Acceptance: login on one desk carries to another desk in the same group.

Dependencies: guard plugin. Effort: large.

## Item 6 — Consent banner A/B testing

Why: small copy changes can raise consent rates; the data is already collected.

Goal: allow two banner text variants and measure accept rate per variant.

Scope:
- Add variant field to consent settings.
- Log variant id with each choice.
- Show accept rate by variant on the analytics dashboard (Item 1).

Files: `plugins/blank-desk-consent/includes/ab.php` (new).

Acceptance: two variants run; rates shown.

Dependencies: Item 1. Effort: small.

## Item 7 — GDPR data export and eraser verification

Why: proves the automatic deletion path works and lowers manual support work.

Goal: verify the privacy eraser end to end and add an export request path.

Scope:
- Run the WordPress privacy eraser and confirm no personal data remains.
- Add a small admin tool to trigger and verify erasure.
- Document the steps.

Files: `plugins/blank-desk-core/includes/privacy-verify.php` (new), doc update.

Acceptance: eraser run shows zero personal data; documented.

Dependencies: none. Effort: small.

## Item 8 — Anomaly alerts on stats

Why: catches scraping, outages, and broken tracking early.

Goal: alert when stats spike or drop beyond a threshold.

Scope:
- Daily check comparing today to the 7-day average.
- Alert by email or admin notice.
- Configurable thresholds.

Files: `plugins/blank-desk-core/includes/anomaly.php` (new).

Acceptance: a spike or drop triggers an alert.

Dependencies: stats (done). Effort: medium.

## Item 9 — Per-article read-depth drill-down

Why: editors can see which stories hold attention, using data already stored.

Goal: show read-depth buckets per story on a story screen.

Scope:
- Add a meta box or admin page listing buckets per story.
- Filter by date range.

Files: `plugins/blank-desk-sessions/includes/story.php` (new).

Acceptance: per-story buckets visible; no new data.

Dependencies: sessions plugin (done). Effort: small.

## Item 10 — Minimal cookies policy and enforcement audit

Why: checks that code matches the stated policy and closes compliance gaps.

Goal: audit all cookies set by the site and confirm each has a consent category or is functional.

Scope:
- List every cookie and its category.
- Flag any cookie without a category.
- Produce a report.

Files: `docs/cookie-audit.md` (new), optional audit script.

Acceptance: audit report lists all cookies; no uncategorized cookie.

Dependencies: none. Effort: medium.

## Suggested order

1, 7, 9, 6, 8, 4, 2, 10, 3, 5.

Start with the small, low-risk items (1, 7, 9) that use data already stored. Then revenue (6, 8). Then privacy depth (4, 2, 10). Then legal and scale (3, 5).