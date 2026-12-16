<?php
/**
 * Live checks for the Blank Desk MCP server.
 * Run: wp eval-file wp-content/plugins/blank-desk-mcp/tests/live-mcp.php --allow-root
 */
global $wpdb;
$GLOBALS['m_ok']=0; $GLOBALS['m_fail']=0;
function mcheck(string $name,bool $cond,string $detail=''): void {
    if($cond){ $GLOBALS['m_ok']++; echo "PASS $name\n"; }
    else { $GLOBALS['m_fail']++; echo "FAIL $name $detail\n"; }
}
/** One JSON-RPC request over the real REST route. */
function mcp_rpc(string $method,array $params=[],string $key='',bool $notify=false): array {
    $body=['jsonrpc'=>'2.0','method'=>$method];
    if(!$notify) $body['id']=1;
    if($params!==[]) $body['params']=$params;
    $r=new WP_REST_Request('POST','/blank-desk/v1/mcp');
    $r->set_header('content-type','application/json');
    if($key!=='') $r->set_header('authorization','Bearer '.$key);
    $r->set_body((string)wp_json_encode($body));
    $resp=rest_do_request($r);
    return ['status'=>$resp->get_status(),'data'=>$resp->get_data()];
}
/** tools/call helper returning status, isError, structuredContent, error. */
function mcp_tool(string $key,string $tool,array $args=[]): array {
    $out=mcp_rpc('tools/call',['name'=>$tool,'arguments'=>$args],$key);
    $d=$out['data']['result']??null;
    return [
        'status'=>$out['status'],
        'isError'=>is_array($d)?(bool)($d['isError']??false):true,
        'sc'=>is_array($d)&&is_array($d['structuredContent']??null)?$d['structuredContent']:[],
        'text'=>is_array($d)?(string)($d['content'][0]['text']??''):'',
        'raw'=>$out['data'],
    ];
}

$stamp=(string)time();
$admin=(int)(get_users(['role'=>'administrator','number'=>1,'fields'=>'ID'])[0]??0);
wp_set_current_user($admin);
$createdKeys=[]; $createdStories=[]; $createdJobs=[];

