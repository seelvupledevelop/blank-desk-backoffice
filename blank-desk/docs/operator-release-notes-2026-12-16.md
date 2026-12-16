# Operator release notes — 2026-12-16

This release adds 30 commands to Hermes AI and the MCP server: 23 Hermes commands and
7 Grid Elements commands. They use the same runner as the older commands: permission
check, input check, `dry_run`, the confirm rule, and one audit row per call.

Guides:

- `docs/operator-command-notes.md` — operator notes for the older 71 commands.
- `docs/hermes-command-map.md` — the feature map for operators.

Full lists (generated from the command schema, do not edit by hand):

- `docs/command-reference.md` — all 101 commands.
- `docs/mcp-tools.md` — all 101 MCP tools.

## How to call a command

- REST: `POST /wp-json/blank-desk/v1/ai/{command}` with a JSON body.
- MCP: call the tool with the same name over `/wp-json/blank-desk/v1/mcp`.
- WP-CLI: `wp bd-mcp call <command> --params='{...}'` (admin scope).
- Slash alias: some commands have a `/ai <group> <command>` alias, for example
  `/ai ads approve-placement`. The full alias list is in
  `plugins/blank-desk-automation/schemas/commands.json`.

## The confirm rule

- Destructive commands need `confirm=true`. Without it, the call stops with status 412
  (`bd_confirm_required`, or `bd_mcp_confirm_required` through MCP) and changes nothing.
- The destructive commands in this release are `restore-layout-version`, `consent-purge`,
  `run-migration` and `trigger-backup`. All destructive commands are: the four above plus
  `execute-plan` and `set-plugin-state`.
- `replay-delivery` also needs `confirm=true`, though its kind is `write`.
- Any command accepts `dry_run=true`. It validates the input and returns a preview without
  writing. On REST and Hermes, `dry_run` runs before the confirm check, so a preview does
  not need `confirm=true`. Through MCP, safe mode checks `confirm=true` first; send
  `confirm=true` with `dry_run=true` to preview a destructive tool.
- Every call checks the caller's ability. A service identity needs the ability in its Guard
  allowlist. A site admin (`manage_options`) passes the shared gate; some handlers, such as
  the ads decisions and backup and migration, also check `manage_options` inside the handler.
- Every call writes an audit row: `command:<name>` for Hermes/REST/MCP registry calls, and
  `mcp:<tool>` for the MCP wrapper. The handler also writes its own audit row where it has one.

## Ads: approve or reject a placement

Use these to make the operator decision on a placement creative.

| Command | Kind | Ability | Input |
|---|---|---|---|
| `list-ad-placements` | read | `ads:read` | optional `limit` |
| `approve-placement` | write | `ads:approve` | `id` (required) |
| `reject-placement` | write | `ads:reject` | `id` (required) |

Steps:

1. List placements with `list-ad-placements` and find the pending row `id`.
2. Preview with `dry_run=true` if you want to check the call.
3. Call `approve-placement` or `reject-placement` with `{"id": 123}`.

Notes:

- A rejected placement cannot be approved later (`rejected_cannot_approve`).
- Both handlers require `manage_options`.
- Audit row: `adplacement:<id>` with action `approve` or `reject`.

## Newspaper layout versions

Use these to see saved layout history and roll back to an earlier layout.

| Command | Kind | Ability | Input |
|---|---|---|---|
| `list-layout-versions` | read | `newspaper:read` | optional `edition` (YYYY-MM-DD), `limit` (1–100, default 20) |
| `restore-layout-version` | destructive | `newspaper:write` | `edition` (YYYY-MM-DD) and `version` (integer) |

Steps:

1. `list-layout-versions` with no `edition` shows the latest edition. Versions come newest first.
2. Preview the restore: `{"edition":"2026-12-16","version":4,"dry_run":true}`.
3. Run the restore with `confirm=true`.

Notes:

- Each edition keeps the newest 20 versions.
- A restore writes a new version row. The old versions stay, so you can restore again.
- Audit row: `newspaper:<edition>` with action `restore_version:<version>`.

## Backup

| Command | Kind | Ability | Input |
|---|---|---|---|
| `list-backups` | read | `backups:read` | optional `limit` |
| `trigger-backup` | destructive | `backup:write` | optional `kind`: `manual` (default), `daily` or `weekly` |

Steps:

1. Preview: `{"dry_run":true}`.
2. Run: `{"kind":"manual","confirm":true}`.
3. Check the new row with `list-backups`: status, size, checksum and time.

Notes:

- One backup runs at a time. A recent lock refuses a second run (`locked`).
- Low disk space refuses the run (`low_disk`).
- The handler requires `manage_options`.

## Migration

Use these to review and apply legacy rows.

| Command | Kind | Ability | Input |
|---|---|---|---|
| `migration-status` | read | `compat:read` | none |
| `list-compat-runs` | read | `compat:read` | none |
| `run-migration` | destructive | `compat:write` | `rows` (required array) |

Steps:

1. Read `migration-status` and `list-compat-runs` first.
2. Preview the rows with `dry_run=true`.
3. Run with `confirm=true`.

Notes:

- The plan checks every row first. Bad rows stop the call before any write (`bad_rows`).
- A row whose `old_id` is already in stories is skipped.
- The reply has `run_id`, `created`, `redirects` and `errors`. Keep the `run_id`; the compat
  plugin has a rollback that removes the stories and redirects of that run.
- The handler requires `manage_options`.

## Consent purge

