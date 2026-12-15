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
require_once __DIR__.'/includes/cowboy.php';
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
}
add_action('plugins_loaded','bd_bd_tables',5);

// --- Permission callbacks ---
function bd_rest_actor(): int { return get_current_user_id(); }
function bd_rest_can_read(): bool { $u=bd_rest_actor(); if($u<1) return false; return current_user_can('edit_posts') || bd_has_service($u) || !empty(bd_memberships_for($u)); }
function bd_has_service(int $u): bool { global $wpdb; return (bool)$wpdb->get_var($wpdb->prepare("SELECT id FROM {$wpdb->prefix}bd_memberships WHERE user_id=%d AND role IN ('hermes','cowboy')",$u)); }
function bd_rest_can_write(): bool { return bd_rest_can_read(); }
function bd_rest_can_admin(): bool { return current_user_can('manage_options'); }
/** Shared permission gate for every automation surface: REST, MCP/Cowboy, webhooks, admin UI. */
function bd_automation_authorize(int $uid,string $ability,array $ctx=[]): bool {
    if($uid<1) return false;
    $isService=function_exists('bd_has_service')&&bd_has_service($uid);
    if($isService){
        if(function_exists('bd_guard_service_allowed')) return bd_guard_service_allowed($uid,$ability);
        return true;
    }
    if(user_can($uid,'manage_options')) return true;
    if(function_exists('bd_memberships_for')) return !empty(bd_memberships_for($uid));
    return user_can($uid,'edit_posts');
}
function bd_automation_command_ability(string $cmd): string {
    return match($cmd){
        'search-stories'=>'stories:read',
        'create-draft'=>'stories:create',
        'propose-revision'=>'stories:revise',
        'bulk-approve','bulk-publish','bulk-move-section'=>'stories:plan',
        'plan-front-page'=>'front:plan',
        'propose-placement'=>'ads:propose',
        'propose-paywall'=>'readers:propose',
        'queue-youtube-upload'=>'media:upload',
        'queue-post','queue-newsletter'=>'distribution:queue',
        default=>'unknown',
    };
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
    // /ai/{command} runs a fixed, mapped command. Never arbitrary PHP.
    register_rest_route('blank-desk/v1','/ai/(?P<command>[a-z-]+)',['methods'=>'POST','callback'=>'bd_rest_ai','permission_callback'=>'bd_rest_can_write']);
    register_rest_route('blank-desk/v1','/stories/bulk-section',['methods'=>'POST','callback'=>'bd_rest_bulk_section','permission_callback'=>'bd_rest_can_write']);
    register_rest_route('blank-desk/v1','/stories/(?P<id>\d+)/distribute',['methods'=>'POST','callback'=>'bd_rest_distribute','permission_callback'=>'bd_rest_can_write']);
    register_rest_route('blank-desk/v1','/stories/(?P<id>\d+)/propose-paywall',['methods'=>'POST','callback'=>'bd_rest_propose_paywall','permission_callback'=>'bd_rest_can_write']);
    register_rest_route('blank-desk/v1','/ads/propose-placement',['methods'=>'POST','callback'=>'bd_rest_propose_placement','permission_callback'=>'bd_rest_can_write']);
    register_rest_route('blank-desk/v1','/media/youtube-upload',['methods'=>'POST','callback'=>'bd_rest_queue_youtube','permission_callback'=>'bd_rest_can_write']);
});

