# Consent plugin — evaluation against this desk's providers and markets

Date: 2026-12-14. Plugin: `blank-desk-consent` (fantasy name: ConsentDesk). Sellable name: WordPress Cookie Consent.

## Rule the plugin follows

A banner is not a substitute for script control. The banner asks. The gate enforces. Scripts that need consent are not in the page at all until the visitor allowed their category.

## Providers on this desk, evaluated

| Provider | Category | What happens with consent | Without consent |
|---|---|---|---|
| Ad networks (blank-desk-ads) | ads | Ad scripts print through `bd_consent_gate('ads',...)` and the selector gets the consent flag | Ad scripts are not printed. House ads (own content) still run |
| YouTube embeds (blank-desk-media) | media | Embed prints from `youtube-nocookie.com` | Link "Watch on YouTube" only. `bd_video_embed()` already defaults to no-consent |
| Server-side view counts (core `bd_stats`) | statistics | Count runs; the flag is logged for this review | Count still runs server-side: no cookie, no id, nothing personal is stored. The flag records the choice so the review stays true |
| Login, MFA, reader prefs (guard/readers) | functional | Always on | Always on: the site cannot work without them |
| Stripe checkout (readers) | functional | Always on | Always on: a payment that the reader asks for |
| Mailpit catcher (dev) | functional | Always on, local only | Always on, local only. Never ships to production |

## Markets

- **EU/EEA (Rome, Brussels, Italy desks):** GDPR. Prior consent for ads and third-party media. The gate loads scripts only after consent. Choice is logged without IP. Withdrawal link re-opens the banner. Retention 365 days.
- **UK, Switzerland:** same rule as EU here.
- **US/global:** no consent law requires this, but the same gate runs. One rule for all markets is simpler than five.
- **Italy (Rome/Italy desks):** Garante requires prior consent for tracking. The gate satisfies the "before" part.

## What the plugin cannot do (not the legal answer)

- It does not write your privacy policy. The admin screen holds the texts; a lawyer reviews them.
- It does not stop a third party you did not gate. Every provider must pass the gate: see the table above.
- It does not classify a provider you add later. New providers need a category and a review.

## Banner script executed (proved, 2026-12-14)

The banner's inline script was taken from the served page and run in Node 26 with a small DOM/cookie stub that supplies `document.cookie` read/write, `document.getElementById`, `querySelector`, `addEventListener` and a click target. Harness: `plugins/blank-desk-consent/tests/consent-flow.mjs` (`node consent-flow.mjs <base> <pageUrl>`).

- Click **Accept all** (`data-act="all"`): the script writes `bd_consent=%7B%22version%22%3A1%2C%22categories%22%3A%7B%22statistics%22%3Atrue%2C%22ads%22%3Atrue%2C%22media%22%3Atrue%7D...%7D` (URL-encoded JSON with version from `data-version`) and POSTs `/wp-json/blank-desk/v1/consent` (200). The banner is removed.
- Click **Customize**, check only Ads, click **Save**: cookie has `statistics:false,ads:true,media:false`.
- Click **Customize**, check only Statistics, click **Save**: cookie has `statistics:true,ads:false,media:false`.
- Click **Reject all**: all three false.
- The exact `Cookie:` header from Accept all was used unchanged in a fresh unauthenticated request on both stacks: exactly one `bd-statdesk-hit` script tag pointing at `/wp-json/blank-desk/v1/statdesk/hit`, beacon 200, country and heat rows written, no IP/cookie/user agent. The Ads-only cookie gave zero markers and beacon 403. See `docs/statdesk-plugin.md`.
- Fix made: the banner div carries `data-version` from `BD_CONSENT_POLICY_VERSION` (now `1.1.1`), so the script writes the current policy version instead of relying on the fallback literal.

## Storage

- Cookie: `bd_consent`, one JSON value, version string `1.1.1` (matches `docs/privacy-policy.md`), 365 days. An old version is ignored, so the banner asks again.
- Table: `bd_cookie_consent` (version `VARCHAR(16)`, categories, time). No IP, no user agent, no email. Retention 365 days (`bd_consent_purge_old()`).
- A policy version bump purges collected statistics once when the core purge functions are available. Sessions purge when that plugin is active.
- Newsletter and account consent stay in `bd_consent` (readers). Different feature, unchanged.

## Withdrawal and re-check

Footer link (`bd_consent_reopen_url()`) deletes the cookie. The banner shows again on the next page. A policy text change should bump `BD_CONSENT_POLICY_VERSION`, so visitors are asked again.
