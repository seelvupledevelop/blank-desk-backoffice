<?php
/** MariaDB job queue: enqueue, atomic claim, retry with wait, stale-lease recovery, review list, day log. */
declare(strict_types=1);
defined('ABSPATH')||exit;

function bd_news_db_retry(string $preparedSql): int|false {
    global $wpdb;
    $prev=$wpdb->suppress_errors(true);
    try {
        for ($try=0;$try<6;$try++) {
            $r=$wpdb->query($preparedSql);
            if ($r!==false) return (int)$r;
            $err=(string)$wpdb->last_error;
            if (stripos($err,'deadlock')===false && stripos($err,'lock wait')===false) return false;
            usleep(15000*(1+$try));
        }
        return false;
    } finally {
        $wpdb->suppress_errors((bool)$prev);
    }
}

/**
 * Put one job in the queue. Unique key (desk, stage, source_key) with source_key = sha256(source URL)
 * means a repeated call never makes a second row. Returns the job id and whether this call inserted it.
 */
function bd_news_enqueue(string $desk, string $day, string $stage, string $sourceUrl, array $payload=[], int $maxAttempts=3, int $delayMs=0, ?string $sourceKey=null): array {
    global $wpdb;
    $t=bd_news_table('jobs');
    $key=($sourceKey!==null && $sourceKey!=='')?$sourceKey:hash('sha256',$sourceUrl);
    $delayUs=max(0,$delayMs)*1000;
    $sql=$wpdb->prepare(
        "INSERT IGNORE INTO $t (desk,day,stage,source_key,source_url,payload,state,max_attempts,available_at,created_at,updated_at)
         VALUES (%s,%s,%s,%s,%s,%s,'new',%d,DATE_ADD(NOW(3), INTERVAL %d MICROSECOND),NOW(),NOW())",
        $desk,$day,$stage,$key,$sourceUrl,wp_json_encode($payload),max(1,$maxAttempts),$delayUs
    );
    bd_news_db_retry($sql);
    $inserted=(int)$wpdb->rows_affected>0;
    $id=(int)$wpdb->get_var($wpdb->prepare("SELECT id FROM $t WHERE desk=%s AND stage=%s AND source_key=%s",$desk,$stage,$key));
    return ['id'=>$id,'inserted'=>$inserted,'source_key'=>$key];
}

/**
 * Claim one job with a single conditional UPDATE. Only one worker can win a row:
 * the UPDATE is atomic and sets state='working' plus a unique claim_token and a lease.
 * A job is claimable when it is new and due, or when it is working and its lease ran out
 * (stale-lease recovery). attempts goes up by one on every claim.
 */
function bd_news_claim(string $stage='any', string $desk='', string $day='', int $leaseSeconds=120, string $workerId='', string $sourceKey=''): ?array {
    global $wpdb;
    $t=bd_news_table('jobs');
    if ($workerId==='') $workerId='w-'.getmypid().'-'.bin2hex(random_bytes(4));
    $token=bin2hex(random_bytes(16));
    $conds=["state IN ('new','working')",
        "((state='new' AND available_at<=NOW(3)) OR (state='working' AND lease_until IS NOT NULL AND lease_until<NOW(3)))"];
    $params=[];
    if ($stage!=='' && $stage!=='any'){ $conds[]='stage=%s'; $params[]=$stage; }
    if ($desk!==''){ $conds[]='desk=%s'; $params[]=$desk; }
    if ($day!==''){ $conds[]='day=%s'; $params[]=$day; }
    if ($sourceKey!==''){ $conds[]='source_key=%s'; $params[]=$sourceKey; }
    $sql="UPDATE $t SET state='working', worker_id=%s, claim_token=%s,
          lease_until=DATE_ADD(NOW(3), INTERVAL %d MICROSECOND), attempts=attempts+1, updated_at=NOW()
          WHERE ".implode(' AND ',$conds)." ORDER BY id ASC LIMIT 1";
    $args=array_merge([$workerId,$token,max(1,$leaseSeconds)*1000000],$params);
    $affected=bd_news_db_retry($wpdb->prepare($sql,...$args));
    if (!$affected) return null;
    $row=$wpdb->get_row($wpdb->prepare("SELECT * FROM $t WHERE claim_token=%s AND state='working' LIMIT 1",$token),ARRAY_A);
    if (!$row) return null;
    $decoded=json_decode((string)($row['payload']??''),true);
    $row['payload']=is_array($decoded)?$decoded:[];
    $row['claim_token']=$token;
    return $row;
}

