# Operator command notes — older commands

This guide covers the 71 commands that existed before the 2026-12-16 release.
The 30 new commands have their own guide: `docs/operator-release-notes-2026-12-16.md`.
The full list is in `docs/command-reference.md` (generated, do not edit by hand).

All commands use the same runner: permission check, input check, `dry_run`, the confirm
rule and one audit row per call (`command:<name>` for Hermes/REST/MCP registry calls,
`mcp:<tool>` for the MCP wrapper). The handler also writes its own audit row where it
has one.

## How to call a command

- REST: `POST /wp-json/blank-desk/v1/ai/{command}` with a JSON body.
- MCP: call the tool with the same name over `/wp-json/blank-desk/v1/mcp`.
- WP-CLI: `wp bd-mcp call <command> --params='{...}'` (admin scope).
- Slash alias: some commands have a `/ai <group> <command>` alias. The full alias
  list is in `plugins/blank-desk-automation/schemas/commands.json`.

How the confirm rule works here:

- Destructive commands need `confirm=true`. Without it, the call stops with status 412
  (`bd_confirm_required`, or `bd_mcp_confirm_required` through MCP) and changes nothing.
- Any command accepts `dry_run=true`. On REST and Hermes, `dry_run` runs before the
  confirm check, so a preview does not need `confirm=true`.
- Through MCP, safe mode checks `confirm=true` first. Send `confirm=true` together with
  `dry_run=true` to preview a destructive tool through MCP.
- A service identity needs the ability in its Guard allowlist. A site admin
  (`manage_options`) passes the shared gate. Some handlers also check `manage_options`
  or a desk role inside the handler; these notes say so where they do.
- Commands marked "admin scope" in MCP need an MCP key with scope `admin`.

## Contents

- Core and desk setup
- Stories and newsroom
- Front page and newspaper layout
- Ads
- Readers and paywall
- Media
- Distribution and social
- Newsletter
- SEO
- Compatibility and migration
- Redirects
- Presentations
- Series
- Blocks
- Activity, audit and users
- Mail
- Consent
- Newsdesk
- Market
- Wire
- StatDesk
- Guard and security
- Backup
- Jobs and scheduler
- Webhooks
- Plugins

## Core and desk setup

Use these to check the site and to read or change the edition registry.

| Command | Kind | Ability | Input |
|---|---|---|---|
| `site-status` | read | `site:read` | none |
| `desk-directory` | read | `desks:read` | none |
| `list-memberships` | read | `desks:read` | optional `edition`, `role`, `user_id`, `limit` (1–200, default 20) |
| `get-editions` | read | `editions:read` | none |
| `save-editions` | write | `editions:save` | `editions` (required list) |

Steps for `save-editions`:

1. Read `get-editions` first and keep the rows you want.
2. Send the full list in `editions`. Each row needs `code`, `segment`, `labels` and
   `languages`; `country`, `city` and `roster` are optional. Keep the old values for
   fields you do not change.
3. Check the reply: `ok=true`, `editions` and `saved=true`.

Notes:

- `site-status` shows WordPress and PHP versions, plugin counts, schema version, desks
  and tools. It is the first call to make when something looks wrong.
- `desk-directory` lists the Global desk and every local city desk: code, country,
  city and languages.
- `list-memberships` filters by desk code, role or user id. It never returns e-mail
  addresses.
- Only a network administrator may save editions. The list must be a JSON list of
  objects. Errors: `bd_missing_editions`, `bd_bad_editions`, `bd_denied` (403), and
  `bd_bad_edition`/`bd_bad_code`/`bd_bad_segment`/`bd_bad_language`/`bd_no_editions`
  (400) when a row is not valid.

## Stories and newsroom

Use these to read stories and queues, create drafts, propose changes, and run the
editorial approval and publish steps.

