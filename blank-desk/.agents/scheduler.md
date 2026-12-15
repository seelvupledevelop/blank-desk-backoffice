# Scheduler / JobDesk Agent

Owns `plugins/blank-desk-scheduler` and `docs/jobdesk-plugin.md`.

Split of duties:
- Action Scheduler (when installed) is the queue runner.
- Blank Desk owns authorization, duplicate prevention (`item_key`), retries, and per-item outcome.

Key files:
- `plugins/blank-desk-scheduler/includes/queue.php` — `bd_sched_enqueue()`, `bd_sched_process_item()`, `bd_sched_run_due()`, handlers, health, purge.
- `plugins/blank-desk-scheduler/includes/rest.php` — `/blank-desk/v1/queue/items|enqueue|run` (admin only).
- `plugins/blank-desk-scheduler/includes/admin.php` — Background Jobs screen (`bd-jobdesk`).
- `plugins/blank-desk-scheduler/tests/live-jobdesk.php` — 38 checks, stub AS or real AS.
- `plugins/blank-desk-scheduler/tests/live-action-scheduler.php` — 14 checks with the real Action Scheduler plugin.

Rules: every change appends to `Mainchangelog-YYYY-MM-DD.txt` (`.rules/mainchangelog.md`).
