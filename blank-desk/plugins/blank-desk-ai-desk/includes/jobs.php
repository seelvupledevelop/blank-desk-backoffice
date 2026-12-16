<?php
/**
 * AI Desk task queue and approval flow.
 * States: queued, running, awaiting_approval, done, rejected, failed, blocked.
 */
declare(strict_types=1);
defined('ABSPATH')||exit;

/** @return array<string,mixed> */
function bd_ai_job_defaults(): array {
    return [
        'id'=>0,
        'role_key'=>'',
        'skill_key'=>'',
        'skill_version'=>'',
        'command'=>'',
        'payload'=>[],
        'state'=>'queued',
        'result'=>null,
        'error'=>'',
        'policy_reasons'=>[],
        'idempotency_key'=>'',
        'requested_by'=>0,
        'approved_by'=>0,
        'approval_note'=>'',
        'created_at'=>'',
        'updated_at'=>'',
        'completed_at'=>'',
    ];
}

/** @return array<string,mixed> */
function bd_ai_job_from_row(array $row): array {
    $out=bd_ai_job_defaults();
    $out['id']=(int)($row['id']??0);
    $out['role_key']=(string)($row['role_key']??'');
    $out['skill_key']=(string)($row['skill_key']??'');
    $out['skill_version']=(string)($row['skill_version']??'');
    $out['command']=(string)($row['command']??'');
    $payload=json_decode((string)($row['payload']??'[]'),true);
    $out['payload']=is_array($payload)?$payload:[];
    $out['state']=(string)($row['state']??'queued');
    $resultRaw=$row['result']??null;
    if(is_string($resultRaw)&&$resultRaw!==''){
        $decoded=json_decode($resultRaw,true);
        $out['result']=json_last_error()===JSON_ERROR_NONE?$decoded:$resultRaw;
    } else {
        $out['result']=null;
    }
    $out['error']=(string)($row['error']??'');
    $reasons=json_decode((string)($row['policy_reasons']??'[]'),true);
    $out['policy_reasons']=is_array($reasons)?array_values(array_map('strval',$reasons)):[];
    $out['idempotency_key']=(string)($row['idempotency_key']??'');
    $out['requested_by']=(int)($row['requested_by']??0);
    $out['approved_by']=(int)($row['approved_by']??0);
    $out['approval_note']=(string)($row['approval_note']??'');
    $out['created_at']=(string)($row['created_at']??'');
    $out['updated_at']=(string)($row['updated_at']??'');
    $out['completed_at']=(string)($row['completed_at']??'');
    return $out;
}

/** @return array<string,mixed>|null */
function bd_ai_job_get(int $id): ?array {
    if($id<1) return null;
    bd_ai_install();
    global $wpdb;
    $row=$wpdb->get_row($wpdb->prepare('SELECT * FROM '.bd_ai_table('jobs').' WHERE id=%d',$id),ARRAY_A);
    return is_array($row)?bd_ai_job_from_row($row):null;
}

/** @return array<string,mixed>|null */
function bd_ai_job_find_by_idempotency(string $key): ?array {
    $key=trim($key);
    if($key==='') return null;
    bd_ai_install();
    global $wpdb;
    $row=$wpdb->get_row($wpdb->prepare('SELECT * FROM '.bd_ai_table('jobs').' WHERE idempotency_key=%s',$key),ARRAY_A);
    return is_array($row)?bd_ai_job_from_row($row):null;
}

/**
 * List jobs, newest first.
 *
 * @param array<string,mixed> $args state, role_key, skill_key, limit
 * @return list<array<string,mixed>>
 */
function bd_ai_job_list(array $args=[]): array {
    bd_ai_install();
    global $wpdb;
    $where=['1=1'];
    $params=[];
    $state=sanitize_key((string)($args['state']??''));
    if($state!==''){ $where[]='state=%s'; $params[]=$state; }
    $role=sanitize_key((string)($args['role_key']??''));
    if($role!==''){ $where[]='role_key=%s'; $params[]=$role; }
    $skill=sanitize_key((string)($args['skill_key']??''));
    if($skill!==''){ $where[]='skill_key=%s'; $params[]=$skill; }
    $limit=max(1,min(200,(int)($args['limit']??50)));
    $sql='SELECT * FROM '.bd_ai_table('jobs').' WHERE '.implode(' AND ',$where).' ORDER BY id DESC LIMIT %d';
    $params[]=$limit;
    $rows=$wpdb->get_results($wpdb->prepare($sql,...$params),ARRAY_A)?:[];
    return array_map('bd_ai_job_from_row',$rows);
}

