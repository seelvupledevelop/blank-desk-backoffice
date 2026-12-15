# 03 Data Model

Use WordPress posts, revisions, users, usermeta and options first. A custom table exists only where a constraint or an index earns it.

## The 22 tables, and what really writes them
| Table | Owner | Written by | State |
|---|---|---|---|
| `bd_story_meta` | core | nothing | schema only |
| `bd_redirects` | core | `bd_record_route()` on story save | in use |
| `bd_audit` | core (schema), guard (`bd_audit()`) | every service action, mail send, retention run, failed login (`login_failed`), rate-limit hit (`rate_limited`, target `rate:<bucket>`), REST 403 (`denied`, target `rest:<route>`) | in use; a failed insert sets option bd_audit_last_error and shows on Health |
| `bd_activity` | activity | `bd_activity_record()` on story save, trash, media add, front page save; `bd_activity_log()` kept for old callers | in use (BD-701, owner moved from readers) |
| `bd_login_log` | users | `bd_users_record()` on login, failure, password reset, logout; login name is a SHA-256 hash | in use (BD-702) |
| `bd_nl_campaign` | newsletter | `bd_nl_save()` drafts, `bd_nl_morning_queue()` marks one queued; subscribers stay in `bd_newsletter` | in use (BD-707) |
| `bd_memberships` | editorial | `bd_seed_memberships()`, `bd_desk_seed_admin_memberships()` | in use |
| `bd_placements` | editorial | nothing; read by `change_front_plan()` | schema only |
| `bd_ad_placements` | ads | Ads screen and `bd_ad_placement_save()`, read on render by `bd_ad_placement_for()` | in use (BD-601) |
| `bd_issues` | editorial | Issues screen, `bd_issue_create()`, `bd_issue_set_status()` | in use |
| `bd_jobs` | distribution | social queue, newsletter queue, YouTube queue, mail outbox, bulk plans | in use |
| `bd_idempotency` | automation | `bd_idem_put()` from REST create | in use |
| `bd_newsletter` | readers | subscribe, confirm, unsubscribe, retention | in use |
| `bd_consent` | readers | account terms, newsletter consent, unsubscribe | in use |
| `bd_stats` | core | `bd_stats_record()` on one view of a published story; one row per story per day, counters only | in use (BD-608) |
| `bd_cookie_consent` | consent | `bd_consent_save()` and the consent REST route on every saved visitor choice: policy version, allowed categories, time. No IP, no user agent, no user id | in use (blank-desk-consent) |
| `bd_geo_stats` | statdesk | one view row per country, desk, language and day; no IP, no user agent, country from a server-side lookup | in use (blank-desk-statdesk) |
| `bd_heat_stats` | statdesk | one counter per day and hour for the hour-by-day heatmap | in use (blank-desk-statdesk) |
| `bd_mail_log` | mail | `bd_mail_send_stream()` on every send attempt; one row per attempt, no mail body | in use (blank-desk-mail) |
| `bd_sched_items` | scheduler | `bd_sched_enqueue()` on every queued job; `bd_sched_process_item()` records attempts and per-item outcome; Action Scheduler id stored in `as_action_id` | in use (blank-desk-scheduler) |
| `bd_newspaper_layout` | core | `bd_newspaper_put()` writes one row per edition with layout JSON; read by `bd_newspaper_get()` and `bd_newspaper_latest()` | in use (HERMES-001) |
| `bd_presentations` | presentations | `bd_pres_save()` writes one row per edition + language with presentation settings JSON; read by `bd_pres_get_full()` | in use (blank-desk-presentations) |

`bd_jobs` is also the outbox: one row per queued mail with status `sent` or `failed`. There is no separate outbox table. `bd_mail_log` is the delivery log: the audit trail of what was attempted and whether it was sent.

