<?php
/**
 * Live checks for Blank Desk AI Desk. Run:
 * wp eval-file wp-content/plugins/blank-desk-ai-desk/tests/live-ai-desk.php --allow-root
 * The test creates temporary roles, skills, jobs, audit rows and one story, then removes them.
 */
defined('ABSPATH')||exit;
$GLOBALS['bdai_ok']=0; $GLOBALS['bdai_fail']=0;
function bdai_check(string $name,bool $cond,string $detail=''): void {
    $GLOBALS[$cond?'bdai_ok':'bdai_fail']++;
    echo ($cond?'PASS':'FAIL').' '.$name.($detail!==''?' - '.$detail:'')."\n";
}
function bdai_ai(string $cmd,array $body=[]): array {
    $r=new WP_REST_Request('POST','/blank-desk/v1/ai/'.$cmd);
    $r->set_param('command',$cmd);
    $r->set_header('content-type','application/json');
    $r->set_body(wp_json_encode($body));
    $resp=rest_do_request($r);
    return ['status'=>$resp->get_status(),'data'=>$resp->get_data()];
}
function bdai_webhook(string $body,string $secret,?int $ts=null,?string $sigOverride=null): array {
    $r=new WP_REST_Request('POST','/blank-desk/v1/ai-desk/webhook');
    $r->set_header('content-type','application/json');
    $r->set_header('x-signature',$sigOverride??hash_hmac('sha256',$body,$secret));
    if($ts!==null) $r->set_header('x-timestamp',(string)$ts);
    $r->set_body($body);
    $resp=rest_do_request($r);
    return ['status'=>$resp->get_status(),'data'=>$resp->get_data()];
}

global $wpdb;
$prevUser=get_current_user_id();
$admin=(int)(get_users(['role'=>'administrator','number'=>1,'fields'=>'ID'])[0]??0);
wp_set_current_user($admin);
$stamp=(string)time();
$roleA='test-a-'.$stamp;
$roleB='test-b-'.$stamp;
$rolePub='test-pub-'.$stamp;
$skillKey='test-skill-'.$stamp;
$skillKey2='test-skill2-'.$stamp;
$skillKey3='test-skill3-'.$stamp;
$jobsTable=bd_ai_table('jobs');
$auditTable=bd_ai_table('audit');
$rolesTable=bd_ai_table('roles');
$skillsTable=bd_ai_table('skills');

// Save options we touch.
$oldSettings=get_option('bd_ai_settings',null);
$oldSecret=get_option('bd_ai_webhook_secret',null);
$oldSeen=get_option('bd_ai_webhook_seen',null);