/** Count jobs by state for the dashboard. @return array<string,int> */
function bd_ai_job_state_counts(): array {
    bd_ai_install();
    global $wpdb;
    $rows=$wpdb->get_results('SELECT state, COUNT(*) AS c FROM '.bd_ai_table('jobs').' GROUP BY state',ARRAY_A)?:[];
    $out=['queued'=>0,'running'=>0,'awaiting_approval'=>0,'done'=>0,'rejected'=>0,'failed'=>0,'blocked'=>0];
    foreach($rows as $row) $out[(string)$row['state']]= (int)$row['c'];
    return $out;
}

/** Count jobs created today (UTC). */
function bd_ai_jobs_total_today(): int {
    bd_ai_install();
    global $wpdb;
    return (int)$wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM '.bd_ai_table('jobs').' WHERE created_at>=%s',gmdate('Y-m-d 00:00:00')));
}

/** Story id from a job payload. */
function bd_ai_job_story_id(array $payload): int {
    if(isset($payload['story_id'])) return absint($payload['story_id']);
    if(isset($payload['post_id'])) return absint($payload['post_id']);
    return 0;
}

/** Send the job state to outbound webhooks when automation is active. */
function bd_ai_job_emit(array $job): void {
    if(!function_exists('bd_event_emit')) return;
    bd_event_emit('ai.job_updated',[
        'job_id'=>(int)$job['id'],
        'role_key'=>(string)$job['role_key'],
        'skill_key'=>(string)$job['skill_key'],
        'command'=>(string)$job['command'],
        'state'=>(string)$job['state'],
        'story_id'=>bd_ai_job_story_id((array)$job['payload']),
    ]);
}

/**
 * Submit one job. Runs the policy check, stores the job, then either runs it
 * (level A safe command), waits for human approval (level B/C or dangerous),
 * or blocks it.
 *
 * @param array<string,mixed> $data role/role_key, skill/skill_key, skill_version, command, payload/params, idempotency_key
 * @return array<string,mixed>|WP_Error
 */
function bd_ai_job_submit(array $data, int $actor=0, string $surface='command') {
    bd_ai_install();
    $actor=$actor>0?$actor:get_current_user_id();
    $roleKey=sanitize_key((string)($data['role_key']??$data['role']??''));
    $command=sanitize_key((string)($data['command']??''));
    $skillKey=sanitize_key((string)($data['skill_key']??$data['skill']??''));
    $skillVersion=sanitize_text_field((string)($data['skill_version']??''));
    $idem=trim((string)($data['idempotency_key']??''));
    if(strlen($idem)>191) $idem=substr($idem,0,191);
    $payload=$data['payload']??$data['params']??[];
    if(!is_array($payload)) $payload=[];

    if($idem!==''){
        $existing=bd_ai_job_find_by_idempotency($idem);
        if($existing){ $existing['reused']=true; return $existing; }
    }

    $role=$roleKey!==''?bd_ai_role_get($roleKey):null;
    if(!is_array($role)){
        bd_ai_audit_write([
            'actor_type'=>'ai','actor_id'=>$actor,'role_key'=>$roleKey,'skill_key'=>$skillKey,
            'story_id'=>bd_ai_job_story_id($payload),'command'=>$command,'input_json'=>$payload,
            'state'=>'blocked','reason'=>'role_not_found',
        ]);
        return new WP_Error('bd_ai_unknown_role','Unknown AI role',['status'=>404]);
    }
    $skill=null;
    $skillMissing=false;
    if($skillKey!==''){
        $skill=bd_ai_skill_get($skillKey);
        if(!is_array($skill)){ $skill=null; $skillMissing=true; }
    }
    $check=bd_ai_policy_check($role,$skill,$command,$payload,[
        'skill_key'=>$skillKey,'skill_missing'=>$skillMissing,'skill_version'=>$skillVersion,
    ]);
    $now=bd_ai_now();
    if(!$check['allowed']) $state='blocked';
    elseif($check['requires_approval']) $state='awaiting_approval';
    else $state='queued';

    global $wpdb;
    $row=[
        'role_key'=>$roleKey,
        'skill_key'=>$skillKey,
        'skill_version'=>$skillVersion,
        'command'=>$command,
        'payload'=>wp_json_encode($payload),
        'state'=>$state,
        'result'=>null,
        'error'=>null,
        'policy_reasons'=>wp_json_encode($check['reasons']),
        'idempotency_key'=>$idem!==''?$idem:null,
        'requested_by'=>$actor,
        'approved_by'=>0,
        'approval_note'=>null,
        'created_at'=>$now,
        'updated_at'=>$now,
        'completed_at'=>null,
    ];
    $ok=$wpdb->insert(bd_ai_table('jobs'),$row);
    if(!$ok) return new WP_Error('bd_ai_job_save_failed','Could not save the job',['status'=>500]);
    $jobId=(int)$wpdb->insert_id;
    $job=bd_ai_job_get($jobId);
    if(!is_array($job)) return new WP_Error('bd_ai_job_missing','Job not found after save',['status'=>500]);
    $job['reused']=false;

    do_action('bd_ai_job_submitted',$job,$surface);

    if($state==='blocked'){
        bd_ai_audit_write([
            'actor_type'=>'ai','actor_id'=>$actor,'role_key'=>$roleKey,'skill_key'=>$skillKey,
            'job_id'=>$jobId,'story_id'=>bd_ai_job_story_id($payload),'command'=>$command,
            'input_json'=>$payload,'state'=>'blocked',
            'reason'=>implode(', ',$check['reasons']),
        ]);
        do_action('bd_ai_job_blocked',$job,$check['reasons']);
        bd_ai_job_emit($job);
        $job['policy']=$check;
        return $job;
    }
    if($state==='awaiting_approval'){
        bd_ai_audit_write([
            'actor_type'=>'ai','actor_id'=>$actor,'role_key'=>$roleKey,'skill_key'=>$skillKey,
            'job_id'=>$jobId,'story_id'=>bd_ai_job_story_id($payload),'command'=>$command,
            'input_json'=>$payload,'state'=>'awaiting_approval',
            'reason'=>implode(', ',$check['reasons']),
        ]);
        do_action('bd_ai_job_awaiting_approval',$job);
        bd_ai_job_emit($job);
        $job['policy']=$check;
        return $job;
    }

    // Level A safe command: run now as the execution user.
    $runUser=bd_ai_execution_user();
    $done=bd_ai_job_run($jobId,$runUser);
    $out=$done??$job;
    $out['reused']=false;
    $out['policy']=$check;
    return $out;
}

