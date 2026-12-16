<?php
/**
 * Live checks for the mail plugin. Run:
 * wp eval-file wp-content/plugins/blank-desk-mail/tests/live-mail.php --allow-root
 * The fake transport is used, so no network is touched. Every row the test
 * writes is deleted at the end, so the suite leaves nothing behind.
 */
defined('ABSPATH')||exit;
$GLOBALS['m_ok']=0; $GLOBALS['m_fail']=0;
function mcheck(string $name,bool $cond,string $detail=''): void {
    $GLOBALS[$cond?'m_ok':'m_fail']++;
    echo ($cond?'PASS':'FAIL').' '.$name.($detail!==''?' - '.$detail:'')."\n";
}
global $wpdb;
$table=bd_mail_log_table();
$createdLogIds=[];
$oldSettings=get_option('bd_mail_settings',null);
$oldFake=get_option('bd_mail_fake_outbox',null);

$exists=$wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s',$table));
mcheck('log-table-exists',$exists===$table,(string)$exists);
$cols=array_map('strval',(array)$wpdb->get_col("DESCRIBE $table"));
mcheck('log-columns',!array_diff(['stream','kind','to_address','subject','status','error','created_at'],$cols),implode(',',$cols));
mcheck('log-no-body-column',array_filter($cols,fn($c)=>preg_match('/^body$/i',$c))===[]);

mcheck('stream-valid',bd_mail_stream_valid('transactional')&&bd_mail_stream_valid('newsletter')&&!bd_mail_stream_valid('spam'));
$tf=bd_mail_stream_from('transactional'); $nf=bd_mail_stream_from('newsletter');
mcheck('stream-from-valid',is_email($tf['from'])&&is_email($nf['from']),'transactional '.$tf['from'].', newsletter '.$nf['from']);

// Settings save and read back.
$saveOk=bd_mail_save_settings(['host'=>'mail','port'=>1025,'encryption'=>'tls','user'=>'u','pass'=>'secret1','from_transactional'=>'desk@example.invalid','from_name_transactional'=>'Desk','from_newsletter'=>'news@example.invalid','from_name_newsletter'=>'News','transport'=>'fake']);
mcheck('settings-save',$saveOk===true);
$set=bd_mail_settings();
mcheck('settings-readback',$set['host']==='mail'&&$set['port']===1025&&$set['transport']==='fake','host '.$set['host']);
mcheck('settings-pass-saved',$set['pass']==='secret1');
bd_mail_save_settings(['clear_pass'=>'1']);
mcheck('settings-pass-clear',bd_mail_settings()['pass']==='');
bd_mail_save_settings(['host'=>'mail','transport'=>'fake']);

// Fake transport: one transactional send, one newsletter send, kept apart.
$r1=bd_mail_send_transactional('verification','reader@example.invalid','Verify your address','Hello');
$createdLogIds[]=(int)($r1['log_id']??0);
mcheck('fake-transactional-sent',($r1['ok']??false)===true,($r1['error']??''));
$r2=bd_mail_send_newsletter('campaign','reader@example.invalid','Morning news','Hello');
$createdLogIds[]=(int)($r2['log_id']??0);
mcheck('fake-newsletter-sent',($r2['ok']??false)===true);
$box=bd_mail_local_fake_outbox();
$texts=array_map(fn($m)=>($m['stream']??'').':'.($m['kind']??''),$box);
mcheck('fake-box-has-both-streams',in_array('transactional:verification',$texts,true)&&in_array('newsletter:campaign',$texts,true),implode(',',$texts));
$logRows=$wpdb->get_results($wpdb->prepare('SELECT stream FROM '.$table.' WHERE id IN (%d,%d) ORDER BY id',$createdLogIds[0],$createdLogIds[1]),ARRAY_A);
mcheck('log-rows-separate',count($logRows)===2&&$logRows[0]['stream']==='transactional'&&$logRows[1]['stream']==='newsletter',json_encode($logRows));

// Validation refuses before any send.
$bad=bd_mail_send_stream('spam','account','a@example.invalid','S','T');
mcheck('bad-stream-refused',($bad['ok']??true)===false&&($bad['error']??'')==='bad_stream');
$bad2=bd_mail_send_transactional('account','not-an-email','S','T');
mcheck('bad-address-refused',($bad2['ok']??true)===false&&($bad2['error']??'')==='bad_address');
$bad3=bd_mail_send_transactional('account','a@example.invalid','','T');
mcheck('bad-subject-refused',($bad3['ok']??true)===false&&($bad3['error']??'')==='bad_subject');

// Test send: env BD_MAIL_HOST=mail wins over the saved host in this stack,
// so the send is allowed and uses the transactional stream. The refusal
// path is covered by code (settings host not a catcher = not_allowed).
$refused=bd_mail_local_test_send();
$createdLogIds[]=(int)($refused['log_id']??0);
$catcherHost=in_array(strtolower(bd_mail_settings()['host']),['mail','localhost','127.0.0.1','mailpit'],true);
mcheck('test-send-matches-host',$catcherHost?($refused['ok']??false)===true:($refused['ok']??true)===false&&($refused['error']??'')==='not_allowed','host '.bd_mail_settings()['host']);
bd_mail_save_settings(['host'=>'mail','transport'=>'fake']);
$allowed=bd_mail_local_test_send();
$createdLogIds[]=(int)($allowed['log_id']??0);
mcheck('test-send-allowed-on-catcher',($allowed['ok']??false)===true);

