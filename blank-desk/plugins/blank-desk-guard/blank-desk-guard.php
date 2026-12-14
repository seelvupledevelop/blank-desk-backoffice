<?php
/**
 * Plugin Name: Blank Desk Guard
 * Description: Audit, diagnostics, security policies.
 * Version: 0.3.1
 * Requires at least: 6.5
 * Requires PHP: 8.2
 * Author: Eclectic Edition
 * Text Domain: blank-desk-guard
 */
declare(strict_types=1);
defined('ABSPATH')||exit;

require_once __DIR__.'/includes/mfa.php';
require_once __DIR__.'/includes/break-glass.php';
require_once __DIR__.'/includes/admin.php';
require_once __DIR__.'/includes/perf.php';

/**
 * Write one audit row. Returns true on success and false on a failed insert.
 * A failure sets the bd_audit_last_error option (shown on the Health screen) and
 * writes the error log. A later success clears the option.
 */
function bd_audit(int $actor,string $target,string $action,string $outcome): bool {
    global $wpdb;
    $ok=$wpdb->insert("{$wpdb->prefix}bd_audit",['actor'=>$actor,'target'=>$target,'action'=>$action,'outcome'=>$outcome,'request_id'=>wp_generate_password(12,false),'created_at'=>current_time('mysql')]);
    if($ok===false){
        $err=substr((string)$wpdb->last_error,0,300);
        update_option('bd_audit_last_error',['at'=>current_time('mysql'),'error'=>$err!==''?$err:'insert returned false'],false);
        error_log('Blank Desk: audit write failed: '.($err!==''?$err:'insert returned false'));
        return false;
    }
    if(get_option('bd_audit_last_error',null)!==null) delete_option('bd_audit_last_error');
    return true;
}

/**
 * Write the audit row for a REST 403. Returns true when it wrote one.
 * It runs for a real REST request (REST_REQUEST), not for rest_do_request()
 * inside a test or a CLI job, so a test never fills the table.
 */
function bd_audit_rest_denial($response,$request): bool {
    if(!defined('REST_REQUEST')||!REST_REQUEST) return false;
    $status=0;
    if(is_object($response)){
        if(method_exists($response,'get_status')) $status=(int)$response->get_status();
        elseif(method_exists($response,'get_error_data')){ $d=$response->get_error_data(); $status=is_array($d)?(int)($d['status']??0):0; }
    }
    if($status!==403) return false;
    $route=(is_object($request)&&method_exists($request,'get_route'))?(string)$request->get_route():'';
    return bd_audit(get_current_user_id(),'rest:'.$route,'denied','denied');
}
add_filter('rest_post_dispatch',function($response,$server,$request){ bd_audit_rest_denial($response,$request); return $response; },10,3);
add_action('admin_menu',function(){ add_submenu_page('bd','Health','Health','manage_options','bd-health','bd_health'); });
function bd_health(){ global $wpdb;
    $audit=(int)$wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}bd_audit");
    $jobs=(int)$wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}bd_jobs");
    $lc=get_option('bd_cron_last_run',null);
    $lastCron=is_array($lc)&&isset($lc['at'])?(string)$lc['at']:'';
    $ret=get_option('bd_retention_last_run',null);
    $ret= is_array($ret)?(string)($ret['at']??''):'never';
    echo '<div class="wrap"><h1>Health</h1>';
    $auditError=get_option('bd_audit_last_error',[]);
    if(is_array($auditError)&&!empty($auditError['at'])){
        echo '<div class="notice notice-error"><p><strong>Audit write failed</strong> at '.esc_html((string)$auditError['at']).': '.esc_html((string)($auditError['error']??'unknown')).'. High value changes are not being recorded.</p></div>';
    }
    echo '<p>Audit entries: '.esc_html((string)$audit).'</p>';
    echo '<p>Jobs: '.esc_html((string)$jobs).'</p>';
    echo '<p>Schema: '.esc_html((string)get_option('bd_schema_version','?')).'</p>';
    echo '<p>Cron: '.esc_html(function_exists('bd_cron_mode')?bd_cron_mode():'not loaded').'</p>';
    echo '<p>Last cron run: '.esc_html($lastCron!==''?$lastCron:'never').'</p>';
    echo '<p>Last retention run: '.esc_html($ret).'</p>';
    echo '<p>Last mail sent: '.esc_html((string)get_option('bd_last_mail_at','never')).'</p>';
    if(function_exists('bd_job_health')){
        $health=bd_job_health();
        // A kind whose jobs end `refused` is INFO, not failed: the feature is not built yet, so nothing is
        // broken and nothing retries. Refused rows stay in bd_jobs and are counted in their own column.
        foreach($health as $r){
            if(($r['state']??'')!=='info') continue;
            echo '<div class="notice notice-info"><p>INFO '.esc_html((string)$r['kind']).' (refused '.esc_html((string)($r['refused']??0)).'): '.esc_html((string)($r['info_reason']??'refused')).'</p></div>';
        }
        echo '<table class="widefat striped"><thead><tr><th>Kind</th><th>Queued</th><th>Queue age (min)</th><th>Failed</th><th>Refused</th><th>Last finished</th><th>Last error</th></tr></thead><tbody>';
        foreach($health as $r){
            $info=(($r['state']??'')==='info');
            echo '<tr><td>'.esc_html((string)$r['kind']).($info?' (INFO)':'').'</td><td>'.esc_html((string)$r['queued']).'</td><td>'.esc_html($r['oldest_age_minutes']===null?'—':(string)$r['oldest_age_minutes']).'</td><td>'.esc_html((string)$r['failed']).'</td><td>'.esc_html((string)($r['refused']??0)).'</td><td>'.esc_html((string)($r['last_finished']??'—')).'</td><td>'.esc_html((string)$r['last_error']).'</td></tr>';
        }
        echo '</tbody></table>';
        $failedTotal=array_sum(array_map(fn($r)=>(int)($r['failed']??0),$health));
        $refusedTotal=array_sum(array_map(fn($r)=>(int)($r['refused']??0),$health));
        $oldestFailed=$wpdb->get_var("SELECT MIN(created_at) FROM {$wpdb->prefix}bd_jobs WHERE status='failed'");
        echo '<p>Dead letter (failed jobs): <b>'.esc_html((string)$failedTotal).'</b>'.($oldestFailed?' (oldest '.esc_html((string)$oldestFailed).')':'').'. Failed rows are the review list; retry is bounded to the cron runner.</p>';
        if($refusedTotal>0) echo '<p>Refused jobs: <b>'.esc_html((string)$refusedTotal).'</b>. A refused job is not a failure and is not retried: the feature it needs is not built yet.</p>';
    }
    echo '<p>Break-glass, MFA and lockout recovery: see docs/operator-runbook.md. change-shield is not reused as a firewall.</p></div>';
}
