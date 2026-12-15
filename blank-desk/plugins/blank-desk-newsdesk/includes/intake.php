<?php
/**
 * JSON intake for finished AI stories.
 *
 * One shared importer (bd_news_intake_import) validates a story JSON file, cleans text,
 * keeps quotes as structured data, checks quotes against an existing source item when one
 * exists, stores the raw JSON and content hash in bd_news_intake, and enqueues the normal
 * rewrite (validate/rewrite) then publish jobs in the shared MariaDB queue.
 */
declare(strict_types=1);
defined('ABSPATH')||exit;

function bd_news_intake_table(): string {
    return bd_news_table('intake');
}

/** Strip tags and normalise one text field. Quotes never keep HTML. */
function bd_news_intake_clean_text(mixed $value, bool $multiline=false): string {
    if (!is_scalar($value)) return '';
    $s=wp_strip_all_tags((string)$value);
    $s=$multiline ? sanitize_textarea_field($s) : sanitize_text_field($s);
    $s=str_replace(["\r\n","\r"],"\n",$s);
    if ($multiline) {
        $s=preg_replace('/[ \t]+\n/u',"\n",$s) ?? $s;
        $s=preg_replace('/\n{3,}/u',"\n\n",$s) ?? $s;
    }
    return trim($s);
}

function bd_news_intake_result(bool $ok, string $status, array $extra=[]): array {
    return array_merge([
        'ok'=>$ok,'status'=>$status,'id'=>0,'hash'=>'','job_key'=>'','source_key'=>'',
        'job_id'=>0,'draft_id'=>0,'post_id'=>0,'posts'=>[],
        'message'=>'','error'=>'','code'=>'','quote_check'=>'none','source_item_id'=>0,
    ],$extra);
}

/** Valid section codes from the same registry the pipeline uses. */
function bd_news_intake_sections(): array {
    $sections=get_option('bd_sections',[]);
    if (!is_array($sections) || $sections===[]) {
        if (class_exists('\\EclecticEdition\\BlankDesk\\Sections')) $sections=\EclecticEdition\BlankDesk\Sections::seed();
    }
    return is_array($sections)?array_values(array_map('strval',array_keys($sections))):[];
}

/** Normalise curly quotes and dashes before a quote-in-source comparison. */
function bd_news_intake_match_text(string $text): string {
    $s=bd_news_norm_text($text);
    return str_replace(['“','”','‘','’','—','–'],['"','"',"'","'",'-','-'],$s);
}

/**
 * Validate and clean story JSON data.
 *
 * @return array{ok:bool,story?:array,hash?:string,job_key?:string,source_key?:string,error?:string,code?:string}
 */
