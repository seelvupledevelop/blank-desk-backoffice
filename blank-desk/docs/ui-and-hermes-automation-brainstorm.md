# UI and Hermes automation — brainstorm

Date: 2026-12-15. Status: **brainstorm with later-implemented phases**.
Input: plain stack check on `127.0.0.1:8199` (see section 1).
Note on numbers: the counts in this document are the current measured state: 24 plugins, schema 7 of 7, 32 `bd_*`
tables, 48 suites, 1,464 passed, 0 failed, 24 zips (`reports/check-all-staging-docs-sync-2026-12-15.txt`).

This document answers two questions from the operator:

1. What is wrong with the admin UI today, and what would a better UI look like?
2. How does every feature get a command and/or webhook so the Hermes Agent can
   run it automatically?

Note: the UI and automation phases named in this document were later implemented
in this project. U1 Phase 1 (shared admin shell + dashboard + grouped Blank Desk
menu) is built; H1 (command registry + GET /ai/catalog + 14 commands) is built;
H3 (outbox/endpoints signed delivery + retries + delivery log) is built.

---

## 1. Plugin check — what is true today

Measured on the plain stack with:
`sh scripts/check-all.sh --compose ../../wordpress-plain/docker-compose.yml`.
Full log: `reports/check-all-plain-audit-2026-12-15.txt`.

### 1.1 Inventory

The package has **24 plugins**, 32 `bd_*` tables, schema 7 of 7.
All 24 plugins are active on the plain stack.

| Plugin | Admin screen(s) | REST / command surface today | Test suite today |
|---|---|---|---|
| blank-desk-core | Blank Desk (home), Global front page, Directory | `GET /directory`, `GET /health`, `GET /stats`, `GET/POST /newspaper-layout` | 8 suites |
| blank-desk-editorial | Editions, Queue, Issues, Bulk preview, Desk front page, Migrate | services only; commands via automation | live-admin (95) |
| blank-desk-automation | Automation | 20 REST routes, `/ai/{command}` (14 commands), `/webhooks/{provider}`, `/cowboy` | 4 suites |
| blank-desk-guard | Health, MFA, Perf | `POST /break-glass` | live-guard (53) |
| blank-desk-readers | Readers, Reader newsletter, Retention | `/saved`, `/billing/checkout`, `/billing/portal`, `/billing/backfill`, `/newsletter/unsubscribe`, `/newsletter/bounce` | 7 suites |
| blank-desk-ads | Ads | none own; `propose-placement` via automation | live-ads (51) |
| blank-desk-distribution | Distribution | via automation `queue-post`, `queue-newsletter` | live-distribution (28) |
| blank-desk-media | Podcast, YouTube | via automation `queue-youtube-upload` | 2 suites |
| blank-desk-newsletter | Newsletter campaigns | `GET/POST /newsletter/campaigns`, `GET /newsletter/lists` | live-newsletter (41) |
| blank-desk-scheduler | Background Jobs | `GET /queue/items`, `POST /queue/enqueue`, `POST /queue/run` | 2 suites |
| blank-desk-presentations | Presentations | `GET/POST /presentations` | live-presentations (19) |
| blank-desk-statdesk | Statistics | `GET /statdesk`, `POST /statdesk/hit` | live-statdesk (30) |
| blank-desk-backup | Backup | none; WP-CLI + admin only | live-backup (28) |
| blank-desk-consent | Consent | `POST /consent` (public choice) | live-consent (24) |
| blank-desk-mail | Mail, Delivery log | none | live-mail (22) |
| blank-desk-activity | Activity log | `GET /activity` | live-activity-plugin (17) |
| blank-desk-users | Logins | `GET /logins` | live-user-log (24) |
| blank-desk-seo | none | none | live-seo (22) |
| blank-desk-compat | none | none | live-compat (26) |
| blank-desk-blocks | Layout blocks (under Posts) | `change-blocks/v1`: catalog, status, layout, command (line commands), preview, placements, signed `/hook` | **none** |
| blank-desk-series | Series order (under Posts) | none | **none** |
| blank-desk-market | Markets (under Posts) | none | **none** |
| blank-desk-wire | none | none (shortcodes + theme calls only) | **none** |

