<?php
/**
 * Live checks for the /ai command route (AI-001).
 * The route must run the mapped command, keep the same permission check as the typed
 * route, write one audit row per call, and never publish on its own.
 *
 * Run inside the stack:
 *   wp eval-file wp-content/plugins/blank-desk-automation/tests/live-ai.php
 */
global $wpdb;
$GLOBALS['a_ok']=0; $GLOBALS['a_fail']=0;
function acheck(string $name,bool $pass,string $detail=''): void {
    if($pass){ $GLOBALS['a_ok']++; echo "PASS $name\n"; }
    else { $GLOBALS['a_fail']++; echo "FAIL $name $detail\n"; }
}
/** Call the AI route over the registered route, so permissions and args run for real. */
function aai(string $cmd,?array $body=null): array {
    $r=new WP_REST_Request('POST','/blank-desk/v1/ai/'.$cmd);
    $r->set_param('command',$cmd);
    if($body!==null){ $r->set_header('content-type','application/json'); $r->set_body(wp_json_encode($body)); }
    $resp=rest_do_request($r);
    return ['status'=>$resp->get_status(),'data'=>$resp->get_data()];
}
$audit=$wpdb->prefix.'bd_audit';
$admin=(int)get_users(['role'=>'administrator','number'=>1,'fields'=>'ID'])[0];
$editions=get_option('bd_editions',[]); $first=is_array($editions)?(array_values($editions)[0]??[]):[];
$ed=(string)($first['code']??'rome'); $langs=array_keys((array)($first['languages']??[])); $lang=(string)($langs[0]??'it');
$sections=get_option('bd_sections',[]); $sCodes=is_array($sections)?array_keys($sections):[]; $section=(string)($sCodes[0]??'economy');
$stamp=(string)time();

wp_set_current_user($admin);

// 1. An unknown command is refused and never reaches PHP.
$out=aai('run-any-code',['php'=>'echo 1;']);
acheck('ai-unknown-command-404', $out['status']===404 && ($out['data']['code']??'')==='bd_unknown_command', json_encode($out['data']));

// 2. search-stories really runs the search handler.
$out=aai('search-stories',['edition'=>$ed]);
acheck('ai-search-executes', $out['status']===200 && ($out['data']['executed']??false)===true && is_array($out['data']['result']['items']??null), json_encode($out['data']));