function bd_news_intake_validate(mixed $data, array $opts=[]): array {
    $reject=fn(string $code,string $error): array=>['ok'=>false,'code'=>$code,'error'=>$error];
    if (!is_array($data) || $data===[] || array_is_list($data)) return $reject('invalid_json','Story JSON must be an object with named fields.');

    $rawDesk=$data['desk'] ?? null;
    if (!is_scalar($rawDesk) || trim((string)$rawDesk)==='') return $reject('missing_field','Missing required field: desk.');
    $desk=strtolower(trim((string)$rawDesk));
    $cfg=bd_news_desk_config($desk);
    if (!$cfg) return $reject('invalid_desk','Unknown desk: '.$desk.'.');

    $allowedLangs=bd_news_desk_languages($desk);
    $rawLang=$data['language'] ?? null;
    if (!is_scalar($rawLang) || trim((string)$rawLang)==='') return $reject('missing_field','Missing required field: language.');
    $language=strtolower(trim((string)$rawLang));
    if (!in_array($language,$allowedLangs,true)) {
        return $reject('invalid_language','Language '.$language.' is not allowed for desk '.$desk.' (allowed: '.implode(',',$allowedLangs).').');
    }

    $rawSection=$data['section'] ?? null;
    if (!is_scalar($rawSection) || trim((string)$rawSection)==='') return $reject('missing_field','Missing required field: section.');
    $section=strtolower(trim((string)$rawSection));
    $sections=bd_news_intake_sections();
    if ($sections===[] || !in_array($section,$sections,true)) {
        return $reject('invalid_section','Unknown section: '.$section.' (allowed: '.implode(',',$sections).').');
    }

    foreach (['title','lead','body'] as $field) {
        if (!array_key_exists($field,$data)) return $reject('missing_field','Missing required field: '.$field.'.');
        if (!is_string($data[$field])) return $reject('invalid_'.$field,'Field '.$field.' must be text.');
    }
    $title=bd_news_intake_clean_text($data['title'],false);
    $lead=bd_news_intake_clean_text($data['lead'],false);
    $body=bd_news_intake_clean_text($data['body'],true);
    if ($title==='') return $reject('empty_field','Field title is empty after cleaning.');
    if ($lead==='') return $reject('empty_field','Field lead is empty after cleaning.');
    if ($body==='') return $reject('empty_field','Field body is empty after cleaning.');
    if (mb_strlen($title,'UTF-8')>500) $title=mb_substr($title,0,500,'UTF-8');

    $rawUrl=$data['source_url'] ?? $data['sourceUrl'] ?? $data['url'] ?? null;
    if (!is_scalar($rawUrl) || trim((string)$rawUrl)==='') return $reject('missing_field','Missing required field: source_url.');
    $sourceUrl=trim((string)$rawUrl);
    if (!preg_match('#^https?://#i',$sourceUrl) || filter_var($sourceUrl,FILTER_VALIDATE_URL)===false) {
        return $reject('invalid_source_url','Field source_url must be an http or https URL.');
    }
    $cleanUrl=esc_url_raw($sourceUrl,['http','https']);
    $scheme=strtolower((string)wp_parse_url($cleanUrl,PHP_URL_SCHEME));
    $host=(string)wp_parse_url($cleanUrl,PHP_URL_HOST);
    if ($cleanUrl==='' || !in_array($scheme,['http','https'],true) || $host==='') {
        return $reject('invalid_source_url','Field source_url must be an http or https URL.');
    }
    $sourceUrl=$cleanUrl;

    $rawDate=$data['date'] ?? $data['day'] ?? null;
    if (!is_scalar($rawDate) || trim((string)$rawDate)==='') return $reject('missing_field','Missing required field: date.');
    $day=trim((string)$rawDate);
    if (!bd_news_valid_day($day)) return $reject('invalid_date','Field date must be YYYY-MM-DD: '.$day.'.');

    // Quotes stay a list of small objects. No raw HTML is kept in any field.
    $rawQuotes=$data['quotes'] ?? [];
    if (!is_array($rawQuotes) || !array_is_list($rawQuotes)) return $reject('invalid_quotes','Field quotes must be an array of quote objects.');
    if (count($rawQuotes)>50) return $reject('invalid_quotes','Too many quotes (max 50).');
    $quotes=[];
    foreach ($rawQuotes as $i=>$q) {
        if (!is_array($q) || ($q!==[] && array_is_list($q))) {
            return $reject('invalid_quote','Quote '.($i+1).' must be an object with text, speaker, role and source.');
        }
        $qText=bd_news_intake_clean_text($q['text'] ?? '',false);
        $qSpeaker=bd_news_intake_clean_text($q['speaker'] ?? '',false);
        $qRole=bd_news_intake_clean_text($q['role'] ?? '',false);
        $qSource=bd_news_intake_clean_text($q['source'] ?? '',false);
        if ($qText==='') return $reject('invalid_quote','Quote '.($i+1).' is missing quote text.');
        if ($qSpeaker==='') return $reject('invalid_quote','Quote '.($i+1).' is missing a speaker.');
        if (mb_strlen($qText,'UTF-8')>2000) $qText=mb_substr($qText,0,2000,'UTF-8');
        if (mb_strlen($qSpeaker,'UTF-8')>300) $qSpeaker=mb_substr($qSpeaker,0,300,'UTF-8');
        if (mb_strlen($qRole,'UTF-8')>300) $qRole=mb_substr($qRole,0,300,'UTF-8');
        if (mb_strlen($qSource,'UTF-8')>500) $qSource=mb_substr($qSource,0,500,'UTF-8');
        $quotes[]=['text'=>$qText,'speaker'=>$qSpeaker,'role'=>$qRole,'source'=>$qSource];
    }

    $rawTags=$data['tags'] ?? [];
    if (is_string($rawTags)) $rawTags=explode(',',$rawTags);
    if (!is_array($rawTags) || !array_is_list($rawTags)) return $reject('invalid_tags','Field tags must be an array of tag names.');
    $tags=[]; $seenTags=[];
    foreach ($rawTags as $tag) {
        if (!is_scalar($tag)) return $reject('invalid_tags','Each tag must be text.');
        $clean=bd_news_intake_clean_text((string)$tag,false);
        $clean=ltrim(trim($clean),'#');
        $clean=trim($clean);
        if ($clean==='') continue;
        if (mb_strlen($clean,'UTF-8')>80) $clean=mb_substr($clean,0,80,'UTF-8');
        $lower=mb_strtolower($clean,'UTF-8');
        if (isset($seenTags[$lower])) continue;
        $seenTags[$lower]=true;
        $tags[]=$clean;
        if (count($tags)>=50) break;
    }

    // Content hash: accept the supplied hash, or compute a stable hash of the cleaned story.
    $rawHash=$data['content_hash'] ?? $data['contentHash'] ?? $data['hash'] ?? '';
    $providedHash='';
    if ($rawHash!=='' && $rawHash!==null) {
        if (!is_scalar($rawHash)) return $reject('invalid_hash','Field content_hash must be text.');
        $providedHash=trim((string)$rawHash);
        if ($providedHash!=='' && !preg_match('/^[A-Za-z0-9._:-]{1,190}$/',$providedHash)) {
            return $reject('invalid_hash','Field content_hash has invalid characters.');
        }
    }
    if ($providedHash!=='') {
        $hash=preg_match('/^[A-Fa-f0-9]{64}$/',$providedHash)?strtolower($providedHash):hash('sha256','intake-hash|'.$providedHash);
    } else {
        $canonical=[
            'desk'=>$desk,'language'=>$language,'section'=>$section,'title'=>$title,'lead'=>$lead,'body'=>$body,
            'quotes'=>$quotes,'tags'=>$tags,'source_url'=>$sourceUrl,'date'=>$day,
        ];
        $hash=hash('sha256',(string)wp_json_encode($canonical));
    }

    // Optional explicit job key (JSON field or caller option). Either the same hash or the same
    // job key makes a repeat import a no-op.
    $rawJobKey=array_key_exists('job_key',$opts) && $opts['job_key']!=='' && $opts['job_key']!==null
        ? $opts['job_key']
        : ($data['job_key'] ?? $data['jobKey'] ?? '');
    if (!is_scalar($rawJobKey)) return $reject('invalid_job_key','Field job_key must be text.');
    $jobKey=trim((string)$rawJobKey);
    if ($jobKey!=='') {
        if (!preg_match('/^[A-Za-z0-9._:-]{1,190}$/',$jobKey)) {
            return $reject('invalid_job_key','Field job_key may use letters, digits, dot, underscore, colon and dash (max 190).');
        }
    }
    $sourceKey=$jobKey!==''
        ? hash('sha256','intake-job|'.$desk.'|'.$jobKey)
        : hash('sha256','intake-content|'.$desk.'|'.$hash);

    $sourceName=bd_news_intake_clean_text($data['source_name'] ?? '',false);
    if ($sourceName==='') $sourceName=$host;
    if (mb_strlen($sourceName,'UTF-8')>190) $sourceName=mb_substr($sourceName,0,190,'UTF-8');

    return ['ok'=>true,'story'=>[
        'desk'=>$desk,'day'=>$day,'language'=>$language,'section'=>$section,
        'title'=>$title,'lead'=>$lead,'body'=>$body,'quotes'=>$quotes,'tags'=>$tags,
        'source_url'=>$sourceUrl,'source_name'=>$sourceName,'content_hash'=>$hash,'job_key'=>$jobKey,
    ],'hash'=>$hash,'job_key'=>$jobKey,'source_key'=>$sourceKey];
}

