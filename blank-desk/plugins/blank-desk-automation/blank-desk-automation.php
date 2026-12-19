<?php
/**
 * Plugin Name: Blank Desk Automation
 * Description: REST API, Hermes/Cowboy commands, idempotency, webhooks, jobs.
 * Version: 0.5.0
 * Requires at least: 6.5
 * Requires PHP: 8.2
 * Author: Eclectic Edition
 * Text Domain: blank-desk-automation
 */
declare(strict_types=1);
defined('ABSPATH')||exit;

require_once __DIR__.'/includes/core-fallback.php';
// Editorial and distribution services are used only when their plugins are active.
require_once __DIR__.'/includes/cron.php';
require_once __DIR__.'/includes/h2-command-slice.php';
require_once __DIR__.'/includes/h2-handlers.php';
require_once __DIR__.'/includes/cowboy.php';
require_once __DIR__.'/includes/events.php';
use EclecticEdition\BlankDesk\{Search,Blocks,Workflow};

// --- Idempotency store (persisted, survives request). Key+digest => story id. ---
function bd_idem_get(string $key,string $digest): array {
    global $wpdb; $r=$wpdb->get_row($wpdb->prepare("SELECT * FROM {$wpdb->prefix}bd_idempotency WHERE k=%s",$key),ARRAY_A);
    if(!$r) return ['status'=>'new'];
    if(!hash_equals($r['digest'],$digest)) return ['status'=>'conflict'];
    return ['status'=>'reused','id'=>(int)$r['story_id']];
}
function bd_idem_put(string $key,string $digest,int $storyId): void {
    global $wpdb; $wpdb->replace("{$wpdb->prefix}bd_idempotency",['k'=>$key,'digest'=>$digest,'story_id'=>$storyId,'created_at'=>current_time('mysql')]);
}
function bd_bd_tables(): void {
    global $wpdb; require_once ABSPATH.'wp-admin/includes/upgrade.php'; $c=$wpdb->get_charset_collate();
    dbDelta("CREATE TABLE {$wpdb->prefix}bd_idempotency (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 k VARCHAR(191) NOT NULL,
 digest CHAR(64) NOT NULL,
 story_id BIGINT NOT NULL,
 created_at DATETIME NOT NULL,
 PRIMARY KEY (id),
 UNIQUE KEY k (k)
) $c;");
    if(function_exists('bd_events_install')) bd_events_install();
}
add_action('plugins_loaded','bd_bd_tables',5);

// --- Permission callbacks ---
function bd_rest_actor(): int { return get_current_user_id(); }
function bd_rest_can_read(): bool { $u=bd_rest_actor(); if($u<1) return false; return current_user_can('edit_posts') || bd_has_service($u) || !empty(bd_memberships_for($u)); }
function bd_has_service(int $u): bool {
    if(function_exists('bd_memberships_for')){
        foreach(bd_memberships_for($u) as $m) if(in_array((string)($m['role']??''),['hermes','cowboy'],true)) return true;
        return false;
    }
    global $wpdb; return (bool)$wpdb->get_var($wpdb->prepare("SELECT id FROM {$wpdb->prefix}bd_memberships WHERE user_id=%d AND role IN ('hermes','cowboy')",$u));
}
function bd_rest_can_write(): bool { return bd_rest_can_read(); }
function bd_rest_can_admin(): bool { return current_user_can('manage_options'); }
/** Shared permission gate for every automation surface: REST, MCP/Cowboy, webhooks, admin UI. */
function bd_automation_authorize(int $uid,string $ability,array $ctx=[]): bool {
    if($uid<1) return false;
    $isService=function_exists('bd_has_service')&&bd_has_service($uid);
    if($isService){
        // Fail closed: no allowlist function means no service ability is allowed.
        return function_exists('bd_guard_service_allowed') && bd_guard_service_allowed($uid,$ability);
    }
    if(user_can($uid,'manage_options')) return true;
    if(function_exists('bd_memberships_for')) return !empty(bd_memberships_for($uid));
    return user_can($uid,'edit_posts');
}
/**
 * Register one write/read command from any plugin in one place.
 * The handler receives (array $params, int $uid) and returns an array|WP_Error.
 * The wrapper checks bd_automation_authorize(), validates the schema, previews on
 * dry_run=true without calling the handler, needs confirm=true for destructive
 * commands, and writes one audit row. Returns false when the definition is bad.
 */
function bd_hermes_register_command(string $name, array $def): bool {
    $name = trim($name);
    if (!preg_match('/^[a-z][a-z0-9_-]*$/', $name)) return false;
    $handler = $def['handler'] ?? null;
    if (!is_callable($handler)) return false;
    $ability = strtolower(preg_replace('/[^a-z0-9:_-]/', '', (string)($def['ability'] ?? '')) ?? '');
    if ($ability === '') return false;
    $kind = strtolower((string)($def['kind'] ?? 'write'));
    if (!in_array($kind, ['read', 'write', 'plan', 'destructive'], true)) $kind = 'write';
    $schema = is_array($def['schema'] ?? null) ? $def['schema'] : ['type' => 'object'];
    $description = (string)($def['description'] ?? '');
    $mapsTo = trim((string)($def['maps_to'] ?? 'custom'));
    if ($mapsTo === '') $mapsTo = 'custom';
    $wrapped = function (WP_REST_Request $r) use ($name, $handler, $ability, $kind, $schema): array|WP_Error {
        $params = $r->get_json_params();
        if (!is_array($params)) $params = $r->get_params();
        if (!is_array($params)) $params = [];
        $attrs = $r->get_attributes();
        $uid = array_key_exists('bd_actor', $attrs) ? (int)$attrs['bd_actor'] : (function_exists('bd_rest_actor') ? bd_rest_actor() : get_current_user_id());
        if (!bd_automation_authorize($uid, $ability)) return new WP_Error('bd_denied', 'Denied', ['status' => 403]);
        $bad = bd_hermes_validate_params($schema, $params);
        if ($bad !== null) return new WP_Error('bd_bad_request', $bad, ['status' => 400]);
        if (!empty($params['dry_run']) && filter_var($params['dry_run'], FILTER_VALIDATE_BOOLEAN)) {
            return ['ok' => true, 'dry_run' => true, 'command' => $name, 'preview' => true, 'params' => $params];
        }
        if ($kind === 'destructive') {
            $confirm = !empty($params['confirm']) && filter_var($params['confirm'], FILTER_VALIDATE_BOOLEAN);
            if (!$confirm) return new WP_Error('bd_confirm_required', 'Safe mode: pass confirm=true to run ' . $name, ['status' => 412]);
        }
        $out = $handler($params, $uid);
        $ok = !is_wp_error($out) && !(is_array($out) && !empty($out['error']) && empty($out['ok']));
        if (function_exists('bd_audit')) bd_audit($uid, 'command:' . $name, $kind, $ok ? 'ok' : 'error');
        return $out;
    };
    if (!isset($GLOBALS['bd_hermes_registered_commands']) || !is_array($GLOBALS['bd_hermes_registered_commands'])) {
        $GLOBALS['bd_hermes_registered_commands'] = [];
    }
    if (empty($GLOBALS['bd_hermes_helper_hooked'])) {
        add_filter('bd_hermes_commands', function ($map) {
            if (!is_array($map)) $map = [];
            foreach ((array)($GLOBALS['bd_hermes_registered_commands'] ?? []) as $n => $c) $map[$n] = $c;
            return $map;
        }, 20, 1);
        $GLOBALS['bd_hermes_helper_hooked'] = true;
    }
    $GLOBALS['bd_hermes_registered_commands'][$name] = [
        'description' => $description,
        'ability' => $ability,
        'kind' => $kind,
        'maps_to' => $mapsTo,
        'handler' => $wrapped,
        'schema' => $schema,
    ];
    return true;
}
/**
 * The one Hermes command registry. Each command declares: description, ability,
 * kind (read, write, plan, destructive), handler (the service or REST callback),
 * maps_to (typed route family) and schema (JSON Schema for the body).
 * Plugins add commands through the bd_hermes_commands filter. The handler must be
 * callable, so a request can never reach arbitrary PHP.
 */
