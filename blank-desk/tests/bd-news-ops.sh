#!/usr/bin/env bash
# Offline checks for the production newsdesk units and cron wrapper.
# Run from the repo root: bash tests/bd-news-ops.sh
set -uo pipefail

ROOT="$(cd "$(dirname "$0")/.." && pwd)"
FAIL=0
PASS=0
ok() { PASS=$((PASS+1)); printf 'PASS %s\n' "$1"; }
bad() { FAIL=$((FAIL+1)); printf 'FAIL %s\n' "$1" >&2; }
check() { if eval "$2"; then ok "$1"; else bad "$1"; fi; }

T="$(mktemp -d)"
HPID=""
cleanup() {
  if [ -n "$HPID" ]; then kill "$HPID" 2>/dev/null || true; wait "$HPID" 2>/dev/null || true; fi
  rm -rf "$T"
}
trap cleanup EXIT

for f in \
  deploy/systemd/bd-news-worker@.service \
  deploy/systemd/bd-news-daily.service \
  deploy/systemd/bd-news-daily.timer \
  deploy/systemd/bd-news-alert@.service \
  deploy/default/bd-news \
  deploy/cron/bd-news \
  deploy/logrotate/bd-news \
  scripts/bd-news-cron.sh; do
  check "file-exists:$f" "[ -f '$ROOT/$f' ]"
done

check "worker-unit-restart-always" "grep -q '^Restart=always$' '$ROOT/deploy/systemd/bd-news-worker@.service'"
check "worker-unit-stage-and-idle" "grep -q 'bd-news worker --stage=%i --idle-timeout=300 --allow-root --path=/var/www/html' '$ROOT/deploy/systemd/bd-news-worker@.service'"
check "worker-unit-alert-and-journal" "grep -q '^OnFailure=bd-news-alert@%N.service$' '$ROOT/deploy/systemd/bd-news-worker@.service' && grep -q '^StandardOutput=journal$' '$ROOT/deploy/systemd/bd-news-worker@.service'"
check "daily-unit-run-all-and-timeout" "grep -q 'bd-news run-all --desks=roster --limit=20 --concurrency=12 --stagger-ms=30000 --allow-root --path=/var/www/html' '$ROOT/deploy/systemd/bd-news-daily.service' && grep -q '^TimeoutStartSec=2h$' '$ROOT/deploy/systemd/bd-news-daily.service'"
check "daily-unit-alert" "grep -q '^OnFailure=bd-news-alert@%N.service$' '$ROOT/deploy/systemd/bd-news-daily.service'"
check "timer-schedule-persistent" "grep -q '^OnCalendar=\\*-\\*-\\* 05:00:00$' '$ROOT/deploy/systemd/bd-news-daily.timer' && grep -q '^Persistent=true$' '$ROOT/deploy/systemd/bd-news-daily.timer'"
check "alert-unit-uses-wrapper" "grep -q '^ExecStart=/usr/local/bin/bd-news-cron.sh alert %i$' '$ROOT/deploy/systemd/bd-news-alert@.service'"
check "cron-entry-uses-wrapper" "grep -q '^0 5 \\* \\* \\* www-data /usr/local/bin/bd-news-cron.sh daily$' '$ROOT/deploy/cron/bd-news'"
check "wrapper-syntax" "bash -n '$ROOT/scripts/bd-news-cron.sh'"

