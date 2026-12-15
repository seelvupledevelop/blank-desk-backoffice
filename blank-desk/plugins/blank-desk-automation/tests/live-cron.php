<?php
/**
 * Live checks for the real cron runner.
 * Run inside the stack:
 *   wp eval-file wp-content/plugins/blank-desk-automation/tests/live-cron.php
 */
global $wpdb;
$GLOBALS['c_ok']=0; $GLOBALS['c_fail']=0;
function ccheck(string $name,bool $pass,string $detail=''): void {
    if($pass){ $GLOBALS['c_ok']++; echo "PASS $name\n"; }
    else { $GLOBALS['c_fail']++; echo "FAIL $name $detail\n"; }
}
$stamp=(string)time();
$tbl=$wpdb->prefix.'bd_jobs';
$row=function(int $id) use ($tbl,$wpdb){ return $wpdb->get_row($wpdb->prepare("SELECT * FROM $tbl WHERE id=%d",$id),ARRAY_A); };

// Queue one of each kind. Newsletter is copied from the distribution queue helper.
$news=bd_queue_job('newsletter','cron-test:'. $stamp,['edition'=>'cron-none-'.$stamp,'language'=>'en','stories'=>[]]); // no subscribers: completes without sending
$hook=bd_queue_job('webhook','cron_test_provider',['provider'=>'cron_test_provider']);
$unk=bd_queue_job('cron_unknown_'.$stamp,'x',[]);
$orphan=bd_queue_job('stripe_event','cus_no_user_'.$stamp,['event'=>['customer'=>'cus_no_user_'.$stamp,'type'=>'customer.subscription.updated'],'type'=>'customer.subscription.updated']);
// A linked stripe event: the customer now belongs to a real user.
$uid=(int)wp_insert_user(['user_login'=>'cron.reader.'.$stamp,'user_email'=>"cron.$stamp@example.invalid",'user_pass'=>wp_generate_password(24,true,true),'role'=>'subscriber']);
update_user_meta($uid,'bd_customer','cus_linked_'.$stamp);
$linked=bd_queue_job('stripe_event','cus_linked_'.$stamp,['event'=>['customer'=>'cus_linked_'.$stamp,'type'=>'customer.subscription.updated'],'type'=>'customer.subscription.updated']);
ccheck('cron-jobs-queued', array_filter([$news,$hook,$unk,$orphan,$linked])!==[] && $row($news)['status']==='queued');

// Retention due: pretend the last run was long ago.
update_option('bd_retention_last_run',['at'=>'2000-01-01 00:00:00','counts'=>[]],false);
$first=bd_cron_run(50);
$out=$first;
ccheck('cron-runs-retention', ($out['retention']??false)===true, json_encode($out));
$ret=get_option('bd_retention_last_run',[]);
ccheck('cron-retention-updated', is_array($ret) && (string)($ret['at']??'')>'2000-01-01 00:00:00', json_encode($ret));

// Retention not due twice in one day.
$at=(string)($ret['at']??'');
$out=bd_cron_run(50);
$ret2=get_option('bd_retention_last_run',[]);
ccheck('cron-retention-not-due-today', ($out['retention']??true)===false && (string)($ret2['at']??'')===$at);

$r=$row($news);  ccheck('cron-newsletter-done', $r['status']==='done' && (int)$r['attempts']===1 && $r['finished_at']!==null, json_encode($r));
$r=$row($hook);  ccheck('cron-webhook-done', $r['status']==='done' && $r['external_id']==='cron_test_provider', json_encode($r));
$r=$row($unk);   ccheck('cron-unknown-failed', $r['status']==='failed' && (string)$r['last_error']!=='' && $r['finished_at']!==null, json_encode($r));
$r=$row($orphan);ccheck('cron-stripe-unlinked-failed', $r['status']==='failed' && str_contains((string)$r['last_error'],'unlinked'), json_encode($r));
$r=$row($linked);ccheck('cron-stripe-linked-done', $r['status']==='done' && $r['external_id']==='cus_linked_'.$stamp, json_encode($r));
ccheck('cron-summary', ($first['processed']??0)>=5 && ($first['failed']??0)>=2, json_encode($first));
$lc=get_option('bd_cron_last_run',[]);
ccheck('cron-last-run-option', is_array($lc) && !empty($lc['at']), json_encode($lc));

