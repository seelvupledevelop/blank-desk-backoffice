#!/usr/bin/env bash
# Save the files of a running blank desk into blank-wp-content.tar.gz.
#
#   ./save.sh desk
#   ./save.sh desk ../backups/blank
#
# Name first, saved folder second. When the folder is left out, the file is
# written beside this script. The desk must run: the script copies wp-content
# out of its container, so the saved files are the files you just tested.
#
# It writes a temporary file first and moves it into place at the end, so a
# failed run leaves the old saved file untouched. The database file
# blank.sql.gz is not touched; dump it by hand when the database changed.
# The run stops when a market key of change-market sits in the database or in
# blank.sql.gz, so a key never travels in the package.
set -euo pipefail

HERE=$(cd "$(dirname "$0")" && pwd)

NAME="${1:-desk}"
DATA="${2:-$HERE}"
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
  echo "save: docker-compose.blank.yml is not beside $0 or in its parent" >&2
  exit 1
fi

PROJECT="blank-$NAME"
CONTAINER="${PROJECT}-wordpress-blank-1"
OUT="$DATA/blank-wp-content.tar.gz"
DC=(docker compose -p "$PROJECT" -f "$COMPOSE")

if [ ! -d "$DATA" ]; then
  echo "save: $DATA is not a folder" >&2
  exit 1
fi

if ! docker ps --format '{{.Names}}' | grep -q "^${CONTAINER}$"; then
  echo "save: $CONTAINER does not run; start the desk first:" >&2
  echo "  ./install.sh $NAME <port>" >&2
  exit 1
fi

# A market key of change-market must never travel in the package. The plugin
# reads its key from wp-config or from the environment, never from the
# database. A key saved by version 0.2.0 may still sit there, so the desk is
# asked before anything is written, and the saved SQL is read when it is here.
KEY_STATE=$("${DC[@]}" run --rm --no-deps -T cli-blank eval 'echo function_exists( "ChangeMarket\\key_source" ) ? \ChangeMarket\key_source() : "";' 2>/dev/null | tr -d '\r\n' | tail -c 20 || true)
if [ "$KEY_STATE" = "database" ]; then
  echo "save: change-market keeps its key in the database; a dump of this desk would carry it" >&2
  echo "  Put the key in wp-config.php as CHANGE_MARKET_KEY, then Stories -> Markets -> Remove the saved key" >&2
  exit 1
fi

if [ -f "$DATA/blank.sql.gz" ]; then
  if gzip -dc "$DATA/blank.sql.gz" 2>/dev/null | sed 's/\\//g' | grep -a 'change_market_settings' | grep -o 'change_market_settings.*' | grep -q 's:3:"key";s:[1-9]'; then
    echo "save: blank.sql.gz holds a market key; the package would carry it" >&2
    echo "  Stories -> Markets -> Remove the saved key, then dump the database again" >&2
    exit 1
  fi
  echo "== blank.sql.gz: no market key"
fi

TMP=$(mktemp "$DATA/.blank-wp-content.XXXXXX.tar.gz")
trap 'rm -f "$TMP"' EXIT

echo "== $CONTAINER -> $OUT"
# change-bulk is a read-only mount of this folder, so it is not saved; the
# stack mounts it again on the next install.
"${DC[@]}" exec -T wordpress-blank tar czf - -C /var/www/html \
  --exclude='wp-content/plugins/change-bulk' \
  wp-content > "$TMP"

if ! LIST=$(tar -tzf "$TMP" 2>/dev/null); then
  echo "save: the new file is not a good tar; the old saved file is kept" >&2
  exit 1
fi
if ! grep -qx 'wp-content/plugins/change-seo/change-seo.php' <<< "$LIST"; then
  echo "save: change-seo is not in the desk; install.sh needs it" >&2
  exit 1
fi

COUNT=$(wc -l <<< "$LIST")
SIZE=$(du -h "$TMP" | cut -f1)
mv "$TMP" "$OUT"
trap - EXIT
chmod 644 "$OUT"
echo "   $COUNT entries, $SIZE"

# The saved desk drifted once, with an old change-seo in the file. Read the
# version of every change-* plugin out of the new file and put it beside the
# version in this folder, so a stale desk shows up at once.
echo "== plugins in the file, beside this folder"
STALE=0
for DIR in "$HERE"/change-*/; do
  [ -d "$DIR" ] || continue
  SLUG=$(basename "$DIR")
  LOCAL=$(sed -n 's/^ \* Version: *//p' "$DIR/$SLUG.php" 2>/dev/null)
  LOCAL=${LOCAL%%$'\n'*}
  SAVED_PHP=$(tar -xzOf "$OUT" "wp-content/plugins/$SLUG/$SLUG.php" 2>/dev/null || true)
  SAVED=$(sed -n 's/^ \* Version: *//p' <<< "$SAVED_PHP")
  SAVED=${SAVED%%$'\n'*}
  if [ -z "$SAVED" ]; then
    printf '   %-18s desk: none        folder: %s\n' "$SLUG" "${LOCAL:-none}"
  elif [ -n "$LOCAL" ] && [ "$LOCAL" != "$SAVED" ]; then
    printf '   %-18s desk: %-10s folder: %s  <- differs\n' "$SLUG" "$SAVED" "$LOCAL"
    STALE=1
  else
    printf '   %-18s desk: %-10s folder: %s\n' "$SLUG" "$SAVED" "${LOCAL:-none}"
  fi
done
if [ "$STALE" -ne 0 ]; then
  echo
  echo "A plugin in the desk is older than the copy in this folder. Copy the new"
  echo "files into the desk, then run this script again, or the saved desk keeps"
  echo "the old plugin."
fi

echo
echo "saved $OUT"
echo "The database file blank.sql.gz is not touched."
