<?php
/**
 * Admin REST routes for status, quarantine review and a side-effect-free classifier test.
 * Namespace follows the Blank Desk rule: blank-desk/v1. Every route needs manage_options.
 */
declare(strict_types=1);
defined('ABSPATH')||exit;

add_action('rest_api_init','bd_spam_register_rest_routes');

function bd_spam_rest_permission(): bool {
    return current_user_can('manage_options');
}

function bd_spam_rest_payload(): array {
    $settings=bd_spam_settings();
    $stats=bd_spam_stats();
    $model=bd_spam_model();
    $counts=bd_spam_log_counts();
    $integrations=[];
    foreach(bd_spam_integrations() as $key=>$row) $integrations[$key]=['label'=>(string)$row['label'],'active'=>(bool)$row['active'],'detail'=>(string)$row['detail']];
    global $wpdb;
    $vocabulary=(int)$wpdb->get_var('SELECT COUNT(*) FROM '.bd_spam_table_tokens());
    return [
        'settings'=>[
            'enabled'=>(bool)$settings['enabled'],'protect_comments'=>(bool)$settings['protect_comments'],'protect_forms'=>(bool)$settings['protect_forms'],
            'mode'=>(string)$settings['mode'],'spam_threshold'=>(float)$settings['spam_threshold'],'hold_threshold'=>(float)$settings['hold_threshold'],
            'rate_limit'=>(int)$settings['rate_limit'],'rate_window'=>(int)$settings['rate_window'],'retention_days'=>(int)$settings['retention_days'],
        ],
        'stats'=>$stats,
        'model'=>['doc_spam'=>$model['doc_spam'],'doc_ham'=>$model['doc_ham'],'token_spam'=>$model['total_spam'],'token_ham'=>$model['total_ham'],'vocabulary'=>$vocabulary,'seed_version'=>$model['seed_version'],'updated_at'=>$model['updated_at']],
        'log'=>$counts,
        'integrations'=>$integrations,
        'blocklist_counts'=>array_map('count',bd_spam_lists_all('blocklist')),
        'allowlist_counts'=>array_map('count',bd_spam_lists_all('allowlist')),
    ];
}

function bd_spam_rest_row(array $row): array {
    $reasons=json_decode((string)($row['reasons']??'[]'),true);
    return [
        'id'=>(int)$row['id'],'source'=>(string)$row['source'],'source_ref'=>(int)$row['source_ref'],'form_ref'=>(string)$row['form_ref'],
        'verdict'=>(string)$row['verdict'],'status'=>(string)$row['status'],'score'=>(float)$row['score'],
        'reasons'=>is_array($reasons)?$reasons:[],'author'=>(string)$row['author'],'email'=>(string)$row['email'],
        'excerpt'=>(string)$row['excerpt'],'learned'=>(int)$row['learned'],'created_at'=>(string)$row['created_at'],'updated_at'=>(string)$row['updated_at'],
    ];
}

function bd_spam_register_rest_routes(): void {
    register_rest_route('blank-desk/v1','/spam',[
        'methods'=>'GET','callback'=>static fn(): array=>['ok'=>true,'data'=>bd_spam_rest_payload()],'permission_callback'=>'bd_spam_rest_permission',
    ]);
    register_rest_route('blank-desk/v1','/spam/quarantine',[
        'methods'=>'GET','permission_callback'=>'bd_spam_rest_permission',
        'callback'=>static function(WP_REST_Request $request): array {
            $result=bd_spam_log_query([
                'status'=>(string)($request->get_param('status')??'all'),
                'source'=>(string)($request->get_param('source')??''),
                'page'=>(int)($request->get_param('page')??1),
                'per_page'=>(int)($request->get_param('per_page')??20),
            ]);
            $result['rows']=array_map('bd_spam_rest_row',$result['rows']);
            return ['ok'=>true,'data'=>$result,'counts'=>bd_spam_log_counts()];
        },
    ]);
    register_rest_route('blank-desk/v1','/spam/quarantine/(?P<id>\d+)/feedback',[
        'methods'=>'POST','permission_callback'=>'bd_spam_rest_permission',
        'args'=>['feedback'=>['type'=>'string','enum'=>['spam','ham','delete'],'required'=>true]],
        'callback'=>static function(WP_REST_Request $request): array|WP_Error {
            $id=(int)$request->get_param('id');
            $decision=(string)$request->get_param('feedback');
            if(!bd_spam_log_get($id)) return new WP_Error('bd_spam_not_found','Quarantine item not found',['status'=>404]);
            if(!bd_spam_admin_review($id,$decision)) return new WP_Error('bd_spam_review_failed','Review decision failed',['status'=>500]);
            $row=$decision==='delete'?null:bd_spam_log_get($id);
            return ['ok'=>true,'id'=>$id,'feedback'=>$decision,'row'=>$row?bd_spam_rest_row($row):null,'stats'=>bd_spam_stats(),'counts'=>bd_spam_log_counts()];
        },
    ]);
    register_rest_route('blank-desk/v1','/spam/classify',[
        'methods'=>'POST','permission_callback'=>'bd_spam_rest_permission',
        'callback'=>static function(WP_REST_Request $request): array {
            $result=bd_spam_preview([
                'source'=>'preview','context'=>'form',
                'content'=>(string)($request->get_param('content')??$request->get_param('text')??''),
                'author'=>(string)($request->get_param('author')??''),
                'email'=>(string)($request->get_param('email')??''),
                'url'=>(string)($request->get_param('url')??''),
                'subject'=>(string)($request->get_param('subject')??''),
                'skip_ua'=>true,
            ]);
            return ['ok'=>true,'data'=>$result];
        },
    ]);
}
