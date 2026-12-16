<?php
/**
 * Decision engine, quarantine log, feedback training, stats and retention.
 * Admin, REST, CLI and form integrations all come through these functions.
 */
declare(strict_types=1);
defined('ABSPATH')||exit;

function bd_spam_domain_matches(string $domain,array $domains): bool {
    $domain=bd_spam_lower(trim($domain));
    if($domain==='') return false;
    foreach($domains as $d){
        $d=bd_spam_lower(trim((string)$d));
        if($d==='') continue;
        if($domain===$d||str_ends_with($domain,'.'.$d)) return true;
    }
    return false;
}

function bd_spam_email_listed(string $email,string $domain,array $entries): bool {
    if($email==='') return false;
    if(in_array($email,$entries,true)) return true;
    if($domain!=='') return in_array('@'.$domain,$entries,true);
    return false;
}

/**
 * Evaluate one submission without writing logs or changing stats.
 * Hard clues (allowlist, honeypot, timing, lists, rate limit) run before the classifier.
 */
function bd_spam_evaluate(array $data,bool $useRateLimit=true): array {
    $get=static fn(string $key,$default='')=>array_key_exists($key,$data)?$data[$key]:$default;
    $settings=bd_spam_settings();
    $context=(string)$get('context','form')==='comment'?'comment':'form';
    $source=sanitize_key((string)$get('source',$context==='comment'?'comment':'generic'));
    if($source==='') $source=$context==='comment'?'comment':'generic';
    $content=(string)$get('content','');
    $author=(string)$get('author','');
    $subject=(string)$get('subject','');
    $email=bd_spam_lower(trim((string)$get('email','')));
    $domain=bd_spam_email_domain($email);
    $ip=(string)$get('ip','');
    if($ip===''&&!empty($_SERVER['REMOTE_ADDR'])) $ip=(string)$_SERVER['REMOTE_ADDR'];
    $ipHash=bd_spam_ip_hash($ip);
    if(!array_key_exists('user_agent',$data)) $data['user_agent']=isset($_SERVER['HTTP_USER_AGENT'])?(string)$_SERVER['HTTP_USER_AGENT']:'';
    $data['skip_ua']=!empty($get('skip_ua',false));

    $allowEmail=bd_spam_email_listed($email,$domain,bd_spam_list('allowlist','email'));
    $allowDomain=bd_spam_domain_matches($domain,bd_spam_list('allowlist','domain'));
    $allowIp=($ipHash!==''&&in_array($ipHash,bd_spam_list('allowlist','ip'),true));
    if($allowEmail||$allowDomain||$allowIp){
        return [
            'verdict'=>'ham','score'=>0.0,'log_odds'=>-9.0,'reasons'=>[['code'=>'allowlist','text'=>'Matched the allowlist','weight'=>0]],
            'allowlisted'=>true,'hard'=>false,'ip_hash'=>$ipHash,'source'=>$source,'context'=>$context,
        ];
    }

    $hard=false; $hardReasons=[];
    $hardReason=static function(string $code,string $text,float $weight=10.0) use (&$hard,&$hardReasons): void {
        $hard=true;
        $hardReasons[]=['code'=>$code,'text'=>$text,'weight'=>$weight];
    };

    $honeypot=$get('honeypot','');
    if(is_scalar($honeypot)&&trim((string)$honeypot)!=='') $hardReason('honeypot','Hidden form field was filled');

    $ts=(int)$get('timestamp',0);
    if($ts>0){
        $ageMs=(int)round(microtime(true)*1000)-$ts;
        if($ageMs>=0&&$ageMs<1200) $hardReason('too_fast','Submitted faster than 1.2 seconds after the form loaded');
    }

    if(bd_spam_email_listed($email,$domain,bd_spam_list('blocklist','email'))) $hardReason('blocked_email','Sender email is on the blocklist');
    if(bd_spam_domain_matches($domain,bd_spam_list('blocklist','domain'))) $hardReason('blocked_domain','Sender domain is on the blocklist');
    if($ipHash!==''&&in_array($ipHash,bd_spam_list('blocklist','ip'),true)) $hardReason('blocked_ip','Sender IP is on the blocklist');
    $keywords=bd_spam_list('blocklist','keyword');
    if($keywords!==[]){
        $emailLocal=$domain!==''?substr($email,0,strpos($email,'@')?:0):'';
        $hay=bd_spam_lower($content."\n".$author."\n".$subject."\n".$emailLocal);
        foreach($keywords as $kw){
            if($kw!==''){ $pos=function_exists('mb_strpos')?mb_strpos($hay,$kw,0,'UTF-8'):strpos($hay,$kw); }
            else $pos=false;
            if($pos!==false){ $hardReason('blocked_keyword','Blocked phrase matched: '.$kw); break; }
        }
    }

    if(!$hard&&$useRateLimit&&empty($data['skip_rate_limit'])){
        $window=(int)$settings['rate_window'];
        if(bd_spam_rate_hit($ipHash,(int)$settings['rate_limit'],$window)) $hardReason('rate_limit','Too many submissions from this sender in a short time');
    }

    if($hard){
        return [
            'verdict'=>'spam','score'=>1.0,'log_odds'=>9.0,'reasons'=>$hardReasons,
            'allowlisted'=>false,'hard'=>true,'ip_hash'=>$ipHash,'source'=>$source,'context'=>$context,
        ];
    }

    $analysis=bd_spam_analyse($data);
    $score=max(0.0,min(1.0,(float)$analysis['score']));
    if($score>=(float)$settings['spam_threshold']) $verdict='spam';
    elseif($score>=(float)$settings['hold_threshold']) $verdict='hold';
    else $verdict='ham';
    return [
        'verdict'=>$verdict,'score'=>round($score,4),'log_odds'=>(float)$analysis['log_odds'],'reasons'=>(array)$analysis['reasons'],
        'nb_log_odds'=>(float)$analysis['nb_log_odds'],'heuristic_points'=>(float)$analysis['heuristic_points'],
        'allowlisted'=>false,'hard'=>false,'ip_hash'=>$ipHash,'source'=>$source,'context'=>$context,
    ];
}

