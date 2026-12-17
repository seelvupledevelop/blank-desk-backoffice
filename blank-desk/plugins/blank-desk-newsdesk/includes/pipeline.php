<?php
/** Pipeline: item store, collect, rewrite, publish stages, worker loop, runners and purge. */
declare(strict_types=1);
defined('ABSPATH')||exit;

function bd_news_valid_day(string $day): bool {
    if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/',$day,$m)) return false;
    return checkdate((int)$m[2],(int)$m[3],(int)$m[1]);
}

/** Optional forced failure for tests and drills: env BD_NEWS_FORCE_FAIL=collect,rewrite or filter. */
function bd_news_forced_fail(string $stage): void {
    $list=trim((string)getenv('BD_NEWS_FORCE_FAIL'));
    if ($list!=='') {
        $parts=array_map('trim',explode(',',$list));
        if (in_array($stage,$parts,true) || in_array('all',$parts,true)) throw new RuntimeException('forced failure for stage '.$stage.' (BD_NEWS_FORCE_FAIL)');
    }
    if (apply_filters('bd_news_force_fail',false,$stage)) throw new RuntimeException('forced failure for stage '.$stage.' (filter)');
}

/** Store one raw item if its URL hash or text hash is new for this desk. Returns the new row id, or 0. */
function bd_news_store_item(string $desk, string $day, array $it, string $origin='local', string $originDesk='', int $originPostId=0): int {
    global $wpdb;
    $t=bd_news_table('items');
    $url=trim((string)($it['url']??''));
    $title=trim((string)($it['title']??''));
    if ($url==='' || $title==='') return 0;
    $summary=trim((string)($it['summary']??''));
    $ukey=hash('sha256',$url);
    $chash=trim((string)($it['content_hash']??''));
    if ($chash==='') $chash=bd_news_content_hash($title,$summary);
    $section=trim((string)($it['section']??''));
    if ($section==='') $section=bd_news_pick_section($desk,$url);
    $published=trim((string)($it['published_at']??''));
    if ($published==='' || strtotime($published)===false) $published=null;
    else $published=gmdate('Y-m-d H:i:s',(int)strtotime($published));
    $sql=$wpdb->prepare(
        "INSERT IGNORE INTO $t (desk,day,source_key,source_url,title,summary,content_hash,source_name,section,origin,origin_desk,origin_post_id,published_at,status,fetched_at,created_at,updated_at)
         VALUES (%s,%s,%s,%s,%s,%s,%s,%s,%s,%s,%s,%d,%s,'collected',NOW(),NOW(),NOW())",
        $desk,$day,$ukey,$url,$title,$summary,$chash,trim((string)($it['source_name']??'')),$section,$origin,$originDesk,$originPostId,$published
    );
    $wpdb->query($sql);
    return ((int)$wpdb->rows_affected)>0?(int)$wpdb->insert_id:0;
}

function bd_news_get_item(string $desk, string $sourceKey): ?array {
    global $wpdb;
    $t=bd_news_table('items');
    $row=$wpdb->get_row($wpdb->prepare("SELECT * FROM $t WHERE desk=%s AND source_key=%s",$desk,$sourceKey),ARRAY_A);
    return $row?:null;
}

function bd_news_get_drafts(string $desk, string $sourceKey): array {
    global $wpdb;
    $t=bd_news_table('drafts');
    return (array)$wpdb->get_results($wpdb->prepare("SELECT * FROM $t WHERE desk=%s AND source_key=%s ORDER BY language ASC",$desk,$sourceKey),ARRAY_A);
}

