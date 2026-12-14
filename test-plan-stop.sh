#!/usr/bin/env bash
#
# Test how change-readers stops a plan: a cancelled subscription, a failed
# payment and a refund.
#
# The rule: a cancel and a refund close the record at once, so the paywall
# closes with it. A failed payment keeps the days the money covered, and the
# paywall closes at the end of them, even when no further message arrives. The
# same message twice changes nothing.
#
# The script sends events to the running site the same way Stripe does: a JSON
# body and a Stripe-Signature header signed with the webhook secret that the
# plugin stores. It reads the record back with WP-CLI, asks the paywall about a
# pass, and loads a story to see the wall in the page. It prints PASS or FAIL
# for each case, and puts the subscription list and the log back the way it
# found them at the end (also when it fails).
#
# Run it from this folder:
#
#     ./test-plan-stop.sh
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
# "planstop.test.". It does not need a Stripe key and moves no money.

set -u

SITE="${SITE:-http://127.0.0.1:8200}"
WP_VOLUME="${WP_VOLUME:-blank-eclectic_wp_blank}"
DOCKER_NETWORK="${DOCKER_NETWORK:-blank-eclectic_default}"
DB_HOST="${DB_HOST:-db-blank:3306}"
DB_NAME="${DB_NAME:-blank}"
DB_USER="${DB_USER:-blank}"
DB_PASS="${DB_PASS:-blank_local_only}"
WP_IMAGE="${WP_IMAGE:-wordpress:cli-php8.3}"
PREFIX="planstop.test."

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

# Put the list and the log back the way they were before the first event.
cleanup() {
	if [ -z "${SNAP:-}" ]; then
		return
	fi

	wp_eval '
		$said = base64_decode( "'"$SNAP"'" );
		if ( "NONE" === $said ) {
			delete_option( "change_subscribers" );
		} else {
			$list = json_decode( $said, true );
			if ( is_array( $list ) ) {
				update_option( "change_subscribers", $list, false );
			}
		}
		$log = (array) get_option( "cikk_log", array() );
		$keep = '"${LOGN:-0}"';
		update_option( "cikk_log", $keep > 0 ? array_slice( $log, -$keep ) : array(), false );
	' >/dev/null
}

