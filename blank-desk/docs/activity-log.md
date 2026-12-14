# Activity log (PLAN-001)

Reader login/logout activity is recorded in the `bd_activity` table.

- Events: login, login_failed, logout.
- Each row: user_id, event, ip, context, created_at.
- Retention: bd_activity rows are kept; retention policy is defined by bd_retention_run (not yet wired to this table).
- Admin view: use bd_activity_recent($limit) or query bd_activity directly.
- No PII beyond user_id and IP. No passwords or tokens are stored.
