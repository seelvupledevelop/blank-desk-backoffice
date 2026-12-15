# 16 Membership suite: benchmark, integration and secure design

Status: design and current-state review. The code fixes in section 5 are implemented and tested.
Owner of reader subscription state: `blank-desk-readers`. Owner of staff desk access: `blank-desk-editorial`.
These are different facts and must never share a table or a function.

## 1. What the custom suite has today

### Account and identity

| Feature | Where | State |
|---|---|---|
| Reader registration with email, password, terms consent | `plugins/blank-desk-readers/includes/account.php` | present |
| Optional newsletter opt-in at registration | same, `bd_newsletter_subscribe()` | present |
| Login, logout, dashboard, saved stories | `account.php`, `saved.php` | present |
| Lost-password request and one-time WordPress reset link | `account.php`, `bd_send_password_reset()` | present |
| Login and reset rate limit per IP | `bd_rate_limited()` | present, basic |
| MFA for any reader who enables it | `blank-desk-guard/includes/mfa.php` | present |
| Login, failure, reset and logout log; login name hashed | `blank-desk-users/includes/login-log.php` | present |
| Email ownership verification at signup | `account.php`, `bd_email_verification_send()` | present; existing readers stay verified |
| Account lockout, CAPTCHA, breached-password check | not built | **gap** |
| Session list and "log out other devices" | not built | **gap** |

### Subscription and entitlement

| Feature | Where | State |
|---|---|---|
| One plan per reader: `free`, `digital`, `premium`, `annual` | user meta `bd_plan` | present |
| Status: `none`, `active`, `expired` | user meta `bd_subscription_status` | present |
| One access function: `bd_reader_access()` | `blank-desk-readers.php` | present |
| One write function: `bd_apply_entitlement()` | `blank-desk-readers.php` | present |
| Stripe checkout and billing portal | `includes/billing.php` | present, test and live config |
| Stripe webhook signature, replay guard, stale-event guard | `includes/billing.php`, `BlankDesk.php` | present |
| Daily Stripe reconcile and manual backfill | `includes/billing.php` | present |
| Multiple levels at once, level groups, trials, proration, coupons, gifts, offline payment records | not built | **gaps** |
| Manual grant, extend and revoke from the Readers screen | `includes/admin.php`, `bd_manual_entitlement_change()` | present; reason required, one audit row |
| Receipt/order history and revenue report | not built | **gap** |
| PayPal or a second gateway | not built | **gap** |

### Paywall

| Feature | Where | State |
|---|---|---|
| Access levels: anonymous, free, expired, paid, staff | `bd_reader_access()` | present |
| Two-paragraph teaser, wall copy, `[bd_wall]` | `includes/wall.php`, `BlankDesk.php` | present |
| Article HTML, excerpt and feed go through the wall | `bd_story_body()`, filters | present |
| No public REST story content route | registered post type has `show_in_rest=false`; editor route is permission-gated | present |
| Cache policy: story pages are not shared-cacheable | `bd_story_cache_policy()`, `template_redirect` | present |
| SEO paywall markup and article schema | `blank-desk-seo` | present |
| Unverified new reader stays on the teaser even with a paid plan | `bd_story_body()`, `[bd_wall]` | present |
| Per-story teaser length, category/tag rules, metering, drip | not built | **gaps** |
| Entitlement in search results | editor search is permission-gated; no public content search | present by absence |

### Newsletter

| Feature | Where | State |
|---|---|---|
| Double opt-in with hashed token | `includes/newsletter.php` | present |
| Token required for public unsubscribe | `bd_newsletter_unsubscribe()` | present |
| Unsubscribe suppression | `bd_newsletter.status` (legacy `bd_newsletter_suppression` read-only fallback) | present |
| Consent ledger for terms and newsletter | `bd_consent` | present |
| Campaign batches, test send, List-Unsubscribe and bounce HMAC | `includes/campaign.php` | present |
| Email change with double confirmation | not built | **gap** |
| Preference centre beyond edition/language | not built | **gap** |

### Privacy and retention

