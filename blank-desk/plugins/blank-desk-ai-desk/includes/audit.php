<?php
/**
 * AI Desk audit log. Append-only: one row for each AI action, approval,
 * rejection and block. No edit or delete screen; retention removes old rows.
 */
declare(strict_types=1);
defined('ABSPATH')||exit;

/**
 * Write one audit row.
 *
 * @param array<string,mixed> $data created_at, actor_type, actor_id, role_key, skill_key, job_id, story_id, command, input_hash, input_json, output_json, state, approved_by, reason
 */
function bd_ai_audit_write(array $data): int {
    bd_ai_install();
    global $wpdb;
    $input=$data['input_json']??null;
    if(is_array($input)||is_object($input)) $input=wp_json_encode($input);
    $output=$data['output_json']??null;
    if(is_array($output)||is_object($output)) $output=wp_json_encode($output);
    $input=(string)($input??'');
    $output=(string)($output??'');
    $hash=(string)($data['input_hash']??'');
    if($hash===''&&$input!=='') $hash=hash('sha256',$input);
    $actorType=strtolower(trim((string)($data['actor_type']??'ai')));
    if(!in_array($actorType,['ai','human','system'],true)) $actorType='ai';
    $row=[
        'created_at'=>(string)($data['created_at']??bd_ai_now()),
        'actor_type'=>$actorType,
        'actor_id'=>absint($data['actor_id']??0),
        'role_key'=>sanitize_key((string)($data['role_key']??'')),
        'skill_key'=>sanitize_key((string)($data['skill_key']??'')),
        'job_id'=>absint($data['job_id']??0),
        'story_id'=>absint($data['story_id']??0),
        'command'=>substr(sanitize_key((string)($data['command']??'')),0,128),
        'input_hash'=>substr($hash,0,64),
        'input_json'=>$input!==''?$input:null,
        'output_json'=>$output!==''?$output:null,
        'state'=>substr(sanitize_key((string)($data['state']??'')),0,32),
        'approved_by'=>absint($data['approved_by']??0),
        'reason'=>isset($data['reason'])&&(string)$data['reason']!==''?sanitize_textarea_field((string)$data['reason']):null,
    ];
    $ok=$wpdb->insert(bd_ai_table('audit'),$row);
    return $ok?(int)$wpdb->insert_id:0;
}

/**
 * List audit rows, newest first.
 *
 * @param array<string,mixed> $args role_key, skill_key, job_id, story_id, command, actor_type, state, days, limit
 * @return list<array<string,mixed>>
 */
function bd_ai_audit_list(array $args=[]): array {
    bd_ai_install();
    global $wpdb;
    $where=['1=1'];
    $params=[];
    $role=sanitize_key((string)($args['role_key']??''));
    if($role!==''){ $where[]='role_key=%s'; $params[]=$role; }
    $skill=sanitize_key((string)($args['skill_key']??''));
    if($skill!==''){ $where[]='skill_key=%s'; $params[]=$skill; }
    $job=absint($args['job_id']??0);
    if($job>0){ $where[]='job_id=%d'; $params[]=$job; }
    $story=absint($args['story_id']??0);
    if($story>0){ $where[]='story_id=%d'; $params[]=$story; }
    $command=sanitize_key((string)($args['command']??''));
    if($command!==''){ $where[]='command=%s'; $params[]=$command; }
    $actorType=strtolower(trim((string)($args['actor_type']??'')));
    if(in_array($actorType,['ai','human','system'],true)){ $where[]='actor_type=%s'; $params[]=$actorType; }
    $state=sanitize_key((string)($args['state']??''));
    if($state!==''){ $where[]='state=%s'; $params[]=$state; }
    $days=max(0,min(3650,(int)($args['days']??0)));
    if($days>0){
        $where[]='created_at>=%s';
        $params[]=gmdate('Y-m-d H:i:s',time()-$days*86400);
    }
    $limit=max(1,min(5000,(int)($args['limit']??50)));
    $sql='SELECT * FROM '.bd_ai_table('audit').' WHERE '.implode(' AND ',$where).' ORDER BY id DESC LIMIT %d';
    $params[]=$limit;
    $rows=$wpdb->get_results($wpdb->prepare($sql,...$params),ARRAY_A)?:[];
    $out=[];
    foreach($rows as $row){
        $out[]=[
            'id'=>(int)$row['id'],
            'created_at'=>(string)$row['created_at'],
            'actor_type'=>(string)$row['actor_type'],
            'actor_id'=>(int)$row['actor_id'],
            'role_key'=>(string)$row['role_key'],
            'skill_key'=>(string)$row['skill_key'],
            'job_id'=>(int)$row['job_id'],
            'story_id'=>(int)$row['story_id'],
            'command'=>(string)$row['command'],
            'input_hash'=>(string)$row['input_hash'],
            'input_json'=>(string)($row['input_json']??''),
            'output_json'=>(string)($row['output_json']??''),
            'state'=>(string)$row['state'],
            'approved_by'=>(int)$row['approved_by'],
            'reason'=>(string)($row['reason']??''),
        ];
    }
    return $out;
}

/** Delete audit rows older than the retention window. Returns rows removed. */
function bd_ai_audit_purge(int $days=0): int {
    bd_ai_install();
    if($days<=0) $days=max(1,min(3650,(int)bd_ai_setting('audit_retention_days',365)));
    global $wpdb;
    $cutoff=gmdate('Y-m-d H:i:s',time()-$days*86400);
    return (int)$wpdb->query($wpdb->prepare('DELETE FROM '.bd_ai_table('audit').' WHERE created_at<%s',$cutoff));
}
add_action('bd_ai_audit_retention_cron',function(): void { bd_ai_audit_purge(); });
