# Webhooks

POST `/wp-json/blank-desk/v1/webhooks/{provider}`. HMAC-SHA256 in `x-signature` over the raw body, checked against `bd_webhook_secret_<provider>` or `bd_webhook_secret`. A bad or missing signature returns 401. A repeated body hash returns `replay=true`. Accepted bodies become a `webhook` job row.

Stripe is the one provider with a real handler: `POST /webhooks/stripe` is handed to `bd_stripe_handle()` in `blank-desk-readers`, which checks `Stripe-Signature` over the raw body and writes entitlements (see `docs/architecture/08-readers-billing-privacy.md`). Every other provider uses the generic HMAC path above and becomes a `webhook` job. Tested with fixtures and signed local requests; no Stripe account has sent a webhook yet. Add a rotation step and the provider's replay window before production.
