# Skills

One skill per plugin. Each skill is a small, self-contained capability a Hermes AI agent
or an MCP client can invoke. Read the command map (`hermes-command-map.md`) for the
full command list and gaps.

Native Hermes newsroom skills live in `hermes/skills/` with the shared policy
`hermes/policy/editorial-policy.md`, article contract `hermes/schemas/article-contract.json`,
and role map `hermes/ai-desk-map.json`. Run `sh install-hermes.sh` to install them.
For the exact rules of every command, read `docs/command-do-dont.md`.

## Core
- **blank-desk-core** — Registries, routes, story type, migrations. Theme-independent base for all other plugins.
  Skills: site-status, get-editions, save-editions, desk-directory, list-plugins, set-plugin-state, get-newspaper-layout, save-newspaper-layout, list-layout-versions, restore-layout-version, get-global-front-page, save-global-front-page.

## Editorial
- **blank-desk-editorial** — Desk ACL, workflow, issues, front-page placements, bulk jobs.
  Skills: search-stories, create-draft, propose-revision, bulk-approve, bulk-publish, bulk-move-section,
  plan-front-page, approve-story, publish-story, execute-plan, find-duplicate-stories, list-revisions,
  editorial-queue, list-issues, list-corrections, list-editorial-templates, editorial-calendar, list-flags, list-crowdfund.

## Automation
- **blank-desk-automation** — REST API, Hermes/Cowboy commands, idempotency, webhooks, jobs.
  Skills: command registry, events (outbound signed + inbound), job queue, idempotency keys, list-jobs.

## SEO
- **blank-desk-seo** — Canonical, hreflang, sitemaps, NewsArticle schema. One producer.
  Skills: seo-status (read), seo-settings-save (write), create-redirect (write), list-redirects (read).

## Readers
- **blank-desk-readers** — Reader accounts, login, dashboard, cookie prefs, newsletter, paid/free
  status, paywall, privacy, retention. Stripe billing, checkout, portal, webhook, refunds,
  donations, dunning. Skills: propose-paywall, readers-summary, reader-set-status (write), billing, donations, retention.

## Ads
- **blank-desk-ads** — Ad slots, placements, house ads, ads.txt.
  Skills: propose-placement (write), approve-placement (write), reject-placement (write), list-ad-placements (read).

## Distribution
- **blank-desk-distribution** — Newsletters, share links, social job queue. Never a live send in tests.
  Skills: queue-post, queue-newsletter, queue-morning-mail, list-social-jobs.

## Media
- **blank-desk-media** — Podcast feed, media rights, video consent, upload queue.
  Skills: queue-youtube-upload (write), queue-media-upload (write), media-rights-set (write), media-status (read).

## Guard
- **blank-desk-guard** — Audit, diagnostics, security policies.
  Skills: security-status (read), audit-tail (read).

## Compat
- **blank-desk-compat** — Legacy helpers, shortcodes, migration path (dry-run/apply/verify/rollback).
  Skills: list-compat-runs, migration-status (read), run-migration (destructive, confirm=true).

## Activity
- **blank-desk-activity** — One activity log for clicks and actions. Does not replace audit trail.
  Skill: activity-tail (read).

## Users
- **blank-desk-users** — One log for login and auth events. Minimal data.
  Skill: login-log (read).

## Newsletter
- **blank-desk-newsletter** — Three lists, one editor, campaign drafts, morning mail.
  Skills: draft-newsletter (write), newsletter-status (read).

## Mail
- **blank-desk-mail** — Transactional email delivery with its own From address, log and queue.
  Skills: mail-status (read), queue-transactional-mail (write).

## Consent
- **blank-desk-consent** — Cookie and consent management. Functional/statistics/ads/media categories.
  Script gating until choice is saved. Skills: consent-status (read), consent-settings-save (write), consent-purge (destructive).

## StatDesk
- **blank-desk-statdesk** — Global statistics and heatmap. Country-level visitor map, per-day table,
  edition/language stats, most read article, hour-by-day heatmap. Consent-gated. No IP/UA stored.
  Skills: site-stats (read), statdesk-refresh (write).

