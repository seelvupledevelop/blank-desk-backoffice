# 08 Readers, Billing, Privacy

Accounts: WordPress registration, email verification, login, reset, dashboard, saved stories, reader preferences and a self-service privacy page.

Plans: Digital, Premium, Annual. Tier is not interval. Price, currency and market are config, not code.

## Where subscription state lives
User meta on `wp_usermeta`, never a table:
- `bd_plan` — `free`, `digital`, `premium`, `annual`.
- `bd_subscription_status` — `none`, `active`, `expired`.
- `bd_customer` — provider customer id when a provider is wired.

`bd_apply_entitlement($uid, $plan, $status, $customer, $reason)` is the only writer; `$reason` is optional and is used by manual grants for one audit row. Access is computed by `Plans::isPaid()` and `bd_reader_access()` from those two meta values. An unverified new reader stays on the teaser at render time; existing readers have no flag and remain verified.

## Billing: Stripe test-mode adapter (present)
One contract, two implementations in the pure core library:
- `BillingAdapter` declares `apply(array $event): array` and `access(string $customer): string`.
- `BillingFake` is the CI adapter. It needs no network and no credentials.
- `StripeBilling` is the Stripe implementation. `StripeSignature` verifies the header, `StripeEvent` maps a real event to the shared shape.

WordPress side, `plugins/blank-desk-readers/includes/billing.php`:
- Route: `POST /wp-json/blank-desk/v1/webhooks/stripe` (the generic webhook route hands `stripe` to this adapter).
- Guard: the webhook secret must be set, else 503. A test-mode config refuses a `sk_live_` key. A missing or wrong `Stripe-Signature`, or a body changed after signing, gets 400.
- Handled events: `checkout.session.completed`, `customer.subscription.created`, `customer.subscription.updated`, `customer.subscription.deleted`, `invoice.payment_failed`. Other types get 200 `ignored`.
- Duplicate event id: 200 `replay`, no second write, no second audit row.
- Out of order: an event older than the stored `bd_stripe_last_event` is 200 `stale` and changes nothing.
- Access always comes from `bd_apply_entitlement()`, never from a redirect.
- Customer to user: `bd_customer` user meta is the source of truth (unique match). The old `bd_stripe_customers` option is a read-only fallback after schema v7; linking writes `bd_customer` user meta. No match queues a `stripe_event` job and returns 200 `unlinked`. Two users with one customer is refused and audited.

Configuration, highest first: `BD_STRIPE_*` constants, `BD_STRIPE_*` environment, options `bd_stripe_*` (dev and tests only).
```php
define('BD_STRIPE_SECRET_KEY','sk_test_...');
define('BD_STRIPE_WEBHOOK_SECRET','whsec_...');
define('BD_STRIPE_MODE','test'); // test | live
```

Reconciliation (present): a daily job lists Stripe events newer than the cursor (`GET /v1/events`, oldest first) and applies them through the same code as the webhook. A manual backfill fetches one customer's events. The cursor is option `bd_stripe_reconcile_cursor`; the API transport is a `bd_stripe_api_get` filter so tests need no network. A live key in test mode is refused.

Checkout and Portal (present): `POST /billing/checkout {plan}` and `POST /billing/portal` for a logged-in reader. Prices live in `BD_STRIPE_PRICES` / env / option (plan to cents). The reader's customer is created on first checkout. A session never grants access; the webhook does. The dashboard shows a Buy form when prices are set and a Manage form for paid readers.

Not implemented: live mode run, refunds, price lookup from the Stripe API. Plan is read from `metadata.bd_plan`; set it on the price or subscription.

## Paywall
- Levels: anonymous, free, expired, paid, staff.
- Full text is protected in HTML, excerpt and feed. The story type has no public REST content route; the editor REST route is permission-gated. Story pages send no-cache headers, so a shared cache cannot mix access levels. Verified on both installs.
- The wall copy is stored in the `bd_wall_copy` and `bd_wall_copy_free` options.

## Privacy
- Export and erase sit on the WordPress privacy hooks. A one-time, one-hour token is required; email alone is not proof. The raw token is never stored.
- Erase removes plan, status, customer id, preferences and last login, unsubscribes the newsletter and replaces email and display name. The `bd_saved` key is removed as a precaution although no feature writes it.
- Unsubscribe is not account deletion.
- Legal review is required. Do not claim full compliance.

## Campaign sending (present)
`includes/campaign.php` sends a queued newsletter job in batches of `bd_campaign_batch` (default 25). Recipients are `status='confirmed'` subscribers of one edition and language, paged by keyset (`id > after_id ORDER BY id ASC LIMIT batch+1`); `total` is counted once per job and the payload does not copy the suppression list. Each mail carries `List-Unsubscribe` (RFC 8058 one-click, signed with `wp_salt`). A test send posts one `[TEST]` mail. Bounces come from the `newsletter/bounce` endpoint (HMAC) or from three failed sends. Suppression and bounce state live in `bd_newsletter.status`; `soft_bounce_count` holds soft bounces. A bounced or unsubscribed address is never mailed again.
