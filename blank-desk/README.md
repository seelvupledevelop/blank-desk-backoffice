# Blank Desk plugins

31 plugins in `plugins/`. Each folder is self-contained and can be sold on its own.
Full feature list with sale names: `PLUGIN-FEATURES-LIST.md` in the project root.

## Plugins
- blank-desk-core: shared admin UI, directory, helpers, doctor.
- blank-desk-editorial: stories, issues, workflow, approval, corrections, templates, feature flags, funnel analytics.
- blank-desk-automation: REST API, Hermes commands, jobs, webhooks, AI command endpoint.
- blank-desk-seo: canonical, hreflang, sitemaps, structured data, feeds, search.
- blank-desk-readers: accounts, login, dashboard, paywall, metered reads, first-click-free, referral, engagement, coupons, saved stories, native votes, GDPR, retention, Stripe test-mode billing, refunds, donations.
- blank-desk-ads: ad slots, placements, house ads, ads.txt.
- blank-desk-distribution: newsletters, share links, social job queue.
- blank-desk-media: podcast upload, show and episode RSS feeds, front-end podcast player, media rights, video consent, floating picture and video, YouTube upload queue.
- blank-desk-guard: audit, diagnostics, security policies, perf.
- blank-desk-compat: legacy `change_*` helpers, shortcodes, migration path.
- blank-desk-activity: one activity log for clicks and actions.
- blank-desk-users: login and auth event log.
- blank-desk-newsletter: three lists, campaign editor, morning mail on real cron.
- blank-desk-mail: transactional email delivery and log.
- blank-desk-consent: cookie consent, script gating.
- blank-desk-statdesk: country visitor map, per-day table, most read, heatmap (consent gated).
- blank-desk-scheduler: traceable background jobs.
- blank-desk-presentations: front-page plans, leads, carousel order, grids.
- blank-desk-backup: full backup and restore with checksummed manifest.
- blank-desk-market: price ticker, quote cards, screener, converter, charts, calendar.
- blank-desk-wire: strip line (date, name day, desk clock, issue, weather, rates) and editions.
- blank-desk-series: issues, series, next/previous part, series page.
- blank-desk-blocks: front-page widgets, grids, rows, ticker, carousel.
- blank-desk-newsdesk: multi-desk local-news pipeline with MariaDB job queue.
- blank-desk-mcp: MCP server endpoint, hashed keys, scopes, safe mode, dry run, audit, WP-CLI. Docs: `docs/mcp-server.md`.
- blank-desk-antispam: local self-learning comment and contact form spam filter, quarantine, blocklists, Elementor/CF7/Jetpack/WPForms hooks. Docs: `docs/antispam-plugin.md`.
- blank-desk-ad-tracker-notice: floating reader notice when the Advert block or statistics tracker is on, with ad/tracker controls and an admin warning. Docs: `docs/ad-tracker-notice-plugin.md`.
- blank-desk-story-importance: one importance record per story (tier, score, reasons, evidence, popup flag, homepage weight), story edit box, helpers and commands. Docs: `docs/story-importance-plugin.md`.
- blank-desk-ai-desk: AI worker role registry, skill registry, task queue, human approval flow, policy check, append-only audit log and signed Hermes bridge. Docs: `docs/ai-desk-plugin.md`.
- blank-desk-breaking-popup: bottom-right breaking popup card with editor approval queue, per-desk rules, history and reader events. Docs: `docs/breaking-popup-plugin.md`.

## Podcast player
Shortcode: `[bd_podcast_player show="main"]`. Empty `episode` shows the newest episode of the show; `episode="GUID"` pins one episode; `cover="https://..."` overrides the cover.
The widget shows cover, play/pause, show name, episode title, time, a seekable waveform, and Save to Spotify, Share, Subscribe and Description.
Episodes and show settings live in Blank Desk → Podcast. The MP3 plays in the browser with a native `<audio>` element.
Spotify reads `/feed/podcast/` or `/feed/podcast/{show}/`; submit that URL in Spotify for Podcasters. No Spotify API call is made from the site.

## Hermes AI setup for any news site
- One command: `sh install-hermes.sh` (or `sh scripts/install-hermes-ai.sh`). It starts the stack, activates AI Desk, MCP and automation, creates local keys once, syncs 23 roles (unlimited daily jobs per role, 0 = no cap) and 24 skills, and configures Hermes when the command exists.
- Reusable package: `hermes/` has the editorial policy, article contract, role/skill map and native skills. Docs: `hermes/README.md`, `docs/newsroom-ai-skills-research.md`.
- Command DO and DON'T rules: `docs/command-do-dont.md` covers every command. `docs/command-reference.md` and `docs/mcp-tools.md` are generated lists.
- AI Desk docs: `docs/ai-desk-plugin.md`. Default role limit is unlimited (0 = no cap) across all desks; existing finite caps upgrade to unlimited automatically.

## AI and MCP
- Command map: `docs/hermes-command-map.md` lists every feature and every Hermes AI / MCP command.
- Operator notes: `docs/operator-release-notes-2026-12-16.md` (30 new commands and the confirm rule) and `docs/operator-command-notes.md` (older 71 commands by group).
- Generated lists: `docs/command-reference.md` (all commands), `docs/mcp-tools.md` (all MCP tools) and `plugins/blank-desk-automation/schemas/commands.json` (the command schema). Rebuild them with `sh scripts/generate-command-docs.sh`.
- MCP endpoint: `/wp-json/blank-desk/v1/mcp` (bearer key, scopes, safe mode, audit).
- AI by command: `/blank-desk/v1/ai/{command}` and `/commands/execute` require `bd_rest_can_write` (signed-in editor or service membership).
- Webhooks: `/blank-desk/v1/webhooks/{provider}` is public but verifies provider signatures internally before acting.
- Admin handlers check `current_user_can('manage_options')` and nonces.
- Human editors use cookie auth and `manage_options` / `edit_posts` capabilities.

## New features (default off via feature flags)
- referral: reader invites reader; credit grants temporary paid access.
- first-click-free: crawlers and first N reads see full story.
- engagement: win-back, churn scoring, send-time, digest, personal feed, recommendations.
- coupons: promo codes at checkout.
- templates: story templates.
- autotag: auto-tagging and topic extraction.
- plagiarism: duplicate content and image detection.
- flags: feature flags and gradual rollout.
- funnel: signup-to-paid funnel analytics.

Enable a feature by setting its flag in `bd_feature_flags` (percent 100, enabled true). Referral and first-click-free are on by default.

## Checks
```bash
# pure checks
docker run --rm -v "$PWD:/w" -w /w wordpress:cli-php8.3 php tests/run.php

# one live suite on the staging stack
docker compose -f docker-compose.staging.yml --profile cli run --rm cli \
  --allow-root eval-file wp-content/plugins/blank-desk-media/tests/live-media.php
```

Docs: `docs/` (architecture, route contract, permission matrix, runbook, MCP server, release report, Hermes command map `hermes-command-map.md`, operator command notes `operator-command-notes.md`).
