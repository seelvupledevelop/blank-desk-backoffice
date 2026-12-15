<?php
/**
 * Live checks for JSON story intake (blank-desk-newsdesk).
 * Covers shared importer, CLI, REST, Blank Desk upload form, queue jobs, publish meta,
 * quote safety, duplicate idempotency, validation errors and terminal review failures.
 *
 * Run inside the stack:
 *   wp eval-file wp-content/plugins/blank-desk-newsdesk/tests/live-intake.php
 */
defined('ABSPATH')||exit;
$GLOBALS['ii_ok']=0; $GLOBALS['ii_fail']=0;
function icheck(string $name,bool $pass,string $extra=''): void {
    if ($pass) { $GLOBALS['ii_ok']++; echo "PASS $name\n"; }
    else { $GLOBALS['ii_fail']++; echo "FAIL $name ".($extra!==''?'('.$extra.')':'')."\n"; }
}
global $wpdb;
bd_news_install();

$days=['2025-02-03','2025-02-04','2025-02-05','2025-02-06','2025-02-07','2025-02-08','2025-02-09','2025-02-10','2025-02-11','2025-02-12'];
$cleanup=function() use ($days): void {
    foreach ($days as $d) bd_news_purge('rome',$d);
    global $wpdb;
    $wpdb->query("DELETE FROM ".bd_news_table('locks')." WHERE desk='rome'");
    $tmp=glob(sys_get_temp_dir().'/bd-intake-test-*.json')?:[];
    foreach ($tmp as $f) @unlink($f);
};
$cleanup();

function intake_fixture(array $over=[]): array {
    static $n=0; $n++;
    $story=[
        'desk'=>'rome','language'=>'it','section'=>'economy',
        'title'=>'Rome budget intake '.$n,
        'lead'=>'Lead line for intake '.$n.'.',
        'body'=>"First paragraph for intake {$n}.\n\nSecond paragraph for intake {$n}.",
        'quotes'=>[[
            'text'=>'We opened the new lane today.','speaker'=>'Anna Rossi','role'=>'Mayor',
            'source'=>'https://fixture.local/quote/'.$n,
        ]],
        'tags'=>['Rome','Budget','#Transport'],
        'source_url'=>'https://fixture.local/intake/'.$n.'.html',
        'date'=>'2025-02-03',
    ];
    $story['content_hash']=hash('sha256',(string)wp_json_encode($story));
    return array_merge($story,$over);
}
function intake_day_counts(string $day): array {
    global $wpdb;
    $desk='rome';
    $intake=(int)$wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM '.bd_news_intake_table().' WHERE desk=%s AND day=%s',$desk,$day));
    $jobs=(int)$wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM '.bd_news_table('jobs').' WHERE desk=%s AND day=%s',$desk,$day));
    $drafts=(int)$wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM '.bd_news_table('drafts').' WHERE desk=%s AND day=%s',$desk,$day));
    $posts=(int)$wpdb->get_var($wpdb->prepare(
        "SELECT COUNT(*) FROM {$wpdb->postmeta} m JOIN {$wpdb->posts} p ON p.ID=m.post_id WHERE m.meta_key='bd_news_day' AND m.meta_value=%s AND p.post_type='bd_story' AND p.post_status='publish'",
        $day
    ));
    return ['intake'=>$intake,'jobs'=>$jobs,'drafts'=>$drafts,'posts'=>$posts];
}
function intake_post_meta_count(string $day): int { return intake_day_counts($day)['posts']; }

// 1. Schema: new intake table and draft quote/tag columns.
icheck('schema-intake-table',(bool)$wpdb->get_var("SHOW TABLES LIKE '".bd_news_intake_table()."'"));
$draftCols=array_map(fn($r)=>$r->Field,(array)$wpdb->get_results('SHOW COLUMNS FROM '.bd_news_table('drafts')));
icheck('schema-drafts-quotes-tags',in_array('quotes_json',$draftCols,true)&&in_array('tags_json',$draftCols,true),implode(',',$draftCols));
$intakeCols=array_map(fn($r)=>$r->Field,(array)$wpdb->get_results('SHOW COLUMNS FROM '.bd_news_intake_table()));
$needCols=['desk','day','language','section','content_hash','job_key','source_url','raw_json','quotes_json','tags_json','status','job_id','draft_id','post_id'];
icheck('schema-intake-columns',array_diff($needCols,$intakeCols)===[] ,'missing: '.implode(',',array_diff($needCols,$intakeCols)));
icheck('db-version-2',(string)get_option('bd_news_db_version')==='2',(string)get_option('bd_news_db_version'));