| Command | Kind | Ability | Input |
|---|---|---|---|
| `search-stories` | read | `stories:read` | optional `edition`, `language`, `primary_section`, `story_group`, `status`, `keywords`, `limit` (1–200), `cursor` |
| `create-draft` | write | `stories:create` | `edition`, `language`, `primary_section`; optional `title`, `slug`, `lead`, `blocks`, `sources`, `local_desks`, `translation_of`, `idempotency_key` |
| `propose-revision` | write | `stories:revise` | `id`; optional `expected_revision`, `title`, `slug`, `lead`, `blocks`, `sources`, `edition`, `language`, `primary_section`, `story_group` |
| `list-revisions` | read | `stories:read` | `id` |
| `approve-story` | write | `stories:approve` | `id` |
| `publish-story` | write | `stories:publish` | `id` |
| `bulk-approve` | plan | `stories:plan` | `ids` |
| `bulk-publish` | plan | `stories:plan` | `ids` |
| `bulk-move-section` | write | `stories:plan` | `ids`, `section` |
| `execute-plan` | destructive | `stories:execute` | `job_id`, `digest`; needs `confirm=true` |
| `plan-front-page` | plan | `front:plan` | `ids` |
| `find-duplicate-stories` | read | `stories:read` | `title`; optional `exclude_id` |
| `headline-ab` | read | `stories:read` | optional `id`, `limit` (1–50, default 20) |
| `comment-queue` | read | `stories:read` | optional `status` (`hold` default, `approve`, `spam`, `all`), `limit` (1–50, default 20) |
| `editorial-queue` | read | `stories:read` | optional `status` (default `pending_review`), `limit` (1–200, default 20) |
| `list-issues` | read | `stories:read` | optional `edition`, `archive` (boolean) |
| `list-corrections` | read | `stories:read` | optional `limit` (1–200, default 20) |
| `list-editorial-templates` | read | `stories:read` | optional `name` |
| `editorial-calendar` | read | `stories:read` | optional `from`, `to` (YYYY-MM-DD) |
| `list-crowdfund` | read | `stories:read` | none |
| `list-flags` | read | `site:read` | none |

Steps for one story:

1. Search with `search-stories` and find the story `id`.
2. For a new story, call `create-draft`. It always makes a draft. Add
   `idempotency_key` (or send an `Idempotency-Key` header) if a retry could repeat the
   call. The same key and same body returns the same story with `reused=true`; the same
   key with a different body returns 409.
3. For an edit, call `propose-revision`. Send `expected_revision` to stop on a stale
   copy (409 `bd_conflict`). A revision clears the old approval.
4. Call `approve-story` with `{"id": 123}`. Then call `publish-story` with the same
   `id`.

Steps for bulk work:

1. Call `bulk-approve` or `bulk-publish` with `{"ids":[...]}`. It writes a plan only:
   no story changes. Keep `job_id` and `digest`. A plan expires after 15 minutes.
2. Preview with `execute-plan` and `dry_run=true` if you want to check the plan.
3. Run with `{"job_id":...,"digest":"...","confirm":true}`.
4. Read `results`. Each item is `ok`, `stale`, `denied` or `failed`.

Notes:

- `create-draft` checks the desk edit right and rejects an unknown desk route (400
  `bd_bad_route`). It writes audit row `story:<id>` with action `create`.
- `propose-revision` returns `id`, `revision` and `hash`. Errors: 404 not a story,
  403 denied, 409 stale `expected_revision`.
- `approve-story` and `publish-story` use the same permission check and audit row as the
  editorial screen (`story:<id>` with action `approve` or `publish`). `publish-story`
  needs a valid approval. It fails with `bd_not_approved`, `bd_stale_approval` or
  `bd_canonical_conflict` (409) when the approval does not match or a canonical URL
  conflict exists.
- `bulk-move-section` moves the listed stories to one section. It writes one
  `story.bulk_moved` event. It does not publish or approve anything.
- `execute-plan` needs `confirm=true`. Through MCP it needs admin scope. A wrong digest
  stops the call with `bd_digest_mismatch`; a late call stops with `bd_expired`.
- `plan-front-page` writes nothing. It returns `current`, `proposed`, `allowed` and
  `denied` for the list of story IDs. Use it before `save-global-front-page`.
- `find-duplicate-stories` checks a title and returns stories that look similar.
- `headline-ab` with an `id` returns the variants, clicks and winner for one story.
  With no `id` it lists recent stories that have variants.
- `comment-queue` shows author name, text, status and counts. It never returns e-mail
  or IP addresses.
- `editorial-queue` returns the queue rows and the count the caller may review.
- `list-issues` lists issues for one desk, or the published archive when
  `archive=true`.
