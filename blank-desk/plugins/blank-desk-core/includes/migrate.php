<?php
/**
 * Release upgrade path: per-plugin version stamps and a migration runner for
 * options and schema.
 *
 * Two things are recorded so an upgrade can be proven, not guessed:
 *   option bd_plugin_versions  dir => version as last seen on this site
 *   option bd_upgrade_log      bounded list of version and migration events
 * and one number drives the schema work:
 *   option bd_schema_version   the schema the data is at now
 *
 * Rules:
 *   - Steps are ordered and idempotent. Each one runs once, when its version is
 *     higher than the stored schema version.
 *   - A step never deletes paid reader state. It may only fill a missing value
 *     or normalise a stored one.
 *   - Running the runner again on an up-to-date site does nothing.
 */
declare(strict_types=1);
defined('ABSPATH')||exit;

/** Schema this release expects. Bump this and add one step per new version. */
define('BD_SCHEMA_TARGET',10);

/**
 * The plugins of the package, in activation order. This list is the one place the package is declared, so the
 * doctor, the version stamp and the tests all read the same number. Add a plugin here and everywhere agrees.
 */
function bd_plugin_dirs(): array {
    return ['blank-desk-core','blank-desk-editorial','blank-desk-automation','blank-desk-seo','blank-desk-readers','blank-desk-ads','blank-desk-distribution','blank-desk-media','blank-desk-guard','blank-desk-compat','blank-desk-activity','blank-desk-users','blank-desk-newsletter','blank-desk-mail','blank-desk-consent','blank-desk-statdesk','blank-desk-scheduler','blank-desk-presentations','blank-desk-grid','blank-desk-backup','blank-desk-market','blank-desk-wire','blank-desk-series','blank-desk-blocks','blank-desk-newsdesk','blank-desk-mcp','blank-desk-antispam','blank-desk-ad-tracker-notice','blank-desk-story-importance','blank-desk-ai-desk','blank-desk-breaking-popup'];
}

/** The plugin folders that really exist on disk, in package order. */
function bd_plugin_dirs_present(): array {
    $out=[]; foreach(bd_plugin_dirs() as $d){ if(is_dir(WP_PLUGIN_DIR.'/'.$d)) $out[]=$d; }
    return $out;
}

/** Plugin folders on disk that the package does not declare. Empty is the healthy answer. */
function bd_plugin_dirs_untracked(): array {
    $onDisk=[]; foreach((array)glob(WP_PLUGIN_DIR.'/blank-desk-*',GLOB_ONLYDIR) as $d) $onDisk[]=basename($d);
    return array_values(array_diff($onDisk,bd_plugin_dirs()));
}

/** Read the Version header of one plugin from disk. '' when the file is gone. */
function bd_plugin_version(string $dir): string {
    $file=WP_PLUGIN_DIR.'/'.$dir.'/'.$dir.'.php';
    if(!is_readable($file)) return '';
    if(!function_exists('get_file_data')) require_once ABSPATH.'wp-admin/includes/plugin.php';
    $data=get_file_data($file,['Version'=>'Version']);
    return (string)($data['Version']??'');
}

/** Version now on disk, per plugin. */
function bd_versions_current(): array {
    $out=[];
    foreach(bd_plugin_dirs() as $dir){ $v=bd_plugin_version($dir); if($v!=='') $out[$dir]=$v; }
    return $out;
}

/** Cheap signature for the version cache: stat each plugin main file, never read it. */
function bd_versions_signature(): string {
    $parts=[];
    foreach(bd_plugin_dirs() as $dir){
        $file=WP_PLUGIN_DIR.'/'.$dir.'/'.$dir.'.php';
        $st=@stat($file);
        $parts[$dir]=$st?((int)$st['mtime'].':'.(int)$st['size']):'';
    }
    return md5((string)serialize($parts));
}

/** Version last seen on this site, per plugin. */
function bd_versions_stamped(): array {
    $s=get_option('bd_plugin_versions',[]);
    return is_array($s)?$s:[];
}

/** Append one bounded event. Never fails a request. */
function bd_upgrade_note(string $event,array $data=[]): void {
    $log=(array)get_option('bd_upgrade_log',[]);
    $log[]=['at'=>time(),'event'=>$event,'schema'=>(int)get_option('bd_schema_version',0),'data'=>$data];
    update_option('bd_upgrade_log',array_slice($log,-50),false);
}

