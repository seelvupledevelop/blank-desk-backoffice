<?php
/**
 * MCP tool catalog and dispatcher.
 *
 * Tools come from two places:
 * 1. Every mapped command in the Hermes/Cowboy registry (blank-desk-automation).
 *    The tool runs through bd_automation_run_ai_command(), so the permission check,
 *    schema validation and audit row are the same as /ai and the admin screen.
 * 2. Built-in site tools of this plugin: status, desk directory, plugin list,
 *    plugin on/off and single story approve/publish.
 *
 * Scopes: read < write < admin. Destructive tools need confirm=true (safe mode).
 * Any tool accepts dry_run=true to validate and return the plan without running.
 */
declare(strict_types=1);
defined('ABSPATH')||exit;

function bd_mcp_tool_scope(string $kind): string {
    return match($kind){
        'read'=>'read',
        'destructive'=>'admin',
        default=>'write',
    };
}

function bd_mcp_scope_allows(string $scope,string $required): bool {
    $rank=['read'=>1,'write'=>2,'admin'=>3];
    return ($rank[$scope]??0)>=($rank[$required]??99);
}

/** Force one JSON Schema to be an object with a properties map. */
function bd_mcp_object_schema(array $schema): array {
    $schema['type']='object';
    if(!isset($schema['properties'])||!is_array($schema['properties'])||$schema['properties']===[]){
        $schema['properties']=(object)[];
    }
    return $schema;
}

/** Built-in tools of this plugin. */
function bd_mcp_builtin_tools(): array {
    $empty=['type'=>'object','properties'=>(object)[]];
    $out=[
        'site-status'=>[
            'description'=>'Read site health: WordPress and PHP version, plugin counts, schema version, desks, tools.',
            'kind'=>'read','required_scope'=>'read','inputSchema'=>$empty,
        ],
        'desk-directory'=>[
            'description'=>'List the Global desk and every local city desk: code, country, city and languages.',
            'kind'=>'read','required_scope'=>'read','inputSchema'=>$empty,
        ],
        'list-plugins'=>[
            'description'=>'List installed plugins with version and active state. Default: Blank Desk plugins only.',
            'kind'=>'read','required_scope'=>'admin',
            'inputSchema'=>['type'=>'object','properties'=>[
                'all'=>['type'=>'boolean','description'=>'Include every plugin, not only blank-desk-* .'],
            ]],
        ],
        'set-plugin-state'=>[
            'description'=>'Activate or deactivate one Blank Desk plugin. Safe mode: pass confirm=true. Supports dry_run=true.',
            'kind'=>'destructive','required_scope'=>'admin','confirm'=>true,
            'inputSchema'=>['type'=>'object','required'=>['plugin','active'],'properties'=>[
                'plugin'=>['type'=>'string','description'=>'Plugin folder slug, for example blank-desk-seo.'],
                'active'=>['type'=>'boolean'],
                'confirm'=>['type'=>'boolean','description'=>'Must be true to apply the change.'],
                'dry_run'=>['type'=>'boolean','description'=>'Preview only; change nothing.'],
            ]],
        ],
        'approve-story'=>[
            'description'=>'Approve one story by ID. Same permission check and audit row as the editorial screen.',
            'kind'=>'write','required_scope'=>'write',
            'inputSchema'=>['type'=>'object','required'=>['id'],'properties'=>[
                'id'=>['type'=>'integer'],'dry_run'=>['type'=>'boolean'],
            ]],
        ],
        'publish-story'=>[
            'description'=>'Publish one approved story by ID. Same permission check and audit row as the editorial screen.',
            'kind'=>'write','required_scope'=>'write',
            'inputSchema'=>['type'=>'object','required'=>['id'],'properties'=>[
                'id'=>['type'=>'integer'],'dry_run'=>['type'=>'boolean'],
            ]],
        ],
        'execute-plan'=>[
            'description'=>'Run one saved bulk approve or publish plan by job_id and digest. Safe mode: pass confirm=true. Supports dry_run=true.',
            'kind'=>'destructive','required_scope'=>'admin','confirm'=>true,
            'inputSchema'=>['type'=>'object','required'=>['job_id','digest'],'properties'=>[
                'job_id'=>['type'=>'integer'],
                'digest'=>['type'=>'string'],
                'confirm'=>['type'=>'boolean','description'=>'Must be true to apply the plan.'],
                'dry_run'=>['type'=>'boolean','description'=>'Preview only; change nothing.'],
            ]],
        ],
        'get-newspaper-layout'=>[
            'description'=>'Read the newspaper layout for one edition (YYYY-MM-DD) or the latest edition. Admin or a service identity with the newspaper:read scope.',
            'kind'=>'read','required_scope'=>'admin',
            'inputSchema'=>['type'=>'object','properties'=>[
                'edition'=>['type'=>'string','description'=>'Edition date YYYY-MM-DD. Leave out for the latest.'],
            ]],
        ],
        'save-newspaper-layout'=>[
            'description'=>'Save the newspaper layout for one edition (pages, articles, ads). Admin or a service identity with the newspaper:write scope. Supports dry_run=true.',
            'kind'=>'write','required_scope'=>'admin',
            'inputSchema'=>['type'=>'object','required'=>['edition','layout'],'properties'=>[
                'edition'=>['type'=>'string','description'=>'Edition date YYYY-MM-DD.'],
                'layout'=>['type'=>'object','description'=>'Layout JSON: pages with articles and ads.'],
                'dry_run'=>['type'=>'boolean'],
            ]],
        ],
        'get-global-front-page'=>[
            'description'=>'Read the Global desk front-page list: story IDs and their titles, status, desk and URL.',
            'kind'=>'read','required_scope'=>'read','inputSchema'=>$empty,
        ],
        'save-global-front-page'=>[
            'description'=>'Save the Global desk front-page list as published story IDs in display order. Global list only; desk front pages are separate. Admin or a service identity with the front:write scope. Supports dry_run=true.',
            'kind'=>'write','required_scope'=>'write',
            'inputSchema'=>['type'=>'object','required'=>['ids'],'properties'=>[
                'ids'=>['type'=>'array','description'=>'Published bd_story IDs in display order. Empty list clears it.'],
                'dry_run'=>['type'=>'boolean'],
            ]],
        ],
    ];
    // Read tools for every plugin, plus webhook operations. Defined in reads.php.
    if(function_exists('bd_mcp_ext_defs')){
        foreach(bd_mcp_ext_defs() as $name=>$t){
            $out[$name]=$t;
        }
    }
    return $out;
}

