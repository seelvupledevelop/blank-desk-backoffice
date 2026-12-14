#!/bin/sh
# Restore rehearsal that starts from the package, not from the repo.
#
#   1. builds a brand-new desk with scripts/install-package.sh (installer + dist only)
#   2. dumps a running source desk's database
#   3. loads that dump into the fresh package desk
#   4. runs the release migration path, then the doctor
#   5. checks paid reader state survived, and serves the site over HTTP
#
# Env: BD_NAME (default bd-restore-pkg), BD_HTTP_PORT 8981, BD_DB_PORT 3987,
#      BD_MAIL_PORT 8925, BD_SRC_NAME (source desk, default blank-desk-fresh),
#      BD_DUMP (/tmp/bd-restore-pkg.sql).
# Re-runnable: the target desk is rebuilt from the package every time.
set -eu
cd "$(dirname "$0")"

NAME="${BD_NAME:-bd-restore-pkg}"
PORT="${BD_HTTP_PORT:-8981}"
DBPORT="${BD_DB_PORT:-3987}"
MAILPORT="${BD_MAIL_PORT:-8925}"
SRC="${BD_SRC_NAME:-blank-desk-fresh}"
DUMP="${BD_DUMP:-/tmp/bd-restore-pkg.sql}"
TREE=""
DOCTOR="wp-content/plugins/blank-desk-core/install/doctor.php"

echo "1. build a fresh desk from the package ($NAME)"
BD_NAME="$NAME" BD_HTTP_PORT="$PORT" BD_DB_PORT="$DBPORT" BD_MAIL_PORT="$MAILPORT" \
  sh install-package.sh "$NAME" > "/tmp/$NAME-install.log" 2>&1 || { tail -20 "/tmp/$NAME-install.log"; echo "FAIL: package install failed"; exit 1; }
grep -E "INSTALL_OK|DOCTOR_OK" "/tmp/$NAME-install.log" | tail -2
TREE=$(docker inspect "${NAME}-wp" --format '{{range .Mounts}}{{.Source}}{{end}}')

echo "2. dump the source desk ($SRC)"
# Compose names containers project-service-1; a plain docker run names them plainly.
SRCBOX=""
for c in "${SRC}-db" "${SRC}-db-1"; do
  if docker inspect "$c" >/dev/null 2>&1; then SRCBOX="$c"; break; fi
done
[ -n "$SRCBOX" ] || { echo "FAIL: source desk $SRC is not running (tried ${SRC}-db and ${SRC}-db-1)"; exit 1; }
ENVS=$(docker inspect "$SRCBOX" --format '{{range .Config.Env}}{{println .}}{{end}}')
SRCDB=$(printf '%s\n' "$ENVS" | sed -n 's/^MARIADB_DATABASE=//p')
SRCUSER=$(printf '%s\n' "$ENVS" | sed -n 's/^MARIADB_USER=//p')
SRCPASS=$(printf '%s\n' "$ENVS" | sed -n 's/^MARIADB_PASSWORD=//p')
[ -n "$SRCDB" ] || { echo "FAIL: $SRCBOX has no MARIADB_DATABASE"; exit 1; }
if [ -n "$SRCUSER" ]; then
  docker exec "$SRCBOX" sh -c "exec mariadb-dump -u'$SRCUSER' -p'$SRCPASS' --single-transaction --routines '$SRCDB'" > "$DUMP"
else
  docker exec "$SRCBOX" sh -c 'exec mariadb-dump -uroot -p"$MARIADB_ROOT_PASSWORD" --single-transaction --routines "$MARIADB_DATABASE"' > "$DUMP"
fi
echo "   dump bytes: $(wc -c < "$DUMP")"

echo "3. count paid readers in the dump"
PAID_IN_DUMP=$(grep -c "bd_plan" "$DUMP" || true)
echo "   rows mentioning bd_plan: $PAID_IN_DUMP"

