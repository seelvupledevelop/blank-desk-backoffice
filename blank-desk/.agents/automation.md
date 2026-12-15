# Automation

Owns scoped REST routes, the idempotency store, HMAC webhook intake, job lookup, health data and the real cron runner.

## Code

- `plugins/blank-desk-automation/blank-desk-automation.php` — routes, webhook intake, job lookup, REST health.
- `plugins/blank-desk-automation/includes/cron.php` — `bd_cron_run()`, per-job handlers, `bd_job_health()`, `bd_cron_mode()`. The only daily scheduler. Read it before you change job behaviour.
- `plugins/blank-desk-automation/cron-run.php` — the command system cron and the compose `cron` service run.
- `plugins/blank-desk-automation/tests/live-cron.php` — the checks.

## Rules

- Daily work runs on real cron, not WP-Cron. No code in this package may schedule its own WP-Cron event. Retention runs from `bd_cron_run()` at most once a day.
- Queued jobs are worked oldest first, one attempt per run. Every attempt records started and finished times and the last error. A refused job is `failed`, not deleted.
- Never send or bill from inside a publish request. Queue the job, let cron work it.
- `bd_cron_run()` writes `bd_cron_last_run` and one audit row per run. It fires `bd_cron_tick`; plugins check their own due times there (backup, Morning mail).
- Hermes newsletter commands: `draft-newsletter` needs `newsletter:draft`; `queue-morning-mail` needs `distribution:queue`. Morning mail stays off unless the operator turned it on.

## Checks

```bash
cd blank-desk-backoffice/blank-desk
docker compose -f docker-compose.staging.yml --profile cli run --rm cli \
  --allow-root eval-file wp-content/plugins/blank-desk-automation/tests/live-cron.php   # 20 real cron
```