## Scheduler
- **blank-desk-scheduler** (JobDesk) — Traceable background jobs. Action Scheduler runner,
  authorization, dedup, retries. Skills: list-job-queue (read), cancel-job (write), retry-job (write).

## Presentations
- **blank-desk-presentations** — Front-page plans, leads, carousel order, grids, quote styles,
  drop caps, image placement, animation presets. Skills: get-presentations (read), save-presentation (write).

## Backup
- **blank-desk-backup** — Full backup and restore. Checksummed manifest, scheduled retention.
  Skills: list-backups (read), trigger-backup (destructive, confirm=true).

## Market
- **blank-desk-market** — Price ticker, quote cards, screener, currency converter, chart, heatmap,
  economic calendar, market news, news ticker. Skills: market-status (read), market-refresh (write).

## Wire
- **blank-desk-wire** — Strip line (date, name day, issue, weather, exchange rates) and editions.
  Skills: wire-status (read), wire-refresh (write).

## Series
- **blank-desk-series** — Issues and series: series for a story, place in series, series box,
  next/previous, list of series, series page, widget, ordering, whole-series publish.
  Skills: list-series (read), save-series (write).


## Grid Elements
- **blank-desk-grid** — A newspaper page as a 4x6 grid of elements on desktop, tablet and mobile.
  Hermes reads a worksheet and pins stories, builds carousels, places widgets and saves versions.
  Skills: grid-list (read), grid-worksheet (read), grid-plan (plan), grid-autoplan (plan),
  grid-apply (write), grid-create (write), grid-restore (write).

## Blocks
- **blank-desk-blocks** — Front page as widgets: story grid, compact cards, ticker, carousel,
  price tape. Three looks. Theme-independent. Skills: blocks-status (read), save-blocks-settings (write).

## Newsdesk
- **blank-desk-newsdesk** — Multi-desk local-news pipeline: MariaDB job queue, atomic claims,
  stage workers (collect, rewrite, publish), fixture and RSS sources, AI provider with local stub,
  daily quota, publish locks, WP-CLI entry points. Skills: newsdesk-status (read), run-newsdesk (write).

## MCP
- **blank-desk-mcp** — Model Context Protocol server. AI agents list and call scoped tools over
  one endpoint with hashed keys, safe mode, dry run, rate limit and audit.
  Skills: all Hermes commands exposed as MCP tools + builtins (site-status, desk-directory,
  list-plugins, set-plugin-state, approve-story, publish-story, execute-plan,
  get/save-newspaper-layout, list-layout-versions, restore-layout-version,
  get/save-global-front-page, plus every new write command above).

## MCP resources and prompts
- **Resources** — `blankdesk://front-page/global`, `blankdesk://newspaper/latest`, `blankdesk://newspaper/{edition}`, `blankdesk://story/{id}`. Read-only views of the Global front page, newspaper layout and story text. Clients read facts once instead of copying into tool calls.
- **Prompts** — ready newsroom jobs: morning-edition-review, publish-approved-economy-stories, site-health-check, editorial-queue-review, newsletter-campaign-review, webhook-triage, backup-review, ads-placement-review, reader-billing-review, media-podcast-review, social-queue-review, security-audit-review, newspaper-layout-review, suite-feature-review. Each tells the client which read tools to call first and where a write needs operator approval.

## Legal docs
- **Legal docs** (terms-of-support, refund-policy, privacy-policy-support) served at
  `/terms-of-support/`, `/refund-policy/`, `/privacy-policy-support/`. Markdown converted to HTML.
  Skill: read and render legal docs.

## Webhooks
- **Webhooks** — Outbound signed events to endpoints (HMAC-SHA256, retry 1m/5m/30m/2h/6h).
  Inbound route `POST /wp-json/blank-desk/v1/webhooks/{provider}`. Stripe handled.
  Skills: list-webhooks, list-failed-deliveries, replay-delivery.