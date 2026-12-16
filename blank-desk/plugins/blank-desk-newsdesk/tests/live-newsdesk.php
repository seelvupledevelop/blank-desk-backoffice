<?php
/**
 * Live checks for the local-news pipeline (blank-desk-newsdesk).
 * Runs the real queue, MariaDB tables, worker processes and WordPress publish path with the
 * deterministic fixture source and stub AI provider forced for the test, then restores any
 * staging feed/AI options and env values it changed. Cleans up every test day it creates.
 *
 * Run inside the stack:
 *   wp eval-file wp-content/plugins/blank-desk-newsdesk/tests/live-newsdesk.php
 */
defined('ABSPATH')||exit;
$GLOBALS['nd_ok']=0; $GLOBALS['nd_fail']=0;
function ndcheck(string $name,bool $pass,string $extra=''): void {
    if ($pass) { $GLOBALS['nd_ok']++; echo "PASS $name\n"; }
    else { $GLOBALS['nd_fail']++; echo "FAIL $name ".($extra!==''?'('.$extra.')':'')."\n"; }
}
global $wpdb;
bd_news_install();

$days=['2025-01-06','2025-01-07','2025-01-08','2025-01-09','2025-01-10','2025-01-12','2025-01-13'];
$cleanup=function() use ($days): void {
    foreach ($days as $d) bd_news_purge('rome',$d);
    $probes=get_posts(['post_type'=>'bd_story','post_status'=>'any','posts_per_page'=>-1,'fields'=>'ids','meta_query'=>[['key'=>'_nd_probe','value'=>'live-newsdesk']]]);
    foreach ((array)$probes as $pid) wp_delete_post((int)$pid,true);
    global $wpdb;
    $wpdb->query("DELETE FROM ".bd_news_table('locks')." WHERE desk IN ('rome','milan')");
};
$cleanup();
$origFixture=getenv('BD_NEWS_FIXTURE_COUNT');
$origSource=getenv('BD_NEWS_SOURCE');
putenv('BD_NEWS_SOURCE=fixture');
$aiKeys=['BD_AI_PROVIDER','BD_AI_BASE_URL','BD_AI_MODEL','BD_AI_API_KEY','BD_AI_TIMEOUT'];
$origAiEnv=[]; foreach ($aiKeys as $k) $origAiEnv[$k]=getenv($k);
putenv('BD_AI_PROVIDER=stub');
$origAiOpts=[]; foreach (['bd_ai_provider','bd_ai_base_url','bd_ai_model','bd_ai_api_key','bd_ai_timeout'] as $k) {
    $origAiOpts[$k]=get_option($k,null);
    delete_option($k);
}
$origFeedsOpt=get_option('bd_news_feeds',null);
$origFeedsEnv=getenv('BD_NEWS_FEEDS');
putenv('BD_NEWS_FEEDS');

// 1. Tables exist with the queue columns.
foreach (['jobs','items','drafts','reviews','locks','days'] as $tbl) {
    ndcheck('table-bd_news_'.$tbl, (bool)$wpdb->get_var("SHOW TABLES LIKE '".$wpdb->prefix.'bd_news_'.$tbl."'"));
}
$cols=array_map(fn($r)=>$r->Field,(array)$wpdb->get_results("SHOW COLUMNS FROM ".bd_news_table('jobs')));
$need=['desk','stage','source_key','state','worker_id','lease_until','attempts','available_at','claim_token','max_attempts'];
ndcheck('queue-columns', array_diff($need,$cols)===[] , 'missing: '.implode(',',array_diff($need,$cols)));

// 2. Roster: all 36 local desks resolve with languages (English guaranteed) and desk URLs.
$v=bd_news_validate_roster();
ndcheck('roster-36-resolves', $v['ok']===true && count($v['desks'])===36, implode('; ',array_slice($v['errors'],0,3)));
$two=count(array_filter($v['desks'],fn($r)=>count($r['languages'])===2));
$one=count(array_filter($v['desks'],fn($r)=>$r['languages']===['en']));
ndcheck('roster-language-policy', $two===27 && $one===9, 'two='.$two.' one='.$one);
ndcheck('desk-languages-rome', bd_news_desk_languages('rome')===['it','en'], wp_json_encode(bd_news_desk_languages('rome')));
ndcheck('desk-languages-sydney', bd_news_desk_languages('sydney')===['en'], wp_json_encode(bd_news_desk_languages('sydney')));
ndcheck('desk-languages-tokyo', bd_news_desk_languages('tokyo')===['ja','en'], wp_json_encode(bd_news_desk_languages('tokyo')));