- `list-editorial-templates` lists templates with block counts. With `name` it returns
  one template; a missing name returns 404.
- `editorial-calendar` needs `YYYY-MM-DD` dates; a bad date returns 400.
- `list-flags` shows the feature flags of the suite.

## Front page and newspaper layout

Use these to read and save the Global desk front-page list and the newspaper layout.

| Command | Kind | Ability | Input |
|---|---|---|---|
| `get-global-front-page` | read | `front:read` | none |
| `save-global-front-page` | write | `front:write` | `ids` (list of published story IDs) |
| `get-newspaper-layout` | read | `newspaper:read` | optional `edition` (YYYY-MM-DD; empty = latest) |
| `save-newspaper-layout` | write | `newspaper:write` | `edition`, `layout` |
| `front-page-placements` | read | `front:read` | optional `edition` (desk code), `language`, `limit` (1–500, default 100) |

Steps for the Global front-page list:

1. Read `get-global-front-page`.
2. Check the order with `plan-front-page` if you change the list.
3. Save with `save-global-front-page` and `{"ids":[...]}`. An empty list clears it.
4. The reply has `ok`, `ids`, `count` and `changed`.

Steps for the newspaper layout:

1. Read `get-newspaper-layout` for the edition (or no edition for the latest).
2. Preview with `dry_run=true`.
3. Save with `{"edition":"YYYY-MM-DD","layout":{...}}`.

Notes:

- `save-global-front-page` takes only published `bd_story` IDs, in display order. A
  missing story or a non-published story returns 400. The audit row is
  `frontpage:global` with action `save`. Desk front pages are separate from the Global
  list.
- `get-newspaper-layout` and `save-newspaper-layout` are for an admin or a service
  identity with the newspaper scope. A bad date returns 400 `bd_newspaper_date`; a
  missing layout returns 404 `bd_newspaper_not_found`.
- Each `save-newspaper-layout` writes a new version row and keeps the newest 20
  versions. Use `list-layout-versions` and `restore-layout-version` (new in this
  release) to see and roll back versions. The handler audit row is
  `newspaper:<edition>` with action `layout_write`.
- `front-page-placements` lists the QuillDesk placement slots: desk, language, slot,
  story IDs, layout and schedule. Filter by desk code or language.

## Ads

Use these to read ad placements and to propose a new placement.

| Command | Kind | Ability | Input |
|---|---|---|---|
| `list-ad-placements` | read | `ads:read` | optional `limit` (1–500, default 100) |
| `propose-placement` | write | `ads:propose` | optional `slot`, `size`, `unit`, `campaign`, `network` (`adsense` or `house`), `edition`, `language`, `weight` (-1000..1000), `start_at`, `end_at` |

Steps:

1. Read `list-ad-placements` to see the placements, the slot registry and the
   `ads.txt` body.
2. Call `propose-placement`. The new placement waits for operator approval.
3. Approve or reject it with `approve-placement` or `reject-placement` (new in this
   release).

Notes:

- `propose-placement` needs the `ads:propose` ability. It emits the
  `ad.placement_proposed` event.
- `network` must be `adsense` or `house` when given.

## Readers and paywall

Use these to read reader status and to propose a paywall state for one story.

| Command | Kind | Ability | Input |
|---|---|---|---|
| `readers-summary` | read | `readers:read` | none |
| `propose-paywall` | write | `readers:propose` | `id`, `paywall_status` (`open`, `paid`, `subscriber` or `metered`) |
| `list-referrals` | read | `readers:read` | optional `limit` (1–200, default 20) |
| `dunning-status` | read | `readers:read` | optional `status` (`retrying`, `cancelled` or `all`), `limit` (1–200, default 20) |
| `list-privacy-requests` | read | `readers:read` | optional `limit` (1–200, default 20) |

Steps for `propose-paywall`:

1. Find the story `id`.
2. Preview with `dry_run=true` if you want to check the input.
3. Call `{"id":123,"paywall_status":"paid"}`.

Notes:

- `readers-summary` shows newsletter totals, Stripe mode and health, support and
  donation totals, coupons, micropay and paywall settings. It never returns reader
  addresses or keys.
- `propose-paywall` needs the `readers:propose` ability and edit right for the story's
  desk. It writes the paywall state and audit row `story:<id>` with action
  `propose_paywall:<status>`. The story still follows the normal editorial workflow.
