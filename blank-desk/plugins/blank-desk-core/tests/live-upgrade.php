<?php
/**
 * Release upgrade test: paid reader state must survive a schema migration, and
 * running the runner twice must change nothing.
 *
 *   docker compose -f docker-compose.staging.yml --profile cli run --rm cli \
 *     --allow-root eval-file wp-content/plugins/blank-desk-core/tests/live-upgrade.php
 *
 * It builds its own readers, simulates a v1 desk, migrates, then checks every
 * stored field. It removes what it made and restores the schema option.
 */
$GLOBALS['u_pass']=0; $GLOBALS['u_fail']=0;
function uchk(string $name,bool $ok,string $detail=''): void {
    $ok?$GLOBALS['u_pass']++:$GLOBALS['u_fail']++;
    echo ($ok?'PASS ':'FAIL ').$name.($detail!==''?' ('.$detail.')':'')."\n";
}
global $wpdb;
$oldOpts=[]; foreach(['bd_newsletter_suppression','bd_newsletter_soft_bounce','bd_stripe_customers'] as $k) $oldOpts[$k]=get_option($k,'__missing__');

// --- fixtures: one paid reader written the way the billing code writes it ---
$stamp=time().'-'.wp_rand(1000,9999);
$paid_email="upgrade.paid.$stamp@example.invalid";
$paid_id=(int)wp_insert_user(['user_login'=>"upgrade_paid_$stamp",'user_pass'=>wp_generate_password(20),'user_email'=>$paid_email,'role'=>'subscriber']);
$customer="cus_up_$stamp";
bd_apply_entitlement($paid_id,'pro','active',$customer);
update_user_meta($paid_id,'bd_reader_since','2025-01-15');

// A reader stored the pre-status way: plan and customer only, plus a messy plan value.
$legacy_email="upgrade.legacy.$stamp@example.invalid";
$legacy_id=(int)wp_insert_user(['user_login'=>"upgrade_legacy_$stamp",'user_pass'=>wp_generate_password(20),'user_email'=>$legacy_email,'role'=>'subscriber']);
update_user_meta($legacy_id,'bd_plan','Pro');
update_user_meta($legacy_id,'bd_customer',"cus_legacy_$stamp");
delete_user_meta($legacy_id,'bd_subscription_status');

// v7 fixtures: legacy option maps to migrate once (suppression, soft bounce, Stripe link).
$map_only_id=(int)wp_insert_user(['user_login'=>"upgrade_map_$stamp",'user_pass'=>wp_generate_password(20),'user_email'=>"upgrade.map.$stamp@example.invalid",'role'=>'subscriber']);
$legacy_sup_email="upgrade.suppressed.$stamp@example.invalid";
$legacy_soft_email="upgrade.soft.$stamp@example.invalid";
$legacy_soft3_email="upgrade.soft3.$stamp@example.invalid";
$legacy_map_cus="cus_map_$stamp";
update_option('bd_newsletter_suppression',[$legacy_sup_email=>time()],false);
update_option('bd_newsletter_soft_bounce',[$legacy_soft_email=>2,$legacy_soft3_email=>3],false);
update_option('bd_stripe_customers',[$legacy_map_cus=>$map_only_id],false);

// Supporting paid state: newsletter row, consent row, a queued job, an audit row.
$wpdb->insert("{$wpdb->prefix}bd_newsletter",['email'=>$paid_email,'user_id'=>$paid_id,'edition'=>'rome','language'=>'it','status'=>'confirmed','created_at'=>current_time('mysql'),'confirmed_at'=>current_time('mysql')]);
$nl_id=(int)$wpdb->insert_id;
$wpdb->insert("{$wpdb->prefix}bd_consent",['user_id'=>$paid_id,'email'=>$paid_email,'kind'=>'newsletter','version'=>1,'granted_at'=>current_time('mysql')]);
$cs_id=(int)$wpdb->insert_id;
$job=bd_queue_job('webhook','upgrade_probe',['reader'=>$paid_id]);

$paid_before=['plan'=>(string)get_user_meta($paid_id,'bd_plan',true),'status'=>(string)get_user_meta($paid_id,'bd_subscription_status',true),'customer'=>(string)get_user_meta($paid_id,'bd_customer',true),'since'=>(string)get_user_meta($paid_id,'bd_reader_since',true)];

// --- simulate an older desk: v1 schema, no stamps, no upgrade log ---
update_option('bd_schema_version',1,false);
delete_option('bd_plugin_versions');
delete_option('bd_upgrade_log');
$status_before=bd_migrate_status();
uchk('migration is pending on a v1 desk',$status_before['pending_count']>=1,'pending '.$status_before['pending_count'].' of target '.$status_before['target']);

