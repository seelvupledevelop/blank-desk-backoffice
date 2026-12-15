<?php
/**
 * Live checks for signed outbound events (H3): endpoints, outbox, signature,
 * retries, terminal failure, replay, delivery log and PII scrub.
 *
 * Run: wp eval-file wp-content/plugins/blank-desk-automation/tests/live-events.php
 */
defined('ABSPATH')||exit;
$GLOBALS['ev_ok']=0; $GLOBALS['ev_fail']=0;
function evcheck(string $name,bool $pass,string $detail=''): void {
    $GLOBALS[$pass?'ev_ok':'ev_fail']++;
    echo ($pass?'PASS ':'FAIL ').$name.($detail!==''?' — '.$detail:'')."\n";
}
function evheaders(array $headers): array {
    $out=[]; foreach($headers as $k=>$v) $out[strtolower((string)$k)]=$v; return $out;
}
function evrow(int $id): array {
    global $wpdb;
    $r=$wpdb->get_row($wpdb->prepare("SELECT * FROM {$wpdb->prefix}bd_webhook_outbox WHERE id=%d",$id),ARRAY_A);
    return is_array($r)?$r:[];
}
function evmock(int $code,string $error=''): void {
    $GLOBALS['ev_reqs']=[];
    remove_all_filters('pre_http_request');
    if($error!==''){
        add_filter('pre_http_request',function($pre,$args,$url) use ($error){
            $GLOBALS['ev_reqs'][]=['url'=>$url,'headers'=>$args['headers']??[],'body'=>$args['body']??'','error'=>$error];
            return new WP_Error('http_request_failed',$error);
        },10,3);
        return;
    }
    add_filter('pre_http_request',function($pre,$args,$url) use ($code){
        $GLOBALS['ev_reqs'][]=['url'=>$url,'headers'=>$args['headers']??[],'body'=>$args['body']??'','code'=>$code];
        return ['headers'=>[],'body'=>'ok','response'=>['code'=>$code,'message'=>'mock'],'cookies'=>[],'filename'=>null];
    },10,3);
}
function evlast(): array { return $GLOBALS['ev_reqs'][count($GLOBALS['ev_reqs'])-1]??[]; }

global $wpdb;
$admin=(int)(get_users(['role'=>'administrator','number'=>1,'fields'=>'ID'])[0]??0);
$stamp=(string)time();
$outbox=$wpdb->prefix.'bd_webhook_outbox';
$endpoints=$wpdb->prefix.'bd_webhook_endpoints';
wp_set_current_user($admin);

// Make sure the schema and the two tables are present.
if(function_exists('bd_migrate_run')) bd_migrate_run();
if(function_exists('bd_events_install')) bd_events_install();
evcheck('events-tables-exist',($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s',$outbox))===$outbox)&&($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s',$endpoints))===$endpoints));

// Park any other active endpoint so this test owns delivery.
$others=$wpdb->get_col("SELECT id FROM $endpoints WHERE active=1");
foreach($others as $oid) $wpdb->update($endpoints,['active'=>0],['id'=>(int)$oid]);

// Start clean from an earlier failed run.
$old=$wpdb->get_col("SELECT id FROM $endpoints WHERE name LIKE 'h3-test-%'");
if($old){
    $in=implode(',',array_map('intval',$old));
    $wpdb->query("DELETE FROM $outbox WHERE endpoint_id IN ($in)");
    $wpdb->query("DELETE FROM $endpoints WHERE id IN ($in)");
}