function bd_hermes_command_registry(): array {
    $map=[
        'search-stories'=>[
            'description'=>'Search stories the caller may read.',
            'ability'=>'stories:read','kind'=>'read','maps_to'=>'search','handler'=>'bd_rest_search',
            'schema'=>['type'=>'object','properties'=>[
                'edition'=>['type'=>'string'],'language'=>['type'=>'string'],'primary_section'=>['type'=>'string'],
                'status'=>['type'=>'string'],'story_group'=>['type'=>'string'],'keywords'=>['type'=>'string'],'tag'=>['type'=>'string'],
                'limit'=>['type'=>'integer','minimum'=>1,'maximum'=>200],'cursor'=>['type'=>'integer','minimum'=>0],
            ]],
        ],
        'create-draft'=>[
            'description'=>'Create one draft story. Never publishes.',
            'ability'=>'stories:create','kind'=>'write','maps_to'=>'create','handler'=>'bd_rest_create',
            'schema'=>['type'=>'object','required'=>['edition','language','primary_section'],'properties'=>[
                'edition'=>['type'=>'string'],'language'=>['type'=>'string'],'primary_section'=>['type'=>'string'],
                'title'=>['type'=>'string'],'slug'=>['type'=>'string'],'lead'=>['type'=>'string'],
                'blocks'=>['type'=>'array'],'sources'=>['type'=>'array'],'tags'=>['type'=>'array'],'local_desks'=>['type'=>'array'],
                'translation_of'=>['type'=>'integer'],'idempotency_key'=>['type'=>'string'],
            ]],
        ],
        'propose-revision'=>[
            'description'=>'Propose a new revision of one story.',
            'ability'=>'stories:revise','kind'=>'write','maps_to'=>'revise','handler'=>'bd_rest_revise',
            'schema'=>['type'=>'object','required'=>['id'],'properties'=>[
                'id'=>['type'=>'integer'],'expected_revision'=>['type'=>'integer'],
                'title'=>['type'=>'string'],'slug'=>['type'=>'string'],'lead'=>['type'=>'string'],
                'blocks'=>['type'=>'array'],'sources'=>['type'=>'array'],'tags'=>['type'=>'array'],
                'edition'=>['type'=>'string'],'language'=>['type'=>'string'],
                'primary_section'=>['type'=>'string'],'story_group'=>['type'=>'string'],
            ]],
        ],
        'bulk-approve'=>[
            'description'=>'Plan an approval for a list of stories. Writes a plan only.',
            'ability'=>'stories:plan','kind'=>'plan','maps_to'=>'plan','handler'=>'bd_rest_plan',
            'schema'=>['type'=>'object','required'=>['ids'],'properties'=>[
                'ids'=>['type'=>'array'],
            ]],
        ],
        'bulk-publish'=>[
            'description'=>'Plan a publish for a list of stories. Writes a plan only.',
            'ability'=>'stories:plan','kind'=>'plan','maps_to'=>'plan','handler'=>'bd_rest_plan',
            'schema'=>['type'=>'object','required'=>['ids'],'properties'=>[
                'ids'=>['type'=>'array'],
            ]],
        ],
        'bulk-move-section'=>[
            'description'=>'Move a list of stories to one section.',
            'ability'=>'stories:plan','kind'=>'write','maps_to'=>'bulk-section','handler'=>'bd_rest_bulk_section',
            'schema'=>['type'=>'object','required'=>['ids','section'],'properties'=>[
                'ids'=>['type'=>'array'],'section'=>['type'=>'string'],
            ]],
        ],
        'plan-front-page'=>[
            'description'=>'Check which stories may go on the front page. Writes nothing.',
            'ability'=>'front:plan','kind'=>'plan','maps_to'=>'front-page','handler'=>'bd_ai_plan_front_page',
            'schema'=>['type'=>'object','required'=>['ids'],'properties'=>[
                'ids'=>['type'=>'array'],
            ]],
        ],
        'propose-placement'=>[
            'description'=>'Propose an ad placement. It waits for operator approval.',
            'ability'=>'ads:propose','kind'=>'write','maps_to'=>'ads','handler'=>'bd_rest_propose_placement',
            'schema'=>['type'=>'object','properties'=>[
                'slot'=>['type'=>'string'],'size'=>['type'=>'string'],'unit'=>['type'=>'string'],
                'campaign'=>['type'=>'string'],'network'=>['type'=>'string','enum'=>['adsense','house']],
                'edition'=>['type'=>'string'],'language'=>['type'=>'string'],
                'weight'=>['type'=>'integer','minimum'=>-1000,'maximum'=>1000],
                'start_at'=>['type'=>'string'],'end_at'=>['type'=>'string'],
            ]],
        ],
        'propose-paywall'=>[
            'description'=>'Propose a paywall state for one story.',
            'ability'=>'readers:propose','kind'=>'write','maps_to'=>'readers','handler'=>'bd_rest_propose_paywall',
            'schema'=>['type'=>'object','required'=>['id','paywall_status'],'properties'=>[
                'id'=>['type'=>'integer'],
                'paywall_status'=>['type'=>'string','enum'=>['open','paid','subscriber','metered']],
            ]],
        ],
        'queue-youtube-upload'=>[
            'description'=>'Queue a private YouTube upload job.',
            'ability'=>'media:upload','kind'=>'write','maps_to'=>'media','handler'=>'bd_rest_queue_youtube',
            'schema'=>['type'=>'object','required'=>['media_id'],'properties'=>[
                'media_id'=>['type'=>'integer'],'language'=>['type'=>'string'],
            ]],
        ],
        'queue-post'=>[
            'description'=>'Queue one social post for a published story.',
            'ability'=>'distribution:queue','kind'=>'write','maps_to'=>'distribution','handler'=>'bd_rest_distribute',
            'schema'=>['type'=>'object','required'=>['id'],'properties'=>[
                'id'=>['type'=>'integer'],'provider'=>['type'=>'string'],
            ]],
        ],
        'queue-newsletter'=>[
            'description'=>'Queue the edition newsletter for one desk and language.',
            'ability'=>'distribution:queue','kind'=>'write','maps_to'=>'distribution','handler'=>'bd_rest_distribute',
            'schema'=>['type'=>'object','required'=>['edition','language','stories'],'properties'=>[
                'edition'=>['type'=>'string'],'language'=>['type'=>'string'],'stories'=>['type'=>'array'],
            ]],
        ],
        'draft-newsletter'=>[
            'description'=>'Draft or edit one newsletter campaign. Never sends.',
            'ability'=>'newsletter:draft','kind'=>'write','maps_to'=>'newsletter','handler'=>'bd_rest_draft_newsletter',
            'schema'=>['type'=>'object','required'=>['list_key','subject'],'properties'=>[
                'id'=>['type'=>'integer'],'list_key'=>['type'=>'string'],
                'subject'=>['type'=>'string'],'body'=>['type'=>'string'],
            ]],
        ],
                 'queue-morning-mail'=>[
            'description'=>'Queue Morning mail for one list or all lists. Morning mail must be on.',
            'ability'=>'distribution:queue','kind'=>'write','maps_to'=>'newsletter','handler'=>'bd_rest_queue_morning_mail',
            'schema'=>['type'=>'object','properties'=>[
                'list_key'=>['type'=>'string'],'list'=>['type'=>'string'],
            ]],
        ],
        'get-editions'=>[
            'description'=>'Read the saved edition registry.',
            'ability'=>'editions:read','kind'=>'read','maps_to'=>'editions','handler'=>'bd_rest_get_editions',
            'schema'=>['type'=>'object'],
        ],
        'save-editions'=>[
            'description'=>'Save the edition registry from a list of edition objects.',
            'ability'=>'editions:save','kind'=>'write','maps_to'=>'editions','handler'=>'bd_rest_save_editions',
            'schema'=>['type'=>'object','required'=>['editions'],'properties'=>[
                'editions'=>['type'=>'array','items'=>[
                    'type'=>'object','required'=>['code','segment','labels','languages'],
                    'properties'=>[
                        'code'=>['type'=>'string'],'segment'=>['type'=>'string'],
                        'labels'=>['type'=>'object'],'languages'=>['type'=>'object'],
                        'country'=>['type'=>'string'],'city'=>['type'=>'string'],'roster'=>['type'=>'string'],
                    ],
                ]],
            ]],
        ],
    ];
    $filtered=apply_filters('bd_hermes_commands',$map);
    if(!is_array($filtered)) $filtered=$map;
    $out=[];
    foreach($filtered as $name=>$c){
        $name=(string)$name;
        if(!preg_match('/^[a-z][a-z0-9_-]*$/',$name)||!is_array($c)) continue;
        if(empty($c['handler'])||!is_callable($c['handler'])) continue;
        $ability=strtolower(preg_replace('/[^a-z0-9:_-]/','',(string)($c['ability']??''))??'');
        if($ability==='') continue;
        $kind=strtolower((string)($c['kind']??'write'));
        if(!in_array($kind,['read','write','plan','destructive'],true)) $kind='write';
        $out[$name]=[
            'description'=>(string)($c['description']??''),
            'ability'=>$ability,'kind'=>$kind,
            'maps_to'=>(string)($c['maps_to']??'custom'),
            'handler'=>$c['handler'],
            'schema'=>is_array($c['schema']??null)?$c['schema']:['type'=>'object'],
        ];
    }
    return $out;
}
function bd_automation_command_ability(string $cmd): string {
    $map=bd_hermes_command_registry();
    return isset($map[$cmd])?(string)$map[$cmd]['ability']:'unknown';
}
/** Check one JSON Schema type. Keeps the small types the command catalog uses. */
function bd_hermes_validate_type(string $type,$value): bool {
    return match($type){
        'string'=>is_string($value),
        'integer'=>is_int($value)||(is_string($value)&&preg_match('/^-?\d+$/',$value)===1),
        'number'=>is_int($value)||is_float($value)||(is_string($value)&&is_numeric($value)),
        'boolean'=>is_bool($value)||in_array($value,[0,1,'0','1'],true),
        'array'=>is_array($value)&&array_is_list($value),
        'object'=>is_array($value)&&($value===[]||!array_is_list($value)),
        default=>true,
    };
}
/** Validate command params against the registry schema. Returns an error text or null. */
function bd_hermes_validate_params(array $schema,array $params,string $path='body'): ?string {
    $type=(string)($schema['type']??'');
    if($type!==''&&!bd_hermes_validate_type($type,$params)) return $path.' must be '.$type;
    if($type!=='object') return null;
    foreach((array)($schema['required']??[]) as $key){
        if(!array_key_exists($key,$params)) return $path.'.'.((string)$key).' is required';
    }
    foreach((array)($schema['properties']??[]) as $key=>$sub){
        if(!array_key_exists($key,$params)||!is_array($sub)) continue;
        $v=$params[$key];
        $t=(string)($sub['type']??'');
        if($t!==''&&!bd_hermes_validate_type($t,$v)) return $path.'.'.$key.' must be '.$t;
        if(isset($sub['enum'])&&is_array($sub['enum'])){
            $ok=false; foreach($sub['enum'] as $e){ if((string)$e===(string)$v){ $ok=true; break; } }
            if(!$ok) return $path.'.'.$key.' is not an allowed value';
        }
        if(isset($sub['minimum'])&&is_numeric($v)&&$v<(int)$sub['minimum']) return $path.'.'.$key.' is too small';
        if(isset($sub['maximum'])&&is_numeric($v)&&$v>(int)$sub['maximum']) return $path.'.'.$key.' is too large';
    }
    return null;
}

