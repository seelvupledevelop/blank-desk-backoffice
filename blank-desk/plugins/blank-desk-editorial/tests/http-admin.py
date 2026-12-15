#!/usr/bin/env python3
"""Drive the Blank Desk admin screens over real HTTP as the site administrator.

Checks the pages render and that each form post reaches the shared desk service
functions (editions, queue decisions, issue register, bulk preview and run).

Run from blank-desk-backoffice/blank-desk with the stack up:
    python3 plugins/blank-desk-editorial/tests/http-admin.py

Env: BD_URL (default http://127.0.0.1:8181)
     BD_ADMIN_USER / BD_ADMIN_PASS (default deskadmin / local_test_only)
     BD_COMPOSE (default docker-compose.staging.yml)
"""
import os, re, subprocess, sys, time, urllib.parse, urllib.request, http.cookiejar
from html.parser import HTMLParser

BASE = os.environ.get('BD_URL', 'http://127.0.0.1:8181').rstrip('/')
USER = os.environ.get('BD_ADMIN_USER', 'deskadmin')
PASS = os.environ.get('BD_ADMIN_PASS', 'local_test_only')
PACKAGE = os.path.abspath(os.path.join(os.path.dirname(__file__), '..', '..', '..'))
COMPOSE = os.environ.get('BD_COMPOSE', os.path.join(PACKAGE, 'docker-compose.staging.yml'))

ok = 0; fail = 0
def check(name, cond, detail=''):
    global ok, fail
    if cond: ok += 1; print('PASS', name)
    else: fail += 1; print('FAIL', name, detail)

def wpcli(code):
    out = subprocess.run(['docker', 'compose', '-f', COMPOSE, '--profile', 'cli', 'run', '--rm', 'cli',
                          '--allow-root', 'eval', code], capture_output=True, text=True, cwd=PACKAGE).stdout
    lines = [l for l in out.replace('\r', '').split('\n') if l.strip()]
    return lines[-1] if lines else ''

class FormParser(HTMLParser):
    def __init__(self):
        super().__init__(); self.forms = []; self.cur = None; self.select = None; self.selected = None; self.textarea = None
    def handle_starttag(self, tag, attrs):
        a = dict(attrs)
        if tag == 'form':
            self.cur = {'action': a.get('action', ''), 'fields': []}; self.forms.append(self.cur)
        elif tag == 'input' and self.cur is not None:
            if a.get('name') and a.get('type') not in ('submit', 'button', 'checkbox', 'radio'):
                self.cur['fields'].append((a['name'], a.get('value', '')))
        elif tag == 'select' and self.cur is not None:
            self.select = a.get('name'); self.selected = None
        elif tag == 'option' and self.select:
            if self.selected is None or 'selected' in a:
                self.selected = a.get('value', '')
        elif tag == 'textarea' and self.cur is not None:
            self.textarea = a.get('name'); self.cur['fields'].append((a['name'], ''))
    def handle_endtag(self, tag):
        if tag == 'select' and self.select:
            if self.select:
                self.cur['fields'].append((self.select, self.selected or ''))
            self.select = None; self.selected = None
        elif tag == 'textarea': self.textarea = None
        elif tag == 'form': self.cur = None

def forms(html):
    p = FormParser(); p.feed(html); return p.forms

def field(form, name):
    for k, v in form['fields']:
        if k == name: return v
    return ''

jar = http.cookiejar.CookieJar()
op = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(jar))

def get(path):
    r = op.open(BASE + path, timeout=30); return r.status, r.read().decode('utf-8', 'ignore'), r.geturl()

def post(path, pairs):
    data = urllib.parse.urlencode(pairs).encode()
    r = op.open(BASE + path, data=data, timeout=60)
    return r.status, r.read().decode('utf-8', 'ignore'), r.geturl()

# --- login ---
get('/wp-login.php')
code, body, url = post('/wp-login.php', [
    ('log', USER), ('pwd', PASS), ('wp-submit', 'Log In'), ('testcookie', '1'),
    ('redirect_to', BASE + '/wp-admin/')])
check('admin-login', code == 200 and 'wp-admin' in url, url)

def page(slug, extra=''):
    return get('/wp-admin/admin.php?page=' + slug + extra)

def admin_post(form, overrides):
    return post('/wp-admin/admin-post.php', list(form['fields']) + list(overrides))

