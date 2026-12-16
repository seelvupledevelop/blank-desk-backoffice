<?php
/**
 * AI Desk Hermes bridge: signed inbound webhook, job polling and read-only
 * role/skill lists. All writes go through the job queue and policy check.
 *
 * Routes (namespace blank-desk/v1):
 *   POST /ai-desk/webhook
 *   GET  /ai-desk/jobs/{id}
 *   GET  /ai-desk/roles
 *   GET  /ai-desk/skills
 */
declare(strict_types=1);
defined('ABSPATH')||exit;

add_action('rest_api_init','bd_ai_bridge_routes');

function bd_ai_bridge_routes(): void {
    register_rest_route('blank-desk/v1','/ai-desk/webhook',[
        'methods'=>'POST','permission_callback'=>'__return_true','callback'=>'bd_ai_rest_webhook',
    ]);
    register_rest_route('blank-desk/v1','/ai-desk/jobs/(?P<id>\d+)',[
        'methods'=>'GET','permission_callback'=>'bd_ai_rest_can_read','callback'=>'bd_ai_rest_job',
    ]);
    register_rest_route('blank-desk/v1','/ai-desk/roles',[
        'methods'=>'GET','permission_callback'=>'bd_ai_rest_can_read','callback'=>'bd_ai_rest_roles',
    ]);
    register_rest_route('blank-desk/v1','/ai-desk/skills',[
        'methods'=>'GET','permission_callback'=>'bd_ai_rest_can_read','callback'=>'bd_ai_rest_skills',
    ]);
}

function bd_ai_rest_can_read(): bool {
    if(function_exists('bd_rest_can_read')) return (bool)bd_rest_can_read();
    return current_user_can('edit_posts')||current_user_can('manage_options');
}

/**
 * POST /blank-desk/v1/ai-desk/webhook.
 * Header x-signature = HMAC-SHA256 of the raw body (lower hex, optional sha256= prefix).
 * Header x-timestamp = Unix seconds; when present it must be within 300 seconds.
 *
 * @return array<string,mixed>|WP_Error
 */
function bd_ai_rest_webhook(WP_REST_Request $request) {
    $body=(string)$request->get_body();
    $secret=bd_ai_webhook_secret();
    if($secret===''){
        return new WP_Error('bd_ai_webhook_unconfigured','AI Desk webhook secret is not set',['status'=>503]);
    }
    $sig=strtolower(trim((string)$request->get_header('x-signature')));
    if(str_starts_with($sig,'sha256=')) $sig=substr($sig,7);
    if($sig===''||!hash_equals(hash_hmac('sha256',$body,$secret),$sig)){
        return new WP_Error('bd_ai_bad_signature','Bad signature',['status'=>401]);
    }
    $ts=trim((string)$request->get_header('x-timestamp'));
    if($ts!==''){
        if(!ctype_digit($ts)||abs(time()-(int)$ts)>300){
            return new WP_Error('bd_ai_bad_timestamp','Timestamp is outside the 300 second window',['status'=>401]);
        }
    }
    $hash=hash('sha256',$body);
    $seen=(string)get_option('bd_ai_webhook_seen','');
    if($seen!==''&&str_contains($seen,$hash)){
        return ['ok'=>true,'replay'=>true];
    }
    update_option('bd_ai_webhook_seen',substr($seen.$hash.',',-4096),false);

    $data=json_decode($body,true);
    if(!is_array($data)){
        return new WP_Error('bd_ai_bad_body','Body must be a JSON object',['status'=>400]);
    }
    $action=sanitize_key((string)($data['action']??'submit'));
    if($action!=='submit'){
        return new WP_Error('bd_ai_bad_action','action must be submit',['status'=>400]);
    }
    $role=sanitize_key((string)($data['role_key']??$data['role']??''));
    $command=sanitize_key((string)($data['command']??''));
    if($role==''||$command==''){
        return new WP_Error('bd_ai_bad_body','role and command are required',['status'=>400]);
    }
    $uid=bd_ai_webhook_user();
    if($uid<1) return new WP_Error('bd_ai_no_webhook_user','No user for the AI Desk webhook',['status'=>503]);

    $job=bd_ai_job_submit($data,$uid,'webhook');
    if(is_wp_error($job)){
        $err=$job->get_error_data();
        $status=is_array($err)&&isset($err['status'])?(int)$err['status']:400;
        return new WP_Error($job->get_error_code(),$job->get_error_message(),['status'=>$status]);
    }
    return [
        'ok'=>true,
        'replay'=>false,
        'job'=>$job,
        'state'=>(string)$job['state'],
        'blocked'=>(string)$job['state']==='blocked',
        'reasons'=>(array)($job['policy_reasons']??[]),
    ];
}

