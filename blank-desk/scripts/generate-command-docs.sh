#!/usr/bin/env sh
# Regenerate the command list, command reference and MCP tool list from the
# single command schema (bd_hermes_command_registry()).
#
#   sh scripts/generate-command-docs.sh          # write the files
#   sh scripts/generate-command-docs.sh check    # fail when files are out of date
#
# Needs the staging docker stack with all plugins active. The schema is written
# through the mounted plugins folder. The docs folder is mounted writable.
set -eu
HERE=$(cd "$(dirname "$0")" && pwd)
ROOT=$(cd "$HERE/.." && pwd)
MODE="${1:-write}"
case "$MODE" in
  write|check) ;;
  *) echo "Usage: sh scripts/generate-command-docs.sh [write|check]" >&2; exit 2;;
esac
if [ "$MODE" = write ]; then
  (cd "$ROOT" && docker compose -f docker-compose.staging.yml --profile cli run --rm \
    --user "$(id -u):$(id -g)" \
    -v "$ROOT/docs:/bd-docs-out:rw" -e BD_DOCS_OUT=/bd-docs-out \
    cli wp eval-file /bd-scripts/generate-command-docs.php write --allow-root)
else
  (cd "$ROOT" && docker compose -f docker-compose.staging.yml --profile cli run --rm \
    cli wp eval-file /bd-scripts/generate-command-docs.php check --allow-root)
fi