// 3. Queue: unique key per (desk, stage, URL hash) makes a repeated enqueue a no-op.
$e1=bd_news_enqueue('rome','2025-01-13','rewrite','https://fixture.local/idem-test');
$e2=bd_news_enqueue('rome','2025-01-13','rewrite','https://fixture.local/idem-test');
$rows=(int)$wpdb->get_var("SELECT COUNT(*) FROM ".bd_news_table('jobs')." WHERE desk='rome' AND day='2025-01-13'");
ndcheck('enqueue-idempotent', $e1['inserted']===true && $e2['inserted']===false && $e1['id']===$e2['id'] && $rows===1, 'rows='.$rows);

// 4. Stale lease recovery and active-lease protection.
$jt=bd_news_table('jobs');
$wpdb->query($wpdb->prepare("INSERT INTO $jt (desk,day,stage,source_key,source_url,state,worker_id,claim_token,lease_until,attempts,max_attempts,available_at,created_at,updated_at) VALUES ('rome','2025-01-12','rewrite',%s,'https://fixture.local/stale','working','dead-worker','',DATE_SUB(NOW(3), INTERVAL 10 SECOND),1,3,NOW(),NOW(),NOW())",hash('sha256','https://fixture.local/stale')));
$staleId=(int)$wpdb->insert_id;
$wpdb->query($wpdb->prepare("INSERT INTO $jt (desk,day,stage,source_key,source_url,state,worker_id,claim_token,lease_until,attempts,max_attempts,available_at,created_at,updated_at) VALUES ('rome','2025-01-12','rewrite',%s,'https://fixture.local/fresh-lease','working','live-worker','tok',DATE_ADD(NOW(3), INTERVAL 60 SECOND),1,3,NOW(),NOW(),NOW())",hash('sha256','https://fixture.local/fresh-lease')));
$freshId=(int)$wpdb->insert_id;
$c1=bd_news_claim('rewrite','rome','2025-01-12',30,'test-claimer');
ndcheck('stale-lease-recovered', $c1 && (int)$c1['id']===$staleId && (int)$c1['attempts']===2 && $c1['worker_id']==='test-claimer', wp_json_encode(['id'=>$c1['id']??null,'attempts'=>$c1['attempts']??null,'want'=>$staleId]));
$c2=bd_news_claim('rewrite','rome','2025-01-12',30,'test-claimer-2');
ndcheck('active-lease-not-stolen', $c2===null, $c2?('stole job '.$c2['id'].' fresh='.$freshId):'ok');
// release the claim so the day can be purged cleanly
if ($c1) $wpdb->query($wpdb->prepare("UPDATE $jt SET state='new', worker_id='', claim_token='', lease_until=NULL WHERE id=%d",(int)$c1['id']));

// 5. Day A: small real run, translations, meta, routing, idempotent second run.
$rA=bd_news_run_desk(['desk'=>'rome','day'=>'2025-01-06','limit'=>3,'concurrency'=>3,'lease'=>30,'backoff'=>0,'timeout'=>60]);
$sA=$rA['summary'];
ndcheck('day-a-runs-green', $rA['exit_code']===0 && $sA['items']===3 && $sA['drafts']===6 && $sA['stories_published']===3 && $sA['versions_published']===6,
    wp_json_encode(['exit'=>$rA['exit_code'],'items'=>$sA['items'],'drafts'=>$sA['drafts'],'stories'=>$sA['stories_published'],'versions'=>$sA['versions_published']]));
ndcheck('day-a-jobs-done-no-stale', $sA['jobs_total']===7 && $sA['jobs_done']===7 && $sA['jobs_failed']===0 && $sA['jobs_pending']===0 && $sA['stale_leases']===0 && $sA['locks_held']===0,
    wp_json_encode(['total'=>$sA['jobs_total'],'done'=>$sA['jobs_done'],'failed'=>$sA['jobs_failed'],'pending'=>$sA['jobs_pending']]));
$dayA=bd_news_day_get('rome','2025-01-06');
ndcheck('day-a-daylog', $dayA && (int)$dayA['kept_local']===3 && (int)$dayA['dup_url']===3 && (int)$dayA['dup_text']===1 && (int)$dayA['fetched']===29 && (int)$dayA['unique_items']===25 && (int)$dayA['over_quota']===22 && (int)$dayA['shortfall']===0 && $dayA['status']==='complete',
    wp_json_encode($dayA));
