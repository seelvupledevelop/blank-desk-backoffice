# 14 Readers, accounts, newsletter, preferences and data retention

Owner: `blank-desk-readers`. No second plugin owns accounts, paywall, newsletter consent or retention.

## Why we built it instead of installing a plugin
We looked at the current options before writing code:

| Candidate | Covers | Why not the owner here |
|---|---|---|
| Paid Memberships Pro (free core, left WordPress.org in 2024) | levels, Stripe/PayPal, restriction | would own the paywall and the entitlement seam that `blank-desk-readers` already owns; two owners for one wall |
| Paid Member Subscriptions (free on WordPress.org) | roles, restriction, payments | same conflict; also no reader cookie preferences or retention |
| User Registration & Membership | forms, plans, restriction | same conflict; heavier admin builder |
| Newsletter plugin (free) | lists, double opt-in, GDPR tools, sending | strong sender, but the list and consent would live outside our data model; we only need the list and the opt-in |
| MailerPress / Letterness | local list, campaigns | same: second owner of the subscriber list |
| GDPR plugin (trewknowledge) | consent, cookie banner, erasure | useful reference for erasure flow; our eraser already sits on the WordPress privacy hooks and needs a verified request |
| WordPress privacy tools (core) | export and erase hooks | we use these; they stay the only deletion entry point |

Decision: keep one narrow module inside `blank-desk-readers`. It uses the WordPress privacy hooks, our paywall, our job queue and our audit. A real SMTP sender plugs in with the documented constants. The Stripe test-mode adapter plugs in through `bd_apply_entitlement()`; a live provider uses the same seam.

## What the reader can do
| Path | What happens |
|---|---|
| `/account/` | Log in, or create an account |
| `/account/dashboard/` | Plan badge (paid or free or expired), theme and language form, newsletter status, log out |
| `/account/lost-password/` | Send a reset email with a one-time link |
| `/account/confirm/` | Newsletter double opt-in confirmation |
| `/account/unsubscribe/` | Newsletter unsubscribe, account kept |
| `/account/verify/` | One-time email verification for a new account |
| `/account/privacy/` | Signed-in export or erasure request, then a one-time token link |

All forms post to `admin-post.php` with a nonce. No theme edit is needed. MFA is available through `blank-desk-guard` for any reader who enables it.

## Paid and not paid
- Plan and status live in user meta: `bd_plan` (free, digital, premium, annual) and `bd_subscription_status` (none, active, expired).
- Paid means status `active` and a paid plan. Rules: `Plans::isPaid`.
- `bd_apply_entitlement()` is the only writer of plan and status. The Stripe test-mode adapter calls it after a verified webhook, including renewals (`invoice.paid`) and full refunds (`charge.refunded`). A redirect from checkout never grants access.
- Stripe checkout uses recurring subscription sessions. Plans are priced in `bd_stripe_prices` and their intervals in `bd_stripe_periods` (month or year); the Readers > Stripe settings screen edits mode, prices, periods, currency and write-only keys. Constants and environment variables win over the stored options. Keys are never shown again.
- An administrator can grant, extend or revoke access from the Readers screen. The action needs `manage_options`, a nonce and a reason. It calls the same writer and writes one audit row. Manual grants store `bd_access_until`; the daily retention run moves an ended grant to `expired`.
- A new reader starts unverified (`bd_email_verified=0`). Paid content stays on the teaser until the emailed token is used. Existing readers have no flag and stay verified.
- Full text: paid and staff. Teaser: anonymous, free, expired. The same rule runs for HTML, excerpt, feed and REST.

## Preferences in a cookie
- Cookie `bd_prefs`, one year, `SameSite=Lax`, readable by the reader's own browser.
- Value is JSON: `{"theme":"1|2|3","language":"it","edition":"rome"}`. Themes are 1 traditional, 2 light, 3 dark.
- The server reads the cookie on every request. It adds `bd-theme-N` and `bd-lang-XX` to the body class, sets `lang`, and prints a small style block. No theme file is touched.
- When a reader is logged in the same values are copied to user meta `bd_prefs`, so a new browser can recall them. The cookie wins when both exist.
- Invalid values fall back: unknown theme to 1, bad language code to empty.

## Newsletter
- One row per email in `bd_newsletter`: pending, confirmed, unsubscribed, bounced. `soft_bounce_count` holds soft bounces.
- Double opt-in: the confirmation link is written into the job queue (`newsletter_confirm`). Sending is the mail worker's job; this module never sends.
- Unsubscribe requires the hashed token from the link and sets `unsubscribed`, which is also the suppression state. A hard bounce, or three soft bounces, sets `bounced`. The old `bd_newsletter_suppression` and `bd_newsletter_soft_bounce` options are read-only fallback after schema v7 (`bd_migrate_v7()` copies them once). A server-side one-click MAC caller may skip the token. The reader account is never deleted by unsubscribe.
- Consent rows go to `bd_consent` (kind `terms` or `newsletter`, version, granted time, revoked time).

