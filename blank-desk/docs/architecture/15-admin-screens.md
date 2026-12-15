# 15 Desk admin screens

Blank Desk is one top-level menu. Its submenus are grouped as Home, Content, Desk, Audience, Operations and Automation (UI phase 1). Mail, Consent, Backup, Background Jobs and Statistics keep their old slugs (`bd-mail`, `bd-consent`, `bd-backup`, `bd-jobdesk`, `bd-statdesk`) and moved under Blank Desk. Layout blocks, Series order and Markets keep `change-blocks`, `change-series` and `change-market` and moved under Blank Desk > Content. No capability changed. The Readers screen has its own manual access form, a Stripe settings form (mode, prices, periods, currency and write-only keys, saved to `bd_stripe_*` options; constants/env win) and a read-only Reader votes section (total, up, down, net score and top 25 voted items from `bd_vote_admin_totals()`), documented in `14-readers-accounts-gdpr.md`. Screens are thin forms over the same desk service functions the REST routes call. A screen never makes its own access decision.

## Screen components (UI phase 2)
- Shared helpers in `plugins/blank-desk-core/includes/admin-ui.php`: `bd_ui_page_open()`, `bd_ui_header()`, `bd_ui_notice()`, `bd_ui_table_open()`, `bd_ui_table_close()`, `bd_ui_badge()`, `bd_ui_empty()`, `bd_ui_pref_edition()`, `bd_ui_pref_language()`.
- Applied to Queue, Issues, Bulk preview, Ads, Readers, Newsletter campaigns, Backup, Background Jobs, Statistics, Layout blocks, Series order and Markets. They now use `bd-ui-page`, page header, notice, table scroll, form section, stat cards, badge and empty-state classes while keeping their old slugs, fields, nonces and capability checks.
- The top-bar edition/language selector is the global selector (`data-bd-ui-global-selector`). It saves in user meta and is pre-filled in the Ads placement form and the new Newsletter draft list. Queue, Issues and Statistics show the current global choice in their toolbar.
- `assets/admin.css` carries the shared classes; `assets/admin.js` auto-submits the global selector on change. No jQuery required.
- Test: `plugins/blank-desk-core/tests/live-ui.php` (now 52 checks) renders all 12 screens and checks the phase 2 classes and global selector behaviour.

## Admin shell (UI phase 1)
- Shared files: `plugins/blank-desk-core/assets/admin.css` and `admin.js`, loaded only on Blank Desk screens (`toplevel_page_bd`, `blank-desk_page_*`, and the three Change screens). No CDN, no build step, no jQuery for the new behaviour.
- Top bar on every Blank Desk screen: brand, page title, edition and language choice (saved in user meta `bd_ui_edition` / `bd_ui_language`), stack badge (`PLAIN` on port 8199, `STAGING` on 8181) and a health chip (Healthy / Warning / Attention).
- Home dashboard (`admin.php?page=bd`): cards for queue, changes, failed jobs, last backup, readers, paid readers, newsletter subscribers and views today, plus cron, Hermes identity, last AI call and failed deliveries. Every card links to the screen that owns the number. "What needs attention" lists changes, failed jobs, failed deliveries, a missing recent backup and a stale cron. Heavy reader, paid reader, newsletter and failed-job/delivery counts use 60-second transients (`bd_ui_count_users`, `bd_ui_count_failed_jobs`, `bd_ui_count_failed_deliveries`) through `bd_ui_user_counts()`, `bd_ui_failed_jobs_count()` and `bd_ui_failed_deliveries_count()`; the top-bar health chip uses the same cached failed job and delivery counts so no full `bd_jobs` or user count runs on every Blank Desk screen. On a cache miss, `bd_ui_user_counts()` counts subscribers with one SQL count on `wp_usermeta` capabilities joined to `wp_users` (serialized `"subscriber";b:1`), not `count_users()`; `live-ui.php` checks the value equals `count_users()['avail_roles']['subscriber']`. Table existence uses the owning schema option (`bd_newsletter_schema`, `bd_schema_version >= 6`) plus a per-request memo in `$GLOBALS['bd_ui_table_exists']`, so a normal cold count does not run `SHOW TABLES LIKE`; that fallback stays only for an absent or stale schema option, and count queries suppress database errors so a missing table stays 0.
- Menu order and visual group headings come from `bd_ui_nav_map()` and `bd_ui_order_menu()` in `plugins/blank-desk-core/includes/admin-ui.php`. Submenu slugs and screen capabilities are unchanged. The Blank Desk top-level container uses `edit_posts`, so editors and authors still see Layout blocks (`edit_posts`) and Series order (`edit_others_posts`) after the move under Blank Desk. The Home dashboard callback still requires `manage_options`, returns 403 to other roles, and `bd_ui_order_menu()` hides the Home submenu item when the user lacks `manage_options`. `admin.js` adds the group headings in the browser (it finds the menu by `toplevel_page_bd` or `page=bd`); the menu works without JavaScript.
- Test: `plugins/blank-desk-core/tests/live-ui.php` (assets, screen detection, one top menu, slugs and capabilities, group order, top bar, dashboard, and an editor user with `edit_posts`/`edit_others_posts` and no `manage_options` who sees and opens Layout blocks and Series order; Dashboard stays denied).

