# Rule: Security

- No secrets in code, docs, or git.
- No secrets in URLs.
- Check permissions on every read and every write, not only on menus.
- Use prepared SQL. Escape output.
- Hermes and Cowboy are never WordPress admins.
- Do not give Hermes direct database access.
- Do not expose MariaDB to the public.
- Keep file editing off in production.
- Write an audit log entry for high value changes.
