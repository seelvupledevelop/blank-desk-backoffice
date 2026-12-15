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
$adminId=(int)(get_users(['role'=>'administrator','number'=>1,'fields'=>'ID'])[0]??0);
wp_set_current_user($adminId);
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

// 5. A published story queues one pending job with the canonical URL; an operator approves it before the worker sees it.
$out=bd_queue_social($published,'x');
$madeJobs[]=(int)($out['job_id']??0);
dcheck('social-queues-pending', (int)($out['job_id']??0)>0 && ($out['status']??'')==='pending_approval' && ($out['live_send']??true)===false, json_encode($out));
dcheck('social-target-canonical', ($out['url']??'')===$url);
$srow=$wpdb->get_row($wpdb->prepare("SELECT * FROM $jobs WHERE id=%d",(int)($out['job_id']??0)),ARRAY_A)?:[];
$sp=json_decode((string)($srow['payload']??''),true)?:[];
dcheck('social-job-payload', ($srow['kind']??'')==='social_post' && ($srow['target']??'')===$url
    && (int)($sp['story_id']??0)===$published && ($srow['status']??'')==='pending_approval', json_encode($srow));
dcheck('social-never-sent', ($srow['status']??'')!=='sent' && ($srow['external_id']??'x')==='');
wp_set_current_user(0);
dcheck('social-approve-needs-operator', (bd_social_approve((int)$out['job_id'],0)['error']??'')==='denied');
wp_set_current_user($adminId);
$appr=bd_social_approve((int)$out['job_id'],$adminId);
$arow=$wpdb->get_row($wpdb->prepare("SELECT * FROM $jobs WHERE id=%d",(int)$out['job_id']),ARRAY_A)?:[];
$ap=json_decode((string)($arow['payload']??''),true)?:[];
dcheck('social-approve-queues', ($appr['ok']??false)===true && ($arow['status']??'')==='queued' && ($ap['approval']['decision']??'')==='approved');
dcheck('social-approved-final-url', ($arow['target']??'')===bd_story_url($published));
$reject=bd_queue_social($published,'facebook'); $madeJobs[]=(int)($reject['job_id']??0);
$rr=bd_social_reject((int)$reject['job_id'],$adminId);
dcheck('social-reject-stays-out', ($rr['ok']??false)===true && (string)$wpdb->get_var($wpdb->prepare("SELECT status FROM $jobs WHERE id=%d",(int)$reject['job_id']))==='rejected');

// 6. The newsletter queue writes one job for the edition and language.
$nid=bd_queue_newsletter('rome','it',[$published]);
$madeJobs[]=$nid;
$nrow=$nid?$wpdb->get_row($wpdb->prepare("SELECT * FROM $jobs WHERE id=%d",$nid),ARRAY_A):[];
$np=json_decode((string)($nrow['payload']??''),true)?:[];
dcheck('newsletter-queues', $nid>0 && ($nrow['kind']??'')==='newsletter' && ($nrow['target']??'')==='rome:it' && ($nrow['status']??'')==='queued', json_encode($nrow));
dcheck('newsletter-payload', ($np['edition']??'')==='rome' && ($np['language']??'')==='it' && ($np['stories']??[])===[$published]);

// 7. Edition newsletter signup needs explicit consent and stores the edition/language.
delete_option('bd_newsletter_subscribers');
$no=bd_newsletter_signup('reader@example.invalid','rome','it',false);
dcheck('newsletter-consent-required', ($no['error']??'')==='consent_required');
$yes=bd_newsletter_signup('reader@example.invalid','rome','it',true);
dcheck('newsletter-signup-stores-edition', ($yes['ok']??false)===true && ($yes['edition']??'')==='rome' && ($yes['language']??'')==='it' && ($yes['duplicate']??true)===false, json_encode($yes));
$dup=bd_newsletter_signup('reader@example.invalid','rome','it',true);
dcheck('newsletter-signup-idempotent', ($dup['ok']??false)===true && ($dup['duplicate']??false)===true);
$subs=get_option('bd_newsletter_subscribers',[]);
dcheck('newsletter-subscriber-saved', is_array($subs)&&isset($subs['reader@example.invalid'])&&($subs['reader@example.invalid']['status']??'')==='subscribed');
dcheck('newsletter-bad-desk', (bd_newsletter_signup('reader2@example.invalid','no-such-desk','it',true)['error']??'')==='no_desk');
dcheck('newsletter-shortcode', shortcode_exists('bd_newsletter_signup') && str_contains(do_shortcode('[bd_newsletter_signup edition="rome" language="it"]'),'name="consent"'));
delete_option('bd_newsletter_subscribers');

// 7. The suppression list is not copied into the payload; the sender filters by table status.
$old=get_option('bd_newsletter_suppression',null);
update_option('bd_newsletter_suppression',['blocked@example.invalid'=>1],false);
$sid=bd_queue_newsletter('rome','it',[$published]);
$madeJobs[]=$sid;
$srow=$sid?$wpdb->get_row($wpdb->prepare("SELECT * FROM $jobs WHERE id=%d",$sid),ARRAY_A):[];
$sp=json_decode((string)($srow['payload']??''),true)?:[];
dcheck('newsletter-no-suppression-payload', !array_key_exists('suppressed',$sp) && !str_contains((string)($srow['payload']??''),'blocked@example.invalid'), json_encode($sp));
dcheck('newsletter-payload-start', ($sp['after_id']??null)===0, json_encode($sp));
if($old===null) delete_option('bd_newsletter_suppression'); else update_option('bd_newsletter_suppression',$old,false);

// Clean up what this test made.
foreach(array_filter($madeJobs) as $id) $wpdb->delete($jobs,['id'=>$id]);

echo "\n".$GLOBALS['d_ok'].' passed, '.$GLOBALS['d_fail']." failed\n";