// 1. Plugin, tables and caps.
bdai_check('plugin-active',function_exists('bd_ai_role_save')&&function_exists('bd_ai_job_submit')&&function_exists('bd_ai_audit_write'));
foreach(['roles','skills','jobs','audit'] as $name){
    $t=bd_ai_table($name);
    bdai_check('table-'.$name,(string)$wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s',$t))===$t);
}
$cols=array_map('strval',(array)$wpdb->get_col("DESCRIBE $jobsTable"));
bdai_check('jobs-columns',array_diff(['role_key','skill_key','skill_version','command','payload','state','result','error','policy_reasons','idempotency_key','requested_by','approved_by','approval_note','created_at','updated_at','completed_at'],$cols)===[]);
bdai_check('jobs-idempotency-key-unique',(string)$wpdb->get_var("SHOW INDEX FROM $jobsTable WHERE Key_name='idempotency_key'")!=='');
bdai_check('jobs-role-key-unique',(string)$wpdb->get_var("SHOW INDEX FROM $rolesTable WHERE Key_name='role_key'")!=='');
bdai_check('skills-key-unique',(string)$wpdb->get_var("SHOW INDEX FROM $skillsTable WHERE Key_name='skill_key'")!=='');
bdai_check('audit-columns',array_diff(['created_at','actor_type','actor_id','role_key','skill_key','job_id','story_id','command','input_hash','input_json','output_json','state','approved_by','reason'],array_map('strval',(array)$wpdb->get_col("DESCRIBE $auditTable")))===[]);
bdai_check('caps-granted',user_can($admin,'bd_manage_ai_desk')&&user_can($admin,'bd_approve_ai')&&user_can($admin,'bd_view_ai_audit'));
$seeded=bd_ai_role_list();
bdai_check('roles-seeded',count($seeded)>=20,'count '.count($seeded));
$seededData=bd_ai_role_get('data-reporter');
bdai_check('roles-daily-default-unlimited',is_array($seededData)&&(int)($seededData['limits']['max_stories_per_day']??-1)===0,'max='.(int)($seededData['limits']['max_stories_per_day']??-1));
$noWildcard=true;
foreach($seeded as $seedRole){
    $cmds=(array)($seedRole['allowed_commands']??[]);
    if($cmds===[]||in_array('*',$cmds,true)) $noWildcard=false;
}
bdai_check('roles-command-allowlists',$noWildcard,'seeded roles have explicit commands');
$reporterRole=bd_ai_role_get('reporter');
bdai_check('roles-reporter-commands',is_array($reporterRole)&&in_array('create-draft',(array)$reporterRole['allowed_commands'],true)&&!in_array('publish-story',(array)$reporterRole['allowed_commands'],true),'reporter allowlist');

// 2. Test story.
$postId=(int)wp_insert_post([
    'post_title'=>'AI Desk live test '.$stamp,
    'post_content'=>'Test body.',
    'post_status'=>'publish',
    'post_type'=>'post',
    'post_name'=>'ai-desk-live-test-'.$stamp,
]);
bdai_check('test-story-created',$postId>0);
update_post_meta($postId,'bd_edition','rome');
update_post_meta($postId,'bd_language','en');

// 3. Role registry.
$roleAOut=bd_ai_role_save([
    'role_key'=>$roleA,'label'=>'Test Role A','level'=>'A','desk'=>'rome',
    'allowed_commands'=>['get-story-importance','set-story-importance'],
    'max_stories_per_day'=>5,'languages'=>['en'],'dry_run_only'=>false,
    'publish_forbidden'=>true,'active'=>true,'policy_version'=>'',
]);
bdai_check('role-save-a',is_array($roleAOut)&&($roleAOut['level']??'')==='A'&&($roleAOut['limits']['max_stories_per_day']??0)===5,'error='.(is_wp_error($roleAOut)?$roleAOut->get_error_message():'none'));
bdai_check('role-commands-normalised',$roleAOut['allowed_commands']===['get-story-importance','set-story-importance']);
$roleAGet=bd_ai_role_get($roleA);
bdai_check('role-get',is_array($roleAGet)&&$roleAGet['desk']==='rome'&&in_array('en',$roleAGet['limits']['languages'],true));
$roleAPartial=bd_ai_role_save(['role_key'=>$roleA,'label'=>'Test Role A Renamed']);
bdai_check('role-partial-keeps-level',is_array($roleAPartial)&&$roleAPartial['label']==='Test Role A Renamed'&&$roleAPartial['level']==='A');
$roleBadLevel=bd_ai_role_save(['role_key'=>$roleA,'level'=>'Z']);
bdai_check('role-bad-level-rejected',is_wp_error($roleBadLevel));
$roleBadKey=bd_ai_role_save(['role_key'=>'Bad Key!','level'=>'A']);
bdai_check('role-bad-key-rejected',is_wp_error($roleBadKey));
$roleBOut=bd_ai_role_save([
    'role_key'=>$roleB,'label'=>'Test Role B','level'=>'B','desk'=>'',
    'allowed_commands'=>['set-story-importance','get-story-importance'],
    'max_stories_per_day'=>10,'languages'=>['en'],'publish_forbidden'=>true,'active'=>true,
]);
bdai_check('role-save-b',is_array($roleBOut)&&($roleBOut['level']??'')==='B');
$rolePubOut=bd_ai_role_save([
    'role_key'=>$rolePub,'label'=>'Test Role Publish','level'=>'A','desk'=>'',
    'allowed_commands'=>['publish-story'],'publish_forbidden'=>false,'active'=>true,
]);
bdai_check('role-save-pub',is_array($rolePubOut)&&($rolePubOut['limits']['publish_forbidden']??true)===false);
$roleList=bd_ai_role_list(['active_only'=>true]);
bdai_check('role-list-filters-active',in_array($roleA,array_map(fn($r)=>$r['role_key'],$roleList),true));

// 4. Skill registry.
$skillOut=bd_ai_skill_save([
    'skill_key'=>$skillKey,'name'=>'Test Skill','description'=>'Reads importance.',
    'role_key'=>$roleA,'allowed_commands'=>['get-story-importance','set-story-importance'],
    'prompt_version'=>'2','source'=>'hermes','active'=>true,
]);
bdai_check('skill-save',is_array($skillOut)&&($skillOut['prompt_version']??'')==='2'&&($skillOut['role_key']??'')===$roleA,'error='.(is_wp_error($skillOut)?$skillOut->get_error_message():'none'));
$sync=bd_ai_skills_sync([
    ['skill_key'=>$skillKey,'name'=>'Test Skill Updated','prompt_version'=>'2'],
    ['skill_key'=>$skillKey2,'name'=>'Second Skill','role_key'=>$roleA,'allowed_commands'=>['get-story-importance'],'prompt_version'=>'1','source'=>'hermes'],
]);
bdai_check('skills-sync-counts',($sync['created']??0)===1&&($sync['updated']??0)===1&&($sync['invalid']??0)===0,json_encode($sync));
bdai_check('skills-sync-updated-name',(bd_ai_skill_get($skillKey)['name']??'')==='Test Skill Updated');
bdai_check('skill-list-role-filter',in_array($skillKey,array_map(fn($s)=>$s['skill_key'],bd_ai_skill_list(['role_key'=>$roleA])),true));

// 5. Policy checks direct.
$pol=bd_ai_policy_check(bd_ai_role_get($roleA)??[],bd_ai_skill_get($skillKey),'get-story-importance',['story_id'=>$postId],['skill_key'=>$skillKey,'skill_version'=>'2']);
bdai_check('policy-safe-a-allowed',($pol['allowed']??false)===true&&($pol['requires_approval']??true)===false,json_encode($pol));
$polNotAllowed=bd_ai_policy_check(bd_ai_role_get($roleA)??[],bd_ai_skill_get($skillKey),'search-stories',[],['skill_key'=>$skillKey,'skill_version'=>'2']);
bdai_check('policy-command-not-allowed',($polNotAllowed['allowed']??true)===false&&in_array('command_not_allowed',$polNotAllowed['reasons'],true));
$polSkillNotAllowed=bd_ai_policy_check(bd_ai_role_get($roleA)??[],bd_ai_skill_get($skillKey2),'set-story-importance',[],['skill_key'=>$skillKey2,'skill_version'=>'1']);
bdai_check('policy-skill-command-not-allowed',in_array('skill_command_not_allowed',$polSkillNotAllowed['reasons'],true));
$polSkillRole=bd_ai_policy_check(bd_ai_role_get($roleA)??[],['skill_key'=>'x','active'=>true,'role_key'=>$roleB,'allowed_commands'=>['*'],'prompt_version'=>'1'],'get-story-importance',[],['skill_key'=>'x','skill_version'=>'1']);
bdai_check('policy-skill-role-mismatch',in_array('skill_role_mismatch',$polSkillRole['reasons'],true));
$polVersion=bd_ai_policy_check(bd_ai_role_get($roleA)??[],bd_ai_skill_get($skillKey),'get-story-importance',[],['skill_key'=>$skillKey,'skill_version'=>'1']);
bdai_check('policy-skill-version-mismatch',in_array('skill_version_mismatch',$polVersion['reasons'],true));
$polSkillMissing=bd_ai_policy_check(bd_ai_role_get($roleA)??[],null,'get-story-importance',[],['skill_key'=>'missing-skill','skill_missing'=>true,'skill_version'=>'1']);
bdai_check('policy-skill-missing',in_array('skill_not_found',$polSkillMissing['reasons'],true));
$polLang=bd_ai_policy_check(bd_ai_role_get($roleA)??[],bd_ai_skill_get($skillKey),'get-story-importance',['language'=>'fr'],['skill_key'=>$skillKey,'skill_version'=>'2']);
bdai_check('policy-language-blocked',in_array('language_not_allowed',$polLang['reasons'],true));
$polPub=bd_ai_policy_check($rolePubOut??[],null,'publish-story',['story_id'=>$postId],[]);
bdai_check('policy-publish-needs-approval',($polPub['allowed']??false)===true&&($polPub['requires_approval']??false)===true&&($polPub['dangerous']??false)===true,json_encode($polPub));
$roleAPub=bd_ai_role_save(['role_key'=>$roleA,'allowed_commands'=>['*'],'publish_forbidden'=>true]);
$polPubBlocked=bd_ai_policy_check($roleAPub,null,'publish-story',['story_id'=>$postId],[]);
bdai_check('policy-publish-forbidden',in_array('publish_forbidden',$polPubBlocked['reasons'],true));
$roleADry=bd_ai_role_save(['role_key'=>$roleA,'allowed_commands'=>['get-story-importance','set-story-importance'],'dry_run_only'=>true]);
$polDry=bd_ai_policy_check($roleADry,null,'get-story-importance',[],[]);
bdai_check('policy-dry-run-only',in_array('dry_run_only',$polDry['reasons'],true));
$roleADryOk=bd_ai_role_save(['role_key'=>$roleA,'dry_run_only'=>false]);
$roleAStale=bd_ai_role_save(['role_key'=>$roleA,'policy_version'=>'old-policy']);
$s=bd_ai_settings(); $s['policy_version']='2026-12-16.2'; update_option('bd_ai_settings',$s,false);
$polStale=bd_ai_policy_check($roleAStale,null,'get-story-importance',[],[]);
bdai_check('policy-stale-policy',in_array('stale_policy',$polStale['reasons'],true));
bd_ai_role_save(['role_key'=>$roleA,'policy_version'=>'']);
if(is_array($oldSettings)) update_option('bd_ai_settings',$oldSettings,false); else delete_option('bd_ai_settings');

// 6. Queue: auto run (level A safe).
$jobAuto=bd_ai_job_submit([
    'role_key'=>$roleA,'skill_key'=>$skillKey,'skill_version'=>'2',
    'command'=>'get-story-importance','params'=>['story_id'=>$postId],
],$admin,'test');
bdai_check('job-auto-submit',is_array($jobAuto)&&is_int($jobAuto['id']??null)&&($jobAuto['state']??'')==='done','state='.(is_wp_error($jobAuto)?$jobAuto->get_error_message():($jobAuto['state']??'?')));
$autoId=is_array($jobAuto)?(int)$jobAuto['id']:0;
bdai_check('job-auto-result',is_array($jobAuto)&&is_array($jobAuto['result']??null)&&(($jobAuto['result']['ok']??false)===true));
$auditDone=bd_ai_audit_list(['job_id'=>$autoId]);
bdai_check('job-auto-audit-row',count($auditDone)>=1&&in_array('done',array_column($auditDone,'state'),true));
bdai_check('job-auto-audit-actor',($auditDone[0]['actor_type']??'')==='ai'&&($auditDone[0]['role_key']??'')===$roleA&&($auditDone[0]['story_id']??0)===$postId);

// Daily limit: set max 1 and submit again -> blocked.
bd_ai_role_save(['role_key'=>$roleA,'max_stories_per_day'=>1]);
$jobLimit=bd_ai_job_submit(['role_key'=>$roleA,'command'=>'get-story-importance','params'=>['story_id'=>$postId]],$admin,'test');
bdai_check('job-daily-limit-blocked',is_array($jobLimit)&&($jobLimit['state']??'')==='blocked'&&in_array('daily_limit',(array)($jobLimit['policy_reasons']??[]),true),json_encode(is_wp_error($jobLimit)?$jobLimit->get_error_message():($jobLimit['policy_reasons']??[])));
bd_ai_role_save(['role_key'=>$roleA,'max_stories_per_day'=>5]);

// Idempotency.
$idemKey='idem-'.$stamp;
$job1=bd_ai_job_submit(['role_key'=>$roleA,'command'=>'get-story-importance','params'=>['story_id'=>$postId],'idempotency_key'=>$idemKey],$admin,'test');
$job2=bd_ai_job_submit(['role_key'=>$roleA,'command'=>'get-story-importance','params'=>['story_id'=>$postId],'idempotency_key'=>$idemKey],$admin,'test');
bdai_check('job-idempotency-reused',is_array($job1)&&is_array($job2)&&empty($job1['reused'])&&!empty($job2['reused'])&&(int)$job1['id']===(int)$job2['id']);
bdai_check('job-idempotency-one-row',(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $jobsTable WHERE idempotency_key=%s",$idemKey))===1);

// 7. Approval flow: reject then approve.
$jobWait=bd_ai_job_submit([
    'role_key'=>$roleB,'command'=>'set-story-importance',
    'params'=>['story_id'=>$postId,'tier'=>'important','score'=>77,'reasons'=>['test reason']],
],$admin,'test');
bdai_check('job-b-awaits-approval',is_array($jobWait)&&($jobWait['state']??'')==='awaiting_approval','state='.(is_wp_error($jobWait)?$jobWait->get_error_message():($jobWait['state']??'?')));
$waitId=is_array($jobWait)?(int)$jobWait['id']:0;
bdai_check('job-b-not-run-yet',(bd_importance_get($postId)['exists']??true)===false);
$diff=bd_ai_job_diff($jobWait);
bdai_check('job-b-diff-has-fields',count($diff)>=2&&in_array('tier',array_column($diff,'field'),true));
$rejected=bd_ai_job_reject($waitId,$admin,'not needed');
bdai_check('job-b-reject',is_array($rejected)&&$rejected['state']==='rejected'&&$rejected['approved_by']===$admin);
bdai_check('job-b-reject-audit',in_array('rejected',array_column(bd_ai_audit_list(['job_id'=>$waitId]),'state'),true));
$jobWait2=bd_ai_job_submit([
    'role_key'=>$roleB,'command'=>'set-story-importance',
    'params'=>['story_id'=>$postId,'tier'=>'important','score'=>77,'reasons'=>['test reason']],
],$admin,'test');
$approveId=is_array($jobWait2)?(int)$jobWait2['id']:0;
bdai_check('job-b-second-waits',($jobWait2['state']??'')==='awaiting_approval');
$approved=bd_ai_job_approve($approveId,$admin,'looks good');
bdai_check('job-b-approve-runs',is_array($approved)&&$approved['state']==='done'&&$approved['approved_by']===$admin&&$approved['approval_note']==='looks good','state='.(is_wp_error($approved)?$approved->get_error_message():($approved['state']??'?')));
$imp=bd_importance_get($postId);
bdai_check('job-b-command-effect',($imp['exists']??false)===true&&$imp['score']===77&&$imp['tier']==='important','score='.$imp['score']);
$appAudit=bd_ai_audit_list(['job_id'=>$approveId]);
$states=array_column($appAudit,'state');
bdai_check('job-b-audit-approved-and-done',in_array('approved',$states,true)&&in_array('done',$states,true)&&count(array_filter($appAudit,fn($r)=>$r['actor_type']==='human'&&$r['approved_by']===$admin))>=1);
bdai_check('job-b-reject-invalid-state',is_wp_error(bd_ai_job_approve($approveId,$admin,'again')));

// 8. Blocked job and unknown role.
$blocked=bd_ai_job_submit(['role_key'=>$roleB,'command'=>'search-stories','params'=>['keywords'=>'test']],$admin,'test');
bdai_check('job-blocked-recorded',is_array($blocked)&&($blocked['state']??'')==='blocked'&&in_array('command_not_allowed',(array)($blocked['policy_reasons']??[]),true));
bdai_check('job-blocked-audit',in_array('blocked',array_column(bd_ai_audit_list(['job_id'=>(int)($blocked['id']??0)]),'state'),true));
$unknown=bd_ai_job_submit(['role_key'=>'no-such-role-'.$stamp,'command'=>'get-story-importance'],$admin,'test');
bdai_check('job-unknown-role-error',is_wp_error($unknown));

// 9. Commands (registry and REST).
if(function_exists('bd_hermes_command_registry')){
    $reg=bd_hermes_command_registry();
    $names=['list-ai-roles','get-ai-role','save-ai-role','list-ai-skills','get-ai-skill','save-ai-skill','sync-ai-skills','list-ai-jobs','get-ai-job','submit-ai-job','approve-ai-job','reject-ai-job','get-ai-audit'];
    $missing=array_values(array_diff($names,array_keys($reg)));
    bdai_check('commands-registered',$missing===[] ,'missing '.implode(',',$missing));
    bdai_check('command-abilities',$reg['list-ai-roles']['ability']==='ai:read'&&$reg['save-ai-role']['ability']==='ai:write'&&$reg['approve-ai-job']['ability']==='ai:approve');
    $r=bdai_ai('list-ai-roles',['active_only'=>true]);
    bdai_check('rest-list-roles',($r['status']??0)===200&&count((array)($r['data']['result']['roles']??[]))>=20,'status '.($r['status']??'?'));
    $r=bdai_ai('get-ai-role',['role_key'=>$roleA]);
    bdai_check('rest-get-role',($r['status']??0)===200&&($r['data']['result']['role']['role_key']??'')===$roleA);
    $r=bdai_ai('save-ai-role',['role_key'=>$roleB,'label'=>'Test Role B REST']);
    bdai_check('rest-save-role',($r['status']??0)===200&&($r['data']['result']['role']['label']??'')==='Test Role B REST');
    $r=bdai_ai('get-ai-skill',['skill_key'=>$skillKey]);
    bdai_check('rest-get-skill',($r['status']??0)===200&&($r['data']['result']['skill']['prompt_version']??'')==='2');
    $r=bdai_ai('save-ai-skill',['skill_key'=>$skillKey3,'name'=>'Third Skill','role_key'=>$roleA,'allowed_commands'=>['get-story-importance'],'prompt_version'=>'1']);
    bdai_check('rest-save-skill',($r['status']??0)===200&&($r['data']['result']['skill']['skill_key']??'')===$skillKey3);
    $r=bdai_ai('sync-ai-skills',['skills'=>[['skill_key'=>$skillKey3,'prompt_version'=>'3']]]);
    bdai_check('rest-sync-skills',($r['status']??0)===200&&($r['data']['result']['updated']??0)===1&&($r['data']['result']['invalid']??1)===0);
    $r=bdai_ai('submit-ai-job',['role_key'=>$roleA,'target_command'=>'get-story-importance','params'=>['story_id'=>$postId]]);
    bdai_check('rest-submit-job',($r['status']??0)===200&&($r['data']['result']['state']??'')==='done','status '.($r['status']??'?').' '.(is_array($r['data']['result']['job']['policy_reasons']??null)?json_encode($r['data']['result']['job']['policy_reasons']):'').' role='.json_encode(bd_ai_role_get($roleA)['allowed_commands']??null).' cmd='.json_encode($r['data']['result']['job']['command']??null));
    $r=bdai_ai('get-ai-job',['job_id'=>$autoId]);
    bdai_check('rest-get-job',($r['status']??0)===200&&($r['data']['result']['job']['id']??0)===$autoId);
    $r=bdai_ai('list-ai-jobs',['state'=>'blocked','limit'=>20]);
    bdai_check('rest-list-jobs',($r['status']??0)===200&&in_array($blocked['id']??-1,array_map(fn($j)=>(int)$j['id'],(array)($r['data']['result']['jobs']??[])),true));
    $r=bdai_ai('get-ai-audit',['job_id'=>$approveId,'limit'=>20]);
    $auditRows=(array)($r['data']['result']['rows']??[]);
    bdai_check('rest-get-audit',($r['status']??0)===200&&count($auditRows)>=2,'status '.($r['status']??'?').' rows '.count($auditRows).' job '.$approveId);
    // REST approve on a fresh awaiting job.
    $wait3=bd_ai_job_submit(['role_key'=>$roleB,'command'=>'set-story-importance','params'=>['story_id'=>$postId,'score'=>55]],$admin,'test');
    $r=bdai_ai('approve-ai-job',['job_id'=>(int)($wait3['id']??0),'note'=>'rest approve']);
    bdai_check('rest-approve-job',($r['status']??0)===200&&($r['data']['result']['state']??'')==='done','status '.($r['status']??'?'));
} else {
    bdai_check('commands-registered',false,'automation plugin not active');
}

// 10. Hermes bridge: webhook, replay, bad signature, timestamp, GET routes.
update_option('bd_ai_webhook_secret','test-secret-'.$stamp,false);
delete_option('bd_ai_webhook_seen');
$hookBody=wp_json_encode([
    'action'=>'submit','role'=>$roleA,'skill'=>$skillKey,'skill_version'=>'2',
    'command'=>'get-story-importance','params'=>['story_id'=>$postId],
    'idempotency_key'=>'hook-'.$stamp,
]);
$ts=time();
$hook1=bdai_webhook($hookBody,'test-secret-'.$stamp,$ts);
bdai_check('webhook-submit',($hook1['status']??0)===200&&($hook1['data']['ok']??false)===true&&($hook1['data']['state']??'')==='done','status '.($hook1['status']??'?').' '.json_encode($hook1['data']));
$hookId=(int)($hook1['data']['job']['id']??0);
$hookReplay=bdai_webhook($hookBody,'test-secret-'.$stamp,$ts);
bdai_check('webhook-replay',($hookReplay['status']??0)===200&&($hookReplay['data']['replay']??false)===true);
$hookBad=bdai_webhook(wp_json_encode(['role'=>$roleA,'command'=>'get-story-importance','params'=>['story_id'=>$postId]]),'wrong-secret',$ts);
bdai_check('webhook-bad-signature',($hookBad['status']??0)===401,'status '.($hookBad['status']??'?'));
$hookOld=bdai_webhook($hookBody,'test-secret-'.$stamp,time()-600);
bdai_check('webhook-old-timestamp',($hookOld['status']??0)===401,'status '.($hookOld['status']??'?'));
$hookBlockedBody=wp_json_encode(['role'=>$roleB,'command'=>'search-stories','params'=>['keywords'=>'x'],'idempotency_key'=>'hook-blocked-'.$stamp]);
$hookBlocked=bdai_webhook($hookBlockedBody,'test-secret-'.$stamp,time());
bdai_check('webhook-blocked-job',($hookBlocked['status']??0)===200&&($hookBlocked['data']['blocked']??false)===true&&($hookBlocked['data']['state']??'')==='blocked');
$r=new WP_REST_Request('GET','/blank-desk/v1/ai-desk/jobs/'.$hookId);
$resp=rest_do_request($r);
bdai_check('rest-bridge-job-get',$resp->get_status()===200&&(int)($resp->get_data()['job']['id']??0)===$hookId,'status '.$resp->get_status());
$r=new WP_REST_Request('GET','/blank-desk/v1/ai-desk/roles');
$resp=rest_do_request($r);
$roleKeys=array_map(fn($x)=>$x['role_key'],(array)($resp->get_data()['roles']??[]));
bdai_check('rest-bridge-roles-get',$resp->get_status()===200&&in_array($roleA,$roleKeys,true),'status '.$resp->get_status());
$r=new WP_REST_Request('GET','/blank-desk/v1/ai-desk/skills');
$resp=rest_do_request($r);
$skillKeys=array_map(fn($x)=>$x['skill_key'],(array)($resp->get_data()['skills']??[]));
bdai_check('rest-bridge-skills-get',$resp->get_status()===200&&in_array($skillKey,$skillKeys,true),'status '.$resp->get_status());

// 11. Admin hooks.
bdai_check('admin-hooks',has_action('admin_menu','bd_ai_admin_menu')!==false&&has_action('admin_post_bd_ai_save_role','bd_ai_handle_save_role')!==false&&has_action('admin_post_bd_ai_job_action','bd_ai_handle_job_action')!==false);

// Cleanup.
$roleKeysAll=[$roleA,$roleB,$rolePub];
$skillKeysAll=[$skillKey,$skillKey2,$skillKey3];
$inRoles=implode(',',array_fill(0,count($roleKeysAll),'%s'));
$inSkills=implode(',',array_fill(0,count($skillKeysAll),'%s'));
$wpdb->query($wpdb->prepare("DELETE FROM $jobsTable WHERE role_key IN ($inRoles)",...$roleKeysAll));
$wpdb->query($wpdb->prepare("DELETE FROM $auditTable WHERE role_key IN ($inRoles)",...$roleKeysAll));
$wpdb->query($wpdb->prepare("DELETE FROM $rolesTable WHERE role_key IN ($inRoles)",...$roleKeysAll));
$wpdb->query($wpdb->prepare("DELETE FROM $skillsTable WHERE skill_key IN ($inSkills)",...$skillKeysAll));
wp_delete_post($postId,true);
if($oldSettings===null) delete_option('bd_ai_settings'); else update_option('bd_ai_settings',$oldSettings,false);
if($oldSecret===null) delete_option('bd_ai_webhook_secret'); else update_option('bd_ai_webhook_secret',$oldSecret,false);
if($oldSeen===null) delete_option('bd_ai_webhook_seen'); else update_option('bd_ai_webhook_seen',$oldSeen,false);
wp_set_current_user($prevUser);
echo "\nAI DESK: {$GLOBALS['bdai_ok']} passed, {$GLOBALS['bdai_fail']} failed\n";
