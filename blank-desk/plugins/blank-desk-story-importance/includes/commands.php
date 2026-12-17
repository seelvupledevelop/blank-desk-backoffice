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
        'description'=>'Read category score, overall score, scope, category, tier, reasons, popup flag, homepage weight and source for one story.',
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
        'description'=>'Set scope, category, category score, overall score, tier, reasons, evidence, popup flag, popup expiry, homepage weight and source for one story. Partial input keeps the other fields. Editor writes lock the record against automatic and AI updates.',
        'ability'=>'importance:write','kind'=>'write','maps_to'=>'importance',
        'schema'=>['type'=>'object','required'=>['story_id'],'properties'=>[
            'story_id'=>['type'=>'integer','minimum'=>1],
            'scope'=>['type'=>'string','enum'=>Model::scopes()],
            'category'=>['type'=>'string','enum'=>array_keys(Model::categories())],
            'category_score'=>['type'=>'integer','minimum'=>0,'maximum'=>100],
            'overall_score'=>['type'=>'integer','minimum'=>0,'maximum'=>100],
            'probability_weight'=>['type'=>'number','minimum'=>0,'maximum'=>1000],
            'scored_revision'=>['type'=>'integer','minimum'=>0],
            'source'=>['type'=>'string','enum'=>array_keys(Model::sources())],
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
            foreach(['scope','category','category_score','overall_score','probability_weight','scored_revision','source','tier','score','reasons','evidence','popup_allowed','popup_priority','popup_expires_at','homepage_weight'] as $key){
                if(array_key_exists($key,$args)) $input[$key]=$args[$key];
            }
            $source=array_key_exists('source',$input)?(string)$input['source']:'command';
            $out=bd_importance_set($id,$input,$uid,$source);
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

/* ---------------- pins, curate and language gaps ---------------- */
add_action('plugins_loaded','bd_pin_register_commands',21);
function bd_pin_register_commands(): void {
    if(!function_exists('bd_hermes_register_command')) return;

    bd_hermes_register_command('list-story-pins',[
        'description'=>'List active front-page pins, optionally by desk, language and section. Omit section for front-page pins; pass all_sections=true to list every section together.',
        'ability'=>'importance:read','kind'=>'read','maps_to'=>'importance',
        'schema'=>['type'=>'object','properties'=>[
            'desk'=>['type'=>'string'],'language'=>['type'=>'string'],'section'=>['type'=>'string'],
            'all_sections'=>['type'=>'boolean'],'dry_run'=>['type'=>'boolean'],
        ]],
        'handler'=>function(array $args,int $uid): array|WP_Error {
            $list=bd_pin_list($args);
            return ['ok'=>true,'count'=>count($list),'pins'=>$list];
        },
    ]);

    bd_hermes_register_command('set-story-pin',[
        'description'=>'Pin one published story to the top of its desk front page or one section page. Needs a reason and an expiry (default 6 hours, maximum 24 hours, at most 2 front-page pins or 3 section pins per desk, language and section).',
        'ability'=>'importance:write','kind'=>'write','maps_to'=>'importance',
        'schema'=>['type'=>'object','required'=>['story_id','reason'],'properties'=>[
            'story_id'=>['type'=>'integer','minimum'=>1],
            'desk'=>['type'=>'string'],'language'=>['type'=>'string'],
            'section'=>['type'=>'string','description'=>'Optional section key: world, public-life, economy, culture, opinion, science or sport. Omit for the front page.'],
            'pin_rank'=>['type'=>'integer','minimum'=>1,'maximum'=>3],
            'reason'=>['type'=>'string','enum'=>bd_pin_reasons()],
            'expires_at'=>['type'=>'string'],
            'dry_run'=>['type'=>'boolean'],
        ]],
        'handler'=>function(array $args,int $uid): array|WP_Error {
            $out=bd_pin_set((int)($args['story_id']??0),$args,$uid,'hermes');
            if(is_wp_error($out)) return $out;
            return ['ok'=>true,'pin'=>$out];
        },
    ]);

    bd_hermes_register_command('clear-story-pin',[
        'description'=>'Remove the active pin for one story. Omit section to clear only the front-page pin; pass a section key to clear a section pin.',
        'ability'=>'importance:write','kind'=>'write','maps_to'=>'importance',
        'schema'=>['type'=>'object','required'=>['story_id'],'properties'=>[
            'story_id'=>['type'=>'integer','minimum'=>1],
            'desk'=>['type'=>'string'],'language'=>['type'=>'string'],
            'section'=>['type'=>'string'],
            'dry_run'=>['type'=>'boolean'],
        ]],
        'handler'=>function(array $args,int $uid): array|WP_Error {
            $section=array_key_exists('section',$args)?(string)$args['section']:'';
            $n=bd_pin_clear((int)($args['story_id']??0),(string)($args['desk']??''),(string)($args['language']??''),$uid,$section);
            return ['ok'=>true,'cleared'=>$n];
        },
    ]);

    bd_hermes_register_command('list-section-pins',[
        'description'=>'List active section-page pins for the seven main sections, optionally by desk, language and section.',
        'ability'=>'importance:read','kind'=>'read','maps_to'=>'importance',
        'schema'=>['type'=>'object','properties'=>[
            'desk'=>['type'=>'string'],'language'=>['type'=>'string'],
            'section'=>['type'=>'string','enum'=>bd_pin_section_keys()],
            'all_sections'=>['type'=>'boolean'],'dry_run'=>['type'=>'boolean'],
        ]],
        'handler'=>function(array $args,int $uid): array|WP_Error {
            $section=trim((string)($args['section']??''));
            if($section==='' && empty($args['all_sections'])){
                $args['all_sections']=true;
            }
            if($section!==''){ $args['section']=$section; }
            $list=array_values(array_filter(bd_pin_list($args),fn($p)=>(string)($p['section']??'')!==''));
            return ['ok'=>true,'count'=>count($list),'pins'=>$list];
        },
    ]);

    bd_hermes_register_command('set-section-pin',[
        'description'=>'Pin one published story to the top of one section page. The story must belong to that section. Needs a reason; default expiry 6 hours, maximum 24 hours and at most 3 pins per desk, language and section.',
        'ability'=>'importance:write','kind'=>'write','maps_to'=>'importance',
        'schema'=>['type'=>'object','required'=>['story_id','section','reason'],'properties'=>[
            'story_id'=>['type'=>'integer','minimum'=>1],
            'section'=>['type'=>'string','enum'=>bd_pin_section_keys()],
            'desk'=>['type'=>'string'],'language'=>['type'=>'string'],
            'pin_rank'=>['type'=>'integer','minimum'=>1,'maximum'=>3],
            'reason'=>['type'=>'string','enum'=>bd_pin_reasons()],
            'expires_at'=>['type'=>'string'],
            'dry_run'=>['type'=>'boolean'],
        ]],
        'handler'=>function(array $args,int $uid): array|WP_Error {
            $section=(string)($args['section']??'');
            if(bd_pin_section_key($section)==='') return new WP_Error('bd_pin_bad_section','Unknown section.',['status'=>400]);
            $out=bd_pin_set((int)($args['story_id']??0),$args,$uid,'hermes');
            if(is_wp_error($out)) return $out;
            return ['ok'=>true,'pin'=>$out];
        },
    ]);

    bd_hermes_register_command('clear-section-pin',[
        'description'=>'Remove the active section-page pin for one story on one section.',
        'ability'=>'importance:write','kind'=>'write','maps_to'=>'importance',
        'schema'=>['type'=>'object','required'=>['story_id','section'],'properties'=>[
            'story_id'=>['type'=>'integer','minimum'=>1],
            'section'=>['type'=>'string','enum'=>bd_pin_section_keys()],
            'desk'=>['type'=>'string'],'language'=>['type'=>'string'],
            'dry_run'=>['type'=>'boolean'],
        ]],
        'handler'=>function(array $args,int $uid): array|WP_Error {
            $n=bd_pin_clear(
                (int)($args['story_id']??0),(string)($args['desk']??''),(string)($args['language']??''),$uid,
                (string)($args['section']??'')
            );
            return ['ok'=>true,'cleared'=>$n];
        },
    ]);

    bd_hermes_register_command('pinpoint-section-stories',[
        'description'=>'Score the published stories of one desk, language and section, then pin the highest-scoring stories first on that section page (up to 3). Pass dry_run=true to see the ranking without writing pins.',
        'ability'=>'importance:write','kind'=>'write','maps_to'=>'importance',
        'schema'=>['type'=>'object','required'=>['desk','language','section'],'properties'=>[
            'desk'=>['type'=>'string'],'language'=>['type'=>'string'],
            'section'=>['type'=>'string','enum'=>bd_pin_section_keys()],
            'limit'=>['type'=>'integer','minimum'=>1,'maximum'=>3],
            'min_score'=>['type'=>'integer','minimum'=>0,'maximum'=>100],
            'reason'=>['type'=>'string','enum'=>bd_pin_reasons()],
            'expires_at'=>['type'=>'string'],
            'force'=>['type'=>'boolean','description'=>'Pin deterministic top stories even when the external model key is down.'],
            'dry_run'=>['type'=>'boolean'],
        ]],
        'handler'=>function(array $args,int $uid): array|WP_Error {
            $out=bd_section_pinpoint(
                (string)($args['desk']??''),(string)($args['language']??''),(string)($args['section']??''),$args
            );
            if(empty($out['ok'])) return new WP_Error('bd_section_pinpoint_bad',$out['error']??'Could not pinpoint section stories',['status'=>400]);
            return $out;
        },
    ]);

    bd_hermes_register_command('curate-section-pages',[
        'description'=>'Section curate job: score every desk, language and section, then keep up to three pinpointed pins first on each section page.',
        'ability'=>'importance:write','kind'=>'write','maps_to'=>'importance',
        'schema'=>['type'=>'object','properties'=>['dry_run'=>['type'=>'boolean']]],
        'handler'=>function(array $args,int $uid): array|WP_Error {
            return bd_curate_run('sections');
        },
    ]);

    bd_hermes_register_command('curate-front-pages',[
        'description'=>'Hourly curate job: use only the four preset mixes. One global story score pass, refresh automatic importance, then keep up to two pins per desk and language. No per-desk or per-language AI job.',
        'ability'=>'importance:write','kind'=>'write','maps_to'=>'importance',
        'schema'=>['type'=>'object','properties'=>['dry_run'=>['type'=>'boolean']]],
        'handler'=>function(array $args,int $uid): array|WP_Error {
            return bd_curate_run('hourly');
        },
    ]);

    bd_hermes_register_command('refresh-reading-mix',[
        'description'=>'Daily mix job: drop stale pins, rebuild the preset mix summary for every desk, language and page, and list language gaps. Uses only the four preset mixes. No AI calls.',
        'ability'=>'importance:write','kind'=>'write','maps_to'=>'importance',
        'schema'=>['type'=>'object','properties'=>['dry_run'=>['type'=>'boolean']]],
        'handler'=>function(array $args,int $uid): array|WP_Error {
            return bd_curate_run('daily');
        },
    ]);

    bd_hermes_register_command('translation-gaps',[
        'description'=>'List desk and language pairs that have no published story yet.',
        'ability'=>'importance:read','kind'=>'read','maps_to'=>'importance',
        'schema'=>['type'=>'object','properties'=>['dry_run'=>['type'=>'boolean']]],
        'handler'=>function(array $args,int $uid): array|WP_Error {
            $gaps=bd_language_gaps();
            return ['ok'=>true,'count'=>count($gaps),'gaps'=>$gaps];
        },
    ]);

    bd_hermes_register_command('get-front-mix-presets',[
        'description'=>'Read the four allowed mix presets and the preconfigured preset for every desk, language and page (front page plus seven section pages). Hermes must use only these values.',
        'ability'=>'importance:read','kind'=>'read','maps_to'=>'importance',
        'schema'=>['type'=>'object','properties'=>[
            'desk'=>['type'=>'string','description'=>'Optional desk slug or code.'],
            'language'=>['type'=>'string'],
            'dry_run'=>['type'=>'boolean'],
        ]],
        'handler'=>function(array $args,int $uid): array|WP_Error {
            if(!function_exists('ec_front_mix_matrix')) return new WP_Error('ec_mix_missing','Mix preset matrix is not loaded.',['status'=>500]);
            $m=ec_front_mix_matrix();
            $desk=isset($args['desk'])&&function_exists('ec_code_to_slug')?ec_code_to_slug((string)$args['desk']):strtolower(trim((string)($args['desk']??'')));
            $lang=strtolower(trim((string)($args['language']??'')));
            if($desk!==''||$lang!==''){
                $filtered=[];
                foreach($m['scopes'] as $key=>$scope){
                    if($desk!==''&&$scope['desk']!==$desk) continue;
                    if($lang!==''&&$scope['language']!==$lang) continue;
                    $filtered[$key]=$scope;
                }
                $m['scopes']=$filtered;
            }
            return array_merge(['ok'=>true,'count'=>count($m['scopes'])],$m);
        },
    ]);

    bd_hermes_register_command('get-page-selection',[
        'description'=>'Read the full page slot plan for a desk, language and page (front or one of seven sections). Returns editor pin, required and probability slots with scores, probability, reason and gaps in detail mode.',
        'ability'=>'importance:read','kind'=>'read','maps_to'=>'importance',
        'schema'=>['type'=>'object','properties'=>[
            'desk'=>['type'=>'string','description'=>'Desk code or slug; default world.'],
            'language'=>['type'=>'string','description'=>'Language code; default en.'],
            'page'=>['type'=>'string','enum'=>array_merge(['front'],array_keys(Model::categories())),'description'=>'Page key: front or a section category.'],
            'detail'=>['type'=>'boolean','description'=>'Include internal scores, probability, reason and gaps. Default true for this command.'],
            'dry_run'=>['type'=>'boolean'],
        ]],
        'handler'=>function(array $args,int $uid): array|WP_Error {
            $detail=array_key_exists('detail',$args)?!empty($args['detail']):true;
            $plan=bd_page_selection_plan((string)($args['desk']??'world'),(string)($args['language']??'en'),(string)($args['page']??'front'),$detail);
            if(is_wp_error($plan)) return $plan;
            return $plan;
        },
    ]);

    bd_hermes_register_command('list-required-rules',[
        'description'=>'List custom required-slot rules and the allowed fixed rule keys. Optional filters: desk, language, page.',
        'ability'=>'importance:read','kind'=>'read','maps_to'=>'importance',
        'schema'=>['type'=>'object','properties'=>[
            'desk'=>['type'=>'string'],'language'=>['type'=>'string'],
            'page'=>['type'=>'string'],'dry_run'=>['type'=>'boolean'],
        ]],
        'handler'=>function(array $args,int $uid): array|WP_Error {
            $list=bd_required_rules_list($args);
            return ['ok'=>true,'allowed'=>bd_required_rules_allowed(),'count'=>count($list),'rules'=>$list];
        },
    ]);

    bd_hermes_register_command('set-required-rule',[
        'description'=>'Add a required-slot rule for one desk, language and page scope with a reason and future expiry (default 24 hours). Allowed rule keys: require_local, require_world, require_section, breaking_80.',
        'ability'=>'importance:write','kind'=>'write','maps_to'=>'importance',
        'schema'=>['type'=>'object','required'=>['desk','language','rule','reason'],'properties'=>[
            'desk'=>['type'=>'string'],'language'=>['type'=>'string'],
            'page'=>['type'=>'string','enum'=>array_merge(['front'],array_keys(Model::categories()))],
            'rule'=>['type'=>'string','enum'=>bd_required_rules_allowed()],
            'reason'=>['type'=>'string'],'expires_at'=>['type'=>'string'],
            'dry_run'=>['type'=>'boolean'],
        ]],
        'handler'=>function(array $args,int $uid): array|WP_Error {
            if(!empty($args['dry_run'])) return ['ok'=>true,'dry_run'=>true,'preview'=>$args];
            $entry=bd_required_rule_set($args,$uid,'hermes');
            if(is_wp_error($entry)) return $entry;
            return ['ok'=>true,'rule'=>$entry];
        },
    ]);

    bd_hermes_register_command('clear-required-rule',[
        'description'=>'Remove one custom required-slot rule by its id.',
        'ability'=>'importance:write','kind'=>'write','maps_to'=>'importance',
        'schema'=>['type'=>'object','required'=>['id'],'properties'=>[
            'id'=>['type'=>'string'],'dry_run'=>['type'=>'boolean'],
        ]],
        'handler'=>function(array $args,int $uid): array|WP_Error {
            $id=(string)($args['id']??'');
            if($id==='') return new WP_Error('bd_rule_id','id is required.',['status'=>400]);
            if(!empty($args['dry_run'])) return ['ok'=>true,'dry_run'=>true,'id'=>$id];
            return ['ok'=>true,'id'=>$id,'cleared'=>bd_required_rule_clear($id,$uid)];
        },
    ]);

    bd_hermes_register_command('set-front-mix-preset',[
        'description'=>'Set the mix preset for one desk and language. Allowed values: local (70/30), balanced (50/50), global (30/70), world (0/100). Pass clear=true to delete the override and return to the site default. Never accepts custom percentages.',
        'ability'=>'importance:write','kind'=>'write','maps_to'=>'importance',
        'schema'=>['type'=>'object','required'=>['desk','language'],'properties'=>[
            'desk'=>['type'=>'string'],
            'language'=>['type'=>'string'],
            'preset'=>['type'=>'string','enum'=>['local','balanced','global','world']],
            'clear'=>['type'=>'boolean','description'=>'Remove the desk/language override and use the site default.'],
            'dry_run'=>['type'=>'boolean'],
        ]],
        'handler'=>function(array $args,int $uid): array|WP_Error {
            if(!function_exists('ec_front_mix_set_preset')||!function_exists('ec_front_mix_clear_preset')) return new WP_Error('ec_mix_missing','Mix preset helper is not loaded.',['status'=>500]);
            $desk=strtolower(trim((string)($args['desk']??'')));
            if($desk!==''&&function_exists('ec_code_to_slug')) $desk=ec_code_to_slug($desk);
            $lang=strtolower(trim((string)($args['language']??'')));
            if($desk===''||$lang==='') return new WP_Error('ec_mix_scope','desk and language are required.',['status'=>400]);
            $clear=!empty($args['clear']);
            $preset=array_key_exists('preset',$args)?sanitize_key((string)$args['preset']):'';
            if($clear){
                $preview=['desk'=>$desk,'language'=>$lang,'clear'=>true,'preset'=>ec_front_mix_preset_key($desk,$lang)];
                if(!empty($args['dry_run'])) return ['ok'=>true,'dry_run'=>true,'preview'=>$preview];
                $saved=ec_front_mix_clear_preset($desk,$lang);
                return ['ok'=>true,'scope'=>$desk.'|'.$lang,'cleared'=>true,'mix'=>$saved];
            }
            if(!ec_front_mix_preset_key_valid($preset)) return new WP_Error('ec_mix_preset','Preset must be one of: local, balanced, global, world.',['status'=>400]);
            $preview=['desk'=>$desk,'language'=>$lang,'preset'=>$preset];
            if(!empty($args['dry_run'])) return ['ok'=>true,'dry_run'=>true,'preview'=>$preview];
            $saved=ec_front_mix_set_preset($desk,$lang,$preset);
            if(is_wp_error($saved)) return $saved;
            return ['ok'=>true,'scope'=>$desk.'|'.$lang,'mix'=>$saved];
        },
    ]);
}
