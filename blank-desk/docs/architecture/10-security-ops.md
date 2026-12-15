# 10 Security and Ops

Stack: Docker Compose, MariaDB 11, WordPress PHP 8.3 Apache, Mailpit for dev mail.

Local ports:
- Staging stack: WP `127.0.0.1:8181`, DB `127.0.0.1:3307`, Mailpit `127.0.0.1:8025`.
- Plain stack: WP `127.0.0.1:8199`, DB `127.0.0.1:3308`, Mailpit `127.0.0.1:8026`.
Both are set with `BD_WP_PORT`, `BD_DB_PORT`, `BD_MAIL_UI_PORT`.

Rules:
- Secrets in env files only. Never in git.
- Private DB endpoint. Least privilege DB user.
- No public MariaDB. No Hermes DB access.
- WordPress keys. `wp-config.php` ships with the project, so the eight keys and salts are not fixed in it. `bd_wp_key()` reads, in order: an environment value (`WORDPRESS_AUTH_KEY` ... or the `_FILE` form), then `wp-content/bd-keys.php`, then a value derived from the install path and database. `wordpress-plain/setup.sh` writes the random key file on a fresh plain install. Keep that file out of git. A derived key is weaker than a random one; the doctor line `WordPress salts per install` FAILs when it is in use. The `no default admin password` line WARNs on a local or development site and FAILs elsewhere while an administrator still uses a dev default.
- Staff MFA. The guard prefers a maintained MFA plugin (`Two_Factor_Core`) through `bd_guard_mfa_provider()` and falls back to its own TOTP plus 5 single-use recovery codes on administrator accounts. The site reports which provider is in use on Health. A logged-in admin without a fresh `bd_mfa_ok` cookie is sent to `/account/mfa/`. REST from a cookie gets 403 `bd_mfa_required`, not a redirect. Application-password requests are exempt (`WP_Application_Passwords::is_in_use()`); the `bd_mfa_rest_exempt` filter can change that. The secret and the codes are shown once from a 5 minute transient, never in a URL. The lockout drill is in the operator runbook. Service identity rotation is still open.
- Service-account scopes. `bd_guard_is_service()` recognises Hermes/Cowboy accounts. `bd_guard_service_scopes()` defaults to the least-privilege allowlist `stories:read` and `stories:create`; every other ability is denied. `bd_guard_set_service_scopes()` is an operator action; `bd_guard_service_allowed()` gates every ability. The automation gate fails closed when the allowlist function is missing. A restricted service account loses the scope everywhere, including REST, Cowboy and the admin command runner.
- Command audit. `bd_guard_audit_command($surface, $command, $args, $uid, $allowed)` writes target `command:<surface>:<command>` and stores no argument values, so secrets never enter the audit table.
- Configuration checks. `bd_guard_config_checks()` reports the audit table, HTTPS, debug log, MFA availability, service scopes and cron. The Health screen lists every result and the operator can edit service scopes there.
- Audit high value changes in `bd_audit` (actor, target, action, outcome, request id, time). Redact secrets. A failed login (`login_failed`), a rate-limit hit (`rate_limited`, target `rate:<bucket>[:<target>]`) and a REST 403 (`denied`, target `rest:<route>`) each write a row. `bd_audit()` returns false on a failed insert, sets option `bd_audit_last_error` and writes the error log; the Health screen shows a red "Audit write failed" notice until a write succeeds again. The doctor writes one probe row (`audit write ok`) and FAILs when the insert does not work.
- Rate limits at edge and in app. App limits exist on the reader login, lost-password, newsletter and registration forms; a hit writes an audit row. The counter is one transient per IP: it is not atomic, it is per IP only, and it does not cover `wp-login.php`. Edge rules and the atomic counter are open.
- Real cron, not WP-Cron: system cron or the compose `cron` service runs `bd_cron_run()` every minute. One run does the daily retention at most once a day, publishes due `scheduled` stories through `bd_publish()` with the scheduling actor, then works `bd_jobs` (bounded, oldest first, one attempt per run). Each job records attempts, start, finish and the last error; failed rows stay for the operator. There is no separate dead letter queue; `failed` rows on the Health screen are the review list. WP-Cron events are not used. Set `DISABLE_WP_CRON` on production.

Backup: DB plus media plus config. Test restore on a clean system with `scripts/restore-rehearsal.sh`. The backup plugin SafeDesk (`blank-desk-backup`) is built. See `17-backup-restore.md`. It is a supplement to UpdraftPlus, not a copy.

## Scale-up triggers (BD-703, measured on 8181 on 2026-12-14)

Redis, an external search server and a log sink stay out of the base install. Each part is added only when a
measured number crosses its trigger, then measured again.

| Part | Trigger | Baseline |
|---|---|---|
| Redis object cache | median home page over 300 ms for 3 days, or a page over 50 queries | 27–32 ms, 1–9 queries |
| Search server | search p95 over 250 ms, or 5,000 published stories | 0.8 ms at 3 queries |
| Log sink | 1,000,000 `bd_audit` rows, or the Health page over 500 ms | small table, 2 queries |

Measure with a query counter around the function plus HTTP `time_total`; Query Monitor is for development and
staging only. Change one part at a time and test after each change (BD-704).

Latest measured state after QM-PERF (2026-12-15, staging, 72 stories): front page 8 queries / 1.9–3.0 ms,
front pair 3 queries, desk search 9–10 queries / 20–41 ms, bulk preview 7–8 queries; no trigger above is
crossed on dev/staging. The full optional plan (Redis, improved public search, supplemental logging), design,
fallback, packaging and rollback rules is `docs/scale-up-plan.md` (SCALE-UP-PLAN).

## Query Monitor (dev/staging only, QM-PERF 2026-12-15)

Query Monitor 4.2.0 is installed on the staging stack (`dev-plugins/query-monitor/`, gitignored and mounted
by `docker-compose.staging.yml`) and on the plain dev stack. It is never shipped: no `suite.json` entry,
no `plugins/query-monitor`, no `dist/` zip and no sale copy. `scripts/check-all.sh` fails if any of those
appear. Admin pages and the custom front page (`wp_head()`/`wp_footer()`) show QM for administrators only;
anonymous requests get no QM markup. REST responses carry `X-QM-*` diagnostics for authenticated calls.
Use QM to find slow SQL, hooks and REST calls; prove each fix with a query count before/after
(`tests/live-perf-db.php`). See `docs/query-monitor.md` and `docs/perf-log.md`.
