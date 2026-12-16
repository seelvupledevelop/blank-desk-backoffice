<?php
/**
 * Live checks for JobDesk. Run:
 * wp eval-file wp-content/plugins/blank-desk-scheduler/tests/live-jobdesk.php --allow-root
 * Every row and post the test writes is deleted at the end.
 */
defined('ABSPATH')||exit;
$GLOBALS['j_ok']=0; $GLOBALS['j_fail']=0;
function jcheck(string $name,bool $cond,string $detail=''): void {
    $GLOBALS[$cond?'j_ok':'j_fail']++;
    echo ($cond?'PASS':'FAIL').' '.$name.($detail!==''?' - '.$detail:'')."\n";
}
global $wpdb;
$table=bd_sched_table();
$admin=get_users(['role'=>'administrator','number'=>1]);
$adminId=$admin? (int)$admin[0]->ID : 0;
$oldUser=get_current_user_id();
$posts=[];

$exists=(string)$wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s',$table));
jcheck('table-exists',$exists===$table,$exists);
$cols=array_map('strval',(array)$wpdb->get_col("DESCRIBE $table"));
$need=['item_key','kind','target','payload','status','attempts','max_attempts','as_action_id','outcome','last_error','next_run_at','created_at','updated_at'];
jcheck('table-columns',!array_diff($need,$cols),implode(',',$cols));
jcheck('unique-item-key',(string)$wpdb->get_var("SHOW INDEX FROM $table WHERE Key_name='item_key'")!=='');
jcheck('runner-flag',is_string(bd_sched_health()['runner']));

// --- Authorization ---
wp_set_current_user(0);
jcheck('guest-refused',bd_sched_can_enqueue('publish_story',['actor'=>'user'])===false);
$r=bd_sched_enqueue('publish_story',['story_id'=>1],['key'=>'jdtest:guest','actor'=>'user']);
jcheck('guest-enqueue-refused',($r['ok']??true)===false&&($r['error']??'')==='not_allowed'&&(int)$r['id']===0);
jcheck('system-allowed-in-cli',bd_sched_can_enqueue('publish_story',['actor'=>'system'])===true);
wp_set_current_user($adminId);
jcheck('admin-allowed',bd_sched_can_enqueue('publish_story',['actor'=>'user'])===true&&bd_sched_can_enqueue('provider_work',['actor'=>'user'])===true);
$sub=get_users(['role'=>'subscriber','number'=>1]);
if($sub){
    wp_set_current_user((int)$sub[0]->ID);
    jcheck('subscriber-refused-publish',bd_sched_can_enqueue('publish_story',['actor'=>'user'])===false);
    jcheck('subscriber-refused-provider',bd_sched_can_enqueue('provider_work',['actor'=>'user'])===false);
    wp_set_current_user($adminId);
} else jcheck('subscriber-user-present',false,'no subscriber to test');