/** Full tool catalog: registry commands plus built-in tools. */
function bd_mcp_tools(): array {
    $tools=[];
    foreach(bd_mcp_builtin_tools() as $name=>$t){
        $tools[$name]=[
            'name'=>$name,
            'description'=>$t['description'],
            'kind'=>$t['kind'],
            'required_scope'=>$t['required_scope'],
            'confirm'=>!empty($t['confirm']),
            'source'=>'builtin',
            'inputSchema'=>$t['inputSchema'],
        ];
    }
    $builtins=array_keys(bd_mcp_builtin_tools());
    if(function_exists('bd_hermes_command_registry')){
        foreach(bd_hermes_command_registry() as $name=>$c){
            // The built-in tools are listed once, with their own handler and safe-mode flag.
            if(in_array((string)$name,$builtins,true)) continue;
            $kind=(string)($c['kind']??'write');
            $tools[(string)$name]=[
                'name'=>(string)$name,
                'description'=>(string)($c['description']??''),
                'kind'=>$kind,
                'required_scope'=>bd_mcp_tool_scope($kind),
                'confirm'=>($kind==='destructive'),
                'source'=>'registry',
                'inputSchema'=>bd_mcp_object_schema(is_array($c['schema']??null)?$c['schema']:[]),
            ];
        }
    }
    return $tools;
}

/** tools/list rows: name, description, inputSchema only. */
function bd_mcp_tools_public(): array {
    $out=[];
    foreach(bd_mcp_tools() as $t){
        $out[]=['name'=>$t['name'],'description'=>$t['description'],'inputSchema'=>$t['inputSchema']];
    }
    return $out;
}