- `list-referrals` returns totals and top referrers (user ids, counts, credit days and
  access dates). No e-mail addresses, codes or links.
- `dunning-status` returns failed-renewal states. `status` defaults to `all`. No
  e-mail addresses.
- `list-privacy-requests` returns masked e-mail, purpose, verified state and expiry.
  No tokens or token hashes are returned.

## Media

Use these to read media status and to queue a YouTube upload job.

| Command | Kind | Ability | Input |
|---|---|---|---|
| `media-status` | read | `media:read` | optional `show` (show slug), `limit` (1–50, default 20) |
| `queue-youtube-upload` | write | `media:upload` | `media_id`; optional `language` (default `en`) |

Steps:

1. Read `media-status` to check shows, episodes, YouTube setup and the upload queue.
2. Call `queue-youtube-upload` with `{"media_id":123}`. It only queues a job.

Notes:

- `queue-youtube-upload` does not upload or send bytes. The reply has `ok`, `job_id`,
  `status=queued`, `privacy=private` and `approval=null`. The job still waits for a
  private upload approval.
- The handler needs a site admin or a service identity. The audit row is
  `youtube:<media_id>` with action `queue`.
- For one attachment upload job, use `queue-media-upload` (new in this release).

## Distribution and social

Use these to queue social posts, newsletters and Morning mail, and to draft a campaign.

| Command | Kind | Ability | Input |
|---|---|---|---|
| `queue-post` | write | `distribution:queue` | `id`; optional `provider` |
| `queue-newsletter` | write | `distribution:queue` | `edition`, `language`, `stories` |
| `queue-morning-mail` | write | `distribution:queue` | optional `list_key` (or `list`); empty = all Morning mail lists |
| `draft-newsletter` | write | `newsletter:draft` | `list_key`, `subject`; optional `id` (edit), `body` |
| `list-social-jobs` | read | `distribution:read` | optional `status` (`pending_approval` default, `queued`, `done`, `failed`, `all`), `limit` (1–200, default 20) |

Steps for a social post:

1. Use a published story `id`.
2. Call `queue-post` with `{"id":123}` (and `provider` if needed).
3. Check `list-social-jobs` to see the job and its status.

Steps for a newsletter campaign:

1. Draft with `draft-newsletter` and `{"list_key":"...","subject":"..."}`. Add `id`
   to edit an existing campaign. A save never sends.
2. Queue the edition newsletter with `queue-newsletter` and
   `{"edition":"...","language":"en","stories":[123,456]}`.

Notes:

- `queue-post` returns 404 for a missing story, 409 `bd_not_published` when the story
  is not published, and 403 when the caller lacks the publish right. It emits
  `social.queued`.
- `queue-newsletter` needs the publish right for the desk and language. The audit row
  is `newsletter:<edition>:<language>` with action `queue`. The reply has `job_id`,
  `status=queued` and `kind=newsletter`.
- `queue-morning-mail` checks each list exists (400 `bd_bad_list`). Morning mail must
  be on. The audit row is `newsletter:morning` with action `queue`. The reply has
  `results` for each list.
- `draft-newsletter` validates the list (`bd_bad_list`) and subject (`bd_bad_subject`).
  The audit row is `newsletter:<id>` with action `draft`. It never sends.
- `list-social-jobs` never returns job payloads, targets or message data.

## Newsletter

| Command | Kind | Ability | Input |
|---|---|---|---|
| `newsletter-status` | read | `newsletter:read` | optional `id` (one campaign), `list_key`, `limit` (1–200, default 20) |

Notes:

- Shows lists, subscriber counts, campaigns, Morning mail lists and recent campaign
  failures. With `id`, it reads that one campaign.
- For changes, use `draft-newsletter` (older) or `queue-newsletter`.

## SEO

| Command | Kind | Ability | Input |
|---|---|---|---|
| `seo-status` | read | `site:read` | none |

Notes:

- Shows full-text search status, sitemap URLs and the published story count.
- To change SEO settings, use `seo-settings-save` (new in this release).

## Compatibility and migration

| Command | Kind | Ability | Input |
|---|---|---|---|
| `list-compat-runs` | read | `compat:read` | none |
| `migration-status` | read | `site:read` | none |

Notes:

