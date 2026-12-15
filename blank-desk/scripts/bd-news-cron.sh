#!/usr/bin/env bash
# =============================================================================
# Blank Desk newsdesk — production cron wrapper + systemd failure alert helper
#
# Install as /usr/local/bin/bd-news-cron.sh. See
# docs/architecture/20-local-news-pipeline.md section 8.
#
# Modes:
#   daily                 Run the roster (default when no argument is given).
#   worker <stage>        Run one worker stage (collect|rewrite|publish|any).
#   alert <unit>          Send a systemd OnFailure alert (used by
#                         deploy/systemd/bd-news-alert@.service).
#
# Configuration:
#   Loads /etc/default/bd-news (KEY=VALUE, no shell expansion) unless
#   BD_NEWS_ENV_FILE points at another file. Environment variables supplied by
#   the caller take precedence over the file. See deploy/default/bd-news for
#   the complete list.
#
# Logging:
#   Every line is timestamped in UTC and written to stdout (journald under
#   systemd) and appended to BD_NEWS_LOG_FILE (/var/log/bd-news.log by
#   default). Set BD_NEWS_LOG_FILE= to disable the file.
#
# Failure alerts:
#   A non-zero exit logs an ALERT line and POSTs JSON to
#   BD_NEWS_ALERT_WEBHOOK when set. With no webhook, the alert remains visible
#   in the log/journal. The wrapper exits with the command's exit code.
# =============================================================================
set -uo pipefail

usage() {
  cat <<'EOF'
Usage: bd-news-cron.sh [daily | worker <stage> | alert <unit>]

  daily            Run: wp bd-news run-all --desks=roster --limit=20
                        --concurrency=12 --stagger-ms=30000 --allow-root
                        --path=/var/www/html (default mode).
  worker <stage>   Run: wp bd-news worker --stage=<stage> --idle-timeout=300
                        --allow-root --path=/var/www/html.
  alert <unit>     Log and deliver a failure alert for a failed systemd unit.

Environment: /etc/default/bd-news (override with BD_NEWS_ENV_FILE).
EOF
}

MODE="daily"
STAGE=""
UNIT=""
if [ "$#" -gt 0 ]; then
  case "$1" in
    daily)
      MODE="daily"
      shift
      ;;
    worker)
      MODE="worker"
      shift
      if [ "$#" -lt 1 ]; then
        printf 'bd-news-cron: worker requires a stage (collect|rewrite|publish|any)\n' >&2
        usage >&2
        exit 2
      fi
      STAGE="$1"
      shift
      ;;
    alert)
      MODE="alert"
      shift
      UNIT="${1:-unknown}"
      if [ "$#" -gt 0 ]; then shift; fi
      ;;
    -h|--help)
      usage
      exit 0
      ;;
    *)
      printf 'bd-news-cron: unknown mode: %s\n' "$1" >&2
      usage >&2
      exit 2
      ;;
  esac
  if [ "$#" -gt 0 ]; then
    printf 'bd-news-cron: unexpected argument: %s\n' "$1" >&2
    usage >&2
    exit 2
  fi
fi

# Load KEY=VALUE settings without executing the file. Caller env wins.
load_env_file() {
  local file="$1" line key val
  while IFS= read -r line || [ -n "$line" ]; do
    line="${line%$'\r'}"
    line="${line#"${line%%[![:space:]]*}"}"
    case "$line" in
      ''|'#'*) continue ;;
    esac
    if [[ "$line" != *=* ]]; then
      continue
    fi
    key="${line%%=*}"
    val="${line#*=}"
    key="${key%"${key##*[![:space:]]}"}"
    if [[ ! "$key" =~ ^[A-Za-z_][A-Za-z0-9_]*$ ]]; then
      continue
    fi
    if [ "${#val}" -ge 2 ]; then
      if { [ "${val:0:1}" = '"' ] && [ "${val: -1}" = '"' ]; } || \
         { [ "${val:0:1}" = "'" ] && [ "${val: -1}" = "'" ]; }; then
        val="${val:1:${#val}-2}"
      fi
    fi
    if [ -z "${!key+x}" ]; then
      printf -v "$key" '%s' "$val"
      # shellcheck disable=SC2163 # dynamic variable name from the env file
      export "$key"
    fi
  done < "$file"
}

ENV_FILE="${BD_NEWS_ENV_FILE:-/etc/default/bd-news}"
if [ -n "$ENV_FILE" ] && [ -f "$ENV_FILE" ] && [ -r "$ENV_FILE" ]; then
  load_env_file "$ENV_FILE"
fi

