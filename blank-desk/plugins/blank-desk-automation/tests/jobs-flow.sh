#!/bin/bash
# GET /blank-desk/v1/jobs/{id} over real HTTP with a real login cookie and REST nonce.
# A chief editor of another desk must get 403 bd_forbidden; a site admin must get 200.
#
# Run from blank-desk-backoffice/blank-desk (or wordpress-plain) with the stack up:
#   bash plugins/blank-desk-automation/tests/jobs-flow.sh
# Env: BD_URL (default http://127.0.0.1:8181)
#      BD_COMPOSE (default docker-compose.staging.yml)
#      BD_ADMIN_USER / BD_ADMIN_PASS (default deskadmin / local_test_only)
set -u
B=${BD_URL:-http://127.0.0.1:8181}
COMPOSE=${BD_COMPOSE:-docker-compose.staging.yml}
ADMIN_USER=${BD_ADMIN_USER:-deskadmin}
ADMIN_PASS=${BD_ADMIN_PASS:-local_test_only}
LOGIN=jobs.chief.test
CHIEF_PASS='JobsFlow!234'
TARGET=jobsflow.test
JAR=$(mktemp); BODY=$(mktemp); rm -f "$JAR"
fail=0; ok=0
pass() { echo "PASS $1 ${2:-}"; ok=$((ok+1)); }
bad()  { echo "FAIL $1 ${2:-}"; fail=$((fail+1)); }
wpcli() { docker compose -f "$COMPOSE" --profile cli run --rm cli --allow-root eval "$1" 2>/dev/null | tr -d '\r' | tail -1; }

# --- setup: one Rome campaign job the Brussels desk cannot see, and a Brussels chief ---
SETUP=$(wpcli 'global $wpdb;
$wpdb->query($wpdb->prepare("DELETE FROM {$wpdb->prefix}bd_jobs WHERE target=%s","'"$TARGET"'"));
$old=get_user_by("login","'"$LOGIN"'");
if($old){ $wpdb->delete($wpdb->prefix."bd_memberships",["user_id"=>$old->ID]); wp_delete_user($old->ID); }
$u=(int)wp_insert_user(["user_login"=>"'"$LOGIN"'","user_email"=>"'"$LOGIN"'@example.invalid","user_pass"=>"'"$CHIEF_PASS"'","role"=>"subscriber"]);
$wpdb->replace($wpdb->prefix."bd_memberships",["user_id"=>$u,"edition"=>"brussels","role"=>"chief_editor","languages"=>wp_json_encode(["it","en"]),"sections"=>wp_json_encode([])]);
$j=(int)bd_queue_job("newsletter","'"$TARGET"'",["edition"=>"rome","language"=>"it","stories"=>[]]);
echo json_encode(["user"=>$u,"job"=>$j]);')
JOB=$(printf '%s' "$SETUP" | python3 -c 'import json,sys;print(json.load(sys.stdin).get("job",0))' 2>/dev/null)
USER_ID=$(printf '%s' "$SETUP" | python3 -c 'import json,sys;print(json.load(sys.stdin).get("user",0))' 2>/dev/null)
[ "${JOB:-0}" -gt 0 ] && pass "setup-job" "id $JOB" || bad "setup-job" "$SETUP"
[ "${USER_ID:-0}" -gt 0 ] && pass "setup-chief" "user $USER_ID" || bad "setup-chief" "$SETUP"

login() { # login <user> <pass> <jar>
  rm -f "$3"; curl -s -o /dev/null -c "$3" "$B/wp-login.php"
  curl -s -o /dev/null -w '%{http_code}' -b "$3" -c "$3" \
    --data-urlencode "log=$1" --data-urlencode "pwd=$2" \
    --data-urlencode "wp-submit=Log In" --data-urlencode "testcookie=1" \
    --data-urlencode "redirect_to=$B/wp-admin/" "$B/wp-login.php"
}
rest_nonce() { # rest_nonce <jar>
  curl -s -b "$1" -c "$1" "$B/wp-admin/admin-ajax.php?action=rest-nonce" | tr -d '[:space:]'
}
get_job() { # get_job <jar> <nonce> -> prints "<status> <body-file>"
  curl -s -o "$BODY" -w '%{http_code}' -b "$1" -c "$1" -H "X-WP-Nonce: $2" \
    "$B/wp-json/blank-desk/v1/jobs/$JOB"
}

# --- another desk's chief: 403 ---
CHIEF_JAR=$(mktemp); rm -f "$CHIEF_JAR"
code=$(login "$LOGIN" "$CHIEF_PASS" "$CHIEF_JAR")
[ "$code" = "302" ] && pass "chief-login-302" || bad "chief-login-302" "$code"
CN=$(rest_nonce "$CHIEF_JAR")
[ -n "$CN" ] && pass "chief-nonce" "${#CN} chars" || bad "chief-nonce"
code=$(get_job "$CHIEF_JAR" "$CN")
[ "$code" = "403" ] && pass "chief-jobs-403" || bad "chief-jobs-403" "$code"
grep -q 'bd_forbidden' "$BODY" && pass "chief-jobs-bd_forbidden" || bad "chief-jobs-bd_forbidden" "$(head -c 160 "$BODY")"

# --- site admin: 200 ---
ADMIN_JAR=$(mktemp); rm -f "$ADMIN_JAR"
code=$(login "$ADMIN_USER" "$ADMIN_PASS" "$ADMIN_JAR")
[ "$code" = "302" ] && pass "admin-login-302" || bad "admin-login-302" "$code"
AN=$(rest_nonce "$ADMIN_JAR")
[ -n "$AN" ] && pass "admin-nonce" "${#AN} chars" || bad "admin-nonce"
code=$(get_job "$ADMIN_JAR" "$AN")
[ "$code" = "200" ] && pass "admin-jobs-200" || bad "admin-jobs-200" "$code $(head -c 160 "$BODY")"
got=$(python3 - "$BODY" <<'PY'
import json,sys
try: d=json.load(open(sys.argv[1],encoding='utf-8'))
except Exception: print('unreadable'); raise SystemExit
print('%s %s'%(d.get('id'),d.get('kind')))
PY
)
[ "$got" = "$JOB newsletter" ] && pass "admin-jobs-id" "$got" || bad "admin-jobs-id" "$got"

# --- cleanup: remove the test job and user, then prove nothing is left ---
LEFT=$(wpcli 'global $wpdb;
$wpdb->query($wpdb->prepare("DELETE FROM {$wpdb->prefix}bd_jobs WHERE target=%s","'"$TARGET"'"));
$u=get_user_by("login","'"$LOGIN"'");
if($u){ $wpdb->delete($wpdb->prefix."bd_memberships",["user_id"=>$u->ID]); wp_delete_user($u->ID); }
$u=get_user_by("login","'"$LOGIN"'");
echo (int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}bd_jobs WHERE target=%s","'"$TARGET"'"))."/".($u?"user-left":"no-user");')
[ "$LEFT" = "0/no-user" ] && pass "cleanup" "$LEFT" || bad "cleanup" "$LEFT"

rm -f "$JAR" "$BODY" "$CHIEF_JAR" "$ADMIN_JAR"
echo ""
echo "$ok passed, $fail failed"
[ "$fail" -eq 0 ] || exit 1