// 3. create-draft really creates a draft.
$out=aai('create-draft',['edition'=>$ed,'language'=>$lang,'primary_section'=>$section,'title'=>'AI draft '.$stamp,'lead'=>'Made by the AI route.']);
$newId=(int)($out['data']['result']['id']??0);
acheck('ai-create-draft-creates', $out['status']===200 && $newId>0 && get_post_status($newId)==='draft', json_encode($out['data']));
$rows=(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $audit WHERE target=%s AND action=%s AND outcome='ok'",'ai:create-draft','ai:create'));
acheck('ai-create-audit-row', $rows>0, 'rows='.$rows);

// 4. A bad payload returns the handler's own 400, not a new error type.
$out=aai('create-draft',['title'=>'no desk fields']);
acheck('ai-create-draft-bad-request-400', $out['status']===400 && ($out['data']['code']??'')==='bd_bad_request', json_encode($out['data']));

// 5. propose-revision runs the revise handler on the id from the body.
$before=(int)get_post_meta($newId,'bd_revision',true);
$out=aai('propose-revision',['id'=>$newId,'title'=>'AI draft '.$stamp.' v2']);
$after=(int)get_post_meta($newId,'bd_revision',true);
acheck('ai-revise-executes', $out['status']===200 && $after>$before && get_the_title($newId)==='AI draft '.$stamp.' v2', json_encode($out['data']));

// 6. A stale revision is refused by the same 409 the typed route gives.
$out=aai('propose-revision',['id'=>$newId,'expected_revision'=>0,'title'=>'stale']);
acheck('ai-revise-stale-409', $out['status']===409 && ($out['data']['code']??'')==='bd_conflict', json_encode($out['data']));

// 7. bulk-approve returns a plan and does not approve.
$out=aai('bulk-approve',['ids'=>[$newId]]);
$jobId=(int)($out['data']['result']['job_id']??0);
$jobStatus=$jobId?$wpdb->get_var($wpdb->prepare("SELECT status FROM {$wpdb->prefix}bd_jobs WHERE id=%d",$jobId)):'';
acheck('ai-bulk-approve-plans-only', $out['status']===200 && $jobId>0 && $jobStatus==='planned' && get_post_status($newId)==='draft', json_encode(['status'=>$jobStatus,'post'=>get_post_status($newId)]));

// 8. bulk-publish becomes a publish plan, never a publish.
$out=aai('bulk-publish',['ids'=>[$newId]]);
acheck('ai-bulk-publish-action', $out['status']===200 && ($out['data']['result']['action']??'')==='publish' && get_post_status($newId)==='draft', json_encode($out['data']['result']['action']??null));

// 9. plan-front-page reads the plan and saves nothing.
$before=bd_front_page_ids();
$out=aai('plan-front-page',['ids'=>[$newId]]);
$after=bd_front_page_ids();
acheck('ai-front-page-plan', $out['status']===200 && ($out['data']['result']['current']??null)===$before && $after===$before && in_array('not published',array_column((array)($out['data']['result']['denied']??[]),'reason'),true), json_encode($out['data']['result']));
$out=aai('plan-front-page',[]);
acheck('ai-front-page-ids-required', $out['status']===400 && ($out['data']['code']??'')==='bd_bad_request', json_encode($out['data']));

// 10. A user with no desk cannot write through the AI route.
$reader=(int)wp_insert_user(['user_login'=>'ai.reader.'.$stamp,'user_email'=>"ai.$stamp@example.invalid",'user_pass'=>wp_generate_password(24,true,true),'role'=>'subscriber']);
wp_set_current_user($reader);
$out=aai('create-draft',['edition'=>$ed,'language'=>$lang,'primary_section'=>$section,'title'=>'not allowed']);
$made=(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type='bd_story' AND post_title=%s",'not allowed'));
acheck('ai-no-desk-403', $out['status']===403 && $made===0, json_encode($out['data']).' stories='.$made);
wp_delete_user($reader);

// 11. Anonymous callers are refused by the route permission check.
wp_set_current_user(0);
$out=aai('search-stories',[]);
acheck('ai-anonymous-401', $out['status']===401, (string)$out['status']);

// 12. A failed command still writes an audit row, so a failure is visible.
wp_set_current_user($admin);
$out=aai('propose-revision',['id'=>999999,'title'=>'gone']);
$rows=(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $audit WHERE target=%s AND action=%s AND outcome='error'",'ai:propose-revision','ai:revise'));
acheck('ai-error-audited', $out['status']===404 && $rows>0, json_encode($out['data']).' rows='.$rows);

// 13. The old alias note is gone: the route runs code now.
$out=aai('search-stories',[]);
acheck('ai-result-has-no-alias-note', $out['status']===200 && !isset($out['data']['note']), json_encode(array_keys((array)$out['data'])));

// 14. A body field reaches the handler with no copy step: the filter must bite.
$out=aai('search-stories',['keywords'=>'zz-no-such-story-'.$stamp]);
acheck('ai-body-field-filters', $out['status']===200 && ($out['data']['result']['items']??null)===[] , json_encode($out['data']['result']??null));

// 15. The response carries the command, the typed route and the result, and nothing else.
$out=aai('search-stories',['limit'=>1]);
$keys=array_keys((array)$out['data']);
acheck('ai-response-shape', $out['status']===200 && $keys===['command','maps_to','executed','result'], json_encode($keys));

// 16. The command name wins over a body action: bulk-publish plans a publish.
$out=aai('bulk-publish',['ids'=>[$newId],'action'=>'approve']);
acheck('ai-command-name-beats-body-action', $out['status']===200 && ($out['data']['result']['action']??'')==='publish' && get_post_status($newId)==='draft', json_encode($out['data']['result']['action']??null));

// 17. A service identity with no desk right cannot write through the route.
$svc=(int)wp_insert_user(['user_login'=>'ai.hermes.'.$stamp,'user_email'=>"ai.hermes.$stamp@example.invalid",'user_pass'=>wp_generate_password(24,true,true),'role'=>'subscriber']);
$wpdb->replace($wpdb->prefix.'bd_memberships',['user_id'=>$svc,'edition'=>'global','role'=>'hermes','languages'=>wp_json_encode([]),'sections'=>wp_json_encode([])]);
wp_set_current_user($svc);
$out=aai('create-draft',['edition'=>$ed,'language'=>$lang,'primary_section'=>$section,'title'=>'hermes write']);
$made=(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type='bd_story' AND post_title=%s",'hermes write'));
acheck('ai-service-identity-cannot-write', $out['status']===403 && $made===0, json_encode($out['data']).' stories='.$made);
$out=aai('search-stories',[]);
acheck('ai-service-identity-can-read', $out['status']===200 && isset($out['data']['result']['items']), (string)$out['status']);
wp_set_current_user($admin);
$wpdb->delete($wpdb->prefix.'bd_memberships',['user_id'=>$svc]); wp_delete_user($svc);

// Clean up the story this test made.
if($newId>0) wp_delete_post($newId,true);

echo "\n".$GLOBALS['a_ok'].' passed, '.$GLOBALS['a_fail']." failed\n";
