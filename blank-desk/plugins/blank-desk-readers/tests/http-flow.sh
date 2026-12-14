#!/bin/bash
# Reader flow over real HTTP: register, dashboard, cookie preferences, newsletter
# double opt-in, unsubscribe, and account kept after unsubscribe.
# Run from blank-desk-backoffice/blank-desk:
#   bash plugins/blank-desk-readers/tests/http-flow.sh
# Env: BD_URL (default http://127.0.0.1:8181), BD_COMPOSE (default docker-compose.staging.yml)
set -u
B=${BD_URL:-http://127.0.0.1:8181}
COMPOSE=${BD_COMPOSE:-docker-compose.staging.yml}
JAR=$(mktemp); BODY=$(mktemp); rm -f "$JAR"
fail=0; ok=0
pass() { echo "PASS $1"; ok=$((ok+1)); }
bad()  { echo "FAIL $1 ${2:-}"; fail=$((fail+1)); }
wpcli() { docker compose -f "$COMPOSE" --profile cli run --rm cli --allow-root eval "$1" 2>/dev/null | tr -d '\r' | tail -1; }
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

EMAIL="http.flow.$(date +%s)@example.invalid"
PASSW="readerpass123"

code=$(curl -s -o "$BODY" -w '%{http_code}' -c "$JAR" "$B/account/")
[ "$code" = "200" ] && pass "account-page-200" || bad "account-page-200" "$code"
grep -q 'value="bd_register"' "$BODY" && pass "register-form-present" || bad "register-form-present"
grep -q 'value="bd_login"' "$BODY" && pass "login-form-present" || bad "login-form-present"

N1=$(nonce_for "$BODY" bd_register)
code=$(curl -s -o "$BODY" -w '%{http_code}' -b "$JAR" -c "$JAR" -L \
  --data-urlencode "action=bd_register" --data-urlencode "_wpnonce=$N1" \
  --data-urlencode "bd_email=$EMAIL" --data-urlencode "bd_display_name=HTTP Flow" \
  --data-urlencode "bd_password=$PASSW" --data-urlencode "bd_consent=1" \
  --data-urlencode "bd_theme=2" --data-urlencode "bd_language=it" \
  "$B/wp-admin/admin-post.php")
[ "$code" = "200" ] && pass "register-post-200" || bad "register-post-200" "$code"
grep -q 'data-bd-access="free"' "$BODY" && pass "dashboard-shows-free" || bad "dashboard-shows-free"
grep -q 'data-bd-prefs="2|it"' "$BODY" && pass "registration-saves-prefs" || bad "registration-saves-prefs"
grep -q 'body class="[^"]*bd-theme-2' "$BODY" && pass "cookies-drive-theme-class" || bad "cookies-drive-theme-class"

N2=$(nonce_for "$BODY" bd_prefs)
code=$(curl -s -o "$BODY" -w '%{http_code}' -b "$JAR" -c "$JAR" -L \
  --data-urlencode "action=bd_prefs" --data-urlencode "_wpnonce=$N2" \
  --data-urlencode "bd_theme=3" --data-urlencode "bd_language=fr" --data-urlencode "bd_edition=rome" \
  "$B/wp-admin/admin-post.php")
[ "$code" = "200" ] && pass "prefs-post-200" || bad "prefs-post-200" "$code"
grep -q 'data-bd-prefs="3|fr"' "$BODY" && pass "prefs-saved-and-recalled" || bad "prefs-saved-and-recalled"

# A fresh request with only the cookie must recall theme 3 without any user meta read.
code=$(curl -s -o "$BODY" -w '%{http_code}' -b "$JAR" "$B/account/dashboard/")
grep -q 'data-bd-theme="3"' "$BODY" && pass "cookie-recalled-on-new-request" || bad "cookie-recalled-on-new-request"

N3=$(nonce_for "$BODY" bd_newsletter)
code=$(curl -s -o "$BODY" -w '%{http_code}' -b "$JAR" -c "$JAR" -L \
  --data-urlencode "action=bd_newsletter" --data-urlencode "_wpnonce=$N3" --data-urlencode "bd_language=it" \
  "$B/wp-admin/admin-post.php")
[ "$code" = "200" ] && pass "newsletter-post-200" || bad "newsletter-post-200" "$code"
grep -q 'data-bd-newsletter="pending"' "$BODY" && pass "newsletter-pending" || bad "newsletter-pending"

LINK=$(wpcli 'global $wpdb; $r=$wpdb->get_row("SELECT payload FROM {$wpdb->prefix}bd_jobs WHERE kind=\"newsletter_confirm\" ORDER BY id DESC LIMIT 1",ARRAY_A); $p=json_decode($r["payload"]??"",true); echo $p["link"]??"";')
case "$LINK" in http*) pass "confirm-link-queued" ;; *) bad "confirm-link-queued" "$LINK" ;; esac
curl -s -o "$BODY" "$LINK"
grep -q 'data-bd-newsletter="confirmed"' "$BODY" && pass "newsletter-confirm-http" || bad "newsletter-confirm-http"
UNSUB=$(printf "%s" "$LINK" | sed "s#/account/confirm/#/account/unsubscribe/#")
curl -s -o "$BODY" "$UNSUB"
grep -q 'data-bd-newsletter="unsubscribed"' "$BODY" && pass "newsletter-unsubscribe-http" || bad "newsletter-unsubscribe-http"
state=$(wpcli "echo get_user_by('email','$EMAIL')?'kept':'gone';")
[ "$state" = "kept" ] && pass "account-kept-after-unsubscribe" || bad "account-kept-after-unsubscribe" "$state"

# Paid and not paid over the same dashboard.
paid=$(wpcli "\$u=get_user_by('email','$EMAIL'); bd_apply_entitlement(\$u->ID,'digital','active','cus_http'); echo bd_is_paid(\$u->ID)?'paid':'free';")
[ "$paid" = "paid" ] && pass "entitlement-makes-reader-paid" || bad "entitlement-makes-reader-paid" "$paid"

rm -f "$JAR" "$BODY"
echo ""
echo "$ok passed, $fail failed"
[ "$fail" -eq 0 ] || exit 1