/** Newest first, for admin screens and the doctor. */
function bd_upgrade_log(int $limit=20): array {
    $log=(array)get_option('bd_upgrade_log',[]);
    return array_reverse(array_slice($log,-max(1,$limit)));
}

/**
 * Compare the versions on disk with the stamped ones, store the new set, and
 * log every change. Returns dir => ['from'=>x,'to'=>y] for what changed.
 * Normal requests use a 10-minute transient keyed by a cheap stat signature;
 * admin, cron, WP-CLI and upgrade paths always scan the plugin headers.
 */
function bd_versions_stamp(bool $force=false): array {
    $cacheKey='bd_versions_scan';
    $always=$force||is_admin()||(defined('DOING_CRON')&&DOING_CRON)||(defined('WP_CLI')&&WP_CLI);
    $signature='';
    if(!$always){
        $cached=get_transient($cacheKey);
        if(is_array($cached)&&isset($cached['current'],$cached['signature'])&&is_array($cached['current'])&&$cached['current']!==[]){
            $signature=bd_versions_signature();
            if((string)$cached['signature']===$signature) return [];
        }
    }
    $current=bd_versions_current();
    if($current===[]) return [];
    $stamped=bd_versions_stamped();
    $changed=[];
    foreach($current as $dir=>$version){
        $prev=(string)($stamped[$dir]??'');
        if($prev!==$version) $changed[$dir]=['from'=>$prev,'to'=>$version];
    }
    if($stamped!==$current) update_option('bd_plugin_versions',$current,false);
    // The suite version rides with the plugin stamps, so one read shows what this desk runs.
    if(defined('BD_SUITE_VERSION')&&(string)get_option('bd_suite_version','')!==BD_SUITE_VERSION){
        update_option('bd_suite_version',BD_SUITE_VERSION,false);
        bd_upgrade_note('suite_version',['to'=>BD_SUITE_VERSION]);
    }
    if($changed!==[]) bd_upgrade_note('plugin_version_changed',['changed'=>$changed]);
    if(!$always){
        if($signature==='') $signature=bd_versions_signature();
        set_transient($cacheKey,['signature'=>$signature,'current'=>$current],10*MINUTE_IN_SECONDS);
    }
    return $changed;
}

/**
 * Ordered migration steps: version => label + callable.
 * Add a step for each new BD_SCHEMA_TARGET.
 */
function bd_migrate_steps(): array {
    return [
        2=>['label'=>'fill legacy reader fields and link known Stripe customers','run'=>'bd_migrate_v2'],
        3=>['label'=>'add the Italy desk and any desk missing from the seed','run'=>'bd_migrate_v3'],
        4=>['label'=>'mark YouTube upload jobs refused while the client is not built','run'=>'bd_migrate_v4'],
        5=>['label'=>'add the 36-city local desk roster, country/city fields and directory data','run'=>'bd_migrate_v5'],
        6=>['label'=>'add webhook endpoints and outbox tables for signed outbound events','run'=>'bd_migrate_v6'],
        7=>['label'=>'move newsletter suppression/soft bounce and Stripe customer maps from options to table rows and user meta','run'=>'bd_migrate_v7'],
        8=>['label'=>'add the story importance table and per-story cache fields','run'=>'bd_migrate_v8'],
        9=>['label'=>'add AI Desk roles, skills, jobs and audit tables','run'=>'bd_migrate_v9'],
        10=>['label'=>'add the breaking popup queue table and per-desk rules option','run'=>'bd_migrate_v10'],
    ];
}

/**
 * v2: readers written before subscription statuses existed get a safe default,
 * plan and customer values are trimmed and lowercased, and a customer id that
 * a reader already carries stays in bd_customer user meta (no option map write).
 * It only fills gaps; existing values win.
 */
