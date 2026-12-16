<?php
/**
 * MCP over Streamable HTTP at /wp-json/blank-desk/v1/mcp.
 * JSON-RPC 2.0 methods: initialize, notifications/initialized, ping, tools/list, tools/call.
 * The server is stateless: the API key in the Authorization header is the whole session.
 */
declare(strict_types=1);
defined('ABSPATH')||exit;

add_action('rest_api_init',function(): void {
    register_rest_route('blank-desk/v1','/mcp',[
        ['methods'=>'GET','callback'=>'bd_mcp_rest_status','permission_callback'=>'__return_true'],
        ['methods'=>'POST','callback'=>'bd_mcp_rest_handle','permission_callback'=>'__return_true'],
    ]);
});

/** GET /blank-desk/v1/mcp: readiness surface. No secrets, no key names. */
function bd_mcp_rest_status(WP_REST_Request $r): array {
    global $wpdb;
    $count=0;
    $t=bd_mcp_keys_table();
    if(bd_mcp_ext_table_exists($t)) $count=(int)$wpdb->get_var("SELECT COUNT(*) FROM $t WHERE enabled=1 AND revoked_at IS NULL");
    return [
        'name'=>'blank-desk-mcp',
        'version'=>BD_MCP_VERSION,
        'protocol'=>'mcp',
        'transport'=>'streamable-http',
        'endpoint'=>rest_url('blank-desk/v1/mcp'),
        'auth'=>'Authorization: Bearer <key>',
        'keys'=>$count,
        'tools'=>count(bd_mcp_tools()),
        'status'=>$count>0?'ready':'no_keys',
    ];
}

function bd_mcp_rpc_result($id,$result): array {
    return ['jsonrpc'=>'2.0','id'=>$id,'result'=>$result];
}

function bd_mcp_rpc_error($id,int $code,string $message): array {
    return ['jsonrpc'=>'2.0','id'=>$id,'error'=>['code'=>$code,'message'=>$message]];
}

function bd_mcp_json($payload,int $status): WP_REST_Response {
    $resp=new WP_REST_Response($payload,$status);
    $resp->header('Content-Type','application/json; charset=utf-8');
    return $resp;
}

/** POST /blank-desk/v1/mcp: JSON-RPC 2.0 entry point. */
function bd_mcp_rest_handle(WP_REST_Request $r): WP_REST_Response {
    $key=bd_mcp_authenticate($r);
    if(is_wp_error($key)){
        $data=$key->get_error_data();
        $st=is_array($data)?(int)($data['status']??401):401;
        $resp=bd_mcp_json(bd_mcp_rpc_error(null,-32001,$key->get_error_message()),$st);
        if($st===401) $resp->header('WWW-Authenticate','Bearer realm="blank-desk-mcp"');
        return $resp;
    }
    $msg=json_decode((string)$r->get_body(),true);
    if(json_last_error()!==JSON_ERROR_NONE){
        return bd_mcp_json(bd_mcp_rpc_error(null,-32700,'Parse error'),400);
    }
    if(is_array($msg)&&array_is_list($msg)){
        $out=[];
        foreach($msg as $one){
            $res=bd_mcp_handle_message($one,$key);
            if($res!==null) $out[]=$res;
        }
        if($out===[]) return new WP_REST_Response(null,202);
        return bd_mcp_json($out,200);
    }
    $res=bd_mcp_handle_message($msg,$key);
    if($res===null) return new WP_REST_Response(null,202);
    return bd_mcp_json($res,200);
}

