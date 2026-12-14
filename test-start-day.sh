#!/usr/bin/env bash
#
# Test the start-day rule of change-readers with signed provider events.
#
# The rule: a subscription starts on the day the money arrived (the paid time
# of the invoice, else the day the invoice was written), never on the day the
# message reached the site. A future day is clamped to now. A repeat of the same
# event changes nothing. The first charge is not a renewal. A later invoice is
# one renewal and keeps the first start day.
#
# The script sends events to the running site the same way Stripe does: a JSON
# body and a Stripe-Signature header signed with the webhook secret that the
# plugin stores. It reads the record back with WP-CLI, prints PASS or FAIL for
# each case, and removes its test records at the end (also when it fails).
#
# Run it from this folder:
#
#     ./test-start-day.sh
#
# The site must run in Docker. Defaults fit the :8200 test site; override with
# environment variables if your names differ:
#
#     SITE=http://127.0.0.1:8200
#     WP_VOLUME=blank-eclectic_wp_blank
#     DOCKER_NETWORK=blank-eclectic_default
#     DB_HOST=db-blank:3306 DB_NAME=blank DB_USER=blank DB_PASS=blank_local_only
#     WP_IMAGE=wordpress:cli-php8.3
#
# The test never touches a real address: every record it makes starts with
# "startday.test.". It does not need a Stripe key and moves no money.

set -u

SITE="${SITE:-http://127.0.0.1:8200}"
WP_VOLUME="${WP_VOLUME:-blank-eclectic_wp_blank}"
DOCKER_NETWORK="${DOCKER_NETWORK:-blank-eclectic_default}"
DB_HOST="${DB_HOST:-db-blank:3306}"
DB_NAME="${DB_NAME:-blank}"
DB_USER="${DB_USER:-blank}"
DB_PASS="${DB_PASS:-blank_local_only}"
WP_IMAGE="${WP_IMAGE:-wordpress:cli-php8.3}"
PREFIX="startday.test."

fail=0

say()  { printf '%s\n' "$1"; }
pass() { printf 'PASS  %s\n' "$1"; }
bad()  { printf 'FAIL  %s\n' "$1"; fail=1; }

wp_eval() {
	docker run --rm --network "$DOCKER_NETWORK" \
		-e WORDPRESS_DB_HOST="$DB_HOST" \
		-e WORDPRESS_DB_NAME="$DB_NAME" \
		-e WORDPRESS_DB_USER="$DB_USER" \
		-e WORDPRESS_DB_PASSWORD="$DB_PASS" \
		-v "$WP_VOLUME:/var/www/html" \
		"$WP_IMAGE" wp --path=/var/www/html --allow-root eval "$1" 2>/dev/null | tail -n 1
}

cleanup() {
	wp_eval '
		if ( ! function_exists( "ChangeReaders\\subscriptions_change" ) ) { return; }
		\ChangeReaders\subscriptions_change(
			static function ( array $list ) {
				foreach ( array_keys( $list ) as $key ) {
					if ( 0 === strpos( (string) $key, "'"$PREFIX"'" ) ) {
						unset( $list[ $key ] );
					}
				}
				return $list;
			}
		);
		$log = get_option( "cikk_log", array() );
		if ( is_array( $log ) ) {
			$log = array_values( array_filter( $log, static function ( $row ) { return false === strpos( (string) json_encode( $row ), "'"$PREFIX"'" ); } ) );
			update_option( "cikk_log", $log, false );
		}
	' >/dev/null
}

# Send a signed event and print the answer of the site.
send_event() {
	python3 - "$SITE" "$SECRET" "$@" <<'PY'
import hashlib, hmac, json, sys, time, urllib.request

site, secret, kind = sys.argv[1], sys.argv[2], sys.argv[3]
args = sys.argv[4:]

if kind == "invoice":
	eid, email, plan, sub, invoice_id, paid_at, created, end, amount = args
	obj = {
		"id": invoice_id,
		"object": "invoice",
		"subscription": sub,
		"amount_paid": int(amount),
		"currency": "eur",
		"created": int(created),
		"metadata": {"email": email, "plan": plan},
		"lines": {"data": [{"period": {"end": int(end)}}]},
	}
	if int(paid_at) > 0:
		obj["status_transitions"] = {"paid_at": int(paid_at)}
else:
	eid, email, plan, session, sub = args
	obj = {
		"id": session,
		"object": "checkout.session",
		"payment_status": "paid",
		"amount_total": 600,
		"currency": "eur",
		"subscription": sub,
		"customer_details": {"email": email},
		"metadata": {"email": email, "plan": plan},
	}

event = {"id": eid, "type": "invoice.paid" if kind == "invoice" else "checkout.session.completed", "data": {"object": obj}}
payload = json.dumps(event, separators=(",", ":"))
stamp = str(int(time.time()))
sign = hmac.new(secret.encode(), (stamp + "." + payload).encode(), hashlib.sha256).hexdigest()

request = urllib.request.Request(
	site.rstrip("/") + "/wp-admin/admin-post.php?action=change_payment_webhook",
	data=payload.encode(),
	headers={"Content-Type": "application/json", "Stripe-Signature": "t=" + stamp + ",v1=" + sign},
)
try:
	with urllib.request.urlopen(request, timeout=60) as answer:
		print(answer.read().decode())
except urllib.error.HTTPError as error:
	print(error.read().decode())
PY
}

# state|since|renewals of one record.
record() {
	wp_eval '$r = \ChangeReaders\subscription_get( "'"$1"'" ); echo $r["state"] . "|" . (int) $r["since"] . "|" . (int) $r["renewals"];'
}