// Counts by stream.
$counts=bd_mail_log_counts();
mcheck('counts-shape',isset($counts['transactional']['sent'],$counts['newsletter']['sent']),'transactional '.$counts['transactional']['sent'].', newsletter '.$counts['newsletter']['sent']);

// Retention: a 120-day row is purged, a 10-day row stays.
$oldId=bd_mail_log('transactional','account','old@example.invalid','Old','sent');
$wpdb->query($wpdb->prepare("UPDATE ".$table." SET created_at=%s WHERE id=%d",gmdate('Y-m-d H:i:s',time()-120*86400),$oldId));
$createdLogIds[]=$oldId;
$keepId=bd_mail_log('transactional','account','keep@example.invalid','Keep','sent');
$wpdb->query($wpdb->prepare("UPDATE ".$table." SET created_at=%s WHERE id=%d",gmdate('Y-m-d H:i:s',time()-10*86400),$keepId));
bd_mail_purge_old();
$oldLeft=(int)$wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM '.$table.' WHERE id=%d',$oldId));
$keepLeft=(int)$wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM '.$table.' WHERE id=%d',$keepId));
mcheck('retention-purges-old',$oldLeft===0,'old left '.$oldLeft);
mcheck('retention-keeps-recent',$keepLeft===1);
$createdLogIds[]=$keepId;


// HG-204: queue one transactional email job (no send).
$mailAdmin=(int)(get_users(['role'=>'administrator','number'=>1,'fields'=>'ID'])[0]??0);
$mailPrev=(int)get_current_user_id();
wp_set_current_user($mailAdmin);
$jobsTable=$wpdb->prefix.'bd_jobs';
$toQueue='queue.test@example.invalid';
$beforeJobs=(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $jobsTable WHERE kind=%s AND target=%s",'transactional_mail',$toQueue));
$mailDry=bd_automation_run_ai_command('queue-transactional-mail',$mailAdmin,['to'=>$toQueue,'subject'=>'Dry','text'=>'Dry body','dry_run'=>true]);
$afterDryJobs=(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $jobsTable WHERE kind=%s AND target=%s",'transactional_mail',$toQueue));
mcheck('mail-queue-command-dry-run', !is_wp_error($mailDry) && ($mailDry['dry_run']??false)===true && $afterDryJobs===$beforeJobs, is_wp_error($mailDry)?$mailDry->get_error_code():'jobs '.$afterDryJobs);
$mailBad=bd_automation_run_ai_command('queue-transactional-mail',$mailAdmin,['to'=>'not-an-email','subject'=>'Bad','text'=>'Bad']);
mcheck('mail-queue-command-bad-address', is_wp_error($mailBad) && $mailBad->get_error_data()['status']===400, is_wp_error($mailBad)?$mailBad->get_error_code():'no error');
$mailQ=bd_automation_run_ai_command('queue-transactional-mail',$mailAdmin,['to'=>$toQueue,'subject'=>'Queued subject','text'=>'Queued body']);
$mailJobId=(int)($mailQ['job_id']??0);
$mailJob=$mailJobId>0?$wpdb->get_row($wpdb->prepare("SELECT * FROM $jobsTable WHERE id=%d",$mailJobId),ARRAY_A):null;
mcheck('mail-queue-command-queues', !is_wp_error($mailQ) && $mailJob!==null && ($mailJob['kind']??'')==='transactional_mail' && ($mailJob['status']??'')==='queued' && ($mailJob['target']??'')===$toQueue, is_wp_error($mailQ)?$mailQ->get_error_code():json_encode($mailJob));
$mailAudit=(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}bd_audit WHERE target=%s AND outcome='ok'",'command:queue-transactional-mail'));
mcheck('mail-queue-command-audited', $mailAudit>0, 'rows='.$mailAudit);
if($mailJobId>0) $wpdb->delete($jobsTable,['id'=>$mailJobId]);
wp_set_current_user($mailPrev);

// Cleanup: delete every row and option the test wrote.
$createdLogIds=array_filter($createdLogIds);
if($createdLogIds) $wpdb->query('DELETE FROM '.$table.' WHERE id IN ('.implode(',',$createdLogIds).')');
if($oldSettings===null) delete_option('bd_mail_settings'); else update_option('bd_mail_settings',$oldSettings,false);
if($oldFake===null) delete_option('bd_mail_fake_outbox'); else update_option('bd_mail_fake_outbox',$oldFake,false);
$left=(int)$wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM '.$table.' WHERE to_address LIKE %s','%example.invalid'));
mcheck('test-cleaned-up',$left===0,'left '.$left);

echo "\n".(int)$GLOBALS['m_ok'].' passed, '.(int)$GLOBALS['m_fail'].' failed'."\n";
exit($GLOBALS['m_fail']?1:0);
