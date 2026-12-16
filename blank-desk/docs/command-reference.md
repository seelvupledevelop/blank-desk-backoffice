# Command reference (generated)

Generated from the single command schema (`bd_hermes_command_registry()`) by
`scripts/generate-command-docs.php`. Do not edit by hand.

- Commands: 124
- Read: 65, write: 47, plan: 5, destructive: 7
- Call a command with `POST /wp-json/blank-desk/v1/ai/{command}`, as an MCP tool with the same name,
  or from the Blank Desk automation screen.
- Every call checks permission and schema, accepts `dry_run=true`, and writes one audit row
  (`command:<name>`). Destructive commands also need `confirm=true`.
- Read `docs/command-do-dont.md` for the exact DO and DON'T rule of every command.

| Command | Kind | Ability | Required params | Description |
|---|---|---|---|---|
| `activity-tail` | read | activity:read | — | Read the newest activity rows and the per-event totals for a day window. |
| `approve-ai-job` | write | ai:approve | `job_id` | Approve one awaiting AI Desk job and run its command as the approver. Needs human approval rights. |
| `approve-placement` | write | ads:approve | `id` | Approve one pending ad placement creative. Operator action. |
| `approve-story` | write | stories:approve | `id` | Approve one story by ID. Same permission check and audit row as the editorial screen. |
| `audit-tail` | read | audit:read | — | Read the newest audit rows. Filter by target, action or outcome. No arguments are stored in the audit table. |
| `blocks-status` | read | blocks:read | — | Read Blocks status: block names, look, tape places, disabled blocks and the recent command log. |
| `bulk-approve` | plan | stories:plan | `ids` | Plan an approval for a list of stories. Writes a plan only. |
| `bulk-move-section` | write | stories:plan | `ids`, `section` | Move a list of stories to one section. |
| `bulk-publish` | plan | stories:plan | `ids` | Plan a publish for a list of stories. Writes a plan only. |
| `cancel-job` | write | jobs:write | `id` | Cancel one queued, running or failed background job item. |
| `cancel-popup` | write | popup:write | — | Cancel one pending or approved popup request by popup_id, or the active request for story_id. |
| `clear-story-importance` | destructive | importance:write | `story_id` | Remove the saved importance record and cache for one story, so it returns to automatic. Safe mode: pass confirm=true. |
| `comment-queue` | read | stories:read | — | Read the QuillDesk comment moderation queue: author name, text, status and counts. No e-mail addresses or IP addresses. |
| `consent-purge` | destructive | consent:write | — | Delete consent log rows older than the retention window. Safe mode: pass confirm=true. |
| `consent-settings-save` | write | consent:write | — | Save consent banner and category text settings. |
| `consent-status` | read | consent:read | — | Read ConsentDesk settings, the data level, statistics consent and recent consent rows. |
| `create-draft` | write | stories:create | `edition`, `language`, `primary_section` | Create one draft story. Never publishes. |
| `create-redirect` | write | redirects:write | `from_path`, `to_path` | Create or replace one old-path to new-path redirect and refresh the redirect map. |
| `desk-directory` | read | desks:read | — | List the Global desk and every local city desk: code, country, city and languages. |
| `draft-newsletter` | write | newsletter:draft | `list_key`, `subject` | Draft or edit one newsletter campaign. Never sends. |
| `dunning-status` | read | readers:read | — | Read failed-renewal dunning states: schedule, counts, due retries and recent rows. No e-mail addresses. |
| `editorial-calendar` | read | stories:read | — | Read editorial deadlines in a date window. |
| `editorial-queue` | read | stories:read | — | Read the QuillDesk newsroom queue for one post status, with the count the caller may review. |
| `execute-plan` | destructive | stories:execute | `job_id`, `digest` | Run one saved bulk approve or publish plan by job_id and digest. Safe mode: pass confirm=true. Supports dry_run=true. |
| `find-duplicate-stories` | read | stories:read | `title` | Find stories that look like a duplicate of a title. |
| `front-page-placements` | read | front:read | — | List QuillDesk front-page placement slots: desk, language, slot, story IDs, layout and schedule. Filter by desk or language. |
| `get-ai-audit` | read | ai:read | — | Read AI Desk audit rows with filters: role, skill, job, story, command, actor type, state, days and limit. |
| `get-ai-job` | read | ai:read | `job_id` | Read one AI Desk job by job_id. |
| `get-ai-role` | read | ai:read | `role_key` | Read one AI worker role by role_key. |
| `get-ai-skill` | read | ai:read | `skill_key` | Read one AI skill by skill_key. |
| `get-editions` | read | editions:read | — | Read the saved edition registry. |
| `get-global-front-page` | read | front:read | — | Read the Global desk front-page list: story IDs and their titles, status, desk and URL. |
| `get-newspaper-layout` | read | newspaper:read | — | Read the newspaper layout for one edition (YYYY-MM-DD) or the latest edition. Admin or a service identity with the newspaper:read scope. |
| `get-popup-settings` | read | popup:read | — | Read the global popup rules and the effective rules for one desk, if given. |
| `get-presentations` | read | presentations:read | — | Read PageDesk front-page presentation settings for one desk and language. |
| `get-story-importance` | read | importance:read | `story_id` | Read score, tier, reasons, popup flag and homepage weight for one story. |
| `grid-apply` | write | grid:write | `key` | Apply grid changes: pin articles, create carousels, place widgets, move, resize or remove elements. Needs a note and saves a new version. With draft=true it only plans and writes nothing. |
| `grid-autoplan` | plan | grid:plan | `key` | Plan the front page from a short brief: top_story, section, story_count, ad_cells. Uses the story catalog and returns pin, carousel, list, heading and ad operations. Writes nothing. |
| `grid-create` | write | grid:write | `key` | Create an empty page grid with a key and title. |
| `grid-list` | read | grid:read | — | List the page grids of the site: key, title, surface, version and last update. |
| `grid-plan` | plan | grid:plan | `key`, `operations` | Plan a grid change (pin articles or a section, carousels, lists, widgets, move, resize, remove). Checks cells and overlaps and returns the new layout. Writes nothing. |
| `grid-restore` | write | grid:write | `key`, `version` | Restore one saved version of a grid as a new version (roll back in one call). |
| `grid-worksheet` | read | grid:read | `key` | Read one page as a grid worksheet: cells A1 to F4, elements, types, sections, recent stories with pin marks, ad cells. Writes nothing. |
| `headline-ab` | read | stories:read | — | Read QuillDesk headline A/B tests: variants, clicks and winner for one story, or recent stories with variants. |
| `list-ad-placements` | read | ads:read | — | List EmberDesk ad placements, the slot registry and the ads.txt body. |
| `list-ai-jobs` | read | ai:read | — | List AI Desk jobs with state, role, skill, command and timestamps. |
| `list-ai-roles` | read | ai:read | — | List AI worker roles with level, desk, allowed commands, limits and active flag. |
| `list-ai-skills` | read | ai:read | — | List AI skills in the WordPress skill registry with role binding, allowed commands, prompt version and source. |
| `list-backups` | read | backups:read | — | List SafeDesk backups with kind, status, size, checksum and time, plus the backup settings. No file paths. |
| `list-compat-runs` | read | compat:read | — | Read BridgeDesk migration runs and the legacy compatibility map. |
| `list-corrections` | read | stories:read | — | Read the public corrections log, newest first. |
| `list-crowdfund` | read | stories:read | — | List QuillDesk crowdfunding campaigns. |
| `list-editorial-templates` | read | stories:read | — | List story templates with their block counts. Pass a name to read one template. |
| `list-failed-deliveries` | read | webhooks:read | — | List webhook delivery rows by status (failed by default) with endpoint, attempts and last error. Payloads are not returned. |
| `list-flags` | read | site:read | — | Read the feature flags of the suite (referral, first-click-free, engagement, coupons and any other flag). |
| `list-important-stories` | read | importance:read | — | List stories by desk, language, tier, minimum score, popup flag and time window. |
| `list-issues` | read | stories:read | — | List QuillDesk issues for one desk, or the published issue archive. |
| `list-job-queue` | read | jobs:read | — | Read the JobDesk background queue: counts by status and kind, the runner in use, and recent queue items. No job payloads, targets or message data. |
| `list-jobs` | read | jobs:read | — | Read the automation job queue: recent jobs, one kind or one status, plus queued, failed and refused counts per kind. No job payloads, targets or message data. |
| `list-layout-versions` | read | newspaper:read | — | List saved newspaper layout versions for one edition (default latest edition). |
| `list-memberships` | read | desks:read | — | List newsroom desk memberships: user, desk, role, languages and sections. Filter by desk, role or user. No e-mail addresses. |
| `list-plugins` | read | plugins:read | — | List installed plugins with version and active state. Default: Blank Desk plugins only. |
| `list-popup-queue` | read | popup:read | — | List popup requests by desk, language, tier and state. Use pending_only or history_only for the queue and history views. |
| `list-privacy-requests` | read | readers:read | — | Read reader privacy request records: masked e-mail, purpose, verified state and expiry. No tokens or token hashes. |
| `list-redirects` | read | site:read | — | List stored redirects (old path to canonical path). |
| `list-referrals` | read | readers:read | — | Read reader referral totals and top referrers: user ids, referral counts, credit days and access dates. No e-mail addresses, codes or links. |
| `list-revisions` | read | stories:read | `id` | List the saved revisions of one story. |
| `list-series` | read | series:read | — | List Series terms with part counts and the box settings. |
| `list-social-jobs` | read | distribution:read | — | List RelayDesk social post jobs by status, newest first. No job payloads, targets or message data. |
| `list-webhooks` | read | webhooks:read | — | List outbound webhook endpoints: name, URL, events, active state and last delivery. Secrets are never returned. |
| `login-log` | read | users:read | — | Read the newest login and auth rows with counts per result. No plain login names or passwords. |
| `mail-status` | read | mail:read | — | Read MailDesk delivery status: counts per stream, recent rows with masked addresses, and safe settings (no password). |
| `market-refresh` | write | market:write | — | Refresh market data caches: clears stock, coin, currency and calendar transients and records the refresh time. |
| `market-status` | read | market:read | — | Read Market settings (API key redacted), the parts and the designs. |
| `media-rights-set` | write | media:write | `attachment_id`, `rights` | Set the rights state (and optional licence) of one media attachment. |
| `media-status` | read | media:read | — | Read EchoDesk media status: podcast shows, recent episodes, YouTube configuration and the upload queue. |
| `migration-status` | read | site:read | — | Read the schema version and the pending migration steps. |
| `newsdesk-status` | read | newsdesk:read | — | Read Newsdesk status: job counts, drafts, reviews, locks, breaking banner and pinned story for one desk and day. |
| `newsletter-status` | read | newsletter:read | — | Read newsletter status: lists, subscriber counts, campaigns, Morning mail lists and recent campaign failures. One campaign by id when asked. |
| `plan-front-page` | plan | front:plan | `ids` | Check which stories may go on the front page. Writes nothing. |
| `preview-popup` | read | popup:read | `story_id` | Build a preview of the popup card for one story without creating a queue request. Returns the fields and escaped HTML. |
| `propose-paywall` | write | readers:propose | `id`, `paywall_status` | Propose a paywall state for one story. |
| `propose-placement` | write | ads:propose | — | Propose an ad placement. It waits for operator approval. |
| `propose-revision` | write | stories:revise | `id` | Propose a new revision of one story. |
| `publish-story` | write | stories:publish | `id` | Publish one approved story by ID. Same permission check and audit row as the editorial screen. |
| `queue-media-upload` | write | media:write | `media_id` | Queue one media attachment for upload as a background job. Does not send bytes. |
| `queue-morning-mail` | write | distribution:queue | — | Queue Morning mail for one list or all lists. Morning mail must be on. |
| `queue-newsletter` | write | distribution:queue | `edition`, `language`, `stories` | Queue the edition newsletter for one desk and language. |
| `queue-post` | write | distribution:queue | `id` | Queue one social post for a published story. |
| `queue-transactional-mail` | write | mail:write | `to`, `subject`, `text` | Queue one transactional email job. The background worker sends it later. No real mail is sent by this command. |
| `queue-youtube-upload` | write | media:upload | `media_id` | Queue a private YouTube upload job. |
| `reader-set-status` | write | readers:write | `user_id`, `status` | Set one reader subscription status (paid, free or expired) through the entitlement path. |
| `readers-summary` | read | readers:read | — | Read HarborDesk reader status: newsletter totals, Stripe mode and health, support and donation totals, coupons, micropay and paywall settings. No reader addresses or keys. |
| `reject-ai-job` | write | ai:approve | `job_id` | Reject one awaiting AI Desk job. The command never runs. Needs human approval rights. |
| `reject-placement` | write | ads:reject | `id` | Reject one ad placement creative. Operator action. |
| `replay-delivery` | write | webhooks:manage | `id` | Put one failed webhook delivery back in the queue with a fresh attempt count. Safe mode: pass confirm=true. Supports dry_run=true. |
| `request-popup` | write | popup:write | `story_id` | Request a breaking popup for one published story. The request enters the editor approval queue, or is approved at once for a level A breaking request when the desk rule allows it. |
| `restore-layout-version` | destructive | newspaper:write | `edition`, `version` | Restore one saved newspaper layout version as the active layout. Safe mode: pass confirm=true. Supports dry_run=true. |
| `retry-job` | write | jobs:write | `id` | Retry one failed, refused or cancelled background job item. |
| `run-migration` | destructive | compat:write | `rows` | Apply legacy rows into bd_story posts and redirects. Safe mode: pass confirm=true. Supports dry_run=true. |
| `run-newsdesk` | write | newsdesk:write | `desk` | Trigger one local news desk for one day: queue the collect job, run workers and return the summary. |
| `save-ai-role` | write | ai:write | `role_key` | Create or update one AI worker role. Partial input keeps the other fields. |
| `save-ai-skill` | write | ai:write | `skill_key` | Create or update one skill entry in the WordPress skill registry. Hermes keeps the prompt text; this stores the role binding, allowed commands and prompt version. |
| `save-blocks-settings` | write | blocks:write | — | Save block settings: the look, the list of switched-off blocks, or one tape place. |
| `save-editions` | write | editions:save | `editions` | Save the edition registry from a list of edition objects. |
| `save-global-front-page` | write | front:write | `ids` | Save the Global desk front-page list as published story IDs in display order. Global list only; desk front pages are separate. Admin or a service identity with the front:write scope. Supports dry_run=true. |
| `save-newspaper-layout` | write | newspaper:write | `edition`, `layout` | Save the newspaper layout for one edition (pages, articles, ads). Admin or a service identity with the newspaper:write scope. Supports dry_run=true. |
| `save-popup-settings` | write | popup:write | — | Save popup rules for one desk, or the global defaults when desk is empty. Partial input keeps the other settings. |
| `save-presentation` | write | presentations:write | `edition`, `language`, `settings` | Save presentation settings for one edition and language. |
| `save-series` | write | series:write | — | Create or update one series term (name, slug, cover, order). |
| `search-stories` | read | stories:read | — | Search stories the caller may read. |
| `security-status` | read | site:read | — | Read AegisDesk security status: configuration checks, MFA provider, Core Web Vitals, security headers, cron, audit errors and service scopes. |
| `seo-settings-save` | write | seo:write | — | Save SEO settings: canonical base URL, hreflang, sitemap and draft noindex flags. |
| `seo-status` | read | site:read | — | Read LumenDesk search status: full-text search, sitemap URLs and published story count. |
| `set-plugin-state` | destructive | plugins:manage | `plugin`, `active` | Activate or deactivate one Blank Desk plugin. Safe mode: pass confirm=true. Supports dry_run=true. |
| `set-story-importance` | write | importance:write | `story_id` | Set tier, score, reasons, evidence, popup flag, popup expiry and homepage weight for one story. Partial input keeps the other fields. |
| `site-stats` | read | stats:read | — | Read site statistics: views per story, desk and language, StatDesk geo and heat totals, most read stories and conversion counts. No personal data. |
| `site-status` | read | site:read | — | Read site health: WordPress and PHP version, plugin counts, schema version, desks, tools. |
| `statdesk-refresh` | write | stats:write | — | Recompute the StatDesk totals for the last 30 days and save the summary cache. |
| `submit-ai-job` | write | ai:write | `role_key`, `target_command` | Submit one job for an AI role and skill. Use target_command for the command to run (the REST command name is submit-ai-job). The policy check decides: run now (level A safe), wait for human approval (level B/C or dangerous command) or block. |
| `sync-ai-skills` | write | ai:write | `skills` | Upsert a list of skills sent by Hermes. Each item needs skill_key; other fields are optional. Returns created, updated and invalid counts. |
| `trigger-backup` | destructive | backup:write | — | Create one site backup now. Safe mode: pass confirm=true. Supports dry_run=true. |
| `wire-refresh` | write | wire:write | — | Refresh wire data caches: clears exchange rate and weather transients and records the refresh time. |
| `wire-status` | read | wire:read | — | Read Wire editions and the local strip parts (date, name day, issue). No remote weather or rate call. |
