#!/bin/bash
# Campaign sender over real SMTP and the Mailpit API: headers, recipients, batch.
# Run from blank-desk-backoffice/blank-desk with the stack up:
#   bash plugins/blank-desk-readers/tests/campaign-flow.sh
# Env: BD_URL (default http://127.0.0.1:8181), BD_MAIL_API (default http://127.0.0.1:8025),
#      BD_COMPOSE (default docker-compose.staging.yml)
set -u
B=${BD_URL:-http://127.0.0.1:8181}
API=${BD_MAIL_API:-http://127.0.0.1:8025}
COMPOSE=${BD_COMPOSE:-docker-compose.staging.yml}
fail=0; ok=0
pass() { echo "PASS $1"; ok=$((ok+1)); }
bad()  { echo "FAIL $1 ${2:-}"; fail=$((fail+1)); }
wpcli() { docker compose -f "$COMPOSE" --profile cli run --rm cli --allow-root eval "$1" 2>/dev/null | tr -d '\r' | tail -1; }

STAMP=$(date +%s)
E1="camp.flow.$STAMP.1@example.invalid"
E2="camp.flow.$STAMP.2@example.invalid"

curl -s -X DELETE "$API/api/v1/messages" >/dev/null 2>&1 || true

STORY=$(wpcli "echo (int)(get_posts(['post_type'=>'post','post_status'=>'publish','numberposts'=>1,'fields'=>'ids'])[0]??0);")
[ "${STORY:-0}" -gt 0 ] && pass "story" || bad "story" "$STORY"
TITLE=$(wpcli "echo get_the_title($STORY);")

WPTBL=$(wpcli "global \$wpdb; echo \$wpdb->prefix;")
[ -n "$WPTBL" ] && pass "prefix" || bad "prefix" "$WPTBL"
wpcli "global \$wpdb; \$wpdb->delete('${WPTBL}bd_newsletter',['edition'=>'flow']);" >/dev/null 2>&1 || true
for E in "$E1" "$E2"; do
  wpcli "global \$wpdb; \$wpdb->insert('${WPTBL}bd_newsletter',['email'=>'$E','user_id'=>0,'edition'=>'flow','language'=>'en','status'=>'confirmed','token_hash'=>hash('sha256','t'.time().'$E'),'consent_version'=>'v1','created_at'=>current_time('mysql'),'confirmed_at'=>current_time('mysql')]);" >/dev/null
done
N=$(wpcli "global \$wpdb; echo (int)\$wpdb->get_var(\"SELECT COUNT(*) FROM ${WPTBL}bd_newsletter WHERE status='confirmed' AND edition='flow'\");")
[ "${N:-0}" = "2" ] && pass "subscribers" || bad "subscribers" "$N"

JOB=$(wpcli "echo bd_campaign_queue('flow','en',[$STORY]);")
[ "${JOB:-0}" -gt 0 ] && pass "queued" || bad "queued" "$JOB"

wpcli "echo json_encode(bd_cron_run(50));" >/dev/null
STATE=$(wpcli "global \$wpdb; \$r=\$wpdb->get_row(\$wpdb->prepare('SELECT status,payload FROM ${WPTBL}bd_jobs WHERE id=%d',$JOB),ARRAY_A); echo \$r['status'].' '.\$r['payload'];")
case "$STATE" in done\ *sent*) pass "job-done";; *) bad "job-done" "$STATE";; esac

python3 - "$API" "$E1" "$E2" "$TITLE" <<'PY'
import json,sys,urllib.request,re
api,e1,e2,title=sys.argv[1:5]
def get(u):
    with urllib.request.urlopen(u,timeout=15) as r: return json.load(r)
try:
    d=get(api+'/api/v1/messages?limit=100')
except Exception as ex:
    print('FAIL api '+str(ex)); sys.exit(1)
msgs=[m for m in d.get('messages',[]) if any(t.get('Address') in (e1,e2) for t in (m.get('To') or []))]
n=len(msgs)
print(('PASS recipients' if n==2 else 'FAIL recipients got %d'%n),flush=True)
for m in msgs:
    full=get(api+'/api/v1/message/'+m['ID'])
    lu=full.get('ListUnsubscribe') or ''
    if isinstance(lu,dict): lu=lu.get('Header','')
    subj=(m.get('Subject') or '')
    print(('PASS subject' if title[:20].lower() in subj.lower() else 'FAIL subject '+subj),flush=True)
    print(('PASS list-unsubscribe' if 'mac=' in lu and '/newsletter/unsubscribe' in lu else 'FAIL list-unsubscribe '+str(lu)[:120]),flush=True)
    # one-click: post to the url from the header
    u=re.search(r'<([^>]+)>',lu)
    if u:
        req=urllib.request.Request(u.group(1),method='POST',data=b'')
        try:
            with urllib.request.urlopen(req,timeout=15) as r: body=r.read().decode()
            print(('PASS oneclick-unsubscribe' if '"ok":true' in body else 'FAIL oneclick '+body[:100]),flush=True)
        except Exception as ex:
            print('FAIL oneclick '+str(ex),flush=True)
PY
[ $? -ne 0 ] && fail=$((fail+1)) || ok=$((ok+1))

echo ""
echo "$ok passed, $fail failed"
[ "$fail" -eq 0 ] || exit 1