add_action('rest_api_init',function(){
    register_rest_route('blank-desk/v1','/stories',[
        ['methods'=>'GET','callback'=>'bd_rest_search','permission_callback'=>'bd_rest_can_read'],
        ['methods'=>'POST','callback'=>'bd_rest_create','permission_callback'=>'bd_rest_can_write'],
    ]);
    register_rest_route('blank-desk/v1','/stories/(?P<id>\d+)',[
        ['methods'=>'GET','callback'=>'bd_rest_story','permission_callback'=>'bd_rest_can_read'],
    ]);
    register_rest_route('blank-desk/v1','/stories/(?P<id>\d+)/revisions',[
        ['methods'=>'POST','callback'=>'bd_rest_revise','permission_callback'=>'bd_rest_can_write'],
    ]);
    register_rest_route('blank-desk/v1','/stories/(?P<id>\d+)/review',[
        ['methods'=>'POST','callback'=>'bd_rest_review','permission_callback'=>'bd_rest_can_write'],
    ]);
    register_rest_route('blank-desk/v1','/stories/(?P<id>\d+)/approve',[
        ['methods'=>'POST','callback'=>'bd_rest_approve','permission_callback'=>'bd_rest_can_write'],
    ]);
    register_rest_route('blank-desk/v1','/stories/(?P<id>\d+)/publish',[
        ['methods'=>'POST','callback'=>'bd_rest_publish','permission_callback'=>'bd_rest_can_write'],
    ]);
    register_rest_route('blank-desk/v1','/commands/plan',['methods'=>'POST','callback'=>'bd_rest_plan','permission_callback'=>'bd_rest_can_write']);
    register_rest_route('blank-desk/v1','/commands/execute',['methods'=>'POST','callback'=>'bd_rest_execute','permission_callback'=>'bd_rest_can_write']);
    register_rest_route('blank-desk/v1','/jobs/(?P<id>\d+)',['methods'=>'GET','callback'=>'bd_rest_job','permission_callback'=>'bd_rest_can_read']);
    register_rest_route('blank-desk/v1','/health',['methods'=>'GET','callback'=>'bd_rest_health','permission_callback'=>'bd_rest_can_read']);
    // BD-608: view counts are operator data. Admin only, read only, no personal data in the answer.
    register_rest_route('blank-desk/v1','/stats',['methods'=>'GET','callback'=>'bd_rest_stats','permission_callback'=>fn()=>current_user_can('manage_options')]);
    // HERMES-001: newspaper layout. Admin only, read and write.
    register_rest_route('blank-desk/v1','/newspaper-layout',[
        ['methods'=>'GET','callback'=>'bd_rest_newspaper_get','permission_callback'=>fn()=>current_user_can('manage_options')],
        ['methods'=>'POST','callback'=>'bd_rest_newspaper_put','permission_callback'=>fn()=>current_user_can('manage_options')],
    ]);
    register_rest_route('blank-desk/v1','/webhooks/(?P<provider>[a-z0-9_-]+)',['methods'=>'POST','callback'=>'bd_rest_webhook','permission_callback'=>'__return_true']);
    // /ai/catalog is the read-only command catalog. Register it before /ai/{command}.
    register_rest_route('blank-desk/v1','/ai/catalog',['methods'=>'GET','callback'=>'bd_rest_ai_catalog','permission_callback'=>'bd_rest_can_read']);
    // /ai/{command} runs a fixed, mapped command. Never arbitrary PHP.
    register_rest_route('blank-desk/v1','/ai/(?P<command>[a-z-]+)',['methods'=>'POST','callback'=>'bd_rest_ai','permission_callback'=>'bd_rest_can_write']);
    // H2 core slice: named read command for the edition registry.
    // POST /ai/save-editions runs through the /ai/{command} registry route above.
    register_rest_route('blank-desk/v1','/ai/get-editions',['methods'=>'GET','callback'=>'bd_rest_get_editions','permission_callback'=>'bd_rest_can_read']);
    register_rest_route('blank-desk/v1','/stories/bulk-section',['methods'=>'POST','callback'=>'bd_rest_bulk_section','permission_callback'=>'bd_rest_can_write']);
    register_rest_route('blank-desk/v1','/stories/(?P<id>\d+)/distribute',['methods'=>'POST','callback'=>'bd_rest_distribute','permission_callback'=>'bd_rest_can_write']);
    register_rest_route('blank-desk/v1','/stories/(?P<id>\d+)/propose-paywall',['methods'=>'POST','callback'=>'bd_rest_propose_paywall','permission_callback'=>'bd_rest_can_write']);
    register_rest_route('blank-desk/v1','/ads/propose-placement',['methods'=>'POST','callback'=>'bd_rest_propose_placement','permission_callback'=>'bd_rest_can_write']);
    register_rest_route('blank-desk/v1','/media/youtube-upload',['methods'=>'POST','callback'=>'bd_rest_queue_youtube','permission_callback'=>'bd_rest_can_write']);
});