/**
 * Run a queued job or an approved awaiting job.
 *
 * @return array<string,mixed>|null
 */
function bd_ai_job_run(int $jobId, int $runActor=0): ?array {
    $job=bd_ai_job_get($jobId);
    if(!is_array($job)) return null;
    if($job['state']==='awaiting_approval'){
        if((int)$job['approved_by']<1) return $job;
    } elseif($job['state']!=='queued'){
        return $job;
    }
    $previousState=$job['state'];
    $approved=(int)$job['approved_by']>0;
    $runActor=$runActor>0?$runActor:($approved?(int)$job['approved_by']:bd_ai_execution_user());
    global $wpdb;
    $table=bd_ai_table('jobs');
    $now=bd_ai_now();
    $wpdb->update($table,['state'=>'running','updated_at'=>$now],['id'=>$jobId]);
    $payload=(array)$job['payload'];
    if($approved) $payload['confirm']=true;

    $error='';
    $out=null;
    $state='done';
    if(!function_exists('bd_automation_run_ai_command')){
        $state='failed';
        $error='blank-desk-automation is not active; the command cannot run';
    } else {
        $result=bd_automation_run_ai_command((string)$job['command'],$runActor,$payload,'ai-desk');
        if(is_wp_error($result)){
            $state='failed';
            $error=$result->get_error_message();
            $out=['error'=>$result->get_error_code(),'message'=>$result->get_error_message(),'data'=>$result->get_error_data()];
        } else {
            $out=$result;
        }
    }
    $completed=bd_ai_now();
    $row=[
        'state'=>$state,
        'result'=>$state==='done'?wp_json_encode($out):null,
        'error'=>$state==='failed'?$error:null,
        'updated_at'=>$completed,
        'completed_at'=>$completed,
    ];
    $wpdb->update($table,$row,['id'=>$jobId]);
    bd_ai_audit_write([
        'actor_type'=>'ai','actor_id'=>(int)$job['requested_by'],'role_key'=>(string)$job['role_key'],
        'skill_key'=>(string)$job['skill_key'],'job_id'=>$jobId,
        'story_id'=>bd_ai_job_story_id((array)$job['payload']),'command'=>(string)$job['command'],
        'input_json'=>[$previousState=>$payload],'output_json'=>$out,
        'state'=>$state,'approved_by'=>(int)$job['approved_by'],
        'reason'=>$state==='failed'?$error:'',
    ]);
    $fresh=bd_ai_job_get($jobId)??$job;
    do_action('bd_ai_job_state',$fresh,$previousState);
    bd_ai_job_emit($fresh);
    return $fresh;
}

/**
 * Approve one job and run it as the approver.
 *
 * @return array<string,mixed>|WP_Error
 */
