#!/bin/bash
# End-to-end reader mail flow over real HTTP and a real local mail catcher.
# Register (with newsletter) -> confirmation email in the catcher -> confirm ->
# unsubscribe from the emailed link -> account kept ->
# lost password -> reset email -> follow link -> set new password -> log in.
#
# Run from blank-desk-backoffice/blank-desk with the stack up:
#   bash plugins/blank-desk-readers/tests/mail-flow.sh
# Env: BD_URL (default http://127.0.0.1:8181)
#      BD_MAIL_API (default http://127.0.0.1:8025 - Mailpit web/API port)
#      BD_COMPOSE (default docker-compose.staging.yml)
set -u
B=${BD_URL:-http://127.0.0.1:8181}
API=${BD_MAIL_API:-http://127.0.0.1:8025}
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
# link_for <email> <subject-fragment> <url-fragment>: print first matching link from the newest mail
link_for() {
  python3 - "$API" "$1" "$2" "$3" <<'PY'
import json,sys,time,re,urllib.request
api,email,subject,needle=sys.argv[1:5]
def get(u):
    with urllib.request.urlopen(u,timeout=10) as r: return json.load(r)
for _ in range(20):
    try: msgs=get(api+'/api/v1/messages?limit=100')['messages']
    except Exception: time.sleep(0.5); continue
    for m in msgs:
        to=[t['Address'] for t in (m.get('To') or [])]
        if email in to and subject.lower() in (m.get('Subject') or '').lower():
            msg=get(api+'/api/v1/message/'+m['ID'])
            body=(msg.get('HTML') or '')+'\n'+(msg.get('Text') or '')
            for href in re.findall(r'href="([^"]+)"',body)+re.findall(r'(https?://\S+)',body):
                href=href.replace('&amp;','&').replace('&#038;','&').replace('&#38;','&')
                if needle in href: print(href); sys.exit(0)
            print('NOLINK'); sys.exit(1)
    time.sleep(0.5)
print('NOMAIL'); sys.exit(1)
PY
}
mail_count_for() {
  python3 - "$API" "$1" <<'PY'
import json,sys,urllib.request
api,email=sys.argv[1:3]
with urllib.request.urlopen(api+'/api/v1/messages?limit=100',timeout=10) as r: d=json.load(r)
print(sum(1 for m in d['messages'] if email in [t['Address'] for t in (m.get('To') or [])]))
PY
}

EMAIL="mail.flow.$(date +%s)@example.invalid"
PASSW="readerpass123"; NEWPASS="readerpass456"

# Clear the password-reset rate bucket so the single lost-password post can queue.
docker compose -f "$COMPOSE" --profile cli run --rm cli --allow-root eval "global \$wpdb; \$wpdb->query(\"DELETE FROM {\$wpdb->prefix}options WHERE option_name LIKE CONCAT(CHAR(37),'bd_rl_password_reset',CHAR(37))\");" >/dev/null 2>&1

# Empty inbox so a stale message cannot pass the test.
curl -s -X DELETE "$API/api/v1/messages" >/dev/null || { echo "FAIL mailpit-api $API"; exit 1; }

code=$(curl -s -o "$BODY" -w '%{http_code}' -c "$JAR" "$B/account/")
[ "$code" = "200" ] && pass "account-page-200" || bad "account-page-200" "$code"
N1=$(nonce_for "$BODY" bd_register)
[ -n "$N1" ] && pass "register-nonce" || bad "register-nonce"

code=$(curl -s -o "$BODY" -w '%{http_code}' -b "$JAR" -c "$JAR" -L \
  --data-urlencode "action=bd_register" --data-urlencode "_wpnonce=$N1" \
  --data-urlencode "bd_email=$EMAIL" --data-urlencode "bd_display_name=Mail Flow" \
  --data-urlencode "bd_password=$PASSW" --data-urlencode "bd_consent=1" \
  --data-urlencode "bd_newsletter=1" --data-urlencode "bd_theme=1" --data-urlencode "bd_language=en" \
  "$B/wp-admin/admin-post.php")
[ "$code" = "200" ] && pass "register-post-200" || bad "register-post-200" "$code"
grep -q 'data-bd-access="free"' "$BODY" && pass "dashboard-shows-free" || bad "dashboard-shows-free"
grep -q 'data-bd-newsletter="pending"' "$BODY" && pass "newsletter-pending" || bad "newsletter-pending"

# Mail leaves the queue via the cron worker now: drain before fetching.
wpcli "bd_cron_run();" >/dev/null
CONFIRM=$(link_for "$EMAIL" "Confirm your newsletter" "/account/confirm/")
case "$CONFIRM" in http*) pass "confirmation-email-arrives" ;; *) bad "confirmation-email-arrives" "$CONFIRM" ;; esac
n=$(mail_count_for "$EMAIL"); [ "$n" -ge 1 ] && pass "inbox-has-mail" || bad "inbox-has-mail" "$n"