| Feature | Where | State |
|---|---|---|
| WordPress export and erase hooks | `blank-desk-readers.php` | present |
| Verified request before erase | one-time one-hour token, hashed at rest | present |
| Retention policy for audit, jobs, pending newsletter, privacy requests | `includes/retention.php` | present |
| Inactive free-reader anonymisation | `includes/retention.php` | present, off by default |
| Self-service export and erasure from `/account/privacy/` | `account.php`, `bd_privacy_request_mail()` | present; one-time token and owner check |
| Legal review and records of processing | operator task | **open** |

## 2. Paid Memberships Pro benchmark

PMPro facts checked on 2026-12-15 from its own current documentation and pricing page:
<https://www.paidmembershipspro.com/llms.txt>, <https://www.paidmembershipspro.com/pricing/>.
The free core is open source and self-hosted. It includes unlimited levels, recurring payments, Stripe, content
restriction, member and order management, level groups, custom fields and reports. The Standard plan is
$49/month or $499/year and includes all premium add-ons for one site. Thirty add-ons are free; premium add-ons
are not sold individually.

| Capability | PMPro | Custom suite | Decision |
|---|---|---|---|
| Unlimited member levels | core | one plan per reader | add only if the business needs it |
| Several levels per user / level groups | core v3.0+ | no | not needed for one digital plan |
| Recurring Stripe billing | core | adapter present, live run not done | finish live run before selling |
| PayPal / other gateways | free add-on | Stripe only | add a second adapter only with a real need |
| Restrict posts, pages, categories, blocks | core | stories and desks only | add category/tag rules later |
| Teaser / sneak peek | core | first two paragraphs | add per-story length later |
| Member and order management | core | reader list, no orders | add a minimal order record if receipts are needed |
| Manual/offline payments | premium add-on | no | add later if the newsroom takes invoices |
| Email confirmation at signup | premium add-on | newsletter double opt-in only | add account email verification first |
| GDPR export/erase | core privacy tools | present, plus a one-time token | keep; add self-service request UI |
| REST API for membership | core routes | no public content route; editor routes are gated | keep the smaller surface |
| Membership-aware cache | PMPro hosting / rules | no shared story cache; `DONOTCACHEPAGE` and `no-cache` | keep |
| Email marketing integrations | many add-ons | local list and consent | keep one list owner |
| Price | free core; Standard $49/month or $499/year | part of this package | no PMPro licence needed now |

PMPro is a strong benchmark for **workflow breadth**. It is not a drop-in for this codebase. Installing it
would create a second owner for plan, status, orders, restriction and webhook state. That is the one thing the
project rules forbid.

### Decision

Keep `blank-desk-readers` as the only authority for reader subscription state. Take these ideas from PMPro:
manual member grants, email confirmation, order/receipt history, per-story teaser length, category rules and a
simple revenue report. Do not take its tables, its wall, its hooks or its checkout while the custom wall is
active.

If PMPro is ever adopted, it must own **all** subscription state. The custom wall then becomes a read adapter
over PMPro and must not write `bd_plan` or `bd_subscription_status`. Both systems must never run as owners at
the same time.

## 3. One authority: the subscription contract

The invariant is simple:

1. `bd_plan` and `bd_subscription_status` are the only reader subscription facts.
2. `bd_reader_access()` is the only reader of those facts.
3. `bd_apply_entitlement()` is the only writer. It also writes one audit row.
4. Stripe webhook, Stripe reconcile and a future manual grant all call `bd_apply_entitlement()`.
5. A checkout redirect never grants access.
6. A stale or replayed Stripe event never overwrites a newer event.
7. Staff desk access (`bd_memberships`) is not a reader plan and must not be read by the wall.
8. The wall, REST, feed, excerpt, SEO and cache policy must all use the same access result.

Current tests:
- `plugins/blank-desk-readers/tests/live-membership.php` proves HTML, excerpt, feed, REST refusal, cache
  policy and one state home.
- `plugins/blank-desk-readers/tests/live-readers.php` proves registration, login, subscription state,
  newsletter tokens, consent, retention, privacy token and reset-link redaction.