// 2. Valid import through the shared importer: job, draft, post, meta, raw JSON and hash.
$s1=intake_fixture(['date'=>'2025-02-03']);
$raw1=(string)wp_json_encode($s1);
$r1=bd_news_intake_import($raw1);
icheck('import-valid-ok',$r1['ok']===true&&$r1['status']==='imported'&&$r1['id']>0&&$r1['job_id']>0&&$r1['draft_id']>0&&$r1['post_id']>0,
    wp_json_encode(['status'=>$r1['status'],'error'=>$r1['error']??'','id'=>$r1['id']??0,'post_id'=>$r1['post_id']??0]));
icheck('import-valid-hash',$r1['hash']===$s1['content_hash']&&(int)$r1['post_id']>0,'hash='.$r1['hash']);
$intake1=bd_news_intake_get((int)$r1['id']);
icheck('import-stores-raw-and-hash',$intake1&&(string)$intake1['raw_json']===$raw1&&(string)$intake1['content_hash']===$s1['content_hash']&&(string)$intake1['status']==='published',
    wp_json_encode(['status'=>$intake1['status']??null,'raw_eq'=>((string)($intake1['raw_json']??''))===$raw1]));
$key1=(string)($intake1['source_key']??'');
$jobs1=$wpdb->get_results($wpdb->prepare('SELECT stage,state,attempts FROM '.bd_news_table('jobs').' WHERE desk=%s AND day=%s AND source_key=%s ORDER BY stage',$s1['desk'],$s1['date'],$key1),ARRAY_A);
$jobMap=[]; foreach($jobs1 as $j) $jobMap[$j['stage']]=$j;
icheck('import-enqueues-rewrite-publish-done',isset($jobMap['rewrite'],$jobMap['publish'])&&$jobMap['rewrite']['state']==='done'&&$jobMap['publish']['state']==='done',
    wp_json_encode($jobs1));
$draft1=$wpdb->get_row($wpdb->prepare('SELECT * FROM '.bd_news_table('drafts').' WHERE desk=%s AND source_key=%s',$s1['desk'],$key1),ARRAY_A);
$draftQuotes=$draft1?json_decode((string)$draft1['quotes_json'],true):null;
$draftTags=$draft1?json_decode((string)$draft1['tags_json'],true):null;
icheck('import-draft-provider-language',$draft1&&$draft1['provider']==='intake-json'&&$draft1['language']==='it'&&$draft1['section']==='economy'&&(int)$draft1['wp_post_id']===(int)$r1['post_id'],
    wp_json_encode($draft1));
icheck('import-draft-quotes-structured',is_array($draftQuotes)&&count($draftQuotes)===1&&$draftQuotes[0]['speaker']==='Anna Rossi'&&$draftQuotes[0]['text']==='We opened the new lane today.'&&$draftTags===['Rome','Budget','Transport'],
    wp_json_encode(['quotes'=>$draftQuotes,'tags'=>$draftTags]));
$pid1=(int)$r1['post_id'];
$post1=get_post($pid1);
icheck('import-post-published-bd-story',$post1&&$post1->post_type==='bd_story'&&$post1->post_status==='publish'&&(string)$post1->post_title===$s1['title'],$post1?$post1->post_status.' '.$post1->post_type:'no post');
$metaGroup=(string)get_post_meta($pid1,'bd_story_group',true);
icheck('import-post-meta-pipeline-shape',
    get_post_meta($pid1,'bd_edition',true)==='rome'
    &&get_post_meta($pid1,'bd_language',true)==='it'
    &&get_post_meta($pid1,'bd_primary_section',true)==='economy'
    &&$metaGroup==='news-rome-'.substr($key1,0,12)
    &&get_post_meta($pid1,'bd_news_day',true)==='2025-02-03'
    &&get_post_meta($pid1,'bd_news_source_key',true)===$key1
    &&get_post_meta($pid1,'bd_lead',true)===$s1['lead'],
    wp_json_encode(['group'=>$metaGroup,'meta'=>get_post_meta($pid1)]));