$draftsA=$wpdb->get_results("SELECT * FROM ".bd_news_table('drafts')." WHERE desk='rome' AND day='2025-01-06' ORDER BY source_key,language",ARRAY_A);
$langSet=[]; foreach ($draftsA as $d) $langSet[]=$d['language'];
$langSet=array_values(array_unique($langSet)); sort($langSet);
ndcheck('day-a-two-language-drafts', count($draftsA)===6 && $langSet===['en','it'], wp_json_encode($langSet));
$firstPost=(int)$draftsA[0]['wp_post_id'];
if ($firstPost===0) $firstPost=(int)$draftsA[1]['wp_post_id'];
$tr=bd_story_translations($firstPost);
$trLangs=array_values(array_unique(array_map(fn($x)=>$x['language'],$tr)));
sort($trLangs);
ndcheck('translations-share-group', count($tr)===2 && $trLangs===['en','it'], wp_json_encode($trLangs));
$metaOk=true; $routeOk=true; $sections=array_keys((array)get_option('bd_sections',[]));
$byKey=[];
foreach ($draftsA as $d) {
    $pid=(int)$d['wp_post_id'];
    if ($pid<=0 || get_post_type($pid)!=='bd_story' || get_post_status($pid)!=='publish') { $metaOk=false; continue; }
    if (get_post_meta($pid,'bd_edition',true)!=='rome') $metaOk=false;
    if (get_post_meta($pid,'bd_language',true)!==$d['language']) $metaOk=false;
    $sec=(string)get_post_meta($pid,'bd_primary_section',true);
    if ($sec==='' || !in_array($sec,$sections,true)) $metaOk=false;
    $byKey[$d['source_key']][$d['language']]=(string)get_post_meta($pid,'bd_story_group',true);
    $url=bd_story_url($pid);
    $path=(string)wp_parse_url($url,PHP_URL_PATH);
    $res=bd_routes()->resolve($path);
    if (!str_starts_with($path,'/Rome/')) $routeOk=false;
    if (($res['type']??'')!=='article' || ($res['edition']??'')!=='rome' || ($res['language']??'')!==$d['language'] || ($res['section']??'')!==$sec || ($res['slug']??'')!==get_post_field('post_name',$pid)) $routeOk=false;
}
$groupOk=count($byKey)===3;
foreach ($byKey as $langs) if (count($langs)!==2 || count(array_unique(array_values($langs)))!==1) $groupOk=false;
ndcheck('publish-meta-edition-language-section', $metaOk);
ndcheck('publish-routes-resolve', $routeOk);
ndcheck('publish-group-shared-by-languages', $groupOk);
$rA2=bd_news_run_desk(['desk'=>'rome','day'=>'2025-01-06','limit'=>3,'concurrency'=>3,'lease'=>30,'backoff'=>0,'timeout'=>60]);
$sA2=$rA2['summary'];
$postsA=(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->postmeta} m JOIN {$wpdb->posts} p ON p.ID=m.post_id WHERE m.meta_key='bd_news_day' AND m.meta_value=%s AND p.post_type='bd_story' AND p.post_status='publish'",'2025-01-06'));
ndcheck('day-a-rerun-no-new-jobs-or-posts', $sA2['jobs_total']===7 && $sA2['drafts']===6 && $postsA===6 && empty($rA2['enqueued']['inserted']),
    wp_json_encode(['jobs'=>$sA2['jobs_total'],'drafts'=>$sA2['drafts'],'posts'=>$postsA,'enqueued_new'=>!empty($rA2['enqueued']['inserted'])]));

// 6. Day B: quota 20 with concurrency; dedupe, newest kept, every job claimed once.
$rB=bd_news_run_desk(['desk'=>'rome','day'=>'2025-01-07','limit'=>20,'concurrency'=>6,'lease'=>30,'backoff'=>0,'latency-ms'=>25,'timeout'=>120]);
$sB=$rB['summary'];
ndcheck('day-b-runs-green', $rB['exit_code']===0 && $sB['items']===20 && $sB['drafts']===40 && $sB['stories_published']===20 && $sB['versions_published']===40,
    wp_json_encode(['exit'=>$rB['exit_code'],'items'=>$sB['items'],'drafts'=>$sB['drafts'],'stories'=>$sB['stories_published'],'versions'=>$sB['versions_published']]));