function bd_ai_job_approve(int $jobId, int $actor, string $note='') {
    if(!bd_ai_can_approve($actor)) return new WP_Error('bd_ai_denied','Approval not allowed',['status'=>403]);
    $job=bd_ai_job_get($jobId);
    if(!is_array($job)) return new WP_Error('bd_ai_job_not_found','Job not found',['status'=>404]);
    if($job['state']!=='awaiting_approval') return new WP_Error('bd_ai_bad_state','Job is not awaiting approval',['status'=>409]);
    $note=sanitize_textarea_field($note);
    global $wpdb;
    $now=bd_ai_now();
    $wpdb->update(bd_ai_table('jobs'),[
        'approved_by'=>$actor,'approval_note'=>$note!==''?$note:null,'updated_at'=>$now,
    ],['id'=>$jobId]);
    $job=bd_ai_job_get($jobId)??$job;
    bd_ai_audit_write([
        'actor_type'=>'human','actor_id'=>$actor,'role_key'=>(string)$job['role_key'],
        'skill_key'=>(string)$job['skill_key'],'job_id'=>$jobId,
        'story_id'=>bd_ai_job_story_id((array)$job['payload']),'command'=>(string)$job['command'],
        'input_json'=>(array)$job['payload'],'state'=>'approved','approved_by'=>$actor,'reason'=>$note,
    ]);
    do_action('bd_ai_job_approved',$job,$actor,$note);
    $done=bd_ai_job_run($jobId,$actor);
    return $done??$job;
}

/**
 * Reject one job. It never runs.
 *
 * @return array<string,mixed>|WP_Error
 */
function bd_ai_job_reject(int $jobId, int $actor, string $note='') {
    if(!bd_ai_can_approve($actor)) return new WP_Error('bd_ai_denied','Approval not allowed',['status'=>403]);
    $job=bd_ai_job_get($jobId);
    if(!is_array($job)) return new WP_Error('bd_ai_job_not_found','Job not found',['status'=>404]);
    if($job['state']!=='awaiting_approval') return new WP_Error('bd_ai_bad_state','Job is not awaiting approval',['status'=>409]);
    $note=sanitize_textarea_field($note);
    global $wpdb;
    $now=bd_ai_now();
    $wpdb->update(bd_ai_table('jobs'),[
        'state'=>'rejected','approved_by'=>$actor,'approval_note'=>$note!==''?$note:null,
        'updated_at'=>$now,'completed_at'=>$now,
    ],['id'=>$jobId]);
    $job=bd_ai_job_get($jobId)??$job;
    bd_ai_audit_write([
        'actor_type'=>'human','actor_id'=>$actor,'role_key'=>(string)$job['role_key'],
        'skill_key'=>(string)$job['skill_key'],'job_id'=>$jobId,
        'story_id'=>bd_ai_job_story_id((array)$job['payload']),'command'=>(string)$job['command'],
        'input_json'=>(array)$job['payload'],'state'=>'rejected','approved_by'=>$actor,'reason'=>$note,
    ]);
    do_action('bd_ai_job_rejected',$job,$actor,$note);
    bd_ai_job_emit($job);
    return $job;
}

/**
 * Build a small before -> after table for a job that changes a story.
 *
 * @return list<array{field:string,before:string,after:string}>
 */
function bd_ai_job_diff(array $job): array {
    $payload=is_array($job['payload']??null)?$job['payload']:[];
    $storyId=bd_ai_job_story_id($payload);
    if($storyId<1) return [];
    $post=get_post($storyId);
    if(!$post) return [];
    $map=[
        'title'=>fn()=>get_the_title($storyId),
        'slug'=>fn()=>(string)$post->post_name,
        'status'=>fn()=>(string)$post->post_status,
        'lead'=>fn()=>(string)get_post_meta($storyId,'bd_lead',true),
        'tier'=>fn()=>(string)get_post_meta($storyId,'bd_importance_tier',true),
        'score'=>fn()=>(string)get_post_meta($storyId,'bd_importance_score',true),
        'popup_allowed'=>fn()=>(string)get_post_meta($storyId,'bd_popup_allowed',true),
        'homepage_weight'=>fn()=>(string)get_post_meta($storyId,'bd_homepage_weight',true),
    ];
    $fmt=function($value): string {
        if(is_array($value)||is_object($value)) return (string)wp_json_encode($value);
        if(is_bool($value)) return $value?'true':'false';
        return (string)$value;
    };
    $rows=[];
    foreach($map as $field=>$getter){
        if(!array_key_exists($field,$payload)) continue;
        $rows[]=['field'=>$field,'before'=>$fmt($getter()),'after'=>$fmt($payload[$field])];
    }
    return $rows;
}