- `list-compat-runs` shows BridgeDesk migration runs and the legacy compatibility map.
- `migration-status` shows the schema version and the pending migration steps.
- To apply legacy rows, use `run-migration` (new in this release; needs
  `confirm=true`).

## Redirects

| Command | Kind | Ability | Input |
|---|---|---|---|
| `list-redirects` | read | `site:read` | optional `limit` (1–500, default 100) |

Notes:

- Lists stored redirects from old path to canonical path.
- To add or replace one redirect, use `create-redirect` (new in this release).

## Presentations

| Command | Kind | Ability | Input |
|---|---|---|---|
| `get-presentations` | read | `presentations:read` | optional `edition` (desk code, default `global`), `language` |

Notes:

- Reads PageDesk front-page presentation settings for one desk and language. An empty
  `language` uses the desk default.
- To save presentation settings, use `save-presentation` (new in this release).

## Series

| Command | Kind | Ability | Input |
|---|---|---|---|
| `list-series` | read | `series:read` | none |

Notes:

- Lists Series terms with part counts and the box settings.
- To create or update a series, use `save-series` (new in this release).

## Blocks

| Command | Kind | Ability | Input |
|---|---|---|---|
| `blocks-status` | read | `blocks:read` | none |

Notes:

- Shows block names, look, tape places, disabled blocks and the recent command log.
- To change block settings, use `save-blocks-settings` (new in this release).

## Activity, audit and users

Use these read-only logs to see what happened on the site.

| Command | Kind | Ability | Input |
|---|---|---|---|
| `activity-tail` | read | `activity:read` | optional `limit` (1–200, default 20), `days` (1–365, default 7) |
| `audit-tail` | read | `audit:read` | optional `limit` (1–200, default 20), `target`, `action`, `outcome` |
| `login-log` | read | `users:read` | optional `limit` (1–200, default 20), `days` (1–365, default 7) |

Notes:

- `activity-tail` returns the newest activity rows and per-event totals for the day
  window.
- `audit-tail` filters by exact `target`, `action` or `outcome`. Examples:
  `target=mcp:site-status`, `action=call`, `outcome=ok`, `denied` or `failed`. The audit
  table does not store command arguments.
- `login-log` returns the newest login and auth rows with counts per result. It masks
  or hashes login names. It never returns plain login names or passwords.

## Mail

| Command | Kind | Ability | Input |
|---|---|---|---|
| `mail-status` | read | `mail:read` | optional `stream` (`transactional` default, `newsletter`), `limit` (1–200, default 20) |

Notes:

- Shows counts per stream, recent rows with masked addresses and safe settings. It
  never returns the mail password.
- To queue one transactional email, use `queue-transactional-mail` (new in this
  release).

## Consent

| Command | Kind | Ability | Input |
|---|---|---|---|
| `consent-status` | read | `consent:read` | optional `limit` (1–200, default 20) |

Notes:

- Shows ConsentDesk settings, the data level, statistics consent and recent consent
  rows.
- To change settings, use `consent-settings-save`; to remove old rows, use
  `consent-purge` (both new in this release, purge needs `confirm=true`).

## Newsdesk

| Command | Kind | Ability | Input |
|---|---|---|---|
| `newsdesk-status` | read | `newsdesk:read` | optional `desk`, `day` (YYYY-MM-DD) |

Notes:

- Shows job counts, drafts, reviews, locks, breaking banner and the pinned story for
  one desk and day. Empty filters mean every desk or every day.
- To run one desk for one day, use `run-newsdesk` (new in this release).

## Market

| Command | Kind | Ability | Input |
|---|---|---|---|
| `market-status` | read | `market:read` | none |

Notes:

- Shows Market settings (API key redacted), the parts and the designs.
- To clear caches and record a refresh time, use `market-refresh` (new in this
  release).

## Wire

| Command | Kind | Ability | Input |
|---|---|---|---|
| `wire-status` | read | `wire:read` | none |

Notes:

- Shows Wire editions and the local strip parts (date, name day, issue). It makes no
  remote weather or rate call.
- To clear rate and weather caches, use `wire-refresh` (new in this release).

## StatDesk

| Command | Kind | Ability | Input |
|---|---|---|---|
| `site-stats` | read | `stats:read` | optional `from`, `to` (YYYY-MM-DD; default: 7 days back to today), `desk`, `language`, `limit` (1–50, default 10) |

