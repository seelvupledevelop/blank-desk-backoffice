# Agents — Start Here

Read `.rules/` first. Every change must append to the Mainchangelog .txt file (`Mainchangelog-YYYY-MM-DD.txt`) in the root folder. The package is 24 plugins and 32 `bd_*` tables.

## Team and ownership
| Agent file | Owns | Code and docs it works in |
|---|---|---|
| `architect.md` | Design, data model, routes, decisions | `blank-desk-backoffice/blank-desk/docs/architecture/00-15*.md` |
| `backend.md` | Plugins, PHP, schema | `blank-desk-backoffice/blank-desk/plugins/blank-desk-core`, `plugins/blank-desk-guard` |
| `hermes.md` | Draft → review → approve → publish | `plugins/blank-desk-automation`, `plugins/blank-desk-editorial` |
| `automation.md` | Scoped REST, idempotency, HMAC webhooks, jobs, health, cron runner, Cowboy readiness | `plugins/blank-desk-automation` (`includes/cron.php`, `includes/cowboy.php`, `tests/live-cron.php`, `tests/live-cowboy.php`), `docs/cowboy.md` |
| `desk.md` | Editions, languages, queue, issues, bulk preview, front page editor, media rights, import/migrate | `plugins/blank-desk-editorial` (`blank-desk-editorial.php`, `includes/admin.php`, `tests/live-admin.php`, `tests/http-admin.py`), `docs/architecture/15-admin-screens.md` |
| `qa.md` | Tests and evidence | `tests/run.php`, `tests/live-acceptance.php`, `plugins/blank-desk-core/tests/` |
| `ops.md` | Compose, install, backup, restore | `docker-compose.staging.yml`, `scripts/setup-fresh.sh`, `scripts/install-package.sh`, `plugins/blank-desk-core/install/{doctor,seed,htaccess}.php`, `scripts/restore-rehearsal.sh`, `scripts/restore-package.sh`, `wordpress-plain/setup.sh`, `plugins/blank-desk-core/includes/migrate.php` |
| `seo.md` | Canonical, hreflang, sitemaps, feeds | `plugins/blank-desk-seo` |
| `readers.md` | Accounts, login, dashboard, cookie preferences, newsletter, paid/free, retention, privacy, SMTP and Stripe config states | `plugins/blank-desk-readers` (`includes/account.php`, `includes/prefs.php`, `includes/newsletter.php`, `includes/retention.php`, `includes/admin.php`, `includes/mailer.php`, `includes/billing.php`, `includes/campaign.php`, `tests/live-membership.php`, `tests/live-readers.php`, `tests/http-flow.sh`, `tests/mail-flow.sh`, `tests/live-stripe.php`, `tests/stripe-flow.sh`, `tests/live-campaign.php`, `tests/campaign-flow.sh`, `tests/live-recon.php`, `tests/live-checkout.php`) |
| `ads-media.md` | Ads slots, newsletter, social, podcast, video, YouTube OAuth state and mock | `plugins/blank-desk-ads` (`includes/admin.php`, `tests/live-ads.php`), `plugins/blank-desk-distribution`, `plugins/blank-desk-media` (`includes/youtube.php`, `tests/live-media.php`) |
| `scheduler.md` | JobDesk queue runner, Action Scheduler bridge, retries, per-item outcome | `plugins/blank-desk-scheduler`, `docs/jobdesk-plugin.md` |
| `activity.md` | Activity and user logs: events, GDPR, export and erase | `docs/activity-users-plan.md`, `docs/architecture/18-activity-users-logs.md` |
| `backup.md` | Backup and restore design: manifest, schedule, missing plugin list | `docs/backup-restore-plan.md`, `docs/architecture/17-backup-restore.md` |
| `migration.md` | Legacy `change-*` and the import/migrate screen | `plugins/blank-desk-compat`, `plugins/blank-desk-editorial` (`bd_import_stories`) |

