<?php
/**
 * Live checks for the Hermes command registry and GET /ai/catalog (H1).
 * The catalog must list every registry command with name, description, ability,
 * kind, schema and allowed; callers must see the real allowlist result; the
 * existing 14 commands must run from the registry with schema validation.
 *
 * Run: wp eval-file wp-content/plugins/blank-desk-automation/tests/live-catalog.php
 */
defined('ABSPATH')||exit;
$GLOBALS['h1_ok']=0; $GLOBALS['h1_fail']=0;
function h1check(string $name,bool $pass,string $detail=''): void {
    $GLOBALS[$pass?'h1_ok':'h1_fail']++;
    echo ($pass?'PASS ':'FAIL ').$name.($detail!==''?' — '.$detail:'')."\n";
}
function h1catalog(): array {
    $r=new WP_REST_Request('GET','/blank-desk/v1/ai/catalog');
    $resp=rest_do_request($r);
    return ['status'=>$resp->get_status(),'data'=>$resp->get_data()];
}
function h1ai(string $cmd,array $body=[]): array {
    $r=new WP_REST_Request('POST','/blank-desk/v1/ai/'.$cmd);
    $r->set_param('command',$cmd);
    $r->set_header('content-type','application/json');
    $r->set_body(wp_json_encode($body));
    $resp=rest_do_request($r);
    return ['status'=>$resp->get_status(),'data'=>$resp->get_data()];
}
function h1rows(array $data): array {
    $out=[];
    foreach((array)($data['commands']??[]) as $row) $out[(string)($row['name']??'')]=$row;
    return $out;
}
/** Probe handler for a filter-registered command. */
function bd_hermes_catalog_probe_handler(WP_REST_Request $r): array {
    return ['pong'=>true,'ping'=>(string)$r->get_param('ping')];
}

global $wpdb;
$admin=(int)(get_users(['role'=>'administrator','number'=>1,'fields'=>'ID'])[0]??0);
$audit=$wpdb->prefix.'bd_audit';
$stamp=(string)time();
wp_set_current_user($admin);

// 1. The registry is the single source of truth: 16 automation commands plus the
// built-in tools that blank-desk-mcp registers when it is active.
$registry=bd_hermes_command_registry();
$baseCount=count($registry);
$legacy=bd_ai_commands();
h1check('catalog-registry-count-14',$baseCount>=16&&isset($registry['search-stories'],$registry['save-editions']),(string)$baseCount);
h1check('catalog-legacy-map-agrees',array_keys($legacy)===array_keys($registry),implode(',',array_diff(array_keys($registry),array_keys($legacy))));
$metaOk=true; $badMeta='';
foreach($registry as $name=>$c){
    foreach(['description','ability','kind','maps_to','handler','schema'] as $k){
        if(!array_key_exists($k,$c)){ $metaOk=false; $badMeta=$name.'.'.$k; break 2; }
    }
    if(!in_array($c['kind'],['read','write','plan','destructive'],true)){ $metaOk=false; $badMeta=$name.'.kind='.$c['kind']; break; }
    if(($c['schema']['type']??'')!=='object'){ $metaOk=false; $badMeta=$name.'.schema'; break; }
}
h1check('catalog-registry-metadata-complete',$metaOk,$badMeta);

// 2. Admin reads the catalog: route wins over /ai/{command}, shape is stable.
$out=h1catalog();
$rows=h1rows((array)$out['data']);
h1check('catalog-admin-200',$out['status']===200&&($out['data']['count']??0)===$baseCount,json_encode(['status'=>$out['status'],'count'=>$out['data']['count']??null,'base'=>$baseCount]));
h1check('catalog-admin-lists-all',count($rows)===$baseCount&&isset($rows['search-stories'],$rows['queue-morning-mail']),implode(',',array_keys($rows)));
$allAllowed=true; $shapeOk=true;
foreach($rows as $row){
    if(($row['allowed']??null)!==true) $allAllowed=false;
    foreach(['name','description','ability','kind','maps_to','schema','allowed'] as $k) if(!array_key_exists($k,$row)) $shapeOk=false;
}
h1check('catalog-admin-shape-ok',$shapeOk);
h1check('catalog-admin-allowed-all',$allAllowed);
h1check('catalog-kind-plan',$rows['bulk-publish']['kind']==='plan'&&$rows['plan-front-page']['kind']==='plan');
h1check('catalog-kind-read',$rows['search-stories']['kind']==='read');

// 3. A service identity with default scopes sees only the allowlist commands as allowed.
$svc=(int)wp_insert_user(['user_login'=>'catalog.hermes.'.$stamp,'user_email'=>"catalog.hermes.$stamp@example.invalid",'user_pass'=>wp_generate_password(24,true,true),'role'=>'subscriber']);
$wpdb->replace($wpdb->prefix.'bd_memberships',['user_id'=>$svc,'edition'=>'global','role'=>'hermes','languages'=>wp_json_encode([]),'sections'=>wp_json_encode([])]);
wp_set_current_user($svc);
$out=h1catalog(); $rows=h1rows((array)$out['data']);
h1check('catalog-service-200',$out['status']===200);
h1check('catalog-service-read-allowed',($rows['search-stories']['allowed']??null)===true);
h1check('catalog-service-create-allowed',($rows['create-draft']['allowed']??null)===true);
h1check('catalog-service-other-denied',($rows['propose-revision']['allowed']??null)===false&&($rows['bulk-publish']['allowed']??null)===false&&($rows['queue-post']['allowed']??null)===false&&($rows['queue-morning-mail']['allowed']??null)===false);

