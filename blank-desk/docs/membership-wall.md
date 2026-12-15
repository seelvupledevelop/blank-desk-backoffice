# Membership wall (PLAN-003, BD-705)

Content gating for readers, and the comparison with Paid Memberships Pro that decided the owner of subscription
state.

## What the custom wall does today

- `bd_reader_access($uid)` decides one access level: `anonymous`, `free`, `expired`, `paid` or `staff`. Each
  level comes from one place: `Plans::label()` reads `bd_plan` and `bd_subscription_status` from user meta.
- `Paywall::stripFor($blocks,$access,$plan)` gives the full body only to `staff`, or to a `paid` reader whose plan
  is `digital`, `premium` or `annual`. Every other level gets `Paywall::teaser()`: the first two paragraphs.
- `bd_story_body()` is the single render path. The article body (`the_content`), the excerpt, the feed
  (`the_content_feed`, `the_excerpt_rss`) and the REST content all pass through it, so no second path can skip the
  wall.
- The wall prompt is `bd_wall_copy` for anonymous readers and `bd_wall_copy_free` for free and expired readers.
- `[bd_wall]` renders the prompt on its own.
- Entitlement is written by `bd_apply_entitlement($uid,$plan,$status,$customer)`, which also writes one audit row.
- Subscription state lives in user meta. There is no plan table, no reader table and no second copy.

## Comparison: custom wall against Paid Memberships Pro

PMPro facts from its own feature, add-on and pricing pages (read 2026-12-15):
<https://www.paidmembershipspro.com/features>, <https://www.paidmembershipspro.com/llms.txt>, <https://www.paidmembershipspro.com/pricing/>.

| Capability | Custom wall | PMPro | We have | We miss |
|---|---|---|---|---|
| Access levels | 5 levels from one function | unlimited levels | yes | multiple levels at once |
| Partial content (teaser) | first 2 paragraphs, one rule | "sneak peek", read-more tag, per-post | yes | per-story teaser length |
| Gate the REST content | yes, same render path | with its REST support | yes | — |
| Gate the feed | yes, teaser in feed | yes | yes | — |
| Gate a category or a tag | by story and desk only | posts, pages, categories, tags, blocks | partly | category and tag rules |
| Drip content | no | add-on | no | scheduled release |
| Stripe subscription | webhook adapter, idempotent, reconcile | built in, with checkout screens | yes | hosted checkout, proration |
| PayPal or other gateways | no | free add-ons | no | a second gateway |
| Member dashboard and profile | readers account page | built in | yes | member directory, cards |
| Reports | audit trail and view counts | revenue and member reports | partly | revenue report |
| Discount codes, gifts, groups | no | core and add-ons | no | offers, gifts, group seats |
| Email confirmation at signup | newsletter double opt-in only | add-on | partly | signup confirmation |
| Price | 0, part of the package | free core; Standard $49/month or $499/year for all premium add-ons | — | — |

## Decision

The custom readers plugin stays the one authority for subscription state. Reasons:

1. The state is already one place (user meta), and the wall, the feed, the REST path and the account screen all
   read it through one function. A second system would need a copy, and two copies drift.
2. PMPro would bring a second owner for the same fact: its own levels table, its own order records and its own
   hooks next to `bd_plan`. Two owners for one fact is what this project forbids.
3. The parts we miss (drip, gifts, groups, a second gateway, revenue reports) are offers for later, not gaps in
   the wall. None of them is needed to sell one digital plan.

What we take from PMPro without taking its code: per-story teaser length, category rules, email confirmation,
manual grants and a revenue report. They are listed as ideas in `docs/architecture/16-membership-suite.md`, not built.

## Measured proof (staging 8181, 2026-12-14)

`wp eval-file wp-content/plugins/blank-desk-readers/tests/live-membership.php` → **20 passed, 0 failed**.

| Case | Result |
|---|---|
| anonymous | wall shown, first two paragraphs only, third and fourth absent (189 bytes against 269) |
| expired reader | wall shown, teaser only |
| paid reader, plan `digital`, status `active` | no wall, all four paragraphs |
| paid reader, status `canceled` | access drops to `free` |
| staff | no wall, full body |
| feed | teaser only; the gated paragraph never appears |
| two levels in a row | two different answers, no shared cached copy |
| state | `bd_plan` and `bd_subscription_status` in user meta; no `bd_plan`, `bd_subscription` or `bd_member` table |

Cache hardening: story pages define `DONOTCACHEPAGE` and send `no-cache` headers. `bd_story_cache_policy()`
records the rule, and `live-membership.php` checks it. There is still no shared page cache in this package.
The full benchmark, integration map and remaining gaps are in `docs/architecture/16-membership-suite.md`.