$dayB=bd_news_day_get('rome','2025-01-07');
ndcheck('day-b-quota-and-dedupe', $dayB && (int)$dayB['quota']===20 && (int)$dayB['fetched']===29 && (int)$dayB['dup_url']===3 && (int)$dayB['dup_text']===1 && (int)$dayB['unique_items']===25 && (int)$dayB['kept_local']===20 && (int)$dayB['over_quota']===5 && (int)$dayB['shortfall']===0 && $dayB['status']==='complete',
    wp_json_encode($dayB));
$newest=(int)$wpdb->get_var("SELECT COUNT(*) FROM ".bd_news_table('items')." WHERE desk='rome' AND day='2025-01-07' AND source_url LIKE '%-25.html'");
$oldest=(int)$wpdb->get_var("SELECT COUNT(*) FROM ".bd_news_table('items')." WHERE desk='rome' AND day='2025-01-07' AND source_url LIKE '%-1.html'");
ndcheck('day-b-keeps-newest', $newest===1 && $oldest===0, 'newest='.$newest.' oldest='.$oldest);
ndcheck('day-b-jobs', $sB['jobs_total']===41 && $sB['jobs_done']===41 && $sB['jobs_failed']===0 && $sB['jobs_pending']===0 && $sB['stale_leases']===0 && $sB['locks_held']===0,
    wp_json_encode(['total'=>$sB['jobs_total'],'done'=>$sB['jobs_done'],'failed'=>$sB['jobs_failed'],'pending'=>$sB['jobs_pending']]));
$dupJobs=(int)$wpdb->get_var("SELECT COUNT(*) FROM (SELECT desk,stage,source_key,COUNT(*) c FROM ".bd_news_table('jobs')." WHERE desk='rome' AND day='2025-01-07' GROUP BY desk,stage,source_key HAVING c>1) x");
$multiAttempt=(int)$wpdb->get_var("SELECT COUNT(*) FROM ".bd_news_table('jobs')." WHERE desk='rome' AND day='2025-01-07' AND attempts<>1");
ndcheck('day-b-no-duplicate-jobs-single-claim', $dupJobs===0 && $multiAttempt===0, 'dup='.$dupJobs.' multi='.$multiAttempt);
ndcheck('day-b-concurrent-workers', $sB['workers']>=2, 'distinct_workers='.$sB['workers']);
$rB2=bd_news_run_desk(['desk'=>'rome','day'=>'2025-01-07','limit'=>20,'concurrency'=>6,'lease'=>30,'backoff'=>0,'timeout'=>60]);
$sB2=$rB2['summary'];
$postsB=(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->postmeta} m JOIN {$wpdb->posts} p ON p.ID=m.post_id WHERE m.meta_key='bd_news_day' AND m.meta_value=%s AND p.post_type='bd_story' AND p.post_status='publish'",'2025-01-07'));
ndcheck('day-b-rerun-zero-new', $sB2['jobs_total']===41 && $sB2['drafts']===40 && $postsB===40 && empty($rB2['enqueued']['inserted']) && $rB2['exit_code']===0,
    wp_json_encode(['jobs'=>$sB2['jobs_total'],'drafts'=>$sB2['drafts'],'posts'=>$postsB,'enqueued_new'=>!empty($rB2['enqueued']['inserted'])]));

// 7. Day C: shortfall day. Fixture gives 5 per desk; nearby Milan fills 5; gap is logged, run still exits 0.
putenv('BD_NEWS_FIXTURE_COUNT=5');
$rC=bd_news_run_desk(['desk'=>'rome','day'=>'2025-01-08','limit'=>20,'concurrency'=>4,'lease'=>30,'backoff'=>0,'timeout'=>60]);
putenv($origFixture===false?'BD_NEWS_FIXTURE_COUNT':'BD_NEWS_FIXTURE_COUNT='.$origFixture);
$sC=$rC['summary']; $dayC=bd_news_day_get('rome','2025-01-08');
$expectC=5+(int)($dayC['from_nearby']??0)+(int)($dayC['from_global']??0);
ndcheck('day-c-shortfall-does-not-fail', $rC['exit_code']===0 && $sC['jobs_failed']===0 && $sC['jobs_pending']===0 && $sC['stale_leases']===0 && $dayC && $dayC['status']==='shortfall',
    wp_json_encode(['exit'=>$rC['exit_code'],'status'=>$dayC['status']??null]));
ndcheck('day-c-shortfall-logged', $dayC && (int)$dayC['kept_local']===5 && (int)$dayC['from_nearby']===5 && (int)$dayC['shortfall']===20-$expectC && (int)$dayC['shortfall']===10 && (int)$dayC['published_stories']===$expectC && (int)$dayC['published_versions']===$expectC*2 && $sC['items']===$expectC && $sC['drafts']===$expectC*2,
    wp_json_encode($dayC));

