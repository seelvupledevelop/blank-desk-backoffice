<?php
/**
 * REST routes for JobDesk (admin only):
 *   GET  /blank-desk/v1/queue/items     items and counts
 *   POST /blank-desk/v1/queue/enqueue   queue one item (authorization, dedupe)
 *   POST /blank-desk/v1/queue/run       drain due items now
 */
declare(strict_types=1);
defined('ABSPATH')||exit;

add_action('rest_api_init',function(){
    register_rest_route('blank-desk/v1','/queue/items',[
        'methods'=>'GET','callback'=>'bd_sched_api_items',
        'permission_callback'=>function(){ return current_user_can('manage_options'); },
    ]);
    register_rest_route('blank-desk/v1','/queue/enqueue',[
        'methods'=>'POST','callback'=>'bd_sched_api_enqueue',
        'permission_callback'=>function(){ return current_user_can('manage_options'); },
    ]);
    register_rest_route('blank-desk/v1','/queue/run',[
        'methods'=>'POST','callback'=>'bd_sched_api_run',
        'permission_callback'=>function(){ return current_user_can('manage_options'); },
    ]);
});

function bd_sched_api_items(WP_REST_Request $req) {
    $status=(string)($req->get_param('status')?:'');
    $limit=max(1,min(200,(int)($req->get_param('limit')?:50)));
    return new WP_REST_Response(['ok'=>true,'health'=>bd_sched_health(),'items'=>bd_sched_items($limit,$status)],200);
}

function bd_sched_api_enqueue(WP_REST_Request $req) {
    $in=$req->get_json_params(); $in=is_array($in)?$in:[];
    $kind=(string)($in['kind']??'');
    $payload=is_array($in['payload']??null)?$in['payload']:[];
    $opts=['actor'=>'user','key'=>(string)($in['key']??''),'target'=>(string)($in['target']??''),'max_attempts'=>(int)($in['max_attempts']??3),'delay'=>(int)($in['delay']??0)];
    $r=bd_sched_enqueue($kind,$payload,$opts);
    return new WP_REST_Response($r,$r['ok']?200:403);
}

function bd_sched_api_run(WP_REST_Request $req) {
    return new WP_REST_Response(['ok'=>true,'result'=>bd_sched_run_due(20,true)],200);
}
