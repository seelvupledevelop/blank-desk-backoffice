<?php
/**
 * JobDesk queue. One row per job item in bd_sched_items.
 *
 * Split of duties (the rule this plugin follows):
 *   Action Scheduler (when installed) = the queue runner. It stores the action
 *     and calls bd_sched_process_item() when the action is due.
 *   Blank Desk = authorization, duplicate prevention, retries, per-item outcome.
 *     Every item has one idempotency key (unique), attempts, max_attempts,
 *     next_run_at, an outcome text and a traceable Action Scheduler id.
 *
 * When Action Scheduler is not installed, the real cron loop calls
 * bd_sched_run_due() and the same item table is drained.
 */
declare(strict_types=1);
defined('ABSPATH')||exit;

const BD_SCHED_RETENTION_DAYS=90;
const BD_SCHED_MAX_ATTEMPTS=10;

function bd_sched_table(): string {
    global $wpdb;
    return $wpdb->prefix.'bd_sched_items';
}

/** Create the item table. Safe on every load: dbDelta only adds what is missing. */
function bd_sched_install(): void {
    global $wpdb;
    if((string)get_option('bd_sched_schema','')==='2') return;
    require_once ABSPATH.'wp-admin/includes/upgrade.php';
    $charset=$wpdb->get_charset_collate();
    $table=bd_sched_table();
    dbDelta("CREATE TABLE {$table} (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        item_key VARCHAR(191) NOT NULL,
        kind VARCHAR(64) NOT NULL,
        target VARCHAR(255) NOT NULL DEFAULT '',
        payload LONGTEXT NULL,
        status VARCHAR(16) NOT NULL DEFAULT 'queued',
        attempts INT NOT NULL DEFAULT 0,
        max_attempts INT NOT NULL DEFAULT 3,
        as_action_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
        outcome TEXT NULL,
        last_error TEXT NULL,
        next_run_at DATETIME NULL,
        created_at DATETIME NOT NULL,
        updated_at DATETIME NOT NULL,
        PRIMARY KEY (id),
        UNIQUE KEY item_key (item_key),
        KEY status_next (status,next_run_at),
        KEY kind_status (kind,status),
        KEY status_id (status,id)
    ) {$charset};");
    update_option('bd_sched_schema','2',false);
}

/** Is Action Scheduler installed and callable? It is the queue runner when it is. */
function bd_sched_action_scheduler_available(): bool {
    return function_exists('as_schedule_single_action')&&function_exists('as_enqueue_async_action');
}

/**
 * Authorization. Blank Desk owns it, not the queue runner.
 *   actor 'system'  : real cron or WP-CLI, or the bd_sched_system_authorized filter
 *   actor 'user'    : a signed-in user. provider_work and bulk need manage_options;
 *                     publish_story and notification need edit_posts.
 * A guest is always refused.
 */
function bd_sched_can_enqueue(string $kind, array $opts=[]): bool {
    $actor=(string)($opts['actor']??'user');
    if($actor==='system'){
        return (bool)apply_filters('bd_sched_system_authorized',(defined('WP_CLI')&&WP_CLI)||(function_exists('wp_doing_cron')&&wp_doing_cron()));
    }
    if(!is_user_logged_in()) return false;
    if(in_array($kind,['provider_work','bulk'],true)) return current_user_can('manage_options');
    return current_user_can('edit_posts');
}

/** UTC now in MySQL format: the queue clock, never the site timezone. */
function bd_sched_utc(int $offsetSeconds=0): string {
    return gmdate('Y-m-d H:i:s',time()+$offsetSeconds);
}

/**
 * Queue one item. Duplicate prevention is the unique item_key:
 * a second enqueue with the same key returns the existing item and writes nothing.
 * Returns ['ok'=>bool,'id'=>int,'duplicate'=>bool,'status'=>string,'error'=>string,'as_action_id'=>int].
 */