function bd_news_refresh_day_counts(string $desk, string $day): void {
    global $wpdb;
    $d=bd_news_table('drafts');
    $stories=(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(DISTINCT source_key) FROM $d WHERE desk=%s AND day=%s AND wp_post_id>0",$desk,$day));
    $versions=(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $d WHERE desk=%s AND day=%s AND wp_post_id>0",$desk,$day));
    bd_news_day_upsert($desk,$day,['published_stories'=>$stories,'published_versions'=>$versions]);
}

/** COLLECT stage: fetch, dedupe by URL hash and text hash, keep newest up to quota, fill shortfall, log the day. */
function bd_news_stage_collect(array $job, array $opts=[]): array {
    bd_news_forced_fail('collect');
    $desk=(string)$job['desk']; $day=(string)$job['day'];
    $payload=is_array($job['payload']??null)?$job['payload']:[];
    $quota=(int)($payload['limit']??get_option('bd_news_quota',BD_NEWS_QUOTA));
    if ($quota<1) $quota=BD_NEWS_QUOTA;
    $cfg=bd_news_desk_config($desk);
    if (!$cfg) throw new RuntimeException('unknown desk '.$desk);
    $languages=bd_news_desk_languages($desk);
    $source=bd_news_source_for($desk);
    $raw=$source->fetch($desk,$day,$cfg);
    [$unique,$stats]=bd_news_normalize_dedupe($raw);
    $kept=0; $overQuota=0; $alreadyKnown=0;
    foreach ($unique as $it) {
        if ($kept>=$quota) { $overQuota++; continue; }
        $id=bd_news_store_item($desk,$day,$it,'local','');
        if ($id>0) {
            $kept++;
            bd_news_enqueue($desk,$day,'rewrite',$it['url'],['origin'=>'local'],3,0);
        } else {
            $alreadyKnown++;
        }
    }
    $warnings=[];
    $nearby=0; $need=$quota-$kept;
    if ($need>0) {
        foreach (bd_news_nearby_desks($desk) as $other) {
            if ($need<=0) break;
            $oConfig=bd_news_desk_config($other);
            if (!$oConfig) continue;
            try {
                $oSource=bd_news_source_for($other);
                $oRaw=$oSource->fetch($other,$day,$oConfig);
            } catch (Throwable $e) {
                $warnings[]='nearby '.$other.': '.$e->getMessage();
                continue;
            }
            [$oUnique]=bd_news_normalize_dedupe($oRaw);
            foreach ($oUnique as $it) {
                if ($need<=0) break;
                $copy=$it; $copy['section']=$it['section']!==''?$it['section']:bd_news_pick_section($desk,$it['url']);
                $id=bd_news_store_item($desk,$day,$copy,'nearby',$other);
                if ($id>0) {
                    $nearby++; $need--;
                    bd_news_enqueue($desk,$day,'rewrite',$it['url'],['origin'=>'nearby','origin_desk'=>$other],3,0);
                }
            }
        }
    }
    $global=0; $need=$quota-($kept+$nearby);
    if ($need>0) {
        $gposts=get_posts([
            'post_type'=>'bd_story','post_status'=>'publish','posts_per_page'=>100,'orderby'=>'date','order'=>'DESC','fields'=>'ids',
            'meta_query'=>[
                ['key'=>'bd_edition','value'=>'global'],
                ['key'=>'bd_local_desks','value'=>'"'.$desk.'"','compare'=>'LIKE'],
            ],
        ]);
        foreach ((array)$gposts as $gid) {
            if ($need<=0) break;
            $gid=(int)$gid;
            if ($gid<=0) continue;
            $pub=(string)get_post_field('post_date_gmt',$gid);
            if ($pub==='' || str_starts_with($pub,'0000')) $pub=null;
            $it=[
                'url'=>'global://post/'.$gid,
                'title'=>get_the_title($gid),
                'summary'=>(string)get_post_meta($gid,'bd_lead',true),
                'source_name'=>'Global Desk',
                'section'=>(string)get_post_meta($gid,'bd_primary_section',true),
                'published_at'=>$pub,
                'content_hash'=>hash('sha256','global|'.$gid),
            ];
            $id=bd_news_store_item($desk,$day,$it,'global','global',$gid);
            if ($id>0) {
                global $wpdb;
                $t=bd_news_table('items');
                $wpdb->query($wpdb->prepare("UPDATE $t SET status='filled', updated_at=NOW() WHERE id=%d",$id));
                $global++; $need--;
            }
        }
    }
    $shortfall=max(0,$quota-($kept+$nearby+$global));
    $log=[
        'quota'=>$quota,'languages'=>$languages,'source'=>$source->id(),
        'fetched'=>$stats['fetched'],'dup_url'=>$stats['dup_url'],'dup_text'=>$stats['dup_text'],
        'unique_items'=>count($unique),'kept_local'=>$kept,'already_known'=>$alreadyKnown,
        'from_nearby'=>$nearby,'from_global'=>$global,'over_quota'=>$overQuota,'shortfall'=>$shortfall,
        'warnings'=>$warnings,'policy'=>'local > nearby desks in same country > Global stories via bd_local_desks; never invented',
    ];
    bd_news_day_upsert($desk,$day,[
        'quota'=>$quota,'languages'=>implode(',',$languages),
        'fetched'=>$stats['fetched'],'dup_url'=>$stats['dup_url'],'dup_text'=>$stats['dup_text'],
        'unique_items'=>count($unique),'kept_local'=>$kept,'from_nearby'=>$nearby,'from_global'=>$global,
        'over_quota'=>$overQuota,'shortfall'=>$shortfall,
        'status'=>$shortfall>0?'shortfall':'complete',
        'log'=>wp_json_encode($log),
    ]);
    return $log;
}

/** REWRITE stage: one draft per desk language, then queue one publish job for the story. */
function bd_news_stage_rewrite(array $job, array $opts=[]): array {
    bd_news_forced_fail('rewrite');
    $desk=(string)$job['desk']; $day=(string)$job['day']; $key=(string)$job['source_key'];
    $item=bd_news_get_item($desk,$key);
    if (!$item) throw new RuntimeException('item not found for source_key '.$key);
    $intake=bd_news_intake_for_job($job);
    if ($intake) return bd_news_stage_rewrite_intake($job,$intake,$opts);
    $cfg=bd_news_desk_config($desk);
    if (!$cfg) throw new RuntimeException('unknown desk '.$desk);
    $languages=bd_news_desk_languages($desk);
    if ($languages===[]) throw new RuntimeException('desk has no languages');
    $provider=bd_news_ai_provider();
    $deskCtx=['code'=>$desk,'city'=>(string)($cfg['city']??''),'segment'=>(string)($cfg['segment']??$desk)];
    $section=$item['section']!==''?$item['section']:bd_news_pick_section($desk,(string)$item['source_url']);
    $input=['url'=>(string)$item['source_url'],'title'=>(string)$item['title'],'summary'=>(string)$item['summary'],
        'source_name'=>(string)$item['source_name'],'published_at'=>(string)$item['published_at'],'section'=>$section];
    global $wpdb;
    $t=bd_news_table('drafts');
    $made=[];
    foreach ($languages as $lang) {
        $out=$provider->rewrite($input,$lang,$deskCtx);
        $title=trim((string)($out['title']??''));
        $lead=trim((string)($out['lead']??''));
        $body=trim((string)($out['body']??''));
        if ($title==='' || $lead==='' || $body==='') throw new RuntimeException('provider returned an empty draft for '.$lang);
        $wpdb->query($wpdb->prepare(
            "INSERT INTO $t (desk,day,source_key,language,title,lead,body,section,provider,created_at,updated_at)
             VALUES (%s,%s,%s,%s,%s,%s,%s,%s,%s,NOW(),NOW())
             ON DUPLICATE KEY UPDATE
               title=IF(wp_post_id=0,VALUES(title),title),
               lead=IF(wp_post_id=0,VALUES(lead),lead),
               body=IF(wp_post_id=0,VALUES(body),body),
               section=IF(wp_post_id=0,VALUES(section),section),
               provider=IF(wp_post_id=0,VALUES(provider),provider),
               updated_at=IF(wp_post_id=0,NOW(),updated_at)",
            $desk,$day,$key,$lang,$title,$lead,$body,$section,$provider->id()
        ));
        $made[]=$lang;
    }
    $it=bd_news_table('items');
    $wpdb->query($wpdb->prepare("UPDATE $it SET status='rewritten', updated_at=NOW() WHERE desk=%s AND source_key=%s",$desk,$key));
    bd_news_enqueue($desk,$day,'publish',(string)$item['source_url'],[],3,0);
    return ['languages'=>$made,'provider'=>$provider->id(),'drafts'=>count($made)];
}

/** Validate/rewrite an imported story JSON into one draft for its declared language, then queue publish. */
function bd_news_stage_rewrite_intake(array $job, array $intake, array $opts=[]): array {
    $desk=(string)$job['desk']; $day=(string)$intake['day']; $key=(string)$job['source_key'];
    $item=bd_news_get_item($desk,$key);
    if (!$item) throw new RuntimeException('intake item not found for source_key '.$key);
    $lang=(string)$intake['language'];
    $title=trim((string)$intake['title']);
    $lead=trim((string)$intake['lead']);
    $body=trim((string)$intake['body']);
    if ($title==='' || $lead==='' || $body==='') throw new RuntimeException('intake draft is missing title, lead or body');
    $quotes=json_decode((string)($intake['quotes_json']??'[]'),true);
    if (!is_array($quotes)) $quotes=[];
    $qc=bd_news_intake_quote_check($desk,(string)$intake['source_url'],$quotes,$key);
    if (empty($qc['ok'])) throw new RuntimeException((string)($qc['error']??'quote not found in source item'));
    $tags=json_decode((string)($intake['tags_json']??'[]'),true);
    if (!is_array($tags)) $tags=[];
    $section=(string)$intake['section'];
    global $wpdb;
    $t=bd_news_table('drafts');
    $wpdb->query($wpdb->prepare(
        "INSERT INTO $t (desk,day,source_key,language,title,lead,body,section,provider,quotes_json,tags_json,created_at,updated_at)
         VALUES (%s,%s,%s,%s,%s,%s,%s,%s,'intake-json',%s,%s,NOW(),NOW())
         ON DUPLICATE KEY UPDATE
           title=IF(wp_post_id=0,VALUES(title),title),
           lead=IF(wp_post_id=0,VALUES(lead),lead),
           body=IF(wp_post_id=0,VALUES(body),body),
           section=IF(wp_post_id=0,VALUES(section),section),
           provider=IF(wp_post_id=0,VALUES(provider),provider),
           quotes_json=IF(wp_post_id=0,VALUES(quotes_json),quotes_json),
           tags_json=IF(wp_post_id=0,VALUES(tags_json),tags_json),
           updated_at=IF(wp_post_id=0,NOW(),updated_at)",
        $desk,$day,$key,$lang,$title,$lead,$body,$section,
        (string)wp_json_encode($quotes),(string)wp_json_encode($tags)
    ));
    $draftId=(int)$wpdb->get_var($wpdb->prepare("SELECT id FROM $t WHERE desk=%s AND source_key=%s AND language=%s",$desk,$key,$lang));
    $it=bd_news_table('items');
    $wpdb->query($wpdb->prepare("UPDATE $it SET status='rewritten', updated_at=NOW() WHERE desk=%s AND source_key=%s",$desk,$key));
    if ($draftId>0) {
        $wpdb->update(bd_news_intake_table(),['draft_id'=>$draftId,'updated_at'=>current_time('mysql',true)],['id'=>(int)$intake['id']]);
    }
    bd_news_enqueue($desk,$day,'publish',(string)$intake['source_url'],['intake'=>1,'intake_id'=>(int)$intake['id']],3,0,$key);
    return ['languages'=>[$lang],'provider'=>'intake-json','drafts'=>1,'intake'=>true,'draft_id'=>$draftId];
}

/** PUBLISH stage: per-desk lock, idempotent bd_story posts, two language versions share bd_story_group. */
function bd_news_stage_publish(array $job, array $opts=[]): array {
    bd_news_forced_fail('publish');
    $desk=(string)$job['desk']; $day=(string)$job['day']; $key=(string)$job['source_key'];
    $owner='pub-'.getmypid().'-'.bin2hex(random_bytes(4));
    $ttl=max(5,(int)($opts['lock-ttl'] ?? 30));
    if (!bd_news_lock_acquire($desk,$owner,$ttl,$desk.'|'.$day.'|'.$key)) {
        return ['requeue'=>true,'delay'=>(int)($opts['lock-retry-ms'] ?? 250),'reason'=>'desk lock busy'];
    }
    global $wpdb;
    try {
        $item=bd_news_get_item($desk,$key);
        if (!$item) throw new RuntimeException('item not found for source_key '.$key);
        $drafts=bd_news_get_drafts($desk,$key);
        if ($drafts===[]) throw new RuntimeException('no drafts for source_key '.$key);
        $group='news-'.$desk.'-'.substr($key,0,12);
        $postIds=[]; $created=0; $skipped=0;
        foreach ($drafts as $d) {
            $lang=(string)$d['language'];
            $pid=(int)$d['wp_post_id'];
            if ($pid>0) {
                $st=get_post_status($pid);
                if ($st && $st!=='trash') { $postIds[$lang]=$pid; $skipped++; continue; }
            }
            $existing=get_posts([
                'post_type'=>'bd_story','post_status'=>'any','posts_per_page'=>1,'fields'=>'ids',
                'meta_query'=>[
                    ['key'=>'bd_news_source_key','value'=>$key],
                    ['key'=>'bd_edition','value'=>$desk],
                    ['key'=>'bd_language','value'=>$lang],
                ],
            ]);
            if ($existing) {
                $pid=(int)$existing[0];
                $wpdb->query($wpdb->prepare("UPDATE ".bd_news_table('drafts')." SET wp_post_id=%d, published_at=IFNULL(published_at,NOW()), updated_at=NOW() WHERE id=%d",$pid,(int)$d['id']));
                $postIds[$lang]=$pid; $skipped++; continue;
            }
            $title=(string)$d['title'];
            $base=sanitize_title($title);
            if ($base==='') $base='news-'.substr($key,0,8);
            $slug=substr($base,0,120).'-'.substr($key,0,8);
            $blocks=[];
            foreach (preg_split('/\n\s*\n/',trim((string)$d['body']))?:[] as $para) {
                $para=trim((string)$para);
                if ($para!=='') $blocks[]=['type'=>'paragraph','text'=>$para];
            }
            $quotes=json_decode((string)($d['quotes_json']??'[]'),true);
            if (!is_array($quotes)) $quotes=[];
            $cleanQuotes=[];
            foreach ($quotes as $q) {
                if (!is_array($q)) continue;
                $qt=trim((string)($q['text']??''));
                if ($qt==='') continue;
                $speaker=trim((string)($q['speaker']??''));
                $role=trim((string)($q['role']??''));
                $attribution=$speaker!==''?($speaker.($role!==''?', '.$role:'')):$role;
                $clean=['text'=>$qt,'speaker'=>$speaker,'role'=>$role,'source'=>(string)($q['source']??'')];
                $cleanQuotes[]=$clean;
                $blocks[]=['type'=>'quote','text'=>$qt,'speaker'=>$speaker,'role'=>$role,'attribution'=>$attribution,'source'=>$clean['source']];
            }
            $tags=json_decode((string)($d['tags_json']??'[]'),true);
            if (!is_array($tags)) $tags=[];
            $tags=array_values(array_filter(array_map(fn($v)=>trim((string)$v),$tags),fn($v)=>$v!==''));
            if ($blocks===[]) $blocks=[['type'=>'paragraph','text'=>$title]];
            $pid=wp_insert_post(['post_type'=>'bd_story','post_status'=>'publish','post_title'=>$title,'post_name'=>$slug,'post_content'=>''],true);
            if (is_wp_error($pid) || !$pid) throw new RuntimeException('wp_insert_post failed: '.(is_wp_error($pid)?$pid->get_error_message():'unknown'));
            $pid=(int)$pid;
            $section=(string)($d['section']??'');
            if ($section==='') $section=(string)$item['section'];
            if ($section==='') $section='economy';
            update_post_meta($pid,'bd_edition',$desk);
            update_post_meta($pid,'bd_language',$lang);
            update_post_meta($pid,'bd_primary_section',$section);
            update_post_meta($pid,'bd_story_group',$group);
            $imageId=(int)($d['image_id']??$d['media_id']??0);
            if($imageId>0 && function_exists('bd_story_image_bind')) bd_story_image_bind($pid,$imageId,0,'');
            update_post_meta($pid,'bd_lead',(string)$d['lead']);
            update_post_meta($pid,'bd_blocks',$blocks);
            update_post_meta($pid,'bd_news_source_key',$key);
            update_post_meta($pid,'bd_news_day',$day);
            update_post_meta($pid,'bd_sources',[['url'=>(string)$item['source_url'],'name'=>(string)$item['source_name']]]);
            if ($cleanQuotes!==[]) update_post_meta($pid,'bd_news_quotes',$cleanQuotes);
            if ($tags!==[]) update_post_meta($pid,'bd_news_tags',$tags);
            if (function_exists('bd_record_route')) bd_record_route($pid);
            if (function_exists('bd_importance_after_rewrite')) bd_importance_after_rewrite($pid,['source'=>'automatic','trigger'=>'newsdesk_publish']);
            $wpdb->query($wpdb->prepare("UPDATE ".bd_news_table('drafts')." SET wp_post_id=%d, published_at=NOW(), updated_at=NOW() WHERE id=%d",$pid,(int)$d['id']));
            $postIds[$lang]=$pid; $created++;
        }
        $wpdb->query($wpdb->prepare("UPDATE ".bd_news_table('items')." SET status='published', updated_at=NOW() WHERE desk=%s AND source_key=%s",$desk,$key));
        $intake=bd_news_intake_get_by_source($desk,$key);
        if ($intake) {
            $firstPost=0; foreach ($postIds as $p) { $firstPost=(int)$p; break; }
            if ($firstPost===0) $firstPost=(int)($intake['post_id']??0);
            $upd=['status'=>'published','error'=>null,'post_id'=>$firstPost,'updated_at'=>current_time('mysql',true)];
            $draftId=(int)$wpdb->get_var($wpdb->prepare("SELECT id FROM ".bd_news_table('drafts')." WHERE desk=%s AND source_key=%s AND wp_post_id>0 ORDER BY id ASC LIMIT 1",$desk,$key));
            if ($draftId>0) $upd['draft_id']=$draftId;
            $wpdb->update(bd_news_intake_table(),$upd,['id'=>(int)$intake['id']]);
        }
        bd_news_refresh_day_counts($desk,$day);
        return ['posts'=>$postIds,'created'=>$created,'skipped'=>$skipped,'group'=>$group];
    } finally {
        bd_news_lock_release($desk,$owner);
    }
}

/** Route one claimed job to its stage worker. */
function bd_news_process_job(array $job, array $opts=[]): array {
    return match ((string)$job['stage']) {
        'collect'=>bd_news_stage_collect($job,$opts),
        'rewrite'=>bd_news_stage_rewrite($job,$opts),
        'publish'=>bd_news_stage_publish($job,$opts),
        default=>throw new RuntimeException('unknown stage '.$job['stage']),
    };
}

/**
 * Worker process loop. Claims one job at a time with bd_news_claim(), processes it, records done or
 * failed/retry. Ends when no pending job matches the filter (or max-jobs / idle timeout is hit).
 */
function bd_news_worker_loop(array $opts=[]): array {
    $stage=(string)($opts['stage'] ?? 'any');
    $desk=(string)($opts['desk'] ?? '');
    $day=(string)($opts['day'] ?? '');
    $lease=max(5,(int)($opts['lease'] ?? 120));
    $backoff=max(0,(int)($opts['backoff'] ?? 2));
    $latency=max(0,(int)($opts['latency-ms'] ?? 0));
    $idleTimeout=max(1,(int)($opts['idle-timeout'] ?? 120));
    $idleMs=max(10,(int)($opts['idle-ms'] ?? 25));
    $maxJobs=max(0,(int)($opts['max-jobs'] ?? 0));
    $workerId='w-'.getmypid().'-'.bin2hex(random_bytes(4));
    $completed=0; $failed=0; $requeued=0; $started=time();
    while (true) {
        $job=bd_news_claim($stage,$desk,$day,$lease,$workerId);
        if ($job) {
            if ($latency>0) usleep($latency*1000);
            try {
                $res=bd_news_process_job($job,$opts+['worker_id'=>$workerId]);
                if (!empty($res['requeue'])) {
                    bd_news_requeue_job($job,(int)($res['delay'] ?? 250));
                    $requeued++;
                } else {
                    bd_news_complete_job($job,$res);
                    $completed++;
                }
            } catch (Throwable $e) {
                bd_news_fail_job($job,$e->getMessage(),$backoff);
                $failed++;
            }
            if ($maxJobs>0 && ($completed+$failed)>=$maxJobs) break;
            continue;
        }
        $pending=bd_news_pending_count($stage,$desk,$day);
        if ($pending===0) break;
        if ((time()-$started)>$idleTimeout) break;
        usleep($idleMs*1000);
    }
    return ['worker'=>$workerId,'completed'=>$completed,'failed'=>$failed,'requeued'=>$requeued,'pending'=>bd_news_pending_count($stage,$desk,$day)];
}

/** Start separate worker PHP processes and wait for all of them. */
function bd_news_spawn_workers(int $count, array $opts): array {
    $count=max(1,$count);
    $script=dirname(__DIR__).'/bin/worker.php';
    $php=PHP_BINARY;
    $env=getenv();
    if (!is_array($env)) $env=[];
    $env['BD_WP_ROOT']=rtrim(ABSPATH,'/');
    $procs=[];
    for ($i=0;$i<$count;$i++) {
        $args=[$php,$script];
        foreach (['stage','desk','day','lease','backoff','latency-ms','idle-timeout','idle-ms','max-jobs','lock-retry-ms'] as $k) {
            if (isset($opts[$k]) && $opts[$k]!=='' && $opts[$k]!==null) $args[]='--'.$k.'='.(string)$opts[$k];
        }
        $out=tempnam(sys_get_temp_dir(),'bdnw-');
        $cmd=implode(' ',array_map('escapeshellarg',$args));
        $spec=[0=>['file','/dev/null','r'],1=>['file',$out,'a'],2=>['file',$out,'a']];
        $proc=@proc_open($cmd,$spec,$pipes,null,$env);
        if (!is_resource($proc)) {
            @unlink($out);
            $procs[]=['proc'=>null,'out'=>'','code'=>-1,'output'=>'proc_open failed'];
            continue;
        }
        $procs[]=['proc'=>$proc,'out'=>$out,'code'=>null];
    }
    $res=[];
    foreach ($procs as $p) {
        $code=$p['proc']?proc_close($p['proc']):(int)$p['code'];
        $txt=$p['out']!==''?trim((string)@file_get_contents($p['out'])):'';
        if ($p['out']!=='') @unlink($p['out']);
        $res[]=['code'=>$code,'output'=>$txt];
    }
    return $res;
}

/** Counts for status and run reports. */
function bd_news_run_summary(string $desk='', string $day=''): array {
    global $wpdb;
    $jobs=bd_news_table('jobs'); $reviews=bd_news_table('reviews'); $drafts=bd_news_table('drafts');
    $items=bd_news_table('items'); $locks=bd_news_table('locks');
    $val=function(string $sql, array $p=[]){ global $wpdb; return (int)($p?$wpdb->get_var($wpdb->prepare($sql,...$p)):$wpdb->get_var($sql)); };
    $w=function(string $alias) use ($desk,$day): array {
        $sql=''; $p=[];
        if ($desk!==''){ $sql.=' AND '.$alias.'desk=%s'; $p[]=$desk; }
        if ($day!==''){ $sql.=' AND '.$alias.'day=%s'; $p[]=$day; }
        return [$sql,$p];
    };
    [$ws,$wp]=$w('j.');
    $failed=$val("SELECT COUNT(*) FROM $jobs j WHERE j.state='failed'".$ws,$wp);
    $pending=$val("SELECT COUNT(*) FROM $jobs j WHERE j.state IN ('new','working')".$ws,$wp);
    $done=$val("SELECT COUNT(*) FROM $jobs j WHERE j.state='done'".$ws,$wp);
    $stale=$val("SELECT COUNT(*) FROM $jobs j WHERE j.state='working' AND j.lease_until<NOW(3)".$ws,$wp);
    $workers=$val("SELECT COUNT(DISTINCT j.worker_id) FROM $jobs j WHERE j.worker_id<>''".$ws,$wp);
    [$wrs,$wrp]=$w('r.');
    $reviewsOpen=$val("SELECT COUNT(*) FROM $reviews r WHERE r.status='open'".$wrs,$wrp);
    [$wds,$wdp]=$w('d.');
    $draftsN=$val("SELECT COUNT(*) FROM $drafts d WHERE 1=1".$wds,$wdp);
    $versions=$val("SELECT COUNT(*) FROM $drafts d WHERE d.wp_post_id>0".$wds,$wdp);
    $stories=$val("SELECT COUNT(DISTINCT d.source_key) FROM $drafts d WHERE d.wp_post_id>0".$wds,$wdp);
    [$wis,$wip]=$w('i.');
    $itemsN=$val("SELECT COUNT(*) FROM $items i WHERE 1=1".$wis,$wip);
    $locksHeld=$val("SELECT COUNT(*) FROM $locks l WHERE l.expires_at>=NOW()".($desk!==''?' AND l.desk=%s':''),$desk!==''?[$desk]:[]);
    return [
        'desk'=>$desk,'day'=>$day,
        'jobs_total'=>$failed+$pending+$done,'jobs_done'=>$done,'jobs_failed'=>$failed,'jobs_pending'=>$pending,
        'stale_leases'=>$stale,'workers'=>$workers,
        'reviews_open'=>$reviewsOpen,'items'=>$itemsN,
        'drafts'=>$draftsN,'stories_published'=>$stories,'versions_published'=>$versions,
        'locks_held'=>$locksHeld,
        'job_counts'=>bd_news_job_counts($desk,$day),
        'day_log'=>($desk!=='' && $day!=='')?bd_news_day_get($desk,$day):null,
    ];
}

/** Run one desk for one day: queue collect, run concurrent workers, return the summary. */
function bd_news_run_desk(array $opts): array {
    bd_news_install();
    $desk=(string)($opts['desk'] ?? '');
    $day=(string)($opts['day'] ?? gmdate('Y-m-d'));
    if (!bd_news_desk_config($desk)) throw new InvalidArgumentException('unknown desk: '.$desk);
    if (!bd_news_valid_day($day)) throw new InvalidArgumentException('day must be YYYY-MM-DD: '.$day);
    $limit=max(1,(int)($opts['limit'] ?? BD_NEWS_QUOTA));
    $concurrency=max(1,(int)($opts['concurrency'] ?? 6));
    $lease=max(5,(int)($opts['lease'] ?? 120));
    $backoff=max(0,(int)($opts['backoff'] ?? 2));
    $latency=max(0,(int)($opts['latency-ms'] ?? 0));
    $timeout=max(5,(int)($opts['timeout'] ?? 300));
    $source=bd_news_source_for($desk);
    $enq=bd_news_enqueue($desk,$day,'collect',bd_news_collect_url($desk,$day,$source),['limit'=>$limit],3,0);
    $spawn=bd_news_spawn_workers($concurrency,[
        'stage'=>'any','desk'=>$desk,'day'=>$day,'lease'=>$lease,'backoff'=>$backoff,
        'latency-ms'=>$latency,'idle-timeout'=>$timeout,'idle-ms'=>25,'lock-retry-ms'=>250,
    ]);
    $summary=bd_news_run_summary($desk,$day);
    $exit=$summary['jobs_pending']===0 && $summary['jobs_failed']===0 ? 0 : 2;
    return ['desk'=>$desk,'day'=>$day,'languages'=>bd_news_desk_languages($desk),'enqueued'=>$enq,
        'workers'=>$spawn,'summary'=>$summary,'exit_code'=>$exit];
}

/** Kick off the roster (or a list) for one day with stagger between desks and shared worker pool. */
function bd_news_run_all(array $opts): array {
    bd_news_install();
    $day=(string)($opts['day'] ?? gmdate('Y-m-d'));
    if (!bd_news_valid_day($day)) throw new InvalidArgumentException('day must be YYYY-MM-DD: '.$day);
    $desksOpt=(string)($opts['desks'] ?? 'roster');
    if ($desksOpt==='roster') $desks=bd_news_roster_desks();
    elseif ($desksOpt==='all') {
        $desks=[];
        foreach (bd_news_editions() as $e) if ((string)($e['code']??'')!=='') $desks[]=(string)$e['code'];
    } else $desks=array_values(array_filter(array_map('trim',explode(',',$desksOpt))));
    if ($desks===[]) throw new InvalidArgumentException('no desks selected');
    $limit=max(1,(int)($opts['limit'] ?? BD_NEWS_QUOTA));
    $concurrency=max(1,(int)($opts['concurrency'] ?? 12));
    $staggerMs=max(0,(int)($opts['stagger-ms'] ?? 30000));
    $lease=max(5,(int)($opts['lease'] ?? 120));
    $backoff=max(0,(int)($opts['backoff'] ?? 2));
    $latency=max(0,(int)($opts['latency-ms'] ?? 0));
    $timeout=max(5,(int)($opts['timeout'] ?? 600));
    $enq=[];
    foreach ($desks as $i=>$desk) {
        if (!bd_news_desk_config($desk)) throw new InvalidArgumentException('unknown desk in list: '.$desk);
        $source=bd_news_source_for($desk);
        $enq[$desk]=bd_news_enqueue($desk,$day,'collect',bd_news_collect_url($desk,$day,$source),['limit'=>$limit],3,$i*$staggerMs);
    }
    $spawn=bd_news_spawn_workers($concurrency,[
        'stage'=>'any','day'=>$day,'lease'=>$lease,'backoff'=>$backoff,
        'latency-ms'=>$latency,'idle-timeout'=>$timeout,'idle-ms'=>25,'lock-retry-ms'=>250,
    ]);
    $summary=bd_news_run_summary('',$day);
    $perDesk=[];
    foreach ($desks as $desk) {
        $d=bd_news_day_get($desk,$day);
        $perDesk[$desk]=[
            'status'=>$d['status']??'missing','kept_local'=>(int)($d['kept_local']??0),
            'from_nearby'=>(int)($d['from_nearby']??0),'from_global'=>(int)($d['from_global']??0),
            'shortfall'=>(int)($d['shortfall']??0),'published_stories'=>(int)($d['published_stories']??0),
            'published_versions'=>(int)($d['published_versions']??0),'languages'=>(string)($d['languages']??''),
        ];
    }
    $exit=$summary['jobs_pending']===0 && $summary['jobs_failed']===0 ? 0 : 2;
    return ['day'=>$day,'desks'=>$desks,'limit'=>$limit,'stagger_ms'=>$staggerMs,'enqueued'=>$enq,
        'workers'=>$spawn,'summary'=>$summary,'per_desk'=>$perDesk,'exit_code'=>$exit];
}

/** Rollback for one desk and day: delete pipeline posts, drafts, items, jobs, reviews and the day log. */
function bd_news_purge(string $desk, string $day): array {
    global $wpdb;
    if (!bd_news_valid_day($day)) throw new InvalidArgumentException('day must be YYYY-MM-DD: '.$day);
    $posts=[];
    $draftsT=bd_news_table('drafts');
    foreach ((array)$wpdb->get_results($wpdb->prepare("SELECT wp_post_id FROM $draftsT WHERE desk=%s AND day=%s AND wp_post_id>0",$desk,$day),ARRAY_A) as $r) {
        $posts[(int)$r['wp_post_id']]=true;
    }
    $found=get_posts(['post_type'=>'bd_story','post_status'=>'any','posts_per_page'=>500,'fields'=>'ids','meta_query'=>[
        ['key'=>'bd_news_day','value'=>$day],
        ['key'=>'bd_edition','value'=>$desk],
    ]]);
    foreach ((array)$found as $pid) $posts[(int)$pid]=true;
    $deleted=0;
    foreach (array_keys($posts) as $pid) {
        if ($pid>0 && get_post_type($pid)==='bd_story') { wp_delete_post($pid,true); $deleted++; }
    }
    $out=['desk'=>$desk,'day'=>$day,'posts_deleted'=>$deleted];
    foreach (['reviews','jobs','drafts','items','intake','days'] as $tbl) {
        $t=bd_news_table($tbl);
        $wpdb->query($wpdb->prepare("DELETE FROM $t WHERE desk=%s AND day=%s",$desk,$day));
        $out[$tbl]=(int)$wpdb->rows_affected;
    }
    return $out;
}

/** Check every local desk in the roster resolves: config, languages (English included), desk URLs. */
function bd_news_validate_roster(): array {
    $errors=[]; $rows=[];
    $r=function_exists('bd_routes')?bd_routes():null;
    foreach (bd_news_roster_desks() as $code) {
        $cfg=bd_news_desk_config($code);
        if (!$cfg) { $errors[]=$code.': missing from bd_editions'; continue; }
        $langs=bd_news_desk_languages($code);
        if ($langs===[] || !in_array('en',$langs,true)) { $errors[]=$code.': English missing from languages'; continue; }
        $urls=[];
        foreach ($langs as $lang) {
            try {
                if ($r) {
                    $url=$r->url($code,$lang);
                    $path=(string)wp_parse_url($url,PHP_URL_PATH);
                    $res=$r->resolve($path);
                    if (($res['type']??'')!=='edition-language' || ($res['edition']??'')!==$code || ($res['language']??'')!==$lang) {
                        $errors[]=$code.'/'.$lang.': route resolve mismatch '.wp_json_encode($res);
                        continue;
                    }
                    $urls[$lang]=$url;
                }
            } catch (Throwable $e) {
                $errors[]=$code.'/'.$lang.': '.$e->getMessage();
            }
        }
        $rows[]=['code'=>$code,'country'=>(string)($cfg['country']??''),'city'=>(string)($cfg['city']??''),
            'languages'=>$langs,'urls'=>$urls];
    }
    if (count($rows)!==36) $errors[]='roster count is '.count($rows).', expected 36';
    return ['ok'=>$errors===[] ,'errors'=>$errors,'desks'=>$rows];
}