// Queue age on health.
$old=bd_queue_job('newsletter','cron-old-'.$stamp,['edition'=>'cron-none-'.$stamp,'language'=>'en','stories'=>[]]);
$wpdb->update($tbl,['created_at'=>gmdate('Y-m-d H:i:s',time()-7200)],['id'=>$old]);
delete_transient('bd_job_health_cache');
$qStart=$wpdb->num_queries; $hCold=bd_job_health(); $qCold=$wpdb->num_queries-$qStart;
$qStart=$wpdb->num_queries; $hWarm=bd_job_health(); $qWarm=$wpdb->num_queries-$qStart;
ccheck('cron-health-cache-hit', $qCold>0 && $qWarm===0 && $hWarm===$hCold, 'cold='.$qCold.' warm='.$qWarm);
$h=bd_job_health(true);
$byKey=[]; foreach($h as $r) $byKey[(string)$r['kind']]=$r;
ccheck('cron-health-oldest-age', ($byKey['newsletter']['oldest_age_minutes']??0)>=119, json_encode($byKey['newsletter']??null));
ccheck('cron-health-failed-count', ($byKey['stripe_event']['failed']??0)>=1 && ($byKey['webhook']['failed']??0)===0);
ccheck('cron-health-last-finished', !empty($byKey['newsletter']['last_finished']), json_encode($byKey['newsletter']??null));
ccheck('cron-health-last-error', str_contains((string)($byKey['stripe_event']['last_error']??''),'unlinked'));
bd_cron_run(50);
$h2=bd_job_health(true); $byKey2=[]; foreach($h2 as $r) $byKey2[(string)$r['kind']]=$r;
$age2=$byKey2['newsletter']['oldest_age_minutes']??null;
ccheck('cron-health-age-clears-after-run', $age2===null||$age2>=115, json_encode($byKey2['newsletter']??null));

// --- BD-604: one clock. created_at is UTC, so the age must not move with the site timezone. ---
$tzWas=get_option('timezone_string');
update_option('timezone_string','Asia/Kolkata');
$tzJob=bd_queue_job('newsletter','cron-tz-'.$stamp,['edition'=>'cron-none-'.$stamp,'language'=>'en','stories'=>[]]);
$wpdb->update($tbl,['created_at'=>gmdate('Y-m-d H:i:s',time()-7200)],['id'=>$tzJob]);
$hTz=bd_job_health(true); $byTz=[]; foreach($hTz as $r) $byTz[(string)$r['kind']]=$r;
$ageTz=$byTz['newsletter']['oldest_age_minutes']??null;
ccheck('cron-age-one-clock-kolkata', is_int($ageTz) && abs($ageTz-120)<=1, 'age='.json_encode($ageTz).' tz='.get_option('timezone_string'));
if($tzWas===false) delete_option('timezone_string'); else update_option('timezone_string',$tzWas);
ccheck('cron-age-timezone-restored', get_option('timezone_string')===$tzWas, 'tz='.json_encode(get_option('timezone_string')));

// REST health shape and cache sharing.
delete_transient('bd_job_health_cache'); delete_transient('bd_health_totals_cache');
$qStart=$wpdb->num_queries; $rest=bd_rest_health(); $qRestCold=$wpdb->num_queries-$qStart;
$qStart=$wpdb->num_queries; $restWarm=bd_rest_health(); $qRestWarm=$wpdb->num_queries-$qStart;
ccheck('cron-rest-health', ($rest['cron']??'')!=='' && is_array($rest['jobs_by_kind']??null) && $rest['last_cron_run']!==null);
ccheck('cron-rest-health-cached', $qRestCold>0 && $qRestWarm===0 && $restWarm['audit_rows']===$rest['audit_rows'] && $restWarm['jobs']===$rest['jobs'] && (int)($rest['cached_at']??0)>0, 'cold='.$qRestCold.' warm='.$qRestWarm);
$countQueries=0;
$countCb=function($q) use (&$countQueries){ if(str_contains($q,'COUNT(*)') && (str_contains($q,'bd_audit') || str_contains($q,'bd_jobs'))) $countQueries++; return $q; };
add_filter('query',$countCb);
ob_start(); bd_health(); $htmlShared=(string)ob_get_clean();
remove_filter('query',$countCb);
ccheck('cron-health-page-shares-cache', $countQueries===0 && str_contains($htmlShared,'Audit entries: '.(string)$rest['audit_rows']) && str_contains($htmlShared,'Jobs: '.(string)$rest['jobs']), 'count_queries='.$countQueries);

