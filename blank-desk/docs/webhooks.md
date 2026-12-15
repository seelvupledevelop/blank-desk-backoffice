# Webhooks

POST `/wp-json/blank-desk/v1/webhooks/{provider}`. HMAC-SHA256 in `x-signature` over the raw body, checked against `bd_webhook_secret_<provider>` or `bd_webhook_secret`. A bad or missing signature returns 401. A repeated body hash returns `replay=true`. Accepted bodies become a `webhook` job row.

Stripe is the one provider with a real handler: `POST /webhooks/stripe` is handed to `bd_stripe_handle()` in `blank-desk-readers`, which checks `Stripe-Signature` over the raw body and writes entitlements (see `docs/architecture/08-readers-billing-privacy.md`). Every other provider uses the generic HMAC path above and becomes a `webhook` job. Tested with fixtures and signed local requests; no Stripe account has sent a webhook yet. Add a rotation step and the provider's replay window before production.

## Signed outbound events (H3)

The desk sends events to active endpoints kept in `bd_webhook_endpoints`. The delivery queue is `bd_webhook_outbox` (one row per endpoint and event). Tables are schema v6 (`bd_migrate_v6()` creates them).

- `bd_event_emit($event, $payload)` writes one queued row per active endpoint that subscribes to the event. Patterns: exact name (`story.published`), prefix (`story.*`) or `*`. No subscribed endpoint means no row. A bad event name returns 0. Sensitive keys (password, secret, token, api_key, authorization, cookie, e-mail, phone, address, ip, body/html/text/content, notes) and e-mail values are removed from the payload before it is stored.
- Event emit calls exist in the REST service paths: `story.created`, `story.revised`, `story.approved`, `story.published`, `story.bulk_moved`, `social.queued`, `newsletter.queued`, `newsletter.drafted`, `newsletter.morning_queued`, `youtube.queued`, `ad.placement_proposed`. Other features can call `bd_event_emit()` directly.
- `bd_events_deliver()` runs from the real cron runner (`bd_cron_run()`). It posts JSON to the endpoint URL with `X-BD-Event`, `X-BD-Delivery` (outbox row id), `X-BD-Timestamp` (Unix seconds) and `X-BD-Signature: sha256=HMAC-SHA256(secret, timestamp + "." + body)`. Body: `{"event":...,"delivery_id":...,"payload":{...}}`.
- 2xx is `delivered`. Anything else (HTTP error or transport error) retries after 1 min, 5 min, 30 min, 2 h and 6 h. After the sixth failed attempt the row is `failed` (visible in the delivery log and replayable with `bd_events_replay()`). An endpoint that is inactive or deleted at delivery time fails the row with `endpoint inactive` or `endpoint missing`.
- Admin screen: Automation -> Webhook endpoints (add, edit, enable/disable, rotate secret shown once, delete) and Outbound delivery log (newest 50 rows, attempts, next attempt, last error, Replay). Admin only (`manage_options`). The secret is never shown in the list or in audit rows.
- Live test: `plugins/blank-desk-automation/tests/live-events.php`. It verifies signature, retry schedule, terminal failure, replay, PII scrub, rotation and the admin screen with a fake HTTP transport (`pre_http_request`). No real external endpoint has received an event yet.

## Webhook guide for AI clients

`GET /wp-json/blank-desk/v1/ai/catalog` has a `webhooks` key from `bd_events_manifest()`: outbound subscribe steps, headers, signature rule, retry schedule, the event list from `bd_events_catalog()`, and the inbound route and signature rule. No secrets are in it. Hermes AI reads this one catalog for commands, MCP how-to and webhooks.
