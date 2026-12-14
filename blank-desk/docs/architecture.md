# Architecture
Namespace EclecticEdition\BlankDesk, prefix bd_, REST blank-desk/v1. One system of record per feature.

## Tables the plugins create (10)
| Table | Created by | Rows come from |
|---|---|---|
| `bd_story_meta` | core, on activation | nothing yet: schema only |
| `bd_redirects` | core, on activation | route change on story save |
| `bd_audit` | core, on activation | every service action and every mail send |
| `bd_memberships` | editorial, on init | desk seed and site administrators |
| `bd_placements` | editorial, on init | nothing yet: schema only, read by the `change_front_plan` shim |
| `bd_issues` | editorial, on init | Issues screen and `bd_issue_create()` |
| `bd_jobs` | distribution, on plugins_loaded | social, newsletter and upload queues; the mail outbox; bulk plans |
| `bd_idempotency` | automation, on plugins_loaded | REST create with an idempotency key |
| `bd_newsletter` | readers, on plugins_loaded | newsletter subscribe, confirm, unsubscribe |
| `bd_consent` | readers, on plugins_loaded | account terms and newsletter consent |

Schema-only means the table exists and nothing writes rows to it yet. Say so when you describe it.

## WordPress tables used, not replaced
- Content: `bd_story` post type in `wp_posts`, plus `wp_postmeta` and revisions.
- Readers and staff: `wp_users`, `wp_usermeta`, `wp_options`.
- Reader subscription state is user meta: `bd_plan`, `bd_subscription_status`, `bd_customer`. There is no entitlements table and no subscriptions table.

## Rules that hold in code
Approval binds revision_id + content_hash; a stale approval cannot publish (`Workflow::approvalValid`). Admin screens and REST call the same service functions. The full map is in `docs/architecture/03-data-model.md`.
