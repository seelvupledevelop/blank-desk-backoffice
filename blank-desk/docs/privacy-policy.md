# Privacy policy — Blank Desk (Plain Global)

Version: 1.0.0. Last updated: 2026-12-15.

This document describes what Blank Desk stores and what it does not store. It is the
source for the site privacy policy page. Publish it as-is or adapt the wording.

## What we store

### 1. Consent choice (blank-desk-consent)
- A cookie named `bd_consent` holds only the visitor's choice: which categories they
  allowed (functional, statistics, ads, media) and the policy version. It is not an
  id and cannot identify a person.
- One log row per choice: policy version, the categories, and the time. No IP, no
  user agent, no visitor detail.
- Retention: 365 days, then the row is deleted.

### 2. View counts (blank-desk-core)
- One row per story per day: story id, desk, language, day, views.
- No IP, no user agent, no cookie id, no user id, no session id, no page URL.
- Only published stories are counted. Previews, feeds, REST calls, 404s, drafts and
  an editor's own look are not counted.
- Retention: the shared policy (default 90 days), then the row is deleted.

### 3. Country and heatmap (blank-desk-statdesk)
- One row per country, desk, language and day: a two-letter country code and a count.
- One row per day and hour: a count.
- The IP address is read in memory only at view time and is never stored, logged or
  echoed. Only the country code is kept.
- City-level detail is never stored.
- Retention: the shared policy (default 90 days).

## What we do NOT store

- No IP address (read in memory only for the country lookup).
- No user agent.
- No cookie id or fingerprint.
- No session id.
- No user id for anonymous visitors.
- No page URL in the statistics tables.
- No full referrer URL.

## Cookie categories

- Functional (always on): login, security, and the consent choice itself. No consent
  needed.
- Statistics (opt-in): anonymous view counts and the country/heatmap above.
- Ads (opt-in): ad network scripts and ad cookies. Ads are an income source, so this
  category exists, but it runs only after consent.
- Media (opt-in): third-party media such as YouTube embeds.

## Data collection levels

The operator can pick one level in the Consent admin screen:

- minimal: country + day only. No desk, no language, no hour heatmap. (Recommended for strictest privacy.)
- standard: + desk + language.
- full: + hour heatmap.

Lower levels store less. The default is full for backward compatibility with existing installs and tests. For the strictest privacy, the operator sets minimal in the Consent admin screen.

## Data retention

- One shared retention value (default 90 days) applies to view counts, country rows
  and heatmap rows.
- Consent log rows are kept 365 days.
- A daily purge removes rows older than the window. The operator can also purge now
  from the Consent admin screen.

## Consent flow

- A banner shows only when no choice exists for the current policy version.
- Scripts for statistics, ads and media are not printed until the visitor allows the
  category. A banner alone forbids nothing; the gate does.
- The visitor can change or withdraw the choice at any time through the link in the
  footer.
- A policy version change asks again.

## Your rights

- You can ask what we store about you. For anonymous visitors we store no personal
  data at all.
- You can withdraw consent at any time; the choice cookie is cleared and scripts stop.
- You can ask for deletion of your consent log row; contact the site operator.

## Contact

Site operator: see the site's contact page.
