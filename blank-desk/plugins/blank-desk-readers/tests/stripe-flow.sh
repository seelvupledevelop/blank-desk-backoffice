#!/bin/bash
# Stripe test-mode webhook over real HTTP: raw body + Stripe-Signature.
# Checks signature refusal, entitlement, duplicate replay, out-of-order and deletion.
# Run from blank-desk-backoffice/blank-desk with the stack up:
#   bash plugins/blank-desk-readers/tests/stripe-flow.sh
# Env: BD_URL (default http://127.0.0.1:8181), BD_COMPOSE (default docker-compose.staging.yml)
set -u
B=${BD_URL:-http://127.0.0.1:8181}
COMPOSE=${BD_COMPOSE:-docker-compose.staging.yml}
URL="$B/wp-json/blank-desk/v1/webhooks/stripe"
SECRET="whsec_http_flow_secret"
FIX="plugins/blank-desk-core/tests/fixtures/stripe"
TMP=$(mktemp -d)
fail=0; ok=0
pass() { echo "PASS $1"; ok=$((ok+1)); }
bad()  { echo "FAIL $1 ${2:-}"; fail=$((fail+1)); }
wpcli() { docker compose -f "$COMPOSE" --profile cli run --rm cli --allow-root eval "$1" 2>/dev/null | tr -d '\r' | tail -1; }

STAMP=$(date +%s)
CUSTOMER="cus_http_$STAMP"
EMAIL="stripe.http.$STAMP@example.invalid"

# Preserve whatever Stripe settings the install had before this test.
SNAP=$(wpcli 'echo base64_encode(wp_json_encode(["bd_stripe_mode"=>get_option("bd_stripe_mode",null),"bd_stripe_secret_key"=>get_option("bd_stripe_secret_key",null),"bd_stripe_webhook_secret"=>get_option("bd_stripe_webhook_secret",null),"bd_stripe_event_ids"=>get_option("bd_stripe_event_ids",null),"bd_stripe_outcomes"=>get_option("bd_stripe_outcomes",null)]));')
restore_wp() { wpcli "\$s=json_decode(base64_decode('$SNAP'),true); foreach(\$s as \$k=>\$v){ if(\$v===null) delete_option(\$k); else update_option(\$k,\$v,false); }" >/dev/null; }
trap restore_wp EXIT

wpcli "update_option('bd_stripe_webhook_secret','$SECRET',false); update_option('bd_stripe_secret_key','sk_test_http',false); update_option('bd_stripe_mode','test',false); delete_option('bd_stripe_event_ids');" >/dev/null
UID_=$(wpcli "\$u=wp_insert_user(['user_login'=>'stripe.http.$STAMP','user_email'=>'$EMAIL','user_pass'=>wp_generate_password(24,true,true),'role'=>'subscriber','display_name'=>'Stripe HTTP']); if(is_wp_error(\$u)){echo 0;}else{update_user_meta(\$u,'bd_customer','$CUSTOMER');echo \$u;}")
[ "${UID_:-0}" -gt 0 ] && pass "test-user" || bad "test-user" "$UID_"

# payload <fixture> <outfile> [suffix]: set the customer and a unique id
payload() {
  python3 - "$FIX/$1.json" "$2" "$CUSTOMER" "$STAMP" "${3:-}" <<'PY'
import json,sys
src,out,customer,stamp,suffix=sys.argv[1:6]
d=json.load(open(src))
if suffix: d['id']=d['id']+'_'+stamp+'_'+suffix
else: d['id']=d['id']+'_'+stamp
obj=d.get('data',{}).get('object',{})
if 'customer' in obj: obj['customer']=customer
json.dump(d,open(out,'w'),separators=(',',':'))
PY
}
sign() { python3 - "$1" "$SECRET" <<'PY'
import hashlib,hmac,sys,time
body=open(sys.argv[1],'rb').read(); secret=sys.argv[2].encode(); t=int(time.time())
print('t=%d,v1=%s'%(t,hmac.new(secret,b'%d.'%t+body,hashlib.sha256).hexdigest()))
PY
}
post() { # file [signature override]
  local f="$1" sig="${2:-$(sign "$1")}"
  curl -s -o "$TMP/body" -w '%{http_code}' -H "Content-Type: application/json" -H "Stripe-Signature: $sig" --data-binary @"$f" "$URL"
}
meta() { wpcli "echo get_user_meta($UID_,'$1',true);"; }

# 1. checkout
payload checkout.session.completed "$TMP/checkout.json" a
code=$(post "$TMP/checkout.json")
grep -q '"applied":true' "$TMP/body" && pass "checkout-applied" || bad "checkout-applied" "$(head -c 160 "$TMP/body")"
[ "$code" = "200" ] && pass "checkout-200" || bad "checkout-200" "$code"
[ "$(meta bd_plan)" = "digital" ] && pass "checkout-plan-meta" || bad "checkout-plan-meta" "$(meta bd_plan)"
[ "$(meta bd_subscription_status)" = "active" ] && pass "checkout-status-meta" || bad "checkout-status-meta" "$(meta bd_subscription_status)"

# 2. duplicate
code=$(post "$TMP/checkout.json")
grep -q '"replay":true' "$TMP/body" && pass "duplicate-replay" || bad "duplicate-replay" "$(head -c 160 "$TMP/body")"

# 3. bad signature and tampered body
code=$(post "$TMP/checkout.json" "t=$(date +%s),v1=$(printf 'a%.0s' $(seq 1 64))")
[ "$code" = "400" ] && pass "bad-signature-400" || bad "bad-signature-400" "$code"
SIG=$(sign "$TMP/checkout.json")
printf ' ' >> "$TMP/checkout.json"
code=$(post "$TMP/checkout.json" "$SIG")
[ "$code" = "400" ] && pass "tampered-body-400" || bad "tampered-body-400" "$code"

# 4. out-of-order: newer then older
payload subscription.updated.newer "$TMP/newer.json" a
payload subscription.updated.older "$TMP/older.json" b
code=$(post "$TMP/newer.json")
grep -q '"applied":true' "$TMP/body" && [ "$(meta bd_plan)" = "annual" ] && pass "newer-applied" || bad "newer-applied" "$(head -c 160 "$TMP/body")"
code=$(post "$TMP/older.json")
grep -q '"stale":true' "$TMP/body" && [ "$(meta bd_plan)" = "annual" ] && pass "older-stale-ignored" || bad "older-stale-ignored" "$(head -c 160 "$TMP/body")"

# 5. deletion
payload subscription.deleted "$TMP/deleted.json" a
code=$(post "$TMP/deleted.json")
[ "$(meta bd_subscription_status)" = "expired" ] && pass "deleted-expires" || bad "deleted-expires" "$(meta bd_subscription_status)"

# 6. unknown type ignored
payload customer.created.unknown "$TMP/unknown.json" a
code=$(post "$TMP/unknown.json")
grep -q '"ignored":true' "$TMP/body" && pass "unknown-ignored" || bad "unknown-ignored" "$(head -c 160 "$TMP/body")"

# cleanup secrets and local settings
rm -rf "$TMP"
echo ""
echo "$ok passed, $fail failed"
[ "$fail" -eq 0 ] || exit 1
