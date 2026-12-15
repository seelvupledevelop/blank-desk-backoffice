#!/bin/sh
# One command: a clean WordPress built from the dist ZIPs, then checked.
#   sh install-package.sh [NAME]          install a desk (fresh core, empty db)
#   sh install-package.sh --doctor [NAME] re-run the doctor on a running desk
# Defaults: NAME=blank-desk-fresh, http 8481, db 3487, mail catcher UI 8425.
# Env overrides: BD_NAME, BD_HTTP_PORT, BD_DB_PORT, BD_MAIL_PORT, BD_ADMIN_PASS,
#                BD_SITE_TITLE, BD_ADMIN_USER.
#
# SELF-CONTAINED: this file plus dist/*.zip is the whole requirement. Nothing
# else is read at install time. The seeding, .htaccess and doctor steps ship
# inside blank-desk-core.zip (blank-desk-core/install/), so they arrive with the
# package. The only network use is WordPress core: the tarball comes from
# dist/wordpress.tar.gz when it is there, else from wordpress.org.
#
# What it does, in order:
#   1. verifies the dist ZIPs, one per plugin, against checksums.txt (builds them when the plugin sources are
#      next to this script)
#   2. unpacks a fresh WordPress plus the ZIPs into a scratch folder
#   3. starts a database, installs WordPress, activates every plugin of the package in order
#   4. creates the desk admin, sets the permalink shape, writes .htaccess,
#      seeds options and content, flushes rewrites
#   5. starts the site and a cron loop that runs the real cron runner
#   6. runs the doctor from the installed plugin and fails when any check FAILs
# Containers stay up. Stop them with: docker rm -f NAME-db NAME-wp NAME-cron NAME-mail
set -eu

HERE="$(cd "$(dirname "$0")" && pwd)"
# dist/ sits next to the installer in the package, and one level up in the repo.
if [ -d "$HERE/dist" ]; then ZIPDIR="$HERE/dist"; else ZIPDIR="$HERE/../dist"; fi
DOCTOR_PATH="wp-content/plugins/blank-desk-core/install/doctor.php"

MODE="install"
if [ "${1:-}" = "--doctor" ]; then MODE="doctor"; shift; fi
if [ "${1:-}" = "--selfcheck" ]; then MODE="selfcheck"; shift; fi
NAME="${1:-${BD_NAME:-blank-desk-fresh}}"
PORT="${BD_HTTP_PORT:-8481}"
DBPORT="${BD_DB_PORT:-3487}"
MAILPORT="${BD_MAIL_PORT:-8425}"
AUSER="${BD_ADMIN_USER:-deskadmin}"
# A random admin password by default, so the doctor's "no default admin password"
# check passes on a real install. Set BD_ADMIN_PASS=... to choose your own.
if [ "${BD_ADMIN_PASS:-}" != "" ]; then
  APASS="$BD_ADMIN_PASS"
else
  APASS="bd-$(head -c 18 /dev/urandom | base64 | tr -dc 'A-Za-z0-9' | cut -c1-18)"
fi
TITLE="${BD_SITE_TITLE:-Eclectic Edition}"
NET="${NAME}-net"

# Doctor or install-time self-check on a running stack: reuse the tree the site container mounts.
if [ "$MODE" = "doctor" ] || [ "$MODE" = "selfcheck" ]; then
  TREE=$(docker inspect "${NAME}-wp" --format '{{range .Mounts}}{{.Source}}{{end}}' 2>/dev/null)
  if [ -z "$TREE" ] || [ ! -d "$TREE" ]; then echo "FAIL: no running stack named $NAME"; exit 1; fi
  GATE="$DOCTOR_PATH"
  [ "$MODE" = "selfcheck" ] && GATE="wp-content/plugins/blank-desk-core/install/selfcheck.php"
  echo "== $MODE on $NAME ($(basename "$(dirname "$TREE")"))"
  docker run --rm --network "$NET" \
    -e BD_SITE_PROBE="http://${NAME}-wp/" \
    -e BD_MAIL_HOST="${NAME}-mail" -e BD_MAIL_PORT=1025 -e BD_MAIL_ENCRYPTION=none \
    -v "$TREE:/var/www/html" -w /var/www/html wordpress:cli-php8.3 \
    wp eval-file --allow-root "$GATE"
  exit $?