function bd_sched_enqueue(string $kind, array $payload=[], array $opts=[]): array {
    global $wpdb;
    $kind=sanitize_key($kind);
    if($kind===''||strlen($kind)>64) return ['ok'=>false,'id'=>0,'duplicate'=>false,'status'=>'','error'=>'bad_kind','as_action_id'=>0];
    if(!bd_sched_can_enqueue($kind,$opts)) return ['ok'=>false,'id'=>0,'duplicate'=>false,'status'=>'','error'=>'not_allowed','as_action_id'=>0];
    $target=substr((string)($opts['target']??''),0,255);
    $json=wp_json_encode($payload);
    if(!is_string($json)) $json='{}';
    $key=(string)($opts['key']??'');
    if($key==='') $key=sha1($kind.'|'.$target.'|'.$json);
    $key=substr(sanitize_text_field($key),0,191);
    $table=bd_sched_table();
    $existing=$wpdb->get_row($wpdb->prepare("SELECT id,status,as_action_id FROM {$table} WHERE item_key=%s",$key),ARRAY_A);
    if($existing){
        return ['ok'=>true,'id'=>(int)$existing['id'],'duplicate'=>true,'status'=>(string)$existing['status'],'error'=>'','as_action_id'=>(int)$existing['as_action_id']];
    }
    $max=max(1,min(BD_SCHED_MAX_ATTEMPTS,(int)($opts['max_attempts']??3)));
    $delay=max(0,(int)($opts['delay']??0));
    $now=bd_sched_utc();
    $next=bd_sched_utc($delay);
    $ok=$wpdb->insert($table,[
        'item_key'=>$key,'kind'=>$kind,'target'=>$target,'payload'=>$json,
        'status'=>'queued','attempts'=>0,'max_attempts'=>$max,'as_action_id'=>0,
        'outcome'=>'queued','last_error'=>'','next_run_at'=>$next,
        'created_at'=>$now,'updated_at'=>$now,
    ]);
    if($ok===false){
        // Race on the unique key: treat as duplicate of the row that won.
        $again=$wpdb->get_row($wpdb->prepare("SELECT id,status,as_action_id FROM {$table} WHERE item_key=%s",$key),ARRAY_A);
        if($again) return ['ok'=>true,'id'=>(int)$again['id'],'duplicate'=>true,'status'=>(string)$again['status'],'error'=>'','as_action_id'=>(int)$again['as_action_id']];
        return ['ok'=>false,'id'=>0,'duplicate'=>false,'status'=>'','error'=>'insert_failed','as_action_id'=>0];
    }
    $id=(int)$wpdb->insert_id;
    $asId=0;
    if(bd_sched_action_scheduler_available()){
        $asId=(int)as_schedule_single_action(time()+$delay,'bd_sched_process_item',[$id],'bd-desk',false,0);
        if($asId>0) $wpdb->update($table,['as_action_id'=>$asId,'updated_at'=>bd_sched_utc()],['id'=>$id]);
    }
    if(function_exists('bd_audit')) bd_audit(0,'sched:'.$kind,'enqueued','item '.$id);
    bd_sched_health_invalidate();
    return ['ok'=>true,'id'=>$id,'duplicate'=>false,'status'=>'queued','error'=>'','as_action_id'=>$asId];
}