// 4. Narrow the service allowlist: the catalog follows Guard, not a second list.
if(function_exists('bd_guard_set_service_scopes')){
    $set=bd_guard_set_service_scopes($svc,['stories:read'],$admin);
    h1check('catalog-guard-scope-set',($set['ok']??false)===true,json_encode($set));
}
$out=h1catalog(); $rows=h1rows((array)$out['data']);
h1check('catalog-scope-narrow-follows',($rows['search-stories']['allowed']??null)===true&&($rows['create-draft']['allowed']??null)===false);
delete_user_meta($svc,'bd_service_scopes');
$out=h1catalog(); $rows=h1rows((array)$out['data']);
h1check('catalog-default-scope-restored',($rows['create-draft']['allowed']??null)===true);

// 5. An anonymous caller and a reader with no desk cannot read the catalog.
wp_set_current_user(0);
$out=h1catalog();
h1check('catalog-anonymous-401',$out['status']===401,(string)$out['status']);
$reader=(int)wp_insert_user(['user_login'=>'catalog.reader.'.$stamp,'user_email'=>"catalog.reader.$stamp@example.invalid",'user_pass'=>wp_generate_password(24,true,true),'role'=>'subscriber']);
wp_set_current_user($reader);
$out=h1catalog();
h1check('catalog-reader-denied',in_array($out['status'],[401,403],true),(string)$out['status']);
wp_delete_user($reader);

// 6. A plugin adds a command through bd_hermes_commands; bad entries are skipped.
$probe=function(array $map): array {
    $map['catalog-probe']=[
        'description'=>'Echo one value for the H1 test.',
        'ability'=>'stories:read','kind'=>'read','maps_to'=>'probe',
        'handler'=>'bd_hermes_catalog_probe_handler',
        'schema'=>['type'=>'object','required'=>['ping'],'properties'=>['ping'=>['type'=>'string']]],
    ];
    $map['catalog-bad-handler']=[
        'description'=>'Must never appear: the handler does not exist.',
        'ability'=>'stories:read','kind'=>'read','handler'=>'bd_no_such_handler_'.$GLOBALS['h1_fail'],
    ];
    $map['catalog-bad-kind']=[
        'description'=>'Unknown kind falls back to write.',
        'ability'=>'stories:read','kind'=>'execute','handler'=>'bd_hermes_catalog_probe_handler',
    ];
    $map['catalog-no-ability']=['description'=>'No ability: skipped.','kind'=>'read','handler'=>'bd_hermes_catalog_probe_handler'];
    return $map;
};
add_filter('bd_hermes_commands',$probe);
wp_set_current_user($admin);
$registry=bd_hermes_command_registry();
$out=h1catalog(); $rows=h1rows((array)$out['data']);
h1check('catalog-filter-adds-command',isset($rows['catalog-probe'])&&!isset($rows['catalog-bad-handler'])&&!isset($rows['catalog-no-ability']),implode(',',array_keys($rows)));
h1check('catalog-filter-kind-fallback',($rows['catalog-bad-kind']['kind']??'')==='write');
h1check('catalog-filter-count',count($rows)===$baseCount+2,(string)count($rows));
$out=h1ai('catalog-probe',['ping'=>'hello']);
h1check('catalog-filter-command-runs',$out['status']===200&&($out['data']['result']['pong']??false)===true&&($out['data']['result']['ping']??'')==='hello',json_encode($out['data']));
$out=h1ai('catalog-probe',[]);
h1check('catalog-filter-schema-required-400',$out['status']===400&&($out['data']['code']??'')==='bd_bad_request',json_encode($out['data']));
$out=h1ai('catalog-probe',['ping'=>123]);
h1check('catalog-filter-schema-type-400',$out['status']===400&&($out['data']['code']??'')==='bd_bad_request',json_encode($out['data']));
remove_filter('bd_hermes_commands',$probe);
$out=h1catalog();
h1check('catalog-filter-removed',($out['data']['count']??0)===$baseCount,(string)($out['data']['count']??0));

// 7. Existing commands run through the registry and validate their bodies.
$out=h1ai('search-stories',['limit'=>1]);
h1check('catalog-existing-command-runs',$out['status']===200&&($out['data']['executed']??false)===true&&($out['data']['maps_to']??'')==='search',json_encode(array_keys((array)$out['data'])));
$out=h1ai('search-stories',['limit'=>'not-a-number']);
h1check('catalog-schema-bad-type-400',$out['status']===400&&($out['data']['code']??'')==='bd_bad_request',json_encode($out['data']));
$out=h1ai('create-draft',['title'=>'missing desk fields']);
h1check('catalog-schema-missing-required-400',$out['status']===400&&($out['data']['code']??'')==='bd_bad_request',json_encode($out['data']));
$out=h1ai('propose-paywall',['id'=>1,'paywall_status'=>'bogus']);
h1check('catalog-schema-enum-400',$out['status']===400&&($out['data']['code']??'')==='bd_bad_request',json_encode($out['data']));
$out=h1ai('unknown-command-xyz',[]);
h1check('catalog-unknown-command-404',$out['status']===404&&($out['data']['code']??'')==='bd_unknown_command',json_encode($out['data']));

