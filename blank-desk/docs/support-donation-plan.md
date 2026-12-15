# Support and Donation Plan

## Purpose

Let a visitor send money to support the site. No reader account is needed.

## Strict donor questions

Before payment, ask and record these:

- Email address (required for receipt)
- Full name (required for receipt, optional display name)
- Amount and currency
- Support type: one-time coffee, monthly support, or tier
- Purpose text: general support or named project
- Public name choice: show name on supporter wall or keep private
- Optional public message
- Consent to Terms of Support and Privacy Policy
- Age confirmation: 18 or older, or parental consent where required

Do not ask for card data. Stripe collects card data on its own page.

## Where the money goes

- The payment goes to the Stripe account of the site owner.
- Stripe deducts its fee.
- Stripe pays out to the owner bank account.
- The site stores a payment record for accounting.
- The site never holds card data.

## Legal requirements

- Publish Terms of Support.
- Publish a Privacy Policy.
- Publish a Refund Policy.
- Name the recipient clearly: person or company.
- Add tax or company details if local law requires them.
- Do not say donations are tax deductible unless the recipient is a registered charity.
- State the refund window and refund method.
- State that support does not buy editorial control.
- State age rules.
- State that monthly support can be cancelled at any time.
- Keep payment records for the period required by local tax law.
- Ask an accountant about VAT or sales tax for paid perks.

## Data to store

- Payment id
- Stripe session or payment intent id
- Email
- Name used for receipt
- Display name for public wall
- Amount and currency
- Type: one-time or monthly
- Tier
- Status: pending, paid, failed, refunded, cancelled
- Public flag
- Message (optional)
- Created date
- Refund date and reason (if refunded)

## Payment flow

1. Visitor clicks a support button.
2. Visitor chooses amount or tier.
3. Visitor fills the strict donor questions.
4. Visitor accepts terms and privacy policy.
5. Site creates a Stripe Checkout Session.
6. Visitor pays on Stripe.
7. Stripe sends a webhook.
8. Site saves the payment record.
9. Site sends a receipt email.
10. Visitor sees a thank-you page.

## Receipts and refunds

- Send a receipt for every paid support.
- Include date, amount, currency, recipient, and payment id.
- Refund only through Stripe.
- Record every refund with reason and date.
- If monthly support ends, mark it ended and keep past payments.

## Privacy and data rights

- Store only data needed for payment, receipt, and accounting.
- Let donors choose public display.
- Allow delete or anonymize by email request.
- Set a retention period for payment records.
- Use a lawful basis such as contract or legitimate interest.
- Do not sell donor data.

## Accounting and tax

- Keep a ledger of all support payments.
- Export CSV for accounting.
- Separate one-time support from monthly support.
- Track fees and net amounts.
- Keep refund records.
- Ask an accountant about tax treatment.

## Fraud and abuse controls

- Use Stripe fraud checks.
- Set minimum and maximum amounts.
- Rate limit checkout creation.
- Review unusual payments.
- Keep an audit log for payment events.

## First build steps

1. Add a support payment table or option.
2. Add the strict donor form.
3. Add Stripe Checkout for one-time support.
4. Add webhook handling.
5. Add receipt email.
6. Add thank-you page.
7. Add admin ledger.
8. Add monthly support.
9. Add supporter wall.
10. Add CSV export.

## Open decisions

- Recipient type: individual or company.
- Refund window.
- Public supporter wall: yes or no.
- Monthly tiers and prices.
- Support goal and progress bar.
- Receipt email sender address.
- Data retention period.