$blocks1=get_post_meta($pid1,'bd_blocks',true);
$quoteBlock=null;
foreach((array)$blocks1 as $b) if(is_array($b)&&($b['type']??'')==='quote') $quoteBlock=$b;
icheck('import-post-blocks-have-quote',$quoteBlock&&$quoteBlock['text']==='We opened the new lane today.'&&$quoteBlock['speaker']==='Anna Rossi'&&$quoteBlock['role']==='Mayor',
    wp_json_encode($blocks1));
$storedQuotes=get_post_meta($pid1,'bd_news_quotes',true);
$storedTags=get_post_meta($pid1,'bd_news_tags',true);
icheck('import-post-quotes-tags-meta',$storedQuotes===$draftQuotes&&$storedTags===['Rome','Budget','Transport'],wp_json_encode([$storedQuotes,$storedTags]));
$sources1=get_post_meta($pid1,'bd_sources',true);
icheck('import-post-source-url',is_array($sources1)&&($sources1[0]['url']??'')===$s1['source_url'],wp_json_encode($sources1));
$url1=bd_story_url($pid1); $path1=(string)wp_parse_url($url1,PHP_URL_PATH);
$res1=bd_routes()->resolve($path1);
icheck('import-post-route-resolves',str_starts_with($path1,'/Rome/Italian/Economy/')&&($res1['type']??'')==='article'&&($res1['edition']??'')==='rome'&&($res1['language']??'')==='it'&&($res1['section']??'')==='economy',
    $url1.' '.wp_json_encode($res1));
$dayLog1=bd_news_day_get('rome','2025-02-03');
icheck('import-day-counts-updated',$dayLog1&&(int)$dayLog1['published_stories']===1&&(int)$dayLog1['published_versions']===1,wp_json_encode($dayLog1));

// 3. Duplicate import by content hash is a clear no-op: no duplicate job, draft or post.
$beforeDup=intake_day_counts('2025-02-03');
$r1b=bd_news_intake_import($raw1);
$afterDup=intake_day_counts('2025-02-03');
icheck('duplicate-hash-already-imported',$r1b['ok']===true&&$r1b['status']==='already_imported'&&(int)$r1b['id']===(int)$r1['id']&&(int)$r1b['post_id']===$pid1&&str_contains(strtolower($r1b['message']),'already'),
    wp_json_encode(['status'=>$r1b['status'],'msg'=>$r1b['message'],'post'=>$r1b['post_id']??0]));
icheck('duplicate-hash-no-new-rows',$beforeDup===$afterDup&&$afterDup===['intake'=>1,'jobs'=>2,'drafts'=>1,'posts'=>1],
    wp_json_encode(['before'=>$beforeDup,'after'=>$afterDup]));

// Explicit unique job key also blocks a repeat even with different content/hash.
$s2=intake_fixture(['date'=>'2025-02-04','job_key'=>'intake-job-abc-1']);
$r2=bd_news_intake_import((string)wp_json_encode($s2));
$beforeKey=intake_day_counts('2025-02-04');
$s2b=$s2; $s2b['title'].=' changed'; $s2b['content_hash']=hash('sha256','different-content-for-same-job-key');
$r2b=bd_news_intake_import((string)wp_json_encode($s2b));
$afterKey=intake_day_counts('2025-02-04');
icheck('duplicate-job-key-already-imported',$r2['ok']===true&&$r2b['ok']===true&&$r2b['status']==='already_imported'&&(int)$r2b['post_id']===(int)$r2['post_id']&&$beforeKey===$afterKey&&$afterKey===['intake'=>1,'jobs'=>2,'drafts'=>1,'posts'=>1],
    wp_json_encode(['first'=>$r2['status']??'','second'=>$r2b['status']??'','counts'=>$afterKey]));