/** Validate tool arguments against the tool schema. Returns an error text or null. */
function bd_mcp_validate_tool(array $tool,array $args): ?string {
    $schema=(array)($tool['inputSchema']??[]);
    if(function_exists('bd_hermes_validate_params')) return bd_hermes_validate_params($schema,$args);
    foreach((array)($schema['required']??[]) as $req){
        if(!array_key_exists((string)$req,$args)) return 'body.'.((string)$req).' is required';
    }
    $props=$schema['properties']??[];
    if(is_object($props)) $props=(array)$props;
    foreach((array)$props as $k=>$p){
        if(!array_key_exists((string)$k,$args)||!is_array($p)) continue;
        $v=$args[$k]; $t=(string)($p['type']??'');
        $ok=match($t){
            'string'=>is_string($v),
            'integer'=>is_int($v)||(is_string($v)&&preg_match('/^-?\d+$/',$v)===1),
            'number'=>is_int($v)||is_float($v)||(is_string($v)&&is_numeric($v)),
            'boolean'=>is_bool($v)||in_array($v,[0,1,'0','1'],true),
            'array'=>is_array($v),
            'object'=>is_array($v),
            default=>true,
        };
        if(!$ok) return 'body.'.$k.' must be '.$t;
    }
    return null;
}

/**
 * Run one tool for one user. Shared by MCP calls, WP-CLI and the admin screen.
 * Returns an array on success or WP_Error with an error code on refusal.
 */
function bd_mcp_call_tool(string $name,array $args,int $uid,string $scope,string $surface='mcp'): array|WP_Error {
    $name=preg_replace('/[^a-z0-9_-]/','',strtolower(trim($name)))?:'';
    $tools=bd_mcp_tools();
    if($name===''||!isset($tools[$name])) return new WP_Error('bd_mcp_unknown_tool','Unknown tool: '.$name,['status'=>404]);
    $tool=$tools[$name];
    if(!bd_mcp_scope_allows($scope,(string)$tool['required_scope'])){
        bd_mcp_audit($uid,'mcp:'.$name,'call','denied');
        return new WP_Error('bd_mcp_denied','This key scope cannot call '.$name,['status'=>403]);
    }
    $confirm=false; $dryRun=false;
    if(array_key_exists('confirm',$args)){ $confirm=filter_var($args['confirm'],FILTER_VALIDATE_BOOLEAN); unset($args['confirm']); }
    if(array_key_exists('dry_run',$args)){ $dryRun=filter_var($args['dry_run'],FILTER_VALIDATE_BOOLEAN); unset($args['dry_run']); }
    if(!empty($tool['confirm'])&&!$confirm){
        bd_mcp_audit($uid,'mcp:'.$name,'call','confirm_required');
        return new WP_Error('bd_mcp_confirm_required','Safe mode: pass confirm=true to run '.$name,['status'=>412]);
    }
    $bad=bd_mcp_validate_tool($tool,$args);
    if($bad!==null){
        bd_mcp_audit($uid,'mcp:'.$name,'call','bad_request');
        return new WP_Error('bd_mcp_bad_request',$bad,['status'=>400]);
    }
    if($dryRun){
        bd_mcp_audit($uid,'mcp:'.$name,'call','dry_run');
        return ['ok'=>true,'dry_run'=>true,'tool'=>$name,'args'=>$args];
    }
    if(($tool['source']??'')==='registry'){
        if(!function_exists('bd_automation_run_ai_command')) return new WP_Error('bd_mcp_unavailable','Automation plugin is not active',['status'=>501]);
        if(!empty($tool['confirm'])) $args['confirm']=true;
        $out=bd_automation_run_ai_command($name,$uid,$args,$surface);
    } else {
        $out=bd_mcp_run_builtin($name,$args,$uid);
    }
    if(is_wp_error($out)){
        bd_mcp_audit($uid,'mcp:'.$name,'call','error');
        return $out;
    }
    bd_mcp_audit($uid,'mcp:'.$name,'call','ok');
    return is_array($out)?$out:['result'=>$out];
}

/** Built-in tool handlers. */
function bd_mcp_run_builtin(string $name,array $args,int $uid): array|WP_Error {
    switch($name){
        case 'site-status': return bd_mcp_site_status();
        case 'desk-directory': return bd_mcp_desk_directory();
        case 'list-plugins': return bd_mcp_list_plugins($args,$uid);
        case 'set-plugin-state': return bd_mcp_set_plugin_state($args,$uid);
        case 'approve-story': return bd_mcp_story_action('approve',(int)($args['id']??0),$uid);
        case 'publish-story': return bd_mcp_story_action('publish',(int)($args['id']??0),$uid);
        case 'execute-plan': return bd_mcp_execute_plan($args,$uid);
        case 'get-newspaper-layout': return bd_mcp_newspaper_layout($args,$uid,'get');
        case 'save-newspaper-layout': return bd_mcp_newspaper_layout($args,$uid,'save');
        case 'get-global-front-page': return bd_mcp_global_front_page($args,$uid,'get');
        case 'save-global-front-page': return bd_mcp_global_front_page($args,$uid,'save');
    }
    if(function_exists('bd_mcp_ext_defs')&&isset(bd_mcp_ext_defs()[$name])&&function_exists('bd_mcp_run_extended_tool')){
        return bd_mcp_run_extended_tool($name,$args,$uid);
    }
    return new WP_Error('bd_mcp_unknown_tool','Unknown tool: '.$name,['status'=>404]);
}