| Command | Kind | Ability | Input |
|---|---|---|---|
| `consent-status` | read | `consent:read` | none |
| `consent-purge` | destructive | `consent:write` | optional `today` (YYYY-MM-DD) |

Steps:

1. Preview: `{"dry_run":true}`.
2. Run: `{"confirm":true}`.
3. The reply has `deleted`, the number of removed rows.

Notes:

- Consent records are kept for 365 days. The purge removes rows older than that window.
- Use `today` only to test the date cutoff. Empty means today.
- Each purge also writes its own audit row.

## Grid Elements

These seven commands control page grids. Scopes: `grid:read`, `grid:plan`, `grid:write`.
Guard falls back to `stories:read`, `stories:plan` and `front:write` when an identity does
not list the grid scope yet.

| Command | Kind | Input |
|---|---|---|
| `grid-list` | read | none |
| `grid-worksheet` | read | `key` |
| `grid-plan` | plan | `key`, `operations` (optional `note`) |
| `grid-autoplan` | plan | `key` (optional `top_story`, `section`, `story_count`, `ad_cells`, `note`) |
| `grid-apply` | write | `key`, plus `operations` or `layout`, and `note`; `draft=true` plans only |
| `grid-create` | write | `key` (optional `title`, `surface`, `ref_id`) |
| `grid-restore` | write | `key`, `version` (optional `note`) |

Notes:

- `grid-list` and `grid-worksheet` never write.
- `grid-plan` and `grid-autoplan` return a plan and write nothing.
- `grid-apply` needs a `note` and saves a new version. With `draft=true` it only plans.
- `grid-restore` restores a saved version as a new version, so the restore is reversible.
- The signed inbound webhook `POST /wp-json/blank-desk/v1/grid-webhook` runs the same grid
  commands. Its HMAC-SHA256 signature uses `x-signature` over the raw body.
- Grid writes emit the `grid.updated` event.

## Other new commands

| Command | Kind | Ability | Required | What it does |
|---|---|---|---|---|
| `seo-settings-save` | write | `seo:write` | — | Save canonical base, hreflang, sitemap and draft noindex flags. |
| `create-redirect` | write | `redirects:write` | `from_path`, `to_path` | Create or replace one redirect and refresh the redirect map. |
| `reader-set-status` | write | `readers:write` | `user_id`, `status` | Set one reader status (paid, free, expired) through the entitlement path. |
| `queue-media-upload` | write | `media:write` | `media_id` | Queue one media upload job. Does not send bytes. |
| `media-rights-set` | write | `media:write` | `attachment_id`, `rights` | Set the rights state and optional licence of one attachment. |
| `consent-settings-save` | write | `consent:write` | — | Save the consent banner and category text. |
| `queue-transactional-mail` | write | `mail:write` | `to`, `subject`, `text` | Queue one transactional email job. The worker sends it later. |
| `run-newsdesk` | write | `newsdesk:write` | `desk` | Trigger one local news desk for one day. |
| `market-refresh` | write | `market:write` | — | Clear market caches and record the refresh time. |
| `wire-refresh` | write | `wire:write` | — | Clear exchange-rate and weather caches and record the refresh time. |
| `save-series` | write | `series:write` | — | Create or update one series (name, slug, cover, order). |
| `save-blocks-settings` | write | `blocks:write` | — | Save the block look, switched-off block list or tape place. |
| `save-presentation` | write | `presentations:write` | `edition`, `language`, `settings` | Save presentation settings for one desk and language. |
| `cancel-job` | write | `jobs:write` | `id` | Cancel one queued, running or failed background job item. |
| `retry-job` | write | `jobs:write` | `id` | Retry one failed, refused or cancelled background job item. |
| `statdesk-refresh` | write | `stats:write` | — | Recompute the 30-day StatDesk summary cache. |

## All 30 new commands at a glance

| Command | Kind | Ability | Needs `confirm=true` |
|---|---|---|---|
| `list-layout-versions` | read | `newspaper:read` | no |
| `restore-layout-version` | destructive | `newspaper:write` | yes |
| `approve-placement` | write | `ads:approve` | no |
| `reject-placement` | write | `ads:reject` | no |
| `seo-settings-save` | write | `seo:write` | no |
| `create-redirect` | write | `redirects:write` | no |
| `reader-set-status` | write | `readers:write` | no |
| `queue-media-upload` | write | `media:write` | no |
| `media-rights-set` | write | `media:write` | no |
| `consent-settings-save` | write | `consent:write` | no |
| `consent-purge` | destructive | `consent:write` | yes |
| `queue-transactional-mail` | write | `mail:write` | no |
| `run-newsdesk` | write | `newsdesk:write` | no |
| `market-refresh` | write | `market:write` | no |
| `wire-refresh` | write | `wire:write` | no |
| `save-series` | write | `series:write` | no |
| `save-blocks-settings` | write | `blocks:write` | no |
| `save-presentation` | write | `presentations:write` | no |
| `run-migration` | destructive | `compat:write` | yes |
| `trigger-backup` | destructive | `backup:write` | yes |
| `cancel-job` | write | `jobs:write` | no |
| `retry-job` | write | `jobs:write` | no |
| `statdesk-refresh` | write | `stats:write` | no |
| `grid-list` | read | `grid:read` | no |
| `grid-worksheet` | read | `grid:read` | no |
| `grid-plan` | plan | `grid:plan` | no |
| `grid-autoplan` | plan | `grid:plan` | no |
| `grid-apply` | write | `grid:write` | no |
| `grid-create` | write | `grid:write` | no |
| `grid-restore` | write | `grid:write` | no |