## Commands that exist today (all run from the root folder)
```bash
# 71 pure tests, no WordPress needed
docker run --rm -v "$PWD/blank-desk-backoffice/blank-desk:/w" -w /w wordpress:cli-php8.3 php tests/run.php

# 63 live core tests, staging stack
cd blank-desk-backoffice/blank-desk
docker compose -f docker-compose.staging.yml --profile cli run --rm cli \
  --allow-root eval-file wp-content/plugins/blank-desk-core/tests/live-acceptance.php

# 63 live tests, plain WordPress stack
cd wordpress-plain
docker compose -f docker-compose.yml --profile cli run --rm cli \
  --allow-root eval-file wp-content/plugins/blank-desk-core/tests/live-acceptance.php

# fresh install, staging
cd blank-desk-backoffice/blank-desk
docker compose -f docker-compose.staging.yml up -d --wait
docker compose -f docker-compose.staging.yml --profile cli run --rm --entrypoint sh cli /bd-scripts/setup-fresh.sh

# packaged install (installer + dist/ only, no repo needed)
sh blank-desk-backoffice/blank-desk/scripts/install-package.sh      # core from wordpress.org
cp <core>.tar.gz dist/wordpress.tar.gz                               # or install offline

# fresh install, plain WordPress
cd wordpress-plain && sh setup.sh

# release upgrade path (paid state must survive)
docker compose -f docker-compose.staging.yml --profile cli run --rm cli \
  --allow-root eval-file wp-content/plugins/blank-desk-core/tests/live-upgrade.php   # 31 checks
  --allow-root eval-file wp-content/plugins/blank-desk-core/tests/live-settings-capability.php   # 38 checks
sh scripts/restore-package.sh                                                     # restore from package + migrate

# reader module checks
cd blank-desk-backoffice/blank-desk
docker compose -f docker-compose.staging.yml --profile cli run --rm cli \
  --allow-root eval-file wp-content/plugins/blank-desk-readers/tests/live-readers.php
bash plugins/blank-desk-readers/tests/http-flow.sh
bash plugins/blank-desk-readers/tests/mail-flow.sh   # Mailpit at http://127.0.0.1:8025
docker compose -f docker-compose.staging.yml --profile cli run --rm cli \
  --allow-root eval-file wp-content/plugins/blank-desk-readers/tests/live-stripe.php
docker compose -f docker-compose.staging.yml --profile cli run --rm cli \
  --allow-root eval-file wp-content/plugins/blank-desk-automation/tests/live-cron.php
docker compose -f docker-compose.staging.yml --profile cli run --rm cli \
  --allow-root eval-file wp-content/plugins/blank-desk-core/tests/tables-check.php
bash plugins/blank-desk-readers/tests/stripe-flow.sh
bash plugins/blank-desk-readers/tests/rate-flow.sh   # 8 lost-password rate limit checks

# backup and restore into a second clean stack
cd blank-desk-backoffice/blank-desk && sh scripts/restore-rehearsal.sh

# release zips and checksums
cd blank-desk-backoffice/blank-desk && sh scripts/build-zips.sh
```

## Rules for all agents
1. Open `Mainchangelog-YYYY-MM-DD.txt` before work. Add an entry after work. Keep it under 3 MB.
2. Run a check. Report only what you saw.
3. No push. No production. No real articles, emails, newsletters or payments.
4. Do not let two plugins own one workflow, schema, feed or wall.

## Full-suite proof (BD-620)
```bash
# fresh blank WordPress from the 17 dist zips (clean room; uses ports 8481/3487/8425)
sh scripts/install-package.sh bd-clean-a

# full smoke inside the clean room (19 plugins, 23 tables, admin menus, REST routes, notices)
cp scripts/suite-smoke.php /tmp/bd-install-XXXXXX/www/suite-smoke.php
wp eval-file suite-smoke.php --allow-root

# scheduler with real Action Scheduler (install action-scheduler first)
wp plugin activate action-scheduler --allow-root
wp eval-file wp-content/plugins/blank-desk-scheduler/tests/live-action-scheduler.php --allow-root
```
Admin screens are loaded over HTTP with an admin login; REST routes are called over HTTP with the admin cookie and `X-WP-Nonce`.