function bd_migrate_v2(): array {
    global $wpdb;
    $out=['readers'=>0,'status_filled'=>0,'plan_normalised'=>0,'customers_linked'=>0];
    $ids=$wpdb->get_col("SELECT DISTINCT user_id FROM {$wpdb->usermeta} WHERE meta_key IN ('bd_plan','bd_customer','bd_subscription_status') AND user_id>0");
    foreach((array)$ids as $uid){
        $uid=(int)$uid; if($uid<=0) continue;
        $out['readers']++;
        $plan=(string)get_user_meta($uid,'bd_plan',true);
        $status=(string)get_user_meta($uid,'bd_subscription_status',true);
        $customer=trim((string)get_user_meta($uid,'bd_customer',true));
        $planChanged=false;
        if($plan!==''){
            $clean=sanitize_key($plan);
            if($clean!==$plan){ update_user_meta($uid,'bd_plan',$clean); $planChanged=true; }
        }
        if($status===''){ update_user_meta($uid,'bd_subscription_status','active'); $out['status_filled']++; }
        if($customer!==''){
            if((string)get_user_meta($uid,'bd_customer',true)!==$customer) update_user_meta($uid,'bd_customer',$customer);
            $out['customers_linked']++;
        }
        if($planChanged) $out['plan_normalised']++;
    }
    // Late options: fill only when unset, so a real value always wins.
    if((string)get_option('bd_home_url','')==='') update_option('bd_home_url',home_url('/'),false);
    if(!get_option('bd_seeded_v1')) update_option('bd_seeded_v1',1,false);
    return $out;
}

/**
 * v3 (BD-606): add a desk from Editions::seed() when the desk option lacks it. It only adds: a desk that is
 * already stored keeps every value the operator set. The Italy desk gets its primary language recorded.
 */
function bd_migrate_v3(): array {
    $have=get_option('bd_editions',[]); $have=is_array($have)?$have:[];
    $codes=[]; foreach($have as $e) $codes[(string)($e['code']??'')]=true;
    $added=[];
    foreach(\EclecticEdition\BlankDesk\Editions::seed() as $e){
        $code=(string)($e['code']??'');
        if($code===''||isset($codes[$code])) continue;
        $have[]=$e; $added[]=$code;
    }
    $primary=false;
    foreach($have as $i=>$e){ if(($e['code']??'')==='italy'&&empty($e['primary_language'])){ $have[$i]['primary_language']='it'; $primary=true; } }
    if($added!==[]||$primary) update_option('bd_editions',array_values($have),false);
    return ['added'=>$added,'primary_set'=>$primary,'desks'=>count($have)];
}

/**
 * v4: a youtube_upload job that failed only because the upload client is not built becomes `refused`.
 * That is not a real failure: nothing is broken and nothing retries. Only rows with the no-client errors
 * move; a job that failed for another reason stays failed.
 */
