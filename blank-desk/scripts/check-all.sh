#!/usr/bin/env bash
# check-all.sh — one command, one report, one exit code.
#
# It checks a running desk and the package around it: every plugin, the Hermes AI setup, the settings, the
# doctor, the unit suite, every test suite that prints a passed/failed count, and the release zips. On a VPS it
# works with wp-cli alone; in this repo it uses the docker stack.
#
#   sh scripts/check-all.sh --compose docker-compose.staging.yml     # staging stack of this repo
#   sh scripts/check-all.sh --wp /var/www/html                       # a VPS with wp-cli
#   sh scripts/check-all.sh --compose docker-compose.staging.yml --install   # also a clean-room install
#   sh scripts/check-all.sh --compose docker-compose.staging.yml --both --install   # doctor on both stacks
#
# Options:
#   --wp PATH        WordPress root of a running desk (wp-cli mode)
#   --compose FILE   docker compose file (stack mode)
#   --plugins DIR    plugin folder to scan (default: WordPress wp-content/plugins, or ./plugins)
#   --report FILE    report path (default: reports/check-all-<UTC>.txt)
#   --install        also run install-package.sh in a clean room (stack mode)
#   --both           also run the doctor on the plain stack (stack mode)
#   --no-live        skip the test suites (fast package and settings check)
#
# The report ends with one line per area: WORKING, FAILED or SKIPPED, with the reason.
# Exit code 0 when nothing FAILs. SKIP never fails the run.
set -u

HERE=$(cd "$(dirname "$0")" && pwd)
ROOT=$(cd "$HERE/.." && pwd)
MODE=""; COMPOSE=""; WP_PATH=""; PLUGINS_DIR=""; REPORT=""; DO_INSTALL=0; DO_LIVE=1; BOTH=0
PROJECT="${BD_COMPOSE_PROJECT:-}"   # name a compose project, so a check can use its own stack

while [ $# -gt 0 ]; do
  case "$1" in
    --wp) WP_PATH="${2:-}"; shift 2;;
    --compose) COMPOSE="${2:-}"; shift 2;;
    --plugins) PLUGINS_DIR="${2:-}"; shift 2;;
    --report) REPORT="${2:-}"; shift 2;;
    --install) DO_INSTALL=1; shift;;
    --no-live) DO_LIVE=0; shift;;
    --both) BOTH=1; shift;;
    -h|--help) sed -n '2,27p' "$0"; exit 0;;
    *) echo "Unknown option: $1" >&2; exit 2;;
  esac
done

if [ -n "$COMPOSE" ]; then MODE=compose; elif [ -n "$WP_PATH" ]; then MODE=wp; else
  if [ -f "$ROOT/docker-compose.staging.yml" ]; then MODE=compose; COMPOSE="$ROOT/docker-compose.staging.yml";
  elif command -v wp >/dev/null 2>&1; then MODE=wp; WP_PATH=$(pwd); fi
fi
COMPOSE_DISPLAY="$COMPOSE"
[ -n "$COMPOSE" ] && [ -f "$COMPOSE" ] && COMPOSE="$(cd "$(dirname "$COMPOSE")" && pwd)/$(basename "$COMPOSE")"
[ -n "$PLUGINS_DIR" ] || { if [ "$MODE" = wp ]; then PLUGINS_DIR="$WP_PATH/wp-content/plugins"; else PLUGINS_DIR="$ROOT/plugins"; fi; }
# One gate per stack at a time. Test suites write and restore shared rows (ads, backup
# restore, compat migration), so two gates on the same database make each other fail.
# Wait for the other gate to finish instead of colliding with it.
LOCK_KEY=""
if [ "$MODE" = compose ] && [ -n "$COMPOSE" ]; then LOCK_KEY="$COMPOSE"; elif [ -n "$WP_PATH" ]; then LOCK_KEY="$WP_PATH"; fi
# BusyBox flock (the Alpine wp-cli image) has no -w flag: check for it first and skip the lock there.
if [ -n "$LOCK_KEY" ] && command -v flock >/dev/null 2>&1 && flock -w 0 /dev/null true 2>/dev/null; then
  LOCK_FILE="${TMPDIR:-/tmp}/bd-check-all-$(printf '%s' "$LOCK_KEY" | md5sum | cut -d' ' -f1).lock"
  exec 9>"$LOCK_FILE"
  if ! flock -w 3600 9; then echo "FAIL: another check-all is still running for this stack ($LOCK_KEY)" >&2; exit 2; fi