Totals from the current run (2026-12-15, exit code 0): **48 live suites, 1,464 passed, 0 failed**.
Unit suite 73 passed, 0 failed. Doctor 78 PASS (staging) / 79 PASS (plain), 2 WARN, 0 FAIL. Zips 24 of 24
with checksums OK. Clean-room install passed on staging (`INSTALL_OK`, `SELFCHECK|pass=52 fail=0`).

One earlier run in the same minute saw `compat-retired-shortcode-empty` fail
because Change Market now supplies `change_calendar`; the compat test was
changed to `change_advert` and the fresh run above passed.

### 1.2 Findings from the check

1. **Four new plugins have no test suite at all**: blocks, series, market, wire.
   `suite.json` lists an empty test string for them. They are active and serve
   front-end output, but no check guards their behaviour.
2. **The UI is fragmented.** There are 6 top-level menus
   (Blank Desk, Mail, Consent, Backup, Background Jobs, Statistics),
   23 submenus under Blank Desk, and 3 screens hidden under the Posts menu
   (Layout blocks, Series order, Markets).
3. **The automation surface covers 12 of 24 plugins.** 14 `/ai/{command}`
   commands exist. There is no command for most admin actions (ads slots and
   placements approval, editions, issues, queue decisions, backup, newsletter
   campaigns send, retention, privacy erase, mail test, guard scopes, blocks,
   series, market, wire).
4. **Webhooks are inbound only.** `POST /webhooks/{provider}` accepts an
   HMAC-signed body and queues a job; Stripe has a real handler. The site never
   sends an event out. The Hermes Agent must poll.
5. **No discovery endpoint.** An agent cannot list which commands exist or
   which ones its identity is allowed to call. `schemas/commands.json` is a
   plain list of names.
6. **The Automation screen is a raw JSON textarea** for a command name. It is
   not usable by a non-technical operator.
7. **Docs are stale in places**: `docs/architecture/15-admin-screens.md` still
   describes five screens; `docs/architecture/02-package-layout.md` says 19
   plugins while the package has 23.

---

## 2. UI brainstorm — a better Blank Desk admin

### 2.1 What the operator gets today

- Every screen is a bare WordPress form or table with standard admin styling.
- Labels are English except the three Change plugins (Hungarian/English).
- The home page (`wp-admin/admin.php?page=bd`) is a paragraph of text that
  points to `docs/`.
- There is no overview of queue size, failed jobs, last backup, reader count,
  last cron run, or Hermes status.
- There is no global edition/language switcher; each form asks for the edition
  again.
- Wide tables scroll the whole page on small windows.

### 2.2 Options

| Option | What it is | Pros | Cons | Cost |
|---|---|---|---|---|
| **A. Unified Blank Desk workspace** (recommended) | One Blank Desk menu with grouped navigation, shared CSS/JS in core, real dashboard, consistent cards/tables/forms, "Ask Hermes" drawer. Existing handlers and `admin_post_*` actions stay. | Keeps every access check and service call; no build toolchain; works with existing tests; looks like one product. | Touches every admin screen's markup over time; needs a small shared component library. | S–M per phase |
| B. Polish only | Keep current menus; add a shared stylesheet and a dashboard card on the home page. | Cheapest; no navigation change. | Still 6 top-level menus; still fragmented. | S |
| C. Separate SPA at `/desk/` | React/Vue app calling the REST API. | Best interaction, can add drag-and-drop. | Duplicate screens; nonce/auth handling; new build chain; rewrites tested forms. | L |
| D. Hosted dashboard | External tool embedding WP data. | Fast to show. | Data leaves the server; no single access model; vendor cost. | S + monthly |

**Recommendation: Option A, in three small phases.** No custom theme, no new
framework, no change to `bd_can()`. Screens still call the same service
functions; a screen never makes its own access decision.

### 2.3 Target information architecture

```
Blank Desk
  Home (dashboard)
  Content    Stories, Queue, Issues, Bulk preview, Desk front page,
             Global front page, Layout blocks, Series order, Presentations,
             Migrate
  Desk       Editions, Directory, Ads, Podcast, YouTube, Markets
  Audience   Readers, Reader newsletter, Newsletter campaigns, Retention, Consent
  Operations Health, Background Jobs, Distribution, Backup, Mail,
             Delivery log, Activity log, Logins, MFA, Perf
  Automation Hermes commands, Webhooks (out), Events, Inbound providers, Audit
```