/** Controlled story tags: desk, lang, section. Unknown or invented tags are dropped. */
function bd_story_tags_sanitize($raw): array {
    if(is_string($raw)){ $raw=preg_split('/[\s,]+/',$raw); }
    if(!is_array($raw)) return [];
    $out=[];
    foreach($raw as $t){
        if(!is_scalar($t)) continue;
        $t=strtolower(trim((string)$t));
        if(!preg_match('/^(desk|lang|section):[a-z0-9-]{1,40}$/',$t)) continue;
        $out[$t]=true;
    }
    return array_slice(array_keys($out),0,12);
}
function bd_story_row(int $id): array {
    return ['id'=>$id,'title'=>get_the_title($id),'slug'=>get_post_field('post_name',$id),
        'lead'=>(string)get_post_meta($id,'bd_lead',true),'edition'=>(string)get_post_meta($id,'bd_edition',true),
        'language'=>(string)get_post_meta($id,'bd_language',true),'primary_section'=>(string)get_post_meta($id,'bd_primary_section',true),
        'tags'=>bd_story_tags_sanitize(get_post_meta($id,'bd_tags',true)),
        'story_group'=>(string)get_post_meta($id,'bd_story_group',true),'status'=>get_post_status($id),
        'updated_at'=>strtotime(get_post_field('post_modified',$id))?:0,'url'=>bd_story_url($id),
        'local_desks'=>function_exists('bd_story_local_desks')?bd_story_local_desks($id):[],
        'translations'=>function_exists('bd_story_translations')?bd_story_translations($id):[],
        'revision'=>(int)get_post_meta($id,'bd_revision',true)];
}
/** Build story rows for a page of ids with posts and meta primed once. */
function bd_story_rows(array $ids): array {
    $ids=array_values(array_unique(array_filter(array_map('intval',$ids),fn($i)=>$i>0)));
    if(!$ids) return [];
    if(function_exists('bd_story_prime_rows')) bd_story_prime_rows($ids); else _prime_post_caches($ids,true,true);
    $out=[]; foreach($ids as $id) $out[]=bd_story_row($id);
    return $out;
}
/** Desk search: filters and cursor ordering run in SQL so the cost does not grow with the archive. */
function bd_rest_search(WP_REST_Request $r): array {
    global $wpdb;
    $fields=['edition','language','primary_section','story_group'];
    $q=[]; foreach(array_merge($fields,['status','keywords']) as $f) if($r->get_param($f)!==null) $q[$f]=sanitize_text_field((string)$r->get_param($f));
    $limit=(int)($r->get_param('limit')?:20); if($limit<1||$limit>100) $limit=20;
    $cursor=(int)($r->get_param('cursor')?:0);
    $where=['p.post_type=%s']; $args=['bd_story'];
    if(($q['status']??'')!==''){
        $where[]='p.post_status=%s'; $args[]=$q['status'];
    } else {
        $where[]="p.post_status NOT IN ('trash','auto-draft','inherit')";
    }
    foreach($fields as $f){
        if(($q[$f]??'')==='') continue;
        $where[]="EXISTS (SELECT 1 FROM {$wpdb->postmeta} pm_{$f} WHERE pm_{$f}.post_id=p.ID AND pm_{$f}.meta_key=%s AND BINARY pm_{$f}.meta_value=BINARY %s)";
        $args[]='bd_'.$f; $args[]=$q[$f];
    }
    if(($q['keywords']??'')!==''){
        $like='%'.$wpdb->esc_like($q['keywords']).'%';
        $where[]="(p.post_title LIKE %s OR EXISTS (SELECT 1 FROM {$wpdb->postmeta} pm_kw WHERE pm_kw.post_id=p.ID AND pm_kw.meta_key='bd_lead' AND pm_kw.meta_value LIKE %s))";
        $args[]=$like; $args[]=$like;
    }
    $tag_raw=$r->get_param('tag');
    if($tag_raw!==null && trim((string)$tag_raw)!==''){
        $tag=bd_story_tags_sanitize([(string)$tag_raw]);
        if($tag){
            $where[]="EXISTS (SELECT 1 FROM {$wpdb->postmeta} pm_tag WHERE pm_tag.post_id=p.ID AND pm_tag.meta_key='bd_tags' AND pm_tag.meta_value LIKE %s)";
            $args[]='%'.$wpdb->esc_like('"'.$tag[0].'"').'%';
        }
    }
    if($cursor>0){ $where[]='p.post_modified < %s'; $args[]=date('Y-m-d H:i:s',$cursor); }
    $base="SELECT p.ID FROM {$wpdb->posts} p WHERE ".implode(' AND ',$where)." ORDER BY p.post_modified DESC, p.ID DESC";
    $uid=bd_rest_actor();
    $items=[]; $offset=0; $batch=max(50,$limit*4);
    while(count($items)<$limit){
        $ids=$wpdb->get_col($wpdb->prepare($base." LIMIT %d OFFSET %d",...array_merge($args,[$batch,$offset])))?:[];
        if(!$ids) break;
        foreach(bd_story_rows(array_map('intval',$ids)) as $row){
            if($row['status']!=='publish' && !bd_can($uid,$row['edition'],'read_private',$row['language'],$row['primary_section'])) continue;
            $items[]=$row;
            if(count($items)>=$limit) break;
        }
        $offset+=$batch;
        if(count($ids)<$batch) break;
    }
    $page=array_slice($items,0,$limit);
    return ['items'=>$page,'next_cursor'=>$page?($page[count($page)-1]['updated_at']??null):null];
}
function bd_rest_story(WP_REST_Request $r): array|WP_Error {
    $id=(int)$r['id']; if(get_post_type($id)!=='bd_story') return new WP_Error('bd_not_found','Not found',['status'=>404]);
    $row=bd_story_row($id); $uid=bd_rest_actor();
    if($row['status']!=='publish' && !bd_can($uid,$row['edition'],'read_private',$row['language'],$row['primary_section'])) return new WP_Error('bd_denied','Denied',['status'=>403]);
    $row['blocks']=get_post_meta($id,'bd_blocks',true)?:[]; $row['sources']=get_post_meta($id,'bd_sources',true)?:[]; return $row;
}
function bd_apply_payload(int $id,array $d): void {
    if(isset($d['title'])) wp_update_post(['ID'=>$id,'post_title'=>sanitize_text_field((string)$d['title'])]);
    if(isset($d['slug'])) wp_update_post(['ID'=>$id,'post_name'=>sanitize_title((string)$d['slug'])]);
    foreach(['edition'=>'bd_edition','language'=>'bd_language','primary_section'=>'bd_primary_section','story_group'=>'bd_story_group'] as $k=>$meta) if(isset($d[$k])) update_post_meta($id,$meta,sanitize_text_field((string)$d[$k]));
    if(isset($d['lead'])) update_post_meta($id,'bd_lead',sanitize_textarea_field((string)$d['lead']));
    if(isset($d['blocks'])) update_post_meta($id,'bd_blocks',Blocks::fromHermes((array)$d['blocks']));
    if(isset($d['sources'])) update_post_meta($id,'bd_sources',$d['sources']);
    if(isset($d['tags'])) update_post_meta($id,'bd_tags',bd_story_tags_sanitize($d['tags']));
    if(isset($d['local_desks']) && is_array($d['local_desks']) && function_exists('bd_story_set_local_desks')) bd_story_set_local_desks($id,array_map('strval',$d['local_desks']));
    if(isset($d['translation_of']) && function_exists('bd_story_link_translation')) bd_story_link_translation($id,(int)$d['translation_of']);
}
function bd_rest_create(WP_REST_Request $r): array|WP_Error {
    $d=$r->get_json_params()?:[]; $uid=bd_rest_actor();
    if(empty($d['edition'])||empty($d['language'])||empty($d['primary_section'])) return new WP_Error('bd_bad_request','edition, language, primary_section required',['status'=>400]);
    // A desk code that does not exist is a caller mistake: answer 400, never a fatal.
    try { bd_routes()->url((string)$d['edition'],(string)$d['language'],(string)$d['primary_section'],(string)($d['slug']??'probe')); }
    catch(\InvalidArgumentException $e){ return new WP_Error('bd_bad_route',$e->getMessage(),['status'=>400]); }
    if(!bd_can($uid,$d['edition'],'edit_own',$d['language'],$d['primary_section'])) return new WP_Error('bd_denied','Denied',['status'=>403]);
    $key=(string)($r->get_header('idempotency-key')?:($d['idempotency_key']??''));
    $digest=hash('sha256',wp_json_encode($d));
    if($key!==''){ $hit=bd_idem_get($key,$digest); if($hit['status']==='conflict') return new WP_Error('bd_idempotency_conflict','Key reused with different payload',['status'=>409]); if($hit['status']==='reused'){ $row=bd_story_row($hit['id']); $row['reused']=true; return $row; } }
    $draftTitle=sanitize_text_field((string)($d['title']??''));
    if($draftTitle!=='' && function_exists('bd_duplicate_candidates')){
        $dups=bd_duplicate_candidates($draftTitle,0,(string)($d['language']??''),(string)($d['story_group']??''));
        if($dups){
            $top=array_slice($dups,0,5);
            if(function_exists('bd_audit')) bd_audit($uid,'story:0','create:blocked_duplicate','candidates='.implode(',',array_map(fn($x)=>(int)$x['id'],$top)));
            $first=$top[0];
            return new WP_Error('bd_duplicate_story','Similar story already exists: #'.(int)$first['id'].' '.$first['title'],['status'=>409,'candidates'=>$top]);
        }
    }
    $id=wp_insert_post(['post_type'=>'bd_story','post_title'=>($draftTitle!==''?$draftTitle:'Untitled'),'post_name'=>sanitize_title((string)($d['slug']??($d['title']??'untitled'))),'post_status'=>'draft','post_content'=>'']);
    if(is_wp_error($id)) return $id;
    bd_apply_payload($id,$d);
    if(function_exists('bd_importance_after_rewrite')) bd_importance_after_rewrite((int)$id,['source'=>'automatic','trigger'=>'create_draft']);
    if($key!=='') bd_idem_put($key,$digest,(int)$id);
    bd_audit($uid,"story:$id",'create','ok');
    if(function_exists('bd_event_emit')) bd_event_emit('story.created',['story_id'=>(int)$id,'edition'=>(string)($d['edition']??''),'language'=>(string)($d['language']??''),'section'=>(string)($d['primary_section']??''),'status'=>'draft']);
    $row=bd_story_row((int)$id); $row['reused']=false; return $row;
}
function bd_rest_revise(WP_REST_Request $r): array|WP_Error {
    $id=(int)$r['id']; if(get_post_type($id)!=='bd_story') return new WP_Error('bd_not_found','Not found',['status'=>404]);
    $uid=bd_rest_actor(); if(!bd_can($uid,get_post_meta($id,'bd_edition',true),'edit_own',get_post_meta($id,'bd_language',true),get_post_meta($id,'bd_primary_section',true))) return new WP_Error('bd_denied','Denied',['status'=>403]);
    $d=$r->get_json_params()?:[]; $expected=$r->get_param('expected_revision')??($d['expected_revision']??null);
    if($expected!==null && (int)$expected!==(int)get_post_meta($id,'bd_revision',true)) return new WP_Error('bd_conflict','Stale revision',['status'=>409]);
    bd_apply_payload($id,$d); delete_post_meta($id,'bd_approval');
    $rev=wp_save_post_revision($id); if($rev) update_post_meta($id,'bd_approved_revision',(int)$rev);
    if(function_exists('bd_importance_after_rewrite')) bd_importance_after_rewrite((int)$id,['source'=>'automatic','trigger'=>'propose_revision']);
    if(function_exists('bd_event_emit')) bd_event_emit('story.revised',['story_id'=>$id,'revision'=>(int)get_post_meta($id,'bd_revision',true),'edition'=>(string)get_post_meta($id,'bd_edition',true),'language'=>(string)get_post_meta($id,'bd_language',true)]);
    return ['id'=>$id,'revision'=>(int)get_post_meta($id,'bd_revision',true),'hash'=>bd_story_hash($id)];
}
function bd_rest_review(WP_REST_Request $r): array|WP_Error {
    $id=(int)$r['id']; if(get_post_type($id)!=='bd_story') return new WP_Error('bd_not_found','Not found',['status'=>404]);
    $uid=bd_rest_actor(); if(!bd_can($uid,get_post_meta($id,'bd_edition',true),'review',get_post_meta($id,'bd_language',true),get_post_meta($id,'bd_primary_section',true))) return new WP_Error('bd_denied','Denied',['status'=>403]);
    $to=(string)($r->get_param('to')?:'pending_review'); if(!Workflow::canTransition((string)get_post_status($id),$to)) return new WP_Error('bd_bad_transition','Bad transition',['status'=>409]);
    wp_update_post(['ID'=>$id,'post_status'=>$to==='approved'?'pending_review':$to]); bd_audit($uid,"story:$id",'review:'.$to,'ok');
    return ['id'=>$id,'status'=>get_post_status($id)];
}
function bd_rest_approve(WP_REST_Request $r): array|WP_Error {
    $id=(int)$r['id']; if(get_post_type($id)!=='bd_story') return new WP_Error('bd_not_found','Not found',['status'=>404]);
    $out=bd_approve($id,bd_rest_actor()); if(isset($out['error'])) return new WP_Error('bd_'.$out['error'],$out['error'],['status'=>$out['error']==='denied'?403:409]);
    wp_update_post(['ID'=>$id,'post_status'=>'pending_review']); return $out;
}
function bd_rest_publish(WP_REST_Request $r): array|WP_Error {
    $id=(int)$r['id']; if(get_post_type($id)!=='bd_story') return new WP_Error('bd_not_found','Not found',['status'=>404]);
    $out=bd_publish($id,bd_rest_actor()); if(isset($out['error'])) return new WP_Error('bd_'.$out['error'],$out['error'],['status'=>$out['error']==='denied'?403:409]);
    return $out;
}
function bd_rest_plan(WP_REST_Request $r): array|WP_Error {
    $d=$r->get_json_params()?:[]; $ids=array_map('intval',(array)($d['ids']??[])); $action=(string)($r->get_param('action')?:'approve');
    if(!in_array($action,['approve','publish'],true)) return new WP_Error('bd_bad_action','action must be approve or publish',['status'=>400]);
    if(!$ids) return new WP_Error('bd_bad_request','ids required',['status'=>400]);
    return bd_bulk_plan($ids,bd_rest_actor(),$action);
}
function bd_rest_execute(WP_REST_Request $r): array|WP_Error {
    $d=$r->get_json_params()?:[]; $job=(int)($d['job_id']??0); $digest=(string)($d['digest']??'');
    if(!$job||$digest==='') return new WP_Error('bd_bad_request','job_id and digest required',['status'=>400]);
    $out=bd_bulk_execute($job,$digest,bd_rest_actor()); if(isset($out['error'])) return new WP_Error('bd_'.$out['error'],$out['error'],['status'=>409]);
    return $out;
}
/**
 * Who may read one job. A site admin sees every job. A desk member sees a job that
 * belongs to a desk they can review: a campaign carries edition and language, and a
 * bulk plan carries story ids. Everything else (reader mail, a webhook, a Stripe
 * customer) is admin only, because it is not tied to one desk.
 *
 * A service identity (hermes, cowboy) is not a desk member. It may list its own
 * jobs only, never the payload of a desk job. When the payload has no edition,
 * story items or actor, only the payload actor may see it.
 */