fi
mkdir -p "$ROOT/reports" 2>/dev/null || true
WANTED="$REPORT"
[ -n "$REPORT" ] || REPORT="$ROOT/reports/check-all-$(date -u +%Y%m%dT%H%M%SZ).txt"
WANTED="${WANTED:-$REPORT}"
if ! : > "$REPORT" 2>/dev/null; then
  REPORT="/tmp/check-all-$(date -u +%Y%m%dT%H%M%SZ).txt"
  : > "$REPORT" 2>/dev/null || { echo "FAIL: cannot write a report to $WANTED or $REPORT" >&2; exit 2; }
  REPORT_NOTE="WARN  the report path $WANTED is not writable here (the user running wp-cli cannot write it). Report moved to $REPORT."
fi

PASS=0; FAIL=0; SKIP=0
WORKS=$(mktemp); BREAKS=$(mktemp); CLEANUP=$(mktemp); AREAS=$(mktemp); HERMES_SC=$(mktemp)
trap 'rm -f "$WORKS" "$BREAKS" "$CLEANUP" "$AREAS" "$HERMES_SC"' EXIT
say(){ printf '%s\n' "$*" | tee -a "$REPORT"; }
ok(){ PASS=$((PASS+1)); say "PASS  $1${2:+ — $2}"; printf '  - %s%s\n' "$1" "${2:+ — $2}" >> "$WORKS"; }
bad(){ FAIL=$((FAIL+1)); say "FAIL  $1${2:+ — $2}"; printf '  - %s%s\n' "$1" "${2:+ — $2}" >> "$BREAKS"; }
skp(){ SKIP=$((SKIP+1)); say "SKIP  $1${2:+ — $2}"; printf '  - %s%s\n' "$1" "${2:+ — $2}" >> "$CLEANUP"; }
area(){ A_F=$FAIL; A_S=$SKIP; say ""; say "== $1 =="; }
# One row per area: FAILED if a line failed, SKIPPED if a line was skipped, else WORKING.
area_end(){
  local name="$1" reason="$2" f s
  f=$((FAIL-A_F)); s=$((SKIP-A_S))
  if [ "$f" -gt 0 ]; then printf 'FAILED|%s|%s\n' "$name" "$reason" >> "$AREAS"
  elif [ "$s" -gt 0 ]; then printf 'SKIPPED|%s|%s\n' "$name" "$reason" >> "$AREAS"
  else printf 'WORKING|%s|%s\n' "$name" "$reason" >> "$AREAS"; fi
}

# One WordPress call, in either mode. Extra flags are passed through.
wp_call(){
  if [ "$MODE" = compose ]; then
    docker compose ${PROJECT:+-p "$PROJECT"} -f "$COMPOSE" run --rm -e BD_SITE_PROBE=http://wp/ ${BD_AI_ENDPOINT:+-e BD_AI_ENDPOINT="$BD_AI_ENDPOINT"} cli wp "$@" --allow-root 2>&1
  else
    ( cd "$WP_PATH" && wp "$@" --allow-root 2>&1 )
  fi
}
# A path the container sees: repo paths become wp-content/plugins/...
rel(){
  local p="$1"
  # Only strip a prefix that is really there. An empty path would match every absolute path.
  if [ -n "$WP_PATH" ] && [ "${p#"$WP_PATH"/}" != "$p" ]; then printf '%s' "${p#"$WP_PATH"/}"; return; fi
  if [ -n "$PLUGINS_DIR" ] && [ "${p#"$PLUGINS_DIR"/}" != "$p" ]; then printf 'wp-content/plugins/%s' "${p#"$PLUGINS_DIR"/}"; return; fi
  printf '%s' "$p"
}

