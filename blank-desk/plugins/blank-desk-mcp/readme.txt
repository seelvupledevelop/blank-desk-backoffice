=== Blank Desk MCP Server ===
Contributors: eclecticedition
Requires at least: 6.5
Requires PHP: 8.2
Tested up to: 7.2
Stable tag: 1.1.0
License: GPL-2.0-or-later

MCP server for a Blank Desk site. One Streamable HTTP endpoint (/wp-json/blank-desk/v1/mcp) lets Claude, ChatGPT, Cursor, Codex or any MCP client list tools and call them with an API key. Tools cover all mapped Hermes/Cowboy commands, story approve and publish, bulk approve/publish plan execution, desk directory, site status, Blank Desk plugin on/off, newspaper layout, the Global front page, and read tools for every plugin: stats, jobs, backups, ads, newsletter, audit, webhooks, editorial, SEO, readers, distribution, media, guard, compat, activity, users, mail, consent, presentations, newsdesk, market, wire, series, blocks, memberships, headline A/B, comment queue, front-page placements, referrals, dunning and privacy requests.

== Keys and safety ==
Keys are created in Settings -> Blank Desk MCP or with WP-CLI (wp bd-mcp key create). A key is shown once and stored only as a SHA-256 hash. Each key owns a WordPress user, a scope (read, write, admin) and a per-minute rate limit (120 by default). Safe mode: destructive tools and replay-delivery need confirm=true. Every tool accepts dry_run=true to preview with no change. Every call writes one audit row. Read tools never return API keys, passwords, webhook secrets or full e-mail addresses.

== Resources and prompts ==
resources/list exposes the Global front page, the latest newspaper layout and the newest stories the key owner may read. resources/templates/list adds blankdesk://story/{id} and blankdesk://newspaper/{edition}. resources/read returns story text or layout JSON with the same permission as the matching tool. prompts/list returns ready newsroom jobs: morning edition review, publish approved economy stories, site health, editorial queue, newsletter, webhook triage, backups, ads, reader billing, media, social queue, security audit, newspaper layout and suite feature review.

== Webhook operations ==
list-webhooks shows endpoints without secrets. list-failed-deliveries shows failed, queued or delivered rows with attempts and last error. replay-delivery puts one failed row back in the queue; it needs confirm=true and supports dry_run=true.

== Commands (WP-CLI) ==
wp bd-mcp status
wp bd-mcp tools
wp bd-mcp key create --name=Claude --user=deskadmin --scope=write
wp bd-mcp key list
wp bd-mcp key revoke <id>
wp bd-mcp call search-stories --params='{"edition":"global"}'
wp bd-mcp call list-jobs --params='{"kind":"newsletter","limit":5}'
wp bd-mcp call list-failed-deliveries --params='{"status":"failed"}'
wp bd-mcp call replay-delivery --params='{"id":12,"confirm":true}'
wp bd-mcp call set-plugin-state --params='{"plugin":"blank-desk-seo","active":true,"confirm":true}'
wp bd-mcp call publish-story --params='{"id":123}'
wp bd-mcp call execute-plan --params='{"job_id":45,"digest":"<digest>","confirm":true}'

== Standalone use ==
The plugin folder is self-contained. Without Blank Desk Core or Automation it still serves site status, desk directory, plugin list and plugin on/off. A read tool whose plugin is not active returns bd_mcp_unavailable. Commands from the Hermes/Cowboy registry appear only when blank-desk-automation is active. It calls sibling code through function_exists() only.

== Data and safety ==
No secrets are stored in the plugin folder. The plugin never sends email, publishes a story or spends money by itself: a tool call needs a valid key and passes the same permission check as REST.
