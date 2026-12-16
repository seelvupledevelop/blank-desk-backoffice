# MCP tools (generated)

Generated from the MCP tool catalog (`bd_mcp_tools()`), which is built from the same command
schema (`bd_hermes_command_registry()`), by `scripts/generate-command-docs.php`. Do not edit by hand.

- Tools: 124
- Kind: read 65, write 47, plan 5, destructive 7
- Required scope: admin 10, read 63, write 51
- Need `confirm=true`: `clear-story-importance`, `consent-purge`, `execute-plan`, `replay-delivery`, `restore-layout-version`, `run-migration`, `set-plugin-state`, `trigger-backup`
- Any tool accepts `dry_run=true` to validate and return the plan without changing data.

| Tool | Source | Kind | Required scope | Confirm | Required params | Description |
|---|---|---|---|---|---|---|
| `activity-tail` | builtin | read | read | no | — | Read the newest activity rows and the per-event totals for a day window. |
| `approve-ai-job` | registry | write | write | no | `job_id` | Approve one awaiting AI Desk job and run its command as the approver. Needs human approval rights. |
| `approve-placement` | registry | write | write | no | `id` | Approve one pending ad placement creative. Operator action. |
| `approve-story` | builtin | write | write | no | `id` | Approve one story by ID. Same permission check and audit row as the editorial screen. |
| `audit-tail` | builtin | read | read | no | — | Read the newest audit rows. Filter by target, action or outcome. No arguments are stored in the audit table. |
| `blocks-status` | builtin | read | read | no | — | Read Blocks status: block names, look, tape places, disabled blocks and the recent command log. |
| `bulk-approve` | registry | plan | write | no | `ids` | Plan an approval for a list of stories. Writes a plan only. |
| `bulk-move-section` | registry | write | write | no | `ids`, `section` | Move a list of stories to one section. |
| `bulk-publish` | registry | plan | write | no | `ids` | Plan a publish for a list of stories. Writes a plan only. |
| `cancel-job` | registry | write | write | no | `id` | Cancel one queued, running or failed background job item. |
| `cancel-popup` | registry | write | write | no | — | Cancel one pending or approved popup request by popup_id, or the active request for story_id. |
| `clear-story-importance` | registry | destructive | admin | yes | `story_id` | Remove the saved importance record and cache for one story, so it returns to automatic. Safe mode: pass confirm=true. |
| `comment-queue` | builtin | read | read | no | — | Read the QuillDesk comment moderation queue: author name, text, status and counts. No e-mail addresses or IP addresses. |
| `consent-purge` | registry | destructive | admin | yes | — | Delete consent log rows older than the retention window. Safe mode: pass confirm=true. |
| `consent-settings-save` | registry | write | write | no | — | Save consent banner and category text settings. |
| `consent-status` | builtin | read | read | no | — | Read ConsentDesk settings, the data level, statistics consent and recent consent rows. |
| `create-draft` | registry | write | write | no | `edition`, `language`, `primary_section` | Create one draft story. Never publishes. |
| `create-redirect` | registry | write | write | no | `from_path`, `to_path` | Create or replace one old-path to new-path redirect and refresh the redirect map. |
| `desk-directory` | builtin | read | read | no | — | List the Global desk and every local city desk: code, country, city and languages. |
| `draft-newsletter` | registry | write | write | no | `list_key`, `subject` | Draft or edit one newsletter campaign. Never sends. |
| `dunning-status` | builtin | read | read | no | — | Read failed-renewal dunning states: schedule, counts, due retries and recent rows. No e-mail addresses. |
| `editorial-calendar` | builtin | read | read | no | — | Read editorial deadlines in a date window. |
| `editorial-queue` | builtin | read | read | no | — | Read the QuillDesk newsroom queue for one post status, with the count the caller may review. |
| `execute-plan` | builtin | destructive | admin | yes | `job_id`, `digest` | Run one saved bulk approve or publish plan by job_id and digest. Safe mode: pass confirm=true. Supports dry_run=true. |
| `find-duplicate-stories` | builtin | read | read | no | `title` | Find stories that look like a duplicate of a title. |
| `front-page-placements` | builtin | read | read | no | — | List QuillDesk front-page placement slots: desk, language, slot, story IDs, layout and schedule. Filter by desk or language. |
| `get-ai-audit` | registry | read | read | no | — | Read AI Desk audit rows with filters: role, skill, job, story, command, actor type, state, days and limit. |
| `get-ai-job` | registry | read | read | no | `job_id` | Read one AI Desk job by job_id. |
| `get-ai-role` | registry | read | read | no | `role_key` | Read one AI worker role by role_key. |
| `get-ai-skill` | registry | read | read | no | `skill_key` | Read one AI skill by skill_key. |
| `get-editions` | registry | read | read | no | — | Read the saved edition registry. |
| `get-global-front-page` | builtin | read | read | no | — | Read the Global desk front-page list: story IDs and their titles, status, desk and URL. |
| `get-newspaper-layout` | builtin | read | admin | no | — | Read the newspaper layout for one edition (YYYY-MM-DD) or the latest edition. Admin or a service identity with the newspaper:read scope. |
| `get-popup-settings` | registry | read | read | no | — | Read the global popup rules and the effective rules for one desk, if given. |
| `get-presentations` | builtin | read | read | no | — | Read PageDesk front-page presentation settings for one desk and language. |
| `get-story-importance` | registry | read | read | no | `story_id` | Read score, tier, reasons, popup flag and homepage weight for one story. |
| `grid-apply` | registry | write | write | no | `key` | Apply grid changes: pin articles, create carousels, place widgets, move, resize or remove elements. Needs a note and saves a new version. With draft=true it only plans and writes nothing. |
| `grid-autoplan` | registry | plan | write | no | `key` | Plan the front page from a short brief: top_story, section, story_count, ad_cells. Uses the story catalog and returns pin, carousel, list, heading and ad operations. Writes nothing. |
| `grid-create` | registry | write | write | no | `key` | Create an empty page grid with a key and title. |
| `grid-list` | registry | read | read | no | — | List the page grids of the site: key, title, surface, version and last update. |
| `grid-plan` | registry | plan | write | no | `key`, `operations` | Plan a grid change (pin articles or a section, carousels, lists, widgets, move, resize, remove). Checks cells and overlaps and returns the new layout. Writes nothing. |
| `grid-restore` | registry | write | write | no | `key`, `version` | Restore one saved version of a grid as a new version (roll back in one call). |
| `grid-worksheet` | registry | read | read | no | `key` | Read one page as a grid worksheet: cells A1 to F4, elements, types, sections, recent stories with pin marks, ad cells. Writes nothing. |
| `headline-ab` | builtin | read | read | no | — | Read QuillDesk headline A/B tests: variants, clicks and winner for one story, or recent stories with variants. |
| `list-ad-placements` | builtin | read | read | no | — | List EmberDesk ad placements, the slot registry and the ads.txt body. |
| `list-ai-jobs` | registry | read | read | no | — | List AI Desk jobs with state, role, skill, command and timestamps. |
| `list-ai-roles` | registry | read | read | no | — | List AI worker roles with level, desk, allowed commands, limits and active flag. |
| `list-ai-skills` | registry | read | read | no | — | List AI skills in the WordPress skill registry with role binding, allowed commands, prompt version and source. |
| `list-backups` | builtin | read | read | no | — | List SafeDesk backups with kind, status, size, checksum and time, plus the backup settings. No file paths. |
| `list-compat-runs` | builtin | read | read | no | — | Read BridgeDesk migration runs and the legacy compatibility map. |
| `list-corrections` | builtin | read | read | no | — | Read the public corrections log, newest first. |
| `list-crowdfund` | builtin | read | read | no | — | List QuillDesk crowdfunding campaigns. |
| `list-editorial-templates` | builtin | read | read | no | — | List story templates with their block counts. Pass a name to read one template. |
| `list-failed-deliveries` | builtin | read | read | no | — | List webhook delivery rows by status (failed by default) with endpoint, attempts and last error. Payloads are not returned. |
| `list-flags` | builtin | read | read | no | — | Read the feature flags of the suite (referral, first-click-free, engagement, coupons and any other flag). |
| `list-important-stories` | registry | read | read | no | — | List stories by desk, language, tier, minimum score, popup flag and time window. |
| `list-issues` | builtin | read | read | no | — | List QuillDesk issues for one desk, or the published issue archive. |
| `list-job-queue` | builtin | read | read | no | — | Read the JobDesk background queue: counts by status and kind, the runner in use, and recent queue items. No job payloads, targets or message data. |
| `list-jobs` | builtin | read | read | no | — | Read the automation job queue: recent jobs, one kind or one status, plus queued, failed and refused counts per kind. No job payloads, targets or message data. |
| `list-layout-versions` | registry | read | read | no | — | List saved newspaper layout versions for one edition (default latest edition). |
| `list-memberships` | builtin | read | read | no | — | List newsroom desk memberships: user, desk, role, languages and sections. Filter by desk, role or user. No e-mail addresses. |
| `list-plugins` | builtin | read | admin | no | — | List installed plugins with version and active state. Default: Blank Desk plugins only. |
| `list-popup-queue` | registry | read | read | no | — | List popup requests by desk, language, tier and state. Use pending_only or history_only for the queue and history views. |
| `list-privacy-requests` | builtin | read | read | no | — | Read reader privacy request records: masked e-mail, purpose, verified state and expiry. No tokens or token hashes. |
| `list-redirects` | builtin | read | read | no | — | List stored redirects (old path to canonical path). |
| `list-referrals` | builtin | read | read | no | — | Read reader referral totals and top referrers: user ids, referral counts, credit days and access dates. No e-mail addresses, codes or links. |
| `list-revisions` | builtin | read | read | no | `id` | List the saved revisions of one story. |
| `list-series` | builtin | read | read | no | — | List Series terms with part counts and the box settings. |
| `list-social-jobs` | builtin | read | read | no | — | List RelayDesk social post jobs by status, newest first. No job payloads, targets or message data. |
| `list-webhooks` | builtin | read | read | no | — | List outbound webhook endpoints: name, URL, events, active state and last delivery. Secrets are never returned. |
| `login-log` | builtin | read | read | no | — | Read the newest login and auth rows with counts per result. No plain login names or passwords. |
| `mail-status` | builtin | read | read | no | — | Read MailDesk delivery status: counts per stream, recent rows with masked addresses, and safe settings (no password). |
| `market-refresh` | registry | write | write | no | — | Refresh market data caches: clears stock, coin, currency and calendar transients and records the refresh time. |
| `market-status` | builtin | read | read | no | — | Read Market settings (API key redacted), the parts and the designs. |
| `media-rights-set` | registry | write | write | no | `attachment_id`, `rights` | Set the rights state (and optional licence) of one media attachment. |
| `media-status` | builtin | read | read | no | — | Read EchoDesk media status: podcast shows, recent episodes, YouTube configuration and the upload queue. |
| `migration-status` | builtin | read | read | no | — | Read the schema version and the pending migration steps. |
| `newsdesk-status` | builtin | read | read | no | — | Read Newsdesk status: job counts, drafts, reviews, locks, breaking banner and pinned story for one desk and day. |
| `newsletter-status` | builtin | read | read | no | — | Read newsletter status: lists, subscriber counts, campaigns, Morning mail lists and recent campaign failures. One campaign by id when asked. |
| `plan-front-page` | registry | plan | write | no | `ids` | Check which stories may go on the front page. Writes nothing. |
| `preview-popup` | registry | read | read | no | `story_id` | Build a preview of the popup card for one story without creating a queue request. Returns the fields and escaped HTML. |
| `propose-paywall` | registry | write | write | no | `id`, `paywall_status` | Propose a paywall state for one story. |
| `propose-placement` | registry | write | write | no | — | Propose an ad placement. It waits for operator approval. |
| `propose-revision` | registry | write | write | no | `id` | Propose a new revision of one story. |
| `publish-story` | builtin | write | write | no | `id` | Publish one approved story by ID. Same permission check and audit row as the editorial screen. |
| `queue-media-upload` | registry | write | write | no | `media_id` | Queue one media attachment for upload as a background job. Does not send bytes. |
| `queue-morning-mail` | registry | write | write | no | — | Queue Morning mail for one list or all lists. Morning mail must be on. |
| `queue-newsletter` | registry | write | write | no | `edition`, `language`, `stories` | Queue the edition newsletter for one desk and language. |
| `queue-post` | registry | write | write | no | `id` | Queue one social post for a published story. |
| `queue-transactional-mail` | registry | write | write | no | `to`, `subject`, `text` | Queue one transactional email job. The background worker sends it later. No real mail is sent by this command. |
| `queue-youtube-upload` | registry | write | write | no | `media_id` | Queue a private YouTube upload job. |
| `reader-set-status` | registry | write | write | no | `user_id`, `status` | Set one reader subscription status (paid, free or expired) through the entitlement path. |
| `readers-summary` | builtin | read | read | no | — | Read HarborDesk reader status: newsletter totals, Stripe mode and health, support and donation totals, coupons, micropay and paywall settings. No reader addresses or keys. |
| `reject-ai-job` | registry | write | write | no | `job_id` | Reject one awaiting AI Desk job. The command never runs. Needs human approval rights. |
| `reject-placement` | registry | write | write | no | `id` | Reject one ad placement creative. Operator action. |
| `replay-delivery` | builtin | write | write | yes | `id` | Put one failed webhook delivery back in the queue with a fresh attempt count. Safe mode: pass confirm=true. Supports dry_run=true. |
| `request-popup` | registry | write | write | no | `story_id` | Request a breaking popup for one published story. The request enters the editor approval queue, or is approved at once for a level A breaking request when the desk rule allows it. |
| `restore-layout-version` | registry | destructive | admin | yes | `edition`, `version` | Restore one saved newspaper layout version as the active layout. Safe mode: pass confirm=true. Supports dry_run=true. |
| `retry-job` | registry | write | write | no | `id` | Retry one failed, refused or cancelled background job item. |
| `run-migration` | registry | destructive | admin | yes | `rows` | Apply legacy rows into bd_story posts and redirects. Safe mode: pass confirm=true. Supports dry_run=true. |
| `run-newsdesk` | registry | write | write | no | `desk` | Trigger one local news desk for one day: queue the collect job, run workers and return the summary. |
| `save-ai-role` | registry | write | write | no | `role_key` | Create or update one AI worker role. Partial input keeps the other fields. |
| `save-ai-skill` | registry | write | write | no | `skill_key` | Create or update one skill entry in the WordPress skill registry. Hermes keeps the prompt text; this stores the role binding, allowed commands and prompt version. |
| `save-blocks-settings` | registry | write | write | no | — | Save block settings: the look, the list of switched-off blocks, or one tape place. |
| `save-editions` | registry | write | write | no | `editions` | Save the edition registry from a list of edition objects. |
| `save-global-front-page` | builtin | write | write | no | `ids` | Save the Global desk front-page list as published story IDs in display order. Global list only; desk front pages are separate. Admin or a service identity with the front:write scope. Supports dry_run=true. |
| `save-newspaper-layout` | builtin | write | admin | no | `edition`, `layout` | Save the newspaper layout for one edition (pages, articles, ads). Admin or a service identity with the newspaper:write scope. Supports dry_run=true. |
| `save-popup-settings` | registry | write | write | no | — | Save popup rules for one desk, or the global defaults when desk is empty. Partial input keeps the other settings. |
| `save-presentation` | registry | write | write | no | `edition`, `language`, `settings` | Save presentation settings for one edition and language. |
| `save-series` | registry | write | write | no | — | Create or update one series term (name, slug, cover, order). |
| `search-stories` | registry | read | read | no | — | Search stories the caller may read. |
| `security-status` | builtin | read | read | no | — | Read AegisDesk security status: configuration checks, MFA provider, Core Web Vitals, security headers, cron, audit errors and service scopes. |
| `seo-settings-save` | registry | write | write | no | — | Save SEO settings: canonical base URL, hreflang, sitemap and draft noindex flags. |
| `seo-status` | builtin | read | read | no | — | Read LumenDesk search status: full-text search, sitemap URLs and published story count. |
| `set-plugin-state` | builtin | destructive | admin | yes | `plugin`, `active` | Activate or deactivate one Blank Desk plugin. Safe mode: pass confirm=true. Supports dry_run=true. |
| `set-story-importance` | registry | write | write | no | `story_id` | Set tier, score, reasons, evidence, popup flag, popup expiry and homepage weight for one story. Partial input keeps the other fields. |
| `site-stats` | builtin | read | read | no | — | Read site statistics: views per story, desk and language, StatDesk geo and heat totals, most read stories and conversion counts. No personal data. |
| `site-status` | builtin | read | read | no | — | Read site health: WordPress and PHP version, plugin counts, schema version, desks, tools. |
| `statdesk-refresh` | registry | write | write | no | — | Recompute the StatDesk totals for the last 30 days and save the summary cache. |
| `submit-ai-job` | registry | write | write | no | `role_key`, `target_command` | Submit one job for an AI role and skill. Use target_command for the command to run (the REST command name is submit-ai-job). The policy check decides: run now (level A safe), wait for human approval (level B/C or dangerous command) or block. |
| `sync-ai-skills` | registry | write | write | no | `skills` | Upsert a list of skills sent by Hermes. Each item needs skill_key; other fields are optional. Returns created, updated and invalid counts. |
| `trigger-backup` | registry | destructive | admin | yes | — | Create one site backup now. Safe mode: pass confirm=true. Supports dry_run=true. |
| `wire-refresh` | registry | write | write | no | — | Refresh wire data caches: clears exchange rate and weather transients and records the refresh time. |
| `wire-status` | builtin | read | read | no | — | Read Wire editions and the local strip parts (date, name day, issue). No remote weather or rate call. |
