# MCP Server — blank-desk-mcp

Date: 2026-12-15. Owner: `blank-desk-mcp` (plugin folder `plugins/blank-desk-mcp/`).

One Model Context Protocol endpoint lets an AI agent (Claude, ChatGPT, Cursor, Codex,
any MCP client) control a Blank Desk site with commands: read, plan, write, publish,
and switch Blank Desk plugins on or off.

Cowboy MCP (the public plugin this follows) is free: GPL-2.0, no paid tier, no usage
meter, self-hosted. This plugin gives the same shape for Blank Desk, inside the suite.

## Endpoint

- `POST /wp-json/blank-desk/v1/mcp` — MCP over Streamable HTTP, JSON-RPC 2.0, stateless.
- `GET /wp-json/blank-desk/v1/mcp` — readiness: name, version, endpoint, key count, tool count, state (`ready` or `no_keys`). No secrets.

Methods: `initialize`, `notifications/initialized` (202, no body), `ping`, `tools/list`, `tools/call`. Batch arrays are accepted.
Auth: `Authorization: Bearer <key>`. Missing, bad or revoked key → 401 with JSON-RPC error -32001. Over rate limit → 429.

## Tools (27)

16 come from the Hermes/Cowboy command registry (`blank-desk-automation`) and run through
`bd_automation_run_ai_command()`, so the permission check, schema validation and audit
row are the same as `/ai` and the admin screen:

`search-stories`, `create-draft`, `propose-revision`, `bulk-approve`, `bulk-publish`,
`plan-front-page`, `propose-placement`, `propose-paywall`, `queue-youtube-upload`,
`queue-post`, `bulk-move-section`, `queue-newsletter`, `draft-newsletter`,
`queue-morning-mail`, `get-editions`, `save-editions`.

11 are built in:

| Tool | Kind | Scope | What it does |
|---|---|---|---|
| `site-status` | read | read | WordPress/PHP version, schema, desks, plugin count, tool count |
| `desk-directory` | read | read | Global desk and all local desks: code, country, city, languages |
| `list-plugins` | read | admin | Installed plugins with version and active state (`all=true` for every plugin) |
| `set-plugin-state` | destructive | admin | Activate or deactivate one `blank-desk-*` plugin. Needs `confirm=true` |
| `approve-story` | write | write | Approve one story by ID (same check and audit as the editorial screen) |
| `publish-story` | write | write | Publish one approved story by ID (same check and audit as the editorial screen) |
| `execute-plan` | destructive | admin | Run one saved bulk approve or publish plan by `job_id` and `digest`. Needs `confirm=true` |
| `get-newspaper-layout` | read | admin | Read one edition layout or the latest (`edition` optional). Admin or service scope `newspaper:read` |
| `save-newspaper-layout` | write | admin | Save one edition layout (`edition`, `layout`). Admin or service scope `newspaper:write`; supports `dry_run` |
| `get-global-front-page` | read | read | Read the Global desk front-page list: story IDs and rows (title, status, desk, URL) |
| `save-global-front-page` | write | write | Save the Global desk front-page list from published story IDs. Admin or service scope `front:write`; supports `dry_run` |

## One catalog for Hermes AI (MCP + how + webhooks)

`GET /wp-json/blank-desk/v1/ai/catalog` is the single collection Hermes AI reads. Since
version 2 it returns:

- `commands` — every command Hermes can run. The 16 automation commands plus the 11 built-in
  tools of this plugin, registered through `bd_hermes_commands`. Each row has name, description,
  ability, kind, maps_to, schema and allowed.
- `mcp` — the how: endpoint, protocol, transport, methods, auth header and key creation,
  scopes, safety rules (safe mode, dry run, rate limit, audit), how steps, connect command and
  the full tools list. No secrets. Comes from `bd_mcp_manifest()`.
- `webhooks` — inbound route and outbound signed events with headers, signature rule, retry
  schedule and the event list. No secrets. Comes from `bd_events_manifest()`.

Hermes runs a built-in tool natively through `POST /wp-json/blank-desk/v1/ai/{command}` with
JSON params. The ability gate is `bd_automation_authorize()`; the handler calls the same tool
code as the MCP endpoint, so safe mode (`confirm=true`), `dry_run` and audit are shared.

Built-in tool abilities: `site:read`, `desks:read`, `plugins:read`, `plugins:manage`,
`stories:approve`, `stories:publish`, `stories:execute`, `newspaper:read`,
`newspaper:write`, `front:read`, `front:write`. Guard lists them in
`BD_GUARD_SCOPES` so an operator can grant them to the Hermes service identity. The default
scopes stay `stories:read` and `stories:create`; every other ability fails closed.

## Keys, scopes and safety

- Keys are created in **Settings → Blank Desk MCP** or with WP-CLI. Shown once; stored as SHA-256 hash only.
- Each key owns a WordPress user. The permission checks run as that user.
- Scope: `read` → read tools; `write` → read, plan, write tools; `admin` → every tool, plus plugin list/on-off.
- Safe mode: destructive tools need `confirm=true`. Without it the call is refused (`bd_mcp_confirm_required`) and audited.
- Dry run: any tool accepts `dry_run=true`; it validates and returns the plan without changing anything.
- Rate limit: per key, per minute (default 120, max 6000).
- Audit: one `bd_audit` row per call (`target = mcp:<tool>`, `action = call`, outcome `ok`, `denied`, `error`, `dry_run`, `confirm_required` or `bad_request`).
- `set-plugin-state` accepts only `blank-desk-*` slugs. It never touches other plugins.

## Commands (WP-CLI)

```bash
wp bd-mcp status
wp bd-mcp tools
wp bd-mcp key create --name=Claude --user=deskadmin --scope=write
wp bd-mcp key list
wp bd-mcp key revoke <id>
wp bd-mcp call search-stories --params='{"edition":"global"}'
wp bd-mcp call list-plugins --params='{"all":true}'
wp bd-mcp call set-plugin-state --params='{"plugin":"blank-desk-seo","active":true,"confirm":true}'
wp bd-mcp call publish-story --params='{"id":123}'
wp bd-mcp call execute-plan --params='{"job_id":45,"digest":"<digest>","confirm":true}'
```

The `call` command needs no key; it runs as `--user` (default: first administrator) with admin scope.

## Connect a client

Terminal clients (Claude Code and others that use HTTP transport):

```bash
claude mcp add --transport http blank-desk http://127.0.0.1:8181/wp-json/blank-desk/v1/mcp \
  --header "Authorization: Bearer <key>"
```

Apps with custom connectors (Claude, ChatGPT): add the endpoint URL and the bearer header.

## Standalone use

The folder is self-contained. Without Core/Automation it still serves the 6 built-in
tools; `desk-directory` reads the `bd_editions` option; registry tools appear only when
`blank-desk-automation` is active. Sibling code is called through `function_exists()` only.
No secrets in the folder. No email, publish or spend happens without a valid key and the
normal permission check.

## Checks

`plugins/blank-desk-mcp/tests/live-mcp.php` — 71 checks: key hash at rest, 401/429,
initialize, notification 202, ping, tools list and schema, unknown method/tool codes,
read/write/admin scope limits, list-plugins, safe mode, dry run, real plugin off/on,
create-draft → propose-revision → approve → publish chain, bulk approve and bulk publish
plan → execute-plan chain, rate limit, revoke, audit row, Hermes catalog sections (commands +
mcp + webhooks, no secrets), built-in tools run through `/ai/{command}`, service scopes
fail closed by default but are grantable, newspaper layout save/get/dry-run/bad date, and
Global front-page get/save/dry-run/published-only check, with the option restored after the test.
