#!/usr/bin/env bash
# ci-local.sh — the one local CI/CD environment, and the entry point of the GitHub Actions job.
# Rule .rules/ci-cd.md: use only this environment for CI/CD.
#
# Steps:
#   1. scripts/ci-test.sh: the CI/CD file checks
#   2. dev-plugins: download Action Scheduler 4.2.0 and Query Monitor 4.2.0 when missing (gitignored folders)
#   3. staging stack on private ports, then setup-fresh.sh
#   4. plain stack on private ports: fresh WordPress, repo plugins, setup-fresh.sh
#   5. scripts/check-all.sh --compose docker-compose.staging.yml --both --install
#   6. teardown: both stacks, the clean room and the scratch folder removed
#
# A fresh checkout needs no extra token or submodule: the downloads above are public wordpress.org files.
#
# Usage:
#   bash scripts/ci-local.sh [--report FILE] [--work DIR] [--keep] [--dry-run]
#
# Options:
#   --report FILE   report path (default: reports/check-all-ci-<UTC>.txt)
#   --work DIR      scratch folder for the plain stack (default: a new /tmp/bd-ci-* folder)
#   --keep          keep the stacks and the scratch folder after the run
#   --dry-run       print the steps and exit 0; start nothing
#   -h, --help      show this help
#
#
# Exit code: 0 nothing failed, 1 a check failed, 2 bad option or setup error.
set -u

HERE=$(cd "$(dirname "$0")" && pwd)
ROOT=$(cd "$HERE/.." && pwd)
REPORT=""; WORK=""; KEEP=0; DRY=0; WORK_OWNED=0
while [ $# -gt 0 ]; do
  case "$1" in
    --report) REPORT="${2:-}"; shift 2;;
    --work) WORK="${2:-}"; shift 2;;
    --keep) KEEP=1; shift;;
    --dry-run) DRY=1; shift;;
    -h|--help) sed -n '2,25p' "$0"; exit 0;;
    *) echo "Unknown option: $1" >&2; exit 2;;
  esac
done
[ -n "$REPORT" ] || REPORT="$ROOT/reports/check-all-ci-$(date -u +%Y%m%dT%H%M%SZ).txt"

# Private names and ports: a CI run never shares a stack with a developer stack.
STAMP="$(date -u +%Y%m%d%H%M%S)-$$"
PROJECT="bdci-$STAMP"
ROOM="bdci-room-$STAMP"
ROOM_HTTP=18491; ROOM_DB=13491; ROOM_MAIL=18431
export BD_WP_PORT=18181 BD_DB_PORT=13307 BD_MAIL_UI_PORT=18025
PLAIN_WP_PORT=18199; PLAIN_DB_PORT=13308; PLAIN_MAIL_UI_PORT=18026
if [ -z "$WORK" ]; then WORK="${TMPDIR:-/tmp}/bd-ci-$STAMP"; WORK_OWNED=1; fi
PLAIN_DIR="$WORK/bd-ci-plain"

step(){ printf 'CI STEP %s\n' "$*"; }

if [ "$DRY" -eq 1 ]; then
  echo "CI DRY RUN — no stack is started"
  step "ci-test — bash scripts/ci-test.sh"
  step "dev-plugins — ensure Action Scheduler 4.2.0 and Query Monitor 4.2.0 in $ROOT/dev-plugins (downloaded when missing)"
  step "staging-up — docker compose -p $PROJECT -f docker-compose.staging.yml up -d --wait (ports $BD_WP_PORT/$BD_DB_PORT/$BD_MAIL_UI_PORT)"
  step "staging-setup — /bd-scripts/setup-fresh.sh in the cli container"
  step "staging-uploads — create a writable wp-content/uploads folder"
  step "plain-setup — fresh WordPress + repo plugins in $PLAIN_DIR (ports $PLAIN_WP_PORT/$PLAIN_DB_PORT/$PLAIN_MAIL_UI_PORT)"
  step "gate — bash scripts/check-all.sh --compose docker-compose.staging.yml --both --install --report $REPORT"
  step "teardown — both stacks, clean room $ROOM and scratch folder $WORK removed"
  exit 0
fi

teardown(){
  if [ "$KEEP" -eq 1 ]; then echo "CI KEEP — stacks and $WORK are left running"; return 0; fi
  ( cd "$ROOT" && docker compose -p "$PROJECT" -f docker-compose.staging.yml down -v --remove-orphans >/dev/null 2>&1 ) || true
  if [ -f "$PLAIN_DIR/docker-compose.yml" ]; then
    ( cd "$PLAIN_DIR" && docker compose down -v --remove-orphans >/dev/null 2>&1 ) || true
  fi
  docker rm -f "${ROOM}-db" "${ROOM}-wp" "${ROOM}-cron" "${ROOM}-mail" >/dev/null 2>&1 || true
  docker network rm "${ROOM}-net" >/dev/null 2>&1 || true
  if [ "$WORK_OWNED" -eq 1 ] && [ -d "$WORK" ]; then rm -rf "$WORK" 2>/dev/null || true; fi
}
trap teardown EXIT
die(){ echo "FAIL: $*" >&2; exit 2; }

