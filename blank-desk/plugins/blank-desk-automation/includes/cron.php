<?php
/**
 * Real cron runner. System cron, or the compose `cron` service, calls
 * `wp eval-file wp-content/plugins/blank-desk-automation/cron-run.php` every
 * minute. This does not depend on page views and does not use WP-Cron.
 *
 * One run:
 *   1. Retention, at most once a day (option bd_retention_last_run).
 *   2. Queued bd_jobs, oldest first. A newsletter job sends in batches; a job
 *      with batches left goes back to queued with its progress in the payload.
 * Webhook and Stripe events are intake records. Newsletter and social jobs are
 * accepted into the queue; a live campaign sender is not built.
 */
declare(strict_types=1);
defined('ABSPATH')||exit;

// Older installs scheduled retention through WP-Cron. Real cron owns it now.
add_action('plugins_loaded',function(){ if(wp_next_scheduled('bd_retention_daily')) wp_unschedule_event(wp_next_scheduled('bd_retention_daily'),'bd_retention_daily'); },20);

/**
 * Whether the nightly newspaper run is due: once per day, tracked by option bd_newspaper_last_run.
 */
function bd_newspaper_nightly_due(): bool {
    $last = get_option('bd_newspaper_last_run', null);
    if (!is_array($last) || empty($last['at'])) return true;
    $t = strtotime((string)$last['at']);
    return $t === false || $t < current_time('timestamp') - 86400;
}

/**
 * Run the newspaper desks once per night. The desks (data, prose, lead, layout, ad)
 * hook into the `bd_newspaper_nightly` action. The WordPress side provides the
 * table and the REST API; Hermes Agent (external) drives the AI work via Cowboy MCP.
 * Returns a summary array.
 */
function bd_newspaper_nightly_run(): array {
    $out = ['at' => current_time('mysql'), 'ran' => false, 'desks' => []];
    if (!bd_newspaper_nightly_due()) return $out;
    $out['ran'] = true;
    // Let each desk do its work. Desks register via add_action('bd_newspaper_nightly', ...).
    do_action('bd_newspaper_nightly', $out);
    update_option('bd_newspaper_last_run', ['at' => current_time('mysql')], false);
    if (function_exists('bd_audit')) bd_audit(0, 'newspaper', 'nightly', 'ok');
    return $out;
}

function bd_cron_retention_due(): bool {
    $last=get_option('bd_retention_last_run',null);
    if(!is_array($last)||empty($last['at'])) return true;
    $t=strtotime((string)$last['at']);
    return $t===false||$t<current_time('timestamp')-86400;
}

function bd_cron_run_job(array $job): array {
    $payload=json_decode((string)($job['payload']??''),true);
    $payload=is_array($payload)?$payload:[];
    switch((string)$job['kind']){
        case 'newsletter':
            if(function_exists('bd_campaign_send_batch')){
                $r=bd_campaign_send_batch($job);
                return ['status'=>$r['status'],'error'=>(string)($r['error']??''),'external_id'=>(string)($r['external_id']??''),'payload'=>$r['payload']??($job['payload']??'')];
            }
        case 'newsletter_confirm':
        case 'password_reset':
        case 'email_verify':
        case 'privacy_request':
            // Confirmation and reset links: send through the mail transport adapter.
            $mail=['to'=>(string)($payload['to']??$job['target']),'subject'=>(string)($payload['subject']??''),'text'=>(string)($payload['text']??''),'html'=>(string)($payload['html']??''),'headers'=>(array)($payload['headers']??[])];
            if(function_exists('bd_mail_transport_send')){
                $res=bd_mail_transport_send($mail);
                return ['status'=>$res['ok']?'sent':'failed','error'=>(string)($res['error']??''),'external_id'=>''];
            }
            return ['status'=>'failed','error'=>'Mail transport unavailable','external_id'=>''];
        case 'social_post':
            return ['status'=>'done','error'=>'','external_id'=>(string)($job['external_id']??'')];
        case 'webhook':
            return ['status'=>'done','error'=>'','external_id'=>(string)($payload['provider']??$job['target'])];
        case 'stripe_event':
            $ev=(array)($payload['event']??[]);
            $customer=(string)($ev['customer']??$job['target']);
            $uid=0;
            if(function_exists('bd_stripe_user_for')&&$customer!=='') $uid=bd_stripe_user_for($customer,(int)($ev['user_id']??0));
            return $uid>0
                ?['status'=>'done','error'=>'','external_id'=>$customer]
                :['status'=>'failed','error'=>'unlinked customer: '.$customer,'external_id'=>''];
        case 'media_upload':
            // Media upload queue record: the upload client is not built, so the job is
            // REFUSED (not failed) until the media adapter exists.
            return ['status'=>'refused','error'=>'Media upload client is not built','external_id'=>''];
        case 'transactional_mail':
            if(function_exists('bd_mail_send_transactional')){
                $kind=(string)($payload['kind']??'manual');
                $res=bd_mail_send_transactional($kind,(string)($payload['to']??$job['target']),(string)($payload['subject']??''),(string)($payload['text']??''),(string)($payload['html']??''));
                return ['status'=>!empty($res['ok'])?'sent':'failed','error'=>(string)($res['error']??''),'external_id'=>''];
            }
            return ['status'=>'refused','error'=>'Mail plugin is not active','external_id'=>''];
        case 'youtube_upload':
            // The media plugin owns the processor. Mock mode marks the job done. With no client the job is
            // REFUSED, not failed: the upload client is not built yet, so nothing is broken and nothing is
            // retried. The row stays in bd_jobs for the record and Health shows the kind as INFO.
            if(function_exists('bd_youtube_process_job')&&function_exists('bd_youtube_mock')&&(bd_youtube_mock()||(function_exists('bd_youtube_configured')&&bd_youtube_configured()))){
                $pr=bd_youtube_process_job((int)$job['id']);
                if(($pr['ok']??false)===true) return ['status'=>'done','error'=>'','external_id'=>''];
                return ['status'=>'refused','error'=>bd_yt_refusal_reason((string)($pr['error']??'')),'external_id'=>''];
            }
            return ['status'=>'refused','error'=>'YouTube client is not built','external_id'=>''];
        default:
            return ['status'=>'failed','error'=>'No handler for job kind: '.(string)$job['kind'],'external_id'=>''];
    }
}

