<?php
/**
 * Cowboy / Hermes: the readiness surface.
 * Not configured: no token set -> the status route says so and nothing runs.
 * Mock (BD_COWBOY_MOCK=1): alias lookups return a fixed, side-effect-free
 * response, so the contract can be tested without the client.
 * Ready: BD_COWBOY_TOKEN set; the alias routes and /ai run on the existing
 * scoped service identity (a user with the cowboy membership role).
 */
declare(strict_types=1);
defined('ABSPATH')||exit;

function bd_cowboy_mock(): bool { $v=getenv('BD_COWBOY_MOCK'); return $v==='1'||(defined('BD_COWBOY_MOCK')&&constant('BD_COWBOY_MOCK')); }
function bd_cowboy_configured(): bool { $v=getenv('BD_COWBOY_TOKEN'); return ($v!==false&&$v!=='')||(defined('BD_COWBOY_TOKEN')&&constant('BD_COWBOY_TOKEN')!==''); }
function bd_cowboy_status(): array {
    return [
        'status'=>bd_cowboy_mock()?'mock':(bd_cowboy_configured()?'ready':'not_configured'),
        'aliases'=>bd_cowboy_aliases(),
        'note'=>'Narrow commands only: the alias map, never SQL, filesystem, shell or secrets.',
    ];
}
function bd_cowboy_aliases(): array {
    $cmds=json_decode((string)@file_get_contents(dirname(__DIR__).'/schemas/commands.json'),true);
    if(is_array($cmds)&&isset($cmds['commands'])) return array_values(array_map('strval',(array)$cmds['commands']));
    return ['stories.review','stories.approve','frontpage.get','ads.get'];
}
/** A fixed, side-effect-free response for one alias (tests and the mock). */
function bd_cowboy_execute(string $command,array $args=[]): array {
    // Aliases carry a dot (stories.review), and sanitize_key drops it, so keep the dot here.
    $command=preg_replace('/[^a-z0-9_.-]/','',strtolower(trim($command)));
    if(!in_array($command,bd_cowboy_aliases(),true)) return ['error'=>'unknown_command'];
    if(!bd_cowboy_mock()&&!bd_cowboy_configured()) return ['error'=>'not_configured'];
    $uid=get_current_user_id();
    if(function_exists('bd_automation_authorize')&&!bd_automation_authorize($uid,function_exists('bd_automation_command_ability')?bd_automation_command_ability($command):'unknown')) return ['error'=>'denied'];
    if(bd_cowboy_mock()){
        bd_audit($uid,"cowboy:$command",'execute','mock');
        return ['ok'=>true,'command'=>$command,'mock'=>true,'args'=>array_keys($args)];
    }
    // Configured Cowboy runs the same mapped command handler as REST and the admin UI.
    if(function_exists('bd_automation_run_ai_command')){
        $out=bd_automation_run_ai_command($command,$uid,$args,'cowboy');
        if(is_wp_error($out)) return ['error'=>$out->get_error_code(),'message'=>$out->get_error_message()];
        bd_audit($uid,"cowboy:$command",'execute','ok');
        return ['ok'=>true,'command'=>$command,'mock'=>false,'result'=>$out];
    }
    return ['error'=>'not_configured'];
}
add_action('rest_api_init',function(){
    register_rest_route('blank-desk/v1','/cowboy',[
        'methods'=>'GET',
        'permission_callback'=>'__return_true',
        'callback'=>function(){ return bd_cowboy_status(); },
    ]);
});