- `plugins/blank-desk-readers/tests/live-stripe.php` proves signature, replay, stale event, customer mapping
  and reconciliation.
- `plugins/blank-desk-readers/tests/live-checkout.php` proves a redirect never grants access.

## 4. Integration map

| Fact | One owner | Consumers | Must not happen |
|---|---|---|---|
| Reader account and email | `wp_users` through readers | users, guard, mail, newsletter | a second account table |
| Reader plan and status | readers, user meta | wall, account, SEO, admin | PMPro or a second plan table |
| Staff desk access | editorial, `bd_memberships` | editorial, automation, ads, media | using a desk membership as a paid plan |
| Newsletter list and confirmation | readers, `bd_newsletter` | distribution, newsletter campaigns, mail | a second subscriber list |
| Newsletter and terms consent | readers, `bd_consent` | newsletter, privacy, audit | a consent flag without a version and time |
| Cookie/statistics/ads/media consent | consent plugin, `bd_cookie_consent` | ads, media, statdesk | loading a gated script before consent |
| Password reset | users + WordPress core key | readers, mail, guard | storing the raw reset link after send |
| Transactional mail | mail plugin | readers, users, guard | a second sender or outbox |
| Campaign mail | newsletter plugin | readers list | using the transactional stream |
| Privacy export/erase | WordPress privacy hooks + readers | users, mail, newsletter | email alone as proof of identity |
| Settings | the plugin that owns the fact | operators | two screens changing one option |

### Newsletter, paywall, user management

- The newsletter list is a subscriber record, not an account. A reader can have an account without the
  newsletter, and a newsletter subscriber can exist without an account.
- A newsletter unsubscribe must never delete the reader account. A reader account deletion must unsubscribe the
  newsletter and clear the consent record.
- The paywall reads only the reader plan. It does not read a newsletter status, a cookie banner choice or a desk
  membership.
- User management owns the login log. It does not own the plan. The plan is not a WordPress role.
- Password reset is an account action. It goes out through the transactional stream, never the newsletter
  stream. After a successful send, the job row keeps no reset link.

### Password reset

Current flow:

1. The reader asks on `/account/lost-password/`.
2. `bd_rate_limited('password_reset', 20, 60, email)` runs first.
3. The same generic answer is returned whether the address exists or not.
4. WordPress creates a one-time key and the mail is queued.
5. The mail runner sends it through the transactional transport.
6. After a successful send, `bd_jobs.payload` is replaced with `{to, redacted:true}`. The raw link is not kept.
7. WordPress marks the key used when the new password is saved.

Keep this flow. Email verification does not block or replace it; a reset still works for an unverified account.
Add: invalidate all sessions after reset, add a password-strength/breached-password check, and send a
"your password changed" notice. Do not add a second reset token in a custom table.

## 5. Security fixes in this pass

| Fix | File | Test |
|---|---|---|
| Public unsubscribe now requires the hashed token; only a server-side caller that already checked the signed one-click MAC can skip it | `includes/newsletter.php`, `includes/campaign.php` | `live-readers.php`: `newsletter-unsubscribe-needs-token` |
| Privacy request now uses a one-time, one-hour token; wrong or missing token refuses; raw token is never stored | `blank-desk-readers.php` | `live-readers.php`: `privacy-request-token-issued`, `privacy-wrong-token-refused`, `privacy-verified-erases` |
| Reset and confirm links are redacted from `bd_jobs` after a successful send | `blank-desk-automation/includes/cron.php` | `live-readers.php`: `reset-link-not-persisted`, `reset-payload-redacted` |
| Story pages declare `DONOTCACHEPAGE` and send no-cache headers | `blank-desk-readers.php` | `live-membership.php`: `cache-policy-no-store` |
| Public story REST is proved closed; editor route is refused anonymously | core registration and automation route | `live-membership.php`: `rest-stories-anonymous-refused`, `rest-core-story-route-absent` |
| Blank display name no longer defaults to the email address | `includes/account.php` | `live-readers.php`: `register-display-name-not-email` |
| New signup gets a hashed, expiring verification token; unverified accounts stay on the teaser and out of public author/user surfaces | `includes/account.php`, `blank-desk-readers.php` | `live-readers.php`: signup verification checks; `live-membership.php`: `unverified-reader-sees-wall`, `unverified-not-in-public-users` |
| Self-service privacy link is owner-scoped and the token is one-time; after a successful send the job payload is redacted | `includes/account.php`, `blank-desk-readers.php`, `blank-desk-automation/includes/cron.php` | `live-readers.php`: privacy page, cross-reader, redaction checks |
| Every settings write has a capability check before its write | settings handlers in the owning plugins | `live-settings-capability.php`: 38 checks |
| Global and desk front pages have distinct labels | core and editorial admin menus | `live-settings-capability.php`: label checks |

