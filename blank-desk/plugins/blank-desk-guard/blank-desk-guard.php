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
require_once __DIR__.'/includes/headers.php';
require_once __DIR__.'/includes/cwv.php';

/**
 * Write one audit row. Returns true on success and false on a failed insert.
 * A failure sets the bd_audit_last_error option (shown on the Health screen) and
 * writes the error log. A later success clears the option.
 */
if(!function_exists('bd_audit')){ function bd_audit(int $actor,string $target,string $action,string $outcome): bool {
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
} }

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
/** Service-account scopes. A service account is a user with bd_service_account=1 or a hermes/cowboy desk membership. */
const BD_GUARD_SCOPES=['stories:read','stories:create','stories:revise','stories:plan','stories:approve','stories:publish','stories:execute','front:plan','ads:propose','readers:propose','media:upload','distribution:queue','webhooks:receive','newsletter:draft','editions:read','editions:save','site:read','desks:read','plugins:read','plugins:manage','newspaper:read','newspaper:write','grid:read','grid:plan','grid:write','front:read','front:write','stats:read','jobs:read','backups:read','ads:read','newsletter:read','audit:read','webhooks:read','webhooks:manage','distribution:read','media:read','readers:read','compat:read','activity:read','users:read','mail:read','consent:read','presentations:read','newsdesk:read','market:read','wire:read','series:read','blocks:read','seo:write','readers:write','media:write','consent:write','mail:write','newsdesk:write','market:write','wire:write','series:write','blocks:write','presentations:write','redirects:write','compat:write','backup:write','jobs:write','stats:write','ads:approve','ads:reject','importance:read','importance:write','ai:read','ai:write','ai:approve','popup:read','popup:write'];
/** Default allowlist for a service identity: read and create a draft only. Every other ability fails closed. */
const BD_GUARD_DEFAULT_SCOPES=['stories:read','stories:create'];
function bd_guard_default_scopes(): array { return BD_GUARD_DEFAULT_SCOPES; }
function bd_guard_is_service(int $uid): bool {
    if($uid<1) return false;
    if((int)get_user_meta($uid,'bd_service_account',true)===1) return true;
    global $wpdb; $t=$wpdb->prefix.'bd_memberships';
    if($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s',$t))===$t){
        $role=$wpdb->get_var($wpdb->prepare("SELECT role FROM $t WHERE user_id=%d LIMIT 1",$uid));
        if(in_array((string)$role,['hermes','cowboy'],true)) return true;
    }
    $u=get_userdata($uid); return $u&&preg_match('/\.(service|cowboy)$/',(string)$u->user_login);
}
function bd_guard_service_scopes(int $uid): array {
    $saved=get_user_meta($uid,'bd_service_scopes',true);
    if(is_array($saved)) return array_values(array_intersect(BD_GUARD_SCOPES,array_map('strval',$saved)));
    return bd_guard_default_scopes();
}
function bd_guard_set_service_scopes(int $uid,array $scopes,int $actor=0): array {
    $actor=$actor>0?$actor:get_current_user_id();
    if(!current_user_can('manage_options')&&!user_can($actor,'manage_options')) return ['error'=>'denied'];
    if(!get_userdata($uid)) return ['error'=>'no_user'];
    $clean=[]; foreach($scopes as $s){ $s=sanitize_key(str_replace(':','_',(string)$s)); $s=str_replace('_',':',$s); if(in_array($s,BD_GUARD_SCOPES,true)&&!in_array($s,$clean,true)) $clean[]=$s; }
    update_user_meta($uid,'bd_service_account',1); update_user_meta($uid,'bd_service_scopes',$clean);
    bd_audit($actor,"service:$uid",'set_scopes:'.count($clean),'ok');
    return ['ok'=>true,'user_id'=>$uid,'scopes'=>$clean];
}
function bd_guard_service_allowed(int $uid,string $ability): bool {
    if(!bd_guard_is_service($uid)) return false;
    $scopes=bd_guard_service_scopes($uid);
    if(in_array($ability,$scopes,true)) return true;
    // Grid scopes fall back to the older scopes so existing Hermes identities keep working.
    $fallback=['grid:read'=>'stories:read','grid:plan'=>'stories:plan','grid:write'=>'front:write'];
    return isset($fallback[$ability]) && in_array($fallback[$ability],$scopes,true);
}
/** Command audit for every automation surface. Arguments are counted, never stored. */
function bd_guard_audit_command(string $surface,string $command,array $args,int $uid,bool $allowed): bool {
    $surface=sanitize_key($surface); $command=sanitize_key($command);
    if($surface===''||$command==='') return false;
    return bd_audit($uid,"command:$surface:$command",$allowed?'allowed':'denied', $allowed?'ok':'denied');
}
/** Configuration checks for the Health screen. No secret values are included. */
function bd_guard_config_checks(): array {
    global $wpdb;
    $checks=[];
    $auditTable=$wpdb->prefix.'bd_audit';
    $checks[]=['id'=>'audit-table','ok'=>$wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s',$auditTable))===$auditTable,'detail'=>'Audit table exists'];
    $checks[]=['id'=>'https','ok'=>is_ssl()||str_starts_with(home_url('/'),'https://'),'detail'=>'Site URL uses HTTPS'];
    $debug=(defined('WP_DEBUG_LOG')&&WP_DEBUG_LOG); $checks[]=['id'=>'debug-log','ok'=>!$debug,'detail'=>'Debug logging is '.($debug?'on: review debug.log before release':'off')];
    $checks[]=['id'=>'mfa','ok'=>function_exists('bd_mfa_state')||function_exists('bd_guard_mfa_provider'),'detail'=>'MFA enforcement is available'];
    $checks[]=['id'=>'service-scopes','ok'=>count(bd_guard_service_scopes(0))>0,'detail'=>'Default service scopes are defined'];
    $checks[]=['id'=>'cron','ok'=>function_exists('bd_cron_mode'),'detail'=>'Cron runner is loaded'];
    $ok=true; foreach($checks as $c) if($c['ok']!==true) $ok=false;
    return ['ok'=>$ok,'checks'=>$checks];
}
/** Prefer a maintained MFA plugin when present; keep the built-in TOTP as the fallback. */
function bd_guard_mfa_provider(): array {
    $provider=(string)apply_filters('bd_guard_mfa_provider',class_exists('Two_Factor_Core')?'two-factor':'builtin');
    return ['provider'=>$provider,'maintained'=>$provider!=='builtin','available'=>$provider==='builtin'||class_exists('Two_Factor_Core'),'fallback'=>'builtin-totp'];
}
function bd_guard_mfa_required(int $uid): bool {
    $p=bd_guard_mfa_provider();
    if($p['provider']==='two-factor'&&class_exists('Two_Factor_Core')&&method_exists('Two_Factor_Core','is_user_using_two_factor')) return (bool)\Two_Factor_Core::is_user_using_two_factor($uid);
    return function_exists('bd_mfa_state')&&(bool)bd_mfa_state($uid)['enabled'];
}

add_action('admin_post_bd_guard_scopes_save',function(){
    check_admin_referer('bd_guard_scopes_save');
    if(!current_user_can('manage_options')) wp_die('Denied',403);
    $r=bd_guard_set_service_scopes((int)($_POST['user_id']??0),(array)($_POST['scopes']??[]),get_current_user_id());
    $q=['page'=>'bd-health','bd_msg'=>isset($r['error'])?'error':'saved']; if(isset($r['error'])) $q['bd_reason']=$r['error'];
    wp_safe_redirect(add_query_arg($q,admin_url('admin.php'))); exit;
});
add_action('admin_menu',function(){ add_submenu_page('bd','Health','Health','manage_options','bd-health','bd_health'); });
function bd_health(){ global $wpdb;
    if(function_exists('bd_health_totals')){
        $totals=bd_health_totals();
        $audit=(int)($totals['audit_rows']??0);
        $jobs=(int)($totals['jobs']??0);
    } else {
        $audit=(int)$wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}bd_audit");
        $jobs=(int)$wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}bd_jobs");
    }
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
    $cfg=bd_guard_config_checks();
    echo '<h2>Configuration checks</h2><ul class="bd-config-checks">';
    foreach($cfg['checks'] as $c) echo '<li class="'.($c['ok']===true?'ok':'review').'"><strong>'.esc_html((string)$c['id']).'</strong>: '.esc_html((string)$c['detail']).' '.($c['ok']===true?'OK':'REVIEW').'</li>';
    echo '</ul>';
    $mfa=bd_guard_mfa_provider();
    echo '<p>MFA provider: <strong>'.esc_html((string)$mfa['provider']).'</strong>'.($mfa['maintained']?' (maintained plugin)':' (built-in TOTP fallback)').'.</p>';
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
    echo '<h2>Service-account scopes</h2><p>Defaults: '.esc_html(implode(', ',bd_guard_default_scopes())).'. A restricted account keeps only the scopes checked below.</p>';
    $services=get_users(['search'=>'*.service','search_columns'=>['user_login'],'number'=>20,'fields'=>['ID','user_login']]);
    $cowboys=get_users(['search'=>'*.cowboy','search_columns'=>['user_login'],'number'=>20,'fields'=>['ID','user_login']]);
    $accounts=[]; foreach(array_merge((array)$services,(array)$cowboys) as $u){ $accounts[(int)$u->ID]=(string)$u->user_login; }
    if($accounts){
        echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="bd_guard_scopes_save">';
        wp_nonce_field('bd_guard_scopes_save');
        echo '<p><label>Account <select name="user_id">'; foreach($accounts as $id=>$login) echo '<option value="'.esc_attr((string)$id).'">'.esc_html($login).'</option>'; echo '</select></label></p>';
        foreach(BD_GUARD_SCOPES as $scope){ echo '<label style="display:inline-block;margin:0 12px 6px 0"><input type="checkbox" name="scopes[]" value="'.esc_attr($scope).'"> '.esc_html($scope).'</label>'; }
        echo '<p><button class="button button-primary">Save scopes</button></p></form>';
    } else echo '<p>No service accounts found.</p>';
    echo '<p>Break-glass, MFA and lockout recovery: see docs/operator-runbook.md. change-shield is not reused as a firewall.</p></div>';
}