// 8. Day D: fill order. Local 2 -> nearby Milan 2 -> Global story via bd_local_desks; gap logged when still short.
$probeId=(int)wp_insert_post(['post_type'=>'bd_story','post_status'=>'publish','post_title'=>'Global fill probe '.time(),'post_name'=>'global-fill-probe-'.time(),'post_content'=>'']);
update_post_meta($probeId,'bd_edition','global');
update_post_meta($probeId,'bd_language','en');
update_post_meta($probeId,'bd_primary_section','economy');
update_post_meta($probeId,'bd_lead','Global probe lead for local desks.');
update_post_meta($probeId,'bd_story_group','global-probe-'.$probeId);
update_post_meta($probeId,'bd_local_desks',['rome']);
update_post_meta($probeId,'_nd_probe','live-newsdesk');
putenv('BD_NEWS_FIXTURE_COUNT=2');
$rD=bd_news_run_desk(['desk'=>'rome','day'=>'2025-01-09','limit'=>6,'concurrency'=>4,'lease'=>30,'backoff'=>0,'timeout'=>60]);
putenv($origFixture===false?'BD_NEWS_FIXTURE_COUNT':'BD_NEWS_FIXTURE_COUNT='.$origFixture);
$sD=$rD['summary']; $dayD=bd_news_day_get('rome','2025-01-09');
ndcheck('day-d-fill-order', $rD['exit_code']===0 && $dayD && (int)$dayD['kept_local']===2 && (int)$dayD['from_nearby']===2 && (int)$dayD['from_global']>=1 && (int)$dayD['shortfall']===max(0,6-((int)$dayD['kept_local']+(int)$dayD['from_nearby']+(int)$dayD['from_global'])),
    wp_json_encode($dayD));
ndcheck('day-d-publishes-local-and-nearby-only', $sD['stories_published']===4 && $sD['versions_published']===8 && $sD['drafts']===8 && $sD['jobs_failed']===0 && $sD['locks_held']===0,
    wp_json_encode(['stories'=>$sD['stories_published'],'versions'=>$sD['versions_published'],'drafts'=>$sD['drafts']]));
$landing=bd_landing_story_ids(['edition'=>'rome','language'=>'en','section'=>'economy']);
ndcheck('day-d-global-visible-via-bd_local_desks', in_array($probeId,$landing,true));

// 9. Day E: failure after retries lands in the review list; retry has a wait.
$failUrl='https://fixture.local/_fail/rome/2025-01-10/probe.html';
$itemId=bd_news_store_item('rome','2025-01-10',['url'=>$failUrl,'title'=>'Failure probe','summary'=>'Forced failure test item','source_name'=>'Test Wire','section'=>'economy','published_at'=>'2025-01-10 08:00:00']);
bd_news_enqueue('rome','2025-01-10','rewrite',$failUrl,['origin'=>'local'],2,0);
$job=bd_news_claim('rewrite','rome','2025-01-10',30,'nd-test');
$fail1=null; $err1='';
if ($job) { try { bd_news_process_job($job); } catch (Throwable $e) { $err1=$e->getMessage(); $fail1=bd_news_fail_job($job,$e->getMessage(),2); } }
$row1=$job?$wpdb->get_row("SELECT * FROM $jt WHERE id=".(int)$job['id'],ARRAY_A):null;
$futureUs=$job?(int)$wpdb->get_var($wpdb->prepare("SELECT TIMESTAMPDIFF(MICROSECOND,NOW(3),available_at) FROM $jt WHERE id=%d",(int)$job['id'])):0;
ndcheck('failure-retry-with-wait', $itemId>0 && $job && $fail1 && $fail1['terminal']===false && $fail1['delay']===2 && $row1['state']==='new' && (int)$row1['attempts']===1 && $futureUs>0,
    wp_json_encode(['delay'=>$fail1['delay']??null,'state'=>$row1['state']??null,'attempts'=>$row1['attempts']??null,'future_us'=>$futureUs,'err'=>$err1]));
