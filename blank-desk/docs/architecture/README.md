# Architecture Docs — Index

Read in order:
00-overview.md
01-system-boundaries.md
02-package-layout.md
03-data-model.md
04-routing.md
05-workflow-permissions.md
06-hermes-api.md
07-seo-distribution.md
08-readers-billing-privacy.md
09-ads-newsletter-social-media.md
10-security-ops.md
11-migration-compat.md
12-delivery-stages.md
13-acceptance-tests.md
14-readers-accounts-gdpr.md
15-admin-screens.md
16-membership-suite.md

Other docs in `docs/`:

| File | What it holds |
|---|---|
| `architecture.md` | Short architecture rules: namespace, `bd_` prefix, REST namespace, one system of record per feature. |
| `route-contract.md` | The working URLs, checked over HTTP, with status codes and canonical shapes. |
| `permission-matrix.md` | Who may do what: writer, section editor, chief editor, network admin. |
| `operator-runbook.md` | Fresh install, doctor, restore, rollback, cron, and the steps that need production keys. |
| `release-report.md` | What exists, what is tested, and the real counts for this release. |
| `upgrade-path.md` | How a desk moves to a new release and keeps paid reader state. |
| `webhooks.md` | The webhook route, HMAC check, and how an event becomes an intake row. |
| `activity-log.md` | Reader login and logout activity in `bd_activity`. |
| `perf-log.md` | Per-request performance in `bd_perf_last` and the `bd_perf_ring` buffer. |
| `membership-wall.md` | How a story is gated for readers, and what the wall reads. |
| `architecture/16-membership-suite.md` | PMPro benchmark, one-authority contract, integration map, privacy limits and settings inventory. |
| `ads-social.md` | Ad slots, house ads, newsletter and social sends. |
| `frontpage-media.md` | The front page editor and the media rights fields. |
| `cowboy.md` | Cowboy / Hermes readiness. The client itself is external. |
| `legacy-compatibility.md` | The `change_*` inventory and legacy shortcodes. |
| `research-and-decisions.md` | Candidate libraries and services, with the source and the decision. |