/** The default handlers. A site adds or replaces handlers with the bd_sched_handlers filter. */
function bd_sched_handlers(): array {
    $handlers=[
        'publish_story'=>function(array $item): array {
            $p=json_decode((string)($item['payload']??''),true); $p=is_array($p)?$p:[];
            $id=(int)($p['story_id']??0);
            if($id<=0||get_post_type($id)!=='bd_story') return ['status'=>'failed','outcome'=>'story not found','error'=>'story not found: '.$id];
            if(get_post_status($id)==='publish') return ['status'=>'done','outcome'=>'already published: story '.$id,'error'=>''];
            $actor=(int)($p['actor']??0);
            // Respect the editorial workflow: bd_publish() checks the actor's desk seat and approval.
            if(function_exists('bd_publish')){
                $r=bd_publish($id,$actor);
                if(is_array($r)&&isset($r['error'])) return ['status'=>'failed','outcome'=>'publish denied: '.$r['error'],'error'=>(string)$r['error']];
                if(get_post_status($id)!=='publish') return ['status'=>'failed','outcome'=>'publish failed for story '.$id,'error'=>'publish failed'];
                return ['status'=>'done','outcome'=>'published story '.$id,'error'=>''];
            }
            wp_update_post(['ID'=>$id,'post_status'=>'publish']);
            if(get_post_status($id)!=='publish') return ['status'=>'failed','outcome'=>'publish failed for story '.$id,'error'=>'publish failed'];
            return ['status'=>'done','outcome'=>'published story '.$id,'error'=>''];
        },
        'bulk'=>function(array $item): array {
            $p=json_decode((string)($item['payload']??''),true); $p=is_array($p)?$p:[];
            $action=(string)($p['action']??''); $ids=array_map('intval',(array)($p['items']??[]));
            if(!in_array($action,['publish','unpublish'],true)||$ids===[]) return ['status'=>'failed','outcome'=>'bad bulk request','error'=>'bad bulk request'];
            $actor=(int)($p['actor']??0);
            $per=[]; $done=0; $skipped=0;
            foreach($ids as $id){
                if($id<=0||get_post_type($id)!=='bd_story'){ $per[]=$id.':missing'; $skipped++; continue; }
                if($action==='publish'){
                    if(function_exists('bd_publish')){
                        $r=bd_publish($id,$actor);
                        $s=(is_array($r)&&isset($r['error']))?'failed:'.$r['error']:(get_post_status($id)==='publish'?'published':'failed');
                    } else {
                        wp_update_post(['ID'=>$id,'post_status'=>'publish']);
                        $s=get_post_status($id)==='publish'?'published':'failed';
                    }
                } else {
                    if(function_exists('bd_workflow_bypass')){ bd_workflow_bypass(true); wp_update_post(['ID'=>$id,'post_status'=>'draft']); bd_workflow_bypass(false); }
                    else wp_update_post(['ID'=>$id,'post_status'=>'draft']);
                    $s=get_post_status($id)==='draft'?'unpublished':'failed';
                }
                $per[]=$id.':'.$s;
                if(!str_starts_with($s,'failed')&&$s!=='missing') $done++; else $skipped++;
            }
            return ['status'=>'done','outcome'=>wp_json_encode(['items'=>$per,'done'=>$done,'skipped'=>$skipped]),'error'=>''];
        },
        'notification'=>function(array $item): array {
            $p=json_decode((string)($item['payload']??''),true); $p=is_array($p)?$p:[];
            $to=(string)($p['to']??''); $subject=(string)($p['subject']??'');
            if($to===''||$subject==='') return ['status'=>'failed','outcome'=>'bad notification payload','error'=>'to and subject are required'];
            return ['status'=>'done','outcome'=>'notification recorded for '.$to.': '.mb_substr($subject,0,120),'error'=>''];
        },
        'provider_work'=>function(array $item): array {
            $p=json_decode((string)($item['payload']??''),true); $p=is_array($p)?$p:[];
            $provider=sanitize_key((string)($p['provider']??''));
            $map=(array)apply_filters('bd_sched_provider_handlers',[]);
            if($provider===''||!isset($map[$provider])||!is_callable($map[$provider])){
                return ['status'=>'refused','outcome'=>'refused: provider handler not registered','error'=>'provider handler not registered: '.$provider];
            }
            $r=$map[$provider]($item,$p);
            if(!is_array($r)) return ['status'=>'failed','outcome'=>'provider returned no result','error'=>'provider returned no result'];
            $st=(string)($r['status']??'failed');
            if(!in_array($st,['done','failed','refused'],true)) $st='failed';
            return ['status'=>$st,'outcome'=>(string)($r['outcome']??$st),'error'=>(string)($r['error']??'')];
        },
    ];
    return (array)apply_filters('bd_sched_handlers',$handlers);
}

/**
 * Process one item and record its per-item outcome. Idempotent to call:
 * only a queued item is claimed; anything else returns not_queued and writes nothing.
 */
