# 06 Hermes API

Base: `/wp-json/blank-desk/v1/`. Every route has a permission callback. What the code registers:

| Method | Route |
|---|---|
| GET | `/stories` (search, cursor, allowlisted fields) |
| POST | `/stories` (create, idempotency key) |
| GET | `/stories/{id}` |
| POST | `/stories/{id}/revisions` (expected revision) |
| POST | `/stories/{id}/review` (`to=pending_review`, `to=changes_requested` with a note) |
| POST | `/stories/{id}/approve` |
| POST | `/stories/{id}/publish` |
| POST | `/commands/plan` |
| POST | `/commands/execute` |
| GET | `/jobs/{id}` (admin, the plan owner, or a reviewer of the job's desk; else 403) |
| GET | `/health` |
| GET | `/stats` (`desk`, `language`, `from`, `to`; `manage_options` only; totals per story, desk and language; default window 7 days) — BD-608 |
| GET | `/newspaper-layout` (`edition`; `manage_options` only; returns one edition layout or the latest when no edition is given) — HERMES-001 |
| POST | `/newspaper-layout` (body: `edition`, `layout`; `manage_options` only; writes or updates one edition layout) — HERMES-001 |
| POST | `/webhooks/{provider}` (HMAC on the raw body) |
| GET | `/ai/catalog` (read only; lists every registry command with `name`, `description`, `ability`, `kind`, `maps_to`, `schema` and `allowed` for the caller; service read is allowed) — H1 |
| POST | `/ai/{command}` (runs one registry command: `search-stories`, `create-draft`, `propose-revision`, `bulk-approve`, `bulk-publish`, `bulk-move-section`, `plan-front-page`, `propose-placement`, `propose-paywall`, `queue-youtube-upload`, `queue-post`, `queue-newsletter`, `draft-newsletter`, `queue-morning-mail`. Each call writes one command audit row. The two bulk planning commands stop at a plan and never publish) |
| POST | `/stories/bulk-section` (authorized bulk section move; per-story publish right is checked again) |
| POST | `/stories/{id}/distribute` (queue a social post or newsletter; social posts wait for operator approval) |
| POST | `/stories/{id}/propose-paywall` |
| POST | `/ads/propose-placement` (third-party creative starts pending) |
| POST | `/media/youtube-upload` (queues a private upload job; public publication is a separate operator decision) |

`/ai/catalog` and `/ai/{command}` rules (H1):
- One registry: `bd_hermes_command_registry()` holds each command's `description`, `ability`, `kind` (`read`, `write`, `plan`, `destructive`), `maps_to`, `handler` and JSON Schema `schema`. Plugins add commands with the `bd_hermes_commands` filter. An entry without a callable handler or an ability is skipped. `bd_ai_commands()` is a read-only map view of the registry for doctor and selfcheck.
- `GET /ai/catalog` uses `bd_rest_can_read` (read, service allowed). The `allowed` flag comes from `bd_automation_authorize()` on the caller and the command ability, so the Guard allowlist stays the only allowlist.
- Command bodies are validated against the registry schema. A bad type, a missing required field or a bad enum value returns `400 bd_bad_request` before the handler runs.
- The permission callback of `/ai/{command}` is `bd_rest_can_write`, the same one every typed write route uses. `bd_automation_authorize()` then applies the ability scope to REST, MCP/Cowboy, webhooks and the admin runner. A command never gets a weaker gate.
- Each command calls the typed route handler, so the handler's own `bd_can` desk check runs again on the current user. The body cannot name an actor.
- The command list ships inside the plugin at `schemas/commands.json`; the map and schema list the same registered commands (including built-in MCP and Grid commands) and the test checks they agree. There is no second copy at the suite root.
- The JSON body reaches the handler as request params. There is no copy step and no second allowlist to keep in step with the handlers.
- Reply: `command`, `maps_to` (the typed route family), `executed`, `result` (the handler reply). The command name wins: `bulk-publish` always plans the publish action, whatever the body says.
- Unknown command: `404 bd_unknown_command`. A registry entry with no callable handler: `501 bd_command_unavailable`.
- Live test: `plugins/blank-desk-automation/tests/live-catalog.php`.

Rules:
- Dedupe by actor, scope, idempotency key, payload digest.
- Same key plus different payload: reject with 409.
- Updates need expected revision. Stale write: 409.
- No secrets in URLs. Scoped service identity only.
- `GET /jobs/{id}` returns a payload only to: a site admin (`manage_options`); the user who built the plan (`payload.actor`); a reviewer of the job's edition and language (campaign jobs); or a reviewer of every story in a bulk plan. A reader mail, a webhook, a Stripe event or a YouTube job is admin only. Any other member gets 403 `bd_forbidden`.
- MFA on REST: when a logged-in user has MFA on and has no fresh `bd_mfa_ok` cookie, every REST call returns 403 `bd_mfa_required`. Application-password requests are exempt, because that credential is separate. The `bd_mfa_rest_exempt` filter can change the exemption.
- Schema: `schemas/hermes-story.json`. Contract: `openapi.yaml`.

Outbound events (H3): the desk emits signed webhook events from `bd_event_emit()` through `bd_webhook_outbox` to endpoints in `bd_webhook_endpoints`. Delivery runs from real cron (`bd_events_deliver()` in `bd_cron_run()`). The Automation screen has the endpoints manager and the delivery log. Headers and retry rules are in `docs/webhooks.md`.
