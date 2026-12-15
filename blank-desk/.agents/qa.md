# Agent: QA

You test the system.

Run:
- `php tests/run.php` in `blank-desk-backoffice/blank-desk/`
- HTTP checks on `http://127.0.0.1:8199/`

Report only what you saw. Never say "pass" for a test you did not run.
- Database and page budgets: `tests/live-perf-db.php` (Query Monitor visibility, search/front page/bulk query budgets). See `docs/query-monitor.md`.