function bd_rest_job_allowed(int $uid,string $kind,array $payload): bool {
    if($uid<=0) return false;
    if(current_user_can('manage_options')) return true;
    $owner=(int)($payload['actor']??0);
    if($owner>0 && $owner===$uid) return true;   // the user who built the plan
    $edition=(string)($payload['edition']??'');
    if($edition!=='') return function_exists('bd_can') && bd_can($uid,$edition,'review',(string)($payload['language']??''));
    if(str_starts_with($kind,'bulk_')){
        $items=(array)($payload['items']??[]);
        if(!$items) return false;
        foreach($items as $it){
            $id=(int)($it['id']??0);
            $ed=(string)($it['edition']??($id>0?get_post_meta($id,'bd_edition',true):''));
            $lang=(string)($it['language']??($id>0?get_post_meta($id,'bd_language',true):''));
            if(!function_exists('bd_can') || !bd_can($uid,$ed,'review',$lang)) return false;
        }
        return true;
    }
    return false;
}
function bd_rest_job(WP_REST_Request $r): array|WP_Error {
    global $wpdb; $id=(int)$r['id'];
    $row=$wpdb->get_row($wpdb->prepare("SELECT * FROM {$wpdb->prefix}bd_jobs WHERE id=%d",$id),ARRAY_A);
    if(!$row) return new WP_Error('bd_not_found','Not found',['status'=>404]);
    $payload=json_decode((string)$row['payload'],true); $payload=is_array($payload)?$payload:[];
    if(!bd_rest_job_allowed(bd_rest_actor(),(string)$row['kind'],$payload)) return new WP_Error('bd_forbidden','This job is not on your desk',['status'=>403]);
    return ['id'=>(int)$row['id'],'kind'=>$row['kind'],'status'=>$row['status'],'external_id'=>$row['external_id'],'payload'=>$payload];
}
function bd_rest_health(): array {
    global $wpdb;
    $totals=function_exists('bd_health_totals')?bd_health_totals():['audit_rows'=>(int)$wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}bd_audit"),'jobs'=>(int)$wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}bd_jobs"),'cached_at'=>time()];
    return ['ok'=>true,'schema'=>get_option('bd_schema_version'),'editions'=>count(get_option('bd_editions',[])),'audit_rows'=>(int)($totals['audit_rows']??0),'jobs'=>(int)($totals['jobs']??0),'cached_at'=>(int)($totals['cached_at']??0),'suite'=>defined('BD_SUITE_VERSION')?BD_SUITE_VERSION:'',
              'cron'=>bd_cron_mode(),'last_cron_run'=>get_option('bd_cron_last_run',null),'jobs_by_kind'=>function_exists('bd_job_health')?bd_job_health():[]];
}
/**
 * GET /blank-desk/v1/stats?desk=&language=&from=&to= — totals per story, per desk, per language (BD-608).
 * Default window: the last 7 days. Admin only. No IP, no cookie, no user id in the table or the answer.
 */
