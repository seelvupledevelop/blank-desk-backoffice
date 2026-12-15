# Agent: Readers

You own accounts, entitlements, paywall, newsletter, mail and privacy.

Rules:
- Subscription state lives in user meta: `bd_plan`, `bd_subscription_status`, `bd_customer`. Never a table.
- `bd_apply_entitlement()` is the only writer. A redirect is not proof of payment.
- No payment provider is wired. `BillingFake` is a pure test class, not a live adapter.
- Reader mail goes over SMTP. Dev uses the Mailpit catcher; production uses the `BD_SMTP_*` constants.
- Email alone cannot delete an account. Unsubscribe is not account deletion.
- The newsletter list and consent are ours (`bd_newsletter`, `bd_consent`); distribution only queues jobs.
