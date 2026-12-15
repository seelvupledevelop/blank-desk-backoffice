=== Blank Desk MCP Server ===
Contributors: eclecticedition
Requires at least: 6.5
Requires PHP: 8.2
Tested up to: 7.2
Stable tag: 1.0.0
License: GPL-2.0-or-later

MCP server for a Blank Desk site. One Streamable HTTP endpoint (/wp-json/blank-desk/v1/mcp) lets Claude, ChatGPT, Cursor, Codex or any MCP client list tools and call them with an API key. Tools cover all mapped Hermes/Cowboy commands, story approve and publish, bulk approve/publish plan execution, desk directory, site status and Blank Desk plugin on/off.

== Keys and safety ==
Keys are created in Settings -> Blank Desk MCP or with WP-CLI (wp bd-mcp key create). A key is shown once and stored only as a SHA-256 hash. Each key owns a WordPress user, a scope (read, write, admin) and a per-minute rate limit (120 by default). Safe mode: destructive tools need confirm=true. Every tool accepts dry_run=true to preview with no change. Every call writes one audit row.

== Commands (WP-CLI) ==
wp bd-mcp status
wp bd-mcp tools
wp bd-mcp key create --name=Claude --user=deskadmin --scope=write
wp bd-mcp key list
wp bd-mcp key revoke <id>
wp bd-mcp call search-stories --params='{"edition":"global"}'
wp bd-mcp call set-plugin-state --params='{"plugin":"blank-desk-seo","active":true,"confirm":true}'
wp bd-mcp call publish-story --params='{"id":123}'
wp bd-mcp call execute-plan --params='{"job_id":45,"digest":"<digest>","confirm":true}'

== Standalone use ==
The plugin folder is self-contained. Without Blank Desk Core or Automation it still serves its built-in tools (site status, desk directory, plugin list, plugin on/off) and reads the bd_editions option when present. Commands from the Hermes/Cowboy registry appear only when blank-desk-automation is active. It calls sibling code through function_exists() only.

== Data and safety ==
No secrets are stored in the plugin folder. The plugin never sends email, publishes a story or spends money by itself: a tool call needs a valid key and passes the same permission check as REST.