function bd_mcp_site_status(): array {
    $out=[
        'name'=>'blank-desk-mcp',
        'version'=>BD_MCP_VERSION,
        'wordpress'=>get_bloginfo('version'),
        'php'=>PHP_VERSION,
    ];
    if(function_exists('bd_rest_health')){
        $h=bd_rest_health();
        $out['schema']=$h['schema']??get_option('bd_schema_version');
        $out['desks']=isset($h['editions'])?(is_array($h['editions'])?count($h['editions']):(int)$h['editions']):count((array)get_option('bd_editions',[]));
        $out['health_ok']=!empty($h['ok']);
    } else {
        $out['schema']=get_option('bd_schema_version');
        $out['desks']=count((array)get_option('bd_editions',[]));
    }
    if(function_exists('bd_plugin_dirs')) $out['blank_desk_plugins']=count(bd_plugin_dirs());
    $out['tools']=count(bd_mcp_tools());
    $out['automation']=function_exists('bd_automation_run_ai_command')?'active':'absent';
    return $out;
}

function bd_mcp_desk_directory(): array {
    if(function_exists('bd_directory')) return bd_directory();
    $eds=(array)get_option('bd_editions',[]);
    $desks=[];
    foreach($eds as $e){
        $code=(string)($e['code']??'');
        if($code==='') continue;
        $desks[]=[
            'code'=>$code,
            'segment'=>(string)($e['segment']??$code),
            'languages'=>array_keys((array)($e['languages']??[])),
            'primary_language'=>(string)($e['primary_language']??''),
            'country'=>(string)($e['country']??''),
            'city'=>(string)($e['city']??''),
        ];
    }
    return ['desks'=>$desks,'desk_count'=>count($desks),'sections'=>(array)get_option('bd_sections',[])];
}

function bd_mcp_list_plugins(array $args,int $uid): array|WP_Error {
    if(!user_can($uid,'activate_plugins')) return new WP_Error('bd_mcp_denied','Denied',['status'=>403]);
    if(!function_exists('get_plugins')) require_once ABSPATH.'wp-admin/includes/plugin.php';
    $all=get_plugins();
    $active=(array)get_option('active_plugins',[]);
    $wantAll=!empty($args['all']);
    $out=[]; $count=0;
    foreach($all as $file=>$meta){
        $slug=str_contains((string)$file,'/')?dirname((string)$file):basename((string)$file,'.php');
        if(!$wantAll&&!str_starts_with($slug,'blank-desk-')) continue;
        $count++;
        $out[]=[
            'slug'=>$slug,
            'name'=>(string)($meta['Name']??$slug),
            'version'=>(string)($meta['Version']??''),
            'active'=>in_array((string)$file,$active,true),
        ];
    }
    return ['count'=>$count,'plugins'=>$out];
}

function bd_mcp_set_plugin_state(array $args,int $uid): array|WP_Error {
    if(!user_can($uid,'activate_plugins')) return new WP_Error('bd_mcp_denied','Denied',['status'=>403]);
    if(!function_exists('get_plugins')) require_once ABSPATH.'wp-admin/includes/plugin.php';
    $slug=sanitize_text_field((string)($args['plugin']??''));
    if(!preg_match('/^blank-desk-[a-z0-9-]+$/',$slug)) return new WP_Error('bd_mcp_bad_request','Only blank-desk-* plugins can be toggled',['status'=>400]);
    $file=$slug.'/'.$slug.'.php';
    $all=get_plugins();
    if(!isset($all[$file])) return new WP_Error('bd_mcp_not_found','Plugin not installed: '.$slug,['status'=>404]);
    $want=filter_var($args['active'],FILTER_VALIDATE_BOOLEAN);
    $isActive=in_array($file,(array)get_option('active_plugins',[]),true);
    if($isActive===$want) return ['ok'=>true,'plugin'=>$slug,'active'=>$want,'changed'=>false];
    if($want){
        $res=activate_plugin($file);
        if(is_wp_error($res)) return new WP_Error('bd_mcp_activate_failed',$res->get_error_message(),['status'=>500]);
    } else {
        deactivate_plugins($file);
    }
    return ['ok'=>true,'plugin'=>$slug,'active'=>$want,'changed'=>true];
}

