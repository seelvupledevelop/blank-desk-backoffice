# Research and decisions — 2026-12-14

| Candidate | Purpose | Official source | Decision |
|---|---|---|---|
| WordPress core REST + Rewrite API | routes, permissions | https://developer.wordpress.org/reference/functions/register_rest_route/ (permission_callback required on rest_api_init); https://developer.wordpress.org/reference/functions/register_post_type/ | USE core, no framework |
| Google Search Central localized versions | hreflang | https://developers.google.com/search/docs/specialty/international/localized-versions | USE: self-canonical + reciprocal hreflang |
| Stripe | billing | https://docs.stripe.com/webhooks (verify Stripe-Signature with raw body + whsec_; test mode) | IMPLEMENTED test mode: `StripeBilling` behind `BillingAdapter`, raw-body signature check, fixtures for duplicate and out-of-order; `BillingFake` stays for CI. No live Stripe account, no Checkout/Portal calls |
| PublishPress Planner/Permissions, Paid Memberships Pro, MailPoet, Advanced Ads, Seriously Simple Podcasting/Podlove, WP MFA, free SEO (Yoast/RankMath) | free/pro comparisons | vendor docs (check before enabling) | REPLACE with narrow own modules in this package to avoid dual owners of workflow/schema/feed/wall; re-evaluate at Stage 4 |
| Legacy change-* (12 modules) | existing | ../change-*/ , ../manifest.txt | ADAPT via blank-desk-compat shims; do not reuse change-shield as firewall |
| YouTube Data API / MCP / Cowboy | video, agent | official docs to verify per provider before promising uploads | Embed now; upload = private job queue only, no OAuth; Cowboy absent (role name and /ai alias list only) |
| Paid Memberships Pro, Paid Member Subscriptions, User Registration & Membership, Newsletter, MailerPress, Letterness, GDPR (WP.org) | reader accounts, paid levels, lists, consent | vendor pages on wordpress.org and paidmembershipspro.com, checked 2026-12-14 | REPLACE with one narrow module inside `blank-desk-readers`: a second plugin would own our paywall, list or consent. See docs/architecture/14-readers-accounts-gdpr.md |
| GDPR (EUR-Lex) | privacy | EUR-Lex GDPR text + WP privacy tools | Flag: needs qualified legal review; no compliance certificate |

Free != free hosting/support/market-data rights.