/** @return array<string,mixed>|WP_Error */
function bd_ai_rest_job(WP_REST_Request $request) {
    $id=(int)($request->get_param('id')??0);
    $job=bd_ai_job_get($id);
    if(!is_array($job)) return new WP_Error('bd_ai_job_not_found','Job not found',['status'=>404]);
    return ['ok'=>true,'job'=>$job];
}

function bd_ai_public_role(array $role): array {
    return [
        'role_key'=>(string)$role['role_key'],
        'label'=>(string)$role['label'],
        'level'=>(string)$role['level'],
        'desk'=>(string)$role['desk'],
        'allowed_commands'=>array_values((array)$role['allowed_commands']),
        'limits'=>(array)$role['limits'],
        'policy_version'=>(string)$role['policy_version'],
    ];
}

function bd_ai_public_skill(array $skill): array {
    return [
        'skill_key'=>(string)$skill['skill_key'],
        'name'=>(string)$skill['name'],
        'description'=>(string)$skill['description'],
        'role_key'=>(string)$skill['role_key'],
        'allowed_commands'=>array_values((array)$skill['allowed_commands']),
        'prompt_version'=>(string)$skill['prompt_version'],
        'source'=>(string)$skill['source'],
    ];
}

function bd_ai_rest_roles(): array {
    $roles=array_map('bd_ai_public_role',bd_ai_role_list(['active_only'=>true]));
    return ['ok'=>true,'count'=>count($roles),'roles'=>$roles];
}

function bd_ai_rest_skills(): array {
    $skills=array_map('bd_ai_public_skill',bd_ai_skill_list(['active_only'=>true]));
    return ['ok'=>true,'count'=>count($skills),'skills'=>$skills];
}

/** Add the AI Desk inbound route to the automation manifest. */
add_filter('bd_events_manifest',function($manifest): array {
    if(!is_array($manifest)) $manifest=[];
    if(!isset($manifest['inbound'])||!is_array($manifest['inbound'])) $manifest['inbound']=[];
    $manifest['inbound']['ai_desk']=[
        'route'=>'POST /wp-json/blank-desk/v1/ai-desk/webhook',
        'signature'=>'HMAC-SHA256 of the raw body in x-signature (optional sha256= prefix). Secret: option bd_ai_webhook_secret (falls back to bd_webhook_secret_ai, bd_webhook_secret_hermes, bd_webhook_secret).',
        'timestamp'=>'Optional x-timestamp (Unix seconds); must be within 300 seconds when present.',
        'body'=>[
            'action'=>'submit',
            'role'=>'role_key from AI Desk > Roles',
            'skill'=>'optional skill_key from AI Desk > Skills',
            'skill_version'=>'optional prompt version to check against the skill registry',
            'command'=>'registered command name',
            'params'=>'command parameters',
            'idempotency_key'=>'optional key; the same key returns the first job',
        ],
        'actor'=>'option bd_ai_webhook_user, else the execution user, else the first administrator',
        'replay'=>'A repeated body hash returns replay=true. A repeated idempotency_key returns the same job.',
        'reads'=>['GET /wp-json/blank-desk/v1/ai-desk/jobs/{id}','GET /wp-json/blank-desk/v1/ai-desk/roles','GET /wp-json/blank-desk/v1/ai-desk/skills'],
    ];
    return $manifest;
});
