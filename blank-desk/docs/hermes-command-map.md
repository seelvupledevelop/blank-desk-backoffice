# Hermes AI Command Map

Hermes AI (and the MCP server) can only do what the command registry exposes.
This map lists every feature, the commands that exist, and what is still missing.
Read first, then plan, then write. Destructive tools need `confirm=true`.
Any tool accepts `dry_run=true` to preview without changing anything.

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
- Command count: 94 commands in the registry (87 base + 7 Grid Elements).

## Map by feature

### Core and desk setup
- `site-status` (read) — health, schema version, edition count, audit rows, jobs, cron.
- `desk-directory` (read) — Global desk and every local city desk: code, country, city, languages.
- `get-editions` (read) — all editions.
- `save-editions` (write) — save editions (country, city, roster, languages).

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

### Front page and newspaper layout
- `get-global-front-page` (read, builtin) — read Global desk front-page list.
- `save-global-front-page` (write, builtin) — save Global desk front-page list (story IDs).
- `get-newspaper-layout` (read, builtin) — read newspaper layout for one edition or latest.
- `save-newspaper-layout` (write, builtin) — save newspaper layout for one edition.
- `list-layout-versions` (read) — list saved layout versions for one edition (newest first).
- `restore-layout-version` (destructive) — restore one saved layout version; writes a new version row. Needs `confirm=true`.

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

### Ads
- `propose-placement` (write) — propose an ad placement (waits for operator approval).
- `list-ad-placements` (read) — list ad placements, slot registry, ads.txt body.
- `approve-placement` (write, operator) — approve one pending ad placement creative.
- `reject-placement` (write, operator) — reject one ad placement creative.

### Readers and paywall
- `propose-paywall` (write) — propose a paywall state for one story.
- `readers-summary` (read) — reader summary.
- `reader-set-status` (write) — set one reader status (paid, free, expired) through the entitlement path.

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
  Grid Elements (list, worksheet, plan, autoplan, apply, create, restore, webhook).

## Notes

- Every command runs through `bd_automation_run_ai_command()`: permission check, schema
  validation and one audit row per call.
- Safe mode: destructive tools need `confirm=true`.
- `dry_run=true` on any tool validates and returns the plan without changing data.
- Outbound webhook events are signed and retried; inbound route is
  `POST /wp-json/blank-desk/v1/webhooks/{provider}`.
- Grid Elements inbound webhook: `POST /wp-json/blank-desk/v1/grid-webhook` runs any grid command (same signed-body rule); listed in the AI catalog under `webhooks.inbound.grid`.
- Hermes command registry: `bd_hermes_command_registry()` in blank-desk-automation.
- MCP tool catalog: `bd_mcp_tools()` merges builtins + ext reads + registry commands.
- Command list (94): see `plugins/blank-desk-automation/schemas/commands.json`.
- One-place write helper: `bd_hermes_register_command()` in blank-desk-automation wraps the
  handler with permission check (`bd_automation_authorize`), schema validation, `dry_run`
  preview, `confirm=true` for destructive commands and one `command:<name>` audit row.