These are hardening changes, not a claim of full compliance.

## 6. Data minimisation and anonymity

"Everything anonymous" is not possible for a paid membership or a password reset:

| Data | Why it exists | Can it be anonymous? | Minimum treatment |
|---|---|---|---|
| Email address | login, reset, receipt, newsletter, support | no, but an alias can be used | one address per account; no public display; erase on request |
| Display name | optional greeting | yes | default `Reader`; never default to email |
| Password hash | authentication | no | WordPress hash; never log or export it |
| Plan, status, Stripe customer id | entitlement and billing | no | user meta only; no card data; erase on request |
| Newsletter email and consent | delivery and proof | no | separate from account; token links; retention |
| Login log: user id, hashed login, IP | security and abuse response | partly | hash the login name; consider hashed/truncated IP; 180 days |
| Cookie consent log | proof of choice | yes | no IP, user id, user agent or page; 365 days |
| Audit log target and action | operational accountability | partly | no argument values or secrets; 180 days |
| Job payloads | retry and delivery | partly | no reset/confirm bearer link after send; 30 days |
| Stripe event ids and customer map | replay and linking | no | bounded list; no card data |

Rules:

- Do not collect a real name, phone number, postal address or date of birth unless a legal or payment need is
  proved.
- Keep the account email and the newsletter email as separate facts. A reader can leave the newsletter and keep
  the account.
- Hash or redact identifiers in logs where the purpose does not need the plain value.
- Never put a token, password, reset key or full email body in an audit row.
- Treat backup copies as personal data. After a restore, re-apply deletion records.
- "Anonymous" reading is already the default: no account is needed to read the teaser or the free site.

## 7. Settings inventory

There is no single settings plugin, and there should not be one. Each plugin owns the settings for its own fact.

| Screen | Owner | Storage | Who may change it | Notes |
|---|---|---|---|---|
| Blank Desk | core | schema/health read | `manage_options` | read-only dashboard |
| Directory | core | `bd_editions` | `edit_posts` read | registry view |
| Global front page | core | `bd_front_page` | `manage_options` | global list; separate from desk plans |
| Desk front page | editorial | front plan, `bd_placements` | `edit_posts` + desk scope | per-edition/language plan |
| Editions | editorial | `bd_editions`, `bd_sections` | `manage_options` | duplicate segment and language checks |
| Queue, Issues, Bulk preview | editorial | posts, issues, bulk plan | `edit_posts` + desk scope | workflow, not global settings |
| Migrate | editorial | `bd_import_last_report` | `edit_posts` | migration input |
| Automation | automation | commands, audit | `manage_options` | runner only |
| Presentations | presentations | `bd_presentations` | `edit_posts` + scope | per edition/language |
| Ads | ads | `bd_ad_slots`, `bd_ad_placements`, `bd_ad_txt_lines` | `edit_posts` read; `manage_options` for approval/ads.txt | third-party approval |
| Distribution | distribution | `bd_jobs` | `edit_posts` | approval queue |
| Podcast, YouTube | media | `bd_podcast_*`, jobs | `edit_posts` | upload and approval |
| Readers | readers | user meta, Stripe config | `manage_options` | no price editor yet |
| Reader newsletter | readers | `bd_newsletter`, `bd_campaign_*` | `manage_options` | list and test send |
| Retention | readers | `bd_retention` | `manage_options` | one policy |
| Mail | mail | `bd_mail_settings` | `manage_options` | password is write-only |
| Consent | consent | `bd_consent_settings` | `manage_options` | banner and category texts |
| Newsletter campaigns | newsletter | `bd_nl_*`, `bd_nl_campaign` | `manage_options` | editor and queue |
| Health, MFA, Perf | guard | options, user meta | `manage_options` | security |
| Logins | users | `bd_login_log` | `manage_options` read | no write |
| Activity log | activity | `bd_activity` | `manage_options` read | no write |
| Statistics | statdesk | `bd_statdesk_*` | `manage_options` | counters |
| Background Jobs | scheduler | `bd_sched_items` | `manage_options` | queue |
| SEO | seo | per-story meta | editor with story scope | no global screen |
| Legacy compatibility | compat | `bd_compat_runs` | `edit_posts` | migration |

