# 02 Package Layout

Prefix `bd_`. REST `blank-desk/v1`. Namespace `EclecticEdition\BlankDesk`.

| Plugin | What it really does now | What it does not do |
|---|---|---|
| blank-desk-core | Editions and sections registries, URL builder and resolver, `bd_story` type, article routing, redirects on route change, canonical guard, audit schema | no admin editors for content |
| blank-desk-editorial | Desk ACLs, workflow guard, approval bound to revision hash, issues table and services, placements table (schema only), persisted bulk plan and execute, the four desk admin screens | no front-page editor, no drag and drop, no media screen |
| blank-desk-automation | Scoped REST routes, idempotency store, HMAC webhook intake, job lookup with a desk or owner check, real cron runner (`bd_cron_run`), health, `/ai` commands that run a fixed mapped handler | no Cowboy client or session; Stripe events are handed to the readers adapter, not handled here; no live campaign sender |
| blank-desk-seo | Canonical, hreflang, NewsArticle schema, robots, core sitemaps and the news sitemap | no IndexNow, no social cards beyond og:url, og:title |
| blank-desk-readers | Accounts, login, dashboard, cookie preferences, paywall, newsletter list and consent, SMTP mail, retention, privacy export and erase, Readers/Newsletter/Retention screens, Stripe test-mode webhook adapter for entitlements | no Checkout or Portal session creation; live Stripe not run; no saved-story feature |
| blank-desk-ads | Consent-aware campaign selection from the `bd_ad_campaigns` option | no slot renderer, no ads.txt, no house-ad marking |
| blank-desk-distribution | Share links, social job queue, newsletter job queue, the `bd_jobs` table, a cron consumer that marks jobs done | no sending, no retries, no external provider ids |
| blank-desk-media | Podcast RSS from `bd_podcast_episodes`, video consent embed, YouTube OAuth state and mock processor, upload job queue | no live upload without your OAuth credentials (media rights live on stories in editorial) |
| blank-desk-guard | `bd_audit()` writer (returns false on a failed insert and sets `bd_audit_last_error`), login-failure, rate-limit and REST 403 audit rows, the Health screen with the audit failure warning, MFA (TOTP + recovery codes, enforced on REST too), break-glass links | no credential store, no firewall |
| blank-desk-compat | Two `change_*` shims (`change_newspaper_url`, `change_front_plan`) and a `[bd_story]` shortcode | no importer, no dry run, no rollback |
| blank-desk-activity | One activity log table `bd_activity` with `bd_activity_record()`, `bd_activity_log()`, `bd_activity_recent()`, `bd_activity_totals()`, its own admin screen and a retention purge; event names are normalised and unknown keys are dropped | does not write the audit trail and does not store the same event twice |
| blank-desk-users | Login log table `bd_login_log` with `bd_users_record()` on login, failure, password reset and logout, a SHA-256 hash of the login string, `bd_users_recent()`, `bd_users_counts()`, `bd_users_fail_count()`, an admin screen, an export by email and a retention purge | no password store, no user editing beyond the log |
| blank-desk-newsletter | Campaign table `bd_nl_campaign`, list definitions and counts, `bd_nl_save()`, `bd_nl_morning_plan()` and `bd_nl_morning_queue()`, which writes one `newsletter` job through `bd_queue_job()` with an `edition:language` target | no sending and no provider; the worker lives in `blank-desk-automation` |

One system of record per feature. No two plugins own the same workflow.
Reader entitlements live in user meta, written by `bd_apply_entitlement()` in `blank-desk-readers`; there is no billing plugin and no subscriptions table.

The map from old modules to new owners, and their status, is in `docs/legacy-compatibility.md`.