Notes:

- Returns views per story, desk and language, StatDesk geo and heat totals, most read
  stories and conversion counts. No personal data.
- A bad date returns 400.
- To recompute the summary cache, use `statdesk-refresh` (new in this release).

## Guard and security

| Command | Kind | Ability | Input |
|---|---|---|---|
| `security-status` | read | `site:read` | none |

Notes:

- Shows AegisDesk security status: configuration checks, MFA provider, Core Web
  Vitals, security headers, cron, audit errors and service scopes.

## Backup

| Command | Kind | Ability | Input |
|---|---|---|---|
| `list-backups` | read | `backups:read` | optional `limit` (1–200, default 20) |

Notes:

- Lists backups with kind, status, size, checksum and time, plus the backup settings.
  It never returns file paths.
- To make a backup now, use `trigger-backup` (new in this release; needs
  `confirm=true`).

## Jobs and scheduler

Use these read-only commands to check queues. Both hide payloads.

| Command | Kind | Ability | Input |
|---|---|---|---|
| `list-jobs` | read | `jobs:read` | optional `kind`, `status`, `limit` (1–200, default 20) |
| `list-job-queue` | read | `jobs:read` | optional `status`, `limit` (1–200, default 20) |

Notes:

- `list-jobs` reads the automation job queue: recent jobs, optional filters, and
  queued, failed and refused counts per kind. It never returns payloads, targets or
  message data.
- `list-job-queue` reads the JobDesk background queue: counts by status and kind, the
  runner in use and recent items. It also hides payloads, targets and message data.
- To cancel or retry one job, use `cancel-job` or `retry-job` (new in this release).

## Webhooks

Use these to read endpoints and failed deliveries, and to replay one failed delivery.

| Command | Kind | Ability | Input |
|---|---|---|---|
| `list-webhooks` | read | `webhooks:read` | none |
| `list-failed-deliveries` | read | `webhooks:read` | optional `status` (`failed` default, `queued`, `delivered`, `all`), `endpoint_id`, `limit` (1–200, default 20) |
| `replay-delivery` | write | `webhooks:manage` | `id`; needs `confirm=true` |

Steps for a replay:

1. Call `list-failed-deliveries` and find the row `id`.
2. Preview with `{"id":123,"confirm":true,"dry_run":true}`. Through MCP, keep
   `confirm=true` with `dry_run=true`.
3. Run with `{"id":123,"confirm":true}`.

Notes:

- `list-webhooks` returns endpoint name, URL, events, active state and last delivery.
  Secrets are never returned.
- `list-failed-deliveries` returns endpoint, attempts and last error. Payloads are not
  returned.
- `replay-delivery` only accepts a row whose status is `failed`. Any other status
  returns 400; a missing row returns 404. It puts the row back in the queue with a
  fresh attempt count (attempts reset to 0). The audit row is
  `webhook_delivery:<id>` with action `replay`.
- `replay-delivery` also needs `confirm=true` even though its kind is `write`.

## Plugins

Use these to list plugins and to turn one Blank Desk plugin on or off.

| Command | Kind | Ability | Input |
|---|---|---|---|
| `list-plugins` | read | `plugins:read` | optional `all` (boolean; default lists only `blank-desk-*`) |
| `set-plugin-state` | destructive | `plugins:manage` | `plugin` (slug), `active` (boolean); needs `confirm=true` |

Steps for a plugin change:

1. Call `list-plugins` and find the folder slug.
2. Preview with `{"plugin":"blank-desk-seo","active":false,"confirm":true,"dry_run":true}`.
3. Run with `{"plugin":"blank-desk-seo","active":false,"confirm":true}`.
4. Read `changed`: `true` when the state changed, `false` when it was already in that
   state.

Notes:

- `list-plugins` and `set-plugin-state` need an MCP key with `admin` scope.
- `set-plugin-state` only toggles `blank-desk-*` plugins. Another plugin slug returns
  400. A missing plugin returns 404. A failed activation returns 500. The handler
  needs the `activate_plugins` capability.
- `set-plugin-state` is destructive, so it needs `confirm=true`. Through MCP, send
  `confirm=true` with `dry_run=true` to preview.