## Data we store and how long
| Data | Where | Default retention |
|---|---|---|
| Account (name, email, hashed password) | `wp_users` | until the reader asks to delete |
| Email verification flag (`bd_email_verified`) | user meta | account lifetime |
| Email verification hash and expiry (`bd_email_verify_hash`, `bd_email_verify_expires`) | user meta | 24 hours, or deleted on success |
| Access end and manual marker (`bd_access_until`, `bd_manual_access`) | user meta | until revoke, Stripe subscription period end or expiry |
| Plan, subscription status and provider customer id (`bd_plan`, `bd_subscription_status`, `bd_customer`), plus the last Stripe event (`bd_stripe_last_event`) | user meta, not a table | until deletion or replacement |
| Preferences | cookie, user meta | cookie 1 year; meta until deletion |
| Newsletter list and consent | `bd_newsletter`, `bd_consent` | pending removed after 7 days; confirmed until unsubscribe or deletion |
| Reader votes (item id, value, timestamps) | `bd_votes` | until account erase, account delete or post delete |
| Audit log (actor, target, action) | `bd_audit` | 180 days |
| Job queue payloads | `bd_jobs` | finished jobs removed after 30 days |
| Privacy request records, with purpose and token hash | option | 30 days after the request; token 1 hour |
| Inactive free readers | `wp_users` | off by default; when set, email and name are anonymised, account kept |

Policy lives in one option (`bd_retention`). The daily run comes from `bd_cron_run()` (real cron), at most once a day. Admin screen: Blank Desk, Retention, with "Run retention now". Every run writes one audit row.

## Voting
- Signed-in readers vote on published `bd_story` posts and standard `post` announcements. One row per reader and item. Readers can change or withdraw a vote. Guests can read totals but cannot vote.
- `GET /blank-desk/v1/votes/{id}` returns totals and the caller's vote. `POST` needs a signed-in reader and the WordPress REST token. Counts load by that route, so cached pages hold no vote state. Responses send no-cache headers.
- Voting uses only the existing login cookie and a local script. No new cookie and no third-party call. The `votes` feature flag is off by default. The Readers screen shows total votes and the top voted items. Export and erase include reader votes.

## Deletion and export
- Export and erase are the WordPress privacy hooks. Email alone is never authorization: a one-time, one-hour token must be issued (`bd_privacy_request_issue`) and verified (`bd_privacy_request_verify`). The raw token is never stored.
- Erase removes plan, status, customer id, manual access, email verification, preferences and last login, unsubscribes the newsletter, and replaces the email and display name. It also deletes the `bd_saved` key used by the saved-story feature.
- A signed-in reader can request export or erasure at `/account/privacy/`. The link is sent to that reader only; the page refuses a token whose email differs from the signed-in reader. The raw token is not stored and the job payload is redacted after a successful send.
- Backups are covered by the operator runbook: after a restore, re-apply deletion records.

## Mail transport
Dev: the compose stack starts Mailpit. WordPress sends over SMTP to it, so every email really leaves the site.

| What | Dev default | Production |
|---|---|---|
| SMTP host | `BD_MAIL_HOST=mail` | `BD_SMTP_HOST` constant, or `BD_MAIL_HOST` |
| Port | `BD_MAIL_PORT=1025` | `BD_SMTP_PORT` |
| Encryption | `BD_MAIL_ENCRYPTION=none` | `BD_SMTP_ENCRYPTION=tls` (or `ssl`) |
| User and password | empty | `BD_SMTP_USER`, `BD_SMTP_PASS` |
| From | `BD_MAIL_FROM=newsroom@example.invalid` | `BD_MAIL_FROM`, `BD_MAIL_FROM_NAME` |
| Catcher UI and API | `http://127.0.0.1:8025` (plain stack 8026) | none |

Constants win over environment variables, so a production `wp-config.php` needs no code change. With no host set, WordPress keeps its built-in `mail()` default.

`bd_mail_send()` sets PHPMailer to SMTP, applies the from address, calls `wp_mail()` and returns the result. `bd_mail_outbox()` writes one `bd_jobs` row per message with status `sent` or `failed`, the subject, both bodies and the link. That row is the outbox record and the audit trail. After a successful reset or confirmation send, the runner replaces the payload with `{to, redacted:true}` so the bearer link is not retained.

Emails sent by the module:
- Newsletter double opt-in: confirm link and unsubscribe link in one mail.
- Password reset: one-time `wp-login.php?action=rp` link. After the reader sets a new password, WordPress sends its own confirmation mail.
- Email verification and self-service privacy links use the transactional stream. Order or campaign mail is still not built.

## Limits
- Mail: every reader email goes through real SMTP (see Mail transport).
- Consent covers account terms and newsletter here. Cookie, statistics, ads and media consent are owned by `blank-desk-consent`; scripts stay out until the choice is saved.
- The dev catcher accepts any sender and keeps 500 messages. It is not a production sender; set the `BD_SMTP_*` constants for real delivery.
- Legal review is still needed. This document is a data map, not a compliance certificate.