/** Mark a claimed job done. Only the claim owner can finish it. */
function bd_news_complete_job(array $job, array $result=[]): void {
    global $wpdb;
    $t=bd_news_table('jobs');
    bd_news_db_retry($wpdb->prepare(
        "UPDATE $t SET state='done', result=%s, error=NULL, lease_until=NULL, finished_at=NOW(), updated_at=NOW()
         WHERE id=%d AND claim_token=%s",
        wp_json_encode($result),(int)$job['id'],(string)$job['claim_token']
    ));
}

/** Seconds to wait before the next attempt. attempts 1 => base, 2 => 2*base, 3 => 4*base (cap 1h). */
function bd_news_backoff_seconds(int $attempts, int $base=2, array $job=[]): int {
    $delay=$base>0?min(3600,$base*(2**max(0,$attempts-1))):0;
    return max(0,(int)apply_filters('bd_news_backoff_seconds',$delay,$attempts,$job));
}

/**
 * A claimed job failed. Below max_attempts it goes back to 'new' with available_at in the future
 * (retry with wait). At max_attempts it becomes 'failed' and one row lands in the review list.
 */
function bd_news_fail_job(array $job, string $error, int $backoffBase=2): array {
    global $wpdb;
    $t=bd_news_table('jobs');
    $attempts=(int)$job['attempts'];
    $max=max(1,(int)$job['max_attempts']);
    $error=mb_substr($error,0,4000);
    if ($attempts>=$max) {
        bd_news_db_retry($wpdb->prepare(
            "UPDATE $t SET state='failed', error=%s, worker_id='', claim_token='', lease_until=NULL, finished_at=NOW(), updated_at=NOW()
             WHERE id=%d AND claim_token=%s",
            $error,(int)$job['id'],(string)$job['claim_token']
        ));
        $r=bd_news_table('reviews');
        bd_news_db_retry($wpdb->prepare(
            "INSERT IGNORE INTO $r (job_id,desk,day,stage,source_key,source_url,attempts,error,status,created_at)
             VALUES (%d,%s,%s,%s,%s,%s,%d,%s,'open',NOW())",
            (int)$job['id'],(string)$job['desk'],(string)$job['day'],(string)$job['stage'],
            (string)$job['source_key'],(string)$job['source_url'],$attempts,$error
        ));
        return ['terminal'=>true,'attempts'=>$attempts,'delay'=>0];
    }
    $delay=bd_news_backoff_seconds($attempts,$backoffBase,$job);
    bd_news_db_retry($wpdb->prepare(
        "UPDATE $t SET state='new', error=%s, worker_id='', claim_token='', lease_until=NULL,
         available_at=DATE_ADD(NOW(3), INTERVAL %d MICROSECOND), updated_at=NOW()
         WHERE id=%d AND claim_token=%s",
        $error,$delay*1000000,(int)$job['id'],(string)$job['claim_token']
    ));
    return ['terminal'=>false,'attempts'=>$attempts,'delay'=>$delay];
}