// 4. Invalid or missing fields are rejected and create no intake/job rows.
$invalid=[];
$b=intake_fixture(['date'=>'2025-02-05']); unset($b['title']); $invalid['missing-title']=$b;
$b=intake_fixture(['date'=>'2025-02-05']); unset($b['lead']); $invalid['missing-lead']=$b;
$b=intake_fixture(['date'=>'2025-02-05']); unset($b['body']); $invalid['missing-body']=$b;
$b=intake_fixture(['date'=>'2025-02-05']); unset($b['desk']); $invalid['missing-desk']=$b;
$b=intake_fixture(['date'=>'2025-02-05']); unset($b['language']); $invalid['missing-language']=$b;
$b=intake_fixture(['date'=>'2025-02-05']); unset($b['section']); $invalid['missing-section']=$b;
$b=intake_fixture(['date'=>'2025-02-05']); unset($b['source_url']); $invalid['missing-source-url']=$b;
$b=intake_fixture(['date'=>'2025-02-05']); unset($b['date']); $invalid['missing-date']=$b;
$invalid['unknown-desk']=intake_fixture(['date'=>'2025-02-05','desk'=>'atlantis']);
$invalid['bad-language']=intake_fixture(['date'=>'2025-02-05','language'=>'zz']);
$invalid['bad-section']=intake_fixture(['date'=>'2025-02-05','section'=>'sport']);
$invalid['bad-date']=intake_fixture(['date'=>'2025-13-40']);
$invalid['bad-url']=intake_fixture(['date'=>'2025-02-05','source_url'=>'not a url']);
$invalid['quotes-scalar']=intake_fixture(['date'=>'2025-02-05','quotes'=>'one quote']);
$invalid['quote-no-speaker']=intake_fixture(['date'=>'2025-02-05','quotes'=>[['text'=>'A quote','speaker'=>'','role'=>'','source'=>'']]]);
$invalid['quote-no-text']=intake_fixture(['date'=>'2025-02-05','quotes'=>[['text'=>'','speaker'=>'Someone','role'=>'','source'=>'']]]);
$invalid['tags-object']=intake_fixture(['date'=>'2025-02-05','tags'=>['a'=>['b']]]);
$invalid['bad-job-key']=intake_fixture(['date'=>'2025-02-05','job_key'=>'has spaces']);
$beforeInvalid=intake_day_counts('2025-02-05');
$invalidOk=true; $invalidBad='';
foreach ($invalid as $name=>$story) {
    $r=bd_news_intake_import((string)wp_json_encode($story));
    if (!($r['ok']===false&&$r['status']==='rejected'&&$r['error']!=='')) { $invalidOk=false; $invalidBad=$name.' '.wp_json_encode($r); break; }
}
$rJson=bd_news_intake_import('{not valid json');
if (!($rJson['ok']===false&&$rJson['status']==='rejected'&&$rJson['code']==='invalid_json')) { $invalidOk=false; $invalidBad='bad-json '.wp_json_encode($rJson); }
$rEmpty=bd_news_intake_import('');
if (!($rEmpty['ok']===false&&$rEmpty['status']==='rejected')) { $invalidOk=false; $invalidBad='empty '.wp_json_encode($rEmpty); }
$afterInvalid=intake_day_counts('2025-02-05');
icheck('invalid-json-and-fields-rejected',$invalidOk&&$beforeInvalid===$afterInvalid&&$afterInvalid['intake']===0&&$afterInvalid['jobs']===0,$invalidBad.' '.wp_json_encode($afterInvalid));

// 5. Quote check against an existing source item: matching quote passes, wrong quote is rejected.
$srcOkUrl='https://fixture.local/intake-source-ok.html';
bd_news_store_item('rome','2025-02-06',[
    'url'=>$srcOkUrl,'title'=>'Source item with quote',
    'summary'=>'The mayor said: We opened the new lane today. More details follow.',
    'source_name'=>'Source Wire','section'=>'economy','published_at'=>'2025-02-06 08:00:00',
]);
$sQuoteOk=intake_fixture(['date'=>'2025-02-06','source_url'=>$srcOkUrl,'source_name'=>'Source Wire','quotes'=>[
    ['text'=>'We opened the new lane today.','speaker'=>'Anna Rossi','role'=>'Mayor','source'=>$srcOkUrl],
]]);
$rQuoteOk=bd_news_intake_import((string)wp_json_encode($sQuoteOk));
icheck('quote-in-source-item-passes',$rQuoteOk['ok']===true&&$rQuoteOk['status']==='imported'&&$rQuoteOk['quote_check']==='passed'&&$rQuoteOk['source_item_id']>0&&(int)$rQuoteOk['post_id']>0,
    wp_json_encode(['ok'=>$rQuoteOk['ok'],'status'=>$rQuoteOk['status'],'error'=>$rQuoteOk['error']??'','qc'=>$rQuoteOk['quote_check']??'']));