/**
 * If a collected source item exists for this desk and URL, every quote must be found in it.
 * A quote that is not found is rejected, never silently published.
 *
 * @return array{ok:bool,checked:bool,source_item_id:int,error?:string,code?:string}
 */
function bd_news_intake_quote_check(string $desk, string $sourceUrl, array $quotes, string $selfKey=''): array {
    if ($quotes===[]) return ['ok'=>true,'checked'=>false,'source_item_id'=>0];
    global $wpdb;
    $t=bd_news_table('items');
    $urlKey=hash('sha256',$sourceUrl);
    $sql="SELECT * FROM $t WHERE desk=%s AND origin<>'intake' AND (source_key=%s OR source_url=%s)";
    $params=[$desk,$urlKey,$sourceUrl];
    if ($selfKey!=='') { $sql.=' AND source_key<>%s'; $params[]=$selfKey; }
    $sql.=' ORDER BY id ASC LIMIT 1';
    $row=$wpdb->get_row($wpdb->prepare($sql,...$params),ARRAY_A);
    if (!$row) return ['ok'=>true,'checked'=>false,'source_item_id'=>0];
    $hay=bd_news_intake_match_text((string)($row['title']??'').' '.(string)($row['summary']??''));
    foreach ($quotes as $q) {
        $needle=bd_news_intake_match_text((string)($q['text']??''));
        if ($needle!=='' && !str_contains($hay,$needle)) {
            return [
                'ok'=>false,'checked'=>true,'source_item_id'=>(int)$row['id'],'code'=>'quote_not_in_source',
                'error'=>'Quote not found in source item #'.(int)$row['id'].' ('.((string)($q['speaker']??'')?:'quote').'): '.(string)($q['text']??''),
            ];
        }
    }
    return ['ok'=>true,'checked'=>true,'source_item_id'=>(int)$row['id']];
}