| Page | Slug | Who sees it | Action function |
|---|---|---|---|
| Editions and languages | `bd-editions` | administrator (`manage_options`) | `bd_save_editions()` |
| Global front page | `bd-front-page` | administrator (`manage_options`) | `bd_front_page_set()` |
| Newsroom queue | `bd-queue` | editor (`edit_posts`) | `bd_queue_decision()`, `bd_submit_for_review()` |
| Issue register | `bd-issues` | editor | `bd_issue_create()`, `bd_issue_set_status()` |
| Bulk preview | `bd-bulk` | editor | `bd_bulk_preview()`, `bd_bulk_execute()` |

The Desk front page screen (`bd-front`) is separate from the global list and uses the per-desk plan. The REST layer uses the same functions: `/stories/{id}/review` calls `bd_queue_decision()` or `bd_submit_for_review()`, `/stories/{id}/approve` calls `bd_approve()`, `/commands/plan` and `/commands/execute` call `bd_bulk_plan()` and `bd_bulk_execute()`.

## Who is a desk member
Desk rights come from `bd_memberships` (edition, role, languages, sections). `bd_can()` is the only check.

Every site administrator is added as `network_admin` on every edition at `init` (idempotent). That is what lets an administrator use the screens on all desks. A desk chief gets a membership for their own edition only, so the same screen refuses their writes on another desk.

## Editions and languages
- One block per edition: public segment, one row per language (code, segment, direction), label per language, remove box, and an "add language" row.
- The machine code never changes. It is the key for stories, routes and memberships.
- `bd_save_editions()` validates before it writes: code shape, segment present and unique, language code shape, language segment present, direction ltr or rtl, at least one language per edition, at least one edition. On error the option is unchanged.
- Success writes the option and one audit row. The public routes read the same option, so a segment change changes URLs on the next request.

## Health
- View counts (BD-608) have the Statistics screen now (blank-desk-statdesk, BD-609): edition dropdown, most used edition and language, country table, per-day table, hour-by-day heatmap, most read articles; `GET /blank-desk/v1/statdesk` is the admin REST route. Counts need statistics consent (blank-desk-consent). See `docs/statdesk-plugin.md`.
- Blank Desk > Health is `manage_options` only. It shows the audit row count, the job count, the schema version, cron mode, the last cron run, the last retention run, the last mail sent, per-kind job health (queued, oldest age, failed, last finished, last error) and the failed-job count with its oldest time.
- A job kind with no working processor is safe to fail, so it shows as `INFO`, not as `failed`. With no YouTube client the screen shows `INFO YouTube upload (no YouTube client, N old rows hidden)`. The Failed cell reads `0 (hidden)`, the rows stay in `bd_jobs` and their status does not change, the dead letter total counts only kinds that can run, and with `BD_YOUTUBE_MOCK=1` a `youtube_upload` job ends `done`. With a client set, the kind is normal again and a real failure counts.
- When an audit insert fails, the screen shows a red "Audit write failed at ...: ..." notice. It stays until a write succeeds again. Treat it as an incident: high value changes are not being recorded.
- Failed jobs are the review list. There is no separate dead letter screen.

## Story edit screen
- Stories use the WordPress editor for the `bd_story` post type: title, content, revisions and thumbnail. The screen prints one sentence about saving: "WordPress autosaves a recovery copy while you write; the story changes only when you press Save Draft or Update."
- The sentence is not decoration. An autosave writes a revision row (`post_status` `inherit`) and never changes the story row, for a draft or a published story. The story changes only on an explicit save: Save Draft, Submit for review, Update, or `bd_publish()`. If the post type ever loses autosave support, the sentence drops the autosave part; it never claims autosave the type does not have.
- `tests/live-admin.php` (`story-save-text-*`, `story-autosave-*`) checks the sentence against the real behaviour. The same check rejects the old wrong claim ("the only way to save is pressing Save"), so a drift fails the suite.

