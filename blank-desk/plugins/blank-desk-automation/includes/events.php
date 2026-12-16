<?php
/**
 * Signed outbound events (H3).
 *
 * Tables: bd_webhook_endpoints (where events go) and bd_webhook_outbox (one
 * delivery row per endpoint and event). bd_event_emit() writes the rows.
 * bd_events_deliver() runs from the real cron worker: it signs each body with
 * HMAC-SHA256(secret, timestamp + "." + body), posts it, and retries with
 * 1 min, 5 min, 30 min, 2 h and 6 h waits. After the sixth attempt the row
 * is failed (visible and replayable). A 2xx reply is delivered.
 *
 * No secrets, passwords, mail bodies or personal data go into payloads.
 */
declare(strict_types=1);
defined('ABSPATH')||exit;

const BD_EVENTS_MAX_ATTEMPTS=6;

function bd_events_install(): void {
    global $wpdb;
    require_once ABSPATH.'wp-admin/includes/upgrade.php';
    $charset=$wpdb->get_charset_collate();
    dbDelta("CREATE TABLE {$wpdb->prefix}bd_webhook_endpoints (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 name VARCHAR(128) NOT NULL,
 url VARCHAR(512) NOT NULL,
 secret VARCHAR(191) NOT NULL,
 events LONGTEXT NOT NULL,
 active TINYINT(1) NOT NULL DEFAULT 1,
 last_delivery_at DATETIME NULL,
 last_status VARCHAR(16) NOT NULL DEFAULT '',
 created_at DATETIME NOT NULL,
 updated_at DATETIME NOT NULL,
 PRIMARY KEY (id),
 KEY active (active)
) $charset;");
    dbDelta("CREATE TABLE {$wpdb->prefix}bd_webhook_outbox (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 endpoint_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
 event VARCHAR(128) NOT NULL,
 payload LONGTEXT NOT NULL,
 status VARCHAR(16) NOT NULL DEFAULT 'queued',
 attempts INT UNSIGNED NOT NULL DEFAULT 0,
 max_attempts INT UNSIGNED NOT NULL DEFAULT 6,
 next_attempt_at DATETIME NULL,
 last_error VARCHAR(255) NOT NULL DEFAULT '',
 delivered_at DATETIME NULL,
 created_at DATETIME NOT NULL,
 updated_at DATETIME NOT NULL,
 PRIMARY KEY (id),
 KEY status_next (status,next_attempt_at),
 KEY endpoint (endpoint_id),
 KEY event (event)
) $charset;");
}
register_activation_hook(dirname(__DIR__).'/blank-desk-automation.php','bd_events_install');