function bd_story_row(int $id): array {
    return ['id'=>$id,'title'=>get_the_title($id),'slug'=>get_post_field('post_name',$id),
        'lead'=>(string)get_post_meta($id,'bd_lead',true),'edition'=>(string)get_post_meta($id,'bd_edition',true),
        'language'=>(string)get_post_meta($id,'bd_language',true),'primary_section'=>(string)get_post_meta($id,'bd_primary_section',true),
        'story_group'=>(string)get_post_meta($id,'bd_story_group',true),'status'=>get_post_status($id),
        'updated_at'=>strtotime(get_post_field('post_modified',$id))?:0,'url'=>bd_story_url($id),
        'local_desks'=>function_exists('bd_story_local_desks')?bd_story_local_desks($id):[],
        'translations'=>function_exists('bd_story_translations')?bd_story_translations($id):[],
        'revision'=>(int)get_post_meta($id,'bd_revision',true)];
}
function bd_rest_search(WP_REST_Request $r): array {
    $q=[]; foreach(['edition','language','primary_section','status','story_group','keywords'] as $f) if($r->get_param($f)!==null) $q[$f]=sanitize_text_field((string)$r->get_param($f));
    $posts=get_posts(['post_type'=>'bd_story','post_status'=>'any','posts_per_page'=>200]);
    $stories=[]; $uid=bd_rest_actor();
    foreach($posts as $p){ $row=bd_story_row($p->ID); if($row['status']!=='publish' && !bd_can($uid,$row['edition'],'read_private',$row['language'],$row['primary_section'])) continue; $stories[]=$row; }
    $q['limit']=(int)($r->get_param('limit')?:20); if($r->get_param('cursor')) $q['cursor']=(int)$r->get_param('cursor');
    return Search::filter($stories,$q);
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
    $id=wp_insert_post(['post_type'=>'bd_story','post_title'=>sanitize_text_field((string)($d['title']??'Untitled')),'post_name'=>sanitize_title((string)($d['slug']??($d['title']??'untitled'))),'post_status'=>'draft','post_content'=>'']);
    if(is_wp_error($id)) return $id;
    bd_apply_payload($id,$d);
    if($key!=='') bd_idem_put($key,$digest,(int)$id);
    bd_audit($uid,"story:$id",'create','ok');
    $row=bd_story_row((int)$id); $row['reused']=false; return $row;
}
function bd_rest_revise(WP_REST_Request $r): array|WP_Error {
    $id=(int)$r['id']; if(get_post_type($id)!=='bd_story') return new WP_Error('bd_not_found','Not found',['status'=>404]);
    $uid=bd_rest_actor(); if(!bd_can($uid,get_post_meta($id,'bd_edition',true),'edit_own',get_post_meta($id,'bd_language',true),get_post_meta($id,'bd_primary_section',true))) return new WP_Error('bd_denied','Denied',['status'=>403]);
    $d=$r->get_json_params()?:[]; $expected=$r->get_param('expected_revision')??($d['expected_revision']??null);
    if($expected!==null && (int)$expected!==(int)get_post_meta($id,'bd_revision',true)) return new WP_Error('bd_conflict','Stale revision',['status'=>409]);
    bd_apply_payload($id,$d); delete_post_meta($id,'bd_approval');
    $rev=wp_save_post_revision($id); if($rev) update_post_meta($id,'bd_approved_revision',(int)$rev);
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
function bd_rest_health(): array { global $wpdb; return ['ok'=>true,'schema'=>get_option('bd_schema_version'),'editions'=>count(get_option('bd_editions',[])),'audit_rows'=>(int)$wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}bd_audit"),'jobs'=>(int)$wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}bd_jobs"),'suite'=>defined('BD_SUITE_VERSION')?BD_SUITE_VERSION:'',
              'cron'=>bd_cron_mode(),'last_cron_run'=>get_option('bd_cron_last_run',null),'jobs_by_kind'=>function_exists('bd_job_health')?bd_job_health():[]]; }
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
 * The AI command table. One command name maps to one registered route handler.
 * The table is fixed: a request can never reach arbitrary PHP.
 * search, create and revise run now. bulk-approve and bulk-publish stop at a plan,
 * because an AI must not publish without a human execute step.
 */
