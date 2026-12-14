<?php
/**
 * Live checks for blank-desk-distribution (TST-102).
 * Share links and the social and newsletter queues must write one queued job
 * with the canonical URL. Nothing may send while it queues.
 *
 * Run inside the stack:
 *   wp eval-file wp-content/plugins/blank-desk-distribution/tests/live-distribution.php
 */
global $wpdb;
$GLOBALS['d_ok']=0; $GLOBALS['d_fail']=0;
function dcheck(string $name,bool $pass,string $detail=''): void {
    if($pass){ $GLOBALS['d_ok']++; echo "PASS $name\n"; }
    else { $GLOBALS['d_fail']++; echo "FAIL $name $detail\n"; }
}
bd_seed();
$jobs=$wpdb->prefix.'bd_jobs';
$published=bd_find_story('test-article');
$draft=bd_find_story('rome-private-draft');
$url=bd_story_url($published);
$madeJobs=[];

// 1. The queue table exists with the columns the worker reads and writes.
$cols=array_column($wpdb->get_results("DESCRIBE $jobs",ARRAY_A)?:[],'Field');
dcheck('jobs-table-exists', $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s',$jobs))===$jobs);
dcheck('jobs-table-columns', !array_diff(['kind','target','payload','status','external_id','attempts','started_at','finished_at','last_error','created_at'],$cols), implode(',',$cols));
dcheck('jobs-table-upgrade-option', (bool)get_option('bd_jobs_table_v3'));

// 2. A raw job lands as queued, with a JSON payload and no attempts.
$payload=['story_id'=>$published,'note'=>'distribution test'];
$jobId=bd_queue_job('webhook','https://example.invalid/hook',$payload);
$madeJobs[]=$jobId;
$row=$jobId?$wpdb->get_row($wpdb->prepare("SELECT * FROM $jobs WHERE id=%d",$jobId),ARRAY_A):[];
dcheck('queue-job-inserts', $jobId>0 && ($row['status']??'')==='queued' && ($row['created_at']??'')!=='', json_encode($row));
dcheck('queue-job-payload-json', json_decode((string)($row['payload']??''),true)===$payload);
dcheck('queue-job-fresh-row', (int)($row['attempts']??-1)===0 && ($row['external_id']??'x')==='');

// 3. Share links use the canonical URL, not the WordPress permalink.
$links=bd_share_links($published);
dcheck('share-links-three', array_keys($links)===['copy','x','facebook'], json_encode(array_keys($links)));
dcheck('share-links-canonical', ($links['copy']??'')===$url && $url!=='');
dcheck('share-links-encoded', str_contains((string)($links['x']??''),rawurlencode(get_the_title($published)))
    && str_contains((string)($links['x']??''),rawurlencode($url))
    && str_contains((string)($links['facebook']??''),rawurlencode($url)));

// 4. A draft is refused, and it adds no job.
$before=(int)$wpdb->get_var("SELECT COUNT(*) FROM $jobs");
$out=bd_queue_social($draft,'x');
$after=(int)$wpdb->get_var("SELECT COUNT(*) FROM $jobs");
dcheck('social-refuses-draft', ($out['error']??'')==='not_published' && $after===$before, json_encode($out).' jobs='.$before.'/'.$after);

// 5. A published story queues one job with the canonical URL and no live send.
$out=bd_queue_social($published,'x');
$madeJobs[]=(int)($out['job_id']??0);
dcheck('social-queues-published', (int)($out['job_id']??0)>0 && ($out['status']??'')==='queued' && ($out['live_send']??true)===false, json_encode($out));
dcheck('social-target-canonical', ($out['url']??'')===$url);
$srow=$wpdb->get_row($wpdb->prepare("SELECT * FROM $jobs WHERE id=%d",(int)($out['job_id']??0)),ARRAY_A)?:[];
$sp=json_decode((string)($srow['payload']??''),true)?:[];
dcheck('social-job-payload', ($srow['kind']??'')==='social_post' && ($srow['target']??'')===$url
    && (int)($sp['story_id']??0)===$published && ($srow['status']??'')==='queued', json_encode($srow));
dcheck('social-never-sent', ($srow['status']??'')!=='sent' && ($srow['external_id']??'x')==='');

// 6. The newsletter queue writes one job for the edition and language.
$nid=bd_queue_newsletter('rome','it',[$published]);
$madeJobs[]=$nid;
$nrow=$nid?$wpdb->get_row($wpdb->prepare("SELECT * FROM $jobs WHERE id=%d",$nid),ARRAY_A):[];
$np=json_decode((string)($nrow['payload']??''),true)?:[];
dcheck('newsletter-queues', $nid>0 && ($nrow['kind']??'')==='newsletter' && ($nrow['target']??'')==='rome:it' && ($nrow['status']??'')==='queued', json_encode($nrow));
dcheck('newsletter-payload', ($np['edition']??'')==='rome' && ($np['language']??'')==='it' && ($np['stories']??[])===[$published]);

// 7. The suppression list is copied into the payload, so a worker can skip it.
$old=get_option('bd_newsletter_suppression',null);
update_option('bd_newsletter_suppression',['blocked@example.invalid'=>1],false);
$sid=bd_queue_newsletter('rome','it',[$published]);
$madeJobs[]=$sid;
$srow=$sid?$wpdb->get_row($wpdb->prepare("SELECT * FROM $jobs WHERE id=%d",$sid),ARRAY_A):[];
$sp=json_decode((string)($srow['payload']??''),true)?:[];
dcheck('newsletter-suppression', in_array('blocked@example.invalid',(array)($sp['suppressed']??[]),true), json_encode($sp['suppressed']??null));
if($old===null) delete_option('bd_newsletter_suppression'); else update_option('bd_newsletter_suppression',$old,false);

// Clean up what this test made.
foreach(array_filter($madeJobs) as $id) $wpdb->delete($jobs,['id'=>$id]);

echo "\n".$GLOBALS['d_ok'].' passed, '.$GLOBALS['d_fail']." failed\n";