function bd_migrate_v4(): array {
    global $wpdb;
    $rows=$wpdb->get_results(
        "SELECT id,last_error FROM {$wpdb->prefix}bd_jobs
         WHERE kind='youtube_upload' AND status='failed'",ARRAY_A)?:[];
    $moved=0;
    foreach($rows as $r){
        $err=trim((string)($r['last_error']??''));
        if(!in_array($err,['','not_configured','not_implemented','client_not_built','YouTube client is not built'],true)) continue;
        $wpdb->update("{$wpdb->prefix}bd_jobs",['status'=>'refused','last_error'=>'YouTube client is not built'],['id'=>(int)$r['id']]);
        $moved++;
    }
    return ['refused'=>$moved];
}

/**
 * v5: add every local desk from the official 38-city roster that the desk option lacks and fill country/city
 * on desks that predate those fields. Existing desk values and languages are kept.
 */
function bd_migrate_v5(): array {
    $seed=\EclecticEdition\BlankDesk\Editions::seed();
    $byCode=[]; foreach($seed as $e) $byCode[(string)$e['code']]=$e;
    $have=get_option('bd_editions',[]); $have=is_array($have)?$have:[];
    $codes=[]; foreach($have as $e) $codes[(string)($e['code']??'')]=true;
    $added=[]; $enriched=[];
    foreach($seed as $e){
        $code=(string)$e['code'];
        if(!isset($codes[$code])){ $have[]=$e; $added[]=$code; $codes[$code]=true; }
    }
    foreach($have as $i=>$e){
        $code=(string)($e['code']??''); if(!isset($byCode[$code])) continue;
        $changed=false;
        if(empty($e['country']) && !empty($byCode[$code]['country'])){ $have[$i]['country']=$byCode[$code]['country']; $changed=true; }
        if(empty($e['city']) && !empty($byCode[$code]['city'])){ $have[$i]['city']=$byCode[$code]['city']; $changed=true; }
        if($changed) $enriched[]=$code;
    }
    if($added!==[] || $enriched!==[]) update_option('bd_editions',array_values($have),false);
    if(function_exists('bd_desk_seed_admin_memberships')) bd_desk_seed_admin_memberships();
    return ['added'=>$added,'enriched'=>array_values(array_unique($enriched)),'desks'=>count($have),'roster'=>\EclecticEdition\BlankDesk\Editions::local_count()];
}

/**
 * v6: create the webhook endpoints and outbox tables owned by blank-desk-automation.
 * The installer is idempotent (dbDelta), so a second run changes nothing.
 */
function bd_migrate_v6(): array {
    $installed=false;
    if(function_exists('bd_events_install')){ bd_events_install(); $installed=true; }
    return ['tables'=>['bd_webhook_endpoints','bd_webhook_outbox'],'installer'=>$installed?'automation':'not loaded'];
}

/**
 * v7 (P3-13): copy legacy option maps into indexed storage once.
 * - bd_newsletter_suppression -> bd_newsletter rows with status unsubscribed;
 * - bd_newsletter_soft_bounce -> bd_newsletter.soft_bounce_count (bounced at 3);
 * - bd_stripe_customers -> bd_customer user meta when the reader has none.
 * Old options stay read-only for one release; runtime code no longer writes them.
 */
function bd_migrate_v7(): array {
    global $wpdb;
    $tbl=$wpdb->prefix.'bd_newsletter';
    if(function_exists('bd_newsletter_table')) bd_newsletter_table();
    $out=['suppression'=>0,'soft_bounce'=>0,'stripe_links'=>0,'rows_created'=>0];
    $now=current_time('mysql');
    $sup=get_option('bd_newsletter_suppression',[]);
    if(is_array($sup)) foreach($sup as $email=>$at){
        $email=strtolower(trim((string)$email)); if($email===''||!is_email($email)) continue;
        $at=(int)$at; $when=$at>0?gmdate('Y-m-d H:i:s',$at):$now;
        $row=$wpdb->get_row($wpdb->prepare("SELECT id,status FROM $tbl WHERE email=%s",$email),ARRAY_A);
        if($row){
            if(!in_array((string)$row['status'],['unsubscribed','bounced'],true)){
                $wpdb->update($tbl,['status'=>'unsubscribed','unsubscribed_at'=>$when],['id'=>(int)$row['id']]);
                $out['suppression']++;
            }
        } else {
            $wpdb->insert($tbl,['email'=>$email,'user_id'=>0,'edition'=>'','language'=>'','status'=>'unsubscribed','token_hash'=>'','consent_version'=>'v1','created_at'=>$now,'confirmed_at'=>null,'unsubscribed_at'=>$when,'soft_bounce_count'=>0]);
            $out['suppression']++; $out['rows_created']++;
        }
    }
    $soft=get_option('bd_newsletter_soft_bounce',[]);
    if(is_array($soft)) foreach($soft as $email=>$count){
        $email=strtolower(trim((string)$email)); $count=(int)$count; if($email===''||!is_email($email)||$count<1) continue;
        $row=$wpdb->get_row($wpdb->prepare("SELECT id,status,soft_bounce_count FROM $tbl WHERE email=%s",$email),ARRAY_A);
        if($row){
            $data=[];
            if($count>(int)$row['soft_bounce_count']) $data['soft_bounce_count']=$count;
            if($count>=3&&!in_array((string)$row['status'],['unsubscribed','bounced'],true)){ $data['status']='bounced'; $data['unsubscribed_at']=$now; }
            if($data!==[]){ $wpdb->update($tbl,$data,['id'=>(int)$row['id']]); $out['soft_bounce']++; }
        } else {
            $hard=$count>=3;
            $wpdb->insert($tbl,['email'=>$email,'user_id'=>0,'edition'=>'','language'=>'','status'=>$hard?'bounced':'pending','token_hash'=>'','consent_version'=>'v1','created_at'=>$now,'confirmed_at'=>null,'unsubscribed_at'=>$hard?$now:null,'soft_bounce_count'=>$count]);
            $out['soft_bounce']++; $out['rows_created']++;
        }
    }
    $map=get_option('bd_stripe_customers',[]);
    if(is_array($map)) foreach($map as $customer=>$uid){
        $customer=trim((string)$customer); $uid=(int)$uid;
        if($customer===''||$uid<1||!get_userdata($uid)) continue;
        $meta=trim((string)get_user_meta($uid,'bd_customer',true));
        if($meta===''){ update_user_meta($uid,'bd_customer',$customer); $out['stripe_links']++; }
        elseif($meta===$customer){ $out['stripe_links']++; }
    }
    return $out;
}

/**
 * v8: create the story importance table owned by blank-desk-story-importance.
 * The installer is idempotent (dbDelta), so a second run changes nothing.
 */
function bd_migrate_v8(): array {
    $installed=false;
    if(function_exists('bd_importance_install')){ bd_importance_install(); $installed=true; }
    return ['tables'=>['bd_story_importance'],'installer'=>$installed?'story-importance':'not loaded'];
}

/**
 * v9: create AI Desk tables owned by blank-desk-ai-desk.
 * The installer is idempotent (dbDelta), so a second run changes nothing.
 */
function bd_migrate_v9(): array {
    $installed=false;
    if(function_exists('bd_ai_install')){ bd_ai_install(); $installed=true; }
    return ['tables'=>['bd_ai_roles','bd_ai_skills','bd_ai_jobs','bd_ai_audit'],'installer'=>$installed?'ai-desk':'not loaded'];
}

/**
 * v10: create the breaking popup queue table owned by blank-desk-breaking-popup.
 * The installer is idempotent (dbDelta), so a second run changes nothing.
 */
function bd_migrate_v10(): array {
    $installed=false;
    if(function_exists('bd_popup_install')){ bd_popup_install(); $installed=true; }
    return ['tables'=>['bd_popup_queue'],'installer'=>$installed?'breaking-popup':'not loaded'];
}

/** What is stored, what this release wants, and what is still to do. */
function bd_migrate_status(): array {
    $stored=(int)get_option('bd_schema_version',0);
    $current=$stored===0?1:$stored;   // 0 means a desk seeded before the option existed: it is v1
    $pending=[];
    foreach(bd_migrate_steps() as $version=>$step){
        if($version>$current) $pending[]=['version'=>(int)$version,'label'=>(string)$step['label']];
    }
    return ['stored'=>$stored,'current'=>$current,'target'=>BD_SCHEMA_TARGET,'pending'=>$pending,'pending_count'=>count($pending)];
}

/**
 * Run every pending step in order, then stamp the plugin versions.
 * Safe to call on every request or cron tick: it returns at once when the
 * schema is already at target.
 */
function bd_migrate_run(bool $force=false): array {
    $status=bd_migrate_status();
    $out=['from'=>$status['current'],'to'=>$status['current'],'ran'=>[],'skipped'=>true,'at'=>time()];
    if($status['stored']===0) update_option('bd_schema_version',1,false);
    if($status['pending_count']===0&&!$force){ $out['versions']=bd_versions_stamp(true); return $out; }
    $out['skipped']=false;
    foreach(bd_migrate_steps() as $version=>$step){
        $current=(int)get_option('bd_schema_version',1);
        if(!$force&&$version<=$current) continue;
        $result=(array)call_user_func($step['run']);
        // A forced rerun re-applies an old step; never move the stored version back.
        update_option('bd_schema_version',max((int)$version,(int)get_option('bd_schema_version',0)),false);
        $out['ran'][]=['version'=>(int)$version,'label'=>(string)$step['label'],'result'=>$result];
        bd_upgrade_note('migrated',['version'=>(int)$version,'label'=>(string)$step['label'],'result'=>$result]);
    }
    $out['to']=(int)get_option('bd_schema_version',0);
    $out['versions']=bd_versions_stamp(true);
    return $out;
}

/**
 * Runs on every load: stamp versions, and run a pending migration once at
 * shutdown. The check is one option read, so it costs almost nothing.
 */
add_action('plugins_loaded',function(): void {
    if(!function_exists('bd_migrate_status')||!function_exists('bd_migrate_run')) return;
    bd_versions_stamp();
    if(bd_migrate_status()['pending_count']>0){
        add_action('shutdown',function(): void { bd_migrate_run(); },1);
    }
},5);