# One local CI/CD run at a time, so the private ports and names stay private.
if command -v flock >/dev/null 2>&1 && flock -w 0 /dev/null true 2>/dev/null; then
  exec 8>"${TMPDIR:-/tmp}/bd-ci-local.lock"
  flock -w 3600 8 || die "another ci-local run is still running"
fi

command -v docker >/dev/null 2>&1 || die "docker is not installed"
docker compose version >/dev/null 2>&1 || die "docker compose is not available"
command -v curl >/dev/null 2>&1 || die "curl is not installed"
command -v unzip >/dev/null 2>&1 || die "unzip is not installed"

# ---------- 1. CI/CD tests ----------
step "ci-test — bash scripts/ci-test.sh"
bash "$ROOT/scripts/ci-test.sh" || { echo "CI FAILED — the CI/CD tests failed" >&2; exit 1; }

# ---------- 2. Dev-only plugins (gitignored, so a fresh checkout has none) ----------
step "dev-plugins — ensure Action Scheduler 4.2.0 and Query Monitor 4.2.0 in $ROOT/dev-plugins"
mkdir -p "$ROOT/dev-plugins" || die "cannot create $ROOT/dev-plugins"
for spec in \
  "action-scheduler:action-scheduler.php:https://downloads.wordpress.org/plugin/action-scheduler.4.2.0.zip" \
  "query-monitor:query-monitor.php:https://downloads.wordpress.org/plugin/query-monitor.4.2.0.zip"; do
  slug=${spec%%:*}; rest=${spec#*:}; main=${rest%%:*}; url=${rest#*:}
  if [ ! -f "$ROOT/dev-plugins/$slug/$main" ]; then
    ZIPPATH="${TMPDIR:-/tmp}/bd-ci-$STAMP-$slug.zip"
    curl -fsSL -o "$ZIPPATH" "$url" || die "cannot download dev plugin $slug 4.2.0 ($url)"
    unzip -qo "$ZIPPATH" -d "$ROOT/dev-plugins" || die "cannot unpack dev plugin $slug"
    rm -f "$ZIPPATH"
    [ -f "$ROOT/dev-plugins/$slug/$main" ] || die "dev plugin $slug unpacked without $main"
  fi
done

# ---------- 3. Staging stack ----------
step "staging-up — ports $BD_WP_PORT/$BD_DB_PORT/$BD_MAIL_UI_PORT, project $PROJECT"
( cd "$ROOT" && docker compose -p "$PROJECT" -f docker-compose.staging.yml up -d --wait ) || die "staging stack did not start"
step "staging-setup — setup-fresh.sh"
( cd "$ROOT" && docker compose -p "$PROJECT" -f docker-compose.staging.yml --profile cli run --rm --entrypoint sh cli /bd-scripts/setup-fresh.sh ) || die "staging setup failed"
# A fresh stack has no uploads folder yet; the live suites write media probes there.
step "staging-uploads — create a writable wp-content/uploads folder"
( cd "$ROOT" && docker compose -p "$PROJECT" -f docker-compose.staging.yml --profile cli run --rm -u 0 --entrypoint sh cli -c 'mkdir -p /var/www/html/wp-content/uploads && chmod 777 /var/www/html/wp-content/uploads' ) || die "cannot prepare staging uploads"

# ---------- 4. Plain stack ----------
step "plain-setup — fresh WordPress + repo plugins in $PLAIN_DIR"
mkdir -p "$PLAIN_DIR/wordpress/wp-content/plugins" || die "cannot create $PLAIN_DIR"
if [ ! -f "$PLAIN_DIR/wordpress/index.php" ]; then
  TAR="$WORK/wordpress.tar.gz"
  SRC_TAR="$ROOT/../../wordpress-plain/wordpress.tar.gz"
  if [ -f "$SRC_TAR" ]; then cp "$SRC_TAR" "$TAR" || die "cannot copy the WordPress tarball";
  else curl -fsSL -o "$TAR" https://wordpress.org/latest.tar.gz || die "cannot download the WordPress core"; fi
  tar -xzf "$TAR" --strip-components=1 -C "$PLAIN_DIR/wordpress" || die "cannot unpack the WordPress core"
fi
for d in "$ROOT"/plugins/blank-desk-*; do
  [ -d "$d" ] || continue
  n=$(basename "$d")
  mkdir -p "$PLAIN_DIR/wordpress/wp-content/plugins/$n"
  cp -a "$d/." "$PLAIN_DIR/wordpress/wp-content/plugins/$n/" || die "cannot copy plugin $n"
done
chmod -R a+rwX "$PLAIN_DIR/wordpress" 2>/dev/null || true
cat > "$PLAIN_DIR/docker-compose.yml" <<YAML
services:
  db:
    image: mariadb:11
    environment:
      MARIADB_DATABASE: plain
      MARIADB_USER: plain
      MARIADB_PASSWORD: plain_local
      MARIADB_ROOT_PASSWORD: root_local
    ports: ["127.0.0.1:$PLAIN_DB_PORT:3306"]
    healthcheck: {test: ["CMD", "healthcheck.sh", "--connect", "--innodb_initialized"], interval: 5s, retries: 40}
  mail:
    image: axllent/mailpit:latest
    ports: ["127.0.0.1:$PLAIN_MAIL_UI_PORT:8025"]
    environment:
      MP_MAX_MESSAGES: 500
      MP_SMTP_AUTH_ACCEPT_ANY: 1
      MP_SMTP_AUTH_ALLOW_INSECURE: 1
  wp:
    image: wordpress:php8.3-apache
    depends_on:
      db: {condition: service_healthy}
      mail: {condition: service_started}
    healthcheck: {test: ["CMD", "php", "-r", "exit(@fsockopen('127.0.0.1',80)?0:1);"], interval: 5s, retries: 30}
    ports: ["127.0.0.1:$PLAIN_WP_PORT:80"]
    environment:
      WORDPRESS_DB_HOST: "db:3306"
      WORDPRESS_DB_NAME: plain
      WORDPRESS_DB_USER: plain
      WORDPRESS_DB_PASSWORD: plain_local
      WORDPRESS_CONFIG_EXTRA: "define('WP_DEBUG', false); define('DISALLOW_FILE_EDIT', true);"
      BD_MAIL_HOST: "mail"
      BD_MAIL_PORT: "1025"
      BD_MAIL_ENCRYPTION: none
      BD_MAIL_FROM: "newsroom@example.invalid"
      BD_MAIL_FROM_NAME: "Eclectic Edition"
    volumes:
      - type: bind
        source: "$PLAIN_DIR/wordpress"
        target: /var/www/html
      - type: bind
        source: "$ROOT/docs"
        target: /bd-docs
        read_only: true
  cli:
    image: wordpress:cli-php8.3
    profiles: ["cli"]
    depends_on: [wp]
    environment:
      WORDPRESS_DB_HOST: "db:3306"
      WORDPRESS_DB_NAME: plain
      WORDPRESS_DB_USER: plain
      WORDPRESS_DB_PASSWORD: plain_local
      BD_SITE_URL: "http://127.0.0.1:$PLAIN_WP_PORT"
      BD_SITE_PROBE: "http://wp/"
      BD_MAIL_HOST: "mail"
      BD_MAIL_PORT: "1025"
      BD_MAIL_ENCRYPTION: none
      BD_MAIL_FROM: "newsroom@example.invalid"
      BD_MAIL_FROM_NAME: "Eclectic Edition"
    volumes:
      - type: bind
        source: "$PLAIN_DIR/wordpress"
        target: /var/www/html
      - type: bind
        source: "$ROOT/docs"
        target: /bd-docs
        read_only: true
      - type: bind
        source: "$ROOT/scripts"
        target: /bd-ci-scripts
        read_only: true
    working_dir: /var/www/html
YAML
( cd "$PLAIN_DIR" && docker compose up -d --wait ) || die "plain stack did not start"
( cd "$PLAIN_DIR" && docker compose --profile cli run --rm --entrypoint sh cli /bd-ci-scripts/setup-fresh.sh ) || die "plain setup failed"

# ---------- 5. The gate ----------
step "gate — check-all --both --install"
( cd "$ROOT" && \
  BD_COMPOSE_PROJECT="$PROJECT" BD_PLAIN_DIR="$PLAIN_DIR" \
  BD_ROOM="$ROOM" BD_ROOM_HTTP_PORT="$ROOM_HTTP" BD_ROOM_DB_PORT="$ROOM_DB" BD_ROOM_MAIL_PORT="$ROOM_MAIL" \
  bash scripts/check-all.sh --compose docker-compose.staging.yml --both --install --report "$REPORT" )
RC=$?
if [ "$RC" -eq 0 ]; then echo "CI OK — report: $REPORT"; else echo "CI FAILED — report: $REPORT"; fi
exit "$RC"
