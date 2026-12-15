# Rule: Security

- No secrets in code, docs, or git.
- No secrets in URLs.
- Check permissions and a nonce on every write, not only on menus.
- Reader entitlement changes go only through `bd_apply_entitlement()`. Manual changes need a reason and exactly one audit row.
- One-time links are hashed at rest, expire, and are never kept in `bd_jobs` after a successful send.
- An unverified new reader cannot use paid access or appear in public author/user surfaces. A reader with no verification flag is an existing verified reader.
- Use prepared SQL. Escape output.
- Hermes and Cowboy are never WordPress admins.
- Do not give Hermes direct database access.
- Do not expose MariaDB to the public.
- Keep file editing off in production.
- Write an audit log entry for high value changes.
- Query Monitor is dev/staging only. It must never appear in `suite.json`, `plugins/`, `dist/` or a sale copy; `scripts/check-all.sh` enforces this.