# Send one signed event and print the answer of the site.
send_event() {
	python3 - "$SITE" "$SECRET" "$@" <<'PY'
import hashlib, hmac, json, sys, time, urllib.error, urllib.request

site, secret, kind = sys.argv[1], sys.argv[2], sys.argv[3]
args = sys.argv[4:]
now = int(time.time())

if kind == "checkout":
	eid, email, plan, session, sub, invoice = args
	obj = {
		"id": session,
		"object": "checkout.session",
		"payment_status": "paid",
		"amount_total": 1200,
		"currency": "eur",
		"subscription": sub,
		"invoice": invoice,
		"customer_details": {"email": email},
		"metadata": {"email": email, "plan": plan},
	}
	type_ = "checkout.session.completed"
elif kind == "cancel":
	eid, email, sub = args
	obj = {
		"id": sub,
		"object": "subscription",
		"canceled_at": now,
		"metadata": {"email": email},
	}
	type_ = "customer.subscription.deleted"
elif kind == "failed":
	eid, email, sub, invoice = args
	obj = {
		"id": invoice,
		"object": "invoice",
		"subscription": sub,
		"amount_due": 1200,
		"currency": "eur",
		"created": now,
		"metadata": {"email": email, "plan": "premium"},
	}
	type_ = "invoice.payment_failed"
else:
	eid, invoice, email, amount, refunded = args
	obj = {
		"id": "ch_" + eid,
		"object": "charge",
		"invoice": invoice,
		"amount": int(amount),
		"amount_refunded": int(refunded),
		"currency": "eur",
		"created": now,
		"billing_details": {"email": email},
		"metadata": {},
	}
	type_ = "charge.refunded"

event = {"id": eid, "type": type_, "data": {"object": obj}}
payload = json.dumps(event, separators=(",", ":"))
stamp = str(now)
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

# One record: state|ended_why|paid_until|last_invoice|last_failed.
record() {
	wp_eval '$r = \ChangeReaders\subscription_get( "'"$1"'" ); echo $r["state"] . "|" . $r["ended_why"] . "|" . (int) $r["paid_until"] . "|" . $r["last_invoice"] . "|" . (int) $r["last_failed"];'
}

# The state inside the JSON answer of the site.
answer_state() {
	printf '%s' "$1" | grep -o '"state":"[a-z]*"' | cut -d'"' -f4
}

# Does the paywall let this address in with its pass? in or out.
wall_pass() {
	wp_eval '$_COOKIE[ "change_pass" ] = \ChangeReaders\paywall_pass( "'"$1"'" ); echo \ChangeReaders\paywall_is_subscriber() ? "in" : "out";'
}

# How many walls stand on the story page for this pass.
wall_page() {
	local pass
	pass="$(wp_eval 'echo \ChangeReaders\paywall_pass( "'"$1"'" );')"
	curl -s -b "change_pass=$pass" "$STORY" | grep -c 'data-paywall="1"'
}

# Rows of the desk log that hold this address.
log_hits() {
	wp_eval 'echo count( array_filter( (array) get_option( "cikk_log", array() ), static function ( $row ) { return false !== strpos( (string) ( $row["note"] ?? "" ), "'"$1"'" ); } ) );'
}

# How many rows the desk log holds.
log_all() {
	wp_eval 'echo count( (array) get_option( "cikk_log", array() ) );'
}

# The words of the newest row of the desk log.
log_top() {
	wp_eval '$log = (array) get_option( "cikk_log", array() ); echo (string) ( $log[0]["note"] ?? "" );'
}

check() {
	local name="$1" want="$2" got="$3"
	if [ "$want" = "$got" ]; then
		pass "$name ($got)"
	else
		bad "$name (want $want, got $got)"
	fi
}

# A day close to now, for the end stamp of a record.
near_now() {
	if [ "$1" -ge $((NOW - 120)) ] && [ "$1" -le $((NOW + 120)) ]; then
		pass "$2 ($1)"
	else
		bad "$2 (want ~$NOW, got $1)"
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

if [ "$(wp_eval 'echo function_exists( "ChangeReaders\\payment_stop" ) ? "yes" : "no";')" != "yes" ]; then
	say "The change-readers plugin on the site has no payment_stop(). Deploy the plugin first."
	exit 1
fi

SECRET="$(wp_eval 'echo \ChangeReaders\payment_key( "webhook" );')"
if [ -z "$SECRET" ]; then
	say "The site has no webhook secret in its payment settings."
	exit 1
fi

STORY="$(wp_eval 'echo get_permalink( get_posts( array( "numberposts" => 1, "post_status" => "publish", "fields" => "ids" ) )[0] );')"
if [ -z "$STORY" ]; then
	say "The site has no published story to check the wall on."
	exit 1
fi

SNAP="$(wp_eval '$v = get_option( "change_subscribers" ); echo false === $v ? "NONE" : base64_encode( json_encode( $v ) );')"
LOGN="$(wp_eval 'echo count( (array) get_option( "cikk_log", array() ) );')"
NOW="$(date +%s)"

# --- A: a paid plan lets the reader through ---------------------------------

A="${PREFIX}a@example.com"
answer="$(send_event checkout evt_planstop_a "$A" premium cs_planstop_a sub_planstop_a in_planstop_a)"
IFS='|' read -r state why until invoice failed <<< "$(record "$A")"
check "A checkout opens the plan"            "active" "$state"
check "A the invoice is kept"                "in_planstop_a" "$invoice"
check "A the pass opens the wall"            "in" "$(wall_pass "$A")"
check "A no wall on the story page"          "0" "$(wall_page "$A")"

# --- B: the reader cancels, the plan and the paywall stop -------------------

rows_before_cancel="$(log_all)"
answer="$(send_event cancel evt_planstop_b "$A" sub_planstop_a)"
check "B cancel answers ended"               "ended" "$(answer_state "$answer")"
IFS='|' read -r state why until invoice failed <<< "$(record "$A")"
check "B the record is ended"                "ended" "$state"
check "B the reason is the cancel"           "cancel" "$why"
near_now "$(wp_eval 'echo (int) \ChangeReaders\subscription_get( "'"$A"'" )["ended"];')" "B the end day is now"
check "B the pass closes"                    "out" "$(wall_pass "$A")"
if [ "$(wall_page "$A")" -gt 0 ]; then
	pass "B the wall stands on the story page"
else
	bad "B the wall stands on the story page (no wall found)"
fi
check "B the desk log has a line"            "$((rows_before_cancel + 1))" "$(log_all)"
if printf '%s' "$(log_top)" | grep -q "$A"; then
	pass "B the newest line holds the address"
else
	bad "B the newest line holds the address (got $(log_top))"
fi

# --- B2: the same message twice changes nothing -----------------------------

rows_before="$(log_hits "$A")"
answer="$(send_event cancel evt_planstop_b "$A" sub_planstop_a)"
check "B2 repeat answers unchanged"          "unchanged" "$(answer_state "$answer")"
check "B2 the log grows by nothing"          "$rows_before" "$(log_hits "$A")"

# --- C: a failed payment keeps the paid days, then the wall closes ----------

C="${PREFIX}c@example.com"
send_event checkout evt_planstop_c "$C" premium cs_planstop_c sub_planstop_c in_planstop_c >/dev/null
answer="$(send_event failed evt_planstop_c_fail "$C" sub_planstop_c in_planstop_c)"
check "C failed payment answers failed"      "failed" "$(answer_state "$answer")"
IFS='|' read -r state why until invoice failed <<< "$(record "$C")"
check "C the plan still runs"                "active" "$state"
check "C the failure is written"             "1" "$([ "$failed" -gt 0 ] && echo 1 || echo 0)"
check "C the paid day is kept"               "1" "$([ "$until" -gt "$NOW" ] && echo 1 || echo 0)"
check "C the pass still opens the wall"      "in" "$(wall_pass "$C")"

# The paid days run out: the wall closes even though no message arrives.
wp_eval '\ChangeReaders\subscriptions_change( static function ( array $list ) { $list[ "'"$C"'" ]["paid_until"] = time() - 60; return $list; } );' >/dev/null
IFS='|' read -r state why until invoice failed <<< "$(record "$C")"
check "C the record is still active"         "active" "$state"
check "C the pass closes at the paid day"    "out" "$(wall_pass "$C")"
if [ "$(wall_page "$C")" -gt 0 ]; then
	pass "C the wall stands on the story page"
else
	bad "C the wall stands on the story page (no wall found)"
fi

# --- D: a failed payment with no paid day left ends the plan ----------------

D="${PREFIX}d@example.com"
send_event checkout evt_planstop_d "$D" premium cs_planstop_d sub_planstop_d in_planstop_d >/dev/null
wp_eval '\ChangeReaders\subscriptions_change( static function ( array $list ) { $list[ "'"$D"'" ]["paid_until"] = time() - 60; return $list; } );' >/dev/null
answer="$(send_event failed evt_planstop_d2 "$D" sub_planstop_d in_planstop_d2)"
check "D the failed payment ends the plan"   "ended" "$(answer_state "$answer")"
IFS='|' read -r state why until invoice failed <<< "$(record "$D")"
check "D the record is ended"                "ended" "$state"
check "D the reason is the failure"          "fail" "$why"
check "D the pass closes"                    "out" "$(wall_pass "$D")"

# --- E: a full refund ends the plan and closes the wall ---------------------

E="${PREFIX}e@example.com"
send_event checkout evt_planstop_e "$E" premium cs_planstop_e sub_planstop_e in_planstop_e >/dev/null
rows_before_refund="$(log_all)"
answer="$(send_event refund evt_planstop_e_refund in_planstop_e "$E" 1200 1200)"
check "E refund answers ended"               "ended" "$(answer_state "$answer")"
IFS='|' read -r state why until invoice failed <<< "$(record "$E")"
check "E the record is ended"                "ended" "$state"
check "E the reason is the refund"           "refund" "$why"
check "E no paid day is left"                "1" "$([ "$until" -le $((NOW + 300)) ] && echo 1 || echo 0)"
check "E the pass closes"                    "out" "$(wall_pass "$E")"
if [ "$(wall_page "$E")" -gt 0 ]; then
	pass "E the wall stands on the story page"
else
	bad "E the wall stands on the story page (no wall found)"
fi
check "E the desk log has a line"            "$((rows_before_refund + 1))" "$(log_all)"
if printf '%s' "$(log_top)" | grep -q "$E"; then
	pass "E the newest line holds the address"
else
	bad "E the newest line holds the address (got $(log_top))"
fi

# --- F: a part of the money back keeps the plan -----------------------------

F="${PREFIX}f@example.com"
send_event checkout evt_planstop_f "$F" premium cs_planstop_f sub_planstop_f in_planstop_f >/dev/null
rows_before_part="$(log_all)"
answer="$(send_event refund evt_planstop_f_refund in_planstop_f "$F" 1200 300)"
check "F a part refund answers partial"      "partial" "$(answer_state "$answer")"
IFS='|' read -r state why until invoice failed <<< "$(record "$F")"
check "F the plan still runs"                "active" "$state"
check "F the pass still opens the wall"      "in" "$(wall_pass "$F")"
check "F the desk log has a line"            "$((rows_before_part + 1))" "$(log_all)"

# --- G: a message about a plan the site does not know -----------------------

answer="$(send_event refund evt_planstop_g in_planstop_none "nobody@example.com" 1200 1200)"
check "G an unknown plan answers unknown"    "unknown" "$(answer_state "$answer")"
check "G no record is made"                  "0" "$(wp_eval 'echo isset( \ChangeReaders\subscriptions_all()[ "nobody@example.com" ] ) ? "1" : "0";')"

answer="$(send_event cancel evt_planstop_h "nobody@example.com" sub_none)"
check "G an unknown cancel answers unknown"  "unknown" "$(answer_state "$answer")"

# --- a message without a good mark is refused -------------------------------

code="$(curl -s -o /dev/null -w '%{http_code}' -X POST \
	-H 'Content-Type: application/json' \
	-H 'Stripe-Signature: t='"$NOW"',v1=deadbeef' \
	--data '{"id":"evt_bad","type":"customer.subscription.deleted","data":{"object":{"id":"sub_planstop_a"}}}' \
	"$SITE/wp-admin/admin-post.php?action=change_payment_webhook")"
check "H a bad signature is refused"         "400" "$code"

# --- the site goes back to what it was --------------------------------------

cleanup
SNAP=""

left="$(wp_eval 'echo count( array_filter( array_keys( \ChangeReaders\subscriptions_all() ), static function ( $key ) { return 0 === strpos( (string) $key, "'"$PREFIX"'" ); } ) );')"
check "test records removed"                 "0" "$left"
check "the log is back to its rows"          "$LOGN" "$(wp_eval 'echo count( (array) get_option( "cikk_log", array() ) );')"

if [ "$fail" -eq 0 ]; then
	say ""
	say "All plan-stop checks passed."
	exit 0
fi

say ""
say "Some checks failed. Read the FAIL lines above."
exit 1