$srcBadUrl='https://fixture.local/intake-source-bad.html';
bd_news_store_item('rome','2025-02-06',[
    'url'=>$srcBadUrl,'title'=>'Source item without that quote',
    'summary'=>'Only this sentence is in the source item.',
    'source_name'=>'Source Wire','section'=>'economy','published_at'=>'2025-02-06 09:00:00',
]);
$sQuoteBad=intake_fixture(['date'=>'2025-02-06','source_url'=>$srcBadUrl,'quotes'=>[
    ['text'=>'This sentence is not in the source.','speaker'=>'Anna Rossi','role'=>'Mayor','source'=>$srcBadUrl],
]]);
$beforeQuoteBad=intake_day_counts('2025-02-06');
$rQuoteBad=bd_news_intake_import((string)wp_json_encode($sQuoteBad));
$afterQuoteBad=intake_day_counts('2025-02-06');
icheck('quote-not-in-source-rejected',$rQuoteBad['ok']===false&&$rQuoteBad['status']==='rejected'&&$rQuoteBad['code']==='quote_not_in_source'&&str_contains(strtolower($rQuoteBad['error']),'quote not found')&&$rQuoteBad['source_item_id']>0,
    wp_json_encode($rQuoteBad));
icheck('quote-not-in-source-no-rows',$beforeQuoteBad===$afterQuoteBad,wp_json_encode(['before'=>$beforeQuoteBad,'after'=>$afterQuoteBad]));

// 6. Unsafe HTML is cleaned on save and escaped on output; quotes stay structured.
$sUnsafe=intake_fixture([
    'date'=>'2025-02-07',
    'title'=>'Unsafe <script>alert(1)</script> title',
    'lead'=>'Lead <b>bold</b> & <script>bad()</script> safe',
    'body'=>"Body <script>alert(2)</script> text.\n\nSecond <a href=\"x\">link</a> & more.",
    'quotes'=>[[
        'text'=>'Quote <script>alert(3)</script> 5 < 7 & "ok"',
        'speaker'=>'Speaker <i>Name</i>','role'=>'Role <script>x</script>',
        'source'=>'https://example.test/quote <script>y</script>',
    ]],
    'tags'=>['Tag <script>z</script>','#Clean'],
]);
$rawUnsafe=(string)wp_json_encode($sUnsafe);
$rUnsafe=bd_news_intake_import($rawUnsafe);
$intakeUnsafe=$rUnsafe['id']>0?bd_news_intake_get((int)$rUnsafe['id']):null;
$draftUnsafe=$rUnsafe['post_id']>0?$wpdb->get_row($wpdb->prepare('SELECT * FROM '.bd_news_table('drafts').' WHERE wp_post_id=%d',(int)$rUnsafe['post_id']),ARRAY_A):null;
$quotesUnsafe=$draftUnsafe?json_decode((string)$draftUnsafe['quotes_json'],true):[];
$tagsUnsafe=$draftUnsafe?json_decode((string)$draftUnsafe['tags_json'],true):[];
icheck('unsafe-import-ok-clean-save',$rUnsafe['ok']===true&&$rUnsafe['status']==='imported'&&$intakeUnsafe
    &&!str_contains((string)$intakeUnsafe['title'],'<script')
    &&$draftUnsafe&&!str_contains((string)$draftUnsafe['title'],'<script')&&!str_contains((string)$draftUnsafe['lead'],'<script')&&!str_contains((string)$draftUnsafe['body'],'<script')
    &&is_array($quotesUnsafe)&&count($quotesUnsafe)===1&&!str_contains((string)$quotesUnsafe[0]['text'],'<script')&&!str_contains((string)$quotesUnsafe[0]['speaker'],'<i>')&&!str_contains((string)$quotesUnsafe[0]['role'],'<script')
    &&$tagsUnsafe===['Tag','Clean'],
    wp_json_encode(['ok'=>$rUnsafe['ok'],'status'=>$rUnsafe['status'],'error'=>$rUnsafe['error']??'','quotes'=>$quotesUnsafe,'tags'=>$tagsUnsafe,'draft'=>$draftUnsafe?['title'=>$draftUnsafe['title'],'lead'=>$draftUnsafe['lead'],'body'=>$draftUnsafe['body']]:null]));