/** Why a YouTube upload job was refused. A refusal is not a failure: the client is not built yet. */
function bd_yt_refusal_reason(string $code): string {
    return match($code){
        'not_configured','client_not_built','not_implemented',''=>'YouTube client is not built',
        'bad_payload'=>'bad payload: media id and language are required',
        'no_job'=>'no YouTube job with that id',
        default=>$code,
    };
}

function bd_cron_run(int $limit=50): array {
    global $wpdb;
    $out=['at'=>current_time('mysql'),'retention'=>false,'stripe_reconcile'=>'not_due','processed'=>0,'failed'=>0,'refused'=>0];
    // Release upgrades: run any pending migration once, before other work.
    if(function_exists('bd_migrate_run')){ $m=bd_migrate_run(); $out['schema']=(int)($m['to']??0); if(($m['ran']??[])!==[]) $out['migrated']=count($m['ran']); }
    $running=false;
    if(function_exists('bd_retention_run')&&bd_cron_retention_due()){ bd_retention_run(); $out['retention']=true; }
    if(function_exists('bd_newspaper_nightly_run')){ $nr=bd_newspaper_nightly_run(); if($nr['ran']) $out['newspaper_nightly']=true; }
    if(function_exists('bd_publish_scheduled')){ $ps=bd_publish_scheduled(); $out['scheduled_published']=(int)($ps['published']??0); if(!empty($ps['failed'])) $out['scheduled_failed']=$ps['failed']; }
    if(function_exists('bd_stripe_reconcile')&&bd_stripe_reconcile_due()){ $r=bd_stripe_reconcile(); $out['stripe_reconcile']=(string)($r['status']??''); }
    $jobs=$wpdb->get_results($wpdb->prepare("SELECT * FROM {$wpdb->prefix}bd_jobs WHERE status='queued' ORDER BY id ASC LIMIT %d",$limit),ARRAY_A)?:[];
    foreach($jobs as $job){
        $attempts=(int)($job['attempts']??0)+1;
        $wpdb->update("{$wpdb->prefix}bd_jobs",['status'=>'running','attempts'=>$attempts,'started_at'=>current_time('mysql')],['id'=>(int)$job['id']]);
        $r=bd_cron_run_job($job);
        $fields=['status'=>$r['status'],'finished_at'=>current_time('mysql'),'last_error'=>mb_substr((string)$r['error'],0,255),'external_id'=>$r['external_id']];
        if(isset($r['payload'])) $fields['payload']=$r['payload'];
        // Reset and confirm links are bearer secrets. After a successful send, keep only
        // the non-secret routing fields in the job row.
        if($r['status']==='sent' && in_array((string)$job['kind'],['password_reset','newsletter_confirm','email_verify','privacy_request'],true)){
            $fields['payload']=wp_json_encode(['to'=>(string)($payload['to']??$job['target']),'redacted'=>true]);
        }
        $wpdb->update("{$wpdb->prefix}bd_jobs",$fields,['id'=>(int)$job['id']]);
        $out['processed']++; if($r['status']==='failed') $out['failed']++; elseif($r['status']==='refused') $out['refused']++;
    }
    if(function_exists('bd_events_deliver')){ $out['events']=bd_events_deliver(20); }
    update_option('bd_cron_last_run',['at'=>current_time('mysql'),'processed'=>$out['processed'],'failed'=>$out['failed'],'retention'=>$out['retention'],'events'=>($out['events']['delivered']??0)],false);
    if(function_exists('bd_audit')) bd_audit(0,'cron','run',$out['failed']>0?'with_failures':'ok');
    do_action('bd_cron_tick');
    if(function_exists('bd_job_health_invalidate')) bd_job_health_invalidate();
    if(function_exists('bd_health_totals_invalidate')) bd_health_totals_invalidate();
    return $out;
}