function bd_news_intake_get(int $id): ?array {
    global $wpdb;
    $row=$wpdb->get_row($wpdb->prepare('SELECT * FROM '.bd_news_intake_table().' WHERE id=%d',$id),ARRAY_A);
    return is_array($row)?$row:null;
}

function bd_news_intake_get_by_source(string $desk, string $sourceKey): ?array {
    if ($desk==='' || $sourceKey==='') return null;
    global $wpdb;
    $row=$wpdb->get_row($wpdb->prepare(
        'SELECT * FROM '.bd_news_intake_table().' WHERE desk=%s AND source_key=%s ORDER BY id DESC LIMIT 1',
        $desk,$sourceKey
    ),ARRAY_A);
    return is_array($row)?$row:null;
}

function bd_news_intake_find(string $desk, string $hash, string $jobKey=''): ?array {
    global $wpdb;
    $t=bd_news_intake_table();
    if ($jobKey!=='') {
        $row=$wpdb->get_row($wpdb->prepare(
            "SELECT * FROM $t WHERE desk=%s AND (content_hash=%s OR job_key=%s) ORDER BY id ASC LIMIT 1",
            $desk,$hash,$jobKey
        ),ARRAY_A);
    } else {
        $row=$wpdb->get_row($wpdb->prepare("SELECT * FROM $t WHERE desk=%s AND content_hash=%s ORDER BY id ASC LIMIT 1",$desk,$hash),ARRAY_A);
    }
    return is_array($row)?$row:null;
}

function bd_news_intake_posts(string $desk, string $sourceKey): array {
    global $wpdb;
    $d=bd_news_table('drafts');
    return array_values(array_map('intval',(array)$wpdb->get_col($wpdb->prepare(
        "SELECT wp_post_id FROM $d WHERE desk=%s AND source_key=%s AND wp_post_id>0 ORDER BY language ASC",
        $desk,$sourceKey
    ))));
}

function bd_news_intake_public_row(array $row): array {
    unset($row['raw_json']);
    return $row;
}

function bd_news_intake_already_result(array $row): array {
    $desk=(string)($row['desk']??'');
    $key=(string)($row['source_key']??'');
    $posts=bd_news_intake_posts($desk,$key);
    $postId=(int)($row['post_id']??0);
    if ($postId===0 && $posts!==[]) $postId=(int)$posts[0];
    return bd_news_intake_result(true,'already_imported',[
        'id'=>(int)($row['id']??0),'hash'=>(string)($row['content_hash']??''),
        'job_key'=>(string)($row['job_key']??''),'source_key'=>$key,
        'job_id'=>(int)($row['job_id']??0),'draft_id'=>(int)($row['draft_id']??0),
        'post_id'=>$postId,'posts'=>$posts,'intake_status'=>(string)($row['status']??''),
        'intake'=>bd_news_intake_public_row($row),
        'message'=>'Already imported; no new job, draft or post was created.',
    ]);
}

