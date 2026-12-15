#!/bin/bash
# Support (coffee) webhook smoke test over real HTTP: raw body + Stripe-Signature.
# Checks signature refusal, pending->paid, receipt queue, duplicate replay.
# Run from blank-desk-backoffice/blank-desk with the stack up:
#   bash plugins/blank-desk-readers/tests/support-flow.sh
# Env: BD_URL (default http://127.0.0.1:8181), BD_COMPOSE (default docker-compose.staging.yml)
set -u
B=${BD_URL:-http://127.0.0.1:8181}
COMPOSE=${BD_COMPOSE:-docker-compose.staging.yml}
URL="$B/wp-json/blank-desk/v1/webhooks/stripe"
SECRET="whsec_support_flow_secret"
TMP=$(mktemp -d)
fail=0; ok=0
pass() { echo "PASS $1"; ok=$((ok+1)); }
bad()  { echo "FAIL $1 ${2:-}"; fail=$((fail+1)); }
wpcli() { docker compose -f "$COMPOSE" --profile cli run --rm cli --allow-root eval "$1" 2>/dev/null | tr -d '\r' | tail -1; }

STAMP=$(date +%s)
EMAIL="support.http.$STAMP@example.invalid"

# Preserve whatever Stripe/support settings the install had before this test.
SNAP=$(wpcli 'echo base64_encode(wp_json_encode(["bd_stripe_mode"=>get_option("bd_stripe_mode",null),"bd_stripe_secret_key"=>get_option("bd_stripe_secret_key",null),"bd_stripe_webhook_secret"=>get_option("bd_stripe_webhook_secret",null),"bd_stripe_event_ids"=>get_option("bd_stripe_event_ids",null),"bd_stripe_outcomes"=>get_option("bd_stripe_outcomes",null),"bd_support_payments"=>get_option("bd_support_payments",null)]));')
restore_wp() { wpcli "\$s=json_decode(base64_decode('$SNAP'),true); foreach(\$s as \$k=>\$v){ if(\$v===null) delete_option(\$k); else update_option(\$k,\$v,false); }" >/dev/null; }
trap restore_wp EXIT

wpcli "update_option('bd_stripe_webhook_secret','$SECRET',false); update_option('bd_stripe_secret_key','sk_test_support',false); update_option('bd_stripe_mode','test',false); delete_option('bd_stripe_event_ids'); delete_option('bd_support_payments');" >/dev/null

# create pending support record
SID=$(wpcli "\$r=bd_support_create_pending(['email'=>'$EMAIL','name'=>'Supporter $STAMP','amount_cents'=>500,'public'=>false,'message'=>'thanks']); if(is_array(\$r)&&isset(\$r['id'])){echo (int)\$r['id'];}else{echo 0;}")
[ "${SID:-0}" -gt 0 ] && pass "support-pending-created" || bad "support-pending-created" "$SID"

# payload builder
payload() {
  python3 - "$TMP/support.json" "$SID" "$STAMP" <<'PY'
import json,sys
out,sid,stamp=sys.argv[1],sys.argv[2],sys.argv[3]
d={
 "id":"evt_support_"+stamp,
 "object":"event",
 "api_version":"2024-06-20",
 "created":1700000200,
 "livemode":False,
 "type":"checkout.session.completed",
 "data":{"object":{
   "id":"cs_test_support_"+stamp,
   "object":"checkout.session",
   "customer":"cus_support_"+stamp,
   "payment_status":"paid",
   "status":"complete",
   "customer_email": "donor@example.invalid",
   "customer_details":{"email":"donor@example.invalid"},
   "amount_total":500,
   "currency":"usd",
   "payment_intent":"pi_support_"+stamp,
   "metadata":{"bd_type":"support","bd_support_id":str(sid),"bd_tier":"coffee"}
 }}
}
json.dump(d,open(out,'w'),separators=(',',':'))
PY
}
sign() { python3 - "$1" "$SECRET" <<'PY'
import hashlib,hmac,sys,time
body=open(sys.argv[1],'rb').read(); secret=sys.argv[2].encode(); t=int(time.time())
print('t=%d,v1=%s'%(t,hmac.new(secret,b'%d.'%t+body,hashlib.sha256).hexdigest()))
PY
}
post() {
  local f="$1" sig="${2:-$(sign "$1")}"
  curl -s -o "$TMP/body" -w '%{http_code}' -H "Content-Type: application/json" -H "Stripe-Signature: $sig" --data-binary @"$f" "$URL"
}

payload
code=$(post "$TMP/support.json")
grep -q '"ok":true' "$TMP/body" && pass "support-applied" || bad "support-applied" "$(head -c 160 "$TMP/body")"
grep -q "\"support_id\":$SID" "$TMP/body" && pass "support-id-in-response" || bad "support-id-in-response" "$(head -c 160 "$TMP/body")"
[ "$code" = "200" ] && pass "support-200" || bad "support-200" "$code"

# verify paid status
STATUS=$(wpcli "echo (string)(bd_support_get($SID)['status']??'');")
[ "$STATUS" = "paid" ] && pass "support-status-paid" || bad "support-status-paid" "$STATUS"

# verify receipt_sent
RECEIPT=$(wpcli "echo (bd_support_get($SID)['receipt_sent']??false)?'1':'0';")
[ "$RECEIPT" = "1" ] && pass "support-receipt-sent" || bad "support-receipt-sent" "$RECEIPT"

# duplicate replay
code=$(post "$TMP/support.json")
grep -q '"replay":true' "$TMP/body" && pass "support-duplicate-replay" || bad "support-duplicate-replay" "$(head -c 160 "$TMP/body")"

# bad signature
code=$(post "$TMP/support.json" "t=$(date +%s),v1=$(printf 'a%.0s' $(seq 1 64))")
[ "$code" = "400" ] && pass "support-bad-signature-400" || bad "support-bad-signature-400" "$code"

# cleanup
rm -rf "$TMP"
echo ""
echo "$ok passed, $fail failed"
[ "$fail" -eq 0 ] || exit 1