/** Put a claimed job back without an attempt penalty (for example the desk lock is busy). */
function bd_news_requeue_job(array $job, int $delayMs=1000): void {
    global $wpdb;
    $t=bd_news_table('jobs');
    bd_news_db_retry($wpdb->prepare(
        "UPDATE $t SET state='new', attempts=GREATEST(attempts-1,0), worker_id='', claim_token='', lease_until=NULL,
         available_at=DATE_ADD(NOW(3), INTERVAL %d MICROSECOND), updated_at=NOW()
         WHERE id=%d AND claim_token=%s",
        max(0,$delayMs)*1000,(int)$job['id'],(string)$job['claim_token']
    ));
}

/** Jobs still waiting or in progress for a stage/desk/day filter. */
function bd_news_pending_count(string $stage='any', string $desk='', string $day=''): int {
    global $wpdb;
    $t=bd_news_table('jobs');
    $sql="SELECT COUNT(*) FROM $t WHERE state IN ('new','working')";
    $params=[];
    if ($stage!=='' && $stage!=='any'){ $sql.=' AND stage=%s'; $params[]=$stage; }
    if ($desk!==''){ $sql.=' AND desk=%s'; $params[]=$desk; }
    if ($day!==''){ $sql.=' AND day=%s'; $params[]=$day; }
    return (int)$wpdb->get_var($params?$wpdb->prepare($sql,...$params):$sql);
}

/** Count rows per (stage,state) for a desk/day filter. */
function bd_news_job_counts(string $desk='', string $day=''): array {
    global $wpdb;
    $t=bd_news_table('jobs');
    $sql="SELECT stage,state,COUNT(*) AS n FROM $t WHERE 1=1";
    $params=[];
    if ($desk!==''){ $sql.=' AND desk=%s'; $params[]=$desk; }
    if ($day!==''){ $sql.=' AND day=%s'; $params[]=$day; }
    $sql.=' GROUP BY stage,state ORDER BY stage,state';
    $rows=$wpdb->get_results($params?$wpdb->prepare($sql,...$params):$sql,ARRAY_A);
    $out=[];
    foreach((array)$rows as $r) $out[(string)$r['stage'].':'.(string)$r['state']]=(int)$r['n'];
    return $out;
}

/** Insert or update one day-log row. Allowed columns only. */
function bd_news_day_upsert(string $desk, string $day, array $fields): void {
    global $wpdb;
    $t=bd_news_table('days');
    $allowed=['quota','languages','fetched','dup_url','dup_text','unique_items','kept_local','from_nearby','from_global',
        'over_quota','shortfall','published_stories','published_versions','status','log'];
    $data=[];
    foreach($fields as $k=>$v) if(in_array($k,$allowed,true)) $data[$k]=$v;
    if ($data===[]) return;
    $exists=$wpdb->get_var($wpdb->prepare("SELECT id FROM $t WHERE desk=%s AND day=%s",$desk,$day));
    if ($exists) {
        $sets=[]; $params=[];
        foreach($data as $k=>$v){ $sets[]="$k=%s"; $params[]=is_string($v)||$v===null?$v:(string)$v; }
        $params[]=$desk; $params[]=$day;
        bd_news_db_retry($wpdb->prepare("UPDATE $t SET ".implode(',',$sets).", updated_at=NOW() WHERE desk=%s AND day=%s",...$params));
    } else {
        $cols=array_keys($data);
        $ph=implode(',',array_fill(0,count($cols),'%s'));
        $params=array_merge([$desk,$day],array_map(fn($v)=>is_string($v)||$v===null?$v:(string)$v,array_values($data)));
        bd_news_db_retry($wpdb->prepare("INSERT INTO $t (desk,day,".implode(',',$cols).",created_at,updated_at) VALUES (%s,%s,$ph,NOW(),NOW())",...$params));
    }
}

function bd_news_day_get(string $desk, string $day): ?array {
    global $wpdb;
    $t=bd_news_table('days');
    $row=$wpdb->get_row($wpdb->prepare("SELECT * FROM $t WHERE desk=%s AND day=%s",$desk,$day),ARRAY_A);
    return $row?:null;
}