/** Find the intake row that belongs to a rewrite or publish job. */
function bd_news_intake_for_job(array $job): ?array {
    $payload=is_array($job['payload']??null)?$job['payload']:[];
    $id=(int)($payload['intake_id']??0);
    if ($id>0) {
        $row=bd_news_intake_get($id);
        if ($row) return $row;
    }
    $desk=(string)($job['desk']??''); $key=(string)($job['source_key']??'');
    if ($desk!=='' && $key!=='') return bd_news_intake_get_by_source($desk,$key);
    return null;
}

/**
 * Shared importer for CLI, REST and the Blank Desk upload form.
 *
 * Accepts a raw JSON string or a decoded array. Stores raw JSON + hash, enqueues rewrite then
 * publish in the normal queue, and by default drains those jobs for this story immediately.
 * Pass ['process'=>false] to leave the job queued for a separate worker.
 */
function bd_news_intake_import(string|array $input, array $opts=[]): array {
    bd_news_install();
    $raw=''; $rawOriginal='';
    if (is_string($input)) {
        $rawOriginal=$input;
        $raw=trim($input);
        if ($raw==='') return bd_news_intake_result(false,'rejected',['error'=>'JSON input is empty.','code'=>'invalid_json']);
        $data=json_decode($raw,true);
        if (!is_array($data)) {
            return bd_news_intake_result(false,'rejected',['error'=>'JSON is not valid: '.json_last_error_msg().'.','code'=>'invalid_json']);
        }
    } elseif (is_array($input)) {
        $data=$input;
        $rawOriginal=$raw=(string)wp_json_encode($data);
    } else {
        return bd_news_intake_result(false,'rejected',['error'=>'Story JSON must be a string or an object.','code'=>'invalid_json']);
    }

    $v=bd_news_intake_validate($data,$opts);
    if (empty($v['ok'])) {
        return bd_news_intake_result(false,'rejected',['error'=>(string)($v['error']??'Invalid story JSON.'),'code'=>(string)($v['code']??'invalid')]);
    }
    $story=$v['story']; $hash=(string)$v['hash']; $jobKey=(string)$v['job_key']; $sourceKey=(string)$v['source_key'];
    $desk=(string)$story['desk'];

    $existing=bd_news_intake_find($desk,$hash,$jobKey);
    if ($existing) return bd_news_intake_already_result($existing);

    $qc=bd_news_intake_quote_check($desk,(string)$story['source_url'],(array)$story['quotes']);
    if (empty($qc['ok'])) {
        return bd_news_intake_result(false,'rejected',[
            'error'=>(string)($qc['error']??'Quote not found in source item.'),
            'code'=>(string)($qc['code']??'quote_not_in_source'),
            'quote_check'=>'failed','source_item_id'=>(int)($qc['source_item_id']??0),
        ]);
    }
    $quoteCheck=(string)($qc['checked']??false)?'passed':'none';
    $sourceItemId=(int)($qc['source_item_id']??0);

    global $wpdb;
    $ti=bd_news_intake_table();
    $now=current_time('mysql',true);
    $inserted=$wpdb->insert($ti,[
        'desk'=>$desk,'day'=>$story['day'],'language'=>$story['language'],'section'=>$story['section'],
        'content_hash'=>$hash,'job_key'=>$jobKey!==''?$jobKey:null,'source_url'=>$story['source_url'],
        'source_key'=>$sourceKey,'title'=>$story['title'],'lead'=>$story['lead'],'body'=>$story['body'],'raw_json'=>$rawOriginal,
        'quotes_json'=>(string)wp_json_encode($story['quotes']),'tags_json'=>(string)wp_json_encode($story['tags']),
        'status'=>'imported','quote_check'=>$quoteCheck,'source_item_id'=>$sourceItemId,
        'created_at'=>$now,'updated_at'=>$now,
    ]);
    if ($inserted===false) {
        $race=bd_news_intake_find($desk,$hash,$jobKey);
        if ($race) return bd_news_intake_already_result($race);
        return bd_news_intake_result(false,'error',['error'=>'Could not store the intake row: '.$wpdb->last_error,'code'=>'db_error','hash'=>$hash,'job_key'=>$jobKey]);
    }
    $id=(int)$wpdb->insert_id;

    // Store one pipeline item keyed by the intake identity so the normal rewrite/publish stages
    // find it. The original source URL stays on the item for bd_sources and review display.
    $items=bd_news_table('items');
    $itemHash=hash('sha256','intake|'.$hash);
    $publishedAt=$story['day'].' 00:00:00';
    $itemSql=function(string $ch) use ($wpdb,$items,$desk,$story,$sourceKey,$itemHash,$publishedAt): string {
        return $wpdb->prepare(
            "INSERT IGNORE INTO $items (desk,day,source_key,source_url,title,summary,content_hash,source_name,section,origin,origin_desk,origin_post_id,published_at,status,fetched_at,created_at,updated_at)
             VALUES (%s,%s,%s,%s,%s,%s,%s,%s,%s,'intake','',0,%s,'imported',NOW(),NOW(),NOW())",
            $desk,$story['day'],$sourceKey,$story['source_url'],$story['title'],$story['lead'],$ch,$story['source_name'],$story['section'],$publishedAt
        );
    };
    $wpdb->query($itemSql($itemHash));
    $item=bd_news_get_item($desk,$sourceKey);
    if (!$item) {
        // Extremely rare item-hash collision with a collected item: retry with a key-salted hash.
        $wpdb->query($itemSql(hash('sha256','intake|'.$hash.'|'.$sourceKey)));
        $item=bd_news_get_item($desk,$sourceKey);
    }
    if (!$item) {
        $wpdb->update($ti,['status'=>'failed','error'=>'Could not store the intake item: '.$wpdb->last_error,'updated_at'=>current_time('mysql',true)],['id'=>$id]);
        return bd_news_intake_result(false,'error',['id'=>$id,'hash'=>$hash,'job_key'=>$jobKey,'source_key'=>$sourceKey,'error'=>'Could not store the intake item.','code'=>'db_error']);
    }

    $maxAttempts=max(1,(int)($opts['max_attempts'] ?? 3));
    $job=bd_news_enqueue($desk,(string)$story['day'],'rewrite',(string)$story['source_url'],[
        'intake'=>1,'intake_id'=>$id,'language'=>$story['language'],'source'=>'json',
    ],$maxAttempts,0,$sourceKey);
    $wpdb->update($ti,[
        'job_id'=>(int)$job['id'],'source_key'=>$sourceKey,'status'=>'queued','updated_at'=>current_time('mysql',true),
    ],['id'=>$id]);

    $result=bd_news_intake_result(true,'imported',[
        'id'=>$id,'hash'=>$hash,'job_key'=>$jobKey,'source_key'=>$sourceKey,'job_id'=>(int)$job['id'],
        'quote_check'=>$quoteCheck,'source_item_id'=>$sourceItemId,'message'=>'Story imported and queued.',
    ]);

    $process=array_key_exists('process',$opts)?(bool)$opts['process']:true;
    if (!$process) {
        $result['status']='queued';
        return $result;
    }

    bd_news_intake_drain($id,$desk,(string)$story['day'],$sourceKey,$opts);
    $row=bd_news_intake_get($id);
    if ($row) {
        $result['job_id']=(int)($row['job_id']??$result['job_id']);
        $result['draft_id']=(int)($row['draft_id']??0);
        $result['post_id']=(int)($row['post_id']??0);
        $result['posts']=bd_news_intake_posts($desk,$sourceKey);
        if ($result['post_id']===0 && $result['posts']!==[]) $result['post_id']=(int)$result['posts'][0];
        if ((string)($row['status']??'')==='failed') {
            $result['ok']=false; $result['status']='failed';
            $result['error']=(string)($row['error']??'Intake job failed.');
            $result['code']='job_failed';
            $result['message']='Story stored but the queue job failed; see the review list.';
        } elseif ($result['post_id']>0) {
            $result['status']='imported';
            $result['message']='Story imported and published.';
        } else {
            $result['status']='queued';
            $result['message']='Story imported and queued.';
        }
    }
    return $result;
}