## Newsroom queue
- Tab 1: `pending_review`, filtered by `bd_can($uid, edition, 'review', language, section)`.
- Tab 2: `changes_requested`, so the desk can see what is back with a writer.
- Approve calls `bd_approve()`, which binds the approval to a revision and a content hash, then keeps the story in `pending_review`.
- Request changes needs a note. It stores `bd_review_note` (who, when, text), moves the story to `changes_requested` only if the workflow allows it, and writes an audit row.
- A writer or editor submits for review through `bd_submit_for_review()`.

## Story save notice

- On the `bd_story` edit screen an admin notice (class `bd-story-save-notice`) states how a story is saved. The text comes from `bd_story_save_notice_text()` and is validated by `bd_story_save_notice_matches()` against `post_type_supports('bd_story','autosave')`.
- When autosave is supported the notice says WordPress autosaves a recovery copy while you write and the story changes only when you press Save Draft or Update. When it is not supported the notice says only the second half.
- The notice never claims "Save is the only way" (the old wrong claim). `tests/live-admin.php` (`story-save-text-*`, `story-autosave-*`) proves both halves and detects drift.

## Issue register
- Filter by edition. Add form: edition and language pair, volume, number, date.
- `bd_issue_create()` checks `manage_issue` on that edition, positive numbers, a real date, and one issue per edition, volume and number. The display string comes from `Issues::display()`, the same function the API uses. A Romanian or Hungarian locale gets its own format.
- Status is draft or published. `bd_issue_set_status()` rechecks the desk right. Hungarian display is `I. évfolyam · N. lapszám`.

## Bulk preview
1. Pick stories and an action (approve or publish). The list shows the current approval state.
2. `bd_bulk_preview()` builds the persisted plan with `bd_bulk_plan()`: per-item allowed or denied, revision, expiry in 15 minutes, digest, and one `bulk_*` job row.
3. The preview table shows every item with allowed and the block reason. Nothing is written to a story yet.
4. Execute sends job id and digest to `bd_bulk_execute()`. Each item is rechecked: a changed revision is `stale`, a lost right is `denied`, an approval problem is `failed`, the rest run. Results are stored on the job row.

A wrong digest is refused. A plan past its expiry is refused. A repeated execute on a done plan is safe because the revision check runs again.

## Queue decisions and assignments
- Queue screen: approve, request changes (`bd_return_story`), schedule (`bd_schedule`), correct (`bd_correct`) and retract (`bd_retract`) forms. Every form calls the same service function and the desk/language/section right as REST.
- The story assignment is `bd_assign_story_writer()`; the membership editor is `bd_assign_membership()`.

## New screens
- Automation (`bd-automation`, manage_options): runs one mapped command with JSON payload through the same service and permission gate as REST/Cowboy; shows the last result.
- Distribution (`bd-distribution`): pending social posts with the final URL and Approve/Reject, plus edition newsletter subscriber count and signup shortcode.
- Podcast (`bd-podcast`): upload audio with duration, description and transcript; episode list shows audio metadata and transcript link.

## Checks
```bash
# service layer: ACL, validation, workflow, bulk guards
docker compose -f docker-compose.staging.yml --profile cli run --rm cli \
  --allow-root eval-file wp-content/plugins/blank-desk-editorial/tests/live-admin.php
# real HTTP: log in as the administrator and drive every screen and form
python3 plugins/blank-desk-editorial/tests/http-admin.py
```
The HTTP test reads the CSRF nonce from each form, posts it back to `admin-post.php`, and then verifies the stored result. It restores the edition label it changes.

## Limits
- No drag-and-drop front page. Podcast upload has its own screen; general media library editing stays in WordPress.
- Issue status is draft or published only; there is no archive or lock.
- The screens need WordPress admin access. Desk writers are subscribers, so they work through the REST routes, not these pages.
- English labels only in the UI.
- Background Jobs screen (blank-desk-scheduler, BD-610): queue runner state, counts, and one row per item with kind, status, attempts, Action Scheduler id and outcome. REST: GET/POST /blank-desk/v1/queue/{items,enqueue,run}, admin only. See docs/jobdesk-plugin.md.

- Directory screen (blank-desk-core): Global desk, country/city table, allowed languages and sections. Slug `bd-directory`. REST `GET /blank-desk/v1/directory`.
- Presentations screen (blank-desk-presentations): desk and language loader, lead story IDs, carousel order, grids JSON, quote style, drop cap, image placement and animation preset selects. Slug `bd-presentations`. REST `GET/POST /blank-desk/v1/presentations`. See docs/presentations-plugin.md.
