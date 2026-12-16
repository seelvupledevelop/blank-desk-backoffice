# Hermes AI Command Map

This file is `docs/hermes-command-map.md` in `blank-desk-backoffice/blank-desk`.
The plugin README is `README.md` in the same folder.

Hermes AI (and the MCP server) can only do what the command registry exposes.
This map lists every feature, the commands that exist, and what is still missing.
Read first, then plan, then write. Destructive tools need `confirm=true`.
Any tool accepts `dry_run=true` to preview without changing anything.

- New on 2026-12-16: 30 commands (23 Hermes + 7 Grid Elements). See
  `docs/operator-release-notes-2026-12-16.md` for the operator guide.
- Older 71 commands: see `docs/operator-command-notes.md` for the operator notes
  by group (inputs, steps, audit rows and errors).
- Generated from the command schema (do not edit by hand): `docs/command-reference.md`
  (all commands) and `docs/mcp-tools.md` (all MCP tools). Run
  `sh scripts/generate-command-docs.sh` after a command change. Check-all fails when
  these files or `schemas/commands.json` are out of date.

## Before you call

- Read `docs/command-do-dont.md` for the exact DO and DON'T rule of every command.
- Read `docs/newsroom-ai-skills-research.md` for the professional rules behind the skills.
- Install all Hermes roles, unlimited daily jobs (0 = no cap), 24 skills and MCP config with `sh install-hermes.sh`.

## How to call

- Hermes admin: `POST /blank-desk/v1/ai` with `command` and `params`.
- Catalog: `GET /blank-desk/v1/ai/catalog` (all commands + schemas).
- MCP: `POST /blank-desk/v1/mcp` (JSON-RPC 2.0, `Authorization: Bearer <key>`).
- Slash aliases (admin): `/ai editorial search-stories`, `/ai publishing bulk-publish`, etc.

Command kinds: `read` (no change), `write` (changes data), `plan` (writes a plan only),
`destructive` (needs `confirm=true`).

## Coverage summary

- Full read coverage: every plugin has at least one read/status command.
- Write coverage: every feature has at least one write/read-write command (HG-200..HG-215).
  Stories, ads, paywall, media, consent, mail, social, newsletter, front page, newspaper
  layout/versions, editions, plugins, SEO, redirects, readers, newsdesk, market, wire, series,
  blocks, presentations, compat migration, backup, jobs and StatDesk all have write commands.
- Command count: 124 commands in the registry (117 base + 7 Grid Elements).

## Map by feature

### Core and desk setup
- `site-status` (read) — health, schema version, edition count, audit rows, jobs, cron.
- `desk-directory` (read) — Global desk and every local city desk: code, country, city, languages.
- `get-editions` (read) — all editions.
- `save-editions` (write) — save editions (country, city, roster, languages).
- `list-memberships` (read) — list desk memberships: user, desk, role, languages and sections. No e-mail addresses.

### Stories (editorial)
- `search-stories` (read) — search stories the caller may read.
- `create-draft` (write) — create one draft story. Never publishes.
- `propose-revision` (write) — propose a new revision.
- `bulk-approve` (plan) — plan an approval for a list of stories (plan only).
- `bulk-publish` (plan) — plan a publish for a list of stories (plan only).
- `bulk-move-section` (write) — move a list of stories to one section.
- `plan-front-page` (plan) — check which stories may go on the front page.
- `approve-story` (write, builtin) — approve one story by ID.
- `publish-story` (write, builtin) — publish one approved story by ID.
- `execute-plan` (destructive, builtin) — run a saved bulk approve or publish plan.
- `find-duplicate-stories` (read) — find duplicate stories.
- `list-revisions` (read) — list revisions of a story.
- `headline-ab` (read) — read headline A/B variants, clicks, winner and totals for one story or recent stories.
- `comment-queue` (read) — read comment moderation queue with author name, text, status and counts. No e-mail or IP addresses.

### Front page and newspaper layout
- `get-global-front-page` (read, builtin) — read Global desk front-page list.
- `save-global-front-page` (write, builtin) — save Global desk front-page list (story IDs).
- `get-newspaper-layout` (read, builtin) — read newspaper layout for one edition or latest.
- `save-newspaper-layout` (write, builtin) — save newspaper layout for one edition.
- `list-layout-versions` (read) — list saved layout versions for one edition (newest first).
- `restore-layout-version` (destructive) — restore one saved layout version; writes a new version row. Needs `confirm=true`.
- `front-page-placements` (read) — list front-page placement slots: desk, language, slot, story IDs, layout and schedule.