Rules:

- Mail, Consent, Backup, Background Jobs and Statistics keep their page slugs
  (`bd-mail`, `bd-consent`, `bd-backup`, `bd-jobdesk`, `bd-statdesk`) but move
  as **submenus of Blank Desk**. Old links keep working because the slug does
  not change.
- Layout blocks, Series order and Markets keep their slugs (`change-blocks`,
  `change-series`, `change-market`) and move under Blank Desk > Content.
- Every page checks the same capability it checks today. Moving a menu is not
  an access change.
- A top bar appears on every Blank Desk screen: page title, edition/language
  switcher (remembered in user meta), stack badge (`PLAIN` / `STAGING`),
  Health chip (green/amber/red), search / command palette (`Ctrl/Cmd + K`),
  and the "Hermes" button that opens the drawer.

### 2.4 Layout sketches

Home dashboard (cards are links):

```
+--------------------------------------------------------------------------+
| Blank Desk      [Global v] [en v]   PLAIN   Healthy   [Search] [Hermes]  |
+----------------+---------------------------------------------------------+
| Content        |  Queue         Changes      Failed jobs   Last backup   |
| Desk           |  12 pending    3 waiting    0             2 h ago       |
| Audience       |---------------------------------------------------------|
| Operations     |  Readers       Paid          Newsletter   Views today   |
| Automation     |  4,120         158 paid      9,310        12,480        |
|                |---------------------------------------------------------|
|                |  Cron last run        Hermes identity   Last AI call   |
|                |  2 min ago            stories:read,     search-stories |
|                |                       stories:create    2 min ago       |
|                |---------------------------------------------------------|
|                |  What needs attention                                   |
|                |  - 3 stories in changes_requested                       |
|                |  - 1 webhook delivery failed (replay)                   |
+----------------+---------------------------------------------------------+
```

Queue screen (list + side panel, no full-width forms):

```
+-- Queue: pending review (12) --- changes requested (3) -- [Edition v] ---+
| Title                 Desk    Lang  Rev  Updated    State      Actions    |
| Economy brief         Global  en    4    2 min ago  pending   [Approve]  |
|                        [Request changes]      ...                          |
+---------------------------------------------------------------------------+
```

Hermes drawer (right side, 420 px):

```
+------------------------------------------+
| Hermes                         [x]       |
| Identity: hermes.service (id 481)       |
| Allowed: stories:read, stories:create   |
|------------------------------------------|
| Command [ queue-post          v ]       |
| story_id [ 123      ]                    |
| kind     [ social   v ]                  |
|------------------------------------------|
| [Run]                                    |
| Result: 200 ok, job 88 queued            |
| Audit: ai:queue-post -> ai:distribution  |
+------------------------------------------+
```

The drawer reads its fields from the command catalog (section 3), so every new
command automatically gets a usable form. It never bypasses the permission
gate; it calls the same `/ai/{command}` path.

### 2.5 Design system (small, local)

- One stylesheet and one tiny script in `blank-desk-core/assets/admin.css` and
  `admin.js`, loaded only on Blank Desk screens (page hook contains `bd` or
  the changed plugin slugs). No build step, no external CDN.
- Prefix `bd-ui-`. Use the WordPress admin palette (blue `#2271b1`, green
  `#00a32a`, amber `#dba617`, red `#d63638`, grey `#646970`) so it sits
  naturally next to WP.
- Components: page header, nav tabs, card grid, stat card, table (horizontal
  scroll, sticky header, row actions), badge, toolbar (filters + bulk actions),
  notice (success/error/warn/info), empty state with one next action, form
  section, drawer, command palette, toast.
- Accessibility: real `<button>`/`<a>`, visible focus ring, status is text +
  colour (not colour alone), colour contrast AA, forms keep `<label for>`.
- Responsive: cards stack under 900 px; tables scroll in their own container.
- No jQuery dependence for new behaviour; existing forms stay plain HTML and
  work with JavaScript off.

### 2.6 UI phases