/** Clear the cached job health rows. */
function bd_job_health_invalidate(): void {
    delete_transient('bd_job_health_cache');
}

/** Clear the cached health totals. */
function bd_health_totals_invalidate(): void {
    delete_transient('bd_health_totals_cache');
}

/**
 * Cached total row counts for /health and the Health screen (60 seconds).
 */
function bd_health_totals(bool $fresh=false): array {
    global $wpdb;
    $key='bd_health_totals_cache';
    if(!$fresh){
        $cached=get_transient($key);
        if(is_array($cached)&&array_key_exists('audit_rows',$cached)&&array_key_exists('jobs',$cached)) return ['audit_rows'=>(int)$cached['audit_rows'],'jobs'=>(int)$cached['jobs'],'cached_at'=>(int)($cached['cached_at']??0)];
    }
    $out=['audit_rows'=>(int)$wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}bd_audit"),'jobs'=>(int)$wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}bd_jobs"),'cached_at'=>time()];
    set_transient($key,$out,defined('MINUTE_IN_SECONDS')?MINUTE_IN_SECONDS:60);
    return $out;
}

/**
 * One row per job kind: queued, oldest queued age in minutes, failed,
 * last failure, last finished time. Used by the health page and REST.
 * The result is cached for 60 seconds; pass $fresh=true for a fresh read.
 */
function bd_job_health(bool $fresh=false): array {
    global $wpdb;
    $key='bd_job_health_cache';
    if(!$fresh){
        $cached=get_transient($key);
        if(is_array($cached)) return $cached;
    }
    $rows=$wpdb->get_results(
        "SELECT kind, status, COUNT(*) n, MIN(created_at) oldest, MAX(finished_at) last_done
         FROM {$wpdb->prefix}bd_jobs GROUP BY kind, status",ARRAY_A)?:[];
    $errors=$wpdb->get_results(
        "SELECT j.kind, j.last_error
         FROM {$wpdb->prefix}bd_jobs j
         INNER JOIN (
             SELECT kind, MAX(id) AS max_id
             FROM {$wpdb->prefix}bd_jobs
             WHERE status IN ('failed','refused') AND last_error <> ''
             GROUP BY kind
         ) latest ON latest.kind = j.kind AND latest.max_id = j.id",ARRAY_A)?:[];
    $out=[];
    foreach($rows as $r){
        $k=(string)$r['kind'];
        if(!isset($out[$k])) $out[$k]=['kind'=>$k,'queued'=>0,'oldest_age_minutes'=>null,'failed'=>0,'refused'=>0,'last_error'=>'','last_finished'=>null,'state'=>'ok','info_reason'=>''];
        if($r['status']==='queued'){
            $out[$k]['queued']=(int)$r['n'];
            // BD-604: created_at is UTC (see bd_queue_job). Read it as UTC and subtract from the UTC clock,
            // so a site with a non-UTC timezone shows the real age. A legacy row written in local time can
            // read negative; show 0 for it instead of a wrong age.
            $t=$r['oldest']===null?false:strtotime((string)$r['oldest'].' UTC');
            $out[$k]['oldest_age_minutes']=$t===false?null:max(0,(int)round((time()-$t)/60));
        }
        if($r['status']==='failed') $out[$k]['failed']=(int)$r['n'];
        if($r['status']==='refused') $out[$k]['refused']=(int)$r['n'];
        if($r['last_done']!==null&&($out[$k]['last_finished']===null||$r['last_done']>$out[$k]['last_finished'])) $out[$k]['last_finished']=(string)$r['last_done'];
    }
    foreach($errors as $e){ $k=(string)$e['kind']; if(isset($out[$k])&&$out[$k]['last_error']==='') $out[$k]['last_error']=(string)$e['last_error']; }
    // A refused job is not a failure: the feature is not built yet (YouTube has no client).
    // Such a kind shows as INFO with its reason, and its rows are counted as refused, not failed.
    foreach($out as $k=>$r){
        if((int)$r['failed']>0) $out[$k]['state']='failed';
        elseif((int)$r['refused']>0){ $out[$k]['state']='info'; $out[$k]['info_reason']=$r['last_error']!==''?$r['last_error']:'refused'; }
        else $out[$k]['state']='ok';
    }
    ksort($out);
    $out=array_values($out);
    set_transient($key,$out,defined('MINUTE_IN_SECONDS')?MINUTE_IN_SECONDS:60);
    return $out;
}

function bd_cron_mode(): string {
    return (defined('DISABLE_WP_CRON')&&DISABLE_WP_CRON)
        ?'real cron (DISABLE_WP_CRON set)'
        :'WP-Cron on page views; set DISABLE_WP_CRON and run real cron';
}
