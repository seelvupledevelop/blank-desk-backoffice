<?php
/**
 * Hermes / MCP commands for Story Importance.
 * Commands join the one command registry when blank-desk-automation is active.
 * The registry wrapper handles permission, schema, dry_run, confirm and audit.
 */
declare(strict_types=1);
defined('ABSPATH')||exit;

use EclecticEdition\BlankDesk\StoryImportance\Model;

add_action('plugins_loaded','bd_importance_register_commands',20);

function bd_importance_register_commands(): void {
    if(!function_exists('bd_hermes_register_command')) return;

    bd_hermes_register_command('get-story-importance',[
        'description'=>'Read score, tier, reasons, popup flag and homepage weight for one story.',
        'ability'=>'importance:read','kind'=>'read','maps_to'=>'importance',
        'schema'=>['type'=>'object','required'=>['story_id'],'properties'=>[
            'story_id'=>['type'=>'integer','minimum'=>1],
            'dry_run'=>['type'=>'boolean'],
        ]],
        'handler'=>function(array $args,int $uid): array|WP_Error {
            $id=(int)($args['story_id']??0);
            if($id<1||!get_post($id)) return new WP_Error('bd_importance_no_story','Story not found',['status'=>404]);
            return ['ok'=>true,'story_id'=>$id,'importance'=>bd_importance_get($id)];
        },
    ]);

    bd_hermes_register_command('set-story-importance',[
        'description'=>'Set tier, score, reasons, evidence, popup flag, popup expiry and homepage weight for one story. Partial input keeps the other fields.',
        'ability'=>'importance:write','kind'=>'write','maps_to'=>'importance',
        'schema'=>['type'=>'object','required'=>['story_id'],'properties'=>[
            'story_id'=>['type'=>'integer','minimum'=>1],
            'tier'=>['type'=>'string','enum'=>array_keys(Model::tiers())],
            'score'=>['type'=>'integer','minimum'=>0,'maximum'=>100],
            'reasons'=>['type'=>'array'],
            'evidence'=>['type'=>'array'],
            'popup_allowed'=>['type'=>'boolean'],
            'popup_priority'=>['type'=>'integer','minimum'=>0,'maximum'=>100],
            'popup_expires_at'=>['type'=>'string'],
            'homepage_weight'=>['type'=>'integer','minimum'=>0,'maximum'=>100],
            'dry_run'=>['type'=>'boolean'],
        ]],
        'handler'=>function(array $args,int $uid): array|WP_Error {
            $id=(int)($args['story_id']??0);
            if($id<1||!get_post($id)) return new WP_Error('bd_importance_no_story','Story not found',['status'=>404]);
            $input=[];
            foreach(['tier','score','reasons','evidence','popup_allowed','popup_priority','popup_expires_at','homepage_weight'] as $key){
                if(array_key_exists($key,$args)) $input[$key]=$args[$key];
            }
            $out=bd_importance_set($id,$input,$uid,'command');
            if(is_wp_error($out)) return $out;
            return ['ok'=>true,'story_id'=>$id,'importance'=>$out];
        },
    ]);

    bd_hermes_register_command('list-important-stories',[
        'description'=>'List stories by desk, language, tier, minimum score, popup flag and time window.',
        'ability'=>'importance:read','kind'=>'read','maps_to'=>'importance',
        'schema'=>['type'=>'object','properties'=>[
            'desk'=>['type'=>'string'],
            'language'=>['type'=>'string'],
            'tier'=>['type'=>'string','enum'=>array_keys(Model::tiers())],
            'min_score'=>['type'=>'integer','minimum'=>0,'maximum'=>100],
            'popup_allowed'=>['type'=>'boolean'],
            'status'=>['type'=>'string'],
            'days'=>['type'=>'integer','minimum'=>1,'maximum'=>365],
            'limit'=>['type'=>'integer','minimum'=>1,'maximum'=>100],
            'dry_run'=>['type'=>'boolean'],
        ]],
        'handler'=>function(array $args,int $uid): array|WP_Error {
            $list=bd_importance_list($args);
            return ['ok'=>true,'count'=>count($list),'stories'=>$list];
        },
    ]);

    bd_hermes_register_command('clear-story-importance',[
        'description'=>'Remove the saved importance record and cache for one story, so it returns to automatic. Safe mode: pass confirm=true.',
        'ability'=>'importance:write','kind'=>'destructive','maps_to'=>'importance',
        'schema'=>['type'=>'object','required'=>['story_id'],'properties'=>[
            'story_id'=>['type'=>'integer','minimum'=>1],
            'confirm'=>['type'=>'boolean'],
            'dry_run'=>['type'=>'boolean'],
        ]],
        'handler'=>function(array $args,int $uid): array|WP_Error {
            $id=(int)($args['story_id']??0);
            if($id<1||!get_post($id)) return new WP_Error('bd_importance_no_story','Story not found',['status'=>404]);
            $out=bd_importance_clear($id,$uid,'command');
            if(is_wp_error($out)) return $out;
            return ['ok'=>true,'story_id'=>$id,'cleared'=>true,'previous'=>$out['previous']??null];
        },
    ]);
}