function bd_ai_commands(): array {
    return [
        'search-stories'   => ['search','bd_rest_search'],
        'create-draft'     => ['create','bd_rest_create'],
        'propose-revision' => ['revise','bd_rest_revise'],
        'bulk-approve'     => ['plan','bd_rest_plan'],
        'bulk-publish'     => ['plan','bd_rest_plan'],
        'bulk-move-section'=> ['bulk-section','bd_rest_bulk_section'],
        'plan-front-page'  => ['front-page','bd_ai_plan_front_page'],
        'propose-placement'=> ['ads','bd_rest_propose_placement'],
        'propose-paywall'  => ['readers','bd_rest_propose_paywall'],
        'queue-youtube-upload'=> ['media','bd_rest_queue_youtube'],
        'queue-post'       => ['distribution','bd_rest_distribute'],
        'queue-newsletter' => ['distribution','bd_rest_distribute'],
    ];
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
        return ['ok'=>true,'job_id'=>$job,'status'=>'queued','kind'=>'newsletter'];
    }
    if($storyId<1||get_post_type($storyId)!=='bd_story') return new WP_Error('bd_not_found','Not found',['status'=>404]);
    if(get_post_status($storyId)!=='publish') return new WP_Error('bd_not_published','Story is not published',['status'=>409]);
    $edition=(string)get_post_meta($storyId,'bd_edition',true); $lang=(string)get_post_meta($storyId,'bd_language',true); $section=(string)get_post_meta($storyId,'bd_primary_section',true);
    if(!bd_can($uid,$edition,'publish',$lang,$section)) return new WP_Error('bd_denied','Denied',['status'=>403]);
    if(!function_exists('bd_queue_social')) return new WP_Error('bd_unavailable','Distribution service not loaded',['status'=>501]);
    $out=bd_queue_social($storyId,$provider);
    if(isset($out['error'])) return new WP_Error('bd_'.$out['error'],(string)$out['error'],['status'=>409]);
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
    return ['ok'=>true,'job_id'=>$id,'status'=>'queued','privacy'=>'private','approval'=>null];
}
/** Hermes/Cowboy proposes an ad placement; an operator must approve third-party creatives. */
function bd_rest_propose_placement(WP_REST_Request $r): array|WP_Error {
    $d=$r->get_json_params()?:[]; $uid=bd_rest_actor();
    if(!bd_automation_authorize($uid,'ads:propose')) return new WP_Error('bd_denied','Denied',['status'=>403]);
    if(!function_exists('bd_ad_placement_propose')) return new WP_Error('bd_unavailable','Ads service not loaded',['status'=>501]);
    $out=bd_ad_placement_propose($uid,$d);
    if(isset($out['error'])) return new WP_Error('bd_'.$out['error'],(string)$out['error'],['status'=>400]);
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
/** Run one mapped AI command with the shared permission gate. Used by REST, MCP/Cowboy and admin UI. */
function bd_automation_run_ai_command(string $cmd,int $uid,array $params=[],string $surface='rest'): array|WP_Error {
    $cmd=sanitize_key($cmd); $map=bd_ai_commands();
    if(!isset($map[$cmd])) return new WP_Error('bd_unknown_command','Unknown command',['status'=>404]);
    [$maps_to,$cb]=$map[$cmd];
    if(!function_exists($cb)) return new WP_Error('bd_command_unavailable','Command is not available',['status'=>501]);
    $allowed=bd_automation_authorize($uid,bd_automation_command_ability($cmd));
    if(function_exists('bd_guard_audit_command')) bd_guard_audit_command($surface,$cmd,$params,$uid,$allowed);
    if(!$allowed) return new WP_Error('bd_denied','Denied',['status'=>403]);
    $req=new WP_REST_Request('POST','/blank-desk/v1/ai/'.$cmd);
    $req->set_header('content-type','application/json');
    $req->set_body(wp_json_encode($params));
    $req->set_param('command',$cmd);
    if($cmd==='bulk-publish') $req->set_param('action','publish');
    if($cmd==='queue-newsletter') $req->set_param('kind','newsletter');
    if($cmd==='queue-post') $req->set_param('kind','social');
    return $cb($req);
}
function bd_rest_ai(WP_REST_Request $r): array|WP_Error {
    $cmd=sanitize_key((string)$r['command']); $map=bd_ai_commands();
    if(!isset($map[$cmd])) return new WP_Error('bd_unknown_command','Unknown command',['status'=>404]);
    $maps_to=$map[$cmd][0]; $uid=bd_rest_actor();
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
    echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="bd_automation_run">';
    wp_nonce_field('bd_automation_run');
    echo '<p><label>Command <select name="command">';
    foreach(bd_ai_commands() as $cmd=>$info) echo '<option value="'.esc_attr($cmd).'">'.esc_html($cmd).'</option>';
    echo '</select></label></p><p><label>Payload JSON<br><textarea name="payload" rows="5" cols="70">{}</textarea></label></p>';
    submit_button('Run command');
    echo '</form></div>';
}

// Escaped output helpers used by readers/seo render paths.
function bd_render_blocks(array $blocks): string { $h=''; foreach($blocks as $b){ $t=esc_html((string)($b['text']??'')); if($t==='')continue; $h.= ($b['type']??'paragraph')==='heading'?"<h2>$t</h2>":"<p>$t</p>"; } return $h; }