Settings status:

1. The two front-page screens are labelled "Global front page" and "Desk front page". Their data stays
   separate. Done.
2. The Readers screen has no price/level editor. Prices are config. This is not built.
3. Every settings write checks both nonce and capability; the live capability test refuses a subscriber.
   Done.
4. Do not add a global settings plugin. It would create a second owner.

## 8. What to add next

### P0 — finish before charging anyone

- Live Stripe mode run with real test clocks and a real webhook; prove failed payment, cancellation and
  recovery. This is the only remaining P0 item.

Implemented P0 items:
- Manual grant, extend and revoke, through `bd_apply_entitlement()` with a required reason and one audit row.
- Email verification at signup with a one-time hashed token; unverified readers stay on the teaser.
- Self-service privacy export and erasure at `/account/privacy/`, with a one-hour token and owner check.
- Settings capability audit: every settings handler refuses a subscriber, with live child-process checks.
- Distinct labels: "Global front page" and "Desk front page".

### P1 — useful for a paid newsroom

- Receipt/order record and a small revenue report.
- Per-story teaser length and category/tag wall rules.
- Password change notice, session invalidation and breached-password check.
- Newsletter preference centre: edition, language, pause, delete.
- Login abuse controls: combine IP and hashed account, add CAPTCHA or Cloudflare Turnstile.

### P2 — only if the business needs it

- Multiple levels or level groups, upgrade/downgrade with proration.
- Trials, grace period, dunning, coupons, gifts, group seats.
- PayPal or a second gateway behind the same `BillingAdapter`.
- Drip content and metered paywall.
- External email service; keep this list as the owner and sync one way.

### Do not add

- A second membership plugin that owns plan, order, restriction or webhook state.
- A second subscriber list.
- A second password-reset token store.
- A second cache of reader access.

## 9. Open decisions for the operator

1. Does the business need more than one paid level or several levels per reader? If no, keep one plan.
2. Is a receipt or invoice required? If yes, add a minimal order record owned by readers.
3. Is the newsletter list allowed to require an account? If no, keep it separate.
4. Will paid readers be allowed to stay anonymous to the newsroom? Stripe still needs a billing identity; state
   the minimum publicly.
5. Is the legal basis for the login IP log documented? If not, shorten retention or hash the IP.

## Sources

- PMPro capability list: <https://www.paidmembershipspro.com/llms.txt> (read 2026-12-15)
- PMPro pricing: <https://www.paidmembershipspro.com/pricing/> (read 2026-12-15)
- PMPro caching guidance: <https://www.paidmembershipspro.com/documentation/advanced/caching>
- WordPress privacy documentation: <https://wordpress.org/documentation/article/wordpress-privacy>
- WordPress plugin privacy handbook: <https://developer.wordpress.org/plugins/privacy>
- OWASP Forgot Password Cheat Sheet: <https://cheatsheetseries.owasp.org/cheatsheets/Forgot_Password_Cheat_Sheet>
- OWASP Email Validation and Verification Cheat Sheet:
  <https://cheatsheetseries.owasp.org/cheatsheets/Email_Validation_and_Verification_Cheat_Sheet>