### Grid Elements (blank-desk-grid)
- `grid-list` (read, grid:read) — list grids: key, title, surface, version.
- `grid-worksheet` (read, grid:read) — grid worksheet: cells A1..F4, elements, element types, sections, stories with pin marks, ad cells.
- `grid-plan` (plan, grid:plan) — plan grid operations (pin by article or section, carousel, list, widget, move, resize, remove). Writes nothing.
- `grid-autoplan` (plan, grid:plan) — plan a layout from a brief (top_story, section, story_count, ad_cells). Writes nothing.
- `grid-apply` (write, grid:write) — apply operations or a full layout with a note; saves a new version, returns summary and changed cells. `draft=true` plans only.
- `grid-create` (write, grid:write) — create an empty grid.
- `grid-restore` (write, grid:write) — restore one saved version as a new version.
- Scopes: `grid:read`, `grid:plan`, `grid:write`. Guard falls back to stories:read, stories:plan, front:write when a new scope is not listed.
- Hermes webhook: `POST /wp-json/blank-desk/v1/grid-webhook`, HMAC-SHA256 in `x-signature` over the raw body (secret `bdg_webhook_secret`, then `bd_webhook_secret_grid`, `bd_webhook_secret_hermes-grid`, `bd_webhook_secret`). Body `{"command":"grid-apply","params":{"key":"front","operations":[...],"note":"..."}}`. Actor: option `bdg_webhook_user`, else first administrator. Replay guard on body hash. Outbound event: `grid.updated`.

### AI Desk (blank-desk-ai-desk)
- `list-ai-roles` (read, ai:read) — list AI worker roles with level, desk, allowed commands, limits and active flag.
- `get-ai-role` (read, ai:read) — read one AI worker role by role_key.
- `save-ai-role` (write, ai:write) — create or update one AI worker role. Partial input keeps the other fields.
- `list-ai-skills` (read, ai:read) — list AI skills in the WordPress skill registry.
- `get-ai-skill` (read, ai:read) — read one AI skill by skill_key.
- `save-ai-skill` (write, ai:write) — create or update one skill entry in the WordPress skill registry.
- `sync-ai-skills` (write, ai:write) — upsert a list of skills sent by Hermes.
- `list-ai-jobs` (read, ai:read) — list AI Desk jobs with state, role, skill, command and timestamps.
- `get-ai-job` (read, ai:read) — read one AI Desk job by job_id.
- `submit-ai-job` (write, ai:write) — submit one job for an AI role and skill. Use `target_command` for the command to run.
- `approve-ai-job` (write, ai:approve) — approve one awaiting AI Desk job and run its command as the approver.
- `reject-ai-job` (write, ai:approve) — reject one awaiting AI Desk job. The command never runs.
- `get-ai-audit` (read, ai:read) — read AI Desk audit rows with filters.
- Webhook: `POST /wp-json/blank-desk/v1/ai-desk/webhook`, HMAC-SHA256 in `x-signature`, optional `x-timestamp` within 300 seconds, secret `bd_ai_webhook_secret` (falls back to `bd_webhook_secret_ai`, `bd_webhook_secret_hermes`, `bd_webhook_secret`). Reads: `GET /ai-desk/jobs/{id}`, `GET /ai-desk/roles`, `GET /ai-desk/skills`. Outbound event: `ai.job_updated`.

### Story importance (blank-desk-story-importance)
- `get-story-importance` (read, importance:read) — read score, tier, reasons, popup flag and homepage weight for one story.
- `set-story-importance` (write, importance:write) — save tier, score, reasons, evidence, popup flag, popup expiry and homepage weight for one story. Partial input keeps the other fields.
- `list-important-stories` (read, importance:read) — list stories by desk, language, tier, minimum score, popup flag and time window.
- `clear-story-importance` (destructive, importance:write) — remove the saved importance record for one story. Needs `confirm=true`.
- Webhook event: `story.importance_changed`.

