#!/bin/sh
# Fresh install + idempotent rerun. Run inside the cli container:
#   docker compose -f docker-compose.staging.yml --profile cli run --rm --entrypoint sh cli scripts/setup-fresh.sh
# Safe to run again: install is skipped when WordPress is already installed.
set -eu
cd /var/www/html
WP="wp --allow-root"
URL="${BD_SITE_URL:-http://127.0.0.1:8181}"
TITLE="${BD_SITE_TITLE:-Eclectic Edition}"
ADMIN_USER="${BD_ADMIN_USER:-deskadmin}"
ADMIN_PASS="${BD_ADMIN_PASS:-local_test_only}"
ADMIN_MAIL="${BD_ADMIN_MAIL:-deskadmin@example.invalid}"

if ! $WP core is-installed 2>/dev/null; then
  $WP core install --url="$URL" --title="$TITLE" --admin_user="$ADMIN_USER" --admin_password="$ADMIN_PASS" --admin_email="$ADMIN_MAIL" --skip-email
  echo "INSTALLED fresh WordPress"
else
  echo "SKIP install (already installed)"
fi

$WP plugin activate blank-desk-core blank-desk-editorial blank-desk-automation blank-desk-seo blank-desk-readers blank-desk-ads blank-desk-distribution blank-desk-media blank-desk-guard blank-desk-compat blank-desk-activity blank-desk-users blank-desk-newsletter blank-desk-mail blank-desk-consent blank-desk-statdesk blank-desk-scheduler blank-desk-presentations
# Dev dependency of tests/live-action-scheduler.php: the real Action Scheduler plugin.
# It is not part of the Blank Desk package; the test fails, it does not skip, without it.
if $WP plugin is-installed action-scheduler >/dev/null 2>&1; then
  $WP plugin activate action-scheduler >/dev/null
fi

$WP rewrite structure '/%postname%/' --hard
$WP eval-file wp-content/plugins/blank-desk-core/install/htaccess.php
$WP eval-file wp-content/plugins/blank-desk-core/install/seed.php
$WP rewrite flush --hard
echo "== doctor"
BD_SITE_PROBE="${BD_SITE_PROBE:-http://wp/}" $WP eval-file wp-content/plugins/blank-desk-core/install/doctor.php || { echo "FAIL: doctor found failures"; exit 1; }
echo "SETUP_OK $URL"
