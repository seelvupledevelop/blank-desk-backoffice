<?php
/**
 * Plugin Name: Blank Desk Editorial
 * Description: Desk ACL, workflow, issues, front-page placements, bulk jobs.
 * Version: 0.3.2
 * Requires at least: 6.5
 * Requires PHP: 8.2
 * Author: Eclectic Edition
 * Text Domain: blank-desk-editorial
 */
declare(strict_types=1);
defined('ABSPATH')||exit;

require_once __DIR__.'/includes/core-fallback.php';
use EclecticEdition\BlankDesk\{Access,Workflow,Issues,BulkPlan,Editions};
const BD_EDITORIAL_SCHEMA='1';
function bd_editorial_install(bool $force=false): void {
    global $wpdb;
    if(!$force && (string)get_option('bd_editorial_schema','')===BD_EDITORIAL_SCHEMA) return;
    $c=$wpdb->get_charset_collate();
    $tables=[
        "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}bd_memberships (id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT, user_id BIGINT NOT NULL, edition VARCHAR(64) NOT NULL, role VARCHAR(32) NOT NULL, languages LONGTEXT, sections LONGTEXT, PRIMARY KEY(id), UNIQUE KEY u (user_id,edition)) $c;",
        "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}bd_placements (id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT, edition VARCHAR(64) NOT NULL, language VARCHAR(16) NOT NULL, slot VARCHAR(32) NOT NULL, story_ids LONGTEXT, layout_token VARCHAR(32) NOT NULL DEFAULT 'grid', scheduled_at DATETIME NULL, PRIMARY KEY(id), KEY e (edition,language,slot)) $c;",
        "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}bd_issues (id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT, edition VARCHAR(64) NOT NULL, volume INT NOT NULL, issue_number INT NOT NULL, issue_date DATE NOT NULL, status VARCHAR(16) NOT NULL DEFAULT 'draft', display_string VARCHAR(255) NOT NULL DEFAULT '', PRIMARY KEY(id), UNIQUE KEY u (edition,volume,issue_number)) $c;",
    ];
    foreach($tables as $sql) $wpdb->query($sql);
    $ok=true;
    foreach(['bd_memberships','bd_placements','bd_issues'] as $t){
        $name=$wpdb->prefix.$t;
        if((string)$wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s',$wpdb->esc_like($name)))!==$name){ $ok=false; break; }
    }
    if($ok) update_option('bd_editorial_schema',BD_EDITORIAL_SCHEMA,false);
}
add_action('plugins_loaded','bd_editorial_install',19);
register_activation_hook(__FILE__,function(){ bd_editorial_install(); });
if(!function_exists('bd_memberships_invalidate')){ function bd_memberships_invalidate(?int $uid=null): void { if($uid===null) unset($GLOBALS['bd_memberships_memo']); else unset($GLOBALS['bd_memberships_memo'][$uid]); } }
if(!function_exists('bd_memberships_for')){ function bd_memberships_for(int $uid): array { if(isset($GLOBALS['bd_memberships_memo'][$uid])) return $GLOBALS['bd_memberships_memo'][$uid]; global $wpdb; $rows=$wpdb->get_results($wpdb->prepare("SELECT * FROM {$wpdb->prefix}bd_memberships WHERE user_id=%d",$uid),ARRAY_A)?:[]; $out=[]; foreach($rows as $r) $out[$r['edition']]=['role'=>$r['role'],'languages'=>json_decode($r['languages']?:'[]',true)?:[],'sections'=>json_decode($r['sections']?:'[]',true)?:[]]; $GLOBALS['bd_memberships_memo'][$uid]=$out; return $out; } }
if(!function_exists('bd_can')){ function bd_can(int $uid,string $edition,string $action,string $lang='',string $section=''): bool { $m=bd_memberships_for($uid); return (new Access([$uid=>$m]))->can($uid,$edition,$action,$lang,$section); } }
// Enforce workflow on status transitions; published pins approved revision.
function bd_workflow_bypass(?bool $set=null): bool { static $b=false; if($set!==null) $b=$set; return $b; }
add_action('transition_post_status',function($new,$old,$post){ static $busy=false; if($busy||bd_workflow_bypass()||get_post_type($post)!=='bd_story')return;
 $map=['publish'=>'published']; $from=$map[$old]??$old; $to=$map[$new]??$new;
 if($from===$to) return;
 if(!in_array($from,Workflow::STATES,true)||!in_array($to,Workflow::STATES,true))return;
 if(!Workflow::canTransition($from,$to)){ $busy=true; wp_update_post(['ID'=>$post->ID,'post_status'=>$old]); $busy=false; bd_audit(0,"story:{$post->ID}","transition_blocked:$from->$to",'denied'); } },10,3);
function bd_issue_display(string $edition,int $vol,int $num,string $locale='en'): string { return Issues::display($vol,$num,$locale); }

// --- Stage 1 memberships seed (idempotent) ---
function bd_seed_memberships(): array { global $wpdb; $made=[];
 $seed=[['login'=>'rome.writer','role'=>'writer','edition'=>'rome','langs'=>['it'],'sections'=>['economy']],['login'=>'rome.chief','role'=>'chief_editor','edition'=>'rome','langs'=>['it','en'],'sections'=>[]],['login'=>'brussels.chief','role'=>'chief_editor','edition'=>'brussels','langs'=>['fr','nl','de','en'],'sections'=>[]],['login'=>'global.chief','role'=>'network_admin','edition'=>'global','langs'=>['en'],'sections'=>[]],['login'=>'hermes.service','role'=>'hermes','edition'=>'global','langs'=>[],'sections'=>[]]];
 foreach($seed as $s){ $u=get_user_by('login',$s['login']); if(!$u){ $uid=wp_insert_user(['user_login'=>$s['login'],'user_pass'=>wp_generate_password(24,true,true),'user_email'=>$s['login'].'@example.invalid','role'=>'subscriber','display_name'=>$s['login']]); if(is_wp_error($uid)) continue; $u=get_user_by('id',$uid); }
  $exists=$wpdb->get_var($wpdb->prepare("SELECT id FROM {$wpdb->prefix}bd_memberships WHERE user_id=%d AND edition=%s",$u->ID,$s['edition'])); if(!$exists){ $wpdb->insert("{$wpdb->prefix}bd_memberships",['user_id'=>$u->ID,'edition'=>$s['edition'],'role'=>$s['role'],'languages'=>wp_json_encode($s['langs']),'sections'=>wp_json_encode($s['sections'])]); $made[]=$s['login']; }
  if($s['role']==='hermes'&&get_user_meta($u->ID,'bd_service_scopes',true)===''){
   $seedScopes=['stories:read','stories:create','newsletter:draft','distribution:queue'];
   $admin=(int)(get_users(['role'=>'administrator','number'=>1,'fields'=>'ID'])[0]??0);
   if($admin>0&&function_exists('bd_guard_set_service_scopes')) bd_guard_set_service_scopes((int)$u->ID,$seedScopes,$admin);
   else { update_user_meta($u->ID,'bd_service_account',1); update_user_meta($u->ID,'bd_service_scopes',$seedScopes); }
  } }
 bd_memberships_invalidate();
 return $made; }

// --- Approval binding: revision + content hash ---
function bd_story_hash(int $id): string { $blocks=get_post_meta($id,'bd_blocks',true)?:[]; return Workflow::hash(['title'=>get_the_title($id),'blocks'=>$blocks,'lead'=>(string)get_post_meta($id,'bd_lead',true)]); }
function bd_approve(int $id,int $uid): array { if(!bd_can($uid,get_post_meta($id,'bd_edition',true),'approve',get_post_meta($id,'bd_language',true),get_post_meta($id,'bd_primary_section',true))) return ['error'=>'denied'];
 $rev=wp_save_post_revision($id); update_post_meta($id,'bd_approval',['revision_id'=>(int)($rev?:0),'content_hash'=>bd_story_hash($id),'approved_by'=>$uid,'approved_at'=>time()]); bd_audit($uid,"story:$id",'approve','ok');
 if(function_exists('bd_event_emit')) bd_event_emit('story.approved',['story_id'=>$id,'revision_id'=>(int)($rev?:0),'edition'=>(string)get_post_meta($id,'bd_edition',true),'language'=>(string)get_post_meta($id,'bd_language',true)]);
 return ['approved'=>true,'revision_id'=>(int)($rev?:0),'hash'=>bd_story_hash($id)]; }
function bd_approval_valid(int $id): bool { $a=get_post_meta($id,'bd_approval',true); return is_array($a)&&Workflow::approvalValid($a,bd_story_hash($id),(int)get_post_meta($id,'bd_approved_revision',true) ?: (int)($a['revision_id']??-1)); }
function bd_publish(int $id,int $uid): array { if(!bd_can($uid,get_post_meta($id,'bd_edition',true),'publish',get_post_meta($id,'bd_language',true),get_post_meta($id,'bd_primary_section',true))) return ['error'=>'denied'];
 if(function_exists('bd_canonical_conflict') && bd_canonical_conflict($id)) return ['error'=>'canonical_conflict'];
 $a=get_post_meta($id,'bd_approval',true); if(!is_array($a)) return ['error'=>'not_approved']; if($a['content_hash']!==bd_story_hash($id)) return ['error'=>'stale_approval'];
 bd_workflow_bypass(true); wp_update_post(['ID'=>$id,'post_status'=>'publish']); bd_workflow_bypass(false); bd_audit($uid,"story:$id",'publish','ok');
 if(function_exists('bd_event_emit')) bd_event_emit('story.published',['story_id'=>$id,'edition'=>(string)get_post_meta($id,'bd_edition',true),'language'=>(string)get_post_meta($id,'bd_language',true),'section'=>(string)get_post_meta($id,'bd_primary_section',true)]);
 return ['published'=>true,'url'=>bd_story_url($id),'status'=>get_post_status($id)]; }

// --- Persisted bulk plans (expiring, digest-bound, retry-safe) ---
function bd_bulk_plan(array $ids,int $uid,string $action): array { global $wpdb; $prime=array_values(array_unique(array_filter(array_map('intval',$ids),fn($i)=>$i>0))); if($prime && function_exists('bd_story_prime_rows')) bd_story_prime_rows($prime); $items=[]; foreach($ids as $id){ $rev=(int)get_post_meta($id,'bd_revision',true); $allowed=bd_can($uid,get_post_meta($id,'bd_edition',true),$action==='publish'?'publish':'approve',get_post_meta($id,'bd_language',true),get_post_meta($id,'bd_primary_section',true)); $items[]=['id'=>(int)$id,'revision'=>$rev,'allowed'=>$allowed,'block'=>$allowed?null:'denied','url'=>bd_story_url((int)$id)]; }
 $plan=['actor'=>$uid,'action'=>$action,'items'=>$items,'expires'=>time()+900]; $plan['digest']=hash('sha256',wp_json_encode([$uid,$action,$items])); $wpdb->insert("{$wpdb->prefix}bd_jobs",['kind'=>'bulk_'.$action,'target'=>$plan['digest'],'payload'=>wp_json_encode($plan),'status'=>'planned','created_at'=>current_time('mysql',true)]); $plan['job_id']=(int)$wpdb->insert_id; return $plan; }
function bd_bulk_execute(int $jobId,string $digest,int $uid): array { global $wpdb; $row=$wpdb->get_row($wpdb->prepare("SELECT * FROM {$wpdb->prefix}bd_jobs WHERE id=%d",$jobId),ARRAY_A); if(!$row) return ['error'=>'no_plan']; $plan=json_decode($row['payload'],true); if(hash_equals($plan['digest'],$digest)!==true) return ['error'=>'digest_mismatch']; if($plan['expires']<time()) return ['error'=>'expired'];
 $ids=array_map(fn($it)=>(int)$it['id'],$plan['items']); if($ids && function_exists('bd_story_prime_rows')) bd_story_prime_rows($ids);
 $results=[]; foreach($plan['items'] as $it){ $cur=['id'=>$it['id'],'revision'=>(int)get_post_meta($it['id'],'bd_revision',true)]; if($cur['revision']!==$it['revision']){ $results[]=['id'=>$it['id'],'status'=>'stale']; continue; } if(!bd_can($uid,get_post_meta($it['id'],'bd_edition',true),$plan['action']==='publish'?'publish':'approve',get_post_meta($it['id'],'bd_language',true),get_post_meta($it['id'],'bd_primary_section',true))){ $results[]=['id'=>$it['id'],'status'=>'denied']; continue; } $r=$plan['action']==='publish'?bd_publish($it['id'],$uid):bd_approve($it['id'],$uid); $results[]=['id'=>$it['id'],'status'=>isset($r['error'])?'failed':'ok','error'=>$r['error']??null]; }
 $wpdb->update("{$wpdb->prefix}bd_jobs",['status'=>'done','payload'=>wp_json_encode($plan+['results'=>$results])],['id'=>$jobId]); return ['job_id'=>$jobId,'results'=>$results]; }
// revision counter keeps bulk staleness checks honest
add_action('save_post_bd_story',function($id){ if(wp_is_post_revision($id)||wp_is_post_autosave($id))return; update_post_meta($id,'bd_revision',(int)get_post_meta($id,'bd_revision',true)+1); },5);

// --- Shared desk services. The REST routes and the admin screens call these, never their own checks. ---
function bd_desk_seed_admin_memberships(): int {
    // A site administrator is a network admin on every desk, like the REST layer expects.
    $made=0; $editions=get_option('bd_editions',[]);
    if(!$editions) return 0;
    bd_memberships_invalidate(); // read fresh rows: a direct delete must not be hidden by the memory cache
    global $wpdb;
    foreach(get_users(['role'=>'administrator','number'=>-1,'fields'=>'all']) as $u){
        $have=bd_memberships_for((int)$u->ID);
        foreach($editions as $e){
            $code=(string)($e['code']??''); if($code===''||isset($have[$code])) continue;
            $wpdb->replace("{$wpdb->prefix}bd_memberships",['user_id'=>(int)$u->ID,'edition'=>$code,'role'=>'network_admin','languages'=>wp_json_encode(array_keys((array)($e['languages']??[]))),'sections'=>wp_json_encode([])]);
            $made++;
        }
    }
    if($made>0) bd_memberships_invalidate();
    return $made;
}
// One-time seeding guard. Normal page loads read one option and stop.
const BD_ADMIN_DESK_SEED_VERSION='3';
function bd_admin_desk_seed_guard(): void {
    if(get_option('bd_admin_desk_seed_version')===BD_ADMIN_DESK_SEED_VERSION) return;
    // Editions come from the seed. A load before the seed (a fresh install, a plugin activation
    // run) must not mark the guard done with zero memberships: try again on the next load.
    if(!get_option('bd_editions')) return;
    if(function_exists('bd_editorial_install')) bd_editorial_install();
    bd_desk_seed_admin_memberships();
    update_option('bd_admin_desk_seed_version',BD_ADMIN_DESK_SEED_VERSION);
}
add_action('plugins_loaded','bd_admin_desk_seed_guard',20);
register_activation_hook(__FILE__,function(){
    if(function_exists('bd_editorial_install')) bd_editorial_install();
    bd_desk_seed_admin_memberships();
    update_option('bd_admin_desk_seed_version',BD_ADMIN_DESK_SEED_VERSION);
});
// A new or promoted administrator becomes a network admin on every desk.
add_action('user_register',function($uid){
    $u=get_userdata($uid);
    if($u&&in_array('administrator',(array)$u->roles,true)) bd_desk_seed_admin_memberships();
});
add_action('promoted_user',function(){ bd_desk_seed_admin_memberships(); });

/** Editions registry. Validates, then saves. Only a network admin may change it. */
function bd_save_editions(array $input,int $uid): array {
    if(!bd_can($uid,'global','manage_any')) return ['error'=>'denied'];
    $existing=[];
    foreach((array)get_option('bd_editions',[]) as $old){
        if(is_array($old)&&isset($old['code'])) $existing[(string)$old['code']]=$old;
    }
    $clean=[]; $segments=[];
    foreach($input as $key=>$e){
        if(!is_array($e)) return ['error'=>'bad_edition'];
        $raw=is_string($key)&&!ctype_digit($key)?$key:(string)($e['code']??'');
        $code=strtolower(preg_replace('/[^a-z0-9-]/','',$raw)??'');
        if($code===''||strlen($code)>32||ctype_digit($code)) return ['error'=>'bad_code'];
        $segment=trim((string)($e['segment']??''));
        if($segment===''||str_contains($segment,'/')) return ['error'=>'bad_segment.'.$code];
        if(isset($segments[strtolower($segment)])) return ['error'=>'duplicate_segment.'.$segment];
        $segments[strtolower($segment)]=true;
        $langs=[]; $labels=[];
        foreach((array)($e['languages']??[]) as $lc=>$l){
            $lc=strtolower((string)$lc);
            if(!preg_match('/^[a-z]{2}(-[a-z]{2})?$/',$lc)) return ['error'=>'bad_language.'.$lc];
            $ls=trim((string)($l['segment']??''));
            if($ls===''||str_contains($ls,'/')) return ['error'=>'bad_language_segment.'.$lc];
            $dir=in_array(($l['dir']??'ltr'),['ltr','rtl'],true)?$l['dir']:'ltr';
            $langs[$lc]=['code'=>$lc,'segment'=>$ls,'dir'=>$dir];
            $label=trim((string)($e['labels'][$lc]??''));
            $labels[$lc]=$label!==''?$label:$ls;
        }
        if(!$langs) return ['error'=>'no_languages.'.$code];
        $prev=$existing[$code]??[];
        $country=array_key_exists('country',$e)?trim((string)$e['country']):(string)($prev['country']??'');
        $city=array_key_exists('city',$e)?trim((string)$e['city']):(string)($prev['city']??'');
        $roster=array_key_exists('roster',$e)?trim((string)$e['roster']):(string)($prev['roster']??'');
        $clean[$code]=['code'=>$code,'segment'=>$segment,'labels'=>$labels,'languages'=>$langs,'country'=>$country,'city'=>$city,'roster'=>$roster];
    }
    if(!$clean) return ['error'=>'no_editions'];
    update_option('bd_editions',array_values($clean));
    bd_audit($uid,'editions','save','ok');
    return ['ok'=>true,'editions'=>array_values($clean)];
}

/** Queue rows for one real post status from IDs and desk meta, review rights checked. */
function bd_queue_meta_rows(int $uid,string $status,int $limit=100): array {
    global $wpdb;
    $limit=max(1,min(201,$limit));
    $rows=$wpdb->get_results($wpdb->prepare(
        "SELECT p.ID, MAX(p.post_modified) modified,
                MAX(CASE WHEN pm.meta_key='bd_edition' THEN pm.meta_value END) edition,
                MAX(CASE WHEN pm.meta_key='bd_language' THEN pm.meta_value END) language,
                MAX(CASE WHEN pm.meta_key='bd_primary_section' THEN pm.meta_value END) section
         FROM {$wpdb->posts} p
         LEFT JOIN {$wpdb->postmeta} pm ON pm.post_id=p.ID AND pm.meta_key IN ('bd_edition','bd_language','bd_primary_section')
         WHERE p.post_type='bd_story' AND p.post_status=%s
         GROUP BY p.ID ORDER BY modified DESC, p.ID DESC LIMIT %d",
        $status,$limit
    ),ARRAY_A)?:[];
    $out=[];
    foreach($rows as $r){
        $edition=(string)($r['edition']??''); $lang=(string)($r['language']??''); $section=(string)($r['section']??'');
        if(!bd_can($uid,$edition,'review',$lang,$section)) continue;
        $out[]=['id'=>(int)$r['ID'],'edition'=>$edition,'language'=>$lang,'section'=>$section];
    }
    return $out;
}

/** Newsroom queue rows the actor may review, newest first. */
function bd_queue_rows(int $uid,string $status='pending_review',int $limit=100): array {
    $items=bd_queue_meta_rows($uid,$status,$limit);
    $ids=array_column($items,'id');
    if(!$ids) return [];
    if(function_exists('_prime_post_caches')) _prime_post_caches($ids,true,true);
    $rows=[];
    foreach($items as $it){
        $p=get_post($it['id']);
        if(!$p || $p->post_type!=='bd_story' || (string)get_post_status($p)!==$status) continue;
        $note=get_post_meta($p->ID,'bd_review_note',true);
        $rows[]=['id'=>$p->ID,'title'=>get_the_title($p->ID),'edition'=>$it['edition'],'language'=>$it['language'],'section'=>$it['section'],'status'=>(string)get_post_status($p),'revision'=>(int)get_post_meta($p->ID,'bd_revision',true),'updated'=>strtotime($p->post_modified)?:0,'url'=>bd_story_url($p->ID),'note'=>is_array($note)?$note:[],'rights'=>bd_story_media_rights($p->ID)];
    }
    return $rows;
}

/** Count queue rows for the actor from IDs and desk meta only, bounded to limit. */
function bd_queue_count(int $uid,string $status='pending_review',int $limit=200): int {
    return count(bd_queue_meta_rows($uid,$status,$limit));
}

/** Media rights for a story, normalized. */
const BD_MEDIA_RIGHTS=['owned','licensed','public_domain','none'];
function bd_story_media_rights(int $id): array {
    $m=get_post_meta($id,'bd_media_rights',true);
    $m=is_array($m)?$m:[];
    $rights=(string)($m['rights']??'');
    if(!in_array($rights,BD_MEDIA_RIGHTS,true)) $rights='';
    return ['rights'=>$rights,'note'=>is_string($m['note']??null)?$m['note']:'' ];
}
/** Set a story's media rights. The writer of the story, or a desk reviewer, may set it. */
function bd_story_set_media_rights(int $id,int $uid,string $rights,string $note=''): array {
    if(get_post_type($id)!=='bd_story') return ['error'=>'not_found'];
    if(!in_array($rights,BD_MEDIA_RIGHTS,true)) return ['error'=>'bad_rights'];
    $edition=(string)get_post_meta($id,'bd_edition',true); $lang=(string)get_post_meta($id,'bd_language',true); $section=(string)get_post_meta($id,'bd_primary_section',true);
    if(!bd_can($uid,$edition,'edit_own',$lang,$section)&&!bd_can($uid,$edition,'review',$lang,$section)) return ['error'=>'denied'];
    $note=sanitize_textarea_field(substr($note,0,500));
    update_post_meta($id,'bd_media_rights',['rights'=>$rights,'note'=>$note]);
    bd_audit($uid,"story:$id",'media_rights',$rights);
    return ['ok'=>true,'rights'=>$rights];
}

/** One decision on a queued story: approve, or request changes with a note. */
function bd_queue_decision(int $id,int $uid,string $decision,string $note=''): array {
    if(get_post_type($id)!=='bd_story') return ['error'=>'not_found'];
    $edition=(string)get_post_meta($id,'bd_edition',true); $lang=(string)get_post_meta($id,'bd_language',true); $section=(string)get_post_meta($id,'bd_primary_section',true);
    if($decision==='approve'){
        if(!bd_can($uid,$edition,'approve',$lang,$section)) return ['error'=>'denied'];
        $out=bd_approve($id,$uid); if(isset($out['error'])) return $out;
        bd_workflow_bypass(true); wp_update_post(['ID'=>$id,'post_status'=>'pending_review']); bd_workflow_bypass(false);
        return ['ok'=>true,'decision'=>'approve','status'=>get_post_status($id),'revision_id'=>$out['revision_id']??0];
    }
    if($decision==='request_changes'){
        if(!bd_can($uid,$edition,'review',$lang,$section)) return ['error'=>'denied'];
        $from=(string)get_post_status($id); $to='changes_requested';
        if(!Workflow::canTransition($from,$to)) return ['error'=>'bad_transition'];
        $note=trim($note); if($note==='') return ['error'=>'note_required'];
        update_post_meta($id,'bd_review_note',['by'=>$uid,'at'=>time(),'note'=>sanitize_textarea_field($note)]);
        bd_workflow_bypass(true); wp_update_post(['ID'=>$id,'post_status'=>$to]); bd_workflow_bypass(false);
        bd_audit($uid,"story:$id",'request_changes','ok');
        return ['ok'=>true,'decision'=>'request_changes','status'=>$to];
    }
    return ['error'=>'bad_decision'];
}

/** Writer or editor submits a story for review. */
function bd_submit_for_review(int $id,int $uid): array {
    if(get_post_type($id)!=='bd_story') return ['error'=>'not_found'];
    $edition=(string)get_post_meta($id,'bd_edition',true); $lang=(string)get_post_meta($id,'bd_language',true); $section=(string)get_post_meta($id,'bd_primary_section',true);
    if(!bd_can($uid,$edition,'edit_own',$lang,$section)) return ['error'=>'denied'];
    $from=(string)get_post_status($id); $to='pending_review';
    if(!Workflow::canTransition($from,$to)) return ['error'=>'bad_transition'];
    bd_workflow_bypass(true); wp_update_post(['ID'=>$id,'post_status'=>$to]); bd_workflow_bypass(false);
    bd_audit($uid,"story:$id",'review:'.$to,'ok');
    return ['ok'=>true,'status'=>$to];
}

/** Issue register. Create and status changes need manage_issue on that edition. */
function bd_issue_create(string $edition,int $volume,int $number,string $date,string $locale,int $uid): array {
    $eds=get_option('bd_editions',Editions::seed());
    if(!Editions::find($eds,$edition)) return ['error'=>'bad_edition'];
    if(!bd_can($uid,$edition,'manage_issue')) return ['error'=>'denied'];
    if($volume<1||$number<1) return ['error'=>'bad_number'];
    if(!preg_match('/^\d{4}-\d{2}-\d{2}$/',$date)||!strtotime($date)) return ['error'=>'bad_date'];
    $locale=$locale!==''?$locale:'en';
    global $wpdb;
    $exists=$wpdb->get_var($wpdb->prepare("SELECT id FROM {$wpdb->prefix}bd_issues WHERE edition=%s AND volume=%d AND issue_number=%d",$edition,$volume,$number));
    if($exists) return ['error'=>'duplicate'];
    $display=Issues::display($volume,$number,$locale);
    $wpdb->insert("{$wpdb->prefix}bd_issues",['edition'=>$edition,'volume'=>$volume,'issue_number'=>$number,'issue_date'=>$date,'status'=>'draft','display_string'=>$display]);
    $id=(int)$wpdb->insert_id;
    bd_audit($uid,"issue:$id",'create','ok');
    return ['ok'=>true,'id'=>$id,'display_string'=>$display];
}
function bd_issue_rows(string $edition=''): array {
    global $wpdb;
    $sql="SELECT * FROM {$wpdb->prefix}bd_issues".($edition!=''?' WHERE edition=%s':'')." ORDER BY issue_date DESC, volume DESC, issue_number DESC LIMIT 200";
    $rows=$wpdb->get_results($edition!=''?$wpdb->prepare($sql,$edition):$sql,ARRAY_A)?:[];
    return array_map(fn($r)=>['id'=>(int)$r['id'],'edition'=>$r['edition'],'volume'=>(int)$r['volume'],'number'=>(int)$r['issue_number'],'date'=>$r['issue_date'],'status'=>$r['status'],'display'=>$r['display_string']],$rows);
}
function bd_issue_archive_rows(string $edition=''): array {
    global $wpdb;
    $sql="SELECT * FROM {$wpdb->prefix}bd_issues WHERE status='published'".($edition!=''?' AND edition=%s':'')." ORDER BY issue_date DESC LIMIT 200";
    $rows=$wpdb->get_results($edition!=''?$wpdb->prepare($sql,$edition):$sql,ARRAY_A)?:[];
    return array_map(fn($r)=>['id'=>(int)$r['id'],'edition'=>$r['edition'],'volume'=>(int)$r['volume'],'number'=>(int)$r['issue_number'],'date'=>$r['issue_date'],'status'=>$r['status'],'display'=>$r['display_string'],'locked'=>(int)($r['locked']??0)===1],$rows);
}
function bd_issue_set_status(int $id,string $status,int $uid): array {
    if(!in_array($status,['draft','published'],true)) return ['error'=>'bad_status'];
    global $wpdb; $row=$wpdb->get_row($wpdb->prepare("SELECT * FROM {$wpdb->prefix}bd_issues WHERE id=%d",$id),ARRAY_A);
    if(!$row) return ['error'=>'not_found'];
    if(!bd_can($uid,(string)$row['edition'],'manage_issue')) return ['error'=>'denied'];
    if(bd_issue_is_locked($id)) return ['error'=>'locked'];
    $wpdb->update("{$wpdb->prefix}bd_issues",['status'=>$status],['id'=>$id]);
    bd_audit($uid,"issue:$id",'status:'.$status,'ok');
    return ['ok'=>true,'status'=>$status];
}

/** Ensure the locked column exists (lazy migration). */
function bd_issue_ensure_locked_column(): void {
    global $wpdb;
    $table=$wpdb->prefix.'bd_issues';
    $col=$wpdb->get_var($wpdb->prepare("SHOW COLUMNS FROM $table LIKE %s",'locked'));
    if($col) return;
    $wpdb->query("ALTER TABLE $table ADD COLUMN locked TINYINT(1) NOT NULL DEFAULT 0");
}
function bd_issue_is_locked(int $id): bool {
    bd_issue_ensure_locked_column();
    global $wpdb;
    return (int)$wpdb->get_var($wpdb->prepare("SELECT locked FROM {$wpdb->prefix}bd_issues WHERE id=%d",$id))===1;
}
function bd_issue_lock(int $id,int $uid): array {
    bd_issue_ensure_locked_column();
    global $wpdb;
    $row=$wpdb->get_row($wpdb->prepare("SELECT * FROM {$wpdb->prefix}bd_issues WHERE id=%d",$id),ARRAY_A);
    if(!$row) return ['error'=>'not_found'];
    if(!bd_can($uid,(string)$row['edition'],'manage_issue')) return ['error'=>'denied'];
    $wpdb->update("{$wpdb->prefix}bd_issues",['locked'=>1],['id'=>$id]);
    bd_audit($uid,"issue:$id",'lock','ok');
    return ['ok'=>true,'locked'=>true];
}
function bd_issue_unlock(int $id,int $uid): array {
    bd_issue_ensure_locked_column();
    global $wpdb;
    $row=$wpdb->get_row($wpdb->prepare("SELECT * FROM {$wpdb->prefix}bd_issues WHERE id=%d",$id),ARRAY_A);
    if(!$row) return ['error'=>'not_found'];
    if(!bd_can($uid,(string)$row['edition'],'manage_issue')) return ['error'=>'denied'];
    $wpdb->update("{$wpdb->prefix}bd_issues",['locked'=>0],['id'=>$id]);
    bd_audit($uid,"issue:$id",'unlock','ok');
    return ['ok'=>true,'locked'=>false];
}
// Guard set_status against locked issues.
add_filter('bd_issue_set_status_guard',function($ok){ return $ok; });

/** Bulk preview: the same persisted plan the REST commands route builds. */
function bd_bulk_preview(array $ids,string $action,int $uid): array {
    if(!in_array($action,['approve','publish'],true)) return ['error'=>'bad_action'];
    $ids=array_values(array_unique(array_filter(array_map('intval',$ids),fn($i)=>$i>0)));
    if(!$ids) return ['error'=>'no_items'];
    if(function_exists('bd_story_prime_rows')) bd_story_prime_rows($ids);
    foreach($ids as $id) if(get_post_type($id)!=='bd_story') return ['error'=>'not_found'];
    $plan=bd_bulk_plan($ids,$uid,$action);
    foreach($plan['items'] as $i=>$it){
        $plan['items'][$i]['title']=get_the_title((int)$it['id']);
        $plan['items'][$i]['status']=get_post_status((int)$it['id']);
        $plan['items'][$i]['edition']=(string)get_post_meta((int)$it['id'],'bd_edition',true);
        $plan['items'][$i]['language']=(string)get_post_meta((int)$it['id'],'bd_language',true);
    }
    return $plan;
}

// --- Newsroom assignments: desk/language/section membership and story writer ---
/** Assign one user to a desk scope. Only a network_admin on that desk may assign. */
function bd_assign_membership(int $userId,string $edition,string $role,array $languages,array $sections,int $actor): array {
    global $wpdb;
    $u=get_userdata($userId); if(!$u) return ['error'=>'no_user'];
    if(!bd_can($actor,$edition,'manage_any')) return ['error'=>'denied'];
    $eds=get_option('bd_editions',Editions::seed());
    $ed=Editions::find($eds,$edition); if(!$ed) return ['error'=>'no_desk'];
    $roles=['writer','section_editor','chief_editor','network_admin'];
    if(!in_array($role,$roles,true)) return ['error'=>'bad_role'];
    $allowedLangs=array_keys((array)($ed['languages']??[])); $cleanLangs=[];
    foreach($languages as $l){ $l=sanitize_key((string)$l); if($l==='') continue; if(!in_array($l,$allowedLangs,true)) return ['error'=>'bad_language.'.$l]; if(!in_array($l,$cleanLangs,true)) $cleanLangs[]=$l; }
    $allowedSecs=array_keys((array)get_option('bd_sections',[])); $cleanSecs=[];
    foreach($sections as $sec){ $sec=sanitize_key((string)$sec); if($sec==='') continue; if(!in_array($sec,$allowedSecs,true)) return ['error'=>'bad_section.'.$sec]; if(!in_array($sec,$cleanSecs,true)) $cleanSecs[]=$sec; }
    $wpdb->replace("{$wpdb->prefix}bd_memberships",['user_id'=>$userId,'edition'=>$edition,'role'=>$role,'languages'=>wp_json_encode($cleanLangs),'sections'=>wp_json_encode($cleanSecs)]);
    bd_memberships_invalidate($userId);
    bd_audit($actor,"membership:$userId",'assign:'.$edition.':'.$role,'ok');
    return ['ok'=>true,'user_id'=>$userId,'edition'=>$edition,'role'=>$role,'languages'=>$cleanLangs,'sections'=>$cleanSecs];
}
/** Assign a writer to one story. The writer must have edit_own scope on the story desk. */
function bd_assign_story_writer(int $id,int $writerId,int $actor): array {
    if(get_post_type($id)!=='bd_story') return ['error'=>'not_found'];
    $edition=(string)get_post_meta($id,'bd_edition',true); $lang=(string)get_post_meta($id,'bd_language',true); $section=(string)get_post_meta($id,'bd_primary_section',true);
    if(!bd_can($actor,$edition,'review',$lang,$section)) return ['error'=>'denied'];
    if(!bd_can($writerId,$edition,'edit_own',$lang,$section)) return ['error'=>'not_eligible'];
    update_post_meta($id,'bd_assigned_writer',$writerId);
    bd_audit($actor,"story:$id",'assign_writer:'.$writerId,'ok');
    return ['ok'=>true,'story_id'=>$id,'writer_id'=>$writerId];
}
function bd_assigned_writer(int $id): int { return (int)get_post_meta($id,'bd_assigned_writer',true); }

// --- Workflow decisions: approve, return, schedule, publish, correct, retract ---
/** Return a queued story to the writer with a required note. */
function bd_return_story(int $id,int $uid,string $note): array {
    return bd_queue_decision($id,$uid,'request_changes',$note);
}
/** Schedule an approved story for later publication. Needs publish right and valid approval. */
function bd_schedule(int $id,int $uid,string $when): array {
    if(get_post_type($id)!=='bd_story') return ['error'=>'not_found'];
    $edition=(string)get_post_meta($id,'bd_edition',true); $lang=(string)get_post_meta($id,'bd_language',true); $section=(string)get_post_meta($id,'bd_primary_section',true);
    if(!bd_can($uid,$edition,'publish',$lang,$section)) return ['error'=>'denied'];
    $ts=strtotime($when); if($ts===false||$ts<time()-60) return ['error'=>'bad_when'];
    if(!bd_approval_valid($id)) return ['error'=>'not_approved'];
    $from=(string)get_post_status($id);
    if(!in_array($from,['approved','pending_review'],true)) return ['error'=>'bad_transition'];
    if($from==='approved'&&!Workflow::canTransition($from,'scheduled')) return ['error'=>'bad_transition'];
    $at=gmdate('Y-m-d H:i:s',$ts);
    update_post_meta($id,'bd_scheduled_at',$at);
    update_post_meta($id,'bd_scheduled_by',$uid);
    bd_workflow_bypass(true); wp_update_post(['ID'=>$id,'post_status'=>'scheduled']); bd_workflow_bypass(false);
    bd_audit($uid,"story:$id",'schedule:'.$at,'ok');
    return ['ok'=>true,'status'=>'scheduled','scheduled_at'=>$at];
}
/** Publish stories whose scheduled time has passed. Called by the real cron runner.
 * The actor who scheduled the story is kept; bd_publish() rechecks that actor's
 * publish right and the approval binding, then writes the audit row. */
function bd_publish_scheduled(int $limit=50): array {
    global $wpdb;
    $out=['due'=>0,'published'=>0,'failed'=>[]];
    $now=gmdate('Y-m-d H:i:s');
    // Direct query: 'scheduled' is not a registered WordPress status, so WP_Query does not filter on it reliably.
    $rows=$wpdb->get_results($wpdb->prepare("SELECT p.ID FROM {$wpdb->posts} p JOIN {$wpdb->postmeta} m ON m.post_id=p.ID AND m.meta_key='bd_scheduled_at' WHERE p.post_type='bd_story' AND p.post_status='scheduled' AND m.meta_value<>'' AND m.meta_value<=%s ORDER BY m.meta_value ASC, p.ID ASC LIMIT %d",$now,max(1,$limit)),ARRAY_A)?:[];
    foreach($rows as $row){
        $id=(int)$row['ID'];
        $out['due']++;
        $actor=(int)get_post_meta($id,'bd_scheduled_by',true);
        if($actor<1){ $a=get_post_meta($id,'bd_approval',true); $actor=is_array($a)?(int)($a['approved_by']??0):0; }
        if($actor<1){ $out['failed'][]=['id'=>$id,'error'=>'no_actor']; continue; }
        if(function_exists('bd_approval_valid')&&!bd_approval_valid($id)){ $out['failed'][]=['id'=>$id,'error'=>'not_approved']; continue; }
        $r=bd_publish($id,$actor);
        if(isset($r['error'])){ $out['failed'][]=['id'=>$id,'error'=>(string)$r['error']]; continue; }
        $out['published']++;
    }
    return $out;
}
/** Mark a published story corrected with a correction note. Needs publish right. */
function bd_correct(int $id,int $uid,string $note=''): array {
    if(get_post_type($id)!=='bd_story') return ['error'=>'not_found'];
    $edition=(string)get_post_meta($id,'bd_edition',true); $lang=(string)get_post_meta($id,'bd_language',true); $section=(string)get_post_meta($id,'bd_primary_section',true);
    if(!bd_can($uid,$edition,'publish',$lang,$section)) return ['error'=>'denied'];
    $from=(string)get_post_status($id);
    if($from!=='published'&&$from!=='publish') return ['error'=>'bad_transition'];
    if(!Workflow::canTransition(published_state($from),'corrected')) return ['error'=>'bad_transition'];
    update_post_meta($id,'bd_correction',['by'=>$uid,'at'=>time(),'note'=>sanitize_textarea_field(substr($note,0,500))]);
    bd_workflow_bypass(true); wp_update_post(['ID'=>$id,'post_status'=>'corrected']); bd_workflow_bypass(false);
    bd_audit($uid,"story:$id",'correct','ok');
    return ['ok'=>true,'status'=>'corrected','note'=>sanitize_textarea_field(substr($note,0,500))];
}
function published_state(string $status): string { return $status==='publish'?'published':$status; }
/** Retract a published story with a reason. Needs publish right. */
function bd_retract(int $id,int $uid,string $reason=''): array {
    if(get_post_type($id)!=='bd_story') return ['error'=>'not_found'];
    $edition=(string)get_post_meta($id,'bd_edition',true); $lang=(string)get_post_meta($id,'bd_language',true); $section=(string)get_post_meta($id,'bd_primary_section',true);
    if(!bd_can($uid,$edition,'publish',$lang,$section)) return ['error'=>'denied'];
    $from=published_state((string)get_post_status($id));
    if(!Workflow::canTransition($from,'retracted')) return ['error'=>'bad_transition'];
    update_post_meta($id,'bd_retraction',['by'=>$uid,'at'=>time(),'reason'=>sanitize_textarea_field(substr($reason,0,500))]);
    bd_workflow_bypass(true); wp_update_post(['ID'=>$id,'post_status'=>'retracted']); bd_workflow_bypass(false);
    bd_audit($uid,"story:$id",'retract','ok');
    return ['ok'=>true,'status'=>'retracted','reason'=>sanitize_textarea_field(substr($reason,0,500))];
}
/** Move one story to another section; the old route gets a redirect from core. Needs publish right. */
function bd_move_section(int $id,int $uid,string $section): array {
    if(get_post_type($id)!=='bd_story') return ['error'=>'not_found'];
    $sections=(array)get_option('bd_sections',[]); $section=sanitize_key($section);
    if(!isset($sections[$section])) return ['error'=>'bad_section'];
    $edition=(string)get_post_meta($id,'bd_edition',true); $lang=(string)get_post_meta($id,'bd_language',true); $old=(string)get_post_meta($id,'bd_primary_section',true);
    if(!bd_can($uid,$edition,'publish',$lang,$old)) return ['error'=>'denied'];
    if($old===$section) return ['error'=>'same_section'];
    update_post_meta($id,'bd_primary_section',$section);
    bd_audit($uid,"story:$id",'move_section:'.$section,'ok');
    return ['ok'=>true,'id'=>$id,'from'=>$old,'to'=>$section,'url'=>bd_story_url($id)];
}
/** Bulk move sections with the same per-story permission check as a single move. */
function bd_bulk_move_section(array $ids,int $uid,string $section): array {
    $sections=(array)get_option('bd_sections',[]); $section=sanitize_key($section);
    if(!isset($sections[$section])) return ['error'=>'bad_section'];
    $ids=array_values(array_unique(array_filter(array_map('intval',$ids),fn($i)=>$i>0)));
    if($ids && function_exists('bd_story_prime_rows')) bd_story_prime_rows($ids);
    $results=[];
    foreach($ids as $id){
        $id=(int)$id; $r=bd_move_section($id,$uid,$section);
        $results[]=['id'=>$id,'status'=>isset($r['error'])?'denied_or_failed':'ok','error'=>$r['error']??null,'from'=>$r['from']??null,'to'=>$r['to']??null];
    }
    bd_audit($uid,'stories:bulk','move_section:'.$section.':'.count($results),'ok');
    return ['ok'=>true,'section'=>$section,'results'=>$results];
}

// --- Front-page placements: the editor controls what appears on the front page ---
const BD_FRONT_SLOTS=['top','grid','rail','bottom'];
/** All placement rows for an edition and language, slot order first. Memoized per request. */
function bd_front_plan(string $edition,string $language): array {
    $memo=is_array($GLOBALS['bd_front_plan_memo']??null)?$GLOBALS['bd_front_plan_memo']:[];
    $key=$edition."\0".$language;
    if(isset($memo[$key])) return $memo[$key];
    global $wpdb;
    $rows=$wpdb->get_results($wpdb->prepare("SELECT * FROM {$wpdb->prefix}bd_placements WHERE edition=%s AND language=%s ORDER BY slot ASC", $edition,$language),ARRAY_A)?:[];
    $out=[];
    foreach($rows as $r){
        $ids=json_decode((string)($r['story_ids']??'[]'),true)?:[];
        $out[(string)$r['slot']]=['id'=>(int)$r['id'],'stories'=>array_values(array_map('intval',$ids)),'layout'=>(string)($r['layout_token']??'grid'),'scheduled_at'=>(string)($r['scheduled_at']??'')];
    }
    $memo[$key]=$out; $GLOBALS['bd_front_plan_memo']=$memo;
    return $out;
}
function bd_front_plan_invalidate(): void { unset($GLOBALS['bd_front_plan_memo']); delete_option('bd_front_pair_v1'); }
/** Save placement slots. Permission: manage_front on the edition. Unknown stories are refused. */
function bd_front_plan_save(int $uid,string $edition,string $language,array $slots): array {
    $eds=bd_editions_opt();
    $ed=Editions::find($eds,$edition);
    if(!$ed||!Editions::language($ed,$language)) return ['error'=>'no_desk'];
    if(!bd_can($uid,$edition,'manage_front',$language)) return ['error'=>'denied'];
    global $wpdb;
    $saved=0;
    foreach($slots as $slot=>$ids){
        if(!in_array($slot,BD_FRONT_SLOTS,true)) continue;
        $ids=array_values(array_unique(array_filter(array_map('intval',(array)$ids),fn($i)=>$i>0)));
        foreach($ids as $id) if(get_post_type($id)!=='bd_story') return ['error'=>'not_found'];
        $layout=$layout_token='grid';
        $row=$wpdb->get_row($wpdb->prepare("SELECT id FROM {$wpdb->prefix}bd_placements WHERE edition=%s AND language=%s AND slot=%s",$edition,$language,$slot),ARRAY_A);
        if($row){ $wpdb->update("{$wpdb->prefix}bd_placements",['story_ids'=>wp_json_encode($ids),'layout_token'=>$layout_token],['id'=>(int)$row['id']]); }
        else { $wpdb->insert("{$wpdb->prefix}bd_placements",['edition'=>$edition,'language'=>$language,'slot'=>$slot,'story_ids'=>wp_json_encode($ids),'layout_token'=>$layout_token]); }
        $saved++;
    }
    bd_front_plan_invalidate();
    bd_audit($uid,"front:$edition:$language",'save','ok');
    return ['ok'=>true,'saved'=>$saved];
}
/** Front page HTML for one edition and language: a slot with nothing in it renders nothing. */
function bd_frontpage_html(string $edition,string $language): string {
    $plan=bd_front_plan($edition,$language);
    if(!$plan) return '';
    $ids=[];
    foreach(BD_FRONT_SLOTS as $slot) if(isset($plan[$slot])) foreach($plan[$slot]['stories'] as $id) $ids[]=(int)$id;
    if($ids) _prime_post_caches(array_values(array_unique(array_filter($ids))),true,true);
    $html='<div class="bd-front">';
    foreach(BD_FRONT_SLOTS as $slot){
        if(!isset($plan[$slot])) continue;
        $block='<section class="bd-front-slot bd-front-'.esc_attr($slot).'">';
        foreach($plan[$slot]['stories'] as $id){
            $title=get_the_title($id); if($title==='') continue;
            $block.='<article class="bd-front-story"><h2><a href="'.esc_url(bd_story_url($id)).'">'.esc_html($title).'</a></h2>';
            $lead=(string)get_post_meta($id,'bd_lead',true);
            if($lead!=='') $block.='<p>'.esc_html($lead).'</p>';
            $block.='</article>';
        }
        $block.='</section>';
        $html.=$block;
        if(function_exists('bd_ad_slot_html')) $html.=bd_ad_slot_html('front_'.$slot,['edition'=>$edition,'language'=>$language]);
    }
    return $html.'</div>';
}
/** The desk pair the root front page serves: global preferred, else the first registered pair. */
function bd_front_pair(): array {
    $cached=get_option('bd_front_pair_v1',null);
    if(is_array($cached)&&isset($cached[0],$cached[1])) return [(string)$cached[0],(string)$cached[1]];
    $eds=bd_editions_opt();
    $pairs=[];
    $global=Editions::find($eds,'global');
    if($global&&!empty($global['languages'])) $pairs[]=['global',(string)array_key_first($global['languages'])];
    foreach($eds as $e){ if(!empty($e['languages'])) $pairs[]=[(string)$e['code'],(string)array_key_first($e['languages'])]; }
    $pairs=array_values(array_unique(array_map(fn($p)=>implode(':',$p),$pairs)));
    $pairs=array_map(fn($p)=>explode(':',$p),$pairs);
    global $wpdb;
    $have=[];
    foreach($wpdb->get_results("SELECT DISTINCT edition,language FROM {$wpdb->prefix}bd_placements",ARRAY_A)?:[] as $row) $have[(string)$row['edition'].':'.(string)$row['language']]=true;
    foreach($pairs as $p){ if(isset($have[$p[0].':'.$p[1]])){ update_option('bd_front_pair_v1',$p,true); return $p; } }
    $pair=$pairs[0]??['global','en'];
    update_option('bd_front_pair_v1',$pair,true);
    return $pair;
}
add_filter('template_include',function($template){
    if(!is_home()&&!is_front_page()) return $template;
    [$edition,$language]=bd_front_pair();
    $html=bd_frontpage_html($edition,$language);
    if($html==='') return $template;
    status_header(200);
    $f=get_template_directory().'/bd-frontpage.php';
    if(file_exists($f)){ return $f; }
    echo '<!DOCTYPE html><html lang="'.esc_attr($language).'"><head><meta charset="UTF-8"><title>'.esc_html(get_bloginfo('name')).'</title>';
    wp_head();
    echo '</head><body class="bd-front-page">'.$html;
    wp_footer();
    echo '</body></html>';
    exit;
},9);

// --- Import and migration: stories from a JSON list, idempotent by slug ---
/**
 * Import story rows: [{edition, language, title, slug?, content?, section?}].
 * Each row is validated, permission-checked (edit_own on that desk), and
 * skipped when a story with the same slug already exists for the desk.
 * Returns a report; never throws.
 */
function bd_import_stories(array $rows,int $uid): array {
    $report=['added'=>0,'skipped'=>0,'errors'=>[]];
    $eds=bd_editions_opt();
    foreach($rows as $i=>$row){
        $fail=function(string $code)use(&$report,$i){ $report['errors'][]=['row'=>$i+1,'error'=>$code]; };
        if(!is_array($row)){ $fail('bad_row'); continue; }
        $edition=(string)($row['edition']??''); $language=(string)($row['language']??'');
        $ed=Editions::find($eds,$edition);
        if(!$ed){ $fail('bad_edition'); continue; }
        if(!Editions::language($ed,$language)){ $fail('bad_language'); continue; }
        if(!bd_can($uid,$edition,'edit_own',$language)){ $fail('denied'); continue; }
        $title=trim((string)($row['title']??''));
        if($title===''){ $fail('title_required'); continue; }
        $slug=sanitize_title((string)($row['slug']??$title));
        if($slug===''){ $fail('bad_slug'); continue; }
        $existing=get_posts(['post_type'=>'bd_story','name'=>$slug,'post_status'=>'any','posts_per_page'=>1]);
        $found=false;
        foreach($existing as $p){
            if((string)get_post_meta($p->ID,'bd_edition',true)===$edition&&(string)get_post_meta($p->ID,'bd_language',true)===$language){ $found=true; break; }
        }
        if($found){ $report['skipped']++; continue; }
        $id=wp_insert_post(['post_type'=>'bd_story','post_title'=>$title,'post_name'=>$slug,'post_status'=>'draft','post_content'=>sanitize_textarea_field((string)($row['content']??'')), 'post_author'=>$uid],true);
        if(is_wp_error($id)){ $fail('create_failed'); continue; }
        update_post_meta($id,'bd_edition',$edition);
        update_post_meta($id,'bd_language',$language);
        update_post_meta($id,'bd_primary_section',sanitize_key((string)($row['section']??'economy')));
        update_post_meta($id,'bd_source','migration');
        $report['added']++;
    }
    bd_audit($uid,'import','stories','ok');
    return $report;
}

require_once __DIR__.'/includes/admin.php';
require_once __DIR__.'/includes/comments.php';
require_once __DIR__.'/includes/related.php';
require_once __DIR__.'/includes/quality.php';
require_once __DIR__.'/includes/headline-ab.php';
require_once __DIR__.'/includes/corrections-log.php';
require_once __DIR__.'/includes/versioning.php';
require_once __DIR__.'/includes/duplicate-detection.php';
require_once __DIR__.'/includes/calendar.php';
require_once __DIR__.'/includes/templates.php';
require_once __DIR__.'/includes/autotag.php';
require_once __DIR__.'/includes/plagiarism.php';
require_once __DIR__.'/includes/flags.php';
require_once __DIR__.'/includes/funnel.php';

// Dark-launch defaults for new editorial features.
add_action('init',function(){
    $flags=get_option('bd_feature_flags',[]);
    if(!is_array($flags)) $flags=[];
    $defaults=['templates'=>['percent'=>0,'enabled'=>false],'autotag'=>['percent'=>0,'enabled'=>false],
        'plagiarism'=>['percent'=>0,'enabled'=>false],'funnel'=>['percent'=>0,'enabled'=>false]];
    $changed=false;
    foreach($defaults as $k=>$v){ if(!isset($flags[$k])){ $flags[$k]=$v; $changed=true; } }
    if($changed) update_option('bd_feature_flags',$flags);
});
require_once __DIR__.'/includes/crowdfunding.php';
