#!/usr/bin/env bash
# Start a saved blank backend on this computer, on a free port.
#
#   ./install.sh desk 8181
#   ./install.sh shop 8103 ../backups/blank/2026-12-10
#
# Name first, port second, saved folder third. When the folder is left out, the
# saved files are looked for beside this script. It needs Docker and nothing
# else: no PHP, no Composer, no database on the host.
#
# The site address is read from the saved database, so a copy saved on
# 127.0.0.1:8101, or on any other address, moves to 127.0.0.1:<port>.
set -euo pipefail

HERE=$(cd "$(dirname "$0")" && pwd)

NAME="${1:-desk}"
PORT="${2:-8181}"
DATA="${3:-$HERE}"
case "$DATA" in
  /*) ;;
  *) DATA="$PWD/$DATA" ;;
esac

COMPOSE=""
for DIR in "$HERE" "$HERE/.." "$HERE/../.."; do
  if [ -f "$DIR/docker-compose.blank.yml" ]; then
    COMPOSE="$DIR/docker-compose.blank.yml"
    break
  fi
done
if [ -z "$COMPOSE" ]; then
  echo "install: docker-compose.blank.yml is not beside $0 or in its parent" >&2
  exit 1
fi

if [ ! -f "$DATA/blank.sql.gz" ] || [ ! -f "$DATA/blank-wp-content.tar.gz" ]; then
  echo "install: $DATA holds no blank.sql.gz and blank-wp-content.tar.gz" >&2
  echo "usage: $0 <name> <port> [saved folder]" >&2
  exit 1
fi

PROJECT="blank-$NAME"
NEW="http://127.0.0.1:$PORT"
export BLANK_PORT="$PORT"
DC=(docker compose -p "$PROJECT" -f "$COMPOSE")

if docker ps --format '{{.Names}}' | grep -q "^${PROJECT}-wordpress-blank-1$"; then
  echo "install: $PROJECT already runs; stop it first:" >&2
  echo "  docker compose -p $PROJECT -f \"$COMPOSE\" down -v" >&2
  exit 1
fi

echo "== $PROJECT from $DATA on $NEW"
"${DC[@]}" down -v >/dev/null 2>&1 || true
"${DC[@]}" up -d

echo "== wait for the database"
for _ in $(seq 1 60); do
  if "${DC[@]}" exec -T db-blank sh -c 'exec mariadb -uroot -proot_local_only -e "select 1"' >/dev/null 2>&1; then
    break
  fi
  sleep 2
done

echo "== wait for wp-config.php"
for _ in $(seq 1 60); do
  if "${DC[@]}" exec -T wordpress-blank test -f wp-config.php 2>/dev/null; then
    break
  fi
  sleep 2
done

echo "== database"
gunzip -c "$DATA/blank.sql.gz" | "${DC[@]}" exec -T db-blank sh -c 'exec mariadb -uroot -proot_local_only blank'

echo "== files"
"${DC[@]}" exec -T wordpress-blank tar xzf - -C /var/www/html < "$DATA/blank-wp-content.tar.gz"
# The plugin folder is a read-only mount, so it is left out of the chown.
"${DC[@]}" exec -T wordpress-blank chown -R www-data:www-data \
  /var/www/html/wp-content/uploads \
  /var/www/html/wp-content/themes \
  /var/www/html/wp-content/languages 2>/dev/null || true

echo "== address"
OLD_HOME=$("${DC[@]}" run --rm --no-deps -T cli-blank option get home 2>/dev/null | tr -d '\r' | head -1)
OLD_SITE=$("${DC[@]}" run --rm --no-deps -T cli-blank option get siteurl 2>/dev/null | tr -d '\r' | head -1)
echo "   saved: ${OLD_HOME:-unknown}"
for OLD in $(printf '%s\n%s\n' "$OLD_HOME" "$OLD_SITE" | sort -u); do
  if [ -z "$OLD" ] || [ "$OLD" = "$NEW" ]; then
    continue
  fi
  "${DC[@]}" run --rm --no-deps -T cli-blank search-replace "$OLD" "$NEW" \
    --all-tables --precise --skip-columns=guid >/dev/null
  echo "   moved $OLD -> $NEW"
done
"${DC[@]}" run --rm --no-deps -T cli-blank option update home "$NEW" >/dev/null
"${DC[@]}" run --rm --no-deps -T cli-blank option update siteurl "$NEW" >/dev/null
"${DC[@]}" run --rm --no-deps -T cli-blank rewrite flush --hard >/dev/null

# Every change-* plugin of the desk comes inside blank-wp-content.tar.gz,
# except change-bulk, which arrives by a mount of the stack. The desk is the
# whole set, so the loop turns on whatever the package holds.
echo "== desk plugins"
PLUGINS=$("${DC[@]}" run --rm --no-deps -T cli-blank plugin list --field=name 2>/dev/null | tr -d '\r' | grep '^change-' || true)
if [ -z "$PLUGINS" ]; then
  echo "   the package holds no change-* plugin" >&2
exit 1
fi
for PLUGIN in $PLUGINS; do
  if "${DC[@]}" run --rm --no-deps -T cli-blank plugin activate "$PLUGIN" >/dev/null 2>&1; then
    echo "   $PLUGIN active"
  else
    echo "   $PLUGIN did not turn on" >&2
  fi
done

# The episode page, the podcast feed, ads.txt and the edition cookie need the
# rewrite table of the plugins, so it is written again after they turn on.
"${DC[@]}" run --rm --no-deps -T cli-blank rewrite flush --hard >/dev/null 2>&1 || true

echo "== check"
CODE=$(curl -s -o /dev/null -w '%{http_code}' "$NEW/")
echo "   $NEW -> $CODE"
echo
echo "$PROJECT is up."
echo "  site   $NEW"
echo "  admin  $NEW/wp-admin"
echo "  rest   $NEW/wp-json"
echo
echo "Add a theme: wp-admin -> Appearance -> Themes -> Add New -> Upload Theme."
echo "Stop it: docker compose -p $PROJECT -f \"$COMPOSE\" down"
echo "Drop it: docker compose -p $PROJECT -f \"$COMPOSE\" down -v"
