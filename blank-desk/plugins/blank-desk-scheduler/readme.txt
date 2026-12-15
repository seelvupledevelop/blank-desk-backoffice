=== blank-desk-scheduler ===
Contributors: eclecticedition
Requires at least: 6.5
Requires PHP: 8.2
Stable tag: 1.0.0
License: GPL-2.0-or-later

Traceable background jobs: scheduled publishing, bulk operations, notifications and provider work.

== Description ==
Action Scheduler is the queue runner when it is installed. Without it the real cron loop drains the same queue. Blank Desk owns:
- authorization (bd_sched_can_enqueue: guests refused; edit_posts for publish/notification; manage_options for bulk/provider_work; system only from cron/CLI)
- duplicate prevention (unique item_key; a second enqueue returns the existing item)
- retries (attempts, max_attempts, next_run_at with backoff; exhausted = failed)
- per-item outcome (outcome text, last_error, attempts, as_action_id)

== Tables ==
bd_sched_items: item_key (unique), kind, target, payload, status (queued/running/done/failed/refused), attempts, max_attempts, as_action_id, outcome, last_error, next_run_at, created_at, updated_at. Retention 90 days. Uninstall drops the table and the options.

== REST (admin) ==
GET /blank-desk/v1/queue/items, POST /blank-desk/v1/queue/enqueue, POST /blank-desk/v1/queue/run

== Hooks ==
bd_sched_handlers, bd_sched_provider_handlers, bd_sched_backoff_seconds, bd_sched_system_authorized, bd_sched_process_item

== Tests ==
wp eval-file wp-content/plugins/blank-desk-scheduler/tests/live-jobdesk.php --allow-root