### Breaking popup (blank-desk-breaking-popup)
- `list-popup-queue` (read, popup:read) — list popup requests by desk, language, tier and state; pending or history filters.
- `request-popup` (write, popup:write) — request a popup for one published story; enters the editor queue, or auto-approves a level A breaking request when the desk rule allows.
- `cancel-popup` (write, popup:write) — cancel one pending or approved request by popup_id, or the active request for story_id.
- `get-popup-settings` (read, popup:read) — read global popup rules and the effective rules for one desk.
- `save-popup-settings` (write, popup:write) — save per-desk or global rules; partial input keeps other fields.
- `preview-popup` (read, popup:read) — build preview fields and HTML for one story without a queue request.
- Webhook events: `popup.requested`, `popup.shown`, `popup.dismissed`. Reader events arrive on public `POST /wp-json/blank-desk/v1/breaking-popup/event` for approved popups only.

### Ads
- `propose-placement` (write) — propose an ad placement (waits for operator approval).
- `list-ad-placements` (read) — list ad placements, slot registry, ads.txt body.
- `approve-placement` (write, operator) — approve one pending ad placement creative.
- `reject-placement` (write, operator) — reject one ad placement creative.

### Readers and paywall
- `propose-paywall` (write) — propose a paywall state for one story.
- `readers-summary` (read) — reader summary.
- `reader-set-status` (write) — set one reader status (paid, free, expired) through the entitlement path.
- `list-referrals` (read) — referral totals and top referrers. No e-mail addresses, codes or links.
- `dunning-status` (read) — failed-renewal dunning states, schedule, counts and due retries. No e-mail addresses.
- `list-privacy-requests` (read) — privacy request records with masked e-mail. No tokens or token hashes.

### Media
- `queue-youtube-upload` (write) — queue a private YouTube upload job.
- `media-status` (read) — media status.
- `queue-media-upload` (write) — queue one media attachment upload job (no bytes sent).
- `media-rights-set` (write) — set the rights state and optional licence of one attachment.

### Distribution and social
- `queue-post` (write) — queue one social post for a published story.
- `queue-newsletter` (write) — queue the edition newsletter.
- `draft-newsletter` (write) — draft or edit one newsletter campaign (never sends).
- `queue-morning-mail` (write) — queue the morning mail.
- `list-social-jobs` (read) — list social jobs.

### Newsletter
- `newsletter-status` (read) — newsletter status.

### Editorial
- `editorial-queue` (read) — editorial queue.
- `list-issues` (read) — list issues.
- `list-corrections` (read) — list corrections.
- `list-editorial-templates` (read) — list editorial templates.
- `editorial-calendar` (read) — editorial calendar.
- `list-flags` (read) — list flags.
- `list-crowdfund` (read) — list crowdfund entries.

### SEO
- `seo-status` (read) — SEO status.
- `seo-settings-save` (write) — save canonical base, hreflang, sitemap and draft noindex flags.

### Compatibility and migration
- `list-compat-runs` (read) — list compat runs.
- `migration-status` (read) — migration status.
- `run-migration` (destructive) — apply legacy rows into stories and redirects. Needs `confirm=true`; supports `dry_run=true`.

### Redirects
- `list-redirects` (read) — list redirects.
- `create-redirect` (write) — create or replace one redirect and refresh the map.

### Presentations
- `get-presentations` (read) — read presentations.
- `save-presentation` (write) — save presentation settings for one edition and language.

### Series
- `list-series` (read) — list series.
- `save-series` (write) — create or update one series (name, slug, cover, order).

### Blocks
- `blocks-status` (read) — blocks status.
- `save-blocks-settings` (write) — save block look, switched-off block list or tape place.

### Activity and audit
- `activity-tail` (read) — recent activity log.
- `audit-tail` (read) — audit log tail.
- `login-log` (read) — login/auth event log.

### Users and auth
- (covered by login-log and readers-summary)

### Mail
- `mail-status` (read) — mail stream status.
- `queue-transactional-mail` (write) — queue one transactional email job (no real send by the command).

### Consent
- `consent-status` (read) — consent status.
- `consent-settings-save` (write) — save consent banner and category text settings.
- `consent-purge` (destructive) — delete old consent log rows. Needs `confirm=true`.

