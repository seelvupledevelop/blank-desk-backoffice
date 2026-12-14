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
    $cmds=json_decode((string)@file_get_contents(dirname(__DIR__,3).'/schemas/commands.json'),true);
    if(is_array($cmds)&&isset($cmds['commands'])) return array_keys((array)$cmds['commands']);
    return ['stories.review','stories.approve','frontpage.get','ads.get'];
}
/** A fixed, side-effect-free response for one alias (tests and the mock). */
function bd_cowboy_execute(string $command,array $args=[]): array {
    if(!in_array($command,bd_cowboy_aliases(),true)) return ['error'=>'unknown_command'];
    if(!bd_cowboy_mock()&&!bd_cowboy_configured()) return ['error'=>'not_configured'];
    bd_audit(0,"cowboy:$command",'execute','mock');
    return ['ok'=>true,'command'=>$command,'mock'=>true,'args'=>array_keys($args)];
}
add_action('rest_api_init',function(){
    register_rest_route('blank-desk/v1','/cowboy',[
        'methods'=>'GET',
        'permission_callback'=>'__return_true',
        'callback'=>function(){ return bd_cowboy_status(); },
    ]);
});
