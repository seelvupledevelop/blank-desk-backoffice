# Activity log (PLAN-001)

Reader and desk actions are recorded in the `bd_activity` table.

- Events: story save/trash/status changes, media add, front-page save, settings save, AI command, admin action clicks and login/logout events.
- Each row: user_id, event, target, description, desk, context, ip, created_at. Option values, passwords and tokens are never stored.
- Retention: `bd_activity_retention_days` (default 180 days); `bd_activity_maybe_purge()` runs at most once a day and `bd_activity_purge()` deletes older rows.
- Admin view: use `bd_activity_recent($limit)`, REST `GET /blank-desk/v1/activity` or query `bd_activity` directly.
- No PII beyond user_id and IP. No passwords or tokens are stored.

## Settings save policy

The `updated_option` hook writes one `settings_saved` event only for real operator settings. Only the option name is stored, never the value. `bd_activity_option_is_internal()` keeps operational state out of the activity log:

- caches and telemetry: `bd_perf_ring`, `bd_perf_last`, `bd_cwv_log`, `bd_front_pair_v1`, `bd_campaign_batch`;
- queues and requests: `bd_privacy_requests`, `bd_nl_morning_job_*`, `bd_nl_morning_last_*`, `bd_nl_morning_*`;
- purges, runs and retries: `*_last_run`, `*_last_purge`, `*_purged_at`, `bd_stripe_last_reconcile`, `bd_stripe_last_backfill`, `bd_stripe_reconcile_cursor`;
- seeds, schemas and versions: `*_schema`, `*_version`, `bd_seeded_v1`, `bd_jobs_table_v*`, `bd_consent_applied_policy_version`, `bd_core_audit_index_v1`;
- legacy/migrated maps and logs: `bd_stripe_customers`, `bd_stripe_outcomes`, `bd_stripe_event_ids`, `bd_newsletter_suppression`, `bd_newsletter_soft_bounce`, `bd_mail_fake_outbox`, `bd_compat_runs`, `bd_upgrade_log`, `bd_plugin_versions`, `bd_webhook_seen`.

Real settings such as `bd_retention`, `bd_editions`, `bd_sections`, `bd_consent_settings`, `bd_ad_campaigns`, mail/Stripe settings and feature options still write one `settings_saved` row. Tests: `plugins/blank-desk-activity/tests/live-activity-plugin.php` checks an internal option adds 0 rows and a real setting adds 1 row.