# A path as typed: relative when it sits under the current folder, ~ when under HOME, relative to WP_PATH when set.
disp(){
  local p="$1" cwd
  cwd=$(pwd -P 2>/dev/null || printf '%s' "$PWD")   # PWD can point at the image's folder, not the working one
  if [ -n "$cwd" ] && [ "${p#"$cwd"/}" != "$p" ]; then printf '%s' "${p#"$cwd"/}"; return; fi
  if [ -n "$HOME" ] && [ "${p#"$HOME"/}" != "$p" ]; then printf '~/%s' "${p#"$HOME"/}"; return; fi
  if [ -n "$WP_PATH" ] && [ "$p" = "$WP_PATH" ]; then printf '.'; return; fi
  if [ -n "$WP_PATH" ] && [ "${p#"$WP_PATH"/}" != "$p" ]; then printf '%s' "${p#"$WP_PATH"/}"; return; fi
  printf '%s' "$p"
}

# The tree the check measured: a report that names no tree cannot be compared with a later one.
GIT_SHA=$(git -C "$ROOT" rev-parse --short HEAD 2>/dev/null || true)
GIT_BRANCH=$(git -C "$ROOT" rev-parse --abbrev-ref HEAD 2>/dev/null || true)
GIT_DIRTY=$(git -C "$ROOT" status --porcelain 2>/dev/null | wc -l | tr -d ' ')
# This run rewrites its own report, so that file is always dirty. Leave it out of the count, or every report
# would say "1 uncommitted file(s)" about itself.
REPORT_ABS=$REPORT
case "$REPORT" in /*) ;; *) REPORT_ABS="$ROOT/$REPORT";; esac
case "$REPORT_ABS" in
  "$ROOT"/*)
    # porcelain paths are relative to the git top folder, which can sit above ROOT.
    GIT_PREFIX=$(git -C "$ROOT" rev-parse --show-prefix 2>/dev/null || true)
    REL_REPORT="${GIT_PREFIX}${REPORT_ABS#"$ROOT"/}"
    # Leave out every named report: this run writes one, and a report from a previous run must not make the
    # next report say the tree was dirty.
    GIT_DIRTY=$(git -C "$ROOT" status --porcelain 2>/dev/null \
      | grep -v -F -e " $REL_REPORT" \
      | grep -v -E " ${GIT_PREFIX}reports/check-all-[A-Za-z0-9.-]+\\.txt$" \
      | wc -l | tr -d ' ')
    ;;
esac
# A wp-cli container or a small VPS can have a .git folder and no git binary. Read the ref by hand then,
# so the report still names the commit it measured (the uncommitted count needs git and is left out).
if [ -z "$GIT_SHA" ]; then
  # The .git folder can sit above ROOT (this script lives in a subfolder of the repository).
  GIT_DIR_FOUND=""; GIT_WALK=$ROOT
  while [ -n "$GIT_WALK" ] && [ "$GIT_WALK" != "/" ]; do
    if [ -f "$GIT_WALK/.git/HEAD" ]; then GIT_DIR_FOUND="$GIT_WALK/.git"; break; fi
    GIT_WALK=$(dirname "$GIT_WALK")
  done
fi
if [ -z "$GIT_SHA" ] && [ -n "${GIT_DIR_FOUND:-}" ]; then
  GIT_REF=$(cat "$GIT_DIR_FOUND/HEAD" 2>/dev/null)
  case "$GIT_REF" in
    ref:\ *)
      GIT_BRANCH=$(basename "${GIT_REF#ref: }")
      GIT_RAW=$(cat "$GIT_DIR_FOUND/${GIT_REF#ref: }" 2>/dev/null)
      [ -n "$GIT_RAW" ] || GIT_RAW=$(awk -v r="${GIT_REF#ref: }" '$2==r{print $1; exit}' "$GIT_DIR_FOUND/packed-refs" 2>/dev/null)
      ;;
    *) GIT_RAW=$GIT_REF; GIT_BRANCH="";;
  esac
  [ -n "${GIT_RAW:-}" ] && GIT_SHA=$(printf '%s' "$GIT_RAW" | cut -c1-7)
  GIT_DIRTY=""   # no git here: the count of changed files cannot be known
fi
say "Blank Desk check — $(date -u +%Y-%m-%dT%H:%M:%SZ)"
say "mode: $MODE${COMPOSE_DISPLAY:+ ($(disp "$COMPOSE_DISPLAY"))}${WP_PATH:+ ($WP_PATH)}"
if [ -n "$GIT_SHA" ]; then
  say "tree: $GIT_SHA${GIT_BRANCH:+ on $GIT_BRANCH}${GIT_DIRTY:+, $GIT_DIRTY uncommitted file(s)}"
else
  say "tree: no git checkout beside this script (a packaged install)"
fi
if [ "$MODE" = compose ]; then STACK_LABEL=$(basename "$COMPOSE" .yml); STACK_LABEL="${STACK_LABEL#docker-compose.}"; else STACK_LABEL="wp"; fi
say "plugins: $(disp "$PLUGINS_DIR")"
say "report: $(disp "$REPORT")"
[ -n "${REPORT_NOTE:-}" ] && say "$REPORT_NOTE"

if [ "$MODE" = compose ] && [ -z "$COMPOSE" ]; then echo "No compose file and no --wp given." >&2; exit 2; fi

# ---------- 1. Package, versions and settings ----------
area "1. Package, versions and settings"
SC=$(wp_call eval-file "$(rel "$PLUGINS_DIR/blank-desk-core/install/selfcheck.php")")
N_PKG=0
if [ -n "$SC" ]; then
  while IFS='|' read -r st name detail; do
    [ -n "$st" ] || continue
    case "$name" in
      hermes*) printf '%s|%s|%s\n' "$st" "$name" "$detail" >> "$HERMES_SC";;
      *) N_PKG=$((N_PKG+1)); if [ "$st" = PASS ]; then ok "$name" "$detail"; else bad "$name" "$detail"; fi;;
    esac
  done <<EOF
$(printf '%s\n' "$SC" | grep -E '^(PASS|FAIL)\|')
EOF
  say "self-check: $N_PKG package and setting lines, $(wc -l < "$HERMES_SC" | tr -d ' ') Hermes AI lines (area 4)"
else
  bad "self-check ran" "no output from selfcheck.php"
fi
area_end "package, versions and settings" "plugins, suite version, schema, tables, desks, sections, lists, permalinks, cron, mail, retention"

# ---------- 2. Plugin inventory ----------
area "2. Plugin inventory"
INV=$(wp_call plugin list --format=csv --fields=name,status,version)
N_INV=0
if printf '%s\n' "$INV" | grep -q 'name,status'; then
  while IFS=, read -r pname pstatus pver; do
    case "$pname" in blank-desk-*) ;; *) continue;; esac
    N_INV=$((N_INV+1))
    if [ "$pstatus" = active ]; then ok "plugin $pname" "active, ${pver:-no version}"; else bad "plugin $pname" "${pstatus:-not installed}"; fi
  done <<EOF
$(printf '%s\n' "$INV" | tail -n +2)
EOF
else
  bad "plugin list" "wp plugin list gave no table"
fi
DECL_PLUGINS=$(grep -c '"dir"' "$ROOT/suite.json" 2>/dev/null || echo 0)
if [ "$N_INV" = "$DECL_PLUGINS" ] && [ "$N_INV" -gt 0 ]; then ok "plugin count" "$N_INV reported, $DECL_PLUGINS declared"; else bad "plugin count" "$N_INV reported, $DECL_PLUGINS declared"; fi
area_end "plugin inventory" "$N_INV blank-desk plugins, each listed above"

# ---------- 3. Doctor ----------
area "3. Doctor"
doc_count(){ printf '%s\n' "$1" | grep -c "$2"; }
doc_report(){
  local label="$1" doc="$2"
  if printf '%s\n' "$doc" | grep -q 'DOCTOR_OK'; then
    ok "doctor ($label)" "$(doc_count "$doc" '^PASS') PASS, $(doc_count "$doc" '^WARN') WARN, $(doc_count "$doc" '^FAIL') FAIL"
  else
    bad "doctor ($label)" "$(printf '%s\n' "$doc" | grep '^FAIL' | head -3 | tr '\n' ' ')"
  fi
  printf '%s\n' "$doc" | grep -E '^(FAIL|WARN)' | sed 's/^/      /' >> "$REPORT"
}
DOC=$(wp_call eval-file "$(rel "$PLUGINS_DIR/blank-desk-core/install/doctor.php")")
doc_report "$STACK_LABEL" "$DOC"
area_end "doctor ($STACK_LABEL)" "$(doc_count "$DOC" '^PASS') PASS, $(doc_count "$DOC" '^WARN') WARN, $(doc_count "$DOC" '^FAIL') FAIL"

# ---------- 3c. Suite smoke ----------
area "3c. Suite smoke"
if [ "$MODE" = compose ]; then SMOKE_PATH=/bd-scripts/suite-smoke.php; else SMOKE_PATH="$ROOT/scripts/suite-smoke.php"; fi
if [ -f "$ROOT/scripts/suite-smoke.php" ]; then
  SMOKE=$(wp_call eval-file "$SMOKE_PATH")
  SMLINE=$(printf '%s\n' "$SMOKE" | grep -E '^SUITE_SMOKE pass=[0-9]+ fail=[0-9]+' | tail -1)
  case "$SMLINE" in
    *"fail=0"*) ok "suite smoke" "$SMLINE";;
    *) bad "suite smoke" "${SMLINE:-no SUITE_SMOKE line}: $(printf '%s\n' "$SMOKE" | grep -E '^FAIL' | head -5 | tr '\n' ' ')";;
  esac
else
  skp "suite smoke" "scripts/suite-smoke.php not found"
fi
area_end "suite smoke" "19 submenu checks, top menus, REST OPTIONS/GET under 500, no PHP notices"

if [ "$BOTH" -eq 1 ] && [ "$MODE" = compose ]; then
  area "3b. Doctor on the plain stack"
  # BD_PLAIN_DIR names the plain stack folder for an isolated run (the CI/CD environment uses it).
  if [ -n "${BD_PLAIN_DIR:-}" ]; then PLAIN_DIR="$BD_PLAIN_DIR"; else
    PLAIN_DIR="$ROOT/../wordpress-plain"
    [ -f "$PLAIN_DIR/docker-compose.yml" ] || PLAIN_DIR="$ROOT/../../wordpress-plain"
  fi
  if [ -f "$PLAIN_DIR/docker-compose.yml" ]; then
    DOC2=$( cd "$PLAIN_DIR" && docker compose --profile cli run --rm -e BD_SITE_PROBE=http://wp/ cli wp eval-file wp-content/plugins/blank-desk-core/install/doctor.php --allow-root 2>&1 )
    doc_report "plain" "$DOC2"
    area_end "doctor (plain)" "$(doc_count "$DOC2" '^PASS') PASS, $(doc_count "$DOC2" '^WARN') WARN, $(doc_count "$DOC2" '^FAIL') FAIL"
  else
    skp "doctor (plain)" "no ../wordpress-plain/docker-compose.yml"
    area_end "doctor (plain)" "no plain stack beside this repo"
  fi
fi

# ---------- 4. Hermes AI setup ----------
area "4. Hermes AI setup"
if [ -s "$HERMES_SC" ]; then
  while IFS='|' read -r st name detail; do
    [ -n "$st" ] || continue
    if [ "$st" = PASS ]; then ok "$name" "$detail"; else bad "$name" "$detail"; fi
  done < "$HERMES_SC"
else
  bad "hermes ai setup" "the self-check printed no Hermes AI line"
fi
if [ -n "${BD_AI_ENDPOINT:-}" ]; then
  AE=$(wp_call eval 'if(function_exists("wp_remote_get")){$r=wp_remote_get(getenv("BD_AI_ENDPOINT"),["timeout"=>8]);echo is_wp_error($r)?"FAIL ".$r->get_error_message():"PASS status ".(int)wp_remote_retrieve_response_code($r);}else{echo "FAIL no wp_remote_get";}' | grep -E '^(PASS|FAIL)' | tail -1)
  [ -n "$AE" ] || AE="FAIL no answer from wp eval for BD_AI_ENDPOINT"
  case "$AE" in
    PASS*) ok "hermes ai endpoint" "$AE — ${BD_AI_ENDPOINT}";;
    *) bad "hermes ai endpoint" "$AE — ${BD_AI_ENDPOINT}";;
  esac
else
  ok "hermes ai endpoint" "no external model endpoint configured, by design: the 6 commands run in-process (proved by live-ai.php)"
fi
# Generated command reference, MCP tool list and command catalog must match the schema.
GEN_SCRIPT="$ROOT/scripts/generate-command-docs.php"
if [ -f "$GEN_SCRIPT" ]; then
  if [ "$MODE" = compose ]; then GEN_PATH=/bd-scripts/generate-command-docs.php; else GEN_PATH="$GEN_SCRIPT"; fi
  GEN=$(wp_call eval-file "$GEN_PATH" check)
  GLINE=$(printf '%s\n' "$GEN" | grep -E '^COMMAND_DOCS pass=[0-9]+ fail=[0-9]+' | tail -1)
  case "$GLINE" in
    *"fail=0"*) ok "generated command docs" "$GLINE";;
    *) bad "generated command docs" "${GLINE:-no COMMAND_DOCS line}: $(printf '%s\n' "$GEN" | grep -E '^FAIL' | head -3 | tr '\n' ' ')";;
  esac
else
  skp "generated command docs" "scripts/generate-command-docs.php is not here"
fi
area_end "hermes ai setup" "commands, route, service identity, health payload, anonymous refused, endpoint, generated docs"

# ---------- 3. Unit suite ----------
area "3. Unit suite"
UNIT="$ROOT/tests/run.php"
if [ -f "$UNIT" ] && command -v php >/dev/null 2>&1; then
  U=$(php "$UNIT" 2>&1 | tail -1)
  case "$U" in *", 0 failed"*) ok "unit tests" "$U";; *) bad "unit tests" "$U";; esac
elif [ -f "$UNIT" ] && [ "$MODE" = compose ] && docker image inspect wordpress:php8.3-apache >/dev/null 2>&1; then
  U=$(docker run --rm -v "$ROOT:/src:ro" -w /src wordpress:php8.3-apache php tests/run.php 2>&1 | tail -1)
  case "$U" in *", 0 failed"*) ok "unit tests" "$U";; *) bad "unit tests" "$U";; esac
else
  skp "unit tests" "no php here and tests/run.php is not on this install"
fi
area_end "unit suite" "tests/run.php"

# ---------- 4. Test suites ----------
area "4. Test suites"
# Discovery, not a list: run every test file that prints its own passed/failed count. That is
# plugins/*/tests/*.php (not only live-*.php) plus the root tests/*.php files. tests/run.php is the
# unit suite in area 3 and is not run a second time here.
suite_path(){
  local f="$1"
  if [ "$MODE" = compose ] && [ "${f#"$ROOT/tests"/}" != "$f" ]; then printf '/bd-tests/%s' "$(basename "$f")"; return; fi
  rel "$f"
}
if [ "$DO_LIVE" -eq 1 ]; then
  N=0; TP=0; TF=0
  for f in "$PLUGINS_DIR"/*/tests/*.php "$ROOT"/tests/*.php; do
    [ -f "$f" ] || continue
    if [ "$(dirname "$f")" = "$ROOT/tests" ] && [ "$(basename "$f")" = "run.php" ]; then continue; fi
    # The root copy of the acceptance suite is an older subset of the plugin copy. Skip it, so a stale copy
    # that comes back cannot count those checks twice.
    if [ "$(dirname "$f")" = "$ROOT/tests" ] && [ "$(basename "$f")" = "live-acceptance.php" ] \
        && [ -f "$PLUGINS_DIR/blank-desk-core/tests/live-acceptance.php" ]; then continue; fi
    grep -q 'passed' "$f" || continue
    grep -q 'failed' "$f" || continue
    N=$((N+1))
    case "$f" in
      "$PLUGINS_DIR"/*) name=$(basename "$(dirname "$(dirname "$f")")")/$(basename "$f");;
      *) name=tests/$(basename "$f");;
    esac
    out=$(wp_call eval-file "$(suite_path "$f")")
    line=$(printf '%s\n' "$out" | grep -E '[0-9]+ passed, [0-9]+ failed' | tail -1)
    p=$(printf '%s' "$line" | grep -oE '[0-9]+ passed' | grep -oE '^[0-9]+')
    nf=$(printf '%s' "$line" | grep -oE '[0-9]+ failed' | grep -oE '^[0-9]+')
    [ -n "$p" ] || p=0
    [ -n "$nf" ] || nf=0
    # A suite that printed no count did not pass: count it as one failed suite for the totals.
    [ -z "$line" ] && nf=1
    TP=$((TP+p)); TF=$((TF+nf))
    case "$line" in
      *", 0 failed") ok "$name" "$line";;
      "") bad "$name" "$(printf '%s\n' "$out" | grep -iE 'error|fatal' | head -1)";;
      *) bad "$name" "$line";;
    esac
  done
  if [ "$N" -eq 0 ]; then
    skp "test suites" "no test file that prints a passed/failed count was found"
  elif [ "$TF" -eq 0 ]; then
    ok "suite totals" "$N suites, $TP passed, $TF failed"
  else
    bad "suite totals" "$N suites, $TP passed, $TF failed"
  fi
else
  skp "test suites" "--no-live given"
fi
area_end "live suites" "${N:-0} suites, ${TP:-0} passed, ${TF:-0} failed"

# ---------- 5. Release zips ----------
area "5. Release zips"
DIST="$ROOT/dist"
if [ -d "$DIST" ]; then
  DECL=$(grep -c '"dir"' "$ROOT/suite.json" 2>/dev/null || echo 0)
  ZIPS=$(ls "$DIST"/blank-desk-*.zip 2>/dev/null | wc -l | tr -d ' ')
  CHK=$(cd "$DIST" && sha256sum -c checksums.txt 2>/dev/null | grep -c ': OK')
  [ "$ZIPS" -gt 0 ] && [ "$ZIPS" = "$CHK" ] && ok "zips and checksums" "$ZIPS zips, $CHK OK" || bad "zips and checksums" "$ZIPS zips, $CHK OK"
  [ "$DECL" = "$ZIPS" ] && ok "a zip for every plugin" "$DECL in suite.json, $ZIPS in dist" || bad "a zip for every plugin" "$DECL in suite.json, $ZIPS in dist"
  if grep -q '"query-monitor"' "$ROOT/suite.json" 2>/dev/null || ls "$DIST"/query-monitor*.zip >/dev/null 2>&1 || [ -d "$ROOT/plugins/query-monitor" ]; then
    bad "query-monitor is dev-only" "found in suite.json, plugins or dist"
  else
    ok "query-monitor is dev-only" "absent from suite.json, plugins and dist"
  fi
else
  skp "release zips" "no dist/ beside this script (normal on a VPS)"
fi
area_end "zip build and checksums" "${ZIPS:-0} zips, ${CHK:-0} checksum OK, ${DECL:-0} declared"

# ---------- 6. Clean-room install ----------
area "6. Clean-room install"
ROOM="${BD_ROOM:-checkall-room}"   # BD_ROOM names the clean room, so two runs do not share containers
clean_room_down(){
  docker rm -f "${ROOM}-db" "${ROOM}-wp" "${ROOM}-cron" "${ROOM}-mail" >/dev/null 2>&1 || true
  docker network rm "${ROOM}-net" >/dev/null 2>&1 || true
}
if [ "$MODE" = wp ]; then
  skp "clean-room install" "needs docker and dist/; a wp-cli VPS cannot run it"
elif [ "$DO_INSTALL" -ne 1 ]; then
  skp "clean-room install" "pass --install to run it"
elif [ ! -f "$ROOT/scripts/install-package.sh" ] || [ ! -d "$DIST" ]; then
  skp "clean-room install" "needs scripts/install-package.sh and dist/"
else
  # The clean room has its own ports, so it never takes the ports of the stack under test.
  ROOM_HTTP=${BD_ROOM_HTTP_PORT:-${BD_HTTP_PORT:-8491}}
  ROOM_DB=${BD_ROOM_DB_PORT:-${BD_DB_PORT:-3491}}
  ROOM_MAIL=${BD_ROOM_MAIL_PORT:-${BD_MAIL_PORT:-8431}}
  say "      installing from dist/ alone on port $ROOM_HTTP — this takes a few minutes"
  INSTLOG=$(mktemp)
  if BD_NAME="$ROOM" BD_HTTP_PORT=$ROOM_HTTP BD_DB_PORT=$ROOM_DB BD_MAIL_PORT=$ROOM_MAIL \
      sh "$ROOT/scripts/install-package.sh" "$ROOM" >> "$INSTLOG" 2>&1; then
    ok "clean-room install" "INSTALL_OK from dist/ plus install-package.sh alone"
    SCROOM=$(sh "$ROOT/scripts/install-package.sh" --selfcheck "$ROOM" 2>&1)
    LINE=$(printf '%s\n' "$SCROOM" | grep '^SELFCHECK|' | tail -1)
    # Indent the installer and self-check output: the report's own PASS/FAIL lines stay countable.
    { sed -e "s|$ROOT|.|g" -e "s|$HOME|~|g" -e 's|/tmp/bd-install-[A-Za-z0-9]*|<install-room>|g' "$INSTLOG" | sed 's/^/      /'; printf '%s\n' "$SCROOM" | sed -e 's|/tmp/bd-install-[A-Za-z0-9]*|<install-room>|g' -e 's/^/      /'; } >> "$REPORT"
    case "$LINE" in
      *"fail=0") ok "clean-room self-check" "${LINE:-no SELFCHECK line}";;
      *) bad "clean-room self-check" "${LINE:-no SELFCHECK line}";;
    esac
  else
    bad "clean-room install" "see the report file"
    sed -e "s|$ROOT|.|g" -e "s|$HOME|~|g" -e 's|/tmp/bd-install-[A-Za-z0-9]*|<install-room>|g' "$INSTLOG" | sed 's/^/      /' >> "$REPORT"
  fi
  rm -f "$INSTLOG"
  clean_room_down
fi
area_end "clean-room install" "installs dist/ into an empty stack, then runs the packaged self-check"

# ---------- Summary ----------
area "Summary"
say "PER-AREA SUMMARY"
while IFS='|' read -r ast aname areason; do
  [ -n "$ast" ] || continue
  printf '%-8s %s%s\n' "$ast" "$aname" "${areason:+ — $areason}"
done < "$AREAS" | tee -a "$REPORT"
say ""
say "passed $PASS, failed $FAIL, skipped $SKIP"
if [ "$FAIL" -gt 0 ]; then
  say ""
  say "WHAT FAILS"
  tee -a "$REPORT" < "$BREAKS"
  say ""
  say "WHAT WORKS"
  tee -a "$REPORT" < "$WORKS"
  say ""
  say "CHECK FAILED — $FAIL item(s). Read $(disp "$REPORT")."
  exit 1
fi
say ""
say "WHAT WORKS"
tee -a "$REPORT" < "$WORKS"
if [ -s "$CLEANUP" ]; then
  say ""
  say "NOT CHECKED HERE"
  tee -a "$REPORT" < "$CLEANUP"
fi
say ""
say "CHECK OK — nothing failed. $SKIP item(s) skipped. Full report: $(disp "$REPORT")."
exit 0