/** Ability used when Hermes/Cowboy calls a built-in tool as a command. */
function bd_mcp_tool_ability(string $name): string {
    return match($name){
        'site-status'=>'site:read',
        'desk-directory'=>'desks:read',
        'list-plugins'=>'plugins:read',
        'set-plugin-state'=>'plugins:manage',
        'approve-story'=>'stories:approve',
        'publish-story'=>'stories:publish',
        'execute-plan'=>'stories:execute',
        'get-newspaper-layout'=>'newspaper:read',
        'save-newspaper-layout'=>'newspaper:write',
        'get-global-front-page'=>'front:read',
        'save-global-front-page'=>'front:write',
        default=>(function_exists('bd_mcp_ext_ability')?bd_mcp_ext_ability($name):'')?:'mcp:'.$name,
    };
}

/**
 * Hermes/Cowboy native access: register every built-in tool as a mapped command.
 * The ability gate is bd_automation_authorize(); the handler runs the same tool code
 * as the MCP endpoint, so safe mode (confirm=true), dry_run and audit are shared.
 */
add_filter('bd_hermes_commands',function($map){
    if(!is_array($map)) $map=[];
    foreach(bd_mcp_builtin_tools() as $name=>$t){
        $toolName=(string)$name;
        $map[$toolName]=[
            'description'=>(string)$t['description'],
            'ability'=>bd_mcp_tool_ability($toolName),
            'kind'=>(string)$t['kind'],
            'maps_to'=>'mcp',
            'handler'=>function(WP_REST_Request $r) use ($toolName){
                $d=$r->get_json_params();
                $args=is_array($d)?$d:[];
                $uid=function_exists('bd_rest_actor')?bd_rest_actor():get_current_user_id();
                return bd_mcp_call_tool($toolName,$args,$uid,'admin','ai');
            },
            'schema'=>(array)$t['inputSchema'],
        ];
    }
    return $map;
},10,1);

/** One machine-readable guide for AI clients: endpoint, auth, safety, how and all tools. No secrets. */
function bd_mcp_manifest(): array {
    return [
        'name'=>'blank-desk-mcp',
        'version'=>BD_MCP_VERSION,
        'protocol'=>'mcp',
        'transport'=>'streamable-http',
        'endpoint'=>rest_url('blank-desk/v1/mcp'),
        'methods'=>['initialize','notifications/initialized','ping','tools/list','tools/call','resources/list','resources/templates/list','resources/read','prompts/list','prompts/get'],
        'auth'=>[
            'header'=>'Authorization: Bearer <key>',
            'key_create'=>'Settings -> Blank Desk MCP, or: wp bd-mcp key create --name=<name> --user=<login> --scope=read|write|admin',
            'storage'=>'The key is shown once and stored only as a SHA-256 hash.',
            'scopes'=>[
                'read'=>'read tools only',
                'write'=>'read, plan and write tools',
                'admin'=>'all tools, plus list-plugins and set-plugin-state',
            ],
        ],
        'safety'=>[
            'safe_mode'=>'Destructive tools need confirm=true.',
            'dry_run'=>'Any tool accepts dry_run=true: validate and return the plan, change nothing.',
            'rate_limit'=>'Per key per minute, default 120.',
            'audit'=>'One bd_audit row per call (target mcp:<tool>).',
        ],
        'how'=>[
            'Create a key: Settings -> Blank Desk MCP, or wp bd-mcp key create --name=<name> --user=<login> --scope=write.',
            'POST JSON-RPC 2.0 to the endpoint with Authorization: Bearer <key>. Start with initialize, then tools/list, then tools/call.',
            'Read first, then plan, then write. Add dry_run=true to preview. Add confirm=true for destructive tools.',
            'GET the endpoint for readiness: name, version, key count, tool count, status ready or no_keys.',
        ],
        'connect'=>['claude_code'=>'claude mcp add --transport http blank-desk <endpoint> --header "Authorization: Bearer <key>"'],
        'resources'=>function_exists('bd_mcp_resources_list')?[
            'list'=>'resources/list',
            'templates'=>'resources/templates/list',
            'read'=>'resources/read',
            'uris'=>['blankdesk://front-page/global','blankdesk://newspaper/latest','blankdesk://story/{id}','blankdesk://newspaper/{edition}'],
            'templates_list'=>bd_mcp_resource_templates(),
        ]:[],
        'prompts'=>function_exists('bd_mcp_prompts_list')?[
            'list'=>'prompts/list',
            'get'=>'prompts/get',
            'prompts'=>bd_mcp_prompts_list(),
        ]:[],
        'tools_count'=>count(bd_mcp_tools()),
        'tools'=>bd_mcp_tools_public(),
    ];
}

