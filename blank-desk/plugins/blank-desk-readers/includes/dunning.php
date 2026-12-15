<?php
/** Dunning: retry failed renewals on a schedule instead of silent churn. */
declare(strict_types=1);
defined('ABSPATH')||exit;

/** Retry delays in days after the first failure. */
function bd_dunning_schedule(): array { return [3,7,14,30]; }

function bd_dunning_state(int $uid): array {
    if($uid<=0) return [];
    $v=get_user_meta($uid,'bd_dunning',true);
    if(!is_array($v)) $v=[];
    return $v;
}

function bd_dunning_record_failure(int $uid,string $reason=''): array {
    if($uid<=0) return ['ok'=>false,'error'=>'no_user'];
    $state=bd_dunning_state($uid);
    $attempts=(int)($state['attempts']??0)+1;
    $schedule=bd_dunning_schedule();
    $max=count($schedule);
    $next=null;
    if($attempts-1 < $max){
        $delay=(int)($schedule[min($attempts-1,$max-1)] ?? 0);
        $next=time()+($delay*DAY_IN_SECONDS);
    }
    $state=['attempts'=>$attempts,'first_failed_at'=>(int)($state['first_failed_at']??time()),'last_failed_at'=>time(),'reason'=>sanitize_text_field($reason),'next_retry'=>$next,'status'=>$next===null?'cancelled':'retrying','max'=>$max];
    update_user_meta($uid,'bd_dunning',$state);
    bd_audit($uid,'reader:'.$uid,'dunning:failure','ok');
    return ['ok'=>true,'attempts'=>$attempts,'next_retry'=>$next,'status'=>$state['status']];
}

function bd_dunning_retry_due(int $uid): bool {
    $state=bd_dunning_state($uid);
    if(($state['status']??'')!=='retrying') return false;
    $next=(int)($state['next_retry']??0);
    return $next>0 && $next<=time();
}

function bd_dunning_clear(int $uid): void {
    if($uid<=0) return;
    delete_user_meta($uid,'bd_dunning');
    bd_audit($uid,'reader:'.$uid,'dunning:cleared','ok');
}

function bd_dunning_run_retry(int $uid): array {
    if($uid<=0) return ['ok'=>false,'error'=>'no_user'];
    if(!bd_dunning_retry_due($uid)) return ['ok'=>false,'error'=>'not_due'];
    // Mock transport hook: allow tests to simulate success/failure.
    $success=(bool)apply_filters('bd_dunning_retry_result',true,$uid);
    if($success){
        bd_dunning_clear($uid);
        update_user_meta($uid,'bd_subscription_status','active');
        bd_audit($uid,'reader:'.$uid,'dunning:recovered','ok');
        return ['ok'=>true,'recovered'=>true];
    }
    $state=bd_dunning_state($uid);
    $attempts=(int)($state['attempts']??0);
    $max=(int)($state['max']??count(bd_dunning_schedule()));
    if($attempts>=$max){
        update_user_meta($uid,'bd_subscription_status','cancelled');
        $state['status']='cancelled'; $state['next_retry']=null;
        update_user_meta($uid,'bd_dunning',$state);
        bd_audit($uid,'reader:'.$uid,'dunning:cancelled','ok');
        return ['ok'=>true,'cancelled'=>true];
    }
    // advance schedule
    $state['attempts']=$attempts+1;
    $delay=(int)(bd_dunning_schedule()[min($state['attempts']-1,$max-1)] ?? 0);
    $state['next_retry']=time()+($delay*DAY_IN_SECONDS);
    $state['last_failed_at']=time();
    $state['status']='retrying';
    update_user_meta($uid,'bd_dunning',$state);
    bd_audit($uid,'reader:'.$uid,'dunning:retry_failed','ok');
    return ['ok'=>true,'recovered'=>false,'next_retry'=>$state['next_retry']];
}

function bd_dunning_due_users(): array {
    global $wpdb;
    $rows=$wpdb->get_results($wpdb->prepare("SELECT user_id FROM {$wpdb->usermeta} WHERE meta_key=%s",'bd_dunning'),ARRAY_A)?:[];
    $out=[];
    foreach($rows as $r){ $uid=(int)$r['user_id']; if($uid>0 && bd_dunning_retry_due($uid)) $out[]=$uid; }
    return $out;
}

function bd_dunning_process_due(): array {
    $out=['processed'=>0,'recovered'=>0,'cancelled'=>0];
    foreach(bd_dunning_due_users() as $uid){
        $r=bd_dunning_run_retry($uid);
        $out['processed']++;
        if(!empty($r['recovered'])) $out['recovered']++;
        if(!empty($r['cancelled'])) $out['cancelled']++;
    }
    return $out;
}

// Processing is driven by the real cron runner / REST endpoint, not WP-Cron (doctor requires no bd_* WP-Cron events).
add_action('rest_api_init', function(){
    register_rest_route('blank-desk/v1','billing/dunning/process',['methods'=>'POST','callback'=>function(){ return bd_dunning_process_due(); },'permission_callback'=>function(){ return current_user_can('manage_options'); }]);
});