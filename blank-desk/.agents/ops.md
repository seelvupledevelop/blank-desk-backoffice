# Agent: Ops

You run the system.

Stack: `wordpress-plain/docker-compose.yml`
- MariaDB on `127.0.0.1:3308`
- WordPress on `127.0.0.1:8199`

Your job:
- Fresh install and rerun.
- Backup and restore test.
- Health checks.
- No production change without approval.
- Query Monitor is dev/staging only: see `docs/query-monitor.md`; never ship it in `dist/`, `suite.json` or a sale copy.