function bd_rest_stats(WP_REST_Request $r): array|WP_Error {
    if(!function_exists('bd_stats_totals')) return new WP_Error('bd_stats_missing','Stats are not loaded',['status'=>503]);
    $to=sanitize_text_field((string)($r['to']??''))?:current_time('Y-m-d');
    $from=sanitize_text_field((string)($r['from']??''))?:gmdate('Y-m-d',strtotime($to.' 00:00:00 UTC')-6*86400);
    foreach([$from,$to] as $d){ if(!preg_match('/^\d{4}-\d{2}-\d{2}$/',$d)) return new WP_Error('bd_stats_date','Use YYYY-MM-DD',['status'=>400]); }
    $out=bd_stats_totals($from,$to);
    $desk=sanitize_key((string)($r['desk']??'')); $lang=sanitize_key((string)($r['language']??''));
    if($desk!=='') $out['stories']=array_values(array_filter($out['stories'],fn($s)=>(string)$s['desk']===$desk));
    if($lang!=='') $out['stories']=array_values(array_filter($out['stories'],fn($s)=>(string)$s['language']===$lang));
    return $out;
}
/**
 * GET /blank-desk/v1/newspaper-layout?edition=YYYY-MM-DD
 * Returns the layout for one edition, or the latest edition when no edition is given.
 * Admin only. No personal data in the answer.
 */
function bd_rest_newspaper_get(WP_REST_Request $r): array|WP_Error {
    if(!function_exists('bd_newspaper_get')) return new WP_Error('bd_newspaper_missing','Newspaper layout is not loaded',['status'=>503]);
    $edition=sanitize_text_field((string)($r->get_param('edition')??''));
    if($edition!==''){ if(!bd_newspaper_valid_edition($edition)) return new WP_Error('bd_newspaper_date','Use YYYY-MM-DD',['status'=>400]); $row=bd_newspaper_get($edition); }
    else $row=bd_newspaper_latest();
    if($row===null) return new WP_Error('bd_newspaper_not_found','No layout for this edition',['status'=>404]);
    return $row;
}
/**
 * POST /blank-desk/v1/newspaper-layout
 * Body: {"edition":"YYYY-MM-DD","layout":{...}}
 * Writes or updates the layout for one edition. Admin only.
 */
function bd_rest_newspaper_put(WP_REST_Request $r): array|WP_Error {
    if(!function_exists('bd_newspaper_put')) return new WP_Error('bd_newspaper_missing','Newspaper layout is not loaded',['status'=>503]);
    $d=$r->get_json_params()?:[];
    $edition=sanitize_text_field((string)($d['edition']??''));
    if(!bd_newspaper_valid_edition($edition)) return new WP_Error('bd_newspaper_date','edition must be YYYY-MM-DD',['status'=>400]);
    $layout=$d['layout']??null;
    if(!is_array($layout)) return new WP_Error('bd_newspaper_bad','layout must be an object',['status'=>400]);
    $ok=bd_newspaper_put($edition,$layout);
    if(!$ok) return new WP_Error('bd_newspaper_write','Could not write layout',['status'=>500]);
    if(function_exists('bd_audit')) bd_audit(bd_rest_actor(),'newspaper:'.$edition,'layout_write','ok');
    return ['edition'=>$edition,'updated'=>true];
}
function bd_rest_webhook(WP_REST_Request $r): array|WP_Error {
    $provider=sanitize_key((string)$r['provider']);
    // Stripe has its own header and signature scheme; the readers adapter owns it.
    if($provider==='stripe'&&function_exists('bd_stripe_handle')) return bd_stripe_handle($r);
    $body=$r->get_body(); $sig=(string)$r->get_header('x-signature');
    $secret=(string)get_option('bd_webhook_secret_'.$provider,''); if($secret==='' ) $secret=(string)get_option('bd_webhook_secret','');
    if($secret===''||$sig===''||!hash_equals(hash_hmac('sha256',$body,$secret),$sig)) return new WP_Error('bd_bad_signature','Bad signature',['status'=>401]);
    $seen=(string)get_option('bd_webhook_seen',''); $h=hash('sha256',$provider.$body); if(str_contains($seen,$h)) return ['ok'=>true,'replay'=>true];
    update_option('bd_webhook_seen',substr($seen.$h.',',-4096),false);
    bd_queue_job('webhook',$provider,['provider'=>$provider,'body'=>json_decode($body,true)]); return ['ok'=>true,'queued'=>true];
}
/**
 * Legacy map view of the registry: command name => [maps_to, handler].
 * Kept so doctor and selfcheck keep working. The registry is the source of truth.
 */
function bd_ai_commands(): array {
    $out=[];
    foreach(bd_hermes_command_registry() as $name=>$c) $out[$name]=[(string)$c['maps_to'],$c['handler']];
    return $out;
}
/**
 * Plan a front page change. It writes nothing: it reads the current plan and says
 * which picks are allowed and which are denied on this desk.
 */