fi

WORK="$(mktemp -d /tmp/bd-install-XXXXXX)"
chmod 755 "$WORK"   # the cli container runs as www-data and must read /bd-work

echo "== install package: $NAME"
echo "   site:    http://127.0.0.1:$PORT"
echo "   mail UI: http://127.0.0.1:$MAILPORT"
echo "   admin:   $AUSER / (random, printed at the end)"
echo "   folder:  $(basename "$WORK")"
echo "   package: $ZIPDIR"

# Stop a previous stack of the same name first, then check the ports.
docker rm -f "${NAME}-db" "${NAME}-wp" "${NAME}-cron" "${NAME}-mail" >/dev/null 2>&1 || true
for P in "$PORT" "$DBPORT" "$MAILPORT"; do
  if curl -s -o /dev/null -m 2 "http://127.0.0.1:$P/" 2>/dev/null; then
    echo "FAIL: port $P is already in use. Stop the old stack or pick BD_HTTP_PORT / BD_DB_PORT / BD_MAIL_PORT."
    exit 1
  fi
done

# 1. the package zips: one zip per plugin, every zip verified. The count comes from checksums.txt and from the
#    package itself, never from a number written into this script.
N=$(ls "$ZIPDIR"/blank-desk-*.zip 2>/dev/null | wc -l)
ZIPS=$(ls "$ZIPDIR"/*.zip 2>/dev/null | wc -l | tr -d ' ')
CHECKS=$(cd "$ZIPDIR" && sha256sum -c checksums.txt 2>/dev/null | grep -c ': OK')
# Build only when the package is missing or does not verify. Building over a good dist/ rewrites every zip
# and makes the source tree look changed after a run that only measured it.
if { [ -x "$HERE/build-zips.sh" ] || [ -f "$HERE/build-zips.sh" ]; } \
    && { [ "$N" -eq 0 ] || [ "$ZIPS" -eq 0 ] || [ "$CHECKS" -ne "$ZIPS" ] || [ "$N" -ne "$ZIPS" ]; }; then
  echo "   building zips from the plugins (dist/ was missing or did not verify)"
  sh "$HERE/build-zips.sh" >/dev/null
  N=$(ls "$ZIPDIR"/blank-desk-*.zip 2>/dev/null | wc -l)
  ZIPS=$(ls "$ZIPDIR"/*.zip 2>/dev/null | wc -l | tr -d ' ')
  CHECKS=$(cd "$ZIPDIR" && sha256sum -c checksums.txt 2>/dev/null | grep -c ': OK')
fi
if [ "$N" -eq 0 ] || [ "$CHECKS" -ne "$ZIPS" ] || [ "$N" -ne "$ZIPS" ]; then
  echo "FAIL: $N plugin zips, $ZIPS zips in dist, $CHECKS checksum OK. Build the package where the plugins are."
  exit 1
fi
echo "   zips: $N plugin zips, all checksums OK"

# 2. fresh WordPress core plus the zips
TAR=""
for c in "$ZIPDIR/wordpress.tar.gz" "$HERE/wordpress.tar.gz" "$WORK/wordpress.tar.gz"; do
  [ -f "$c" ] && TAR="$c" && break
done
if [ -z "$TAR" ]; then
  echo "   downloading WordPress core"
  TAR="$WORK/wordpress.tar.gz"
  curl -fsSL -o "$TAR" https://wordpress.org/latest.tar.gz
fi
tar -xzf "$TAR" -C "$WORK"
mv "$WORK/wordpress" "$WORK/www"
for z in "$ZIPDIR"/blank-desk-*.zip; do unzip -qo "$z" -d "$WORK/www/wp-content/plugins"; done
chmod -R a+rwX "$WORK/www"
echo "   unpacked $(ls "$WORK/www/wp-content/plugins" | grep -c 'blank-desk-') plugins"

# 3. database and network
docker network rm "$NET" >/dev/null 2>&1 || true
docker rm -f "${NAME}-db" "${NAME}-wp" "${NAME}-cron" "${NAME}-mail" >/dev/null 2>&1 || true
docker network create "$NET" >/dev/null
docker run -d --name "${NAME}-mail" --network "$NET" -p "127.0.0.1:${MAILPORT}:8025" \
  -e MP_MAX_MESSAGES=500 -e MP_SMTP_AUTH_ACCEPT_ANY=1 -e MP_SMTP_AUTH_ALLOW_INSECURE=1 \
  axllent/mailpit:latest >/dev/null
docker run -d --name "${NAME}-db" --network "$NET" -p "${DBPORT}:3306" \
  -e MARIADB_ROOT_PASSWORD=root -e MARIADB_DATABASE=fresh -e MARIADB_USER=fresh -e MARIADB_PASSWORD=freshpass \
  mariadb:11 >/dev/null
echo "   database up (port $DBPORT)"
i=0
until docker exec "${NAME}-db" mariadb-admin ping --silent 2>/dev/null; do
  i=$((i+1)); [ "$i" -gt 30 ] && { echo "FAIL: database did not start"; exit 1; }; sleep 2
done

cli() { docker run --rm --network "$NET" \
  -e BD_SITE_PROBE="http://${NAME}-wp/" \
  -e BD_MAIL_HOST="${NAME}-mail" -e BD_MAIL_PORT=1025 -e BD_MAIL_ENCRYPTION=none \
  -e BD_MAIL_FROM=newsroom@example.invalid -e BD_MAIL_FROM_NAME="Eclectic Edition" \
  -v "$WORK/www:/var/www/html" -v "$WORK:/bd-work:ro" -w /var/www/html wordpress:cli-php8.3 "$@"; }

# 4. install, activate, create admin, seed, flush. Written here so no repo file
#    is needed: the installer is the only script the caller must have.
STEPFILE="$WORK/desk-steps"
cat > "$STEPFILE" <<'BDSTEPS'
PORT="$1"; TITLE="$2"; APASS="$3"; AUSER="$4"; NAME="$5"
wp config create --allow-root --skip-check --dbhost="${NAME}-db:3306" --dbname=fresh --dbuser=fresh --dbpass=freshpass 2>&1 | tail -1
i=0
until wp core is-installed --allow-root >/dev/null 2>&1; do
  wp core install --allow-root --url="http://127.0.0.1:${PORT}" --title="${TITLE}" --admin_user="${AUSER}" --admin_password="${APASS}" --admin_email=deskadmin@example.invalid --skip-email >/dev/null 2>&1
  i=$((i+1)); [ "$i" -gt 12 ] && { echo "FAIL: WordPress install did not complete"; exit 1; }; sleep 3
done
wp user get "$AUSER" --field=user_login --allow-root 2>/dev/null || { echo "FAIL: desk admin $AUSER was not created"; exit 1; }
PL="blank-desk-core"
for d in $(ls wp-content/plugins | grep '^blank-desk-' | grep -v '^blank-desk-core$'); do PL="$PL $d"; done
wp plugin activate --allow-root $PL 2>&1 | tail -1
DECL=$(wp eval --allow-root 'echo function_exists("bd_plugin_dirs")?count(bd_plugin_dirs()):0;' 2>/dev/null | tail -1)
HAVE=$(ls wp-content/plugins | grep -c '^blank-desk-')
case "$DECL" in ''|*[!0-9]*) echo "FAIL: the package does not declare its plugins ($DECL)"; exit 1;; esac
[ "$DECL" = "$HAVE" ] || { echo "FAIL: package declares $DECL plugins, $HAVE are unzipped"; exit 1; }
echo "   package: $DECL plugins declared, $HAVE unzipped, all activated"
wp rewrite structure --allow-root '/%postname%/' --hard >/dev/null 2>&1
HT=$(wp eval-file --allow-root wp-content/plugins/blank-desk-core/install/htaccess.php 2>&1 | tail -1)
case "$HT" in HTACCESS_OK*|HTACCESS_WRITTEN*) echo "   $HT";; *) echo "FAIL: .htaccess not written ($HT)"; exit 1;; esac
SD=$(wp eval-file --allow-root wp-content/plugins/blank-desk-core/install/seed.php 2>&1 | tail -3 | tr '\n' ' ')
case "$SD" in *SEED_OK*) echo "   $SD";; *) echo "FAIL: seeding failed ($SD)"; exit 1;; esac
wp rewrite flush --allow-root --hard >/dev/null 2>&1
echo "   rewrites flushed"
BDSTEPS
chmod 644 "$STEPFILE"
cli sh /bd-work/desk-steps "$PORT" "$TITLE" "$APASS" "$AUSER" "$NAME"
echo "   WordPress installed, plugins active, seeded"

# 5. web and cron loop
docker run -d --name "${NAME}-wp" --network "$NET" -p "${PORT}:80" \
  -e WORDPRESS_DB_HOST="${NAME}-db:3306" -e WORDPRESS_DB_USER=fresh -e WORDPRESS_DB_PASSWORD=freshpass -e WORDPRESS_DB_NAME=fresh \
  -e BD_MAIL_HOST="${NAME}-mail" -e BD_MAIL_PORT=1025 -e BD_MAIL_ENCRYPTION=none \
  -e BD_MAIL_FROM=newsroom@example.invalid -e BD_MAIL_FROM_NAME="Eclectic Edition" \
  -v "$WORK/www:/var/www/html" wordpress >/dev/null
docker run -d --name "${NAME}-cron" --network "$NET" \
  -e WORDPRESS_DB_HOST="${NAME}-db:3306" -e WORDPRESS_DB_USER=fresh -e WORDPRESS_DB_PASSWORD=freshpass -e WORDPRESS_DB_NAME=fresh \
  -e BD_MAIL_HOST="${NAME}-mail" -e BD_MAIL_PORT=1025 -e BD_MAIL_ENCRYPTION=none \
  -e BD_MAIL_FROM=newsroom@example.invalid -e BD_MAIL_FROM_NAME="Eclectic Edition" \
  -v "$WORK/www:/var/www/html" -w /var/www/html --entrypoint sh wordpress:cli-php8.3 \
  -c 'while true; do wp cron event run --due-now --allow-root >/dev/null 2>&1; wp eval-file wp-content/plugins/blank-desk-automation/cron-run.php --allow-root; sleep 60; done' >/dev/null
echo "   site and cron loop up"

# Wait for the site to answer before the doctor probes the pretty REST URL.
i=0
until curl -s -o /dev/null -m 2 "http://127.0.0.1:${PORT}/wp-json/"; do
  i=$((i+1)); [ "$i" -gt 30 ] && { echo "FAIL: site did not answer on port $PORT"; exit 1; }; sleep 2
done

# 6. doctor, from the installed plugin
echo "== doctor"
set +e
cli wp eval-file --allow-root "$DOCTOR_PATH"
RC=$?
set -e
if [ "$RC" -ne 0 ]; then echo "FAIL: doctor found failures. Containers are still up for inspection."; exit 1; fi

echo ""
echo "INSTALL_OK http://127.0.0.1:$PORT"
echo "  admin: $AUSER / $APASS"
echo "  doctor again: sh $0 --doctor $NAME"
echo "  stop:  docker rm -f ${NAME}-db ${NAME}-wp ${NAME}-cron ${NAME}-mail && docker network rm $NET"