// 1. Endpoint manager validation.
$badUrl=bd_events_endpoint_create(['name'=>'h3-test-bad','url'=>'ftp://example.invalid/x','events'=>'story.*','active'=>1]);
evcheck('events-endpoint-bad-url',is_wp_error($badUrl)&&$badUrl->get_error_code()==='bd_bad_url');
$badEv=bd_events_endpoint_create(['name'=>'h3-test-bad','url'=>'https://example.invalid/x','events'=>'not a pattern !','active'=>1]);
evcheck('events-endpoint-bad-events',is_wp_error($badEv)&&$badEv->get_error_code()==='bd_bad_events');
$badName=bd_events_endpoint_create(['name'=>'','url'=>'https://example.invalid/x','events'=>'*','active'=>1]);
evcheck('events-endpoint-bad-name',is_wp_error($badName)&&$badName->get_error_code()==='bd_bad_name');

// 2. Create endpoint A: story.* and newsletter.drafted.
$a=bd_events_endpoint_create(['name'=>'h3-test-a '.$stamp,'url'=>'https://example.invalid/hook-a','events'=>'story.*, newsletter.drafted','active'=>1],$admin);
$aid=(int)($a['id']??0); $asecret=(string)($a['secret']??'');
evcheck('events-endpoint-create',is_array($a)&&$aid>0&&str_starts_with($asecret,'bd_evt_'),is_array($a)?('id '.$aid):json_encode($a));
$arow=bd_events_endpoint_get($aid);
$aevents=json_decode((string)($arow['events']??'[]'),true);
evcheck('events-endpoint-stored',is_array($arow)&&in_array('story.*',$aevents,true)&&in_array('newsletter.drafted',$aevents,true),json_encode($aevents));

// 3. Emit: one row per subscribed endpoint, PII and secrets removed.
$payload=['story_id'=>123,'edition'=>'rome','language'=>'it','email'=>'reader@example.invalid','password'=>'hunter2','secret'=>'s3cr3t','api_key'=>'k-123','body'=>'full private text','nested'=>['safe'=>'ok','email'=>'x@y.invalid','token'=>'tok','text'=>'drop me']];
$n=bd_event_emit('story.created',$payload);
$rows=$wpdb->get_results($wpdb->prepare("SELECT * FROM $outbox WHERE endpoint_id=%d AND event=%s ORDER BY id DESC",$aid,'story.created'),ARRAY_A);
$row=$rows[0]??[];
$stored=json_decode((string)($row['payload']??'{}'),true);
evcheck('events-emit-one-row',$n===1&&count($rows)===1,'n='.$n.' rows='.count($rows));
evcheck('events-emit-queued-shape',($row['status']??'')==='queued'&&(int)($row['attempts']??-1)===0&&(int)($row['max_attempts']??0)===6,'status '.($row['status']??'?'));
evcheck('events-emit-keeps-ids',($stored['story_id']??0)===123&&($stored['edition']??'')==='rome'&&($stored['nested']['safe']??'')==='ok',json_encode($stored));
$leak=false; $raw=(string)($row['payload']??'');
foreach(['reader@example.invalid','hunter2','s3cr3t','k-123','full private text','x@y.invalid','tok','drop me'] as $bad) if(str_contains($raw,$bad)) $leak=true;
evcheck('events-emit-scrubs-pii-secrets',!$leak&&!isset($stored['email'])&&!isset($stored['password'])&&!isset($stored['nested']['email']),$raw);
evcheck('events-emit-invalid-event-zero',bd_event_emit('Bad Event',['story_id'=>1])===0&&bd_event_emit('story',['story_id'=>1])===0);
$before=(int)$wpdb->get_var("SELECT COUNT(*) FROM $outbox");
evcheck('events-emit-unsubscribed-zero',bd_event_emit('reader.registered',['reader_id'=>5])===0&&bd_event_emit('other.event',[])===0&&(int)$wpdb->get_var("SELECT COUNT(*) FROM $outbox")===$before);
$nEmpty=bd_event_emit('story.created',[]);
$emptyRow=$wpdb->get_row($wpdb->prepare("SELECT payload FROM $outbox WHERE endpoint_id=%d AND event=%s ORDER BY id DESC",$aid,'story.created'),ARRAY_A);
evcheck('events-emit-empty-payload-object',$nEmpty===1&&trim((string)($emptyRow['payload']??''))==='{}',(string)($emptyRow['payload']??''));
// Clean the rows made so far.
$wpdb->query($wpdb->prepare("DELETE FROM $outbox WHERE endpoint_id=%d",$aid));