function bd_ai_plan_front_page(WP_REST_Request $r): array|WP_Error {
    $d=$r->get_json_params()?:[]; $ids=array_map('intval',(array)($d['ids']??[]));
    if(!$ids) return new WP_Error('bd_bad_request','ids required',['status'=>400]);
    $uid=bd_rest_actor(); $allowed=[]; $denied=[];
    foreach($ids as $id){
        if(get_post_type($id)!=='bd_story'){ $denied[]=['id'=>$id,'reason'=>'not a story']; continue; }
        if(get_post_status($id)!=='publish'){ $denied[]=['id'=>$id,'reason'=>'not published']; continue; }
        if(!bd_can($uid,get_post_meta($id,'bd_edition',true),'review',get_post_meta($id,'bd_language',true),get_post_meta($id,'bd_primary_section',true))){ $denied[]=['id'=>$id,'reason'=>'denied']; continue; }
        $allowed[]=$id;
    }
    $current=function_exists('bd_front_page_ids')?bd_front_page_ids():[];
    return ['current'=>$current,'proposed'=>$ids,'allowed'=>$allowed,'denied'=>$denied,'note'=>'This is a plan. Nothing was saved.'];
}
/** Hermes drafts or edits one newsletter campaign with the one editor save path. A save never sends. */
function bd_rest_draft_newsletter(WP_REST_Request $r): array|WP_Error {
    $d=$r->get_json_params()?:[]; $uid=bd_rest_actor();
    if(!bd_automation_authorize($uid,'newsletter:draft')) return new WP_Error('bd_denied','Denied',['status'=>403]);
    if(!function_exists('bd_nl_save')) return new WP_Error('bd_unavailable','Newsletter service not loaded',['status'=>501]);
    $list=sanitize_key((string)($d['list_key']??''));
    if($list===''||!function_exists('bd_nl_list_exists')||!bd_nl_list_exists($list)) return new WP_Error('bd_bad_list','Unknown list',['status'=>400]);
    $subject=trim((string)($d['subject']??''));
    if($subject==='') return new WP_Error('bd_bad_subject','A subject is needed',['status'=>400]);
    $out=bd_nl_save(['id'=>(int)($d['id']??0),'list_key'=>$list,'subject'=>$subject,'body'=>(string)($d['body']??'')]);
    if(!($out['ok']??false)) return new WP_Error('bd_nl_save','Draft was not saved',['status'=>400]);
    if(function_exists('bd_audit')) bd_audit($uid,'newsletter:'.(int)$out['id'],'draft','ok');
    if(function_exists('bd_event_emit')) bd_event_emit('newsletter.drafted',['campaign_id'=>(int)$out['id'],'list_key'=>$list,'status'=>'draft']);
    return ['ok'=>true,'id'=>(int)$out['id'],'list_key'=>$list,'status'=>'draft'];
}
/** Hermes queues Morning mail for one list or all three. Morning mail stays off unless the operator turned it on. */
function bd_rest_queue_morning_mail(WP_REST_Request $r): array|WP_Error {
    $d=$r->get_json_params()?:[]; $uid=bd_rest_actor();
    if(!bd_automation_authorize($uid,'distribution:queue')) return new WP_Error('bd_denied','Denied',['status'=>403]);
    if(!function_exists('bd_nl_morning_queue')) return new WP_Error('bd_unavailable','Newsletter service not loaded',['status'=>501]);
    $list=sanitize_key((string)($d['list_key']??$d['list']??''));
    $lists=$list!==''?[$list]:bd_nl_morning_lists();
    $out=[];
    foreach($lists as $one){
        if(!bd_nl_list_exists($one)) return new WP_Error('bd_bad_list','Unknown list',['status'=>400]);
        $out[$one]=bd_nl_morning_queue($one);
    }
    if(function_exists('bd_audit')) bd_audit($uid,'newsletter:morning','queue',wp_json_encode(array_map(fn($x)=>!empty($x['queued']),$out)));
    if(function_exists('bd_event_emit')) bd_event_emit('newsletter.morning_queued',['lists'=>array_keys($out),'queued'=>array_values(array_map(fn($x)=>!empty($x['queued']),$out))]);
    return ['ok'=>true,'results'=>$out];
}
/** Authorized bulk section move. Per-story publish right is checked by the editorial service. */
function bd_rest_bulk_section(WP_REST_Request $r): array|WP_Error {
    $d=$r->get_json_params()?:[]; $ids=array_map('intval',(array)($d['ids']??$r->get_param('ids')?:[]));
    $section=sanitize_key((string)($d['section']??$r->get_param('section')?:''));
    $uid=bd_rest_actor();
    if(!$ids||$section==='') return new WP_Error('bd_bad_request','ids and section required',['status'=>400]);
    if(!bd_automation_authorize($uid,'stories:plan')) return new WP_Error('bd_denied','Denied',['status'=>403]);
    if(!function_exists('bd_bulk_move_section')) return new WP_Error('bd_unavailable','Editorial service not loaded',['status'=>501]);
    $out=bd_bulk_move_section($ids,$uid,$section);
    if(isset($out['error'])) return new WP_Error('bd_'.$out['error'],(string)$out['error'],['status'=>$out['error']==='denied'?403:400]);
    if(function_exists('bd_event_emit')) bd_event_emit('story.bulk_moved',['story_ids'=>array_values(array_map('intval',$ids)),'section'=>$section,'count'=>count($ids)]);
    return $out;
}
/** Authorized distribution queue command: social post (needs approval later) or edition newsletter. */
function bd_rest_distribute(WP_REST_Request $r): array|WP_Error {
    $d=$r->get_json_params()?:[]; $uid=bd_rest_actor();
    $storyId=(int)($d['id']??$d['story_id']??$r['id']??$r->get_param('story_id')?:0);
    $kind=sanitize_key((string)($d['kind']??$r->get_param('kind')?:'social'));
    $provider=sanitize_key((string)($d['provider']??$r->get_param('provider')?:'x'));
    if(!bd_automation_authorize($uid,'distribution:queue')) return new WP_Error('bd_denied','Denied',['status'=>403]);
    if($kind==='newsletter'){
        $edition=sanitize_key((string)($d['edition']??$r->get_param('edition')?:''));
        $language=sanitize_key((string)($d['language']??$r->get_param('language')?:''));
        $stories=array_values(array_filter(array_map('intval',(array)($d['stories']??[]))));
        if($edition===''||$language===''||!$stories) return new WP_Error('bd_bad_request','edition, language and stories required',['status'=>400]);
        if(!bd_can($uid,$edition,'publish',$language)) return new WP_Error('bd_denied','Denied',['status'=>403]);
        if(!function_exists('bd_queue_newsletter')) return new WP_Error('bd_unavailable','Distribution service not loaded',['status'=>501]);
        $job=bd_queue_newsletter($edition,$language,$stories);
        if(function_exists('bd_audit')) bd_audit($uid,"newsletter:$edition:$language",'queue','ok');
        if(function_exists('bd_event_emit')) bd_event_emit('newsletter.queued',['edition'=>$edition,'language'=>$language,'story_ids'=>array_values(array_map('intval',$stories)),'job_id'=>(int)$job]);
        return ['ok'=>true,'job_id'=>$job,'status'=>'queued','kind'=>'newsletter'];
    }
    if($storyId<1||get_post_type($storyId)!=='bd_story') return new WP_Error('bd_not_found','Not found',['status'=>404]);
    if(get_post_status($storyId)!=='publish') return new WP_Error('bd_not_published','Story is not published',['status'=>409]);
    $edition=(string)get_post_meta($storyId,'bd_edition',true); $lang=(string)get_post_meta($storyId,'bd_language',true); $section=(string)get_post_meta($storyId,'bd_primary_section',true);
    if(!bd_can($uid,$edition,'publish',$lang,$section)) return new WP_Error('bd_denied','Denied',['status'=>403]);
    if(!function_exists('bd_queue_social')) return new WP_Error('bd_unavailable','Distribution service not loaded',['status'=>501]);
    $out=bd_queue_social($storyId,$provider);
    if(isset($out['error'])) return new WP_Error('bd_'.$out['error'],(string)$out['error'],['status'=>409]);
    if(function_exists('bd_event_emit')) bd_event_emit('social.queued',['story_id'=>$storyId,'provider'=>$provider,'job_id'=>(int)($out['job_id']??0)]);
    return $out;
}
/** Authorized YouTube upload queue command, separate from permission to publish the video publicly. */
function bd_rest_queue_youtube(WP_REST_Request $r): array|WP_Error {
    $d=$r->get_json_params()?:[]; $uid=bd_rest_actor();
    $mediaId=(int)($d['media_id']??$r->get_param('media_id')?:0);
    $language=sanitize_key((string)($d['language']??$r->get_param('language')?:'en'));
    if($mediaId<1) return new WP_Error('bd_bad_request','media_id required',['status'=>400]);
    if(!bd_automation_authorize($uid,'media:upload')) return new WP_Error('bd_denied','Denied',['status'=>403]);
    if(!current_user_can('manage_options') && !function_exists('bd_has_service')) return new WP_Error('bd_denied','Denied',['status'=>403]);
    if(!function_exists('bd_queue_youtube_upload')) return new WP_Error('bd_unavailable','Media service not loaded',['status'=>501]);
    $id=bd_queue_youtube_upload($mediaId,$language);
    if(function_exists('bd_audit')) bd_audit($uid,'youtube:'.$mediaId,'queue','ok');
    if(function_exists('bd_event_emit')) bd_event_emit('youtube.queued',['media_id'=>$mediaId,'language'=>$language,'job_id'=>(int)$id]);
    return ['ok'=>true,'job_id'=>$id,'status'=>'queued','privacy'=>'private','approval'=>null];
}
/** Hermes/Cowboy proposes an ad placement; an operator must approve third-party creatives. */
function bd_rest_propose_placement(WP_REST_Request $r): array|WP_Error {
    $d=$r->get_json_params()?:[]; $uid=bd_rest_actor();
    if(!bd_automation_authorize($uid,'ads:propose')) return new WP_Error('bd_denied','Denied',['status'=>403]);
    if(!function_exists('bd_ad_placement_propose')) return new WP_Error('bd_unavailable','Ads service not loaded',['status'=>501]);
    $out=bd_ad_placement_propose($uid,$d);
    if(isset($out['error'])) return new WP_Error('bd_'.$out['error'],(string)$out['error'],['status'=>400]);
    if(function_exists('bd_event_emit')) bd_event_emit('ad.placement_proposed',['placement_id'=>(int)($out['id']??0),'slot'=>(string)($d['slot']??''),'edition'=>(string)($d['edition']??''),'approval'=>(string)($out['approval']??'pending')]);
    return $out;
}
/** Propose a paywall status on a story; the story still belongs to the normal editorial workflow. */
function bd_rest_propose_paywall(WP_REST_Request $r): array|WP_Error {
    $d=$r->get_json_params()?:[]; $uid=bd_rest_actor();
    $id=(int)($d['id']??$r['id']??0);
    $status=sanitize_key((string)($d['paywall_status']??$d['status']??''));
    if(get_post_type($id)!=='bd_story') return new WP_Error('bd_not_found','Not found',['status'=>404]);
    if(!in_array($status,['open','paid','subscriber','metered'],true)) return new WP_Error('bd_bad_request','bad paywall status',['status'=>400]);
    if(!bd_automation_authorize($uid,'readers:propose')) return new WP_Error('bd_denied','Denied',['status'=>403]);
    $edition=(string)get_post_meta($id,'bd_edition',true); $lang=(string)get_post_meta($id,'bd_language',true); $section=(string)get_post_meta($id,'bd_primary_section',true);
    $canEdit=current_user_can('manage_options')||(function_exists('bd_has_service')&&bd_has_service($uid))||bd_can($uid,$edition,'edit_own',$lang,$section);
    if(!$canEdit) return new WP_Error('bd_denied','Denied',['status'=>403]);
    update_post_meta($id,'bd_paywall_status',$status);
    if(function_exists('bd_audit')) bd_audit($uid,"story:$id",'propose_paywall:'.$status,'ok');
    return ['ok'=>true,'story_id'=>$id,'paywall_status'=>$status];
}
/** Run one registry command with the shared permission gate. Used by REST, MCP/Cowboy and admin UI. */
function bd_automation_run_ai_command(string $cmd,int $uid,array $params=[],string $surface='rest'): array|WP_Error {
    $cmd=sanitize_key($cmd); $map=bd_hermes_command_registry();
    if(!isset($map[$cmd])) return new WP_Error('bd_unknown_command','Unknown command',['status'=>404]);
    $entry=$map[$cmd]; $cb=$entry['handler'];
    if(!is_callable($cb)) return new WP_Error('bd_command_unavailable','Command is not available',['status'=>501]);
    $allowed=bd_automation_authorize($uid,(string)$entry['ability']);
    if(function_exists('bd_guard_audit_command')) bd_guard_audit_command($surface,$cmd,$params,$uid,$allowed);
    if(!$allowed) return new WP_Error('bd_denied','Denied',['status'=>403]);
    $params=is_array($params)?$params:[];
    $bad=bd_hermes_validate_params((array)$entry['schema'],$params);
    if($bad!==null) return new WP_Error('bd_bad_request',$bad,['status'=>400]);
    if(!empty($params['dry_run']) && filter_var($params['dry_run'],FILTER_VALIDATE_BOOLEAN)){
        return ['ok'=>true,'dry_run'=>true,'command'=>$cmd,'preview'=>true,'params'=>$params];
    }
    if(strtolower((string)($entry['kind']??''))==='destructive'){
        $confirm=!empty($params['confirm']) && filter_var($params['confirm'],FILTER_VALIDATE_BOOLEAN);
        if(!$confirm){
            $code=('mcp'===(string)($entry['maps_to']??''))?'bd_mcp_confirm_required':'bd_confirm_required';
            return new WP_Error($code,'Safe mode: pass confirm=true to run '.$cmd,['status'=>412]);
        }
    }
    do_action('bd_ai_command',$cmd,$uid,$surface);
    $req=new WP_REST_Request('POST','/blank-desk/v1/ai/'.$cmd);
    $req->set_header('content-type','application/json');
    $req->set_attributes(['bd_actor'=>(int)$uid]);
    $req->set_body(wp_json_encode($params));
    $req->set_param('command',$cmd);
    if($cmd==='bulk-publish') $req->set_param('action','publish');
    if($cmd==='queue-newsletter') $req->set_param('kind','newsletter');
    if($cmd==='queue-post') $req->set_param('kind','social');
    return $cb($req);
}
/** GET /blank-desk/v1/ai/catalog. Read only. Each command says if the caller may run it. */
function bd_rest_ai_catalog(WP_REST_Request $r): array {
    $uid=bd_rest_actor(); $rows=[];
    foreach(bd_hermes_command_registry() as $name=>$c){
        $rows[]=[
            'name'=>$name,
            'description'=>(string)$c['description'],
            'ability'=>(string)$c['ability'],
            'kind'=>(string)$c['kind'],
            'maps_to'=>(string)$c['maps_to'],
            'schema'=>(array)$c['schema'],
            'allowed'=>bd_automation_authorize($uid,(string)$c['ability']),
        ];
    }
    // One catalog for Hermes AI and every agent: commands, the MCP how-to and the webhooks.
    $catalog=['version'=>2,'count'=>count($rows),'commands'=>$rows];
    $catalog['mcp']=function_exists('bd_mcp_manifest')?bd_mcp_manifest():['active'=>false,'note'=>'blank-desk-mcp plugin is not active'];
    $catalog['webhooks']=function_exists('bd_events_manifest')?bd_events_manifest():['active'=>false,'note'=>'Webhook events module is not loaded'];
    return $catalog;
}
function bd_rest_ai(WP_REST_Request $r): array|WP_Error {
    $url=$r->get_url_params();
    $cmd=sanitize_key((string)($url['command']??$r['command'])); $map=bd_hermes_command_registry();
    if(!isset($map[$cmd])) return new WP_Error('bd_unknown_command','Unknown command',['status'=>404]);
    $maps_to=(string)$map[$cmd]['maps_to']; $uid=bd_rest_actor();
    $params=$r->get_json_params(); if(!is_array($params)) $params=$r->get_params();
    $out=bd_automation_run_ai_command($cmd,$uid,$params,'rest');
    if(is_wp_error($out)){ bd_audit($uid,'ai:'.$cmd,'ai:'.$maps_to,'error'); return $out; }
    bd_audit($uid,'ai:'.$cmd,'ai:'.$maps_to,'ok');
    return ['command'=>$cmd,'maps_to'=>$maps_to,'executed'=>true,'result'=>$out];
}
// --- Admin UI: one shared command runner, same permission gate as REST and MCP/Cowboy. ---
add_action('admin_menu',function(): void {
    if(!function_exists('add_submenu_page')) return;
    if(function_exists('bd_admin_page')) add_submenu_page('bd','Automation','Automation','manage_options','bd-automation','bd_admin_automation');
    else add_menu_page('Automation','Automation','manage_options','bd-automation','bd_admin_automation','dashicons-controls-repeat',35);
},20);
add_action('admin_post_bd_automation_run',function(): void {
    check_admin_referer('bd_automation_run');
    if(!current_user_can('manage_options')) wp_die(esc_html('Not allowed.'));
    $cmd=sanitize_key((string)($_POST['command']??''));
    $raw=(string)($_POST['payload']??'{}');
    $payload=json_decode(wp_unslash($raw),true); if(!is_array($payload)) $payload=[];
    $out=bd_automation_run_ai_command($cmd,get_current_user_id(),$payload,'admin');
    set_transient('bd_automation_last_'.get_current_user_id(),is_wp_error($out)?['error'=>$out->get_error_code(),'message'=>$out->get_error_message()]:['ok'=>true,'result'=>$out],300);
    wp_safe_redirect(add_query_arg(['page'=>'bd-automation','bd_msg'=>is_wp_error($out)?'error':'done'],admin_url('admin.php')));
    exit;
});
function bd_admin_automation(): void {
    if(!current_user_can('manage_options')) return;
    echo '<div class="wrap"><h1>Automation</h1><p>Hermes / Cowboy and operators use the same mapped commands and the same permission checks as the REST routes and services.</p>';
    $last=get_transient('bd_automation_last_'.get_current_user_id());
    if(is_array($last)) echo '<pre class="bd-automation-last">'.esc_html(wp_json_encode($last,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE)).'</pre>';
    $registry=bd_hermes_command_registry();
    echo '<h2>Command catalog</h2><p>Read only. The Hermes Agent reads the same list from <code>GET /wp-json/blank-desk/v1/ai/catalog</code>. The allowlist lives in Guard, not in this screen.</p>';
    echo '<table class="widefat striped"><thead><tr><th>Command</th><th>Kind</th><th>Ability</th><th>Allowed</th><th>Description</th></tr></thead><tbody>';
    foreach($registry as $cmd=>$c){
        $allowed=bd_automation_authorize(get_current_user_id(),(string)$c['ability']);
        echo '<tr><td><code>'.esc_html($cmd).'</code></td><td>'.esc_html((string)$c['kind']).'</td><td>'.esc_html((string)$c['ability']).'</td><td>'.($allowed?'yes':'no').'</td><td>'.esc_html((string)$c['description']).'</td></tr>';
    }
    echo '</tbody></table>';
    if(function_exists('bd_events_admin_sections')) echo bd_events_admin_sections();
    echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="bd_automation_run">';
    wp_nonce_field('bd_automation_run');
    echo '<p><label>Command <select name="command">';
    foreach($registry as $cmd=>$info) echo '<option value="'.esc_attr($cmd).'">'.esc_html($cmd).'</option>';
    echo '</select></label></p><p><label>Payload JSON<br><textarea name="payload" rows="5" cols="70">{}</textarea></label></p>';
    submit_button('Run command');
    echo '</form></div>';
}

// Escaped output helpers used by readers/seo render paths.
function bd_render_blocks(array $blocks): string { $h=''; foreach($blocks as $b){ $t=esc_html((string)($b['text']??'')); if($t==='')continue; $type=(string)($b['type']??'paragraph'); if($type==='heading'){ $h.="<h2>$t</h2>"; } elseif($type==='quote'||$type==='pullquote'){ $attr=esc_html((string)($b['attribution']??'')); if($attr===''){ $sp=esc_html((string)($b['speaker']??'')); $ro=esc_html((string)($b['role']??'')); $attr=$sp!==''?($sp.($ro!==''?', '.$ro:'')):$ro; } $h.='<blockquote><p>'.$t.'</p>'.($attr!==''?'<cite>'.$attr.'</cite>':'').'</blockquote>'; } else { $h.="<p>$t</p>"; } } return $h; }