WP_ROOT="${BD_WP_ROOT:-/var/www/html}"
WP_CLI="${BD_NEWS_WP_CLI:-${WP_CLI:-/usr/local/bin/wp}}"
LOG_FILE="${BD_NEWS_LOG_FILE-/var/log/bd-news.log}"
DESKS="${BD_NEWS_DESKS:-roster}"
LIMIT="${BD_NEWS_LIMIT:-20}"
CONCURRENCY="${BD_NEWS_CONCURRENCY:-12}"
STAGGER_MS="${BD_NEWS_STAGGER_MS:-30000}"
WORKER_IDLE="${BD_NEWS_WORKER_IDLE:-300}"
ALERT_WEBHOOK="${BD_NEWS_ALERT_WEBHOOK:-${BD_ALERT_WEBHOOK:-}}"
ALERT_TIMEOUT="${BD_NEWS_ALERT_TIMEOUT:-10}"
HOST_NAME="$(hostname 2>/dev/null || printf 'unknown')"

case "$MODE" in
  worker) SERVICE="worker@${STAGE}" ;;
  alert) SERVICE="alert" ;;
  *) SERVICE="daily" ;;
esac

if ! [[ "$ALERT_TIMEOUT" =~ ^[0-9]+$ ]] || [ "$ALERT_TIMEOUT" -lt 1 ]; then
  ALERT_TIMEOUT=10
fi

if [ -n "$LOG_FILE" ]; then
  if ! ( : >> "$LOG_FILE" ) 2>/dev/null; then
    printf '[%s] [bd-news] [WARN] log file %s is not writable; logging to stdout only\n' \
      "$(date -u '+%Y-%m-%dT%H:%M:%SZ')" "$LOG_FILE" >&2
    LOG_FILE=""
  fi
fi

log_line() {
  local level="$1"
  shift
  local ts line
  ts="$(date -u '+%Y-%m-%dT%H:%M:%SZ')"
  line="[$ts] [$SERVICE] [$level] $*"
  printf '%s\n' "$line"
  if [ -n "$LOG_FILE" ]; then
    printf '%s\n' "$line" >> "$LOG_FILE" 2>/dev/null || true
  fi
}

json_escape() {
  printf '%s' "$1" | tr '\n\r\t' '   ' | sed -e 's/\\/\\\\/g' -e 's/"/\\"/g'
}

validate_uint() {
  [[ "$1" =~ ^[0-9]+$ ]]
}

send_alert() {
  local service="$1" message="$2" exit_code="${3:-unknown}" duration="${4:-}"
  local ts text esc_service esc_message esc_host esc_log esc_text ecode_json payload
  ts="$(date -u '+%Y-%m-%dT%H:%M:%SZ')"
  text="Alert: blank-desk-newsdesk ${service}: ${message} (exit=${exit_code}, host=${HOST_NAME})"
  log_line ALERT "$text"

  if [ -z "$ALERT_WEBHOOK" ]; then
    log_line WARN "BD_NEWS_ALERT_WEBHOOK is not set; failure alert was logged only"
    return 0
  fi
  if ! command -v curl >/dev/null 2>&1; then
    log_line ERROR "failure alert not delivered: curl not found"
    return 1
  fi

  if [[ "$exit_code" =~ ^-?[0-9]+$ ]]; then
    ecode_json="$exit_code"
  else
    ecode_json="null"
  fi
  esc_host="$(json_escape "$HOST_NAME")"
  esc_service="$(json_escape "$service")"
  esc_message="$(json_escape "$message")"
  esc_log="$(json_escape "${LOG_FILE:-journal}")"
  esc_text="$(json_escape "$text")"
  payload=$(printf '{"source":"blank-desk-newsdesk","event":"failure","host":"%s","service":"%s","status":"failed","exit_code":%s,"duration_seconds":"%s","message":"%s","log":"%s","timestamp":"%s","text":"%s","content":"%s"}' \
    "$esc_host" "$esc_service" "$ecode_json" "$(json_escape "$duration")" \
    "$esc_message" "$esc_log" "$ts" "$esc_text" "$esc_text")

  if curl -fsS --max-time "$ALERT_TIMEOUT" \
      -H 'Content-Type: application/json' \
      --data-binary "$payload" \
      "$ALERT_WEBHOOK" >/dev/null 2>&1; then
    log_line INFO "failure alert sent to webhook"
    return 0
  fi
  log_line ERROR "failure alert webhook delivery failed (timeout=${ALERT_TIMEOUT}s)"
  return 1
}

run_logged() {
  local rc line
  "$@" 2>&1 | while IFS= read -r line || [ -n "$line" ]; do
    log_line INFO "$line"
  done
  rc=${PIPESTATUS[0]}
  return "$rc"
}