// 4. Inactive endpoint gets nothing. Update endpoint works.
$upd=bd_events_endpoint_update($aid,['name'=>'h3-test-a '.$stamp,'url'=>'https://example.invalid/hook-a','events'=>'story.*, newsletter.drafted','active'=>0],$admin);
evcheck('events-endpoint-update',is_array($upd)&&(int)(bd_events_endpoint_get($aid)['active']??1)===0);
evcheck('events-inactive-not-subscribed',bd_event_emit('story.created',['story_id'=>7])===0);
bd_events_endpoint_update($aid,['name'=>'h3-test-a '.$stamp,'url'=>'https://example.invalid/hook-a','events'=>'story.*, newsletter.drafted','active'=>1],$admin);

// 5. Prefix and wildcard matching with a second endpoint.
$b=bd_events_endpoint_create(['name'=>'h3-test-b '.$stamp,'url'=>'https://example.invalid/hook-b','events'=>'*','active'=>1],$admin);
$bid=(int)($b['id']??0); $bsecret=(string)($b['secret']??'');
$n2=bd_event_emit('newsletter.drafted',['campaign_id'=>9,'list_key'=>'rome-en']);
$both=(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $outbox WHERE event='newsletter.drafted' AND endpoint_id IN (%d,%d)",$aid,$bid));
$notStory=(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $outbox WHERE event='newsletter.drafted' AND endpoint_id=%d",$bid));
evcheck('events-wildcard-and-prefix',$n2===2&&$both===2&&$notStory===1,'n='.$n2.' both='.$both.' wildcard='.$notStory);
$n3=bd_event_emit('reader.registered',['reader_id'=>44]);
$onlyB=(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $outbox WHERE event='reader.registered' AND endpoint_id=%d",$bid));
$onlyA=(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $outbox WHERE event='reader.registered' AND endpoint_id=%d",$aid));
evcheck('events-prefix-not-matched',$n3===1&&$onlyB===1&&$onlyA===0,'n='.$n3);
$wpdb->query($wpdb->prepare("DELETE FROM $outbox WHERE endpoint_id IN (%d,%d)",$aid,$bid));

// 6. Signed delivery: verify headers and HMAC over timestamp + "." + body.
$wpdb->update($endpoints,['active'=>0],['id'=>$bid]); // keep B out of this check
evmock(200);
$n=bd_event_emit('story.created',['story_id'=>456,'edition'=>'rome']);
$oid=(int)$wpdb->get_var($wpdb->prepare("SELECT id FROM $outbox WHERE endpoint_id=%d ORDER BY id DESC LIMIT 1",$aid));
$deliver=bd_events_deliver(20);
$row=evrow($oid);
$req=evlast(); $h=evheaders((array)($req['headers']??[]));
$ts=(string)($h['x-bd-timestamp']??'');
$sig=(string)($h['x-bd-signature']??'');
$body=(string)($req['body']??'');
$expect='sha256='.hash_hmac('sha256',$ts.'.'.$body,$asecret);
evcheck('events-deliver-2xx',$deliver['delivered']===1&&($row['status']??'')==='delivered'&&(int)($row['attempts']??0)===1&&!empty($row['delivered_at']),'delivered='.($deliver['delivered']??-1).' status='.($row['status']??'?'));
evcheck('events-deliver-headers',$h['x-bd-event']==='story.created'&&$h['x-bd-delivery']===(string)$oid&&$ts!==''&&($req['url']??'')==='https://example.invalid/hook-a',json_encode(array_keys($h)));
evcheck('events-signature-valid',hash_equals($expect,$sig)&&!hash_equals('sha256='.hash_hmac('sha256',$ts.'.'.$body,'wrong-secret'),$sig),$sig);
$decoded=json_decode($body,true);
evcheck('events-body-shape',is_array($decoded)&&($decoded['event']??'')==='story.created'&&(int)($decoded['delivery_id']??0)===$oid&&($decoded['payload']['story_id']??0)===456&&!isset($decoded['payload']['email']),$body);

// 7. Two subscribed endpoints: one HTTP call per endpoint, each signed with its own secret.
$wpdb->update($endpoints,['active'=>1],['id'=>$bid]);
$wpdb->query($wpdb->prepare("DELETE FROM $outbox WHERE endpoint_id IN (%d,%d)",$aid,$bid));
evmock(200);
$n=bd_event_emit('story.created',['story_id'=>789]);
$del2=bd_events_deliver(50);
$deliveredRows=(int)$wpdb->get_var("SELECT COUNT(*) FROM $outbox WHERE event='story.created' AND endpoint_id IN ($aid,$bid) AND status='delivered'");
$callUrls=array_column($GLOBALS['ev_reqs'],'url');
$sigA=false; $sigB=false;
foreach($GLOBALS['ev_reqs'] as $rq){
    $hh=evheaders((array)($rq['headers']??[])); $tt=(string)($hh['x-bd-timestamp']??''); $ss=(string)($hh['x-bd-signature']??''); $bb=(string)($rq['body']??'');
    if(($rq['url']??'')==='https://example.invalid/hook-a'&&hash_equals('sha256='.hash_hmac('sha256',$tt.'.'.$bb,$asecret),$ss)) $sigA=true;
    if(($rq['url']??'')==='https://example.invalid/hook-b'&&hash_equals('sha256='.hash_hmac('sha256',$tt.'.'.$bb,$bsecret),$ss)) $sigB=true;
}
evcheck('events-per-endpoint-rows',$n===2&&$del2['delivered']===2&&$deliveredRows===2&&in_array('https://example.invalid/hook-a',$callUrls,true)&&in_array('https://example.invalid/hook-b',$callUrls,true)&&$sigA&&$sigB,'n='.$n.' delivered='.($del2['delivered']??-1).' rows='.$deliveredRows.' sig='.($sigA?'A':'').($sigB?'B':''));
$wpdb->update($endpoints,['active'=>0],['id'=>$bid]);
$wpdb->query($wpdb->prepare("DELETE FROM $outbox WHERE endpoint_id IN (%d,%d)",$aid,$bid));

// 8. Failure retries: waits are 60, 300, 1800, 7200, 21600 seconds, then failed.
evmock(500);
$n=bd_event_emit('story.created',['story_id'=>111]);
$fid=(int)$wpdb->get_var($wpdb->prepare("SELECT id FROM $outbox WHERE endpoint_id=%d ORDER BY id DESC LIMIT 1",$aid));
$delays=[60,300,1800,7200,21600];
$scheduleOk=true; $scheduleDetail='';
for($attempt=1;$attempt<=6;$attempt++){
    if($attempt>1) $wpdb->update($outbox,['next_attempt_at'=>'2000-01-01 00:00:00'],['id'=>$fid]);
    $r=bd_events_deliver(50);
    $row=evrow($fid);
    if((int)$row['attempts']!==$attempt){ $scheduleOk=false; $scheduleDetail='attempt '.$attempt.' got '.(int)$row['attempts']; break; }
    if($attempt<=5){
        $want=$delays[$attempt-1];
        $next=$row['next_attempt_at']?strtotime($row['next_attempt_at'].' UTC'):0;
        $diff=$next-time();
        if($row['status']!=='queued'||$diff<$want-15||$diff>$want+15){ $scheduleOk=false; $scheduleDetail='attempt '.$attempt.' status '.$row['status'].' diff '.$diff.' want '.$want; break; }
    } else {
        if($row['status']!=='failed'||$row['next_attempt_at']!==null){ $scheduleOk=false; $scheduleDetail='final status '.$row['status'].' next '.var_export($row['next_attempt_at'],true); }
    }
    if(strpos((string)$row['last_error'],'HTTP 500')===false){ $scheduleOk=false; $scheduleDetail='error '.$row['last_error']; break; }
}
evcheck('events-retry-schedule-and-failed',$scheduleOk,$scheduleDetail);
$epRow=bd_events_endpoint_get($aid);
evcheck('events-endpoint-last-status',($epRow['last_status']??'')==='failed'&&!empty($epRow['last_delivery_at']),json_encode(['status'=>$epRow['last_status']??'','at'=>$epRow['last_delivery_at']??'']));

// 9. Replay puts a failed row back to queued, attempts 0, then it delivers.
$rep=bd_events_replay($fid,$admin);
$row=evrow($fid);
$repAudit=(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}bd_audit WHERE target=%s AND action='replay' AND outcome='ok'",'webhook_delivery:'.$fid));
evcheck('events-replay-resets',is_array($rep)&&($row['status']??'')==='queued'&&(int)($row['attempts']??9)===0&&($row['last_error']??'x')===''&&$repAudit>0,'status '.($row['status']??'?').' audit '.$repAudit);
evmock(200);
$r=bd_events_deliver(50);
$row=evrow($fid);
evcheck('events-replay-delivers',($row['status']??'')==='delivered'&&(int)($row['attempts']??0)===1,json_encode(['status'=>$row['status']??'?','attempts'=>$row['attempts']??'?']));

// 10. Transport error (WP_Error) retries, never marks delivered.
evmock(0,'connection refused');
$wpdb->query($wpdb->prepare("DELETE FROM $outbox WHERE endpoint_id IN (%d,%d)",$aid,$bid));
bd_event_emit('story.created',['story_id'=>222]);
$tid=(int)$wpdb->get_var($wpdb->prepare("SELECT id FROM $outbox WHERE endpoint_id=%d ORDER BY id DESC LIMIT 1",$aid));
bd_events_deliver(50);
$row=evrow($tid);
evcheck('events-transport-error-retry',($row['status']??'')==='queued'&&(int)($row['attempts']??0)===1&&str_contains((string)$row['last_error'],'connection refused'),(string)($row['last_error']??''));

// 11. Inactive endpoint at delivery time fails the row with a clear error.
$wpdb->update($endpoints,['active'=>0],['id'=>$aid]);
$wpdb->update($outbox,['next_attempt_at'=>'2000-01-01 00:00:00'],['id'=>$tid]);
bd_events_deliver(50);
$row=evrow($tid);
evcheck('events-inactive-endpoint-fails',($row['status']??'')==='failed'&&str_contains((string)$row['last_error'],'inactive'),(string)($row['last_error']??''));
$wpdb->update($endpoints,['active'=>1],['id'=>$aid]);

// 12. Rotate secret: new secret signs, old secret no longer works.
$rot=bd_events_endpoint_rotate($aid,$admin);
$newSecret=(string)($rot['secret']??'');
evcheck('events-rotate-secret',is_array($rot)&&$newSecret!==''&&$newSecret!==$asecret&&bd_events_endpoint_secret($aid)===$newSecret);
evmock(200);
$wpdb->query($wpdb->prepare("DELETE FROM $outbox WHERE endpoint_id IN (%d,%d)",$aid,$bid));
bd_event_emit('story.created',['story_id'=>333]);
$rid=(int)$wpdb->get_var($wpdb->prepare("SELECT id FROM $outbox WHERE endpoint_id=%d ORDER BY id DESC LIMIT 1",$aid));
bd_events_deliver(50);
$req=evlast(); $h=evheaders((array)($req['headers']??[]));
$ts=(string)($h['x-bd-timestamp']??''); $sig=(string)($h['x-bd-signature']??''); $body=(string)($req['body']??'');
evcheck('events-rotate-signs-new',hash_equals('sha256='.hash_hmac('sha256',$ts.'.'.$body,$newSecret),$sig)&&!hash_equals('sha256='.hash_hmac('sha256',$ts.'.'.$body,$asecret),$sig));
$asecret=$newSecret;

// 13. Cron calls delivery, and the admin screen shows endpoints + log + secret once.
evmock(200);
$wpdb->query($wpdb->prepare("DELETE FROM $outbox WHERE endpoint_id IN (%d,%d)",$aid,$bid));
bd_event_emit('story.created',['story_id'=>444]);
$cid=(int)$wpdb->get_var($wpdb->prepare("SELECT id FROM $outbox WHERE endpoint_id=%d ORDER BY id DESC LIMIT 1",$aid));
$cron=bd_cron_run(0);
$crow=evrow($cid);
evcheck('events-cron-delivers',($cron['events']['delivered']??0)>=1&&($crow['status']??'')==='delivered',json_encode($cron['events']??null));
$wpdb->update($outbox,['status'=>'failed','attempts'=>6,'last_error'=>'HTTP 500','next_attempt_at'=>null],['id'=>$cid]);
set_transient('bd_events_secret_'.$admin,['id'=>$aid,'secret'=>'bd_evt_shownonce_'.$stamp,'name'=>'h3-test-a'],120);
ob_start(); bd_admin_automation(); $html=(string)ob_get_clean();
evcheck('events-admin-screen',str_contains($html,'Webhook endpoints')&&str_contains($html,'h3-test-a')&&str_contains($html,'https://example.invalid/hook-a')&&str_contains($html,'Outbound delivery log')&&str_contains($html,'story.created')&&str_contains($html,'Replay')&&str_contains($html,'bd_evt_shownonce_'.$stamp));
ob_start(); bd_admin_automation(); $html2=(string)ob_get_clean();
evcheck('events-admin-secret-once',!str_contains($html2,'bd_evt_shownonce_'.$stamp)&&str_contains($html2,'Webhook endpoints'));
$sub=(int)wp_insert_user(['user_login'=>'events.reader.'.$stamp,'user_email'=>"events.reader.$stamp@example.invalid",'user_pass'=>wp_generate_password(24,true,true),'role'=>'subscriber']);
wp_set_current_user($sub);
ob_start(); bd_admin_automation(); $htmlSub=(string)ob_get_clean();
evcheck('events-admin-subscriber-sees-nothing',$htmlSub==='');
wp_delete_user($sub);
wp_set_current_user($admin);

// 14. Delete endpoint; emit writes nothing for it; replay on a missing row 404.
$del=bd_events_endpoint_delete($bid,$admin);
evcheck('events-endpoint-delete',is_array($del)&&bd_events_endpoint_get($bid)===null);
$before=(int)$wpdb->get_var("SELECT COUNT(*) FROM $outbox WHERE endpoint_id=$bid");
bd_event_emit('reader.registered',['reader_id'=>45]);
evcheck('events-deleted-endpoint-gets-nothing',(int)$wpdb->get_var("SELECT COUNT(*) FROM $outbox WHERE endpoint_id=$bid")===$before);
$missing=bd_events_replay(99999999,$admin);
evcheck('events-replay-missing-404',is_wp_error($missing)&&$missing->get_error_code()==='bd_not_found');

// --- cleanup ---
remove_all_filters('pre_http_request');
$wpdb->query($wpdb->prepare("DELETE FROM $outbox WHERE endpoint_id IN (%d,%d)",$aid,$bid));
$wpdb->delete($endpoints,['id'=>$aid]);
$wpdb->delete($endpoints,['id'=>$bid]);
foreach($others as $oid) $wpdb->update($endpoints,['active'=>1],['id'=>(int)$oid]);
delete_transient('bd_events_secret_'.$admin);
delete_transient('bd_events_notice_'.$admin);

echo "\n".$GLOBALS['ev_ok'].' passed, '.$GLOBALS['ev_fail']." failed\n";