// 1. Storage
$table=bd_mcp_keys_table();
mcheck('table-exists',(string)$wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s',$table))===$table);

// 2. Key create: raw key is shown once and only a hash is stored
$w=bd_mcp_key_create('mcp-test-write-'.$stamp,$admin,'write',120);
mcheck('key-create',is_array($w)&&str_starts_with((string)($w['key']??''),'bdmcp_')&&strlen((string)$w['key'])>40,wp_json_encode($w));
$writeKey=(string)($w['key']??''); $createdKeys[]=(int)($w['id']??0);
$row=bd_mcp_key_get((int)($w['id']??0));
mcheck('key-hashed-at-rest',is_array($row)&&($row['key_hash']??'')===hash('sha256',$writeKey)&&!str_contains((string)json_encode($row),$writeKey));
mcheck('key-not-in-options',!str_contains((string)json_encode($wpdb->get_results("SELECT option_value FROM {$wpdb->options} WHERE option_name LIKE 'bd_mcp%'",ARRAY_A)),$writeKey));

// 3. Status route
$sq=rest_do_request(new WP_REST_Request('GET','/blank-desk/v1/mcp'));
$sd=$sq->get_data();
mcheck('status-route', $sq->get_status()===200 && ($sd['name']??'')==='blank-desk-mcp' && ($sd['tools']??0)>=20 && ($sd['status']??'')==='ready', wp_json_encode($sd));

// 4. Missing key is refused with 401 and a JSON-RPC error
$out=mcp_rpc('tools/list',[],'');
mcheck('no-key-401', $out['status']===401 && (int)($out['data']['error']['code']??0)===-32001, wp_json_encode($out));
$out=mcp_rpc('tools/list',[],'bdmcp_not-a-real-key');
mcheck('bad-key-401', $out['status']===401, (string)$out['status']);

// 5. initialize and notification
$out=mcp_rpc('initialize',['protocolVersion'=>'2025-06-18','capabilities'=>[],'clientInfo'=>['name'=>'test','version'=>'1']],$writeKey);
mcheck('initialize', $out['status']===200 && ($out['data']['result']['protocolVersion']??'')==='2025-06-18' && ($out['data']['result']['serverInfo']['name']??'')==='blank-desk-mcp', wp_json_encode($out));
mcheck('initialize-capabilities', isset($out['data']['result']['capabilities']['tools']), wp_json_encode($out['data']['result']['capabilities']??[]));
$out=mcp_rpc('notifications/initialized',[],$writeKey,true);
mcheck('initialized-notification-202', $out['status']===202, (string)$out['status']);
$out=mcp_rpc('ping',[],$writeKey);
mcheck('ping', $out['status']===200 && array_key_exists('result',$out['data']??[]), wp_json_encode($out));

// 6. tools/list
$out=mcp_rpc('tools/list',[],$writeKey);
$tools=array_column((array)($out['data']['result']['tools']??[]),null,'name');
$need=['site-status','desk-directory','list-plugins','set-plugin-state','approve-story','publish-story','execute-plan','get-newspaper-layout','save-newspaper-layout','get-global-front-page','save-global-front-page','search-stories','create-draft','propose-revision','bulk-publish','get-editions','site-stats','list-jobs','list-job-queue','list-backups','list-ad-placements','newsletter-status','audit-tail','list-webhooks','list-failed-deliveries','replay-delivery','editorial-queue','list-issues','list-corrections','list-editorial-templates','editorial-calendar','list-revisions','find-duplicate-stories','list-flags','list-crowdfund','seo-status','readers-summary','list-social-jobs','media-status','security-status','list-compat-runs','activity-tail','login-log','mail-status','consent-status','get-presentations','newsdesk-status','market-status','wire-status','list-series','blocks-status','migration-status','list-redirects','list-memberships','headline-ab','comment-queue','front-page-placements','list-referrals','dunning-status','list-privacy-requests'];
$missing=array_values(array_diff($need,array_keys($tools)));
mcheck('tools-list-complete', $out['status']===200 && $missing===[] && count($tools)>=64, 'missing='.implode(',',$missing).' count='.count($tools));
$schemaOk=true; foreach($tools as $t){ if(($t['inputSchema']['type']??'')!=='object'||!isset($t['inputSchema']['properties'])) $schemaOk=false; }
mcheck('tools-schema-object', $schemaOk);

// 7. Unknown method and unknown tool
$out=mcp_rpc('nope/method',[],$writeKey);
mcheck('unknown-method-32601', (int)($out['data']['error']['code']??0)===-32601, wp_json_encode($out));
$out=mcp_rpc('tools/call',['name'=>'no-such-tool','arguments'=>[]],$writeKey);
mcheck('unknown-tool-32602', (int)($out['data']['error']['code']??0)===-32602, wp_json_encode($out));

// 8. Read tools through the endpoint
$out=mcp_tool($writeKey,'site-status');
mcheck('call-site-status', $out['status']===200 && !$out['isError'] && ($out['sc']['name']??'')==='blank-desk-mcp' && !empty($out['sc']['wordpress']), wp_json_encode($out));
$out=mcp_tool($writeKey,'desk-directory');
$dirOk=$out['status']===200 && !$out['isError'] && (($out['sc']['desk_count']??0)>=1) && !empty($out['sc']['global']['code']??'');
if(!$dirOk && !empty($out['sc']['desks'])) $dirOk=(count($out['sc']['desks'])>=1);
mcheck('call-desk-directory', $dirOk, wp_json_encode($out['sc']??$out));

// 9. Scope: read key cannot call a write tool, and cannot list plugins
$rd=bd_mcp_key_create('mcp-test-read-'.$stamp,$admin,'read',120);
$readKey=(string)($rd['key']??''); $createdKeys[]=(int)($rd['id']??0);
$out=mcp_tool($readKey,'create-draft',['edition'=>'global','language'=>'en','primary_section'=>'economy','title'=>'nope']);
mcheck('read-key-write-denied', $out['isError'] && ($out['sc']['error']??'')==='bd_mcp_denied', wp_json_encode($out['sc']));
$out=mcp_tool($readKey,'list-plugins');
mcheck('read-key-admin-tool-denied', $out['isError'] && ($out['sc']['error']??'')==='bd_mcp_denied', wp_json_encode($out['sc']));
$out=mcp_tool($readKey,'search-stories',['edition'=>'global','limit'=>1]);
mcheck('read-key-read-allowed', !$out['isError'] && is_array($out['sc']), wp_json_encode($out['sc']));

// 10. Admin tools
$ad=bd_mcp_key_create('mcp-test-admin-'.$stamp,$admin,'admin',120);
$adminKey=(string)($ad['key']??''); $createdKeys[]=(int)($ad['id']??0);
$out=mcp_tool($adminKey,'list-plugins');
$slugs=array_column((array)($out['sc']['plugins']??[]),'slug');
mcheck('list-plugins', !$out['isError'] && in_array('blank-desk-mcp',$slugs,true) && !in_array('akismet',$slugs,true), 'count='.count($slugs));
$out=mcp_tool($adminKey,'list-plugins',['all'=>true]);
mcheck('list-plugins-all', !$out['isError'] && count((array)($out['sc']['plugins']??[]))>count($slugs), 'count='.count((array)($out['sc']['plugins']??[])));

// 11. Safe mode and dry run on set-plugin-state
$out=mcp_tool($adminKey,'set-plugin-state',['plugin'=>'blank-desk-compat','active'=>true]);
mcheck('safe-mode-confirm-required', $out['isError'] && ($out['sc']['error']??'')==='bd_mcp_confirm_required', wp_json_encode($out['sc']));
$out=mcp_tool($adminKey,'set-plugin-state',['plugin'=>'blank-desk-compat','active'=>true,'confirm'=>true,'dry_run'=>true]);
mcheck('safe-mode-dry-run', !$out['isError'] && ($out['sc']['dry_run']??false)===true, wp_json_encode($out['sc']));
$out=mcp_tool($adminKey,'set-plugin-state',['plugin'=>'akismet','active'=>false,'confirm'=>true]);
mcheck('plugin-toggle-blank-desk-only', $out['isError'] && ($out['sc']['error']??'')==='bd_mcp_bad_request', wp_json_encode($out['sc']));
$out=mcp_tool($adminKey,'set-plugin-state',['plugin'=>'blank-desk-compat','active'=>false,'confirm'=>true]);
mcheck('plugin-deactivate', !$out['isError'] && ($out['sc']['changed']??false)===true, wp_json_encode($out['sc']));
$out=mcp_tool($adminKey,'set-plugin-state',['plugin'=>'blank-desk-compat','active'=>true,'confirm'=>true]);
mcheck('plugin-activate', !$out['isError'] && ($out['sc']['changed']??false)===true, wp_json_encode($out['sc']));

// 12. Story chain: create-draft -> propose-revision -> approve -> publish
$editions=get_option('bd_editions',[]); $first=is_array($editions)?(array_values($editions)[0]??[]):[];
$ed=(string)($first['code']??'global'); $langs=array_keys((array)($first['languages']??[])); $lang=(string)($langs[0]??'en');
$sections=get_option('bd_sections',[]); $sCodes=is_array($sections)?array_keys($sections):[]; $section=(string)($sCodes[0]??'economy');
$out=mcp_tool($writeKey,'create-draft',['edition'=>$ed,'language'=>$lang,'primary_section'=>$section,'title'=>'MCP draft '.$stamp,'lead'=>'Made through the MCP endpoint.']);
$storyId=(int)($out['sc']['id']??0);
if($storyId>0) $createdStories[]=$storyId;
mcheck('create-draft', !$out['isError'] && $storyId>0 && get_post_status($storyId)==='draft', wp_json_encode($out['sc']));
$out=mcp_tool($writeKey,'propose-revision',['id'=>$storyId,'title'=>'MCP draft '.$stamp.' v2']);
mcheck('propose-revision', !$out['isError'] && (int)get_post_meta($storyId,'bd_revision',true)>=1 && get_the_title($storyId)==='MCP draft '.$stamp.' v2', wp_json_encode($out['sc']));
$out=mcp_tool($adminKey,'approve-story',['id'=>$storyId]);
mcheck('approve-story', !$out['isError'] && ($out['sc']['approved']??false)===true, wp_json_encode($out['sc']));
$out=mcp_tool($adminKey,'publish-story',['id'=>$storyId]);
mcheck('publish-story', !$out['isError'] && ($out['sc']['published']??false)===true && get_post_status($storyId)==='publish', wp_json_encode($out['sc']));
$out=mcp_tool($writeKey,'publish-story',['id'=>99999999]);
mcheck('publish-missing-story', $out['isError'] && ($out['sc']['error']??'')==='bd_mcp_not_found', wp_json_encode($out['sc']));
$out=mcp_tool($writeKey,'publish-story',['id'=>$storyId,'dry_run'=>true]);
mcheck('publish-dry-run', !$out['isError'] && ($out['sc']['dry_run']??false)===true, wp_json_encode($out['sc']));

// 12b. Execute a saved bulk approve and publish plan with one call (safe mode)
$out=mcp_tool($writeKey,'create-draft',['edition'=>$ed,'language'=>$lang,'primary_section'=>$section,'title'=>'MCP bulk '.$stamp,'lead'=>'Bulk through the MCP endpoint.']);
$bulkId=(int)($out['sc']['id']??0);
if($bulkId>0) $createdStories[]=$bulkId;
mcheck('bulk-draft-created', !$out['isError'] && $bulkId>0 && get_post_status($bulkId)==='draft', wp_json_encode($out['sc']));
$out=mcp_tool($writeKey,'bulk-approve',['ids'=>[$bulkId]]);
$approveJob=(int)($out['sc']['job_id']??0); $approveDigest=(string)($out['sc']['digest']??'');
if($approveJob>0) $createdJobs[]=$approveJob;
mcheck('bulk-approve-plan', !$out['isError'] && $approveJob>0 && $approveDigest!=='' && ($out['sc']['action']??'')==='approve' && get_post_status($bulkId)==='draft', wp_json_encode($out['sc']));
$out=mcp_tool($adminKey,'execute-plan',['job_id'=>$approveJob,'digest'=>$approveDigest]);
mcheck('execute-plan-confirm-required', $out['isError'] && ($out['sc']['error']??'')==='bd_mcp_confirm_required', wp_json_encode($out['sc']));
$out=mcp_tool($adminKey,'execute-plan',['job_id'=>$approveJob,'digest'=>$approveDigest,'confirm'=>true,'dry_run'=>true]);
mcheck('execute-plan-dry-run', !$out['isError'] && ($out['sc']['dry_run']??false)===true && !is_array(get_post_meta($bulkId,'bd_approval',true)), wp_json_encode($out['sc']));
$out=mcp_tool($writeKey,'execute-plan',['job_id'=>$approveJob,'digest'=>$approveDigest,'confirm'=>true]);
mcheck('execute-plan-admin-scope-needed', $out['isError'] && ($out['sc']['error']??'')==='bd_mcp_denied', wp_json_encode($out['sc']));
$out=mcp_tool($adminKey,'execute-plan',['job_id'=>$approveJob,'digest'=>$approveDigest,'confirm'=>true]);
mcheck('execute-plan-approves', !$out['isError'] && (($out['sc']['results'][0]['status']??'')==='ok') && is_array(get_post_meta($bulkId,'bd_approval',true)), wp_json_encode($out['sc']));
$out=mcp_tool($writeKey,'bulk-publish',['ids'=>[$bulkId]]);
$publishJob=(int)($out['sc']['job_id']??0); $publishDigest=(string)($out['sc']['digest']??'');
if($publishJob>0) $createdJobs[]=$publishJob;
mcheck('bulk-publish-plan', !$out['isError'] && $publishJob>0 && $publishDigest!=='' && ($out['sc']['action']??'')==='publish' && get_post_status($bulkId)==='draft', wp_json_encode($out['sc']));
$out=mcp_tool($adminKey,'execute-plan',['job_id'=>$publishJob,'digest'=>'bad-digest','confirm'=>true]);
mcheck('execute-plan-bad-digest', $out['isError'] && ($out['sc']['error']??'')==='bd_digest_mismatch' && get_post_status($bulkId)==='draft', wp_json_encode($out['sc']));
$out=mcp_tool($adminKey,'execute-plan',['job_id'=>$publishJob,'digest'=>$publishDigest,'confirm'=>true]);
mcheck('execute-plan-publishes', !$out['isError'] && (($out['sc']['results'][0]['status']??'')==='ok') && get_post_status($bulkId)==='publish', wp_json_encode($out['sc']));

// 13. Rate limit: a key with limit 2 refuses the third call in one minute
$rl=bd_mcp_key_create('mcp-test-rate-'.$stamp,$admin,'read',2);
$rlKey=(string)($rl['key']??''); $createdKeys[]=(int)($rl['id']??0);
$r1=mcp_rpc('ping',[],$rlKey); $r2=mcp_rpc('ping',[],$rlKey); $r3=mcp_rpc('ping',[],$rlKey);
mcheck('rate-limit', $r1['status']===200 && $r2['status']===200 && $r3['status']===429, $r1['status'].'/'.$r2['status'].'/'.$r3['status']);
delete_transient('bd_mcp_rl_'.(int)$rl['id'].'_'.(int)floor(time()/60));

// 14. Revoke stops a key at once
bd_mcp_key_revoke((int)$w['id']);
$out=mcp_rpc('tools/list',[],$writeKey);
mcheck('revoked-key-401', $out['status']===401, (string)$out['status']);

// 15. Audit row for a tool call
$rows=(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}bd_audit WHERE target=%s AND action=%s AND outcome='ok'",'mcp:site-status','call'));
mcheck('audit-row', $rows>0, 'rows='.$rows);

// 16. One collection for Hermes AI: commands, MCP how-to and webhooks in /ai/catalog
$cr=rest_do_request(new WP_REST_Request('GET','/blank-desk/v1/ai/catalog'));
$cat=is_array($cr->get_data())?$cr->get_data():[];
$cmdRows=[]; foreach((array)($cat['commands']??[]) as $row) $cmdRows[(string)($row['name']??'')]=$row;
$needCmd=['site-status','desk-directory','list-plugins','set-plugin-state','approve-story','publish-story','execute-plan','get-newspaper-layout','save-newspaper-layout','get-global-front-page','save-global-front-page'];
$missCmd=array_values(array_diff($needCmd,array_keys($cmdRows)));
mcheck('catalog-has-mcp-tools', $cr->get_status()===200 && $missCmd===[] && ($cat['version']??0)===2, 'missing='.implode(',',$missCmd).' version='.($cat['version']??''));
mcheck('catalog-tool-abilities', ($cmdRows['publish-story']['ability']??'')==='stories:publish' && ($cmdRows['execute-plan']['ability']??'')==='stories:execute' && ($cmdRows['execute-plan']['kind']??'')==='destructive' && ($cmdRows['set-plugin-state']['ability']??'')==='plugins:manage' && ($cmdRows['execute-plan']['allowed']??null)===true, wp_json_encode(['e'=>$cmdRows['execute-plan']['ability']??null]));
mcheck('catalog-mcp-section', is_array($cat['mcp']??null) && ($cat['mcp']['tools_count']??0)>=64 && ($cat['mcp']['endpoint']??'')!=='' && !empty($cat['mcp']['how']) && count((array)($cat['mcp']['tools']??[]))>=64 && !empty($cat['mcp']['resources']) && !empty($cat['mcp']['prompts']), wp_json_encode(array_keys((array)($cat['mcp']??[]))));
$catJson=(string)wp_json_encode($cat);
mcheck('catalog-mcp-no-secret', !str_contains($catJson,$writeKey) && !str_contains($catJson,$adminKey));
mcheck('catalog-webhooks-section', isset($cat['webhooks']['outbound']['events']['story.published'],$cat['webhooks']['inbound']['route']) && ($cat['webhooks']['outbound']['delivery']['headers']['X-BD-Signature']??'')!=='' && count((array)($cat['webhooks']['outbound']['events']??[]))>=11, wp_json_encode(array_keys((array)($cat['webhooks']??[]))));

// 17. Hermes runs the built-in tools natively through /ai/{command}
function mcp_ai(string $cmd,array $args=[]): array {
    $r=new WP_REST_Request('POST','/blank-desk/v1/ai/'.$cmd);
    $r->set_param('command',$cmd);
    $r->set_header('content-type','application/json');
    $r->set_body((string)wp_json_encode($args));
    $resp=rest_do_request($r);
    return ['status'=>$resp->get_status(),'data'=>$resp->get_data()];
}
wp_set_current_user($admin);
$out=mcp_ai('desk-directory');
mcheck('hermes-desk-directory', $out['status']===200 && ($out['data']['executed']??false)===true && ($out['data']['result']['global']['code']??'')==='global', wp_json_encode($out['data']['maps_to']??null));
$out=mcp_ai('site-status');
mcheck('hermes-site-status', $out['status']===200 && ($out['data']['executed']??false)===true && ($out['data']['result']['name']??'')==='blank-desk-mcp', wp_json_encode($out['data']['result']['version']??null));
$out=mcp_ai('execute-plan',['job_id'=>1,'digest'=>'x']);
mcheck('hermes-execute-plan-safe-mode', $out['status']===412 && ($out['data']['code']??'')==='bd_mcp_confirm_required', $out['status'].' '.($out['data']['code']??''));
$out=mcp_ai('publish-story',['id'=>99999999]);
mcheck('hermes-publish-story-handler', $out['status']===404 && ($out['data']['code']??'')==='bd_mcp_not_found', $out['status'].' '.($out['data']['code']??''));

// 18. Hermes service identity: fail closed by default, new scopes grantable by the operator
$svc=(int)wp_insert_user(['user_login'=>'mcp.hermes.'.$stamp,'user_email'=>'mcp.hermes.'.$stamp.'@example.invalid','user_pass'=>wp_generate_password(24,true,true),'role'=>'subscriber']);
$wpdb->replace($wpdb->prefix.'bd_memberships',['user_id'=>$svc,'edition'=>'global','role'=>'hermes','languages'=>'[]','sections'=>'[]']);
mcheck('guard-mcp-scopes-listed', defined('BD_GUARD_SCOPES') && in_array('plugins:read',BD_GUARD_SCOPES,true) && in_array('plugins:manage',BD_GUARD_SCOPES,true) && in_array('stories:publish',BD_GUARD_SCOPES,true) && in_array('stories:execute',BD_GUARD_SCOPES,true) && in_array('stories:approve',BD_GUARD_SCOPES,true) && in_array('editions:save',BD_GUARD_SCOPES,true) && in_array('newspaper:write',BD_GUARD_SCOPES,true) && in_array('front:write',BD_GUARD_SCOPES,true) && in_array('stats:read',BD_GUARD_SCOPES,true) && in_array('jobs:read',BD_GUARD_SCOPES,true) && in_array('backups:read',BD_GUARD_SCOPES,true) && in_array('ads:read',BD_GUARD_SCOPES,true) && in_array('newsletter:read',BD_GUARD_SCOPES,true) && in_array('audit:read',BD_GUARD_SCOPES,true) && in_array('webhooks:read',BD_GUARD_SCOPES,true) && in_array('webhooks:manage',BD_GUARD_SCOPES,true) && in_array('readers:read',BD_GUARD_SCOPES,true) && in_array('media:read',BD_GUARD_SCOPES,true) && in_array('market:read',BD_GUARD_SCOPES,true));
mcheck('hermes-mcp-fails-closed', bd_automation_authorize($svc,'plugins:read')===false && bd_automation_authorize($svc,'stories:execute')===false && bd_automation_authorize($svc,'stories:publish')===false);
$grant=bd_guard_set_service_scopes($svc,['stories:publish','plugins:read'],$admin);
mcheck('hermes-mcp-scopes-grantable', ($grant['ok']??false)===true && bd_automation_authorize($svc,'stories:publish')===true && bd_automation_authorize($svc,'plugins:read')===true && bd_automation_authorize($svc,'plugins:manage')===false, wp_json_encode($grant));
$wpdb->delete($wpdb->prefix.'bd_memberships',['user_id'=>$svc]);
wp_delete_user($svc);
wp_set_current_user($admin);

// 19. Newspaper layout tools and Global desk front-page tools
$npEdition='2030-01-02';
$layout=['pages'=>[['name'=>'main','articles'=>[['story_id'=>$bulkId,'position'=>'lead','size'=>'large','effect'=>'hero']]]],'ads'=>[]];
$out=mcp_tool($readKey,'get-newspaper-layout',['edition'=>$npEdition]);
mcheck('newspaper-get-read-key-denied', $out['isError'] && ($out['sc']['error']??'')==='bd_mcp_denied', wp_json_encode($out['sc']));
$out=mcp_tool($adminKey,'save-newspaper-layout',['edition'=>'bad-date','layout'=>$layout]);
mcheck('newspaper-save-bad-date', $out['isError'] && ($out['sc']['error']??'')==='bd_newspaper_date', wp_json_encode($out['sc']));
$out=mcp_tool($adminKey,'save-newspaper-layout',['edition'=>$npEdition,'layout'=>$layout,'dry_run'=>true]);
mcheck('newspaper-save-dry-run', !$out['isError'] && ($out['sc']['dry_run']??false)===true, wp_json_encode($out['sc']));
$out=mcp_tool($adminKey,'save-newspaper-layout',['edition'=>$npEdition,'layout'=>$layout]);
mcheck('newspaper-save', !$out['isError'] && ($out['sc']['updated']??false)===true, wp_json_encode($out['sc']));
$out=mcp_tool($adminKey,'get-newspaper-layout',['edition'=>$npEdition]);
mcheck('newspaper-get', !$out['isError'] && ($out['sc']['edition']??'')===$npEdition && ($out['sc']['layout']['pages'][0]['articles'][0]['effect']??'')==='hero', wp_json_encode($out['sc']));
$out=mcp_tool($adminKey,'get-newspaper-layout',[]);
mcheck('newspaper-get-latest', !$out['isError'] && ($out['sc']['edition']??'')!=='' && isset($out['sc']['layout']), wp_json_encode($out['sc']['edition']??null));

$origFpRaw=get_option('bd_front_page',null);
$fp=bd_mcp_key_create('mcp-test-frontpage-'.$stamp,$admin,'write',120);
$fpWriteKey=(string)($fp['key']??''); $createdKeys[]=(int)($fp['id']??0);
$out=mcp_tool($readKey,'get-global-front-page');
mcheck('frontpage-get', !$out['isError'] && is_array($out['sc']['ids']??null) && (int)($out['sc']['count']??-1)===count((array)($out['sc']['ids']??[])), wp_json_encode(array_keys((array)($out['sc']??[]))));
$out=mcp_tool($readKey,'save-global-front-page',['ids'=>[$bulkId]]);
mcheck('frontpage-save-write-scope-needed', $out['isError'] && ($out['sc']['error']??'')==='bd_mcp_denied', wp_json_encode($out['sc']));
$out=mcp_tool($fpWriteKey,'save-global-front-page',['ids'=>[$bulkId],'dry_run'=>true]);
mcheck('frontpage-save-dry-run', !$out['isError'] && ($out['sc']['dry_run']??false)===true && !in_array($bulkId,bd_front_page_ids(),true), wp_json_encode($out['sc']));
$out=mcp_tool($fpWriteKey,'save-global-front-page',['ids'=>[$bulkId]]);
mcheck('frontpage-save', !$out['isError'] && ($out['sc']['ids']??[])===[$bulkId] && in_array($bulkId,bd_front_page_ids(),true), wp_json_encode($out['sc']));
$out=mcp_tool($fpWriteKey,'save-global-front-page',['ids'=>[99999999]]);
mcheck('frontpage-save-unpublished-rejected', $out['isError'] && ($out['sc']['error']??'')==='bd_mcp_bad_request' && in_array($bulkId,bd_front_page_ids(),true), wp_json_encode($out['sc']));
$out=mcp_tool($fpWriteKey,'save-global-front-page',['ids'=>['abc']]);
mcheck('frontpage-save-bad-id-type', $out['isError'] && ($out['sc']['error']??'')==='bd_mcp_bad_request', wp_json_encode($out['sc']));

$out=mcp_ai('get-newspaper-layout',['edition'=>$npEdition]);
mcheck('hermes-newspaper-get', $out['status']===200 && ($out['data']['executed']??false)===true && ($out['data']['result']['edition']??'')===$npEdition, wp_json_encode($out['data']['maps_to']??null));
$out=mcp_ai('get-global-front-page');
mcheck('hermes-frontpage-get', $out['status']===200 && ($out['data']['executed']??false)===true && is_array($out['data']['result']['ids']??null), wp_json_encode(array_keys((array)($out['data']['result']??[]))));

// Restore the Global front-page option and remove the test layout row.
if($origFpRaw===null) delete_option('bd_front_page'); else update_option('bd_front_page',$origFpRaw,false);
$wpdb->delete($wpdb->prefix.'bd_newspaper_layout',['edition'=>$npEdition]);

// 20. Read tools for every plugin
$reads=[
    'site-stats'=>[], 'list-jobs'=>['limit'=>5], 'list-job-queue'=>['limit'=>5], 'list-backups'=>['limit'=>5],
    'list-ad-placements'=>['limit'=>5], 'newsletter-status'=>['limit'=>5], 'audit-tail'=>['limit'=>5],
    'list-webhooks'=>[], 'list-failed-deliveries'=>['limit'=>5],
    'editorial-queue'=>['limit'=>5], 'list-issues'=>[], 'list-corrections'=>['limit'=>5],
    'list-editorial-templates'=>[], 'editorial-calendar'=>[], 'list-revisions'=>['id'=>$bulkId],
    'find-duplicate-stories'=>['title'=>'MCP bulk '.$stamp], 'list-flags'=>[], 'list-crowdfund'=>[],
    'seo-status'=>[], 'readers-summary'=>[], 'list-social-jobs'=>['limit'=>5], 'media-status'=>['limit'=>5],
    'security-status'=>[], 'list-compat-runs'=>[], 'activity-tail'=>['limit'=>5], 'login-log'=>['limit'=>5],
    'mail-status'=>['limit'=>5], 'consent-status'=>['limit'=>5], 'get-presentations'=>['edition'=>'global'],
    'newsdesk-status'=>[], 'market-status'=>[], 'wire-status'=>[], 'list-series'=>[], 'blocks-status'=>[],
    'migration-status'=>[], 'list-redirects'=>['limit'=>5],
    'list-memberships'=>['limit'=>5], 'headline-ab'=>['limit'=>5], 'comment-queue'=>['limit'=>5],
    'front-page-placements'=>['limit'=>5], 'list-referrals'=>['limit'=>5], 'dunning-status'=>['limit'=>5],
    'list-privacy-requests'=>['limit'=>5],
];
foreach($reads as $tool=>$args){
    $out=mcp_tool($adminKey,$tool,$args);
    mcheck('read-tool-'.$tool, !$out['isError'] && is_array($out['sc']), wp_json_encode($out['sc']));
}

// 20b. Job read tools never return raw payloads, targets or message data
$probeSecret='mcp-private-'.$stamp.'-customer@example.test';
$probePayload=wp_json_encode(['email'=>$probeSecret,'message'=>'private message '.$stamp]);
$now=current_time('mysql',true);
$wpdb->insert($wpdb->prefix.'bd_jobs',[
    'kind'=>'mcp_probe','target'=>$probeSecret,'payload'=>$probePayload,'status'=>'done',
    'external_id'=>$probeSecret,'attempts'=>1,'last_error'=>'probe error','created_at'=>$now,
]);
$probeJobId=(int)$wpdb->insert_id;
$out=mcp_tool($adminKey,'list-jobs',['kind'=>'mcp_probe','limit'=>5]);
$probeJob=null;
foreach((array)($out['sc']['jobs']??[]) as $j){ if((int)($j['id']??0)===$probeJobId){ $probeJob=$j; break; } }
$probeJson=(string)wp_json_encode($out['sc']);
mcheck('read-job-no-payload', !$out['isError'] && is_array($probeJob) && !array_key_exists('payload',$probeJob) && !array_key_exists('target',$probeJob) && !array_key_exists('external_id',$probeJob) && !str_contains($probeJson,$probeSecret) && ($probeJob['kind']??'')==='mcp_probe' && ($probeJob['status']??'')==='done' && ($probeJob['last_error']??'')==='probe error', $probeJson);

$wpdb->insert($wpdb->prefix.'bd_jobs',[
    'kind'=>'social_post','target'=>$probeSecret,'payload'=>$probePayload,'status'=>'planned',
    'external_id'=>$probeSecret,'attempts'=>1,'last_error'=>'probe error','created_at'=>$now,
]);
$probeSocialId=(int)$wpdb->insert_id;
$out=mcp_tool($adminKey,'list-social-jobs',['status'=>'all','limit'=>20]);
$probeSocial=null;
foreach((array)($out['sc']['jobs']??[]) as $j){ if((int)($j['id']??0)===$probeSocialId){ $probeSocial=$j; break; } }
$probeJson=(string)wp_json_encode($out['sc']);
mcheck('read-social-job-no-payload', !$out['isError'] && is_array($probeSocial) && !array_key_exists('payload',$probeSocial) && !array_key_exists('target',$probeSocial) && !array_key_exists('external_id',$probeSocial) && !str_contains($probeJson,$probeSecret) && ($probeSocial['kind']??'')==='social_post' && ($probeSocial['last_error']??'')==='probe error', $probeJson);

$wpdb->insert($wpdb->prefix.'bd_sched_items',[
    'item_key'=>'mcp_probe_'.$stamp,'kind'=>'mcp_probe','target'=>$probeSecret,'payload'=>$probePayload,
    'status'=>'done','attempts'=>1,'max_attempts'=>3,'outcome'=>'private outcome '.$stamp,
    'last_error'=>'probe error','next_run_at'=>null,'created_at'=>$now,'updated_at'=>$now,
]);
$probeSchedId=(int)$wpdb->insert_id;
$out=mcp_tool($adminKey,'list-job-queue',['status'=>'done','limit'=>20]);
$probeSched=null;
foreach((array)($out['sc']['items']??[]) as $j){ if((int)($j['id']??0)===$probeSchedId){ $probeSched=$j; break; } }
$probeJson=(string)wp_json_encode($out['sc']);
mcheck('read-sched-job-no-payload', !$out['isError'] && is_array($probeSched) && !array_key_exists('payload',$probeSched) && !array_key_exists('target',$probeSched) && !array_key_exists('item_key',$probeSched) && !array_key_exists('outcome',$probeSched) && !str_contains($probeJson,$probeSecret) && !str_contains($probeJson,'private outcome '.$stamp) && isset($out['sc']['health']['counts']) && ($probeSched['kind']??'')==='mcp_probe' && ($probeSched['status']??'')==='done' && ($probeSched['last_error']??'')==='probe error', $probeJson);
$wpdb->delete($wpdb->prefix.'bd_jobs',['id'=>$probeJobId]);
$wpdb->delete($wpdb->prefix.'bd_jobs',['id'=>$probeSocialId]);
$wpdb->delete($wpdb->prefix.'bd_sched_items',['id'=>$probeSchedId]);

// 20c. Read surfaces for memberships, headline A/B, comments, placements, referrals, dunning and privacy requests
$probeEdition='mcp-probe-'.$stamp;
$wpdb->insert($wpdb->prefix.'bd_memberships',['user_id'=>$admin,'edition'=>$probeEdition,'role'=>'writer','languages'=>wp_json_encode(['en']),'sections'=>wp_json_encode(['economy'])]);
$memberId=(int)$wpdb->insert_id;
$out=mcp_tool($adminKey,'list-memberships',['edition'=>$probeEdition,'limit'=>5]);
$member=null; foreach((array)($out['sc']['memberships']??[]) as $m){ if((int)($m['id']??0)===$memberId){ $member=$m; break; } }
$json=(string)wp_json_encode($out['sc']);
$adminEmail=(string)get_userdata($admin)->user_email;
mcheck('read-memberships', !$out['isError'] && is_array($member) && ($member['user_id']??0)===$admin && ($member['login']??'')===(string)get_userdata($admin)->user_login && ($member['role']??'')==='writer' && ($member['languages']??[])===['en'] && ($member['sections']??[])===['economy'] && !str_contains($json,$adminEmail), $json);
$wpdb->delete($wpdb->prefix.'bd_memberships',['id'=>$memberId]);

$oldVariants=get_post_meta($bulkId,'bd_headline_variants',true);
$oldWinner=get_post_meta($bulkId,'bd_headline_winner',true);
$oldClicks=get_option('bd_headline_clicks_'.$bulkId,null);
update_post_meta($bulkId,'bd_headline_variants',['Headline A '.$stamp,'Headline B '.$stamp]);
update_post_meta($bulkId,'bd_headline_winner',2);
update_option('bd_headline_clicks_'.$bulkId,[1=>3,2=>5],false);
$out=mcp_tool($adminKey,'headline-ab',['id'=>$bulkId]);
$hb=$out['sc']['stories'][0]??[];
mcheck('read-headline-ab', !$out['isError'] && ($out['sc']['count']??0)===1 && ($hb['story_id']??0)===$bulkId && count((array)($hb['variants']??[]))===2 && ($hb['variants'][0]['clicks']??-1)===3 && ($hb['variants'][1]['clicks']??-1)===5 && ($hb['winner']??0)===2 && ($hb['winner_headline']??'')==='Headline B '.$stamp && ($hb['clicks_total']??0)===8, wp_json_encode($out['sc']));
if($oldVariants===''||$oldVariants===null) delete_post_meta($bulkId,'bd_headline_variants'); else update_post_meta($bulkId,'bd_headline_variants',$oldVariants);
if($oldWinner===''||$oldWinner===null) delete_post_meta($bulkId,'bd_headline_winner'); else update_post_meta($bulkId,'bd_headline_winner',$oldWinner);
if($oldClicks===null) delete_option('bd_headline_clicks_'.$bulkId); else update_option('bd_headline_clicks_'.$bulkId,$oldClicks,false);

$commentEmail='mcp-comment-'.$stamp.'@example.test'; $commentIp='203.0.113.9';
$cid=(int)wp_insert_comment(['comment_post_ID'=>$bulkId,'comment_author'=>'MCP Commenter','comment_author_email'=>$commentEmail,'comment_author_IP'=>$commentIp,'comment_content'=>'MCP comment '.$stamp,'comment_approved'=>0,'comment_date_gmt'=>current_time('mysql',true),'comment_type'=>'comment']);
$out=mcp_tool($adminKey,'comment-queue',['limit'=>20]);
$comment=null; foreach((array)($out['sc']['comments']??[]) as $c){ if((int)($c['id']??0)===$cid){ $comment=$c; break; } }
$json=(string)wp_json_encode($out['sc']);
mcheck('read-comment-queue', !$out['isError'] && is_array($comment) && ($comment['content']??'')==='MCP comment '.$stamp && ($comment['post_id']??0)===$bulkId && ($comment['status']??'')==='hold' && isset($out['sc']['counts']['pending']) && !str_contains($json,$commentEmail) && !str_contains($json,$commentIp), $json);
wp_delete_comment($cid,true);

$wpdb->insert($wpdb->prefix.'bd_placements',['edition'=>$probeEdition,'language'=>'en','slot'=>'top','story_ids'=>wp_json_encode([$bulkId]),'layout_token'=>'grid','scheduled_at'=>null]);
$placementId=(int)$wpdb->insert_id;
$out=mcp_tool($adminKey,'front-page-placements',['edition'=>$probeEdition,'language'=>'en','limit'=>5]);
$placement=null; foreach((array)($out['sc']['placements']??[]) as $r){ if((int)($r['id']??0)===$placementId){ $placement=$r; break; } }
mcheck('read-front-page-placements', !$out['isError'] && is_array($placement) && ($placement['slot']??'')==='top' && ($placement['story_ids']??[])===[$bulkId] && ($placement['story_count']??0)===1 && ($placement['layout']??'')==='grid' && isset($out['sc']['slots']), wp_json_encode($out['sc']));
$wpdb->delete($wpdb->prefix.'bd_placements',['id'=>$placementId]);

$refUid=(int)wp_insert_user(['user_login'=>'mcp.ref.'.$stamp,'user_email'=>'mcp.ref.'.$stamp.'@example.invalid','user_pass'=>wp_generate_password(24,true,true),'role'=>'subscriber']);
update_user_meta($refUid,'bd_referral_count',999999);
update_user_meta($refUid,'bd_referral_credit_days',60);
update_user_meta($refUid,'bd_access_until','2030-01-01 00:00:00');
update_user_meta($refUid,'bd_referred_by',$admin);
$out=mcp_tool($adminKey,'list-referrals',['limit'=>5]);
$top=$out['sc']['referrers'][0]??[];
$json=(string)wp_json_encode($out['sc']);
mcheck('read-referrals', !$out['isError'] && ($top['user_id']??0)===$refUid && ($top['count']??0)===999999 && ($top['credit_days']??0)===60 && ($top['access_until']??'')==='2030-01-01 00:00:00' && ($out['sc']['referred_total']??0)>=1 && ($out['sc']['reward_days']??0)>=1 && !str_contains($json,'mcp.ref.'.$stamp) && !array_key_exists('code',$top) && !array_key_exists('link',$top), $json);
wp_delete_user($refUid);

$dunUid=(int)wp_insert_user(['user_login'=>'mcp.dun.'.$stamp,'user_email'=>'mcp.dun.'.$stamp.'@example.invalid','user_pass'=>wp_generate_password(24,true,true),'role'=>'subscriber']);
update_user_meta($dunUid,'bd_dunning',['attempts'=>2,'first_failed_at'=>time()-86400,'last_failed_at'=>time()+86400,'reason'=>'card declined','next_retry'=>time()-60,'status'=>'retrying','max'=>4]);
$out=mcp_tool($adminKey,'dunning-status',['status'=>'retrying','limit'=>5]);
$top=$out['sc']['rows'][0]??[];
$json=(string)wp_json_encode($out['sc']);
mcheck('read-dunning-status', !$out['isError'] && ($top['user_id']??0)===$dunUid && ($top['status']??'')==='retrying' && ($top['attempts']??0)===2 && ($top['max']??0)===4 && ($top['reason']??'')==='card declined' && ($top['due']??false)===true && ($out['sc']['counts']['due_now']??0)>=1 && !str_contains($json,'mcp.dun.'.$stamp) && isset($out['sc']['schedule']), $json);
wp_delete_user($dunUid);

$privEmail='mcp.privacy.'.$stamp.'@example.test'; $privAt=time();
$privBefore=get_option('bd_privacy_requests',null);
$privAll=is_array($privBefore)?$privBefore:[];
$privAll[$privEmail]=['verified'=>false,'purpose'=>'erase','at'=>$privAt,'expires'=>time()+3600,'token_hash'=>'SENTINEL_HASH_'.$stamp];
update_option('bd_privacy_requests',$privAll,false);
$out=mcp_tool($adminKey,'list-privacy-requests',['limit'=>20]);
$priv=null; foreach((array)($out['sc']['rows']??[]) as $r){ if(($r['at']??0)===$privAt && ($r['email_masked']??'')==='m***@example.test'){ $priv=$r; break; } }
$json=(string)wp_json_encode($out['sc']);
mcheck('read-privacy-requests', !$out['isError'] && is_array($priv) && ($priv['purpose']??'')==='erase' && ($priv['verified']??true)===false && !str_contains($json,$privEmail) && !str_contains($json,'SENTINEL_HASH_'.$stamp), $json);
if(is_array($privBefore)) update_option('bd_privacy_requests',$privBefore,false); else delete_option('bd_privacy_requests');

// Keep the probe story inside the newest 20 rows even when other tests run at the same time.
$wpdb->update($wpdb->posts,['post_modified'=>current_time('mysql'),'post_modified_gmt'=>current_time('mysql',true)],['ID'=>$bulkId]);
clean_post_cache($bulkId);

// 21. Resources: front page, newspaper layout and story text
$out=mcp_rpc('resources/list',[],$adminKey);
$uris=array_column((array)($out['data']['result']['resources']??[]),'uri');
mcheck('resources-list', $out['status']===200 && in_array('blankdesk://front-page/global',$uris,true) && in_array('blankdesk://newspaper/latest',$uris,true) && in_array('blankdesk://story/'.$bulkId,$uris,true), wp_json_encode($uris));
$out=mcp_rpc('resources/templates/list',[],$adminKey);
$templates=array_column((array)($out['data']['result']['resourceTemplates']??[]),'uriTemplate');
mcheck('resources-templates', $out['status']===200 && in_array('blankdesk://story/{id}',$templates,true) && in_array('blankdesk://newspaper/{edition}',$templates,true), wp_json_encode($templates));
$out=mcp_rpc('resources/read',['uri'=>'blankdesk://story/'.$bulkId],$adminKey);
$text=(string)($out['data']['result']['contents'][0]['text']??'');
mcheck('resource-story', $out['status']===200 && str_contains($text,'Story ID: '.$bulkId) && str_contains($text,'MCP bulk '.$stamp), $text);
$out=mcp_rpc('resources/read',['uri'=>'blankdesk://front-page/global'],$adminKey);
$fpText=(string)($out['data']['result']['contents'][0]['text']??'');
$fpData=json_decode($fpText,true);
mcheck('resource-front-page', $out['status']===200 && is_array($fpData) && isset($fpData['ids']) && isset($fpData['stories']), $fpText);
bd_mcp_newspaper_layout(['edition'=>$npEdition,'layout'=>$layout],$admin,'save');
$out=mcp_rpc('resources/read',['uri'=>'blankdesk://newspaper/latest'],$adminKey);
$npText=(string)($out['data']['result']['contents'][0]['text']??'');
$npData=json_decode($npText,true);
mcheck('resource-newspaper-latest', $out['status']===200 && is_array($npData) && isset($npData['edition'],$npData['layout']), $npText);
$out=mcp_rpc('resources/read',['uri'=>'blankdesk://newspaper/'.$npEdition],$adminKey);
$npText=(string)($out['data']['result']['contents'][0]['text']??'');
$npData=json_decode($npText,true);
mcheck('resource-newspaper-edition', $out['status']===200 && is_array($npData) && ($npData['edition']??'')===$npEdition, $npText);
$wpdb->delete($wpdb->prefix.'bd_newspaper_layout',['edition'=>$npEdition]);
$out=mcp_rpc('resources/read',['uri'=>'blankdesk://story/99999999'],$adminKey);
mcheck('resource-story-missing', (int)($out['data']['error']['code']??0)===-32002, wp_json_encode($out['data']));

// 22. Prompts for common newsroom jobs
$out=mcp_rpc('prompts/list',[],$adminKey);
$prompts=array_column((array)($out['data']['result']['prompts']??[]),'name');
mcheck('prompts-list', $out['status']===200 && in_array('morning-edition-review',$prompts,true) && in_array('publish-approved-economy-stories',$prompts,true) && count($prompts)>=14, wp_json_encode($prompts));
$out=mcp_rpc('prompts/get',['name'=>'morning-edition-review','arguments'=>['edition'=>'global','language'=>'en']],$adminKey);
$ptext=(string)($out['data']['result']['messages'][0]['content']['text']??'');
mcheck('prompt-morning', $out['status']===200 && str_contains($ptext,'editorial-queue') && str_contains($ptext,'get-newspaper-layout'), $ptext);
$out=mcp_rpc('prompts/get',['name'=>'publish-approved-economy-stories','arguments'=>['edition'=>'global','language'=>'en']],$adminKey);
$ptext=(string)($out['data']['result']['messages'][0]['content']['text']??'');
mcheck('prompt-publish', $out['status']===200 && str_contains($ptext,'bulk-publish') && str_contains($ptext,'execute-plan'), $ptext);
$out=mcp_rpc('prompts/get',['name'=>'no-such-prompt'],$adminKey);
mcheck('prompt-unknown', (int)($out['data']['error']['code']??0)===-32602, wp_json_encode($out['data']));

// 23. Webhook operations: list without secrets, failed rows, replay
$ep=bd_events_endpoint_create(['name'=>'MCP test hook '.$stamp,'url'=>'https://example.invalid/hook','events'=>'story.published','active'=>1],$admin);
$epId=(int)($ep['id']??0); $epSecret=(string)($ep['secret']??'');
$now=current_time('mysql',true);
$wpdb->insert($wpdb->prefix.'bd_webhook_outbox',[
    'endpoint_id'=>$epId,'event'=>'story.published','payload'=>'{"story_id":'.$bulkId.'}',
    'status'=>'failed','attempts'=>6,'max_attempts'=>6,'next_attempt_at'=>null,'last_error'=>'HTTP 500',
    'delivered_at'=>null,'created_at'=>$now,'updated_at'=>$now,
]);
$outboxId=(int)$wpdb->insert_id;
$out=mcp_tool($adminKey,'list-webhooks');
$json=(string)wp_json_encode($out['sc']);
mcheck('webhooks-list', !$out['isError'] && in_array($epId,array_column((array)($out['sc']['endpoints']??[]),'id'),true) && $epSecret!=='' && !str_contains($json,$epSecret), $json);
$out=mcp_tool($adminKey,'list-failed-deliveries',['endpoint_id'=>$epId]);
mcheck('webhook-failed-list', !$out['isError'] && in_array($outboxId,array_column((array)($out['sc']['deliveries']??[]),'id'),true), wp_json_encode($out['sc']));
$out=mcp_tool($adminKey,'replay-delivery',['id'=>$outboxId]);
mcheck('webhook-replay-confirm', $out['isError'] && ($out['sc']['error']??'')==='bd_mcp_confirm_required', wp_json_encode($out['sc']));
$out=mcp_tool($adminKey,'replay-delivery',['id'=>$outboxId,'confirm'=>true,'dry_run'=>true]);
mcheck('webhook-replay-dry-run', !$out['isError'] && ($out['sc']['dry_run']??false)===true, wp_json_encode($out['sc']));
$out=mcp_tool($adminKey,'replay-delivery',['id'=>$outboxId,'confirm'=>true]);
mcheck('webhook-replay', !$out['isError'] && ($out['sc']['status']??'')==='queued' && (string)$wpdb->get_var($wpdb->prepare("SELECT status FROM {$wpdb->prefix}bd_webhook_outbox WHERE id=%d",$outboxId))==='queued', wp_json_encode($out['sc']));
$wpdb->delete($wpdb->prefix.'bd_webhook_outbox',['id'=>$outboxId]);
if($epId>0) bd_events_endpoint_delete($epId,$admin);

// Cleanup: test keys and test story. Audit rows stay.
foreach($createdKeys as $id){ if($id>0) $wpdb->delete($table,['id'=>$id]); }
foreach($createdStories as $id){ if($id>0) wp_delete_post($id,true); }
foreach($createdJobs as $id){ if($id>0) $wpdb->delete($wpdb->prefix.'bd_jobs',['id'=>$id]); }

echo "\n".$GLOBALS['m_ok']." passed, ".$GLOBALS['m_fail']." failed\n";