wp_cli_available() {
  if [[ "$WP_CLI" == */* ]]; then
    [ -x "$WP_CLI" ]
  else
    command -v "$WP_CLI" >/dev/null 2>&1
  fi
}

finish_failure() {
  local service="$1" message="$2" code="$3" duration="${4:-}"
  log_line ERROR "${message} exit=${code} duration=${duration}s"
  send_alert "$service" "$message" "$code" "$duration" || true
  return "$code"
}

run_daily() {
  local start_epoch end_epoch duration day_label=""
  local cmd=()

  if ! validate_uint "$LIMIT" || [ "$LIMIT" -lt 1 ]; then
    finish_failure "bd-news-daily" "invalid BD_NEWS_LIMIT=${LIMIT}" 2 0
    return $?
  fi
  if ! validate_uint "$CONCURRENCY" || [ "$CONCURRENCY" -lt 1 ]; then
    finish_failure "bd-news-daily" "invalid BD_NEWS_CONCURRENCY=${CONCURRENCY}" 2 0
    return $?
  fi
  if ! validate_uint "$STAGGER_MS"; then
    finish_failure "bd-news-daily" "invalid BD_NEWS_STAGGER_MS=${STAGGER_MS}" 2 0
    return $?
  fi
  if [ -n "${BD_NEWS_DAY:-}" ] && [[ ! "${BD_NEWS_DAY}" =~ ^[0-9]{4}-[0-9]{2}-[0-9]{2}$ ]]; then
    finish_failure "bd-news-daily" "invalid BD_NEWS_DAY=${BD_NEWS_DAY} (expected YYYY-MM-DD)" 2 0
    return $?
  fi
  if ! wp_cli_available; then
    finish_failure "bd-news-daily" "WP-CLI is not executable: ${WP_CLI}" 127 0
    return $?
  fi

  if [ -n "${BD_NEWS_DAY:-}" ]; then
    day_label="${BD_NEWS_DAY}"
  else
    day_label="$(date -u '+%F')"
  fi
  cmd=("$WP_CLI" bd-news run-all "--desks=${DESKS}" "--limit=${LIMIT}" \
    "--concurrency=${CONCURRENCY}" "--stagger-ms=${STAGGER_MS}" \
    --allow-root "--path=${WP_ROOT}")
  if [ -n "${BD_NEWS_DAY:-}" ]; then
    cmd+=("--day=${BD_NEWS_DAY}")
  fi

  start_epoch="$(date +%s)"
  log_line INFO "start daily day=${day_label} desks=${DESKS} limit=${LIMIT} concurrency=${CONCURRENCY} stagger_ms=${STAGGER_MS} wp_root=${WP_ROOT} host=${HOST_NAME}"
  run_logged "${cmd[@]}"
  local rc=$?
  end_epoch="$(date +%s)"
  duration=$((end_epoch - start_epoch))
  if [ "$rc" -eq 0 ]; then
    log_line INFO "success daily exit=0 duration=${duration}s"
    return 0
  fi
  finish_failure "bd-news-daily" "daily roster run failed" "$rc" "$duration"
  return $?
}

run_worker() {
  local start_epoch end_epoch duration service="bd-news-worker@${STAGE}"
  local cmd=()

  case "$STAGE" in
    collect|rewrite|publish|any) ;;
    *)
      log_line ERROR "invalid worker stage: ${STAGE} (use collect|rewrite|publish|any)"
      return 2
      ;;
  esac
  if ! validate_uint "$WORKER_IDLE" || [ "$WORKER_IDLE" -lt 1 ]; then
    finish_failure "$service" "invalid BD_NEWS_WORKER_IDLE=${WORKER_IDLE}" 2 0
    return $?
  fi
  if ! wp_cli_available; then
    finish_failure "$service" "WP-CLI is not executable: ${WP_CLI}" 127 0
    return $?
  fi

  cmd=("$WP_CLI" bd-news worker "--stage=${STAGE}" "--idle-timeout=${WORKER_IDLE}" \
    --allow-root "--path=${WP_ROOT}")

  start_epoch="$(date +%s)"
  log_line INFO "start worker stage=${STAGE} idle_timeout=${WORKER_IDLE} wp_root=${WP_ROOT} host=${HOST_NAME}"
  run_logged "${cmd[@]}"
  local rc=$?
  end_epoch="$(date +%s)"
  duration=$((end_epoch - start_epoch))
  if [ "$rc" -eq 0 ]; then
    log_line INFO "success worker stage=${STAGE} exit=0 duration=${duration}s"
    return 0
  fi
  finish_failure "$service" "worker stage=${STAGE} failed" "$rc" "$duration"
  return $?
}

run_alert() {
  local result="${SERVICE_RESULT:-unknown}"
  local exit_code="${EXIT_CODE:-unknown}"
  local exit_status="${EXIT_STATUS:-unknown}"
  local message="systemd unit ${UNIT} failed (SERVICE_RESULT=${result}, EXIT_CODE=${exit_code}, EXIT_STATUS=${exit_status})"
  log_line WARN "systemd failure unit=${UNIT} result=${result} exit_code=${exit_code} exit_status=${exit_status}"
  send_alert "$UNIT" "$message" "$exit_status" ""
  return $?
}

case "$MODE" in
  daily)
    run_daily
    exit $?
    ;;
  worker)
    run_worker
    exit $?
    ;;
  alert)
    run_alert
    exit $?
    ;;
esac