/**
 * Process only the queue jobs for one intake story (rewrite then publish).
 * Retries use the normal queue; a terminal failure lands in bd_news_reviews.
 */
function bd_news_intake_drain(int $id, string $desk, string $day, string $sourceKey, array $opts=[]): array {
    $backoff=max(0,(int)($opts['backoff'] ?? 0));
    $worker='intake-'.getmypid().'-'.bin2hex(random_bytes(4));
    $processed=0; $failed=0; $guard=0;
    while ($guard++<20) {
        $job=bd_news_claim('any',$desk,$day,120,$worker,$sourceKey);
        if (!$job) break;
        try {
            $res=bd_news_process_job($job,$opts+['worker_id'=>$worker]);
            if (!empty($res['requeue'])) {
                bd_news_requeue_job($job,(int)($res['delay']??250));
            } else {
                bd_news_complete_job($job,$res);
                $processed++;
            }
        } catch (Throwable $e) {
            $fail=bd_news_fail_job($job,$e->getMessage(),$backoff);
            if (!empty($fail['terminal'])) {
                $failed++;
                global $wpdb;
                $wpdb->update(bd_news_intake_table(),[
                    'status'=>'failed','error'=>mb_substr($e->getMessage(),0,4000),'updated_at'=>current_time('mysql',true),
                ],['id'=>$id]);
            }
        }
    }
    return ['worker'=>$worker,'processed'=>$processed,'failed'=>$failed];
}