// --- Duplicate prevention ---
$e1=bd_sched_enqueue('notification',['to'=>'a@example.invalid','subject'=>'Hello'],['key'=>'jdtest:dup','actor'=>'user','target'=>'a@example.invalid']);
$e2=bd_sched_enqueue('notification',['to'=>'a@example.invalid','subject'=>'Hello'],['key'=>'jdtest:dup','actor'=>'user','target'=>'a@example.invalid']);
$rows=(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $table WHERE item_key=%s",'jdtest:dup'));
jcheck('enqueue-ok',($e1['ok']??false)===true&&($e1['duplicate']??true)===false&&(int)$e1['id']>0);
jcheck('duplicate-returns-same-id',($e2['ok']??false)===true&&($e2['duplicate']??false)===true&&(int)$e2['id']===(int)$e1['id']);
jcheck('duplicate-one-row',$rows===1,'rows '.$rows);
$p=bd_sched_process_item((int)$e1['id']);
jcheck('notification-done',($p['status']??'')==='done'&&str_contains((string)($p['outcome']??''),'notification recorded'));
$p2=bd_sched_process_item((int)$e1['id']);
jcheck('process-not-queued-refused',($p2['ok']??true)===false&&($p2['error']??'')==='not_queued');

// --- Scheduled publishing ---
$pid=(int)wp_insert_post(['post_type'=>'bd_story','post_status'=>'draft','post_title'=>'JobDesk publish test','post_name'=>'jobdesk-publish-test-'.time()]);
$posts[]=$pid;
update_post_meta($pid,'bd_edition','rome'); update_post_meta($pid,'bd_language','it'); update_post_meta($pid,'bd_primary_section','economy'); update_post_meta($pid,'bd_blocks',[]); update_post_meta($pid,'bd_lead','');
if(function_exists('bd_approve')) bd_approve($pid,$adminId);
$sp=bd_sched_enqueue('publish_story',['story_id'=>$pid,'actor'=>$adminId],['key'=>'jdtest:publish:'.$pid,'actor'=>'user','target'=>(string)$pid]);
$rp=bd_sched_process_item((int)$sp['id']);
jcheck('publish-story-done',($rp['status']??'')==='done'&&get_post_status($pid)==='publish','story '.$pid.' '.get_post_status($pid));

// --- Bulk operation with per-item outcome ---
$b1=(int)wp_insert_post(['post_type'=>'bd_story','post_status'=>'draft','post_title'=>'JobDesk bulk 1','post_name'=>'jobdesk-bulk-1-'.time()]);
$b2=(int)wp_insert_post(['post_type'=>'bd_story','post_status'=>'draft','post_title'=>'JobDesk bulk 2','post_name'=>'jobdesk-bulk-2-'.time()]);
$posts[]=$b1; $posts[]=$b2;
foreach([$b1,$b2] as $bx){ update_post_meta($bx,'bd_edition','rome'); update_post_meta($bx,'bd_language','it'); update_post_meta($bx,'bd_primary_section','economy'); update_post_meta($bx,'bd_blocks',[]); update_post_meta($bx,'bd_lead',''); if(function_exists('bd_approve')) bd_approve($bx,$adminId); }
$be=bd_sched_enqueue('bulk',['action'=>'publish','items'=>[$b1,$b2,999999],'actor'=>$adminId],['key'=>'jdtest:bulk:'.time(),'actor'=>'user']);
$br=bd_sched_process_item((int)$be['id']);
$bOut=json_decode((string)($br['outcome']??''),true);
jcheck('bulk-done-with-per-item',($br['status']??'')==='done'&&is_array($bOut)&&(int)($bOut['done']??0)===2&&(int)($bOut['skipped']??0)===1,json_encode($bOut));
jcheck('bulk-published-posts',get_post_status($b1)==='publish'&&get_post_status($b2)==='publish');

// --- Retries with backoff, exhausted => failed ---
add_filter('bd_sched_handlers',function($h){ $h['jdtest_retry']=fn($item)=>['status'=>'failed','outcome'=>'forced failure','error'=>'forced failure']; return $h; });
add_filter('bd_sched_backoff_seconds',fn()=>600);
$re=bd_sched_enqueue('jdtest_retry',['x'=>1],['key'=>'jdtest:retry:'.time(),'actor'=>'user','max_attempts'=>2]);
$rr=bd_sched_process_item((int)$re['id']);
$row=$wpdb->get_row($wpdb->prepare("SELECT * FROM $table WHERE id=%d",(int)$re['id']),ARRAY_A);
jcheck('retry-requeued',($rr['status']??'')==='queued'&&(int)$row['attempts']===1&&str_starts_with((string)$row['outcome'],'retry 1/2'),(string)$row['outcome']);
jcheck('retry-has-future-next-run',strtotime((string)$row['next_run_at'].' UTC')>time()+300,(string)$row['next_run_at']);
$due=bd_sched_run_due(50);
jcheck('run-due-skips-future',$due['processed']===0,'processed '.$due['processed']);
$wpdb->update($table,['next_run_at'=>gmdate('Y-m-d H:i:s',time()-60)],['id'=>(int)$re['id']]);
$rr2=bd_sched_process_item((int)$re['id']);
$row2=$wpdb->get_row($wpdb->prepare("SELECT * FROM $table WHERE id=%d",(int)$re['id']),ARRAY_A);
jcheck('retry-exhausted-failed',($rr2['status']??'')==='failed'&&(int)$row2['attempts']===2&&str_starts_with((string)$row2['outcome'],'failed after 2 attempt(s)'),(string)$row2['outcome']);
jcheck('failed-terminal',bd_sched_process_item((int)$re['id'])['error']==='not_queued');

// --- Provider work: refused without a handler, done with one ---
$pw=bd_sched_enqueue('provider_work',['provider'=>'nostub','task'=>'sync'],['key'=>'jdtest:prov:'.time(),'actor'=>'user']);
$prw=bd_sched_process_item((int)$pw['id']);
jcheck('provider-refused-not-failed',($prw['status']??'')==='refused'&&str_contains((string)($prw['outcome']??''),'refused'),(string)($prw['outcome']??''));
add_filter('bd_sched_provider_handlers',function($m){ $m['testprovider']=fn($item,$p)=>['status'=>'done','outcome'=>'provider ok: '.($p['task']??''),'error'=>'']; return $m; });
$pw2=bd_sched_enqueue('provider_work',['provider'=>'testprovider','task'=>'sync'],['key'=>'jdtest:provok:'.time(),'actor'=>'user']);
$prw2=bd_sched_process_item((int)$pw2['id']);
jcheck('provider-handler-done',($prw2['status']??'')==='done'&&str_contains((string)($prw2['outcome']??''),'provider ok: sync'),(string)($prw2['outcome']??''));

// --- Action Scheduler bridge: when AS exists, it becomes the runner ---
$asReal=function_exists('as_schedule_single_action');
if(!$asReal){
    function as_schedule_single_action($ts,$hook,$args=[],$group='',$unique=false,$priority=10){ $GLOBALS['jdtest_as_calls'][]=[$hook,$args,$group]; return 98765; }
    function as_enqueue_async_action($hook,$args=[],$group='',$unique=false,$priority=10){ return as_schedule_single_action(time(),$hook,$args,$group,$unique,$priority); }
}
jcheck('as-detected',bd_sched_action_scheduler_available()===true);
$ase=bd_sched_enqueue('notification',['to'=>'b@example.invalid','subject'=>'AS'],['key'=>'jdtest:as:'.time(),'actor'=>'user']);
$asIdGot=(int)($ase['as_action_id']??0);
$asTable=$wpdb->prefix.'actionscheduler_actions';
if($asReal){
    jcheck('as-scheduled-id-saved',($ase['ok']??false)===true&&$asIdGot>0,'real as '.$asIdGot);
    $asAct=$wpdb->get_row($wpdb->prepare("SELECT action_id,hook,status FROM {$asTable} WHERE action_id=%d",$asIdGot),ARRAY_A);
    jcheck('as-hook-correct',(bool)$asAct&&$asAct['hook']==='bd_sched_process_item','hook '.($asAct['hook']??'missing'));
    $asRow=$wpdb->get_row($wpdb->prepare("SELECT * FROM $table WHERE id=%d",(int)$ase['id']),ARRAY_A);
    jcheck('as-id-in-row',(int)$asRow['as_action_id']===$asIdGot);
    $due2=bd_sched_run_due(50,true);
    $asRow2=$wpdb->get_row($wpdb->prepare("SELECT * FROM $table WHERE id=%d",(int)$ase['id']),ARRAY_A);
    jcheck('own-runner-skips-as-owned',(string)$asRow2['status']==='queued','status '.(string)$asRow2['status']);
    do_action('action_scheduler_run_queue','Single');
    $asRow3=$wpdb->get_row($wpdb->prepare("SELECT * FROM $table WHERE id=%d",(int)$ase['id']),ARRAY_A);
    jcheck('as-callback-processes-item',(string)$asRow3['status']==='done','status '.(string)$asRow3['status'].' outcome '.(string)$asRow3['outcome']);
    $wpdb->delete($asTable,['action_id'=>$asIdGot],['%d']);
    $wpdb->delete($wpdb->prefix.'actionscheduler_logs',['action_id'=>$asIdGot],['%d']);
} else {
    jcheck('as-scheduled-id-saved',($ase['ok']??false)===true&&$asIdGot===98765,'as '.$asIdGot);
    $asCalls=$GLOBALS['jdtest_as_calls']??[];
    jcheck('as-hook-correct',isset($asCalls[0])&&$asCalls[0][0]==='bd_sched_process_item'&&(int)($asCalls[0][1][0]??0)===(int)$ase['id']);
    $asRow=$wpdb->get_row($wpdb->prepare("SELECT * FROM $table WHERE id=%d",(int)$ase['id']),ARRAY_A);
    jcheck('as-id-in-row',(int)$asRow['as_action_id']===98765);
    $due2=bd_sched_run_due(50,true);
    $asRow2=$wpdb->get_row($wpdb->prepare("SELECT * FROM $table WHERE id=%d",(int)$ase['id']),ARRAY_A);
    jcheck('own-runner-skips-as-owned',(string)$asRow2['status']==='queued','status '.(string)$asRow2['status']);
    do_action('bd_sched_process_item',(int)$ase['id']);
    $asRow3=$wpdb->get_row($wpdb->prepare("SELECT * FROM $table WHERE id=%d",(int)$ase['id']),ARRAY_A);
    jcheck('as-callback-processes-item',(string)$asRow3['status']==='done','status '.(string)$asRow3['status']);
}

// --- REST access ---
$routes=array_keys((array)rest_get_server()->get_routes());
$found=false; foreach($routes as $r) if(str_contains((string)$r,'blank-desk/v1/queue/items')) $found=true;
jcheck('rest-route-registered',$found);
wp_set_current_user(0);
$req=new WP_REST_Request('GET','/blank-desk/v1/queue/items');
$g=rest_do_request($req);
jcheck('rest-items-guest-refused',in_array($g->get_status(),[401,403],true),'status '.$g->get_status());
wp_set_current_user($adminId);
$a=rest_do_request(new WP_REST_Request('GET','/blank-desk/v1/queue/items'));
$d=$a->get_data();
jcheck('rest-items-admin-ok',$a->get_status()===200&&isset($d['health']['counts']['done'],$d['items']),'status '.$a->get_status());

// --- Retention ---
$oldKey='jdtest:old:'.time(); $keepKey='jdtest:keep:'.time();
$wpdb->insert($table,['item_key'=>$oldKey,'kind'=>'notification','target'=>'','payload'=>'{}','status'=>'done','attempts'=>1,'max_attempts'=>3,'as_action_id'=>0,'outcome'=>'old','last_error'=>'','next_run_at'=>null,'created_at'=>gmdate('Y-m-d H:i:s',time()-120*86400),'updated_at'=>gmdate('Y-m-d H:i:s',time()-120*86400)]);
$wpdb->insert($table,['item_key'=>$keepKey,'kind'=>'notification','target'=>'','payload'=>'{}','status'=>'done','attempts'=>1,'max_attempts'=>3,'as_action_id'=>0,'outcome'=>'keep','last_error'=>'','next_run_at'=>null,'created_at'=>gmdate('Y-m-d H:i:s',time()-10*86400),'updated_at'=>gmdate('Y-m-d H:i:s',time()-10*86400)]);
bd_sched_purge_old(gmdate('Y-m-d'));
jcheck('retention-purges-old',(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $table WHERE item_key=%s",$oldKey))===0);
jcheck('retention-keeps-recent',(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $table WHERE item_key=%s",$keepKey))===1);
jcheck('uninstall-guarded',is_file(dirname(__DIR__).'/uninstall.php')&&str_contains((string)file_get_contents(dirname(__DIR__).'/uninstall.php'),"defined('WP_UNINSTALL_PLUGIN')"));


// --- Cleanup ---
remove_all_filters('bd_sched_handlers'); remove_all_filters('bd_sched_backoff_seconds'); remove_all_filters('bd_sched_provider_handlers');
foreach($posts as $postId) if($postId>0) wp_delete_post($postId,true);
$wpdb->query("DELETE FROM $table WHERE item_key LIKE 'jdtest:%'");
wp_set_current_user($oldUser);
$left=(int)$wpdb->get_var("SELECT COUNT(*) FROM $table WHERE item_key LIKE 'jdtest:%'");
jcheck('test-cleaned-up',$left===0,'left '.$left);

echo "\n".(int)$GLOBALS['j_ok'].' passed, '.(int)$GLOBALS['j_fail'].' failed'."\n";
exit($GLOBALS['j_fail']?1:0);