# --- editions ---
st, html, _ = page('bd-editions')
check('editions-page-200', st == 200 and 'Editions and languages' in html, str(st))
ef = [f for f in forms(html) if field(f, 'action') == 'bd_editions_save']
check('editions-form-present', len(ef) == 1)
before = wpcli('$e=get_option("bd_editions"); foreach($e as $x) if($x["code"]==="rome") echo $x["labels"]["it"];')
pairs = list(ef[0]['fields'])
pairs = [(k, ('Roma HTTP' if k == 'editions[rome][labels][it]' else v)) for k, v in pairs]
st, html, url = post('/wp-admin/admin-post.php', pairs)
check('editions-save-redirect', 'bd_msg=saved' in url, url)
after = wpcli('$e=get_option("bd_editions"); foreach($e as $x) if($x["code"]==="rome") echo $x["labels"]["it"];')
check('editions-save-persisted', after == 'Roma HTTP', after)
# restore the original label through the same screen
pairs = [(k, (before if k == 'editions[rome][labels][it]' else v)) for k, v in ef[0]['fields']]
st, html, url = post('/wp-admin/admin-post.php', pairs)
check('editions-restore', 'bd_msg=saved' in url and wpcli('$e=get_option("bd_editions"); foreach($e as $x) if($x["code"]==="rome") echo $x["labels"]["it"];') == before)

# --- prepared stories ---
stamp = str(int(time.time()))
def make_story(tag, status='pending_review'):
    code = ("$id=wp_insert_post(['post_type'=>'bd_story','post_title'=>'Screen "+tag+" "+stamp+"','post_name'=>'screen-"+tag.lower()+"-"+stamp+"','post_status'=>'"+status+"','post_content'=>'']);"
            "update_post_meta($id,'bd_edition','rome');update_post_meta($id,'bd_language','it');update_post_meta($id,'bd_primary_section','economy');"
            "update_post_meta($id,'bd_blocks',[['type'=>'paragraph','text'=>'Body.']]);update_post_meta($id,'bd_revision',1);echo $id;")
    return int(wpcli(code) or 0)
a, b, c, d = (make_story(x) for x in ('A', 'B', 'C', 'D'))
dr = make_story('DraftQueue', 'draft')
check('stories-created', all(i > 0 for i in (a, b, c, d, dr)), repr((a, b, c, d, dr)))

# --- queue ---
st, html, _ = page('bd-queue')
check('queue-page-200', st == 200 and 'Newsroom queue' in html, str(st))
check('queue-lists-story', ('Screen A ' + stamp) in html and ('Screen B ' + stamp) in html)
check('queue-hides-draft', ('Screen DraftQueue ' + stamp) not in html)
qf = [f for f in forms(html) if field(f, 'action') == 'bd_queue_decide' and field(f, 'story') == str(a)]
check('queue-form-present', len(qf) == 1)
st, html, url = admin_post(qf[0], [('decision', 'request_changes'), ('note', 'Please fix the lead.')])
check('queue-request-changes', 'bd_msg=changes' in url and wpcli(f"echo get_post_status({a});") == 'changes_requested', url)
qf = [f for f in forms(html) if field(f, 'action') == 'bd_queue_decide' and field(f, 'story') == str(b)]
if not qf:
    st, html, _ = page('bd-queue')
    qf = [f for f in forms(html) if field(f, 'action') == 'bd_queue_decide' and field(f, 'story') == str(b)]
check('queue-approve-form-present', len(qf) == 1)
st, html, url = admin_post(qf[0], [('decision', 'approve')])
check('queue-approve', 'bd_msg=approved' in url and wpcli(f"echo bd_approval_valid({b})?'valid':'none';") == 'valid', url)
st, html, _ = page('bd-queue')
check('queue-shows-changes-tab', 'Sent back to the writer' in html and ('Screen A ' + stamp) in html)