/** Full check: evaluate, log spam and review items, update stats, return the decision. */
function bd_spam_check(array $data): array {
    $settings=bd_spam_settings();
    $context=((string)($data['context']??'form')==='comment')?'comment':'form';
    $enabled=(bool)$settings['enabled']&&($context==='comment'?!empty($settings['protect_comments']):!empty($settings['protect_forms']));
    if(!$enabled){
        return [
            'verdict'=>'ham','score'=>0.0,'reasons'=>[],'apply'=>'allow','enforced'=>false,'blocked'=>false,'log_id'=>0,
            'ip_hash'=>'','mode'=>$settings['mode'],'source'=>sanitize_key((string)($data['source']??'generic')),'context'=>$context,'skipped'=>true,
        ];
    }
    $data['context']=$context;
    if(empty($data['source'])) $data['source']=$context==='comment'?'comment':'generic';
    $custom=apply_filters('bd_spam_pre_verdict',null,$data);
    if(is_array($custom)&&isset($custom['verdict'])&&in_array($custom['verdict'],['spam','hold','ham'],true)){
        $ip=(string)($data['ip']??''); if($ip===''&&!empty($_SERVER['REMOTE_ADDR'])) $ip=(string)$_SERVER['REMOTE_ADDR'];
        $res=array_merge(['score'=>0.0,'reasons'=>[],'allowlisted'=>false,'hard'=>false,'ip_hash'=>bd_spam_ip_hash($ip)],$custom);
    } else {
        $res=bd_spam_evaluate($data);
    }
    $enforced=($settings['mode']==='live'&&$res['verdict']!=='ham');
    $apply='allow';
    if($enforced){
        if($context==='comment') $apply=(string)$res['verdict'];
        elseif($res['verdict']==='spam') $apply='block';
        // A mid-score form message is logged for review but still delivered: only the spam threshold blocks a form.
    }
    $logId=0;
    if($res['verdict']!=='ham'&&empty($res['allowlisted'])) $logId=bd_spam_log_insert($data,$res);
    bd_spam_stats_bump($res,$apply);
    $out=array_merge($res,[
        'log_id'=>$logId,'enforced'=>$enforced,'apply'=>$apply,'blocked'=>in_array($apply,['spam','hold','block'],true),
        'mode'=>$settings['mode'],'source'=>sanitize_key((string)$data['source']),'context'=>$context,'skipped'=>false,
    ]);
    do_action('bd_spam_checked',$out,$data);
    return $out;
}

