# Blank Desk performance fix plan

Date: 2026-12-15
Task: `PERF-FIX-PLAN`
Status: **worker plan only**. No runtime code was changed by this plan pass.
Source review: `docs/performance-review-2026-12-15.md` (`PERF-REVIEW`).

This plan turns the open findings from the whole-codebase performance review into one-task-per-worker
work. It uses the existing log system: `concurrent-working/registry.md`, `concurrent-working/LOG.md`,
task cards in `concurrent-working/AI/`, and `Mainchangelog-2026-12-14.txt`.

## 1. Current state of the review

Earlier tasks already closed most P1, P2 and P3 findings. Do not repeat them.

| Finding | Review item | State | Task / note |
|---|---|---|---|
| P1-01..P1-04 | version scan, perf writes, schema guards | applied | `PERF-P1-FIX` |
| P1-05 | front redirect, front pair, landing N+1, SEO hreflang | applied | `PERF-FRONT-BUDGETS` |
| P2-06 | subscriber count SQL | applied | `PERF-SUBSCRIBER-SQL` |
| P2-07 | Readers newsletter preload and global cards | applied | `PERF-P2-CACHE`; retention/expiry meta query stays under P3-14 |
| P2-08..P2-11 | job health, health totals, dashboard queue count, blocks scan | applied | `PERF-P2-CACHE`; P2-11 live budgets in `PERF-FRONT-BUDGETS` |
| P3-12..P3-13 | campaign keyset and indexed maps | applied | `PERF-CAMPAIGN-STORAGE` |
| P3-14 | user/post meta scans; `bd_story_meta` unused | **open, measure first** | `PERF-SCALE-01` |
| P3-15 | per-view write amplification | **open, measure first** | `PERF-SCALE-02` |
| P4-16 | `bd_sched_health()` two `GROUP BY` queries | **open** | `PERF-FIX-01` |
| P4-17 | `bd_login_log` lacks `(login_hash, created_at)` index | **open** | `PERF-FIX-02` |
| P4-18 | standalone `core-fallback.php` table check has no memo | **open** | `PERF-FIX-03` |
| P4-19 | `SHOW TABLES LIKE` on admin count cache misses | **open** | `PERF-FIX-04` |
| P4-20 | activity logger records internal `bd_*` option writes | **open** | `PERF-FIX-05` |
| P4-21 | Readers Paid/Free/Expired cards use global counts | applied | `PERF-P2-CACHE` (verified in `bd_admin_readers()`); no new task |
| P4-22 | newsletter installer name is unclear after schema guard | **open** | `PERF-FIX-06` |

## 2. Worker task list

Full ready-to-paste prompts and file lists are in each card under `concurrent-working/AI/`.

| Order | Task ID | Review item | Goal | Files (owner scope) | Depends on |
|---|---|---|---|---|---|
| 1 | `PERF-FIX-01` | P4-16 | Cache `bd_sched_health()` 60 seconds and clear on queue writes | `blank-desk-scheduler` + docs/measurement | none |
| 2 | `PERF-FIX-02` | P4-17 | Add the `(login_hash, created_at)` index with a schema bump | `blank-desk-users` + docs | none |
| 3 | `PERF-FIX-03` | P4-18 | Memo table exists and per-user memberships in all 8 standalone fallbacks | 8 `includes/core-fallback.php` files | none |
| 4 | `PERF-FIX-04` | P4-19 | Stop `SHOW TABLES LIKE` on every admin count cache miss | `blank-desk-core/includes/admin-ui.php` | none |
| 5 | `PERF-FIX-05` | P4-20 | Exclude internal/cache/seed/schema/version options from activity `settings_saved` | `blank-desk-activity` + docs | none |
| 6 | `PERF-FIX-06` | P4-22 | Give the newsletter table installer a clear name; keep schema guard | `blank-desk-readers` + upgrade test | none |
| 7 | `PERF-SCALE-01` | P3-14 | Measure story/reader meta scans; add lookup only if trigger crossed | reports first; code only if triggered | measurement |
| 8 | `PERF-SCALE-02` | P3-15 | Measure writes per view; buffer only if trigger crossed | reports first; code only if triggered | measurement |

Suggested parallel waves, because the file lists are disjoint:

- Wave 1: `PERF-FIX-01`, `PERF-FIX-02`, `PERF-FIX-04`, `PERF-FIX-06`.
- Wave 2: `PERF-FIX-03`, `PERF-FIX-05`, `PERF-SCALE-01`, `PERF-SCALE-02`.