/** True for a site admin, or a service identity that Guard grants the ability to. */
function bd_mcp_admin_or_service(int $uid,string $ability): bool {
    if(user_can($uid,'manage_options')) return true;
    return function_exists('bd_has_service') && bd_has_service($uid) && function_exists('bd_automation_authorize') && bd_automation_authorize($uid,$ability);
}

/** Newspaper layout: get one edition (or latest) or save one edition. Same rules as /newspaper-layout. */
function bd_mcp_newspaper_layout(array $args,int $uid,string $op): array|WP_Error {
    $edition=sanitize_text_field((string)($args['edition']??''));
    if(!bd_mcp_admin_or_service($uid,$op==='get'?'newspaper:read':'newspaper:write')) return new WP_Error('bd_mcp_denied','Denied',['status'=>403]);
    if($op==='get'){
        if(function_exists('bd_rest_newspaper_get')){
            $req=new WP_REST_Request('GET','/blank-desk/v1/newspaper-layout');
            if($edition!=='') $req->set_param('edition',$edition);
            return bd_rest_newspaper_get($req);
        }
        if(!function_exists('bd_newspaper_get')||!function_exists('bd_newspaper_valid_edition')) return new WP_Error('bd_mcp_unavailable','Newspaper layout service is not active',['status'=>501]);
        if($edition!==''){
            if(!bd_newspaper_valid_edition($edition)) return new WP_Error('bd_newspaper_date','Use YYYY-MM-DD',['status'=>400]);
            $row=bd_newspaper_get($edition);
        } else $row=bd_newspaper_latest();
        if($row===null) return new WP_Error('bd_newspaper_not_found','No layout for this edition',['status'=>404]);
        return $row;
    }
    $layout=$args['layout']??null;
    if(!is_array($layout)) return new WP_Error('bd_mcp_bad_request','layout must be an object',['status'=>400]);
    if(function_exists('bd_rest_newspaper_put')){
        $req=new WP_REST_Request('POST','/blank-desk/v1/newspaper-layout');
        $req->set_header('content-type','application/json');
        $req->set_body((string)wp_json_encode(['edition'=>$edition,'layout'=>$layout]));
        return bd_rest_newspaper_put($req);
    }
    if(!function_exists('bd_newspaper_put')||!function_exists('bd_newspaper_valid_edition')) return new WP_Error('bd_mcp_unavailable','Newspaper layout service is not active',['status'=>501]);
    if(!bd_newspaper_valid_edition($edition)) return new WP_Error('bd_newspaper_date','edition must be YYYY-MM-DD',['status'=>400]);
    $ok=bd_newspaper_put($edition,$layout);
    if(!$ok) return new WP_Error('bd_newspaper_write','Could not write layout',['status'=>500]);
    if(function_exists('bd_audit')) bd_audit($uid,'newspaper:'.$edition,'layout_write','ok');
    return ['edition'=>$edition,'updated'=>true];
}