/** Create the tables on first use if a site upgraded without activating the plugin again. */
function bd_events_ensure_tables(): void {
    static $ready=false;
    if($ready) return;
    global $wpdb;
    $t=$wpdb->prefix.'bd_webhook_outbox';
    if((string)$wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s',$t))!==$t) bd_events_install();
    $ready=true;
}

/** Every event the desk emits today, with a short label. One list for docs, tests and the AI catalog. */
function bd_events_catalog(): array {
    return [
        'story.created'=>'A draft story was created.',
        'story.revised'=>'A story got a new revision.',
        'story.approved'=>'A story was approved.',
        'story.published'=>'A story was published.',
        'story.bulk_moved'=>'Stories were moved to another section.',
        'social.queued'=>'A social post was queued for a published story.',
        'newsletter.queued'=>'An edition newsletter was queued.',
        'newsletter.drafted'=>'A newsletter campaign was drafted.',
        'newsletter.morning_queued'=>'The morning mail was queued.',
        'youtube.queued'=>'A private YouTube upload was queued.',
        'ad.placement_proposed'=>'An ad placement was proposed.',
        'grid.updated'=>'A page grid was saved (key, version, element count).',
        'story.importance_changed'=>'Score, tier, popup flag or homepage weight changed for one story.',
        'ai.job_updated'=>'An AI Desk job changed state (queued, awaiting approval, approved, rejected, done, failed or blocked).',
        'popup.requested'=>'A breaking popup was requested for a story (pending or auto-approved).',
        'popup.shown'=>'A reader saw an approved breaking popup.',
        'popup.dismissed'=>'A reader closed an approved breaking popup or opened its story.',
    ];
}

/** Machine-readable webhook guide for AI clients: inbound route and outbound signed events. No secrets. */
function bd_events_manifest(): array {
    $manifest = [
        'outbound'=>[
            'what'=>'The desk posts signed JSON events to active endpoints in the bd_webhook_endpoints table.',
            'subscribe'=>'Operator adds an endpoint in Automation -> Webhook endpoints (name, URL, secret, events). Patterns: exact (story.published), prefix (story.*) or *.',
            'delivery'=>[
                'method'=>'POST',
                'headers'=>['X-BD-Event'=>'event name','X-BD-Delivery'=>'outbox row id','X-BD-Timestamp'=>'Unix seconds','X-BD-Signature'=>'sha256=HMAC-SHA256(secret, timestamp + "." + body)'],
                'body'=>['event'=>'event name','delivery_id'=>'outbox row id','payload'=>'scrubbed event payload'],
                'success'=>'2xx',
                'retry_after'=>['1 min','5 min','30 min','2 h','6 h'],
                'max_attempts'=>BD_EVENTS_MAX_ATTEMPTS,
                'replay'=>'bd_events_replay() or Automation -> Outbound delivery log',
            ],
            'privacy'=>'Sensitive keys and e-mail values are removed from payloads before storage.',
            'events'=>bd_events_catalog(),
        ],
        'inbound'=>[
            'route'=>'POST /wp-json/blank-desk/v1/webhooks/{provider}',
            'signature'=>'HMAC-SHA256 of the raw body in x-signature, checked against option bd_webhook_secret_<provider> or bd_webhook_secret.',
            'replay'=>'A repeated body hash returns replay=true.',
            'stripe'=>'POST /webhooks/stripe is handed to bd_stripe_handle() in blank-desk-readers.',
        ],
    ];
    return apply_filters('bd_events_manifest', $manifest);
}

function bd_events_now(): string { return current_time('mysql',true); }

/** Does one subscription pattern match this event name? Exact, prefix.* or *. */
function bd_events_match(string $pattern,string $event): bool {
    if($pattern==='*') return true;
    if(str_ends_with($pattern,'.*')) return str_starts_with($event,substr($pattern,0,-1));
    return $pattern===$event;
}

/** Valid exact event name, for example story.published. */
function bd_events_valid_event(string $event): bool {
    return preg_match('/^[a-z][a-z0-9_]*(\.[a-z][a-z0-9_]*)+$/',$event)===1;
}

/** Valid subscription pattern: exact event, prefix.* or *. */
function bd_events_valid_pattern(string $pattern): bool {
    if($pattern==='*') return true;
    if(str_ends_with($pattern,'.*')) return preg_match('/^[a-z][a-z0-9_]*\.\*$/',$pattern)===1;
    return bd_events_valid_event($pattern);
}

/** Clean a list of patterns from a form string or array. Unknown patterns are dropped. */
function bd_events_normalize_patterns($raw): array {
    $parts=is_array($raw)?$raw:preg_split('/[\s,]+/',(string)$raw);
    $out=[];
    foreach((array)$parts as $p){
        $p=strtolower(trim((string)$p));
        if($p===''||!bd_events_valid_pattern($p)) continue;
        if(!in_array($p,$out,true)) $out[]=$p;
    }
    return $out;
}

/** Remove sensitive keys and e-mail values from a payload. Emit calls pass ids and labels only. */
function bd_events_scrub_payload(array $payload,int $depth=0): array {
    if($depth>6) return [];
    $deny=['password','pass','passwd','pwd','secret','token','access_token','refresh_token','api_key','apikey','authorization','cookie','set_cookie','email','e_mail','mail','phone','address','ip','ip_address','user_agent','body','html','text','content','note','notes'];
    $out=[];
    foreach($payload as $k=>$v){
        $key=strtolower((string)$k);
        if(in_array($key,$deny,true)) continue;
        if(str_contains($key,'password')||str_contains($key,'secret')||str_contains($key,'token')||str_contains($key,'cookie')||str_contains($key,'email')) continue;
        if(str_ends_with($key,'_body')||str_ends_with($key,'_html')||str_ends_with($key,'_content')||str_ends_with($key,'_text')) continue;
        if(is_array($v)){ $out[$k]=bd_events_scrub_payload($v,$depth+1); continue; }
        if(is_string($v)&&filter_var($v,FILTER_VALIDATE_EMAIL)!==false){ $out[$k]='[redacted]'; continue; }
        $out[$k]=$v;
    }
    return $out;
}

/**
 * Write one queued delivery row per active endpoint subscribed to the event.
 * Returns the number of rows written. With no subscribed endpoint nothing is
 * stored. A bad event name or a payload that cannot encode returns 0.
 */
function bd_event_emit(string $event,array $payload=[]): int {
    $event=strtolower(trim($event));
    if(!bd_events_valid_event($event)) return 0;
    bd_events_ensure_tables();
    global $wpdb;
    $endpoints=$wpdb->get_results("SELECT id,events FROM {$wpdb->prefix}bd_webhook_endpoints WHERE active=1 ORDER BY id ASC",ARRAY_A)?:[];
    $targets=[];
    foreach($endpoints as $ep){
        $events=json_decode((string)$ep['events'],true);
        if(!is_array($events)) continue;
        foreach($events as $pat){
            if(bd_events_match((string)$pat,$event)){ $targets[]=(int)$ep['id']; break; }
        }
    }
    if($targets===[]) return 0;
    $clean=bd_events_scrub_payload($payload);
    $json=$clean===[]?'{}':wp_json_encode($clean);
    if(!is_string($json)) return 0;
    $now=bd_events_now();
    $count=0;
    foreach($targets as $endpointId){
        $ok=$wpdb->insert("{$wpdb->prefix}bd_webhook_outbox",[
            'endpoint_id'=>$endpointId,'event'=>$event,'payload'=>$json,
            'status'=>'queued','attempts'=>0,'max_attempts'=>BD_EVENTS_MAX_ATTEMPTS,
            'next_attempt_at'=>$now,'last_error'=>'','delivered_at'=>null,
            'created_at'=>$now,'updated_at'=>$now,
        ]);
        if($ok) $count++;
    }
    return $count;
}

/** http or https URL with a host. */
function bd_events_valid_url(string $url): bool {
    if($url===''||mb_strlen($url)>512) return false;
    $parts=wp_parse_url($url);
    if(!is_array($parts)) return false;
    $scheme=strtolower((string)($parts['scheme']??''));
    return in_array($scheme,['http','https'],true)&&!empty($parts['host']);
}

function bd_events_endpoint_get(int $id): ?array {
    bd_events_ensure_tables();
    global $wpdb;
    $row=$wpdb->get_row($wpdb->prepare("SELECT * FROM {$wpdb->prefix}bd_webhook_endpoints WHERE id=%d",$id),ARRAY_A);
    return is_array($row)?$row:null;
}

function bd_events_endpoint_list(): array {
    bd_events_ensure_tables();
    global $wpdb;
    return $wpdb->get_results("SELECT * FROM {$wpdb->prefix}bd_webhook_endpoints ORDER BY id ASC",ARRAY_A)?:[];
}

function bd_events_endpoint_create(array $data,int $actor=0): array|WP_Error {
    bd_events_ensure_tables();
    $name=trim((string)($data['name']??''));
    $url=trim((string)($data['url']??''));
    if($name===''||mb_strlen($name)>128) return new WP_Error('bd_bad_name','Name is required',['status'=>400]);
    if(!bd_events_valid_url($url)) return new WP_Error('bd_bad_url','Use an http or https URL',['status'=>400]);
    $events=bd_events_normalize_patterns($data['events']??'');
    if($events===[]) return new WP_Error('bd_bad_events','At least one event pattern is required',['status'=>400]);
    $active=!empty($data['active'])?1:0;
    $secret='bd_evt_'.bin2hex(random_bytes(24));
    $now=bd_events_now();
    global $wpdb;
    $ok=$wpdb->insert("{$wpdb->prefix}bd_webhook_endpoints",[
        'name'=>$name,'url'=>$url,'secret'=>$secret,'events'=>wp_json_encode($events),
        'active'=>$active,'last_delivery_at'=>null,'last_status'=>'',
        'created_at'=>$now,'updated_at'=>$now,
    ]);
    if(!$ok) return new WP_Error('bd_events_save','Could not save the endpoint',['status'=>500]);
    $id=(int)$wpdb->insert_id;
    if(function_exists('bd_audit')) bd_audit($actor>0?$actor:get_current_user_id(),'webhook_endpoint:'.$id,'create','ok');
    return ['ok'=>true,'id'=>$id,'name'=>$name,'url'=>$url,'events'=>$events,'active'=>(bool)$active,'secret'=>$secret];
}

function bd_events_endpoint_update(int $id,array $data,int $actor=0): array|WP_Error {
    bd_events_ensure_tables();
    $existing=bd_events_endpoint_get($id);
    if($existing===null) return new WP_Error('bd_not_found','Not found',['status'=>404]);
    $name=trim((string)($data['name']??$existing['name']));
    $url=trim((string)($data['url']??$existing['url']));
    if($name===''||mb_strlen($name)>128) return new WP_Error('bd_bad_name','Name is required',['status'=>400]);
    if(!bd_events_valid_url($url)) return new WP_Error('bd_bad_url','Use an http or https URL',['status'=>400]);
    $events=bd_events_normalize_patterns($data['events']??$existing['events']);
    if($events===[]) return new WP_Error('bd_bad_events','At least one event pattern is required',['status'=>400]);
    $active=array_key_exists('active',$data)?(!empty($data['active'])?1:0):(int)$existing['active'];
    global $wpdb;
    $wpdb->update("{$wpdb->prefix}bd_webhook_endpoints",[
        'name'=>$name,'url'=>$url,'events'=>wp_json_encode($events),'active'=>$active,'updated_at'=>bd_events_now(),
    ],['id'=>$id]);
    if(function_exists('bd_audit')) bd_audit($actor>0?$actor:get_current_user_id(),'webhook_endpoint:'.$id,'update','ok');
    return ['ok'=>true,'id'=>$id,'name'=>$name,'url'=>$url,'events'=>$events,'active'=>(bool)$active];
}

/** Make a new secret for one endpoint. The old secret stops working at once. */
function bd_events_endpoint_rotate(int $id,int $actor=0): array|WP_Error {
    bd_events_ensure_tables();
    if(bd_events_endpoint_get($id)===null) return new WP_Error('bd_not_found','Not found',['status'=>404]);
    $secret='bd_evt_'.bin2hex(random_bytes(24));
    global $wpdb;
    $wpdb->update("{$wpdb->prefix}bd_webhook_endpoints",['secret'=>$secret,'updated_at'=>bd_events_now()],['id'=>$id]);
    if(function_exists('bd_audit')) bd_audit($actor>0?$actor:get_current_user_id(),'webhook_endpoint:'.$id,'rotate','ok');
    return ['ok'=>true,'id'=>$id,'secret'=>$secret];
}

function bd_events_endpoint_delete(int $id,int $actor=0): array|WP_Error {
    bd_events_ensure_tables();
    if(bd_events_endpoint_get($id)===null) return new WP_Error('bd_not_found','Not found',['status'=>404]);
    global $wpdb;
    $wpdb->delete("{$wpdb->prefix}bd_webhook_endpoints",['id'=>$id]);
    if(function_exists('bd_audit')) bd_audit($actor>0?$actor:get_current_user_id(),'webhook_endpoint:'.$id,'delete','ok');
    return ['ok'=>true,'id'=>$id];
}

function bd_events_endpoint_secret(int $id): string {
    $row=bd_events_endpoint_get($id);
    return $row?(string)$row['secret']:'';
}

/**
 * Deliver due queued rows. Returns counts: processed, delivered, failed, retrying.
 * Retry waits after attempt 1..5: 1 min, 5 min, 30 min, 2 h, 6 h.
 */
function bd_events_deliver(int $limit=20): array {
    bd_events_ensure_tables();
    global $wpdb;
    $now=bd_events_now();
    $rows=$wpdb->get_results($wpdb->prepare("SELECT * FROM {$wpdb->prefix}bd_webhook_outbox WHERE status='queued' AND (next_attempt_at IS NULL OR next_attempt_at<=%s) ORDER BY id ASC LIMIT %d",$now,$limit),ARRAY_A)?:[];
    $out=['processed'=>0,'delivered'=>0,'failed'=>0,'retrying'=>0];
    $delays=[60,300,1800,7200,21600];
    foreach($rows as $row){
        $out['processed']++;
        $id=(int)$row['id'];
        $endpointId=(int)$row['endpoint_id'];
        $endpoint=bd_events_endpoint_get($endpointId);
        $attempts=(int)$row['attempts']+1;
        $max=max(1,(int)$row['max_attempts']);
        if($endpoint===null||(int)$endpoint['active']!==1){
            $err=$endpoint===null?'endpoint missing':'endpoint inactive';
            $wpdb->update("{$wpdb->prefix}bd_webhook_outbox",[
                'status'=>'failed','attempts'=>$attempts,'next_attempt_at'=>null,'last_error'=>$err,'delivered_at'=>null,'updated_at'=>$now,
            ],['id'=>$id]);
            $out['failed']++;
            continue;
        }
        $payload=json_decode((string)$row['payload'],true);
        $payload=is_array($payload)?$payload:[];
        $body=wp_json_encode(['event'=>(string)$row['event'],'delivery_id'=>$id,'payload'=>(object)$payload]);
        if(!is_string($body)) $body='{}';
        $timestamp=(string)time();
        $signature='sha256='.hash_hmac('sha256',$timestamp.'.'.$body,(string)$endpoint['secret']);
        $headers=[
            'Content-Type'=>'application/json',
            'X-BD-Event'=>(string)$row['event'],
            'X-BD-Delivery'=>(string)$id,
            'X-BD-Timestamp'=>$timestamp,
            'X-BD-Signature'=>$signature,
        ];
        $response=wp_remote_post((string)$endpoint['url'],['timeout'=>10,'headers'=>$headers,'body'=>$body]);
        $err=''; $ok=false;
        if(is_wp_error($response)){ $err=$response->get_error_message(); }
        else {
            $code=(int)wp_remote_retrieve_response_code($response);
            $ok=$code>=200&&$code<300;
            if(!$ok) $err='HTTP '.$code;
        }
        if($ok){
            $wpdb->update("{$wpdb->prefix}bd_webhook_outbox",[
                'status'=>'delivered','attempts'=>$attempts,'next_attempt_at'=>null,'last_error'=>'','delivered_at'=>$now,'updated_at'=>$now,
            ],['id'=>$id]);
            $wpdb->update("{$wpdb->prefix}bd_webhook_endpoints",['last_delivery_at'=>$now,'last_status'=>'delivered','updated_at'=>$now],['id'=>$endpointId]);
            $out['delivered']++;
            if(function_exists('bd_audit')) bd_audit(0,'webhook_delivery:'.$id,'delivered','ok');
            continue;
        }
        $terminal=$attempts>=$max;
        $fields=['attempts'=>$attempts,'last_error'=>mb_substr($err,0,255),'delivered_at'=>null,'updated_at'=>$now];
        if($terminal){
            $fields['status']='failed'; $fields['next_attempt_at']=null; $out['failed']++; $endpointStatus='failed';
            if(function_exists('bd_audit')) bd_audit(0,'webhook_delivery:'.$id,'failed','failed');
        } else {
            $delay=$delays[min($attempts-1,count($delays)-1)];
            $fields['status']='queued'; $fields['next_attempt_at']=gmdate('Y-m-d H:i:s',strtotime($now.' UTC')+$delay); $out['retrying']++; $endpointStatus='retry';
        }
        $wpdb->update("{$wpdb->prefix}bd_webhook_outbox",$fields,['id'=>$id]);
        $wpdb->update("{$wpdb->prefix}bd_webhook_endpoints",['last_delivery_at'=>$now,'last_status'=>$endpointStatus,'updated_at'=>$now],['id'=>$endpointId]);
    }
    return $out;
}

/** Put one delivery row back to queued with a fresh attempt count. */
function bd_events_replay(int $id,int $actor=0): array|WP_Error {
    bd_events_ensure_tables();
    global $wpdb;
    $row=$wpdb->get_row($wpdb->prepare("SELECT * FROM {$wpdb->prefix}bd_webhook_outbox WHERE id=%d",$id),ARRAY_A);
    if(!is_array($row)) return new WP_Error('bd_not_found','Not found',['status'=>404]);
    $now=bd_events_now();
    $wpdb->update("{$wpdb->prefix}bd_webhook_outbox",[
        'status'=>'queued','attempts'=>0,'next_attempt_at'=>$now,'last_error'=>'','delivered_at'=>null,'updated_at'=>$now,
    ],['id'=>$id]);
    if(function_exists('bd_audit')) bd_audit($actor>0?$actor:get_current_user_id(),'webhook_delivery:'.$id,'replay','ok');
    return ['ok'=>true,'id'=>$id,'status'=>'queued'];
}

/** Newest delivery rows with their endpoint name and URL. */
function bd_events_recent(int $limit=50): array {
    bd_events_ensure_tables();
    global $wpdb;
    $limit=max(1,min(200,$limit));
    return $wpdb->get_results($wpdb->prepare("SELECT o.*,e.name AS endpoint_name,e.url AS endpoint_url FROM {$wpdb->prefix}bd_webhook_outbox o LEFT JOIN {$wpdb->prefix}bd_webhook_endpoints e ON e.id=o.endpoint_id ORDER BY o.id DESC LIMIT %d",$limit),ARRAY_A)?:[];
}

// --- Admin: endpoints manager + delivery log on the Automation screen ---
add_action('admin_post_bd_events_admin',function(): void {
    if(!current_user_can('manage_options')) wp_die(esc_html('Not allowed.'),403);
    check_admin_referer('bd_events_admin');
    $uid=get_current_user_id();
    $op=sanitize_key((string)($_POST['op']??''));
    $id=(int)($_POST['id']??0);
    $ok=true; $secret='';
    if($op==='save'){
        $data=[
            'name'=>sanitize_text_field(wp_unslash((string)($_POST['name']??''))),
            'url'=>esc_url_raw(wp_unslash((string)($_POST['url']??''))),
            'events'=>sanitize_text_field(wp_unslash((string)($_POST['events']??''))),
            'active'=>!empty($_POST['active']),
        ];
        $res=$id>0?bd_events_endpoint_update($id,$data,$uid):bd_events_endpoint_create($data,$uid);
        if(is_wp_error($res)){ $ok=false; set_transient('bd_events_notice_'.$uid,['error'=>$res->get_error_message()],300); }
        else { if($id===0&&isset($res['secret'])) $secret=(string)$res['secret']; $newId=(int)($res['id']??$id); }
    } elseif($op==='rotate'){
        $res=bd_events_endpoint_rotate($id,$uid);
        if(is_wp_error($res)) $ok=false; else $secret=(string)($res['secret']??'');
    } elseif($op==='delete'){
        $res=bd_events_endpoint_delete($id,$uid);
        if(is_wp_error($res)) $ok=false;
    } elseif($op==='replay'){
        $res=bd_events_replay($id,$uid);
        if(is_wp_error($res)) $ok=false;
    } else $ok=false;
    if($secret!==''){
        $ep=bd_events_endpoint_get((int)($newId??$id));
        set_transient('bd_events_secret_'.$uid,['id'=>(int)($newId??$id),'secret'=>$secret,'name'=>(string)($ep['name']??'')],120);
    }
    if($ok) delete_transient('bd_events_notice_'.$uid);
    wp_safe_redirect(add_query_arg(['page'=>'bd-automation','bd_msg'=>$ok?'done':'error'],admin_url('admin.php')).'#bd-events');
    exit;
});

/** The endpoints manager and delivery log, rendered inside the Automation screen. */
function bd_events_admin_sections(): string {
    $uid=get_current_user_id();
    $h='<div id="bd-events">';
    $notice=get_transient('bd_events_notice_'.$uid);
    if(is_array($notice)&&!empty($notice['error'])) $h.='<div class="notice notice-error"><p>'.esc_html((string)$notice['error']).'</p></div>';
    $once=get_transient('bd_events_secret_'.$uid);
    if(is_array($once)&&!empty($once['secret'])){
        $h.='<div class="notice notice-warning"><p><strong>New endpoint secret (shown once):</strong> <code>'.esc_html((string)$once['secret']).'</code> for '.esc_html((string)($once['name']??('endpoint '.(int)($once['id']??0)))).'. Copy it now. It is not shown again.</p></div>';
        delete_transient('bd_events_secret_'.$uid);
    }
    $endpoints=bd_events_endpoint_list();
    $editId=(int)($_GET['bd_edit']??0);
    $edit=$editId>0?bd_events_endpoint_get($editId):null;
    $editEvents=$edit?bd_events_normalize_patterns((string)$edit['events']):[];

    $h.='<h2>Webhook endpoints</h2><p>Active endpoints receive signed POST calls for the events they subscribe to. Use an exact name (<code>story.published</code>), a prefix (<code>story.*</code>) or <code>*</code>. The secret signs each call: <code>X-BD-Signature: sha256=HMAC-SHA256(secret, timestamp + "." + body)</code>.</p>';
    $h.='<table class="widefat striped"><thead><tr><th>Name</th><th>URL</th><th>Events</th><th>Active</th><th>Last delivery</th><th>Actions</th></tr></thead><tbody>';
    if($endpoints===[]) $h.='<tr><td colspan="6">No endpoints yet.</td></tr>';
    foreach($endpoints as $ep){
        $id=(int)$ep['id'];
        $events=bd_events_normalize_patterns((string)$ep['events']);
        $h.='<tr><td>'.esc_html((string)$ep['name']).'</td><td><code>'.esc_html((string)$ep['url']).'</code></td><td>'.esc_html(implode(', ',$events)).'</td><td>'.((int)$ep['active']===1?'yes':'no').'</td><td>'.esc_html(trim((string)$ep['last_status'].' '.(string)($ep['last_delivery_at']?:''))?:'never').'</td><td>';
        $h.='<a class="button button-small" href="'.esc_url(add_query_arg(['page'=>'bd-automation','bd_edit'=>$id],admin_url('admin.php')).'#bd-events').'">Edit</a> ';
        $h.='<form method="post" action="'.esc_url(admin_url('admin-post.php')).'" style="display:inline"><input type="hidden" name="action" value="bd_events_admin"><input type="hidden" name="op" value="rotate"><input type="hidden" name="id" value="'.esc_attr((string)$id).'">';
        wp_nonce_field('bd_events_admin');
        $h.='<button class="button button-small">Rotate secret</button></form> ';
        $h.='<form method="post" action="'.esc_url(admin_url('admin-post.php')).'" style="display:inline"><input type="hidden" name="action" value="bd_events_admin"><input type="hidden" name="op" value="delete"><input type="hidden" name="id" value="'.esc_attr((string)$id).'">';
        wp_nonce_field('bd_events_admin');
        $h.='<button class="button button-small">Delete</button></form></td></tr>';
    }
    $h.='</tbody></table>';
    $h.='<h3>'.($edit?'Edit endpoint':'Add endpoint').'</h3>';
    $h.='<form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="bd_events_admin"><input type="hidden" name="op" value="save"><input type="hidden" name="id" value="'.esc_attr((string)($edit?(int)$edit['id']:0)).'">';
    wp_nonce_field('bd_events_admin');
    $h.='<table class="form-table"><tr><th><label for="bd-ep-name">Name</label></th><td><input id="bd-ep-name" name="name" type="text" class="regular-text" required value="'.esc_attr((string)($edit['name']??'')).'"></td></tr>';
    $h.='<tr><th><label for="bd-ep-url">URL</label></th><td><input id="bd-ep-url" name="url" type="url" class="regular-text" required placeholder="https://example.com/hook" value="'.esc_attr((string)($edit['url']??'')).'"></td></tr>';
    $h.='<tr><th><label for="bd-ep-events">Events</label></th><td><input id="bd-ep-events" name="events" type="text" class="regular-text" required placeholder="story.*, newsletter.drafted" value="'.esc_attr(implode(', ',$editEvents)).'"></td></tr>';
    $h.='<tr><th>Active</th><td><label><input name="active" type="checkbox" value="1"'.(($edit===null||(int)$edit['active']===1)?' checked':'').'> Send events to this endpoint</label></td></tr></table>';
    $h.='<p><button class="button button-primary">'.($edit?'Save changes':'Add endpoint').'</button>'.($edit?' <a class="button" href="'.esc_url(add_query_arg(['page'=>'bd-automation'],admin_url('admin.php')).'#bd-events').'">Cancel</a>':'').'</p></form>';

    $rows=bd_events_recent(50);
    $h.='<h2>Outbound delivery log</h2><p>Newest 50 delivery rows. A failed row can be replayed. Retries wait 1 min, 5 min, 30 min, 2 h and 6 h, then the row is failed.</p>';
    $h.='<table class="widefat striped"><thead><tr><th>ID</th><th>Event</th><th>Endpoint</th><th>Status</th><th>Attempts</th><th>Next attempt</th><th>Last error</th><th>Created</th><th>Actions</th></tr></thead><tbody>';
    if($rows===[]) $h.='<tr><td colspan="9">No deliveries yet.</td></tr>';
    foreach($rows as $row){
        $rid=(int)$row['id'];
        $h.='<tr><td>'.esc_html((string)$rid).'</td><td><code>'.esc_html((string)$row['event']).'</code></td><td>'.esc_html((string)($row['endpoint_name']??('endpoint '.(int)$row['endpoint_id']))).'</td><td>'.esc_html((string)$row['status']).'</td><td>'.esc_html((int)$row['attempts'].'/'.(int)$row['max_attempts']).'</td><td>'.esc_html((string)($row['next_attempt_at']?:'—')).'</td><td>'.esc_html((string)($row['last_error']?:'—')).'</td><td>'.esc_html((string)$row['created_at']).'</td><td>';
        $h.='<form method="post" action="'.esc_url(admin_url('admin-post.php')).'" style="display:inline"><input type="hidden" name="action" value="bd_events_admin"><input type="hidden" name="op" value="replay"><input type="hidden" name="id" value="'.esc_attr((string)$rid).'">';
        wp_nonce_field('bd_events_admin');
        $h.='<button class="button button-small">Replay</button></form></td></tr>';
    }
    $h.='</tbody></table></div>';
    return $h;
}