if ($job) $wpdb->query($wpdb->prepare("UPDATE $jt SET available_at=NOW(3) WHERE id=%d",(int)$job['id']));
$job2=bd_news_claim('rewrite','rome','2025-01-10',30,'nd-test');
$fail2=null;
if ($job2) { try { bd_news_process_job($job2); } catch (Throwable $e) { $fail2=bd_news_fail_job($job2,$e->getMessage(),2); } }
$row2=$job2?$wpdb->get_row("SELECT * FROM $jt WHERE id=".(int)$job2['id'],ARRAY_A):null;
$rev=$wpdb->get_row("SELECT * FROM ".bd_news_table('reviews')." WHERE desk='rome' AND day='2025-01-10'",ARRAY_A);
ndcheck('failure-after-retries-terminal', $job2 && $fail2 && $fail2['terminal']===true && (int)$fail2['attempts']===2 && $row2['state']==='failed' && $row2['finished_at']!==null,
    wp_json_encode(['terminal'=>$fail2['terminal']??null,'state'=>$row2['state']??null,'attempts'=>$row2['attempts']??null]));
ndcheck('failure-lands-in-review-list', $rev && $rev['status']==='open' && str_contains((string)$rev['error'],'forced failure') && (int)$rev['attempts']===2 && (int)$rev['job_id']===(int)$job2['id'],
    wp_json_encode($rev));

// 10. Per-desk lock: exclusive per desk, free for another desk, hand-over after release, expired takeover.
$lt=bd_news_table('locks');
$wpdb->query("DELETE FROM $lt WHERE desk IN ('rome','milan')");
$l1=bd_news_lock_acquire('rome','ownerA',30);
$l2=bd_news_lock_acquire('rome','ownerB',30);
$l3=bd_news_lock_acquire('milan','ownerB',30);
ndcheck('lock-exclusive-per-desk', $l1===true && $l2===false && $l3===true, wp_json_encode([$l1,$l2,$l3]));
bd_news_lock_release('rome','ownerA');
$l4=bd_news_lock_acquire('rome','ownerB',30);
ndcheck('lock-handover-after-release', $l4===true && (bd_news_lock_state('rome')['owner']??'')==='ownerB');
$wpdb->query("UPDATE $lt SET expires_at=DATE_SUB(NOW(), INTERVAL 5 SECOND) WHERE desk='rome'");
$l5=bd_news_lock_acquire('rome','ownerC',30);
ndcheck('lock-expired-takeover', $l5===true && (bd_news_lock_state('rome')['owner']??'')==='ownerC');
bd_news_lock_release('rome','ownerC'); bd_news_lock_release('milan','ownerB');

// 11. Providers and sources: configurable HTTP provider + option fallback + stub fallback; fixture and RSS share one interface.
$stub=bd_news_ai_provider();
ndcheck('ai-default-provider-stub', $stub instanceof BdNewsStubAiProvider && $stub->id()==='stub', $stub->id());
$oldEnv=[]; foreach ($aiKeys as $k) $oldEnv[$k]=getenv($k);
putenv('BD_AI_PROVIDER=auto'); putenv('BD_AI_API_KEY=test-key'); putenv('BD_AI_BASE_URL=http://127.0.0.1:9/v1'); putenv('BD_AI_MODEL=local-model');
$http=bd_news_ai_provider();
ndcheck('ai-provider-http-configurable', $http instanceof BdNewsHttpAiProvider && $http->id()==='http:local-model', $http->id());
$httpErr=false; try { $http->rewrite(['url'=>'https://example.test/_fail/1','title'=>'t','summary'=>'s'],'en',['code'=>'rome']); } catch (Throwable $e) { $httpErr=true; }
ndcheck('ai-http-provider-error-path', $httpErr);
foreach ($oldEnv as $k=>$v) putenv($v===false?$k:$k.'='.$v);
ndcheck('ai-provider-back-to-stub', bd_news_ai_provider()->id()==='stub', bd_news_ai_provider()->id());
putenv('BD_AI_PROVIDER'); putenv('BD_AI_API_KEY'); putenv('BD_AI_BASE_URL'); putenv('BD_AI_MODEL'); putenv('BD_AI_TIMEOUT');
update_option('bd_ai_provider','http',false); update_option('bd_ai_base_url','http://127.0.0.1:9/v1',false);
update_option('bd_ai_model','option-model',false); update_option('bd_ai_api_key','option-key',false);
$httpOpt=bd_news_ai_provider();
ndcheck('ai-provider-option-fallback', $httpOpt instanceof BdNewsHttpAiProvider && $httpOpt->id()==='http:option-model', $httpOpt->id());
foreach (['bd_ai_provider','bd_ai_base_url','bd_ai_model','bd_ai_api_key'] as $k) delete_option($k);
putenv('BD_AI_PROVIDER=stub');
ndcheck('ai-provider-option-cleared-stub', bd_news_ai_provider()->id()==='stub', bd_news_ai_provider()->id());
$defs=bd_news_default_feeds(); $eds=array_map(fn($e)=>(string)($e['code']??''),bd_news_editions());
$feedUrls=[]; $feedShape=true;
foreach ($eds as $code) {
    $list=$defs[$code]??[];
    if (!is_array($list) || count($list)!==1 || !preg_match('#^https://#',(string)$list[0])) { $feedShape=false; break; }
    $feedUrls[(string)$list[0]]=true;
}
ndcheck('default-one-real-rss-url-per-desk', count($eds)===39 && count($defs)===39 && array_diff($eds,array_keys($defs))===[] && array_diff(array_keys($defs),$eds)===[] && $feedShape && count($feedUrls)===39,
    'desks='.count($eds).' defs='.count($defs).' unique_urls='.count($feedUrls));