### Newsdesk (local news pipeline)
- `newsdesk-status` (read) — newsdesk status.
- `run-newsdesk` (write) — trigger one desk for one day.

### Market
- `market-status` (read) — market status.
- `market-refresh` (write) — clear cached market answers and record refresh time.

### Wire
- `wire-status` (read) — wire status.
- `wire-refresh` (write) — clear cached rates/weather answers and record refresh time.

### StatDesk (statistics)
- `site-stats` (read) — views, desks, languages, geo, heat, most read stories.
- `statdesk-refresh` (write) — recompute the last-30-day summary cache.

### Guard and security
- `security-status` (read) — security status.

### Backup
- `list-backups` (read) — list backups.
- `trigger-backup` (destructive) — create one site backup now. Needs `confirm=true`.

### Jobs and scheduler
- `list-jobs` (read) — automation job queue.
- `list-job-queue` (read) — JobDesk background queue.
- `cancel-job` (write) — cancel one queued, running or failed job item.
- `retry-job` (write) — retry one failed, refused or cancelled job item.

### Webhooks
- `list-webhooks` (read) — list webhook endpoints.
- `list-failed-deliveries` (read) — list failed deliveries.
- `replay-delivery` (write) — replay one failed delivery.

### Plugins
- `list-plugins` (read, builtin, admin) — list installed plugins.
- `set-plugin-state` (destructive, builtin, admin) — activate or deactivate one plugin.

## Closed gaps (HG-200..HG-215)

All 16 feature groups now have a write command:

1. SEO — `seo-settings-save`.
2. Readers — `reader-set-status`.
3. Media — `queue-media-upload`, `media-rights-set`.
4. Consent — `consent-settings-save`, `consent-purge`.
5. Mail — `queue-transactional-mail`.
6. Newsdesk — `run-newsdesk`.
7. Market — `market-refresh`.
8. Wire — `wire-refresh`.
9. Series — `save-series`.
10. Blocks — `save-blocks-settings`.
11. Presentations — `save-presentation`.
12. Redirects — `create-redirect`.
13. Compatibility/migration — `run-migration`.
14. Backup — `trigger-backup`.
15. Jobs — `cancel-job`, `retry-job`.
16. StatDesk — `statdesk-refresh`.

## Plugins with full coverage (read + write + plan)

- Stories, Ads, Paywall, Readers, Media, Consent, Mail, Social, Newsletter, Front page,
  Newspaper layout and versions, SEO, Redirects, Editions, Plugins, Webhooks (replay),
  Newsdesk, Market, Wire, Series, Blocks, Presentations, Compat migration, Backup, Jobs, StatDesk,
  Grid Elements (list, worksheet, plan, autoplan, apply, create, restore, webhook), Breaking Popup
  (queue, request, cancel, settings, preview).

## Repository and handoff

- GitHub repo: `seelvupledevelop/blank-desk-backoffice`, remote `origin` = `https://github.com/seelvupledevelop/blank-desk-backoffice.git`.
- Branch: `main`, tracks `origin/main`. Local worktree may have changes not yet committed or pushed. No push or deploy is part of this map.
- CI workflow: `.github/workflows/ci.yml` runs on push with `bash blank-desk/scripts/ci-local.sh --report reports/check-all-ci-github.txt` from the repo root.
- Local checks: `bash blank-desk/scripts/ci-local.sh`, `bash blank-desk/scripts/ci-test.sh`, `bash blank-desk/scripts/check-all.sh --both --install`.
- Command catalog: `blank-desk/plugins/blank-desk-automation/schemas/commands.json` (`count: 101`, `catalog_endpoint: /blank-desk/v1/ai/catalog`). It is generated from `bd_hermes_command_registry()` by `scripts/generate-command-docs.php`; there is no second catalog at the suite root.
- Docs: `blank-desk/docs/hermes-command-map.md` (this map), `blank-desk/docs/operator-release-notes-2026-12-16.md` (30 new commands and the confirm rule), `blank-desk/docs/operator-command-notes.md` (older 71 commands by group), `blank-desk/docs/command-reference.md` and `blank-desk/docs/mcp-tools.md` (generated), `blank-desk/docs/skills.md`, `blank-desk/docs/architecture/06-hermes-api.md`, `blank-desk/docs/mcp-server.md`.