icheck('unsafe-raw-json-kept-for-audit',$intakeUnsafe&&(string)$intakeUnsafe['raw_json']===$rawUnsafe);
$blocksUnsafe=(int)$rUnsafe['post_id']>0?get_post_meta((int)$rUnsafe['post_id'],'bd_blocks',true):[];
$htmlUnsafe=bd_render_blocks(is_array($blocksUnsafe)?$blocksUnsafe:[]);
$quoteHtmlUnsafe=bd_news_render_quotes(is_array(get_post_meta((int)$rUnsafe['post_id'],'bd_news_quotes',true))?get_post_meta((int)$rUnsafe['post_id'],'bd_news_quotes',true):[]);
icheck('unsafe-output-escaped',!str_contains($htmlUnsafe,'<script')&&!str_contains($htmlUnsafe,'<b>')&&!str_contains($htmlUnsafe,'<i>')&&!str_contains($htmlUnsafe,'<a ')&&str_contains($htmlUnsafe,'&lt; 7')&&str_contains($htmlUnsafe,'&amp;')&&str_contains($htmlUnsafe,'&quot;ok&quot;')&&!str_contains($quoteHtmlUnsafe,'<script')&&str_contains($quoteHtmlUnsafe,'&lt; 7'),
    'html='.$htmlUnsafe.' quoteHtml='.$quoteHtmlUnsafe);

// 7. Queue-only import (process=false) leaves jobs pending; normal worker publishes.
$sQ=intake_fixture(['date'=>'2025-02-12']);
$rQ=bd_news_intake_import((string)wp_json_encode($sQ),['process'=>false]);
icheck('queue-only-import-leaves-job-pending',$rQ['ok']===true&&$rQ['status']==='queued'&&$rQ['post_id']===0&&$rQ['job_id']>0,
    wp_json_encode(['status'=>$rQ['status'],'job'=>$rQ['job_id']??0,'post'=>$rQ['post_id']??0]));
$wQ=bd_news_worker_loop(['desk'=>'rome','day'=>'2025-02-12','backoff'=>0,'idle-timeout'=>20,'idle-ms'=>25]);
$rowQ=bd_news_intake_get((int)$rQ['id']);
icheck('queue-worker-publishes-intake',$wQ['completed']>=2&&$rowQ&&(string)$rowQ['status']==='published'&&(int)$rowQ['post_id']>0&&get_post_status((int)$rowQ['post_id'])==='publish',
    wp_json_encode(['worker'=>$wQ,'intake'=>$rowQ?['status'=>$rowQ['status'],'post'=>$rowQ['post_id']]:null]));

// 8. CLI path: wp bd-news intake --file=... imports and publishes; repeat returns already_imported.
$sCli=intake_fixture(['date'=>'2025-02-08','language'=>'en','section'=>'business','title'=>'CLI intake story']);
$cliFile=sys_get_temp_dir().'/bd-intake-test-cli-'.getmypid().'.json';
file_put_contents($cliFile,(string)wp_json_encode($sCli));
$cliOut=''; $cliErr='';
try {
    $cliOut=(string)WP_CLI::runcommand('bd-news intake --file='.escapeshellarg($cliFile),['return'=>true,'exit_error'=>false,'launch'=>false]);
} catch (Throwable $e) { $cliErr=$e->getMessage(); }
$cliPost=(int)$wpdb->get_var($wpdb->prepare(
    "SELECT p.ID FROM {$wpdb->posts} p JOIN {$wpdb->postmeta} m ON m.post_id=p.ID WHERE m.meta_key='bd_news_source_key' AND m.meta_value=%s AND p.post_type='bd_story' LIMIT 1",
    (string)($wpdb->get_var($wpdb->prepare('SELECT source_key FROM '.bd_news_intake_table().' WHERE source_url=%s AND desk=%s',$sCli['source_url'],'rome')))
));
icheck('cli-intake-imports-publishes',str_contains($cliOut,'status=imported')&&$cliPost>0&&get_post_status($cliPost)==='publish'&&get_post_meta($cliPost,'bd_language',true)==='en'&&get_post_meta($cliPost,'bd_primary_section',true)==='business',
    'out='.$cliOut.' err='.$cliErr.' post='.$cliPost);