mailstate=$(wpcli "global \$wpdb; echo \$wpdb->get_var(\$wpdb->prepare(\"SELECT status FROM {\$wpdb->prefix}bd_jobs WHERE kind='newsletter_confirm' AND target=%s ORDER BY id DESC LIMIT 1\",'$EMAIL'));")
[ "$mailstate" = "sent" ] && pass "outbox-row-sent" || bad "outbox-row-sent" "${mailstate:-none}"

curl -s -o "$BODY" "$CONFIRM"
grep -q 'data-bd-newsletter="confirmed"' "$BODY" && pass "confirm-link-works" || bad "confirm-link-works"

UNSUB=$(link_for "$EMAIL" "Confirm your newsletter" "/account/unsubscribe/")
case "$UNSUB" in http*) pass "unsubscribe-link-in-email" ;; *) bad "unsubscribe-link-in-email" "$UNSUB" ;; esac
curl -s -o "$BODY" "$UNSUB"
grep -q 'data-bd-newsletter="unsubscribed"' "$BODY" && pass "unsubscribe-link-works" || bad "unsubscribe-link-works"
state=$(wpcli "echo get_user_by('email','$EMAIL')?'kept':'gone';")
[ "$state" = "kept" ] && pass "account-kept-after-unsubscribe" || bad "account-kept-after-unsubscribe" "$state"

# Lost password: ask on the site, read the mail, follow the link, set a new password, log in.
code=$(curl -s -o "$BODY" -w '%{http_code}' -c "$JAR" "$B/account/lost-password/")
[ "$code" = "200" ] && pass "lost-page-200" || bad "lost-page-200" "$code"
N2=$(nonce_for "$BODY" bd_lost)
code=$(curl -s -o /dev/null -w '%{http_code}' -b "$JAR" -c "$JAR" \
  --data-urlencode "action=bd_lost" --data-urlencode "_wpnonce=$N2" --data-urlencode "bd_email=$EMAIL" \
  "$B/wp-admin/admin-post.php")
[ "$code" = "302" ] && pass "lost-post-302" || bad "lost-post-302" "$code"

wpcli "bd_cron_run();" >/dev/null
RESET=$(link_for "$EMAIL" "Reset your password" "action=rp")
case "$RESET" in http*) pass "reset-email-arrives" ;; *) bad "reset-email-arrives" "$RESET" ;; esac
RP=$(printf "%s" "$RESET" | sed -n 's/.*[?&]key=\([^&]*\).*/\1/p')
[ -n "$RP" ] && pass "reset-link-has-key" || bad "reset-link-has-key"
code=$(curl -s -o "$BODY" -w '%{http_code}' -L -b "$JAR" -c "$JAR" "$RESET")
[ "$code" = "200" ] && pass "reset-page-200" || bad "reset-page-200" "$code"
grep -q 'name="rp_key"' "$BODY" && pass "reset-form-present" || bad "reset-form-present"

code=$(curl -s -o /dev/null -w '%{http_code}' -b "$JAR" -c "$JAR" -L \
  --data-urlencode "rp_key=$RP" --data-urlencode "pass1=$NEWPASS" --data-urlencode "pass2=$NEWPASS" \
  --data-urlencode "wp-submit=Save Password" \
  "$B/wp-login.php?action=resetpass")
[ "$code" = "200" ] && pass "reset-post-200" || bad "reset-post-200" "$code"

rm -f "$JAR"; JAR=$(mktemp)
curl -s -o /dev/null -c "$JAR" "$B/wp-login.php"
code=$(curl -s -o /dev/null -w '%{http_code}' -b "$JAR" -c "$JAR" \
  --data-urlencode "log=$EMAIL" --data-urlencode "pwd=$NEWPASS" \
  --data-urlencode "wp-submit=Log In" --data-urlencode "testcookie=1" \
  --data-urlencode "redirect_to=$B/account/dashboard/" "$B/wp-login.php")
[ "$code" = "302" ] && pass "login-new-password" || bad "login-new-password" "$code"
code=$(curl -s -o "$BODY" -w '%{http_code}' -b "$JAR" "$B/account/dashboard/")
[ "$code" = "200" ] && pass "dashboard-after-new-password" || bad "dashboard-after-new-password" "$code"
grep -q 'Log out' "$BODY" && pass "dashboard-shows-logged-in" || bad "dashboard-shows-logged-in"

rm -f "$JAR" "$BODY"
echo ""
echo "$ok passed, $fail failed"
[ "$fail" -eq 0 ] || exit 1