## Grid Elements theme check (GRID-010, 2026-12-16)

- Checked page: published page using template `bdg-page-grid`
  (`blank-desk/plugins/blank-desk-grid/templates/page-grid.php`) with the
  `bdg/grid` block (`key` = `front`).
- Themes: `ipsum`, `twentytwentythree`, `twentytwentyfour`, `twentytwentyfive`
  (bundled block themes in the plain WordPress stack).
- Widths: desktop 1280px, tablet 768px, mobile 390px.
- Result: all 12 combinations render 17 elements, columns 4 / 2 / 1 by width,
  0 overlaps, 0 elements off screen, no page horizontal overflow; grid width
  375px at 390px viewport. Template class `page-template-bdg-page-grid` is
  present. No grid console errors.
- Grid assets and tests: `blank-desk/plugins/blank-desk-grid/assets/grid.css`,
  `blank-desk/plugins/blank-desk-grid/assets/grid.js`,
  `blank-desk/plugins/blank-desk-grid/tests/live-grid.php`,
  `blank-desk/plugins/blank-desk-grid/tests/live-phase1.php`,
  `blank-desk/plugins/blank-desk-grid/tests/live-phase5.php`.
- Theme style fixes applied in GRID-012 (2026-12-16):
  1. `blank-desk/plugins/blank-desk-grid/templates/page-grid.php` now prints
     the full document for block themes (`wp_head()`, `wp_body_open()`,
     `block_template_part( 'header' )` / `'footer'`, `wp_footer()`) and keeps
     `get_header()` / `get_footer()` for classic themes. The grid stylesheet
     loads on the template through `bdg_enqueue()`.
  2. `blank-desk/plugins/blank-desk-grid/assets/grid.css` now sets `.bdg-page`
     max-width `var(--wp--style--global--wide-size, 1280px)`, centers it, and
     adds padding `clamp(16px, 4vw, 32px)`.
  3. Typography and cards rechecked in all four themes: theme fonts load
     (twentytwentythree sets system sans in its own global styles); a post
     with a real featured image renders a 16/9 cover crop.
- Recorded in the plain stack workspace docs (outside this git repo):
  `wordpress-plain-optimize/docs/blank-desk-grid.md` (sections "Theme check
  2026-12-16 (GRID-010)" and "Theme fixes applied 2026-12-16 (GRID-012)")
  `wordpress-plain-optimize/PLAN-GRID.md` (Phase 2 note),
  `Mainchangelog-2026-12-16.txt` (GRID-010 and GRID-012 entries),
  `concurrent-working/registry.md` and `concurrent-working/LOG.md`.
- Grid standalone guards (GRID-008/GRID-009): `blank-desk-grid` boots with
  core, Guard and automation inactive; live tests pass with only the grid
  plugin active (`live-grid` 43/0, `live-phase1` 15/0, `live-phase5` 33/0) and
  with all plugins active (`live-grid` 49/0, `live-phase1` 15/0,
  `live-phase5` 41/0).

## Notes

- Every command runs through `bd_automation_run_ai_command()`: permission check, schema
  validation and one audit row per call.
- Safe mode: destructive tools need `confirm=true`.
- `dry_run=true` on any tool validates and returns the plan without changing data.
- Outbound webhook events are signed and retried; inbound route is
  `POST /wp-json/blank-desk/v1/webhooks/{provider}`.
- Grid Elements inbound webhook: `POST /wp-json/blank-desk/v1/grid-webhook` runs any grid command (same signed-body rule); listed in the AI catalog under `webhooks.inbound.grid`.
- Hermes command registry: `bd_hermes_command_registry()` in blank-desk-automation.
- MCP tool catalog: `bd_mcp_tools()` merges builtins + ext reads + registry commands; the generated list is `blank-desk/docs/mcp-tools.md`.
- Command list (124): see `blank-desk/plugins/blank-desk-automation/schemas/commands.json` and the generated `blank-desk/docs/command-reference.md`.
- One-place write helper: `bd_hermes_register_command()` in blank-desk-automation wraps the
  handler with permission check (`bd_automation_authorize`), schema validation, `dry_run`
  preview, `confirm=true` for destructive commands and one `command:<name>` audit row.