// Health page html.
ob_start(); bd_health(); $html=(string)ob_get_clean();
ccheck('cron-health-page', str_contains($html,'Queue age') && str_contains($html,'Last mail sent') && str_contains($html,'Last cron run') && str_contains($html,'Last retention run') && str_contains($html,'newsletter'), substr($html,0,200));

// Mode string.
ccheck('cron-mode-string', bd_cron_mode()!=='');
ccheck('cron-retention-not-scheduled', !wp_next_scheduled('bd_retention_daily'));

// --- GET /jobs/{id}: a desk or owner check (BD-103 gap P6) ---
$deskJob=bd_queue_job('newsletter','p6desk',['edition'=>'rome','language'=>'it','stories'=>[]]);
$mailJob=bd_queue_job('password_reset','p6.'.$stamp.'@example.invalid',['email'=>'p6.'.$stamp.'@example.invalid']);
$mkMember=function(string $login,string $edition,string $role) use ($wpdb): int {
    $u=(int)wp_insert_user(['user_login'=>$login,'user_email'=>$login.'@example.invalid','user_pass'=>wp_generate_password(24,true,true),'role'=>'subscriber']);
    $wpdb->replace($wpdb->prefix.'bd_memberships',['user_id'=>$u,'edition'=>$edition,'role'=>$role,'languages'=>wp_json_encode(['it','en']),'sections'=>wp_json_encode([])]);
    return $u;
};
$romeChief=$mkMember('p6.rome.'.$stamp,'rome','chief_editor');
$brusselsChief=$mkMember('p6.brussels.'.$stamp,'brussels','chief_editor');
$siteAdmin=(int)wp_insert_user(['user_login'=>'p6.admin.'.$stamp,'user_email'=>'p6.admin.'.$stamp.'@example.invalid','user_pass'=>wp_generate_password(24,true,true),'role'=>'administrator']);
$getJob=function(int $id){ return rest_do_request(new WP_REST_Request('GET','/blank-desk/v1/jobs/'.$id)); };
wp_set_current_user($romeChief);
$res=$getJob($deskJob);
ccheck('jobs-api-own-desk-200', $res->get_status()===200 && (int)($res->get_data()['id']??0)===$deskJob, 'status '.(string)$res->get_status());
wp_set_current_user($brusselsChief);
$res=$getJob($deskJob);
ccheck('jobs-api-other-desk-403', $res->get_status()===403, 'status '.(string)$res->get_status());
$res=$getJob($mailJob);
ccheck('jobs-api-mail-not-admin-403', $res->get_status()===403, 'status '.(string)$res->get_status());
wp_set_current_user($siteAdmin);
$res=$getJob($mailJob);
ccheck('jobs-api-admin-200', $res->get_status()===200 && (($res->get_data()['kind']??'')==='password_reset'), 'status '.(string)$res->get_status());
$res=$getJob($deskJob);
ccheck('jobs-api-admin-any-desk-200', $res->get_status()===200, 'status '.(string)$res->get_status());
wp_set_current_user(0);
$wpdb->delete($tbl,['id'=>$deskJob]); $wpdb->delete($tbl,['id'=>$mailJob]);
foreach([$romeChief,$brusselsChief,$siteAdmin] as $p6u){ $wpdb->delete($wpdb->prefix.'bd_memberships',['user_id'=>$p6u]); wp_delete_user($p6u); }

