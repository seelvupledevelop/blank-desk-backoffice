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
define('BD_SCHEMA_TARGET',5);

/**
 * The plugins of the package, in activation order. This list is the one place the package is declared, so the
 * doctor, the version stamp and the tests all read the same number. Add a plugin here and everywhere agrees.
 */
function bd_plugin_dirs(): array {
    return ['blank-desk-core','blank-desk-editorial','blank-desk-automation','blank-desk-seo','blank-desk-readers','blank-desk-ads','blank-desk-distribution','blank-desk-media','blank-desk-guard','blank-desk-compat','blank-desk-activity','blank-desk-users','blank-desk-newsletter','blank-desk-mail','blank-desk-consent','blank-desk-statdesk','blank-desk-scheduler','blank-desk-presentations'];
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
 */
function bd_versions_stamp(): array {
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
    ];
}

/**
 * v2: readers written before subscription statuses existed get a safe default,
 * plan and customer values are trimmed and lowercased, and a customer id that
 * a reader already carries is added to the link map when the map lacks it.
 * It only fills gaps; existing values win.
 */
function bd_migrate_v2(): array {
    global $wpdb;
    $out=['readers'=>0,'status_filled'=>0,'plan_normalised'=>0,'customers_linked'=>0];
    $ids=$wpdb->get_col("SELECT DISTINCT user_id FROM {$wpdb->usermeta} WHERE meta_key IN ('bd_plan','bd_customer','bd_subscription_status') AND user_id>0");
    $map=get_option('bd_stripe_customers',[]);
    $map=is_array($map)?$map:[];
    $mapChanged=false;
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
            if(!isset($map[$customer])){ $map[$customer]=$uid; $mapChanged=true; $out['customers_linked']++; }
        }
        if($planChanged) $out['plan_normalised']++;
    }
    if($mapChanged) update_option('bd_stripe_customers',$map,false);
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
 * v5: add every local desk from the 36-city roster that the desk option lacks and fill country/city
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
    if($status['pending_count']===0&&!$force){ $out['versions']=bd_versions_stamp(); return $out; }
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
    $out['versions']=bd_versions_stamp();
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