$beforeCliDup=intake_day_counts('2025-02-08');
$cliOut2='';
try {
    $cliOut2=(string)WP_CLI::runcommand('bd-news intake --file='.escapeshellarg($cliFile),['return'=>true,'exit_error'=>false,'launch'=>false]);
} catch (Throwable $e) { $cliErr.=' '.$e->getMessage(); }
$afterCliDup=intake_day_counts('2025-02-08');
icheck('cli-intake-duplicate-already-imported',str_contains($cliOut2,'status=already_imported')&&$beforeCliDup===$afterCliDup&&$afterCliDup===['intake'=>1,'jobs'=>2,'drafts'=>1,'posts'=>1],
    'out2='.$cliOut2.' counts='.wp_json_encode($afterCliDup));

// 9. REST path: capability checked, import then duplicate no-op, invalid JSON 400.
$sRest=intake_fixture(['date'=>'2025-02-09','language'=>'it']);
$restBody=(string)wp_json_encode($sRest);
wp_set_current_user(0);
$anonReq=new WP_REST_Request('POST','/blank-desk/v1/newsdesk/intake');
$anonReq->set_header('content-type','application/json');
$anonReq->set_body($restBody);
$anonRes=rest_do_request($anonReq);
icheck('rest-intake-refused-anonymous',in_array($anonRes->get_status(),[401,403],true),'status='.$anonRes->get_status());
$admins=get_users(['role'=>'administrator','number'=>1]);
$adminId=$admins?(int)$admins[0]->ID:1;
wp_set_current_user($adminId);
$req=new WP_REST_Request('POST','/blank-desk/v1/newsdesk/intake');
$req->set_header('content-type','application/json');
$req->set_body($restBody);
$res=rest_do_request($req);
$data=$res->get_data();
icheck('rest-intake-allowed-admin-publishes',$res->get_status()===200&&is_array($data)&&($data['ok']??false)===true&&($data['status']??'')==='imported'&&(int)($data['post_id']??0)>0&&get_post_status((int)$data['post_id'])==='publish',
    'status='.$res->get_status().' data='.wp_json_encode($data));
$beforeRestDup=intake_day_counts('2025-02-09');
$req2=new WP_REST_Request('POST','/blank-desk/v1/newsdesk/intake');
$req2->set_header('content-type','application/json');
$req2->set_body($restBody);
$res2=rest_do_request($req2);
$data2=$res2->get_data();
$afterRestDup=intake_day_counts('2025-02-09');
icheck('rest-intake-duplicate-already-imported',$res2->get_status()===200&&is_array($data2)&&($data2['status']??'')==='already_imported'&&(int)($data2['post_id']??0)===(int)($data['post_id']??-1)&&$beforeRestDup===$afterRestDup,
    'status='.$res2->get_status().' data='.wp_json_encode($data2).' counts='.wp_json_encode($afterRestDup));
$badReq=new WP_REST_Request('POST','/blank-desk/v1/newsdesk/intake');
$badReq->set_header('content-type','application/json');
$badReq->set_body('{not json');
$badRes=rest_do_request($badReq);
$badData=$badRes->get_data();
icheck('rest-intake-invalid-json-400',$badRes->get_status()===400&&is_array($badData)&&(($badData['ok']??null)===false||($badData['code']??'')==='rest_invalid_json'),
    'status='.$badRes->get_status().' data='.wp_json_encode($badData));

// 10. Blank Desk upload form: renders with nonce and upload handler imports through shared importer.
ob_start(); bd_news_intake_admin(); $adminHtml=(string)ob_get_clean();
icheck('admin-form-renders-upload',str_contains($adminHtml,'Newsdesk intake')&&str_contains($adminHtml,'enctype="multipart/form-data"')&&str_contains($adminHtml,'name="story_json"')&&str_contains($adminHtml,'type="file"')&&str_contains($adminHtml,'value="bd_news_intake_upload"')&&str_contains($adminHtml,'_wpnonce')&&str_contains($adminHtml,'Recent imports'),
    'len='.strlen($adminHtml));