// 8. The service still cannot run a command outside its allowlist, even with a valid body.
wp_set_current_user($svc);
$out=h1ai('create-draft',['edition'=>'rome','language'=>'it','primary_section'=>'economy','title'=>'H1 denied']);
h1check('catalog-service-write-still-denied',$out['status']===403&&($out['data']['code']??'')==='bd_denied',json_encode($out['data']));

// 9. The admin screen shows the read-only catalog table.
wp_set_current_user($admin);
ob_start(); bd_admin_automation(); $html=(string)ob_get_clean();
h1check('catalog-admin-screen',str_contains($html,'Command catalog')&&str_contains($html,'search-stories')&&str_contains($html,'stories:read'));
$rows=(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $audit WHERE target=%s AND action=%s AND outcome='ok'",'ai:search-stories','ai:search'));
h1check('catalog-command-audit-kept',$rows>0,'rows='.$rows);


// 10. HG-000 helper: one-place registration, dry_run preview, schema check, permission and audit.
$reg=bd_hermes_command_registry();
$newCmds=['list-layout-versions','restore-layout-version','approve-placement','reject-placement','seo-settings-save','create-redirect','reader-set-status','queue-media-upload','media-rights-set','consent-settings-save','consent-purge','queue-transactional-mail','run-newsdesk','market-refresh','wire-refresh','save-series','save-blocks-settings','save-presentation','run-migration','trigger-backup','cancel-job','retry-job','statdesk-refresh'];
$missingNew=array_values(array_filter($newCmds,fn($n)=>!isset($reg[$n])));
h1check('catalog-new-commands-present', $missingNew===[], implode(',',$missingNew));
h1check('catalog-command-count-85-plus', count($reg)>=85, (string)count($reg));
$kindsOk=($reg['list-layout-versions']['kind']??'')==='read' && ($reg['restore-layout-version']['kind']??'')==='destructive' && ($reg['consent-purge']['kind']??'')==='destructive' && ($reg['run-migration']['kind']??'')==='destructive' && ($reg['trigger-backup']['kind']??'')==='destructive';
h1check('catalog-new-command-kinds', $kindsOk);
$GLOBALS['bd_helper_probe_hits']=0;
$helperOk=bd_hermes_register_command('helper-probe',[
    'description'=>'Helper probe command.',
    'ability'=>'seo:write','kind'=>'write','maps_to'=>'probe',
    'handler'=>function(array $params,int $uid): array { $GLOBALS['bd_helper_probe_hits']++; return ['ok'=>true,'echo'=>(string)($params['value']??'')]; },
    'schema'=>['type'=>'object','required'=>['value'],'properties'=>['value'=>['type'=>'string'],'dry_run'=>['type'=>'boolean']]],
]);
h1check('helper-registers-command', $helperOk && isset(bd_hermes_command_registry()['helper-probe']));
h1check('helper-rejects-bad-handler', bd_hermes_register_command('helper-bad',['description'=>'x','ability'=>'seo:write','handler'=>'no_such_callable_xyz'])===false);
$dry=bd_automation_run_ai_command('helper-probe',$admin,['value'=>'preview','dry_run'=>true]);
h1check('helper-dry-run-preview', !is_wp_error($dry) && ($dry['dry_run']??false)===true && (int)$GLOBALS['bd_helper_probe_hits']===0, is_wp_error($dry)?$dry->get_error_code():json_encode($dry));
$badBody=bd_automation_run_ai_command('helper-probe',$admin,['value'=>123]);
h1check('helper-schema-validated', is_wp_error($badBody) && $badBody->get_error_code()==='bd_bad_request');
$svcDeny=bd_automation_run_ai_command('helper-probe',$svc,['value'=>'nope']);
h1check('helper-permission-denied', is_wp_error($svcDeny) && $svcDeny->get_error_code()==='bd_denied');
$run=bd_automation_run_ai_command('helper-probe',$admin,['value'=>'hello']);
$auditRows=(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $audit WHERE target=%s AND outcome='ok'",'command:helper-probe'));
h1check('helper-runs-and-audits', !is_wp_error($run) && ($run['echo']??'')==='hello' && (int)$GLOBALS['bd_helper_probe_hits']===1 && $auditRows>0, 'rows='.$auditRows);
unset($GLOBALS['bd_hermes_registered_commands']['helper-probe']);

// --- cleanup ---
$wpdb->delete($wpdb->prefix.'bd_memberships',['user_id'=>$svc]);
wp_delete_user($svc);

echo "\n".$GLOBALS['h1_ok'].' passed, '.$GLOBALS['h1_fail']." failed\n";