/** Global desk front-page list: read story IDs and rows, or save published story IDs. */
function bd_mcp_global_front_page(array $args,int $uid,string $op): array|WP_Error {
    if(!function_exists('bd_front_page_ids')||!function_exists('bd_front_page_set')) return new WP_Error('bd_mcp_unavailable','Front page service is not active',['status'=>501]);
    if($op==='get'){
        $ids=bd_front_page_ids(); $stories=[];
        foreach($ids as $id){
            $stories[]=[
                'id'=>$id,'title'=>get_the_title($id),'status'=>get_post_status($id),
                'edition'=>(string)get_post_meta($id,'bd_edition',true),
                'language'=>(string)get_post_meta($id,'bd_language',true),
                'primary_section'=>(string)get_post_meta($id,'bd_primary_section',true),
                'url'=>function_exists('bd_story_url')?bd_story_url($id):(string)get_permalink($id),
            ];
        }
        return ['ids'=>$ids,'count'=>count($ids),'stories'=>$stories,'note'=>'Global desk front-page list. Desk front pages are separate.'];
    }
    if(!bd_mcp_admin_or_service($uid,'front:write')) return new WP_Error('bd_mcp_denied','Denied',['status'=>403]);
    $raw=is_array($args['ids']??null)?$args['ids']:[];
    $ids=[];
    foreach($raw as $v){
        if(is_int($v)&&$v>0){ $ids[]=$v; continue; }
        if(is_string($v)&&preg_match('/^\d+$/',$v)===1&&(int)$v>0){ $ids[]=(int)$v; continue; }
        return new WP_Error('bd_mcp_bad_request','ids must be positive integers',['status'=>400]);
    }
    $ids=array_values(array_unique($ids));
    $bad=[]; foreach($ids as $id){ if(get_post_type($id)!=='bd_story'||get_post_status($id)!=='publish') $bad[]=$id; }
    if($bad!==[]) return new WP_Error('bd_mcp_bad_request','Only published stories can go on the Global front page: '.implode(', ',$bad),['status'=>400]);
    $before=bd_front_page_ids();
    bd_front_page_set($ids);
    $after=bd_front_page_ids();
    if(function_exists('bd_audit')) bd_audit($uid,'frontpage:global','save','ok');
    return ['ok'=>true,'ids'=>$after,'count'=>count($after),'changed'=>$before!==$after];
}

function bd_mcp_execute_plan(array $args,int $uid): array|WP_Error {
    $job=(int)($args['job_id']??0);
    $digest=sanitize_text_field((string)($args['digest']??''));
    if($job<1||$digest==='') return new WP_Error('bd_mcp_bad_request','job_id and digest are required',['status'=>400]);
    if(function_exists('bd_rest_execute')){
        $req=new WP_REST_Request('POST','/blank-desk/v1/commands/execute');
        $req->set_header('content-type','application/json');
        $req->set_body((string)wp_json_encode(['job_id'=>$job,'digest'=>$digest]));
        return bd_rest_execute($req);
    }
    if(function_exists('bd_bulk_execute')){
        $out=bd_bulk_execute($job,$digest,$uid);
        if(isset($out['error'])) return new WP_Error('bd_'.((string)$out['error']),(string)$out['error'],['status'=>409]);
        return $out;
    }
    return new WP_Error('bd_mcp_unavailable','Automation bulk service is not active',['status'=>501]);
}

function bd_mcp_story_action(string $action,int $id,int $uid): array|WP_Error {
    if($id<1) return new WP_Error('bd_mcp_bad_request','id is required',['status'=>400]);
    if(get_post_type($id)!=='bd_story') return new WP_Error('bd_mcp_not_found','Story not found: '.$id,['status'=>404]);
    if($action==='publish'){
        if(function_exists('bd_rest_publish')){
            $req=new WP_REST_Request('POST','/blank-desk/v1/stories/'.$id.'/publish');
            $req->set_param('id',$id);
            return bd_rest_publish($req);
        }
        if(function_exists('bd_publish')){
            $out=bd_publish($id,$uid);
            if(isset($out['error'])) return new WP_Error('bd_'.((string)$out['error']),(string)$out['error'],['status'=>409]);
            return $out;
        }
        return new WP_Error('bd_mcp_unavailable','Editorial publish service is not active',['status'=>501]);
    }
    if(function_exists('bd_rest_approve')){
        $req=new WP_REST_Request('POST','/blank-desk/v1/stories/'.$id.'/approve');
        $req->set_param('id',$id);
        return bd_rest_approve($req);
    }
    if(function_exists('bd_approve')){
        $out=bd_approve($id,$uid);
        if(isset($out['error'])) return new WP_Error('bd_'.((string)$out['error']),(string)$out['error'],['status'=>409]);
        return $out;
    }
    return new WP_Error('bd_mcp_unavailable','Editorial approve service is not active',['status'=>501]);
}