ndcheck('default-feeds-rome-url', bd_news_feeds_for('rome')===$defs['rome'] && str_contains((string)($defs['rome'][0]??''),'news.google.com/rss/search') && str_contains((string)($defs['rome'][0]??''),'q=Roma'), implode('|',bd_news_feeds_for('rome')));
update_option('bd_news_feeds',['rome'=>['https://example.test/custom-rome.xml']],false);
ndcheck('feeds-option-overrides-default', bd_news_feeds_for('rome')===['https://example.test/custom-rome.xml'] && bd_news_feeds_for('sydney')===$defs['sydney'], wp_json_encode(bd_news_feeds_for('rome')));
if ($origFeedsOpt===null) delete_option('bd_news_feeds'); else update_option('bd_news_feeds',$origFeedsOpt,false);
putenv('BD_NEWS_SOURCE');
ndcheck('source-auto-picks-default-rss', bd_news_source_for('rome')->id()==='rss', bd_news_source_for('rome')->id());
putenv('BD_NEWS_SOURCE=fixture');
$fx=new BdNewsFixtureSource(); $rss=new BdNewsRssSource();
ndcheck('source-same-interface', $fx instanceof BdNewsSource && $rss instanceof BdNewsSource && bd_news_source_for('rome')->id()==='fixture', bd_news_source_for('rome')->id());
$raw=$fx->fetch('rome','2025-03-01',bd_news_desk_config('rome'));
[$uniq,$stats]=bd_news_normalize_dedupe($raw);
ndcheck('fixture-dedupe-and-newest-first', $stats['fetched']===29 && $stats['dup_url']===3 && $stats['dup_text']===1 && count($uniq)===25 && strcmp($uniq[0]['published_at'],$uniq[24]['published_at'])>0,
    wp_json_encode($stats));
ndcheck('fixture-deterministic', $raw===$fx->fetch('rome','2025-03-01',bd_news_desk_config('rome')));
$rssBody='<?xml version="1.0"?><rss version="2.0"><channel><title>Rome Local Feed</title>'
    .'<item><title>RSS story one</title><link>https://example.test/rss-1</link><description>First RSS item</description><pubDate>Mon, 03 Mar 2025 09:00:00 +0000</pubDate></item>'
    .'<item><title>Old story</title><link>https://example.test/rss-old</link><description>Old</description><pubDate>Sun, 02 Mar 2025 09:00:00 +0000</pubDate></item>'
    .'</channel></rss>';
$parsed=$rss->parse($rssBody,'https://example.test/feed.xml','2025-03-03');
ndcheck('rss-source-parse-day-filter', count($parsed)===1 && $parsed[0]['url']==='https://example.test/rss-1' && $parsed[0]['source_name']==='Rome Local Feed', wp_json_encode($parsed));
$atom='<?xml version="1.0"?><feed xmlns="http://www.w3.org/2005/Atom"><title>Atom Feed</title>'
    .'<entry><title>Atom story</title><link rel="alternate" href="https://example.test/atom-1"/><summary>Atom summary</summary><updated>2025-03-03T10:00:00Z</updated></entry></feed>';
$parsedAtom=$rss->parse($atom,'https://example.test/atom.xml','2025-03-03');
ndcheck('atom-source-parse', count($parsedAtom)===1 && $parsedAtom[0]['url']==='https://example.test/atom-1' && $parsedAtom[0]['summary']==='Atom summary', wp_json_encode($parsedAtom));
$rssBad=false; try { $rss->parse('<html>not a feed</html>','https://example.test/bad','2025-03-03'); } catch (Throwable $e) { $rssBad=true; }
ndcheck('rss-bad-body-throws', $rssBad);


