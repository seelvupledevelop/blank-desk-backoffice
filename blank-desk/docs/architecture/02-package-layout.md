# 02 Package Layout

Prefix `bd_`. REST `blank-desk/v1`. Namespace `EclecticEdition\BlankDesk`.

| Plugin | What it really does now | What it does not do |
|---|---|---|
| blank-desk-core | Editions registry (Global + 36-city local roster + country/city directory), sections registry, URL builder and resolver, `bd_story` type, article routing, redirects on route change, canonical guard, audit schema, story translations, local appearance of Global stories, Directory screen and `/directory` REST route | no admin editors for content |
| blank-desk-editorial | Desk ACLs, workflow guard, approval bound to revision hash, issues table and services, placements table (schema only), persisted bulk plan and execute, the four desk admin screens | no front-page editor, no drag and drop, no media screen |
| blank-desk-automation | Scoped REST routes, idempotency store, HMAC webhook intake, job lookup with a desk or owner check, real cron runner (`bd_cron_run`), health, `/ai` commands that run a fixed mapped handler | no Cowboy client or session; Stripe events are handed to the readers adapter, not handled here; no live campaign sender |
| blank-desk-seo | Canonical, hreflang, NewsArticle schema with `isAccessibleForFree` and paywall `hasPart`, robots, core sitemaps, news sitemap, social preview metadata (og + twitter) | no IndexNow, no automatic image generation |
| blank-desk-readers | Accounts, login, dashboard, cookie preferences (theme, language, edition, local/Global mix), saved articles, paywall, newsletter list and consent, SMTP mail, retention, privacy export and erase, Readers/Newsletter/Retention screens, Stripe test-mode webhook adapter for entitlements, `/saved` REST route | no Checkout or Portal session creation; live Stripe not run |
| blank-desk-ads | Consent-aware campaign selection from the `bd_ad_campaigns` option | no slot renderer, no ads.txt, no house-ad marking |
| blank-desk-distribution | Share links, social job queue, newsletter job queue, the `bd_jobs` table, a cron consumer that marks jobs done | no sending, no retries, no external provider ids |
| blank-desk-media | Podcast upload with audio metadata and transcript, show and episode feeds, video consent embed, YouTube OAuth state and mock processor, private upload job queue, separate public-approval decision | no live YouTube upload without your OAuth credentials (media rights live on stories in editorial) |
| blank-desk-guard | `bd_audit()` writer (returns false on a failed insert and sets `bd_audit_last_error`), login-failure, rate-limit and REST 403 audit rows, the Health screen with the audit failure warning, MFA (TOTP + recovery codes, enforced on REST too), break-glass links | no credential store, no firewall |
| blank-desk-compat | 99 legacy `change_*` helpers, 30 legacy shortcodes, a preserved/replaced/retired inventory and dry-run/apply/verify/rollback migration functions | optional market modules stay optional, so their retired helpers return empty |
| blank-desk-activity | One activity log table `bd_activity` with `bd_activity_record()`, `bd_activity_log()`, `bd_activity_recent()`, `bd_activity_totals()`, its own admin screen and a retention purge; event names are normalised and unknown keys are dropped | does not write the audit trail and does not store the same event twice |
| blank-desk-users | Login log table `bd_login_log` with `bd_users_record()` on login, failure, password reset and logout, a SHA-256 hash of the login string, `bd_users_recent()`, `bd_users_counts()`, `bd_users_fail_count()`, an admin screen, an export by email and a retention purge | no password store, no user editing beyond the log |
| blank-desk-newsletter | Campaign table `bd_nl_campaign`, list definitions and counts, `bd_nl_save()`, `bd_nl_morning_plan()` and `bd_nl_morning_queue()`, which writes one `newsletter` job through `bd_queue_job()` with an `edition:language` target | no sending and no provider; the worker lives in `blank-desk-automation` |
| blank-desk-presentations | Front-page presentation settings per edition and language (`bd_presentations`): leads, carousel order, grids, quote style, drop caps, image placement, animation presets; admin screen and REST shared by people and Hermes | no renderer; stores choices for the theme |

The package ships 18 plugins and 22 `bd_*` tables. Each plugin is its own folder and can be sold separately (`Plugin/Wordpress-Plugins/`). One system of record per feature. No two plugins own the same workflow.
Reader entitlements live in user meta, written by `bd_apply_entitlement()` in `blank-desk-readers`; there is no billing plugin and no subscriptions table.

The map from old modules to new owners, and their status, is in `docs/legacy-compatibility.md`.