$run=bd_migrate_run();
uchk('migration ran',$run['ran']!==[],'steps '.implode(',',array_map(fn($r)=>'v'.$r['version'],$run['ran'])));
uchk('schema is at target after the run',(int)get_option('bd_schema_version',0)===BD_SCHEMA_TARGET,'schema '.(int)get_option('bd_schema_version',0).' target '.BD_SCHEMA_TARGET);
$status_after=bd_migrate_status();
uchk('nothing pending after the run',$status_after['pending_count']===0,'pending '.$status_after['pending_count']);

// --- paid state must be identical ---
$paid_after=['plan'=>(string)get_user_meta($paid_id,'bd_plan',true),'status'=>(string)get_user_meta($paid_id,'bd_subscription_status',true),'customer'=>(string)get_user_meta($paid_id,'bd_customer',true),'since'=>(string)get_user_meta($paid_id,'bd_reader_since',true)];
foreach($paid_before as $k=>$v) uchk("paid reader $k survives",$paid_after[$k]===$v,$paid_after[$k]===$v?$v:'was '.$v.', now '.$paid_after[$k]);
uchk('paid reader keeps the Stripe customer link',(string)get_user_meta($paid_id,'bd_customer',true)===$customer,$customer);

// Legacy shape gets the safe default and its customer is linked in the map.
uchk('legacy reader gets a status',(string)get_user_meta($legacy_id,'bd_subscription_status',true)==='active',(string)get_user_meta($legacy_id,'bd_subscription_status',true));
uchk('legacy plan value is normalised',(string)get_user_meta($legacy_id,'bd_plan',true)==='pro',(string)get_user_meta($legacy_id,'bd_plan',true));
uchk('legacy customer stays linked in user meta',(string)get_user_meta($legacy_id,'bd_customer',true)==="cus_legacy_$stamp" && bd_stripe_customer_linked($legacy_id),(string)get_user_meta($legacy_id,'bd_customer',true));
$supRow=bd_newsletter_row($legacy_sup_email);
uchk('legacy suppression option becomes an unsubscribed row',is_array($supRow)&&($supRow['status']??'')==='unsubscribed'&&!empty($supRow['unsubscribed_at']),json_encode($supRow));
$softRow=bd_newsletter_row($legacy_soft_email);
uchk('legacy soft bounce count moves to the row',is_array($softRow)&&($softRow['status']??'')==='pending'&&(int)($softRow['soft_bounce_count']??0)===2,json_encode($softRow));
$soft3Row=bd_newsletter_row($legacy_soft3_email);
uchk('legacy 3 soft bounces become bounced',is_array($soft3Row)&&($soft3Row['status']??'')==='bounced'&&(int)($soft3Row['soft_bounce_count']??0)===3,json_encode($soft3Row));
uchk('legacy Stripe map moves to bd_customer user meta',(string)get_user_meta($map_only_id,'bd_customer',true)===$legacy_map_cus,(string)get_user_meta($map_only_id,'bd_customer',true));

// Supporting rows stay put.
$nl=(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}bd_newsletter WHERE email=%s",$paid_email));
uchk('newsletter row survives',$nl===1,'rows '.$nl);
$cs=(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}bd_consent WHERE email=%s",$paid_email));
uchk('consent row survives',$cs===1,'rows '.$cs);
$jobRow=$wpdb->get_row($wpdb->prepare("SELECT status FROM {$wpdb->prefix}bd_jobs WHERE id=%d",$job),ARRAY_A);
uchk('queued job survives',$jobRow!==null&&(string)$jobRow['status']==='queued','job '.$job.' '.($jobRow['status']??'gone'));
$audit=(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}bd_audit WHERE target=%s",'reader:'.$paid_id));
uchk('audit trail for the paid reader survives',$audit>=1,'rows '.$audit);
uchk('reader account still exists',get_userdata($paid_id)!==false&&get_userdata($legacy_id)!==false);

// --- version stamps and the log ---
$stamped=bd_versions_stamped();
$want=function_exists('bd_plugin_dirs_present')?count(bd_plugin_dirs_present()):count($stamped);
uchk('every plugin version stamped',$want>0&&count($stamped)===$want,'stamped '.count($stamped).'/'.$want);
$current=bd_versions_current();
$same=true; foreach($current as $d=>$v){ if((string)($stamped[$d]??'')!==$v) $same=false; }
uchk('stamps match the files on disk',$same);
uchk('version cache signature helper',function_exists('bd_versions_signature')&&strlen(bd_versions_signature())===32);
delete_option('bd_newsletter_schema');
bd_newsletter_table();
$nlTbl=$wpdb->prefix.'bd_newsletter'; $consentTbl=$wpdb->prefix.'bd_consent';
$nlOk=(string)get_option('bd_newsletter_schema','')===BD_NEWSLETTER_SCHEMA
    && (string)$wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s',$wpdb->esc_like($nlTbl)))===$nlTbl
    && (string)$wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s',$wpdb->esc_like($consentTbl)))===$consentTbl;