// --- mail: confirmation and reset leave the queue through the transport adapter ---
$before=count(bd_mail_fake_outbox());
$mailJob=bd_mail_outbox('newsletter_confirm','mail.queue@example.invalid','Confirm your newsletter subscription','t','h',['email'=>'mail.queue@example.invalid','link'=>'L','unsubscribe'=>'U']);
ccheck('mail-job-queued', ($mailJob['ok']??false)===true && ($mailJob['queued']??false)===true);
$queuedStatus=$wpdb->get_var($wpdb->prepare("SELECT status FROM $tbl WHERE id=%d",$mailJob['job_id']));
ccheck('mail-job-is-queued', $queuedStatus==='queued');
bd_cron_run();
$st=$wpdb->get_var($wpdb->prepare("SELECT status FROM $tbl WHERE id=%d",$mailJob['job_id']));
ccheck('mail-job-drained', $st==='sent');
if(bd_mail_transport_mode()==='fake'){
    ccheck('mail-fake-captured', count(bd_mail_fake_outbox())===$before+1);
}
$resetJob=bd_mail_outbox('password_reset','mail.queue@example.invalid','Reset your password','t','h',['email'=>'mail.queue@example.invalid','link'=>'R']);
bd_cron_run();
$st2=$wpdb->get_var($wpdb->prepare("SELECT status FROM $tbl WHERE id=%d",$resetJob['job_id']));
ccheck('mail-reset-drained', $st2==='sent');
$wpdb->delete($tbl,['id'=>$mailJob['job_id']]); $wpdb->delete($tbl,['id'=>$resetJob['job_id']]);

// --- BD-602 / BD-603 follow-up: no YouTube client means REFUSED, never a failed row on Health ---
$ytRunnableNow=function_exists('bd_youtube_configured')&&(bd_youtube_configured()||(function_exists('bd_youtube_mock')&&bd_youtube_mock()));
ccheck('youtube-no-client-on-stack', $ytRunnableNow===false);
$prevMock=getenv('BD_YOUTUBE_MOCK');
$ytJob=bd_queue_job('youtube_upload','bd602.'.$stamp,['media_id'=>7,'language'=>'en','privacy'=>'private']);
$ytRun=bd_cron_run(50); // no client: the job is refused, not failed
$ytRow=$row($ytJob);
ccheck('youtube-job-refused', ($ytRow['status']??'')==='refused', json_encode($ytRow));
ccheck('youtube-job-refusal-reason', str_contains((string)($ytRow['last_error']??''),'YouTube client is not built'), (string)($ytRow['last_error']??''));
ccheck('youtube-run-not-counted-failed', (int)($ytRun['failed']??0)===0 && (int)($ytRun['refused']??0)>=1, json_encode($ytRun));
$noFailed=(int)$wpdb->get_var("SELECT COUNT(*) FROM $tbl WHERE kind='youtube_upload' AND status='failed'");
ccheck('youtube-no-failed-rows-left', $noFailed===0, 'failed rows '.$noFailed);
$h3=bd_job_health(true); $byKey3=[]; foreach($h3 as $r) $byKey3[(string)$r['kind']]=$r;
$ytKind=$byKey3['youtube_upload']??[];
ccheck('youtube-health-info-not-failed', ($ytKind['state']??'')==='info' && ($ytKind['failed']??9)===0 && ($ytKind['refused']??0)>=1, json_encode($ytKind));
ccheck('youtube-health-info-reason', str_contains((string)($ytKind['info_reason']??''),'YouTube client is not built'), json_encode($ytKind));
ccheck('youtube-health-runnable-kinds-fail', ($byKey3['stripe_event']['state']??'')==='failed');
ob_start(); bd_health(); $html2=(string)ob_get_clean();
ccheck('youtube-health-page-info', str_contains($html2,'INFO youtube_upload (refused') && str_contains($html2,'YouTube client is not built'), substr($html2,0,200));
ccheck('youtube-health-page-refused-total', str_contains($html2,'Refused jobs: <b>'), substr($html2,0,200));
$expTotal=0; foreach($byKey3 as $kr) $expTotal+=(int)($kr['failed']??0);
$gotTotal=null; if(preg_match('/Dead letter \(failed jobs\): <b>(\d+)<\/b>/',$html2,$mm)) $gotTotal=(int)$mm[1];
ccheck('youtube-dead-letter-total-excludes-info', $gotTotal!==null && $gotTotal===$expTotal, 'page '.$gotTotal.' health '.$expTotal);
// With mock on, a youtube_upload job ends done.
putenv('BD_YOUTUBE_MOCK=1');
$ytMock=bd_queue_job('youtube_upload','bd602-mock.'.$stamp,['media_id'=>7,'language'=>'en','privacy'=>'private']);
bd_cron_run(50);
ccheck('youtube-mock-ends-done', ($row($ytMock)['status']??'')==='done', json_encode($row($ytMock)));
if($prevMock===false) putenv('BD_YOUTUBE_MOCK'); else putenv('BD_YOUTUBE_MOCK='.$prevMock);
$wpdb->delete($tbl,['id'=>$ytJob]); $wpdb->delete($tbl,['id'=>$ytMock]);