echo "4. load the dump into the package desk"
docker exec "${NAME}-db" sh -c 'mariadb -ufresh -pfreshpass -e "DROP DATABASE IF EXISTS fresh; CREATE DATABASE fresh;"'
docker exec -i "${NAME}-db" sh -c 'mariadb -ufresh -pfreshpass fresh' < "$DUMP"
echo "   loaded"

echo "5. point the restored desk at its own URL and run the upgrade path"
docker run --rm --network "${NAME}-net" -v "$TREE:/var/www/html" -w /var/www/html wordpress:cli-php8.3 \
  sh -c 'wp option update home "http://127.0.0.1:'"$PORT"'" --allow-root >/dev/null; wp option update siteurl "http://127.0.0.1:'"$PORT"'" --allow-root >/dev/null; wp rewrite flush --allow-root >/dev/null' 
docker run --rm --network "${NAME}-net" -v "$TREE:/var/www/html" -w /var/www/html wordpress:cli-php8.3 \
  wp eval 'bd_migrate_run();' --allow-root > /tmp/$NAME-migrate.log 2>&1 || { cat /tmp/$NAME-migrate.log; echo "FAIL: migration runner failed"; exit 1; }
echo "   schema after the run: $(docker run --rm --network "${NAME}-net" -v "$TREE:/var/www/html" -w /var/www/html wordpress:cli-php8.3 wp option get bd_schema_version --allow-root 2>/dev/null)"

echo "6. verify restored state (paid readers, content, editions) — package only, no test file"
PAID=$(docker run --rm --network "${NAME}-net" -v "$TREE:/var/www/html" -w /var/www/html wordpress:cli-php8.3 wp user list --meta_key=bd_plan --format=count --allow-root 2>/dev/null)
STORIES=$(docker run --rm --network "${NAME}-net" -v "$TREE:/var/www/html" -w /var/www/html wordpress:cli-php8.3 wp post list --post_type=bd_story --format=count --allow-root 2>/dev/null)
EDITIONS=$(docker run --rm --network "${NAME}-net" -v "$TREE:/var/www/html" -w /var/www/html wordpress:cli-php8.3 wp option get bd_editions --format=json --allow-root 2>/dev/null | head -c 60)
echo "   paid readers (bd_plan): $PAID"
echo "   stories: $STORIES"
echo "   editions option: $EDITIONS..."
[ "$PAID" -gt 0 ] || { echo "FAIL: no paid reader survived the restore"; exit 1; }
[ "$STORIES" -gt 0 ] || { echo "FAIL: no story survived the restore"; exit 1; }

echo "7. verify restored state (HTTP)"
i=0
until curl -fsS -o /dev/null "http://127.0.0.1:$PORT/"; do
  i=$((i+1)); [ "$i" -gt 30 ] && { echo "HTTP_FAILED home"; exit 1; }; sleep 2
done
echo "   home: $(curl -s -o /dev/null -w '%{http_code}' "http://127.0.0.1:$PORT/")"
echo "   wp-json: $(curl -s -o /dev/null -w '%{http_code}' "http://127.0.0.1:$PORT/wp-json/")"
echo "   stories: $(curl -s -o /dev/null -w '%{http_code}' "http://127.0.0.1:$PORT/wp-json/blank-desk/v1/stories") (401 = route there, login needed)"
echo "   account: $(curl -s -o /dev/null -w '%{http_code}' "http://127.0.0.1:$PORT/account/")"
echo "   wall on article: $(curl -s "http://127.0.0.1:$PORT/Rome/Italian/Economy/test-article" | grep -c 'data-bd-wall')"

echo "8. doctor on the restored desk"
BD_NAME="$NAME" BD_HTTP_PORT="$PORT" BD_DB_PORT="$DBPORT" BD_MAIL_PORT="$MAILPORT" \
  sh install-package.sh --doctor "$NAME" 2>&1 | grep -E "schema at target|plugin versions stamped|upgrade log|paid|webhook secret|REST|pretty|DOCTOR"

echo "RESTORE_PACKAGE_OK http://127.0.0.1:$PORT (dump $DUMP, tree $TREE)"