function bd_sched_process_item(int $id): array {
    global $wpdb;
    $table=bd_sched_table();
    $item=$wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE id=%d",$id),ARRAY_A);
    if(!$item) return ['ok'=>false,'status'=>'','error'=>'not_found'];
    if((string)$item['status']!=='queued') return ['ok'=>false,'status'=>(string)$item['status'],'error'=>'not_queued'];
    $now=bd_sched_utc();
    $claimed=$wpdb->query($wpdb->prepare("UPDATE {$table} SET status='running', updated_at=%s WHERE id=%d AND status='queued'",$now,$id));
    if((int)$claimed!==1) return ['ok'=>false,'status'=>'running','error'=>'not_queued'];
    $attempts=(int)$item['attempts']+1;
    $handlers=bd_sched_handlers();
    $kind=(string)$item['kind'];
    if(!isset($handlers[$kind])||!is_callable($handlers[$kind])){
        $r=['status'=>'failed','outcome'=>'no handler for kind: '.$kind,'error'=>'no handler for kind: '.$kind];
    } else {
        try { $r=$handlers[$kind]($item); if(!is_array($r)) $r=['status'=>'failed','outcome'=>'handler returned no result','error'=>'handler returned no result']; }
        catch(Throwable $e){ $r=['status'=>'failed','outcome'=>'handler error: '.$e->getMessage(),'error'=>$e->getMessage()]; }
    }
    $status=(string)($r['status']??'failed');
    if(!in_array($status,['done','failed','refused'],true)) $status='failed';
    $outcome=(string)($r['outcome']??$status);
    $error=(string)($r['error']??'');
    $fields=['attempts'=>$attempts,'updated_at'=>bd_sched_utc()];
    if($status==='failed'&&$attempts<(int)$item['max_attempts']){
        $backoff=max(1,(int)apply_filters('bd_sched_backoff_seconds',300,$item));
        $fields['status']='queued';
        $fields['outcome']='retry '.$attempts.'/'.(int)$item['max_attempts'].': '.mb_substr($outcome,0,200);
        $fields['last_error']=mb_substr($error!==''?$error:$outcome,0,500);
        $fields['next_run_at']=bd_sched_utc($backoff);
        $result=['ok'=>true,'status'=>'queued','attempts'=>$attempts,'outcome'=>$fields['outcome']];
    } elseif($status==='failed'){
        $fields['status']='failed';
        $fields['outcome']='failed after '.$attempts.' attempt(s): '.mb_substr($outcome,0,200);
        $fields['last_error']=mb_substr($error!==''?$error:$outcome,0,500);
        $fields['next_run_at']=null;
        $result=['ok'=>true,'status'=>'failed','attempts'=>$attempts,'outcome'=>$fields['outcome']];
    } else {
        $fields['status']=$status;
        $fields['outcome']=mb_substr($outcome,0,2000);
        $fields['last_error']=$status==='refused'?mb_substr($error!==''?$error:$outcome,0,500):'';
        $fields['next_run_at']=null;
        $result=['ok'=>true,'status'=>$status,'attempts'=>$attempts,'outcome'=>$fields['outcome']];
    }
    $wpdb->update($table,$fields,['id'=>$id]);
    if(function_exists('bd_audit')) bd_audit(0,'sched:'.$kind,$fields['status'],'item '.$id);
    bd_sched_health_invalidate();
    return $result;
}
add_action('bd_sched_process_item',function($id){ bd_sched_process_item((int)$id); },10,1);

/** Drain due items from our own queue. The real cron calls this when Action Scheduler is absent. */
function bd_sched_run_due(int $limit=20, bool $ignoreSchedule=false): array {
    global $wpdb;
    $table=bd_sched_table();
    $out=['processed'=>0,'done'=>0,'failed'=>0,'refused'=>0,'retries'=>0];
    if(bd_sched_action_scheduler_available()){
        // Action Scheduler runs its own actions. Only items with no AS action id are ours.
        $sql=$wpdb->prepare("SELECT id FROM {$table} WHERE status='queued' AND as_action_id=0 ORDER BY id ASC LIMIT %d",$limit);
    } elseif($ignoreSchedule){
        $sql=$wpdb->prepare("SELECT id FROM {$table} WHERE status='queued' ORDER BY id ASC LIMIT %d",$limit);
    } else {
        $now=bd_sched_utc();
        $sql=$wpdb->prepare("SELECT id FROM {$table} WHERE status='queued' AND (next_run_at IS NULL OR next_run_at <= %s) ORDER BY id ASC LIMIT %d",$now,$limit);
    }
    $ids=$wpdb->get_col($sql)?:[];
    foreach($ids as $id){
        $r=bd_sched_process_item((int)$id);
        $out['processed']++;
        $st=(string)($r['status']??'');
        if($st==='done') $out['done']++;
        elseif($st==='failed') $out['failed']++;
        elseif($st==='refused') $out['refused']++;
        elseif($st==='queued') $out['retries']++;
    }
    return $out;
}

/** Invalidate the cached scheduler health (call after every write to bd_sched_items). */
function bd_sched_health_invalidate(): void {
    delete_transient('bd_sched_health_cache');
}