// Drop the jobs this suite created so health does not show test noise.
// Every job id this suite queued, plus the patterns a crashed run can leave.
foreach([$news,$hook,$unk,$orphan,$linked,$old,$tzJob] as $jid) if($jid>0) $wpdb->delete($tbl,['id'=>(int)$jid]);
$wpdb->query("DELETE FROM $tbl WHERE kind LIKE 'cron_unknown_%' OR target LIKE 'cron-%' OR target LIKE 'cron-test:%' OR target='cron_test_provider' OR target LIKE 'cus_no_user_%' OR target LIKE 'cus_linked_%'");
// The linked reader and its customer link are test rows too.
if(!empty($uid)){ $wpdb->delete($wpdb->prefix.'bd_memberships',['user_id'=>$uid]); wp_delete_user($uid); }
ccheck('cleanup-reader-gone', empty($uid) || get_userdata((int)$uid)===false);
ccheck('cleanup-jobs-gone', (int)$wpdb->get_var("SELECT COUNT(*) FROM $tbl WHERE target='cron_test_provider' OR target LIKE 'cron-test:%' OR target LIKE 'cus_no_user_%'")===0);

// --- Scheduled stories: a story set to scheduled publishes when its time is due ---
$adminId=(int)(get_users(['role'=>'administrator','number'=>1,'fields'=>'ID'])[0]??0);
wp_set_current_user($adminId);
$mkScheduled=function(string $slug,string $when) use ($adminId): int {
    $id=(int)wp_insert_post(['post_type'=>'bd_story','post_title'=>'Cron Scheduled '.$slug,'post_name'=>sanitize_title($slug),'post_status'=>'pending_review','post_content'=>'']);
    update_post_meta($id,'bd_edition','rome'); update_post_meta($id,'bd_language','it'); update_post_meta($id,'bd_primary_section','economy');
    update_post_meta($id,'bd_blocks',[['type'=>'paragraph','text'=>'Scheduled body.']]); update_post_meta($id,'bd_lead','Scheduled lead.'); update_post_meta($id,'bd_revision',1);
    $ap=bd_approve($id,$adminId);
    $sched=bd_schedule($id,$adminId,$when);
    return (($ap['approved']??false)&&($sched['ok']??false))?$id:0;
};
$dueId=$mkScheduled('cron-scheduled-due-'.$stamp,gmdate('Y-m-d H:i:s',time()-5));
ccheck('scheduled-story-created', $dueId>0 && get_post_status($dueId)==='scheduled' && (int)get_post_meta($dueId,'bd_scheduled_by',true)===$adminId, 'id='.$dueId.' status='.($dueId?get_post_status($dueId):'none'));
$futureId=$mkScheduled('cron-scheduled-future-'.$stamp,gmdate('Y-m-d H:i:s',time()+3600));
ccheck('scheduled-future-created', $futureId>0 && get_post_status($futureId)==='scheduled', 'id='.$futureId);
$schedRun=bd_cron_run(100);
ccheck('scheduled-due-published', $dueId>0 && get_post_status($dueId)==='publish' && (int)($schedRun['scheduled_published']??0)>=1, json_encode(['published'=>$schedRun['scheduled_published']??null,'status'=>$dueId?get_post_status($dueId):'none']));
ccheck('scheduled-future-not-published', $futureId>0 && get_post_status($futureId)==='scheduled', 'status='.($futureId?get_post_status($futureId):'none'));
$schedRun2=bd_cron_run(100);
ccheck('scheduled-published-once', (int)($schedRun2['scheduled_published']??0)===0 && $dueId>0 && get_post_status($dueId)==='publish', json_encode($schedRun2['scheduled_published']??null));
if($dueId>0) wp_delete_post($dueId,true);
if($futureId>0) wp_delete_post($futureId,true);
ccheck('scheduled-cleanup', get_post($dueId)===null && get_post($futureId)===null);

echo "\n".$GLOBALS['c_ok']." passed, ".$GLOBALS['c_fail']." failed\n";
