#!/bin/bash
# Rate limits over real HTTP: lost password (20/60s), registration (10/60s,
# same as login), newsletter (10/60s). Limits must answer rate_limited with a
# clear message and must NOT create accounts.
#
# Run with the stack up:
#   bash plugins/blank-desk-readers/tests/rate-flow.sh
# Env: BD_URL (default http://127.0.0.1:8181)
#      BD_COMPOSE (default docker-compose.staging.yml)
set -u
B=${BD_URL:-http://127.0.0.1:8181}
COMPOSE=${BD_COMPOSE:-docker-compose.staging.yml}
JAR=$(mktemp); BODY=$(mktemp); rm -f "$JAR"
fail=0; ok=0
pass() { echo "PASS $1"; ok=$((ok+1)); }
bad()  { echo "FAIL $1 ${2:-}"; fail=$((fail+1)); }

nonce_for() {
  python3 - "$1" "$2" <<'PY'
import re,sys
h=open(sys.argv[1],encoding='utf-8',errors='ignore').read()
act=h.find('value="%s"'%sys.argv[2]); best=''
for m in re.finditer(r'name="_wpnonce" value="([a-f0-9]+)"',h):
    if m.start()>act and m.start()<act+600: best=m.group(1); break
print(best)
PY
}

# Start with clean buckets so the limits land exactly.
for rk in password_reset register newsletter; do
docker compose -f "$COMPOSE" --profile cli run --rm cli --allow-root eval "global \$wpdb; \$wpdb->query(\"DELETE FROM {\$wpdb->prefix}options WHERE option_name LIKE CONCAT(CHAR(37),'bd_rl_${rk}',CHAR(37))\");" >/dev/null 2>&1
done

code=$(curl -s -o "$BODY" -w '%{http_code}' -c "$JAR" "$B/account/lost-password/")
[ "$code" = "200" ] && pass "lost-page-200" || bad "lost-page-200" "$code"
N=$(nonce_for "$BODY" bd_lost)
[ -n "$N" ] && pass "lost-nonce" || bad "lost-nonce"

target="deskadmin@example.invalid"
first=$(curl -s -o /dev/null -w '%{redirect_url}' -b "$JAR" -c "$JAR" \
  --data-urlencode "action=bd_lost" --data-urlencode "_wpnonce=$N" --data-urlencode "bd_email=$target" \
  "$B/wp-admin/admin-post.php")
case "$first" in *bd_msg=reset_queued*) pass "first-request-queued" ;; *) bad "first-request-queued" "$first" ;; esac

queued=1; limited=0
i=2
while [ "$i" -le 25 ]; do
  loc=$(curl -s -o /dev/null -w '%{redirect_url}' -b "$JAR" -c "$JAR" \
    --data-urlencode "action=bd_lost" --data-urlencode "_wpnonce=$N" --data-urlencode "bd_email=$target" \
    "$B/wp-admin/admin-post.php")
  case "$loc" in
    *bd_msg=reset_queued*) queued=$((queued+1)) ;;
    *bd_msg=rate_limited*) limited=$i; break ;;
  esac
  i=$((i+1))
done
[ "$queued" -ge 10 ] && pass "queued-before-limit" || bad "queued-before-limit" "$queued"
[ "$limited" -gt 0 ] && pass "rate_limited-arrives" || bad "rate_limited-arrives" "after $i attempts"
[ "$limited" -ge 15 ] && pass "limit-not-too-tight" || bad "limit-not-too-tight" "$limited"

# The newsletter form has its own bucket and still works after the reset bucket fills.
rm -f "$JAR"; JAR=$(mktemp)
curl -s -o /dev/null -c "$JAR" "$B/wp-login.php"
curl -s -o /dev/null -b "$JAR" -c "$JAR" \
  --data-urlencode "log=deskadmin" --data-urlencode "pwd=local_test_only" \
  --data-urlencode "wp-submit=Log In" --data-urlencode "testcookie=1" \
  --data-urlencode "redirect_to=$B/account/dashboard/" "$B/wp-login.php"
code=$(curl -s -o "$BODY" -w '%{http_code}' -b "$JAR" -c "$JAR" "$B/account/dashboard/")
[ "$code" = "200" ] && pass "dashboard-200" || bad "dashboard-200" "$code"
N2=$(nonce_for "$BODY" bd_newsletter)
loc=$(curl -s -o /dev/null -w '%{redirect_url}' -b "$JAR" -c "$JAR" \
  --data-urlencode "action=bd_newsletter" --data-urlencode "_wpnonce=$N2" \
  --data-urlencode "bd_email=rate.flow.$$@example.invalid" --data-urlencode "bd_edition=rome" --data-urlencode "bd_language=it" \
  "$B/wp-admin/admin-post.php")
case "$loc" in *bd_msg=newsletter_pending*) pass "newsletter-form-unaffected" ;; *) bad "newsletter-form-unaffected" "$loc" ;; esac

# --- registration: the limit must stop account creation, with a clear message ---
# A fresh jar per attempt keeps the request anonymous, so each post can carry
# a valid nonce. The shared bucket (by IP) fills after 10 attempts in a minute.
reg_page=$(mktemp)
curl -s -o "$reg_page" "$B/account/"
NR=$(nonce_for "$reg_page" bd_register)
[ -n "$NR" ] && pass "register-nonce" || bad "register-nonce"
rm -f "$reg_page"
reg_limited=0; created_early=0
for i in $(seq 1 15); do
  JAR=$(mktemp)
  loc=$(curl -s -o /dev/null -w '%{redirect_url}' -c "$JAR" \
    --data-urlencode "action=bd_register" --data-urlencode "_wpnonce=$NR" \
    --data-urlencode "bd_email=rate.reg.$i.$$@example.invalid" --data-urlencode "bd_password=longenough1" \
    --data-urlencode "bd_display_name=Rate Test" --data-urlencode "bd_consent=1" \
    "$B/wp-admin/admin-post.php")
  rm -f "$JAR" 
  case "$loc" in
    *bd_msg=registered*) created_early=$((created_early+1)) ;;
    *bd_msg=rate_limited*) reg_limited=$i; break ;;
    *) echo "   register attempt $i -> $loc" >&2 ;;
  esac
done
[ "$reg_limited" -gt 0 ] && pass "register-rate_limited-arrives" || bad "register-rate_limited-arrives" "after $i attempts"
[ "$reg_limited" -ge 8 ] && pass "register-limit-not-too-tight" || bad "register-limit-not-too-tight" "$reg_limited"
no_users=$(docker compose -f "$COMPOSE" --profile cli run --rm cli --allow-root eval "echo count(get_users(['search'=>'rate.reg.', 'number'=>100]));" 2>/dev/null | tail -1)
[ "$no_users" = "0" ] && pass "register-limit-creates-no-accounts" || bad "register-limit-creates-no-accounts" "$no_users"
rm -f "$JAR"; JAR=$(mktemp)

# Leave no queued reset mail behind for the next suite.
docker compose -f "$COMPOSE" --profile cli run --rm cli --allow-root eval 'global $wpdb; $wpdb->query("DELETE FROM {$wpdb->prefix}bd_jobs WHERE kind='"'"'password_reset'"'"'");' >/dev/null 2>&1

rm -f "$JAR" "$BODY"
echo ""
echo "$ok passed, $fail failed"
[ "$fail" -eq 0 ] || exit 1
