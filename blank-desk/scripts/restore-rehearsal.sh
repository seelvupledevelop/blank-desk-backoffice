#!/bin/sh
# Backup and restore rehearsal.
#   1. starts the staging stack if it is not up
#   2. dumps its database
#   3. loads the dump into a second, clean stack (separate project, separate volumes)
#   4. points the restored stack at its own URL
#   5. verifies routes, ACLs, jobs, billing rows and serves the site over HTTP
# No production access. Safe to run again: the restore stack is recreated from the dump.
set -eu
cd "$(dirname "$0")/.."

SRC_PROJECT="${BD_SRC_PROJECT:-blank-desk}"
SRC_FILE="${BD_SRC_FILE:-docker-compose.staging.yml}"
DST_PROJECT="${BD_DST_PROJECT:-blankdesk-restore}"
DST_FILE="${BD_DST_FILE:-docker-compose.staging.yml}"
DST_WP_PORT="${BD_DST_WP_PORT:-8282}"
DST_DB_PORT="${BD_DST_DB_PORT:-3407}"
DUMP="${BD_DUMP:-/tmp/bd-backup.sql}"

src() { docker compose -p "$SRC_PROJECT" -f "$SRC_FILE" "$@"; }
dst() { BD_WP_PORT="$DST_WP_PORT" BD_DB_PORT="$DST_DB_PORT" docker compose -p "$DST_PROJECT" -f "$DST_FILE" "$@"; }

echo "1. source stack up"
src up -d --wait

echo "2. dump source database"
src exec -T db sh -c 'exec mariadb-dump -uroot -p"$MARIADB_ROOT_PASSWORD" --single-transaction --routines "$MARIADB_DATABASE"' > "$DUMP"
echo "   dump bytes: $(wc -c < "$DUMP")"

echo "3. start the clean restore stack"
dst up -d --wait

echo "4. load the dump into the restore stack"
dst exec -T db sh -c 'mariadb -uroot -p"$MARIADB_ROOT_PASSWORD" -e "DROP DATABASE IF EXISTS blankdesk; CREATE DATABASE blankdesk;"'
dst exec -T db sh -c 'mariadb -uroot -p"$MARIADB_ROOT_PASSWORD" "$MARIADB_DATABASE"' < "$DUMP"

echo "5. point the restored stack at its own URL and flush caches"
dst --profile cli run --rm cli --allow-root option update home "http://127.0.0.1:$DST_WP_PORT"
dst --profile cli run --rm cli --allow-root option update siteurl "http://127.0.0.1:$DST_WP_PORT"
dst --profile cli run --rm cli --allow-root rewrite flush

echo "6. verify restored state (database)"
dst --profile cli run --rm cli --allow-root eval-file wp-content/plugins/blank-desk-core/tests/verify.php

echo "7. verify restored state (HTTP)"
i=0
until curl -fsS -o /dev/null "http://127.0.0.1:$DST_WP_PORT/"; do
  i=$((i+1)); [ "$i" -gt 30 ] && { echo "HTTP_FAILED home"; exit 1; }
  sleep 2
done
echo "   home: $(curl -s -o /dev/null -w '%{http_code}' "http://127.0.0.1:$DST_WP_PORT/")"
echo "   editions: $(curl -s -o /dev/null -w '%{http_code}' "http://127.0.0.1:$DST_WP_PORT/Editions/")"
echo "   article: $(curl -s -o /dev/null -w '%{http_code}' "http://127.0.0.1:$DST_WP_PORT/Rome/Italian/Economy/test-article")"
echo "   bad combo 404: $(curl -s -o /dev/null -w '%{http_code}' "http://127.0.0.1:$DST_WP_PORT/Rome/German/")"
echo "   paywall wall on page: $(curl -s "http://127.0.0.1:$DST_WP_PORT/Rome/Italian/Economy/test-article" | grep -c 'data-bd-wall')"
echo "RESTORE_REHEARSAL_OK"