1. **Phase 1 (S): shell + dashboard.** Shared CSS/JS, top bar, grouped menu
   (slugs unchanged), real home dashboard fed by existing functions (`bd_job_health`,
   queue counts, readers counts, `bd_cron_last_run`, backup rows, last AI call).
   Tests: `live-admin.php` still 95/0; add one check that each moved menu keeps
   its capability. **Built 2026-12-15:** `assets/admin.css`, `assets/admin.js`,
   `includes/admin-ui.php`, `tests/live-ui.php` 52/0; full plain gate 48 suites
   1,464 passed, 0 failed.
2. **Phase 2 (M): screen polish.** Apply the component classes to Queue, Issues,
   Bulk preview, Ads, Readers, Newsletter, Backup, Background Jobs, Statistics,
   Blocks, Series, Markets. Add one global edition/language selector. Replace
   the Automation textarea with the command form list. Empty/error states.
   **Built 2026-12-15:** shared helpers and CSS applied to the 12 screens; global
   selector saved in user meta and pre-filled in Ads/Newsletter; `live-ui.php`
   52/0; both stacks 48 suites, 1464 passed, 0 failed. Automation command form
   list is not in this phase pass.
3. **Phase 3 (M): Hermes drawer + command palette + event log.** Drawer above;
   palette jumps to screens and runs read-only commands. Event delivery log
   with replay from section 3.

---

## 3. Hermes automation brainstorm — command + webhook for every feature

### 3.1 What exists

- `POST /wp-json/blank-desk/v1/ai/{command}` — 14 commands, fixed map to route
  handlers. Every call writes one audit row. Body cannot name an actor.
- Service allowlist in guard: default `stories:read`, `stories:create`; every
  other ability is denied. Decided in `docs/hermes-write-authority.md`.
- `POST /webhooks/{provider}` — inbound HMAC-signed body → `webhook` job.
  Stripe has a real handler in readers. No outbound event.
- `change-blocks/v1/command` + signed `/hook` in the blocks plugin.
- `bd_jobs` queue + real cron runner (`bd_cron_run`).

### 3.2 Target: one registry, two directions

```
Hermes Agent ──(1) POST /ai/{command}──► command registry ─► same service + bd_can + audit
             ◄─(2) signed outbound event─ event outbox   ◄─ bd_event_emit() from features
External  ───(3) POST /webhooks/{provider}─► verified inbound ─► job or mapped command
```

**(1) Command registry (one source of truth).**
Keep the fixed table idea, extend it. Each plugin declares its commands through
a filter `bd_hermes_commands`; automation owns the merged catalog and returns
it from `GET /blank-desk/v1/ai/catalog` (read, service allowed):
name, description, ability, kind (`read`, `write`, `plan`, `destructive`),
JSON Schema for the body, and whether the current user may call it.
Every handler is the same service function or REST callback the human screen
calls. No command reaches arbitrary PHP. Params are validated against the
schema. The existing `bd_automation_authorize()` and `bd_can()` stay in force.
Writes require an `idempotency-key` header: same key + same body returns the
first result with `reused: true`; same key + different body returns 409.

**Safety rule (unchanged).** Publishing, approving, scheduling, deleting,
restoring and settings writes exist as commands for a human operator, but the
Hermes service identity may call only what the guard allowlist grants. Today
that is reading stories and creating drafts. Widening it requires a new
decision record in `docs/`.

**(2) Outbound events (desk → Hermes).**
New outbox table `bd_webhook_outbox` and endpoint table `bd_webhook_endpoints`
(schema bump 5 → 6; add to data model, selfcheck and uninstall).
`bd_event_emit($event, $payload)` writes one row. The real cron worker delivers
queued rows to active endpoints subscribed to that event name with:
`X-BD-Event`, `X-BD-Delivery`, `X-BD-Timestamp`, `X-BD-Signature:
sha256=HMAC-SHA256(secret, timestamp + "." + body)`.
Retries: 1 min, 5 min, 30 min, 2 h, 6 h, then `failed` (visible, replayable).
No secrets, passwords, mail bodies or personal data in payloads; use ids only.
2xx = delivered; anything else retries.

Event names (one home per event, same names everywhere):