Shared admin files (`registry.md`, `LOG.md`, `Mainchangelog-2026-12-14.txt`, review/perf docs) are append-only.
Each worker changes only its registry row and appends one short line per event. If two workers append at the
same time, check the file tail and use one short shell append; never replace the whole file.

## 3. Rules for every worker task

Read before work:

1. `.rules/README.md`, `.rules/performance.md`, `.rules/concurrent-working.md`, `.rules/mainchangelog.md`.
2. `concurrent-working/registry.md` and `concurrent-working/LOG.md`.
3. `docs/performance-review-2026-12-15.md`, this plan, and your task card.
4. Today's Mainchangelog file.

Claim and log:

1. Check the task ID and dedup key in `registry.md` and `LOG.md`. If the key is already claimed, done,
   or blocked by another worker, stop.
2. Change your registry row from `open` to `claimed`. Put your worker name and time in the row.
3. Append a `claimed` line to `LOG.md`. Example:
   `2026-12-15 14:30 Alpha 1 claimed PERF-FIX-01 PERF-FIX-01+perf-sched-health+2026-12-15 Caching scheduler health.`
4. Add a `started` line before edits. Add a `checked` line after tests. Add a `done` or `blocked` line at
   the end. Keep `LOG.md` append-only. Never change an old line.
5. Change your registry row to `done` only when the done checklist passes. Use `blocked` with a reason if
   you cannot continue.

Code and receipts:

- Touch only the files in your card. Do not edit another worker's files.
- Measure before and after per `.rules/performance.md`. Record numbers in `docs/perf-log.md` and/or a new
  file under `reports/`. Do not optimize without a measurement.
- Query Monitor stays dev/staging only. Never add `query-monitor` to `suite.json`, `plugins/`, `dist/` or a release.
- Keep existing live budgets green: `tests/live-perf-db.php` and the focused plugin suite.
- Use a schema option/version bump for schema changes. Do not add an index without a measured need and
  `EXPLAIN` evidence. Cache invalidation must cover every write path.
- Sync changed plugin files to `wordpress-plain/wordpress/wp-content/plugins/<plugin>/`. Compare md5 sums.
- Do not use host `php` (not installed). Use the Docker CLI container to run `php -l` on changed PHP files.
- If the stacks are stopped, start them with the project compose files for tests. Do not touch production.
- Append one entry to all three changelog copies:
  `Mainchangelog-2026-12-14.txt`,
  `blank-desk-backoffice/blank-desk/Mainchangelog-2026-12-14.txt`,
  `wordpress-plain/Mainchangelog-2026-12-14.txt`.
  Say what changed, which files, what was tested, what was not tested.
- Update `docs/performance-review-2026-12-15.md` with a `Status:` line for your finding and update
  `docs/perf-log.md` with the measurement. Update the architecture doc when a table, option, route or test
  count changes.
- Do not commit, push, deploy or publish unless the operator asks. No real mail, payment or article.

Full gate for any runtime change:

```sh
cd blank-desk-backoffice/blank-desk
sh scripts/check-all.sh --compose docker-compose.staging.yml --both --install --report reports/check-all-<task>-2026-12-15.txt
```

Focused live test pattern (staging; use the same pattern on the plain stack when applicable):

```sh
cd blank-desk-backoffice/blank-desk
docker compose -f docker-compose.staging.yml --profile cli run --rm -T cli wp eval-file /bd-tests/live-perf-db.php --allow-root </dev/null
```

The last full gate before this plan was green: 92 suites, 1,746 passed, 0 failed, 24 zips OK, clean-room
install OK. Report any failure as it is; do not hide it.

## 4. Done checklist for a worker

- [ ] The task card prompt and scope are complete.
- [ ] Before/after numbers are recorded (or the task records "not triggered" with numbers).
- [ ] Focused tests and `tests/live-perf-db.php` (when relevant) pass.
- [ ] `php -l` is clean on every changed PHP file.
- [ ] Full gate result is recorded when runtime code changed.
- [ ] Changed plugin files are synced to `wordpress-plain` and md5 sums match.
- [ ] `docs/performance-review-2026-12-15.md` and `docs/perf-log.md` match the code.
- [ ] `LOG.md` has `claimed`, `started`, `checked`, `done` (or `blocked`).
- [ ] The registry row is `done` (or `blocked`).
- [ ] All three Mainchangelog copies have one new entry.
- [ ] No push, deploy or production change.

## 5. If a worker is blocked

Append a `blocked` line to `LOG.md` with the exact reason. Set the registry row to `blocked`. Add a
Mainchangelog entry that says the work is blocked and why. Do not touch another worker's files.