/** REST endpoint: POST /wp-json/blank-desk/v1/newsdesk/intake with a story JSON body. */
add_action('rest_api_init',function(): void {
    register_rest_route('blank-desk/v1','/newsdesk/intake',[
        'methods'=>'POST',
        'permission_callback'=>fn(): bool => current_user_can('edit_posts'),
        'callback'=>'bd_news_intake_rest',
    ]);
});

function bd_news_intake_rest(WP_REST_Request $req): WP_REST_Response {
    $raw=trim((string)$req->get_body());
    $input=$raw!==''?$raw:null;
    $jobKey=(string)($req->get_param('job_key') ?? '');
    if ($input===null) {
        $params=$req->get_params();
        if (isset($params['story']) && is_array($params['story'])) {
            $input=$params['story'];
            if ($jobKey==='' && isset($params['job_key']) && is_scalar($params['job_key'])) $jobKey=(string)$params['job_key'];
        } elseif (isset($params['story_json']) && is_string($params['story_json'])) {
            $input=$params['story_json'];
        } elseif ($params!==[]) {
            $input=$params;
        } else {
            $input='';
        }
    } else {
        $decoded=json_decode($raw,true);
        if (is_array($decoded) && isset($decoded['story']) && is_array($decoded['story'])) {
            $input=$decoded['story'];
            if ($jobKey==='' && isset($decoded['job_key']) && is_scalar($decoded['job_key'])) $jobKey=(string)$decoded['job_key'];
        }
    }
    if ($jobKey==='' && is_array($input) && isset($input['job_key']) && is_scalar($input['job_key'])) {
        $jobKey=(string)$input['job_key'];
    }
    $r=bd_news_intake_import($input,['source'=>'rest','job_key'=>$jobKey]);
    $status=(string)($r['status']??'');
    if (!empty($r['ok'])) $http=200;
    elseif ($status==='rejected') $http=400;
    else $http=500;
    return new WP_REST_Response($r,$http);
}

/** Small escaped quote renderer for callers that only hold the structured quote list. */
function bd_news_render_quotes(array $quotes): string {
    $html='';
    foreach ($quotes as $q) {
        if (!is_array($q)) continue;
        $text=trim((string)($q['text']??''));
        if ($text==='') continue;
        $speaker=trim((string)($q['speaker']??''));
        $role=trim((string)($q['role']??''));
        $attr=$speaker!==''?($speaker.($role!==''?', '.$role:'')):$role;
        $html.='<blockquote><p>'.esc_html($text).'</p>'.($attr!==''?'<cite>'.esc_html($attr).'</cite>':'').'</blockquote>';
    }
    return $html;
}