| Area | Events |
|---|---|
| Story | `story.created`, `story.revised`, `story.submitted`, `story.approved`, `story.changes_requested`, `story.scheduled`, `story.published`, `story.corrected`, `story.retracted`, `story.bulk_moved` |
| Issue / front page | `issue.created`, `issue.status_changed`, `frontpage.saved`, `desk_frontpage.saved`, `presentations.saved` |
| Ads / distribution | `ad.slot_saved`, `ad.placement_proposed`, `ad.placement_approved`, `ad.placement_rejected`, `social.queued`, `social.approved`, `social.rejected`, `newsletter.queued` |
| Newsletter / media | `newsletter.drafted`, `newsletter.morning_queued`, `podcast.uploaded`, `youtube.queued`, `youtube.done`, `youtube.publish_approved` |
| Readers / billing | `reader.registered`, `reader.verified`, `entitlement.changed`, `privacy.requested`, `privacy.erased`, `retention.run`, `billing.subscription_changed`, `billing.payment_failed` |
| Ops | `backup.created`, `backup.restored`, `backup.deleted`, `backup.failed`, `mail.sent`, `mail.failed`, `job.enqueued`, `job.done`, `job.failed`, `mfa.enabled`, `mfa.disabled`, `service_scope.changed`, `break_glass.created` |
| Content tools | `blocks.saved`, `blocks.placement_changed`, `series.reordered`, `series.published`, `market.settings_saved`, `market.key_removed` |
| System | `cron.run`, `health.degraded` |

**(3) Inbound webhooks (external → desk).**
Keep one endpoint. Add a timestamp header with a ±300 s window and store seen
hashes with expiry (today the seen list is one option trimmed to 4 KB). Add a
provider map so each provider event becomes a typed action: Stripe (exists),
mail provider (bounce/complaint), social provider (post result), YouTube
(upload finished), newsletter provider (bounce/unsubscribe). A new provider
`hermes` lets the Hermes Agent send a signed trigger that maps to one
registered command (for example `{"command":"queue-post","body":{...}}`),
using the same allowlist and audit.

### 3.3 Command coverage per plugin

| Plugin | Exists today | Add (first useful set) |
|---|---|---|
| core | search-stories, get-directory, health, stats, newspaper-layout | `get-editions`, `get-front-page`, `save-front-page`, `list-jobs`, `get-job` |
| editorial | create-draft, propose-revision, bulk-approve, bulk-publish, bulk-move-section, plan-front-page | `list-queue`, `decide-story` (approve/changes/correct/retract), `submit-for-review`, `schedule-story`, `assign-story`, `list-issues`, `create-issue`, `set-issue-status`, `save-editions`, `set-media-rights`, `plan-import`, `apply-import`, `execute-bulk-plan` |
| ads | propose-placement | `list-ad-slots`, `save-ad-slot`, `list-ad-placements`, `approve-ad-placement`, `reject-ad-placement`, `delete-ad-placement`, `save-ads-txt` |
| distribution | queue-post, queue-newsletter | `list-social-queue`, `decide-social-post` |
| media | queue-youtube-upload | `list-podcast-episodes`, `upload-podcast`, `approve-youtube-publish` |
| newsletter | draft-newsletter, queue-morning-mail | `list-newsletter-lists`, `list-campaigns`, `send-test-campaign`, `get-morning-settings`, `save-morning-settings` |
| readers | propose-paywall | `list-readers`, `grant-entitlement`, `extend-entitlement`, `revoke-entitlement`, `run-retention`, `get-retention-settings`, `save-retention-settings`, `export-reader`, `erase-reader` |
| backup | — | `list-backups`, `create-backup`, `restore-backup` (destructive), `delete-backup`, `get-backup-schedule`, `save-backup-schedule` |
| scheduler | — | `list-queue-items`, `enqueue-job`, `run-queue`, `retry-job` |
| presentations | — | `get-presentations`, `save-presentations` |
| statdesk | — | `get-stats` (desk/language/window) |
| consent | — | `get-consent-settings`, `save-consent-settings` |
| mail | — | `get-mail-settings`, `save-mail-settings`, `send-test-mail`, `search-mail-log` |
| guard | — | `list-service-scopes`, `set-service-scopes`, `get-mfa-status`, `search-audit` |
| activity | — | `search-activity`, `export-activity`, `erase-activity` |
| users | — | `search-logins`, `export-logins` |
| blocks | `change-blocks/v1/command` line commands | `list-layout-blocks`, `save-layout-blocks`, `undo-layout-blocks`, `get-placements`, `place-block`, `preview-block` |
| series | — | `list-series`, `reorder-series`, `set-series-box`, `publish-series` |
| market | — | `get-market-settings`, `save-market-settings`, `remove-market-key` |
| wire | — | `get-wire` (read? currently no settings) |
| compat | — | `plan-migration`, `apply-migration`, `verify-migration`, `rollback-migration` |
| seo | — | read-only `get-seo-status` (sitemaps/robots/settings if any) |
| automation | 14 commands + infra | `catalog` endpoint, `run-cron`, event + webhook admin commands |