// HG-205: run-newsdesk command triggers one desk/day through the fixture source.
$newsAdmin=(int)(get_users(['role'=>'administrator','number'=>1,'fields'=>'ID'])[0]??0);
wp_set_current_user($newsAdmin);
$jobsTbl=bd_news_table('jobs');
$beforeCmdJobs=(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $jobsTbl WHERE desk=%s AND day=%s",'rome','2025-01-13'));
$newsDry=bd_automation_run_ai_command('run-newsdesk',$newsAdmin,['desk'=>'rome','day'=>'2025-01-13','limit'=>2,'concurrency'=>1,'dry_run'=>true]);
$afterDryJobs2=(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $jobsTbl WHERE desk=%s AND day=%s",'rome','2025-01-13'));
ndcheck('newsdesk-command-dry-run', !is_wp_error($newsDry) && ($newsDry['dry_run']??false)===true && $afterDryJobs2===$beforeCmdJobs, is_wp_error($newsDry)?$newsDry->get_error_code():'jobs '.$afterDryJobs2);
$newsCmd=bd_automation_run_ai_command('run-newsdesk',$newsAdmin,['desk'=>'rome','day'=>'2025-01-13','limit'=>2,'concurrency'=>1]);
$afterCmdJobs=(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $jobsTbl WHERE desk=%s AND day=%s",'rome','2025-01-13'));
ndcheck('newsdesk-command-runs', !is_wp_error($newsCmd) && ($newsCmd['ok']??false)===true && ($newsCmd['result']['desk']??'')==='rome' && ($newsCmd['result']['day']??'')==='2025-01-13' && $afterCmdJobs>$beforeCmdJobs, is_wp_error($newsCmd)?$newsCmd->get_error_code():json_encode(['before'=>$beforeCmdJobs,'after'=>$afterCmdJobs]));
$newsAudit=(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}bd_audit WHERE target=%s AND outcome='ok'",'command:run-newsdesk'));
ndcheck('newsdesk-command-audited', $newsAudit>0, 'rows='.$newsAudit);

// 12. Purge rolls back one desk+day: posts and rows gone.
$beforePosts=(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->postmeta} m JOIN {$wpdb->posts} p ON p.ID=m.post_id WHERE m.meta_key='bd_news_day' AND m.meta_value=%s AND p.post_type='bd_story'",'2025-01-06'));
$purge=bd_news_purge('rome','2025-01-06');
$afterPosts=(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->postmeta} m JOIN {$wpdb->posts} p ON p.ID=m.post_id WHERE m.meta_key='bd_news_day' AND m.meta_value=%s AND p.post_type='bd_story'",'2025-01-06'));
$afterJobs=(int)$wpdb->get_var("SELECT COUNT(*) FROM $jt WHERE desk='rome' AND day='2025-01-06'");
ndcheck('purge-rolls-back-desk-day', $beforePosts===6 && $afterPosts===0 && $purge['posts_deleted']===6 && $purge['jobs']===7 && $purge['drafts']===6 && $purge['items']===3 && $afterJobs===0,
    wp_json_encode(['before'=>$beforePosts,'after'=>$afterPosts,'purge'=>$purge]));

// Cleanup all test data.
$cleanup();
if ($origFixture!==false) putenv('BD_NEWS_FIXTURE_COUNT='.$origFixture);
putenv($origSource===false?'BD_NEWS_SOURCE':'BD_NEWS_SOURCE='.$origSource);
foreach ($origAiEnv as $k=>$v) putenv($v===false?$k:$k.'='.$v);
foreach ($origAiOpts as $k=>$v) { if ($v===null) delete_option($k); else update_option($k,$v,false); }
if ($origFeedsOpt===null) delete_option('bd_news_feeds'); else update_option('bd_news_feeds',$origFeedsOpt,false);
putenv($origFeedsEnv===false?'BD_NEWS_FEEDS':'BD_NEWS_FEEDS='.$origFeedsEnv);
$inDays="'".implode("','",$days)."'";
$leftJobs=(int)$wpdb->get_var("SELECT COUNT(*) FROM $jt WHERE desk='rome' AND day IN ($inDays)");
ndcheck('cleanup-left-no-jobs', $leftJobs===0, 'left='.$leftJobs);

echo "\n".$GLOBALS['nd_ok'].' passed, '.$GLOBALS['nd_fail']." failed\n";
if ($GLOBALS['nd_fail']>0) exit(1);