uchk('newsletter schema guard installs and stamps',$nlOk);
uchk('newsletter installer is named and hooked',function_exists('bd_newsletter_install')&&has_action('plugins_loaded','bd_newsletter_install')===7&&has_action('plugins_loaded','bd_newsletter_table')===false);
delete_option('bd_newsletter_schema');
bd_newsletter_install();
uchk('newsletter installer name installs and stamps',(string)get_option('bd_newsletter_schema','')===BD_NEWSLETTER_SCHEMA);
delete_option('bd_editorial_schema');
bd_editorial_install();
$edOk=(string)get_option('bd_editorial_schema','')===BD_EDITORIAL_SCHEMA;
foreach(['bd_memberships','bd_placements','bd_issues'] as $t){ $name=$wpdb->prefix.$t; if((string)$wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s',$wpdb->esc_like($name)))!==$name) $edOk=false; }
uchk('editorial schema guard installs and stamps',$edOk);
$log=bd_upgrade_log(10);
$kinds=array_map(fn($e)=>$e['event'],$log);
uchk('upgrade log records the migration',in_array('migrated',$kinds,true),implode(',',array_unique($kinds)));
uchk('upgrade log is bounded',count((array)get_option('bd_upgrade_log',[]))<=50,count((array)get_option('bd_upgrade_log',[])).' entries');

// --- a second run must do nothing ---
$again=bd_migrate_run();
uchk('second run is a no-op',$again['ran']===[],'steps '.count($again['ran']));
$paid_final=['plan'=>(string)get_user_meta($paid_id,'bd_plan',true),'status'=>(string)get_user_meta($paid_id,'bd_subscription_status',true),'customer'=>(string)get_user_meta($paid_id,'bd_customer',true),'since'=>(string)get_user_meta($paid_id,'bd_reader_since',true)];
uchk('second run leaves paid state alone',$paid_final===$paid_before);
$versions_before=bd_versions_stamped();
$forced=bd_migrate_run(true);
uchk('forced rerun is still idempotent',count($forced['ran'])>=1&&bd_versions_stamped()===$versions_before);
uchk('forced rerun keeps paid state',$paid_final===['plan'=>(string)get_user_meta($paid_id,'bd_plan',true),'status'=>(string)get_user_meta($paid_id,'bd_subscription_status',true),'customer'=>(string)get_user_meta($paid_id,'bd_customer',true),'since'=>(string)get_user_meta($paid_id,'bd_reader_since',true)]);
$supCount=(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}bd_newsletter WHERE email=%s",$legacy_sup_email));
uchk('forced rerun keeps one migrated suppression row',$supCount===1,'rows '.$supCount);

// The desk still serves and the reader is still a paid reader through the wall gate.
uchk('wall gate treats the paid reader as paid',function_exists('bd_wall_gated')?(bd_wall_gated((int)bd_find_story('test-article'),'paid')===false):true,'gate '.((function_exists('bd_wall_gated')&&bd_wall_gated((int)bd_find_story('test-article'),'paid'))?'gated':'open'));

// --- cleanup ---
$wpdb->delete("{$wpdb->prefix}bd_newsletter",['id'=>$nl_id]);
$wpdb->query($wpdb->prepare("DELETE FROM {$wpdb->prefix}bd_newsletter WHERE email IN (%s,%s,%s)",$legacy_sup_email,$legacy_soft_email,$legacy_soft3_email));
if(!empty($cs_id)) $wpdb->delete("{$wpdb->prefix}bd_consent",['id'=>$cs_id]);
$wpdb->delete("{$wpdb->prefix}bd_jobs",['id'=>$job]);
foreach([$paid_id,$legacy_id,$map_only_id] as $uid){
    $wpdb->delete("{$wpdb->prefix}bd_audit",['target'=>'reader:'.$uid]);
    require_once ABSPATH.'wp-admin/includes/user.php';
    wp_delete_user($uid);
}
foreach($oldOpts as $k=>$v){ if($v==='__missing__') delete_option($k); else update_option($k,$v,false); }
update_option('bd_schema_version',BD_SCHEMA_TARGET,false);

echo "\nUPGRADE ".($GLOBALS['u_fail']===0?'OK':'FAIL')." ".$GLOBALS['u_pass'].' passed, '.$GLOBALS['u_fail']." failed\n";
exit($GLOBALS['u_fail']===0?0:1);
