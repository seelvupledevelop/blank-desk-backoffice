# JobDesk — traceable background jobs (BD-610)

Date: 2026-12-14. Working plugin: `blank-desk-scheduler` 1.0.0.
Product name: **WordPress Background Jobs**. Fantasy name: **JobDesk**.
Export: `Plugin/Wordpress-Plugins/Wordpress-Background-Jobs--JobDesk/`.

## Split of duties

| Duty | Owner |
|---|---|
| Queue runner (store the action, call it when due) | Action Scheduler when installed; the real cron loop (`bd_sched_run_due()` from `cron-run.php`) when it is not |
| Authorization | Blank Desk (`bd_sched_can_enqueue()`) |
| Duplicate prevention | Blank Desk (unique `item_key`, existing row returned, no second write) |
| Retries | Blank Desk (`attempts`, `max_attempts`, `next_run_at`, backoff, exhausted = failed) |
| Per-item outcome | Blank Desk (`outcome`, `last_error`, `attempts`, `as_action_id` on every row) |

## Action Scheduler bridge

- `bd_sched_action_scheduler_available()` checks `as_schedule_single_action` and `as_enqueue_async_action`.
- When Action Scheduler is installed, `bd_sched_enqueue()` calls `as_schedule_single_action(time()+delay, 'bd_sched_process_item', [$id], 'bd-desk', false, 0)` and stores the returned id in `as_action_id`.
- The `bd_sched_process_item` action calls `bd_sched_process_item($id)`.
- `bd_sched_run_due()` processes only items with `as_action_id = 0` while Action Scheduler is active, so the two runners never claim the same item.
- Tested with a stub: the hook name, args and returned action id are asserted, the own runner skips the AS-owned item, and `do_action('bd_sched_process_item', $id)` moves it to done.

## Authorization

- Guest: refused.
- `actor = 'system'`: allowed from WP-CLI or real cron, or through `bd_sched_system_authorized`.
- Signed-in user: `edit_posts` for `publish_story` and `notification`; `manage_options` for `bulk` and `provider_work`.
- Publish and bulk publish also go through `bd_publish($id, $actor)`, so the editorial desk seat and approval are still checked. The actor id is in the payload.

## Built-in handlers

- `publish_story`: scheduled publishing (`story_id`, `actor`). Uses `bd_publish()` when present.
- `bulk`: `{action: publish|unpublish, items: [ids], actor}`. Records one result per item in `outcome` (`{"items":["12:published","13:missing"],"done":1,"skipped":1}`).
- `notification`: `{to, subject}`. Records the notification outcome; placeholder for a site sender through `bd_sched_handlers`.
- `provider_work`: `{provider, task}`. Calls `bd_sched_provider_handlers[$provider]`; with no handler the item is `refused` (not failed, not retried).

Hooks: `bd_sched_handlers`, `bd_sched_provider_handlers`, `bd_sched_backoff_seconds`, `bd_sched_system_authorized`.

## Storage and REST

- Table `bd_sched_items`: `item_key` unique, `kind`, `target`, `payload`, `status`, `attempts`, `max_attempts`, `as_action_id`, `outcome`, `last_error`, `next_run_at`, `created_at` (UTC), `updated_at` (UTC). Retention 90 days. Uninstall drops the table; `BD_SCHED_KEEP_DATA` keeps it.
- REST (admin only): `GET /blank-desk/v1/queue/items`, `POST /blank-desk/v1/queue/enqueue`, `POST /blank-desk/v1/queue/run`.
- Admin screen: Background Jobs (menu `bd-jobdesk`).

## Tests

`wp eval-file wp-content/plugins/blank-desk-scheduler/tests/live-jobdesk.php --allow-root` — 38 passed, 0 failed on 8181 and on 8199. The suite deletes its own rows and posts. With the real Action Scheduler plugin active, it switches to the real queue runner.

`wp eval-file wp-content/plugins/blank-desk-scheduler/tests/live-action-scheduler.php --allow-root` — 14 passed, 0 failed with Action Scheduler 4.2.0 active: schedules `bd_sched_process_item`, stores the Action Scheduler id, passes the own-runner skip, lets the Action Scheduler queue runner complete the item, records the per-item outcome and attempts, and proves a duplicate key adds no pending action. Skips with a clear line when Action Scheduler is not installed.