if command -v systemd-analyze >/dev/null 2>&1; then
  mkdir -p "$T/units"
  cp "$ROOT"/deploy/systemd/*.service "$ROOT"/deploy/systemd/*.timer "$T/units/"
  sed -i 's#/usr/local/bin/wp#/bin/true#g; s#/usr/local/bin/bd-news-cron.sh#/bin/true#g' "$T"/units/*.service
  if systemd-analyze verify --man=no "$T"/units/bd-news-worker@.service "$T"/units/bd-news-daily.service "$T"/units/bd-news-daily.timer "$T"/units/bd-news-alert@.service >"$T/verify.out" 2>&1; then
    ok "systemd-analyze-verify"
  else
    bad "systemd-analyze-verify"; cat "$T/verify.out" >&2
  fi
else
  echo "SKIP systemd-analyze verification (systemd-analyze not installed)"
fi

cat > "$T/fake-wp" <<'EOF'
#!/usr/bin/env bash
printf '%s\n' "$*" >> "$FAKE_WP_ARGS"
echo "fake-wp stdout"
echo "fake-wp stderr" >&2
exit "${FAKE_WP_EXIT:-0}"
EOF
chmod +x "$T/fake-wp"

PORT="$(python3 -c 'import socket;s=socket.socket();s.bind(("127.0.0.1",0));print(s.getsockname()[1]);s.close()')"
cat > "$T/webhook.py" <<'PY'
import http.server, sys
class H(http.server.BaseHTTPRequestHandler):
    def do_POST(self):
        n=int(self.headers.get('Content-Length','0'))
        body=self.rfile.read(n).decode('utf-8','replace')
        with open(sys.argv[2],'a') as f: f.write(body+'\n')
        self.send_response(204); self.end_headers()
    def log_message(self,*a): pass
http.server.HTTPServer(('127.0.0.1',int(sys.argv[1])),H).serve_forever()
PY
python3 "$T/webhook.py" "$PORT" "$T/hook.jsonl" &
HPID=$!
for _ in 1 2 3 4 5 6 7 8 9 10; do
  [ -s "$T/hook.jsonl" ] && break
  python3 -c "import socket,sys; s=socket.socket(); s.settimeout(0.2); sys.exit(0 if s.connect_ex(('127.0.0.1',int(sys.argv[1])))==0 else 1)" "$PORT" 2>/dev/null && break
  sleep 0.1
done

export FAKE_WP_ARGS="$T/args.txt"
export BD_NEWS_ENV_FILE=/dev/null
export BD_NEWS_LOG_FILE="$T/bd-news.log"
export BD_NEWS_WP_CLI="$T/fake-wp"
export BD_WP_ROOT=/var/www/html
export BD_NEWS_ALERT_WEBHOOK="http://127.0.0.1:$PORT/alert"
export BD_NEWS_ALERT_TIMEOUT=3

FAKE_WP_EXIT=0 "$ROOT/scripts/bd-news-cron.sh" daily >"$T/ok.out" 2>&1
RC=$?
check "wrapper-daily-exit-0" "[ $RC -eq 0 ]"
check "wrapper-daily-args" "grep -qx 'bd-news run-all --desks=roster --limit=20 --concurrency=12 --stagger-ms=30000 --allow-root --path=/var/www/html' '$T/args.txt'"
check "wrapper-logs-timestamped-file" "grep -q '^\\[[0-9T:-]*Z\\] \\[daily\\] \\[INFO\\] start daily' '$T/bd-news.log' && grep -q 'fake-wp stderr' '$T/bd-news.log'"
check "wrapper-success-no-webhook" "[ ! -s '$T/hook.jsonl' ]"

FAKE_WP_EXIT=2 "$ROOT/scripts/bd-news-cron.sh" daily >"$T/fail.out" 2>&1
RC=$?
sleep 0.3
check "wrapper-failure-keeps-exit-2" "[ $RC -eq 2 ]"
check "wrapper-failure-logs-alert" "grep -q '\\[ALERT\\]' '$T/bd-news.log'"
check "wrapper-failure-posts-webhook" "[ -s '$T/hook.jsonl' ]"
check "wrapper-webhook-valid-json-fields" "python3 -c 'import json,sys; p=json.loads(open(sys.argv[1]).read().splitlines()[-1]); assert p[\"service\"]==\"bd-news-daily\" and p[\"exit_code\"]==2 and p[\"text\"] and p[\"content\"] and p[\"status\"]==\"failed\"' '$T/hook.jsonl'"

FAKE_WP_EXIT=0 "$ROOT/scripts/bd-news-cron.sh" worker rewrite >"$T/worker.out" 2>&1
RC=$?
check "wrapper-worker-exit-0" "[ $RC -eq 0 ] && grep -qx 'bd-news worker --stage=rewrite --idle-timeout=300 --allow-root --path=/var/www/html' '$T/args.txt'"

SERVICE_RESULT=exit-code EXIT_CODE=exited EXIT_STATUS=2 "$ROOT/scripts/bd-news-cron.sh" alert bd-news-daily >"$T/alert.out" 2>&1
RC=$?
sleep 0.3
check "wrapper-alert-mode" "[ $RC -eq 0 ] && grep -q 'systemd failure unit=bd-news-daily' '$T/alert.out' && grep -q 'systemd failure unit=bd-news-daily' '$T/bd-news.log'"
check "wrapper-alert-mode-webhook-service" "python3 -c 'import json,sys; p=json.loads(open(sys.argv[1]).read().splitlines()[-1]); assert p[\"service\"]==\"bd-news-daily\" and p[\"exit_code\"]==2 and \"systemd unit bd-news-daily failed\" in p[\"message\"]' '$T/hook.jsonl'"

unset BD_NEWS_ALERT_WEBHOOK
FAKE_WP_EXIT=2 "$ROOT/scripts/bd-news-cron.sh" daily >"$T/no-hook.out" 2>&1
RC=$?
check "wrapper-no-webhook-logs-only" "[ $RC -eq 2 ] && grep -q 'BD_NEWS_ALERT_WEBHOOK is not set' '$T/no-hook.out'"

printf '\n%d passed, %d failed\n' "$PASS" "$FAIL"
[ "$FAIL" -eq 0 ]