## WordPress storage
- Story: `bd_story` post plus revisions. Text is stored once, in `bd_blocks` and `bd_lead` post meta, never copied into a table.
- Story post meta: `bd_edition`, `bd_language`, `bd_primary_section`, `bd_story_group`, `bd_lead`, `bd_blocks`, `bd_sources`, `bd_approval`, `bd_approved_revision`, `bd_revision`, `bd_review_note`, `bd_old_route`, `bd_noindex`, `bd_local_desks` (local desks where a Global story also appears, no copy), `bd_paywall_status` (open/paid/subscriber/metered; read by SEO paywall markup), `bd_social_image` (social preview image URL), `bd_scheduled_at`, `bd_correction`, `bd_retraction`, `bd_assigned_writer`, `bd_legacy_id`, `bd_compat_run`.
- `bd_editions` option: 39 desks (Global, the 36-city local roster, Italy and Monaco dev desks). Each desk carries `code`, `segment`, `labels`, `languages`, `country`, `city` and optional `primary_language`. Schema 5 (`bd_migrate_v5()`) adds missing roster desks and fills country/city.
- Reader and staff accounts: `wp_users` and `wp_usermeta`. Subscription state is user meta, not a table: `bd_plan`, `bd_subscription_status`, `bd_customer`, `bd_prefs` (theme, language, edition, local/Global `mix`), `bd_saved` (ordered saved story IDs), `bd_last_login`, and Stripe state `bd_stripe_last_event`. Erase deletes `bd_saved` and `bd_prefs`.
- Ads: table `bd_ad_placements` holds one row per ad (desk code in `edition`, language, slot, size, campaign, network, unit, house 0/1, active, weight, `start_at`, `end_at`). `bd_placements` stays the editorial front-page layout table; the names are different features and must not be merged. Options `bd_ad_slots` (older single-slot path), `bd_ad_txt_lines` (the public ads.txt body), `bd_ad_campaigns` (consent-aware selection).
- `bd_stats` (BD-608): `story_id`, `desk`, `language`, `day`, `views`, one row per story per day, unique `(story_id, day)`, indexes `desk_day`, `language_day`, `day_end`. No IP, no user agent, no cookie id, no user id. Retention 90 days (`bd_stats_purge_old()`).
- `bd_mail_log` (blank-desk-mail): `id`, `stream` (transactional or newsletter), `kind` (verification, password_reset, account, receipt, admin, campaign, morning), `to_address`, `subject`, `status` (sent or failed), `error`, `created_at`, indexes `stream_day`, `status_day`, `day_end`. No mail body. Retention 90 days (`bd_mail_purge_old()`). See `docs/mail-plugin.md`.
- `bd_cookie_consent` (blank-desk-consent): `id`, `version` (policy version), `categories` (JSON booleans for functional, statistics, ads, media), `created_at`, index `day_end`. One row per saved choice. No IP, no user agent, no user id, no page. Retention 365 days (`bd_consent_purge_old()`). The choice itself lives in the `bd_consent` cookie. See `docs/consent-plugin.md`.
- `bd_geo_stats` (blank-desk-statdesk): `id`, `country` (two-letter code, `ZZ` unknown), `desk`, `language`, `day`, `views`, unique `(country,desk,language,day)`, indexes `day_end`, `desk_day`. No IP, no user agent, no cookie id. Country comes from a server-side lookup at view time. Retention 90 days (`bd_statdesk_purge_old()`).
- `bd_heat_stats` (blank-desk-statdesk): `id`, `day`, `hour`, `views`, unique `(day,hour)`, index `day_end`. No IP, no user agent. Retention 90 days. See `docs/statdesk-plugin.md`.
- `bd_sched_items` (blank-desk-scheduler): `id`, `item_key` (unique idempotency key), `kind`, `target`, `payload`, `status` (queued, running, done, failed, refused), `attempts`, `max_attempts`, `as_action_id` (Action Scheduler action id), `outcome`, `last_error`, `next_run_at`, `created_at`, `updated_at`. Retention 90 days (`bd_sched_purge_old()`). See `docs/jobdesk-plugin.md`.
- `bd_newspaper_layout` (HERMES-001): `id`, `edition` (date), `layout_json` (longtext), `created_at`, `updated_at`. One row per edition. Unique `edition`. Layout JSON holds position, size, effect, diagram type, currency ticker and quotation. Article text is not stored; it lives in the `bd_story` post. Retention 90 days (`bd_newspaper_purge_old()`).
- Ads: table `bd_ad_placements` has `approval` (`pending`/`approved`/`rejected`), `approved_by`, `approved_at`, plus the slot, unit, window and weight fields. Only approved rows render.
- Jobs: `bd_jobs` holds social posts (`pending_approval` until an operator approves), newsletters, YouTube uploads, webhooks and bulk plans. A YouTube job keeps `privacy=private`; public publication is recorded separately in `payload.public_approval`.
- Service accounts: user meta `bd_service_account=1` and `bd_service_scopes` (a list from `BD_GUARD_SCOPES`). Command audit rows live in `bd_audit` with target `command:<surface>:<command>` and no argument values.
- Compat runs: option `bd_compat_runs` keeps the last 20 migration run logs (created story ids, redirects, errors, status).
- Registries and policy: options `bd_editions` (one record per desk: `code`, `segment`, `labels`, `languages`, and optional `primary_language` — BD-606), `bd_sections`, `bd_home_url`, `bd_schema_version`, `bd_retention`, `bd_retention_last_run`, `bd_privacy_requests` (one-time token hash and expiry), `bd_newsletter_suppression`, `bd_newsletter_subscribers`, `bd_podcast_episodes`, `bd_podcast_shows`, `bd_compat_runs`, `bd_ad_campaigns`, `bd_webhook_secret*`, `bd_webhook_seen`, `bd_wall_copy`, `bd_wall_copy_free`, `bd_stripe_secret_key`, `bd_stripe_webhook_secret`, `bd_stripe_mode`, `bd_stripe_customers`, `bd_stripe_event_ids`, `bd_cron_last_run`, `bd_last_mail_at`, `bd_campaign_batch`, `bd_mail_bounce_secret`, `bd_newsletter_soft_bounce`, `bd_stripe_reconcile_cursor`, `bd_stripe_last_reconcile`, `bd_stripe_last_backfill`, `bd_stripe_prices`, `bd_stripe_currency`.

## Rules
- Stable IDs and unique constraints where the code depends on them (membership user+edition, issue edition+volume+number, newsletter email, idempotency key, redirect from_path).
- One schema version (`bd_schema_version`) with an ordered step per version in `bd_migrate_steps()`; `BD_SCHEMA_TARGET` is what the code expects. Steps are idempotent, run once, never delete paid reader state, and run from `plugins_loaded` (shutdown), the cron runner, the installer seed and the doctor's report. See `docs/upgrade-path.md`.
- Upgrade records: `bd_plugin_versions` (plugin dir => `Version:` header last seen) and `bd_upgrade_log` (last 50 `plugin_version_changed` / `migrated` events with time and schema).
- One authoritative copy of article text.
- Story group links translations. Each variant has its own slug, revision, approval and route.
- No media rights field exists yet. Do not document one until a plugin writes it.

## Not in the database
Payment provider state, campaign sends, YouTube uploads and Cowboy sessions have no tables. Their code does not exist; see `docs/release-report.md`.

- `bd_presentations` (blank-desk-presentations): `id`, `edition`, `language`, `settings` JSON (lead_ids, carousel, grids, quote_style, drop_cap, image_placement, animation), `updated_by`, `updated_at`, unique `(edition, language)`. See `docs/presentations-plugin.md`.