Naming rules: `list-*` / `get-*` = read; `create-*` / `save-*` / `update-*` =
write; `plan-*` = preview, writes nothing; `approve-*` / `reject-*` /
`publish-*` / `schedule-*` / `delete-*` / `restore-*` = human decision or
destructive. One command does one thing. Every command maps to the same
service function the screen uses.

### 3.4 New admin screen: "Hermes & Webhooks" (under Automation)

- Command catalog grouped by area, search, kind badge, ability, example body.
- "Allowed for hermes.service" list with a warning that widening needs a
  decision record (the allowlist lives in guard, not in this screen's data).
- Endpoints: name, URL, event subscriptions, active, last delivery status,
  rotate secret (shown once), test delivery.
- Delivery log: event, endpoint, attempts, status, error, replay button.
- Inbound providers: secret per provider (write-only), last call, replay count.
- Download catalog JSON (`/ai/catalog`) for the Hermes Agent.

### 3.5 What does not change

- `bd_can()` and the four desk roles.
- The permission matrix for human users.
- The audit trail, the idempotency store and the one-home-per-event rule.
- The agent allowlist decision: agent drafts; a person approves and publishes.
- No secrets or personal data in URLs, payloads or logs.

### 3.6 Phases and cost

| Phase | Work | Cost | Proves |
|---|---|---|---|
| H1 | Registry + `/ai/catalog` + port 14 commands + admin catalog (read only) | S | catalog lists 14+ commands, schema agrees, existing live-ai still green |
| H2 | Add read/list commands for every plugin, then write commands per table above; tests per plugin | M | each feature has a named command; negative cases: wrong ability 403, missing key 400, replay 409 |
| H3 | Outbox + endpoints + signed delivery + retries + event emit calls from services + delivery log screen | M | `live-events.php`: emit, signature verify, retry, failed, replay, no PII in payload |
| H4 | Inbound provider map, timestamp window, `hermes` trigger provider, docs + permission matrix line | S | bad signature 401, stale timestamp 401, replay 200 `replay:true`, mapped command audited |
| U1 | UI Phase 1: shared CSS/JS, top bar, grouped menu, dashboard | S | existing admin suite green, every screen still checks its own capability |
| U2 | UI Phase 2: polish screens, edition switcher, command forms | M | HTTP admin flow green — **screens + global selector built 2026-12-15; command forms pending** |
| U3 | UI Phase 3: Hermes drawer, palette, event log | M | read-only command from the drawer writes one audit row |

Suggested order: **U1 → H1 → H2 → H3 → H4 → U2 → U3**.

### 3.7 Open decisions for the owner

1. Should the Hermes identity keep the current narrow allowlist (read + draft),
   or get a named set of write abilities? Every widening needs a decision
   record.
2. Should outbound events go to an external URL only, or also stay pollable via
   a REST event feed for the agent?
3. Should the four new plugins (blocks, series, market, wire) get tests before
   or together with their commands?

---

## 4. One-line summary

- Check: 24 plugins active, 48 suites 1,464 passed 0 failed, 24 zips OK; 4
  plugins have no test suite; UI is fragmented; automation covers 12 of 24
  plugins; webhooks are inbound only.
- UI: Option A — one Blank Desk workspace with grouped navigation, shared
  stylesheet, a real dashboard and a Hermes drawer. No access rule changes.
- Automation: one command registry with `/ai/catalog`, a command for every
  feature, and a signed outbound event stream with retries; keep the agent
  least-privilege and audit every call.
