# 12 Delivery Stages

Status as of 2026-12-14. A stage is done only when its checks pass on both installs.

1. Audit, research, seeds for Global, Rome, Brussels. Clean staging. **Done.**
2. Routes, stories, revisions, search, memberships, approvals, issues. Hermes end to end. **Done.**
3. Webhooks, bulk, blocks, redirects, SEO, feeds. **Partly done:** bulk plan and execute, blocks, redirects, SEO, sitemaps and podcast feed work. The `/ai` routes now run a fixed mapped command and write one audit row per call (AI-001). Cowboy is absent.
4. Readers, entitlements, privacy, ads, distribution, podcast, video. **Partly done:** accounts, paywall, cookie preferences, newsletter double opt-in with real mail, retention, privacy, desk screens, podcast and video consent work. Entitlements are user meta. `BillingFake` is the CI adapter. A Stripe test-mode adapter exists (webhook, checkout, portal) but there is no live payment provider. The campaign sender exists and sends by real cron. Ads select a campaign and render nothing.
6. Backup plugin SafeDesk: full backup, schedule, restore, missing plugin list. **Built 2026-12-15.** Design: `17-backup-restore.md`. Plan: `docs/backup-restore-plan.md`.
5. Migration, restore rehearsal, release pack, production checklist. **Partly done:** restore rehearsal and release zips work. There is still no migration importer (compat is URL shims only). The runbook has a Going to production section with the steps that remain.

After each stage: run the tests, and write the real numbers in the main changelog.