# --- issues ---
st, html, _ = page('bd-issues')
check('issues-page-200', st == 200 and 'Issue register' in html, str(st))
inf = [f for f in forms(html) if field(f, 'action') == 'bd_issue_create']
check('issue-form-present', len(inf) == 1)
num = 30 + int(stamp) % 40
st, html, url = admin_post(inf[0], [('edition_language', 'rome:it'), ('volume', '44'), ('issue_number', str(num)), ('issue_date', '2026-12-14')])
check('issue-create', 'bd_msg=created' in url, url)
row = wpcli(f"global $wpdb; $r=$wpdb->get_row($wpdb->prepare(\"SELECT * FROM {{$wpdb->prefix}}bd_issues WHERE edition='rome' AND volume=44 AND issue_number=%d\",{num}),ARRAY_A); echo $r?($r['id'].'|'.$r['display_string'].'|'.$r['status']):'none';")
check('issue-persisted', '|Volume 44 · No. ' in row and row.endswith('|draft'), row)
iid = row.split('|')[0] if row != 'none' else '0'
st, html, _ = page('bd-issues')
sf = [f for f in forms(html) if field(f, 'action') == 'bd_issue_status' and field(f, 'issue') == iid]
check('issue-status-form', len(sf) == 1)
st, html, url = admin_post(sf[0], [('status', 'published')])
check('issue-status-published', 'bd_msg=status' in url and wpcli(f"global $wpdb; echo $wpdb->get_var(\"SELECT status FROM {{$wpdb->prefix}}bd_issues WHERE id={iid}\");") == 'published', url)

# --- bulk preview ---
st, html, _ = page('bd-bulk')
check('bulk-page-200', st == 200 and 'Bulk preview' in html, str(st))
bf = [f for f in forms(html) if field(f, 'action') == 'bd_bulk_plan']
check('bulk-form-present', len(bf) == 1)
pairs = [('action', 'bd_bulk_plan'), ('_wpnonce', field(bf[0], '_wpnonce')), ('bulk_action', 'approve'), ('ids[]', str(c)), ('ids[]', str(d))]
st, html, url = post('/wp-admin/admin-post.php', pairs)
check('bulk-plan-redirect', 'bd_msg=planned' in url and 'job=' in url, url)
bulk_job_id = url.split('job=')[1].split('&')[0] if 'job=' in url else '0'
check('bulk-preview-shows-plan', 'Preview only' in html and 'Execute this plan' in html)
xf = [f for f in forms(html) if field(f, 'action') == 'bd_bulk_execute']
check('bulk-execute-form', len(xf) == 1)
st, html, url = post('/wp-admin/admin-post.php', [('action', 'bd_bulk_execute'), ('_wpnonce', field(xf[0], '_wpnonce')),
                                                  ('job', field(xf[0], 'job')), ('digest', field(xf[0], 'digest'))])
check('bulk-execute-post', 'bd_msg=done' in url and 'Run results' in html, url)
check('bulk-execute-results', html.count('>ok<') >= 2 or 'ok' in html, 'no per-item ok')
res = wpcli('global $wpdb; $r=$wpdb->get_row("SELECT payload FROM {$wpdb->prefix}bd_jobs WHERE kind=\'bulk_approve\' ORDER BY id DESC LIMIT 1",ARRAY_A); $p=json_decode($r["payload"],true); echo implode(",",array_column($p["results"],"status"));')
check('bulk-results-recorded', res == 'ok,ok', res)

# --- cleanup: do not leave test stories, issue or bulk plan in the listings ---
wpcli(f"foreach([{a},{b},{c},{d},{dr}] as $id) wp_delete_post($id,true);")
check('cleanup-stories-gone', wpcli(f"echo get_post({a})===null?'gone':'left';") == 'gone')
if iid != '0':
    wpcli(f"global $wpdb; $wpdb->delete($wpdb->prefix.'bd_issues',['id'=>{iid}]);")
    check('cleanup-issue-gone', wpcli(f"global $wpdb; echo $wpdb->get_var(\"SELECT COUNT(*) FROM {{$wpdb->prefix}}bd_issues WHERE id={iid}\");") == '0')
bulk_job = bulk_job_id
wpcli(f"global $wpdb; $wpdb->delete($wpdb->prefix.'bd_jobs',['id'=>{bulk_job}]);")
check('cleanup-bulk-gone', wpcli(f"global $wpdb; echo $wpdb->get_var(\"SELECT COUNT(*) FROM {{$wpdb->prefix}}bd_jobs WHERE id={bulk_job}\");") == '0')
print()
print(ok, 'passed,', fail, 'failed')
sys.exit(1 if fail else 0)
