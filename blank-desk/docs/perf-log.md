# Performance log (PLAN-002)

Per-request performance is recorded in the `bd_perf_last` option and a ring buffer `bd_perf_ring` (last 20 requests).

- Fields: at, queries (count), elapsed (seconds), url.
- Recorded on shutdown (bd_perf_record). Skipped on WP-CLI.
- Query count requires SAVEQUERIES; otherwise 0.
- Admin view: bd menu -> Perf.
- No DB schema change.