/** Classify without logging, stats, rate limit or UA penalty. Used by the admin test console and CLI. */
function bd_spam_preview(array $data): array {
    $data['skip_rate_limit']=true;
    if(!array_key_exists('skip_ua',$data)) $data['skip_ua']=true;
    $res=bd_spam_evaluate($data,false);
    if($res['verdict']==='ham') $res['would_apply']='allow';
    elseif($res['context']==='comment') $res['would_apply']=(string)$res['verdict'];
    else $res['would_apply']=$res['verdict']==='spam'?'block':'allow';
    return $res;
}

function bd_spam_log_insert(array $data,array $res): int {
    global $wpdb;
    $table=bd_spam_table_log();
    $content=(string)($data['content']??'');
    if(trim($content)==='') $content=trim(((string)($data['subject']??'')).' '.((string)($data['author']??'')));
    $now=bd_spam_utc_now();
    $reasons=wp_json_encode(array_values((array)($res['reasons']??[])),JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
    $ok=$wpdb->insert($table,[
        'source'=>sanitize_key((string)($data['source']??'generic'))?:'generic',
        'source_ref'=>(int)($data['source_ref']??0),
        'form_ref'=>bd_spam_truncate(sanitize_text_field((string)($data['form_id']??'')),64),
        'verdict'=>in_array($res['verdict']??'',['spam','hold','ham'],true)?(string)$res['verdict']:'spam',
        'status'=>'new',
        'score'=>max(0.0,min(1.0,(float)($res['score']??0))),
        'reasons'=>$reasons===false?'[]':$reasons,
        'author'=>bd_spam_truncate(sanitize_text_field((string)($data['author']??'')),190),
        'email'=>bd_spam_truncate(bd_spam_lower(trim((string)($data['email']??''))),190),
        'excerpt'=>bd_spam_truncate(wp_strip_all_tags($content),1500),
        'ip_hash'=>bd_spam_truncate((string)($res['ip_hash']??''),64),
        'learned'=>0,
        'created_at'=>$now,
        'updated_at'=>$now,
    ]);
    if($ok===false){
        error_log('Blank Desk Anti-Spam: log write failed: '.substr((string)$wpdb->last_error,0,200));
        return 0;
    }
    return (int)$wpdb->insert_id;
}

/** Link the log row and meta to the comment after WordPress inserts it. */
function bd_spam_link_comment(int $commentId,int $approved,$commentdata): void {
    if($commentId<1||!is_array($commentdata)) return;
    $logId=(int)($commentdata['bd_spam_log_id']??0);
    if($logId>0){
        global $wpdb;
        $wpdb->update(bd_spam_table_log(),['source_ref'=>$commentId,'updated_at'=>bd_spam_utc_now()],['id'=>$logId]);
        update_comment_meta($commentId,'bd_spam_log_id',$logId,true);
    }
    $verdict=(string)($commentdata['bd_spam_verdict']??'');
    if($verdict!==''&&$verdict!=='ham'){
        update_comment_meta($commentId,'bd_spam_verdict',$verdict,true);
        update_comment_meta($commentId,'bd_spam_score',(float)($commentdata['bd_spam_score']??0),true);
    }
}

function bd_spam_log_get(int $id): ?array {
    global $wpdb;
    if($id<1) return null;
    $table=bd_spam_table_log();
    $row=$wpdb->get_row($wpdb->prepare("SELECT * FROM $table WHERE id=%d",$id),ARRAY_A);
    return is_array($row)?$row:null;
}

function bd_spam_log_query(array $args=[]): array {
    global $wpdb;
    $table=bd_spam_table_log();
    $page=max(1,(int)($args['page']??1));
    $per=max(1,min(100,(int)($args['per_page']??20)));
    $where='1=1'; $vals=[];
    $status=(string)($args['status']??'all');
    if(in_array($status,['new','spam','ham','trash'],true)){ $where.=' AND status=%s'; $vals[]=$status; }
    $source=sanitize_key((string)($args['source']??''));
    if($source!==''){ $where.=' AND source=%s'; $vals[]=$source; }
    $countSql="SELECT COUNT(*) FROM $table WHERE $where";
    $total=(int)(($vals!==[]?$wpdb->get_var($wpdb->prepare($countSql,$vals)):$wpdb->get_var($countSql))?:0);
    $sql="SELECT * FROM $table WHERE $where ORDER BY id DESC LIMIT %d OFFSET %d";
    $rows=$wpdb->get_results($wpdb->prepare($sql,array_merge($vals,[$per,($page-1)*$per])),ARRAY_A)?:[];
    return ['rows'=>$rows,'total'=>$total,'page'=>$page,'per_page'=>$per,'pages'=>max(1,(int)ceil($total/$per))];
}

function bd_spam_log_counts(): array {
    global $wpdb;
    $table=bd_spam_table_log();
    $out=['new'=>0,'spam'=>0,'ham'=>0,'trash'=>0,'all'=>0];
    $rows=$wpdb->get_results("SELECT status, COUNT(*) AS c FROM $table GROUP BY status",ARRAY_A)?:[];
    foreach($rows as $r){
        $status=(string)($r['status']??''); $count=(int)($r['c']??0);
        if(isset($out[$status])) $out[$status]=$count;
        $out['all']+=$count;
    }
    return $out;
}

function bd_spam_log_sources(): array {
    global $wpdb;
    $table=bd_spam_table_log();
    $sources=$wpdb->get_col("SELECT DISTINCT source FROM $table ORDER BY source ASC");
    return is_array($sources)?array_values(array_filter(array_map('strval',$sources))):[];
}

function bd_spam_log_delete(int $id): bool {
    global $wpdb;
    if($id<1) return false;
    return (bool)$wpdb->delete(bd_spam_table_log(),['id'=>$id],['%d']);
}

function bd_spam_stats(): array {
    $defaults=['checked'=>0,'spam'=>0,'hold'=>0,'ham'=>0,'blocked'=>0,'learned_spam'=>0,'learned_ham'=>0,'since'=>''];
    $s=get_option('bd_spam_stats',[]);
    if(!is_array($s)) $s=[];
    $s=array_merge($defaults,$s);
    foreach(['checked','spam','hold','ham','blocked','learned_spam','learned_ham'] as $k) $s[$k]=(int)$s[$k];
    $s['since']=(string)$s['since'];
    return $s;
}

/** Update the counters: checked, verdict bucket and actual blocks. */
function bd_spam_stats_bump(array $res,string $apply): void {
    $s=bd_spam_stats();
    if($s['since']==='') $s['since']=bd_spam_utc_now();
    $s['checked']++;
    $verdict=(string)($res['verdict']??'ham');
    if(isset($s[$verdict])&&in_array($verdict,['spam','hold','ham'],true)) $s[$verdict]++;
    if(in_array($apply,['spam','hold','block'],true)) $s['blocked']++;
    update_option('bd_spam_stats',$s,false);
}

function bd_spam_bump_learned(string $label): void {
    $s=bd_spam_stats();
    $key=$label==='spam'?'learned_spam':'learned_ham';
    $s[$key]++;
    update_option('bd_spam_stats',$s,false);
}

/** Text used to train from a quarantine row. Prefers the live comment text. */
function bd_spam_training_text(array $row): string {
    $author=trim((string)($row['author']??''));
    $content=trim((string)($row['excerpt']??''));
    if(($row['source']??'')==='comment'&&(int)($row['source_ref']??0)>0){
        $comment=get_comment((int)$row['source_ref']);
        if($comment&&!is_wp_error($comment)){
            $author=trim((string)($comment->comment_author??$author));
            $content=trim((string)($comment->comment_content??$content));
        }
    }
    return trim($author."\n".$content);
}

/** Apply a human label to one log row. Trains the model once per decision change. */
function bd_spam_feedback(int $logId,string $label): bool {
    global $wpdb;
    if(!in_array($label,['spam','ham'],true)) return false;
    $row=bd_spam_log_get($logId);
    if(!$row) return false;
    $learned=(int)$row['learned'];
    $status=(string)$row['status'];
    if($status!==$label||$learned===0){
        $text=bd_spam_training_text($row);
        if($text!==''&&bd_spam_train($text,$label)){
            $learned=1;
            bd_spam_bump_learned($label);
        }
    }
    $wpdb->update(bd_spam_table_log(),['status'=>$label,'learned'=>$learned,'updated_at'=>bd_spam_utc_now()],['id'=>$logId],['%s','%d','%s'],['%d']);
    return true;
}

/** Train from a comment when no quarantine row exists (for example a previously ham comment). */
function bd_spam_train_comment($comment,string $label): bool {
    if(!in_array($label,['spam','ham'],true)) return false;
    if(!is_object($comment)) $comment=get_comment((int)$comment);
    if(!$comment||!isset($comment->comment_content)) return false;
    $text=trim(((string)($comment->comment_author??''))."\n".((string)$comment->comment_content));
    if($text==='') return false;
    if(!bd_spam_train($text,$label)) return false;
    bd_spam_bump_learned($label);
    return true;
}

/** Admin or REST review decision: spam, ham or delete. Shared by both surfaces. */
function bd_spam_admin_review(int $logId,string $decision): bool {
    if(!in_array($decision,['spam','ham','delete'],true)) return false;
    $row=bd_spam_log_get($logId);
    if(!$row) return false;
    if($decision==='delete'){
        $ok=bd_spam_log_delete($logId);
        bd_spam_audit('spam:log:'.$logId,'review:delete','ok');
        return $ok;
    }
    $label=$decision;
    if(($row['source']??'')==='comment'&&(int)($row['source_ref']??0)>0){
        $ref=(int)$row['source_ref'];
        $comment=get_comment($ref);
        if($comment&&!is_wp_error($comment)){
            $current=wp_get_comment_status($ref);
            $already=($label==='spam'&&$current==='spam')||($label==='ham'&&$current==='approved');
            if(!$already) wp_set_comment_status($ref,$label==='spam'?'spam':'approve');
            $row=bd_spam_log_get($logId);
            if($row&&((string)($row['status']??'')!==$label||(int)($row['learned']??0)===0)) bd_spam_feedback($logId,$label);
        } else {
            bd_spam_feedback($logId,$label);
        }
    } else {
        bd_spam_feedback($logId,$label);
    }
    bd_spam_audit('spam:log:'.$logId,'review:'.$label,'ok');
    return true;
}

/** Delete log rows older than the retention window. */
function bd_spam_purge_old(?int $days=null): int {
    global $wpdb;
    $settings=bd_spam_settings();
    if($days===null) $days=(int)$settings['retention_days'];
    $days=max(1,min(3650,(int)$days));
    $cutoff=gmdate('Y-m-d H:i:s',time()-$days*86400);
    $table=bd_spam_table_log();
    $wpdb->query($wpdb->prepare("DELETE FROM $table WHERE created_at < %s",$cutoff));
    return max(0,(int)$wpdb->rows_affected);
}

/** Throttled housekeeping on admin requests. No WP-Cron event is scheduled. */
function bd_spam_maybe_purge(): void {
    $last=(int)get_option('bd_spam_last_purge',0);
    if($last>time()-3600) return;
    update_option('bd_spam_last_purge',time(),false);
    bd_spam_purge_old();
}
