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
| POST | `/ai/{command}` (runs a fixed mapped command: `search-stories`, `create-draft`, `propose-revision`, `bulk-approve`, `bulk-publish`, `bulk-move-section`, `plan-front-page`, `propose-placement`, `propose-paywall`, `queue-youtube-upload`, `queue-post`, `queue-newsletter`. Each call writes one command audit row. The two bulk planning commands stop at a plan and never publish) |
| POST | `/stories/bulk-section` (authorized bulk section move; per-story publish right is checked again) |
| POST | `/stories/{id}/distribute` (queue a social post or newsletter; social posts wait for operator approval) |
| POST | `/stories/{id}/propose-paywall` |
| POST | `/ads/propose-placement` (third-party creative starts pending) |
| POST | `/media/youtube-upload` (queues a private upload job; public publication is a separate operator decision) |

`/ai/{command}` rules:
- The permission callback is `bd_rest_can_write`, the same one every typed write route uses. `bd_automation_authorize()` then applies the ability scope to REST, MCP/Cowboy, webhooks and the admin runner. A command never gets a weaker gate.
- Each command calls the typed route handler, so the handler's own `bd_can` desk check runs again on the current user. The body cannot name an actor.
- The command schema ships inside the plugin at `schemas/commands.json`; the map and schema both list 12 commands and the test checks they agree.
- The JSON body reaches the handler as request params. There is no copy step and no second allowlist to keep in step with the handlers.
- Reply: `command`, `maps_to` (the typed route family), `executed`, `result` (the handler reply). The command name wins: `bulk-publish` always plans the publish action, whatever the body says.
- Unknown command: `404 bd_unknown_command`. A table entry with no handler: `501 bd_command_unavailable`.

Rules:
- Dedupe by actor, scope, idempotency key, payload digest.
- Same key plus different payload: reject with 409.
- Updates need expected revision. Stale write: 409.
- No secrets in URLs. Scoped service identity only.
- `GET /jobs/{id}` returns a payload only to: a site admin (`manage_options`); the user who built the plan (`payload.actor`); a reviewer of the job's edition and language (campaign jobs); or a reviewer of every story in a bulk plan. A reader mail, a webhook, a Stripe event or a YouTube job is admin only. Any other member gets 403 `bd_forbidden`.
- MFA on REST: when a logged-in user has MFA on and has no fresh `bd_mfa_ok` cookie, every REST call returns 403 `bd_mfa_required`. Application-password requests are exempt, because that credential is separate. The `bd_mfa_rest_exempt` filter can change the exemption.
- Schema: `schemas/hermes-story.json`. Contract: `openapi.yaml`.
