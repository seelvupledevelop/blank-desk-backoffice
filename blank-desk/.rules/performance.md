# Rule: Performance and Query Monitor

- Query Monitor is a development and staging tool only.
- Never add `query-monitor` to `suite.json`, `plugins/`, `dist/`, `Plugin/` or a release zip.
- `scripts/check-all.sh` must keep the check that fails when QM leaks into a release.
- Do not optimize without a measured query count before and after; record the numbers in `docs/perf-log.md` or `reports/`.
- Keep the live budgets in `tests/live-perf-db.php` green: search <= 20 queries, front pair <= 6, front-page HTML <= 15, bulk preview <= 15.
- Add an index or cache only when a measured path crosses its trigger; invalidate the cache on every write.
