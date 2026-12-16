<?php
/**
 * Hermes / MCP commands for AI Desk.
 * Commands join the shared command registry when blank-desk-automation is active.
 * The registry wrapper handles permission, schema, dry_run, confirm and audit.
 */
declare(strict_types=1);
defined('ABSPATH')||exit;

use EclecticEdition\BlankDesk\AiDesk\Policy;

add_action('plugins_loaded','bd_ai_register_commands',20);

function bd_ai_register_commands(): void {
    if(!function_exists('bd_hermes_register_command')) return;

    bd_hermes_register_command('list-ai-roles',[
        'description'=>'List AI worker roles with level, desk, allowed commands, limits and active flag.',
        'ability'=>'ai:read','kind'=>'read','maps_to'=>'ai-desk',
        'schema'=>['type'=>'object','properties'=>[
            'active_only'=>['type'=>'boolean'],
            'level'=>['type'=>'string','enum'=>Policy::LEVELS],
            'dry_run'=>['type'=>'boolean'],
        ]],
        'handler'=>function(array $args,int $uid): array {
            $roles=bd_ai_role_list(['active_only'=>!empty($args['active_only']),'level'=>(string)($args['level']??'')]);
            return ['ok'=>true,'count'=>count($roles),'roles'=>$roles];
        },
    ]);

    bd_hermes_register_command('get-ai-role',[
        'description'=>'Read one AI worker role by role_key.',
        'ability'=>'ai:read','kind'=>'read','maps_to'=>'ai-desk',
        'schema'=>['type'=>'object','required'=>['role_key'],'properties'=>[
            'role_key'=>['type'=>'string'],
            'dry_run'=>['type'=>'boolean'],
        ]],
        'handler'=>function(array $args,int $uid): array|WP_Error {
            $key=sanitize_key((string)($args['role_key']??''));
            $role=$key!==''?bd_ai_role_get($key):null;
            if(!is_array($role)) return new WP_Error('bd_ai_role_not_found','Role not found',['status'=>404]);
            return ['ok'=>true,'role'=>$role];
        },
    ]);

    bd_hermes_register_command('save-ai-role',[
        'description'=>'Create or update one AI worker role. Partial input keeps the other fields.',
        'ability'=>'ai:write','kind'=>'write','maps_to'=>'ai-desk',
        'schema'=>['type'=>'object','required'=>['role_key'],'properties'=>[
            'role_key'=>['type'=>'string'],
            'label'=>['type'=>'string'],
            'level'=>['type'=>'string','enum'=>Policy::LEVELS],
            'desk'=>['type'=>'string'],
            'allowed_commands'=>['type'=>'array'],
            'max_stories_per_day'=>['type'=>'integer','minimum'=>0,'maximum'=>10000],
            'languages'=>['type'=>'array'],
            'dry_run_only'=>['type'=>'boolean'],
            'publish_forbidden'=>['type'=>'boolean'],
            'policy_version'=>['type'=>'string'],
            'active'=>['type'=>'boolean'],
            'dry_run'=>['type'=>'boolean'],
        ]],
        'handler'=>function(array $args,int $uid): array|WP_Error {
            $role=bd_ai_role_save($args);
            if(is_wp_error($role)) return $role;
            return ['ok'=>true,'role'=>$role];
        },
    ]);

    bd_hermes_register_command('list-ai-skills',[
        'description'=>'List AI skills in the WordPress skill registry with role binding, allowed commands, prompt version and source.',
        'ability'=>'ai:read','kind'=>'read','maps_to'=>'ai-desk',
        'schema'=>['type'=>'object','properties'=>[
            'role_key'=>['type'=>'string'],
            'active_only'=>['type'=>'boolean'],
            'dry_run'=>['type'=>'boolean'],
        ]],
        'handler'=>function(array $args,int $uid): array {
            $skills=bd_ai_skill_list(['active_only'=>!empty($args['active_only']),'role_key'=>(string)($args['role_key']??'')]);
            return ['ok'=>true,'count'=>count($skills),'skills'=>$skills];
        },
    ]);

    bd_hermes_register_command('get-ai-skill',[
        'description'=>'Read one AI skill by skill_key.',
        'ability'=>'ai:read','kind'=>'read','maps_to'=>'ai-desk',
        'schema'=>['type'=>'object','required'=>['skill_key'],'properties'=>[
            'skill_key'=>['type'=>'string'],
            'dry_run'=>['type'=>'boolean'],
        ]],
        'handler'=>function(array $args,int $uid): array|WP_Error {
            $key=sanitize_key((string)($args['skill_key']??''));
            $skill=$key!==''?bd_ai_skill_get($key):null;
            if(!is_array($skill)) return new WP_Error('bd_ai_skill_not_found','Skill not found',['status'=>404]);
            return ['ok'=>true,'skill'=>$skill];
        },
    ]);

    bd_hermes_register_command('save-ai-skill',[
        'description'=>'Create or update one skill entry in the WordPress skill registry. Hermes keeps the prompt text; this stores the role binding, allowed commands and prompt version.',
        'ability'=>'ai:write','kind'=>'write','maps_to'=>'ai-desk',
        'schema'=>['type'=>'object','required'=>['skill_key'],'properties'=>[
            'skill_key'=>['type'=>'string'],
            'name'=>['type'=>'string'],
            'description'=>['type'=>'string'],
            'role_key'=>['type'=>'string'],
            'allowed_commands'=>['type'=>'array'],
            'prompt_version'=>['type'=>'string'],
            'source'=>['type'=>'string','enum'=>['hermes','local']],
            'active'=>['type'=>'boolean'],
            'dry_run'=>['type'=>'boolean'],
        ]],
        'handler'=>function(array $args,int $uid): array|WP_Error {
            $skill=bd_ai_skill_save($args);
            if(is_wp_error($skill)) return $skill;
            return ['ok'=>true,'skill'=>$skill];
        },
    ]);

    bd_hermes_register_command('sync-ai-skills',[
        'description'=>'Upsert a list of skills sent by Hermes. Each item needs skill_key; other fields are optional. Returns created, updated and invalid counts.',
        'ability'=>'ai:write','kind'=>'write','maps_to'=>'ai-desk',
        'schema'=>['type'=>'object','required'=>['skills'],'properties'=>[
            'skills'=>['type'=>'array'],
            'dry_run'=>['type'=>'boolean'],
        ]],
        'handler'=>function(array $args,int $uid): array|WP_Error {
            $skills=$args['skills']??null;
            if(!is_array($skills)) return new WP_Error('bd_ai_bad_skills','skills must be an array',['status'=>400]);
            $res=bd_ai_skills_sync($skills);
            return ['ok'=>true,'created'=>(int)$res['created'],'updated'=>(int)$res['updated'],'invalid'=>(int)$res['invalid'],'errors'=>(array)$res['errors']];
        },
    ]);

    bd_hermes_register_command('list-ai-jobs',[
        'description'=>'List AI Desk jobs with state, role, skill, command and timestamps.',
        'ability'=>'ai:read','kind'=>'read','maps_to'=>'ai-desk',
        'schema'=>['type'=>'object','properties'=>[
            'state'=>['type'=>'string','enum'=>['queued','running','awaiting_approval','done','rejected','failed','blocked']],
            'role_key'=>['type'=>'string'],
            'skill_key'=>['type'=>'string'],
            'limit'=>['type'=>'integer','minimum'=>1,'maximum'=>200],
            'dry_run'=>['type'=>'boolean'],
        ]],
        'handler'=>function(array $args,int $uid): array {
            $jobs=bd_ai_job_list($args);
            return ['ok'=>true,'count'=>count($jobs),'jobs'=>$jobs];
        },
    ]);

    bd_hermes_register_command('get-ai-job',[
        'description'=>'Read one AI Desk job by job_id.',
        'ability'=>'ai:read','kind'=>'read','maps_to'=>'ai-desk',
        'schema'=>['type'=>'object','required'=>['job_id'],'properties'=>[
            'job_id'=>['type'=>'integer','minimum'=>1],
            'dry_run'=>['type'=>'boolean'],
        ]],
        'handler'=>function(array $args,int $uid): array|WP_Error {
            $job=bd_ai_job_get((int)($args['job_id']??0));
            if(!is_array($job)) return new WP_Error('bd_ai_job_not_found','Job not found',['status'=>404]);
            return ['ok'=>true,'job'=>$job];
        },
    ]);

    bd_hermes_register_command('submit-ai-job',[
        'description'=>'Submit one job for an AI role and skill. Use target_command for the command to run (the REST command name is submit-ai-job). The policy check decides: run now (level A safe), wait for human approval (level B/C or dangerous command) or block.',
        'ability'=>'ai:write','kind'=>'write','maps_to'=>'ai-desk',
        'schema'=>['type'=>'object','required'=>['role_key','target_command'],'properties'=>[
            'role_key'=>['type'=>'string'],
            'skill_key'=>['type'=>'string'],
            'skill_version'=>['type'=>'string'],
            'target_command'=>['type'=>'string'],
            'params'=>['type'=>'object'],
            'idempotency_key'=>['type'=>'string'],
            'dry_run'=>['type'=>'boolean'],
        ]],
        'handler'=>function(array $args,int $uid): array|WP_Error {
            $in=[
                'role_key'=>(string)($args['role_key']??''),
                'skill_key'=>(string)($args['skill_key']??''),
                'skill_version'=>(string)($args['skill_version']??''),
                'command'=>(string)($args['target_command']??''),
                'idempotency_key'=>(string)($args['idempotency_key']??''),
                'params'=>is_array($args['params']??null)?$args['params']:[],
            ];
            $job=bd_ai_job_submit($in,$uid,'command');
            if(is_wp_error($job)) return $job;
            return ['ok'=>true,'job'=>$job,'reused'=>!empty($job['reused']),'state'=>(string)$job['state']];
        },
    ]);

    bd_hermes_register_command('approve-ai-job',[
        'description'=>'Approve one awaiting AI Desk job and run its command as the approver. Needs human approval rights.',
        'ability'=>'ai:approve','kind'=>'write','maps_to'=>'ai-desk',
        'schema'=>['type'=>'object','required'=>['job_id'],'properties'=>[
            'job_id'=>['type'=>'integer','minimum'=>1],
            'note'=>['type'=>'string'],
            'dry_run'=>['type'=>'boolean'],
        ]],
        'handler'=>function(array $args,int $uid): array|WP_Error {
            $job=bd_ai_job_approve((int)($args['job_id']??0),$uid,(string)($args['note']??''));
            if(is_wp_error($job)) return $job;
            return ['ok'=>true,'job'=>$job,'state'=>(string)$job['state']];
        },
    ]);

    bd_hermes_register_command('reject-ai-job',[
        'description'=>'Reject one awaiting AI Desk job. The command never runs. Needs human approval rights.',
        'ability'=>'ai:approve','kind'=>'write','maps_to'=>'ai-desk',
        'schema'=>['type'=>'object','required'=>['job_id'],'properties'=>[
            'job_id'=>['type'=>'integer','minimum'=>1],
            'reason'=>['type'=>'string'],
            'dry_run'=>['type'=>'boolean'],
        ]],
        'handler'=>function(array $args,int $uid): array|WP_Error {
            $note=(string)($args['reason']??$args['note']??'');
            $job=bd_ai_job_reject((int)($args['job_id']??0),$uid,$note);
            if(is_wp_error($job)) return $job;
            return ['ok'=>true,'job'=>$job,'state'=>(string)$job['state']];
        },
    ]);

    bd_hermes_register_command('get-ai-audit',[
        'description'=>'Read AI Desk audit rows with filters: role, skill, job, story, command, actor type, state, days and limit.',
        'ability'=>'ai:read','kind'=>'read','maps_to'=>'ai-desk',
        'schema'=>['type'=>'object','properties'=>[
            'role_key'=>['type'=>'string'],
            'skill_key'=>['type'=>'string'],
            'job_id'=>['type'=>'integer','minimum'=>0],
            'story_id'=>['type'=>'integer','minimum'=>0],
            'command'=>['type'=>'string'],
            'actor_type'=>['type'=>'string','enum'=>['ai','human','system']],
            'state'=>['type'=>'string'],
            'days'=>['type'=>'integer','minimum'=>1,'maximum'=>3650],
            'limit'=>['type'=>'integer','minimum'=>1,'maximum'=>200],
            'dry_run'=>['type'=>'boolean'],
        ]],
        'handler'=>function(array $args,int $uid): array {
            $filter=[];
            foreach(['role_key','skill_key','job_id','story_id','command','actor_type','state','days','limit'] as $key){
                if(!array_key_exists($key,$args)) continue;
                $filter[$key]=$args[$key];
            }
            // The automation runner injects the route command name; it is not a filter value.
            if(($filter['command']??'')==='get-ai-audit') unset($filter['command']);
            $rows=bd_ai_audit_list($filter);
            return ['ok'=>true,'count'=>count($rows),'rows'=>$rows];
        },
    ]);
}