$sUpload=intake_fixture(['date'=>'2025-02-10','language'=>'it','title'=>'Upload form intake story']);
$upFile=sys_get_temp_dir().'/bd-intake-test-upload-'.getmypid().'.json';
file_put_contents($upFile,(string)wp_json_encode($sUpload));
$upRes=bd_news_intake_admin_handle([
    'story_json'=>['name'=>'story.json','type'=>'application/json','tmp_name'=>$upFile,'error'=>0,'size'=>(int)filesize($upFile)],
],['job_key'=>'']);
$uploadPost=(int)($upRes['post_id']??0);
icheck('admin-upload-handler-imports-publishes',$upRes['ok']===true&&$upRes['status']==='imported'&&$uploadPost>0&&get_post_status($uploadPost)==='publish'&&get_post_meta($uploadPost,'bd_edition',true)==='rome'&&get_post_meta($uploadPost,'bd_language',true)==='it',
    wp_json_encode(['ok'=>$upRes['ok']??null,'status'=>$upRes['status']??null,'error'=>$upRes['error']??'','post'=>$uploadPost]));
$beforeUpDup=intake_day_counts('2025-02-10');
$upRes2=bd_news_intake_admin_handle([
    'story_json'=>['name'=>'story.json','type'=>'application/json','tmp_name'=>$upFile,'error'=>0,'size'=>(int)filesize($upFile)],
],['job_key'=>'']);
$afterUpDup=intake_day_counts('2025-02-10');
icheck('admin-upload-duplicate-already-imported',$upRes2['ok']===true&&$upRes2['status']==='already_imported'&&(int)($upRes2['post_id']??0)===$uploadPost&&$beforeUpDup===$afterUpDup,
    wp_json_encode(['status'=>$upRes2['status']??null,'counts'=>$afterUpDup]));
$upEmpty=bd_news_intake_admin_handle([],[]);
icheck('admin-upload-empty-rejected',$upEmpty['ok']===false&&$upEmpty['code']==='no_input',wp_json_encode($upEmpty));
wp_set_current_user(0);

// 11. A terminal failure after retries reaches the review list; no post is published.
$sFail=intake_fixture(['date'=>'2025-02-11','source_url'=>'https://fixture.local/_fail/intake-fail.html']);
$failFilter=function($force,$stage){ return $stage==='rewrite'?true:$force; };
add_filter('bd_news_force_fail',$failFilter,10,2);
$rFail=bd_news_intake_import((string)wp_json_encode($sFail),['max_attempts'=>2,'backoff'=>0,'process'=>true]);
remove_filter('bd_news_force_fail',$failFilter,10);
$failIntake=$rFail['id']>0?bd_news_intake_get((int)$rFail['id']):null;
$failJob=$wpdb->get_row($wpdb->prepare('SELECT * FROM '.bd_news_table('jobs').' WHERE desk=%s AND day=%s AND stage=%s ORDER BY id DESC LIMIT 1','rome','2025-02-11','rewrite'),ARRAY_A);
$failReview=$wpdb->get_row($wpdb->prepare('SELECT * FROM '.bd_news_table('reviews').' WHERE desk=%s AND day=%s ORDER BY id DESC LIMIT 1','rome','2025-02-11'),ARRAY_A);
icheck('failure-after-retries-review-list',$rFail['ok']===false&&$rFail['status']==='failed'&&$failIntake&&(string)$failIntake['status']==='failed'
    &&$failJob&&$failJob['state']==='failed'&&(int)$failJob['attempts']===2
    &&$failReview&&$failReview['status']==='open'&&str_contains((string)$failReview['error'],'forced failure')&&(int)$failReview['attempts']===2,
    wp_json_encode(['result'=>['status'=>$rFail['status'],'code'=>$rFail['code']??'','error'=>$rFail['error']??''],'job'=>$failJob,'review'=>$failReview]));
icheck('failure-published-no-post',intake_post_meta_count('2025-02-11')===0);

// Cleanup all test data.
$cleanup();
$inDays="'".implode("','",$days)."'";
$leftIntake=(int)$wpdb->get_var("SELECT COUNT(*) FROM ".bd_news_intake_table()." WHERE desk='rome' AND day IN ($inDays)");
$leftJobs=(int)$wpdb->get_var("SELECT COUNT(*) FROM ".bd_news_table('jobs')." WHERE desk='rome' AND day IN ($inDays)");
icheck('cleanup-left-no-intake-or-jobs',$leftIntake===0&&$leftJobs===0,'intake='.$leftIntake.' jobs='.$leftJobs);

echo "\n".$GLOBALS['ii_ok'].' passed, '.$GLOBALS['ii_fail']." failed\n";
if ($GLOBALS['ii_fail']>0) exit(1);