/** Handle one JSON-RPC message. Null means "notification: no response". */
function bd_mcp_handle_message($msg,array $key): ?array {
    if(!is_array($msg)) return bd_mcp_rpc_error(null,-32600,'Invalid Request');
    $id=$msg['id']??null;
    $method=(string)($msg['method']??'');
    $isNotification=!array_key_exists('id',$msg);
    if($method===''){
        return $isNotification?null:bd_mcp_rpc_error($id,-32600,'Invalid Request');
    }
    // Notifications (notifications/initialized, notifications/cancelled) are accepted with no reply.
    if($isNotification) return null;
    switch($method){
        case 'initialize':
            $pv=(string)($msg['params']['protocolVersion']??'');
            $support=['2025-06-18','2025-03-26','2024-11-05'];
            return bd_mcp_rpc_result($id,[
                'protocolVersion'=>in_array($pv,$support,true)?$pv:'2025-06-18',
                'capabilities'=>[
                    'tools'=>['listChanged'=>false],
                    'resources'=>['listChanged'=>false,'subscribe'=>false],
                    'prompts'=>['listChanged'=>false],
                ],
                'serverInfo'=>['name'=>'blank-desk-mcp','version'=>BD_MCP_VERSION],
                'instructions'=>'Blank Desk MCP server. Call tools/list to see the tools, resources/list for the front page, newspaper layout and story text, and prompts/list for ready newsroom jobs. Read first, then plan, then write. Destructive tools need confirm=true. Add dry_run=true to preview any tool without a change.',
            ]);
        case 'ping':
            return bd_mcp_rpc_result($id,(object)[]);
        case 'tools/list':
            return bd_mcp_rpc_result($id,['tools'=>bd_mcp_tools_public()]);
        case 'resources/list':
            return bd_mcp_rpc_result($id,['resources'=>bd_mcp_resources_list((int)$key['user_id'])]);
        case 'resources/templates/list':
            return bd_mcp_rpc_result($id,['resourceTemplates'=>bd_mcp_resource_templates()]);
        case 'resources/read':
            $params=is_array($msg['params']??null)?$msg['params']:[];
            $uri=trim((string)($params['uri']??''));
            if($uri==='') return bd_mcp_rpc_error($id,-32602,'Resource uri is required');
            $out=bd_mcp_resource_read($uri,(int)$key['user_id']);
            if(is_wp_error($out)){
                $code=$out->get_error_code()==='bd_mcp_not_found'?-32002:-32602;
                return bd_mcp_rpc_error($id,$code,$out->get_error_message());
            }
            return bd_mcp_rpc_result($id,$out);
        case 'prompts/list':
            return bd_mcp_rpc_result($id,['prompts'=>bd_mcp_prompts_list()]);
        case 'prompts/get':
            $params=is_array($msg['params']??null)?$msg['params']:[];
            $name=(string)($params['name']??'');
            if($name==='') return bd_mcp_rpc_error($id,-32602,'Prompt name is required');
            $args=is_array($params['arguments']??null)?$params['arguments']:[];
            $out=bd_mcp_prompt_get($name,$args);
            if(is_wp_error($out)) return bd_mcp_rpc_error($id,-32602,$out->get_error_message());
            return bd_mcp_rpc_result($id,$out);
        case 'tools/call':
            $params=is_array($msg['params']??null)?$msg['params']:[];
            $name=(string)($params['name']??'');
            $args=is_array($params['arguments']??null)?$params['arguments']:[];
            if($name==='') return bd_mcp_rpc_error($id,-32602,'Tool name is required');
            $tools=bd_mcp_tools();
            if(!isset($tools[$name])) return bd_mcp_rpc_error($id,-32602,'Unknown tool: '.$name);
            $out=bd_mcp_call_tool($name,$args,(int)$key['user_id'],(string)$key['scope'],'mcp');
            if(is_wp_error($out)){
                return bd_mcp_rpc_result($id,[
                    'content'=>[['type'=>'text','text'=>$out->get_error_message()]],
                    'isError'=>true,
                    'structuredContent'=>['error'=>$out->get_error_code(),'message'=>$out->get_error_message()],
                ]);
            }
            $text=(string)wp_json_encode($out,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
            $sc=$out;
            if($sc===[]){ $sc=(object)[]; }
            elseif(array_is_list($sc)){ $sc=['items'=>$sc]; }
            return bd_mcp_rpc_result($id,[
                'content'=>[['type'=>'text','text'=>$text]],
                'isError'=>false,
                'structuredContent'=>$sc,
            ]);
        default:
            return bd_mcp_rpc_error($id,-32601,'Method not found: '.$method);
    }
}