# The state inside the JSON answer of the site.
answer_state() {
	printf '%s' "$1" | grep -o '"state":"[a-z]*"' | cut -d'"' -f4
}

check() {
	local name="$1" want="$2" got="$3"
	if [ "$want" = "$got" ]; then
		pass "$name ($got)"
	else
		bad "$name (want $want, got $got)"
	fi
}

trap cleanup EXIT

# --- the site and its parts -------------------------------------------------

if ! command -v python3 >/dev/null 2>&1; then
	say "python3 is needed to sign the events."
	exit 1
fi

touch_line="$(curl -s -o /dev/null -w '%{http_code}' "$SITE/")"
if [ "$touch_line" != "200" ]; then
	say "The site at $SITE answered $touch_line. Start it first."
	exit 1
fi

if [ "$(wp_eval 'echo function_exists( "ChangeReaders\\payment_start_day" ) ? "yes" : "no";')" != "yes" ]; then
	say "The change-readers plugin is not loaded on the site."
	exit 1
fi

SECRET="$(wp_eval 'echo \ChangeReaders\payment_key( "webhook" );')"
if [ -z "$SECRET" ]; then
	say "The site has no webhook secret in its payment settings."
	exit 1
fi

cleanup

NOW="$(date +%s)"
FIRST=1796126400   # 2026-12-01 12:00 UTC
NEXT=1796212800    # 2026-12-02 12:00 UTC
LATER=1798815000   # 2027-01-01 11:20 UTC
FUTURE=$((NOW + 604800))
MONTH_END=$((FIRST + 2592000))

# --- A: an invoice first, with a paid day the site has not reached ----------

A="${PREFIX}a@example.com"
answer="$(send_event invoice evt_startday_a "$A" digital sub_startday_a in_startday_a "$FIRST" "$NOW" "$MONTH_END" 600)"
IFS='|' read -r state since renewals <<< "$(record "$A")"
check "A invoice-first opens the plan"      "active" "$state"
check "A start day is the paid day"         "$FIRST" "$since"
check "A first charge is not a renewal"     "0" "$renewals"

# --- A2: the same event again changes nothing -------------------------------

answer="$(send_event invoice evt_startday_a "$A" digital sub_startday_a in_startday_a "$FIRST" "$NOW" "$MONTH_END" 600)"
IFS='|' read -r state since renewals <<< "$(record "$A")"
check "A2 repeat answers unchanged"         "unchanged" "$(answer_state "$answer")"
check "A2 start day stays"                  "$FIRST" "$since"
check "A2 renewals stay at zero"            "0" "$renewals"

# --- B: no paid day, the written day is used --------------------------------

B="${PREFIX}b@example.com"
send_event invoice evt_startday_b "$B" digital sub_startday_b in_startday_b 0 "$NEXT" $((NEXT + 2592000)) 600 >/dev/null
IFS='|' read -r state since renewals <<< "$(record "$B")"
check "B no paid day opens the plan"        "active" "$state"
check "B start day is the written day"      "$NEXT" "$since"

# --- C: a future paid day is clamped to now ---------------------------------

C="${PREFIX}c@example.com"
send_event invoice evt_startday_c "$C" digital sub_startday_c in_startday_c "$FUTURE" "$NOW" $((FUTURE + 2592000)) 600 >/dev/null
IFS='|' read -r state since renewals <<< "$(record "$C")"
check "C future day opens the plan"         "active" "$state"
if [ "$since" -ge $((NOW - 5)) ] && [ "$since" -le $((NOW + 300)) ] && [ "$since" -lt "$FUTURE" ]; then
	pass "C future day is clamped to now ($since)"
else
	bad "C future day is clamped to now (want ~$NOW, got $since)"
fi

# --- D: a checkout with no start day starts now -----------------------------

D="${PREFIX}d@example.com"
send_event checkout evt_startday_d "$D" premium cs_startday_d sub_startday_d >/dev/null
IFS='|' read -r state since renewals <<< "$(record "$D")"
check "D checkout opens the plan"           "active" "$state"
if [ "$since" -ge $((NOW - 5)) ] && [ "$since" -le $((NOW + 300)) ]; then
	pass "D checkout starts now ($since)"
else
	bad "D checkout starts now (want ~$NOW, got $since)"
fi

# --- E: a later invoice is one renewal and keeps the first day --------------

E="${PREFIX}e@example.com"
send_event invoice evt_startday_e1 "$E" digital sub_startday_e in_startday_e1 "$FIRST" "$NOW" "$MONTH_END" 600 >/dev/null
send_event invoice evt_startday_e2 "$E" digital sub_startday_e in_startday_e2 "$LATER" "$LATER" $((LATER + 2592000)) 600 >/dev/null
IFS='|' read -r state since renewals <<< "$(record "$E")"
check "E second invoice counts one renewal" "1" "$renewals"
check "E start day keeps the first payment" "$FIRST" "$since"

# --- the list goes back to what it was --------------------------------------

cleanup

left="$(wp_eval 'echo count( array_filter( array_keys( \ChangeReaders\subscriptions_all() ), static function ( $key ) { return 0 === strpos( (string) $key, "'"$PREFIX"'" ); } ) );')"
if [ "$left" = "0" ]; then
	pass "test records removed"
else
	bad "test records left: $left"
fi

if [ "$fail" -eq 0 ]; then
	say ""
	say "All start-day checks passed."
	exit 0
fi

say ""
say "Some checks failed. Read the FAIL lines above."
exit 1