/** Counts by status and kind for the admin screen, REST and health. */
function bd_sched_health(bool $fresh=false): array {
    global $wpdb;
    if(!$fresh){
        $cached=get_transient('bd_sched_health_cache');
        if(is_array($cached)) return $cached;
    }
    $table=bd_sched_table();
    $counts=['queued'=>0,'running'=>0,'done'=>0,'failed'=>0,'refused'=>0];
    $rows=$wpdb->get_results("SELECT status,COUNT(*) n FROM {$table} GROUP BY status",ARRAY_A)?:[];
    foreach($rows as $r) if(isset($counts[(string)$r['status']])) $counts[(string)$r['status']]=(int)$r['n'];
    $kinds=$wpdb->get_results("SELECT kind,status,COUNT(*) n FROM {$table} GROUP BY kind,status ORDER BY kind",ARRAY_A)?:[];
    $out=['counts'=>$counts,'kinds'=>$kinds,'runner'=>bd_sched_action_scheduler_available()?'action-scheduler':'real-cron'];
    set_transient('bd_sched_health_cache',$out,60);
    return $out;
}

/** Recent items, newest first. Pass a status to filter. */
function bd_sched_items(int $limit=50, string $status=''): array {
    global $wpdb;
    $table=bd_sched_table();
    if($status!==''){
        $rows=$wpdb->get_results($wpdb->prepare("SELECT * FROM {$table} WHERE status=%s ORDER BY id DESC LIMIT %d",$status,$limit),ARRAY_A);
    } else {
        $rows=$wpdb->get_results($wpdb->prepare("SELECT * FROM {$table} ORDER BY id DESC LIMIT %d",$limit),ARRAY_A);
    }
    return is_array($rows)?$rows:[];
}

/** Remove terminal items older than the retention window. Returns the deleted count. */
function bd_sched_purge_old(?string $today=null): int {
    global $wpdb;
    $today=$today??gmdate('Y-m-d');
    $cut=gmdate('Y-m-d H:i:s',strtotime($today.' 00:00:00 UTC')-BD_SCHED_RETENTION_DAYS*86400);
    $n=(int)$wpdb->query($wpdb->prepare('DELETE FROM '.bd_sched_table()." WHERE status IN ('done','failed','refused') AND updated_at < %s",$cut));
    bd_sched_health_invalidate();
    return $n;
}

/** Cancel one queued or failed item. Returns ['ok'=>true,'id'=>..,'status'=>'cancelled'] or ['error'=>code]. */
function bd_sched_cancel(int $id): array {
    global $wpdb;
    bd_sched_install();
    $table=bd_sched_table();
    $row=$wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE id=%d",$id),ARRAY_A);
    if(!$row) return ['error'=>'not_found'];
    if(!in_array((string)$row['status'],['queued','failed','running'],true)) return ['error'=>'not_cancellable'];
    $ok=$wpdb->update($table,['status'=>'cancelled','outcome'=>'cancelled','updated_at'=>bd_sched_utc()],['id'=>$id],['%s','%s','%s'],['%d']);
    if($ok===false) return ['error'=>'write_failed'];
    bd_sched_health_invalidate();
    return ['ok'=>true,'id'=>$id,'status'=>'cancelled'];
}

/** Put one failed, refused or cancelled item back in the queue. Returns the new status. */
function bd_sched_retry(int $id): array {
    global $wpdb;
    bd_sched_install();
    $table=bd_sched_table();
    $row=$wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE id=%d",$id),ARRAY_A);
    if(!$row) return ['error'=>'not_found'];
    if(!in_array((string)$row['status'],['failed','refused','cancelled'],true)) return ['error'=>'not_retryable'];
    $now=bd_sched_utc();
    $ok=$wpdb->update($table,['status'=>'queued','attempts'=>0,'outcome'=>'retry_queued','last_error'=>'','next_run_at'=>$now,'updated_at'=>$now],['id'=>$id],['%s','%d','%s','%s','%s','%s'],['%d']);
    if($ok===false) return ['error'=>'write_failed'];
    $asId=0;
    if(bd_sched_action_scheduler_available()){
        $asId=(int)as_schedule_single_action(time(),'bd_sched_process_item',[$id],'bd-desk',false,0);
        if($asId>0) $wpdb->update($table,['as_action_id'=>$asId,'updated_at'=>bd_sched_utc()],['id'=>$id]);
    }
    bd_sched_health_invalidate();
    return ['ok'=>true,'id'=>$id,'status'=>'queued','as_action_id'=>$asId];
}
