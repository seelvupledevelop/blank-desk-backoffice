<?php
/**
 * Live checks for daily Stripe reconciliation and manual backfill.
 * No network: a `bd_stripe_api_get` filter returns fixture events.
 * Run inside the stack:
 *   wp eval-file wp-content/plugins/blank-desk-readers/tests/live-recon.php
 */
global $wpdb;
$GLOBALS['r_ok']=0; $GLOBALS['r_fail']=0;
function rcheck(string $name,bool $pass,string $detail=''): void {
    if($pass){ $GLOBALS['r_ok']++; echo "PASS $name\n"; }
    else { $GLOBALS['r_fail']++; echo "FAIL $name $detail\n"; }
}
function rjson(string $name): array {
    $p=__DIR__.'/../../blank-desk-core/tests/fixtures/stripe/'.$name.'.json';
    return json_decode((string)file_get_contents($p),true) ?: [];
}
$savedStripe=[]; foreach(['bd_stripe_mode','bd_stripe_secret_key','bd_stripe_event_ids','bd_stripe_reconcile_cursor','bd_stripe_last_reconcile','bd_stripe_last_backfill','bd_stripe_customers'] as $k) $savedStripe[$k]=get_option($k,null);
$stamp=(string)time();
$customer='cus_recon_'.$stamp;
$uid=(int)wp_insert_user(['user_login'=>'recon.reader.'.$stamp,'user_email'=>"recon.$stamp@example.invalid",'user_pass'=>wp_generate_password(24,true,true),'role'=>'subscriber']);
update_user_meta($uid,'bd_customer',$customer);
rcheck('recon-user', $uid>0 && get_userdata($uid)!==false);

// Fixture events with fresh ids, newest first (like the Stripe API).
$kit=function(string $name,int $created,string $idSuffix) use ($customer){
    $e=rjson($name); $e['created']=$created; $e['id']=$e['id'].$idSuffix;
    if(isset($e['data']['object']['customer'])) $e['data']['object']['customer']=$customer;
    return $e;
};
$checkout=$kit('checkout.session.completed',1700000100,'_'.$stamp);
$older=$kit('subscription.updated.older',1700000200,'_'.$stamp);
$newer=$kit('subscription.updated.newer',1700000300,'_'.$stamp);
$deleted=$kit('subscription.deleted',1700000400,'_'.$stamp);
$orphan=$kit('subscription.updated.newer',1700000500,'_o_'.$stamp);
$orphanID='cus_no_user_'.$stamp;
$orphan2=$orphan; $orphan2['data']['object']['customer']=$orphanID;
$wire=[$orphan2,$deleted,$newer,$older,$checkout]; // newest first, like the API
$GLOBALS['fixture_events']=$wire;

// Fake API transport.
add_filter('bd_stripe_api_get',function($via,$path,$params){
    $all=$GLOBALS['fixture_events']??[];
    if(isset($params['customer'])) $all=array_values(array_filter($all,fn($e)=>($e['data']['object']['customer']??'')===$params['customer']));
    if(isset($params['created[gt]'])) $all=array_values(array_filter($all,fn($e)=>(int)($e['created']??0)>(int)$params['created[gt]']));
    return ['data'=>$all,'has_more'=>false];
},10,3);

// No key: not configured, nothing written.
delete_option('bd_stripe_secret_key');
update_option('bd_stripe_mode','test',false);
delete_option('bd_stripe_reconcile_cursor');
$r=bd_stripe_reconcile();
rcheck('recon-not-configured', ($r['status']??'')==='not_configured' && get_user_meta($uid,'bd_plan',true)==='', json_encode($r));

// Live key in test mode: refused.
update_option('bd_stripe_secret_key','sk_live_should_not_work',false);
$r=bd_stripe_reconcile();
rcheck('recon-live-key-refused', ($r['status']??'')==='misconfigured', json_encode($r));

// Test key: first run applies the four events oldest-first, ends expired (deleted last).
update_option('bd_stripe_secret_key','sk_test_recon',false);
$r=bd_stripe_reconcile();
rcheck('recon-first-run', ($r['status']??'')==='ok' && ($r['applied']??0)>=4, json_encode($r));
rcheck('recon-final-expired', get_user_meta($uid,'bd_subscription_status',true)==='expired', (string)get_user_meta($uid,'bd_subscription_status',true));
$cur=(int)get_option('bd_stripe_reconcile_cursor',0);
rcheck('recon-cursor', $cur===1700000500, 'cursor='.$cur);
$last=bd_stripe_reconcile_last();
rcheck('recon-last-run', ($last['status']??'')==='ok' && !empty($last['at']));

// Second run: the cursor hides the events.
$r=bd_stripe_reconcile();
rcheck('recon-second-run-empty', ($r['applied']??1)===0 && ($r['checked']??1)===0, json_encode($r));

// Duplicate: reset cursor; every event is seen, no state change.
update_option('bd_stripe_reconcile_cursor',0,false);
$r=bd_stripe_reconcile();
rcheck('recon-duplicate-noop', ($r['applied']??1)===0 && ($r['replay']??false)===false, json_encode($r));
rcheck('recon-duplicate-state-kept', get_user_meta($uid,'bd_subscription_status',true)==='expired');

// Unlinked event became a job row (orphan was newest in the wire list).
$jobs=(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}bd_jobs WHERE kind='stripe_event' AND target=%s",$orphanID));
rcheck('recon-unlinked-job', $jobs>=1, 'jobs='.$jobs);

// Backfill by customer, after removing the link, re-entitles the now-active fixture set.
$kit2=$kit('subscription.updated.newer',1700000600,'_b_'.$stamp);
$GLOBALS['fixture_events']=array_merge($GLOBALS['fixture_events'],[$kit2]);
$map=bd_stripe_customers(); unset($map[$customer]); update_option('bd_stripe_customers',$map,false);
delete_user_meta($uid,'bd_plan'); delete_user_meta($uid,'bd_subscription_status');
$back=bd_stripe_backfill($customer);
rcheck('recon-backfill', ($back['status']??'')==='ok' && ($back['applied']??0)>=1, json_encode($back));
rcheck('recon-backfill-entitlement', get_user_meta($uid,'bd_subscription_status',true)==='active' && get_user_meta($uid,'bd_plan',true)==='annual', json_encode([get_user_meta($uid,'bd_plan',true),get_user_meta($uid,'bd_subscription_status',true)]));
$bf=get_option('bd_stripe_last_backfill',[]);
rcheck('recon-backfill-recorded', isset($bf[$customer]), json_encode($bf));

// REST route: admin ok, bad customer 400, anonymous 401.
wp_set_current_user((int)get_user_by('login','deskadmin')->ID);
$req=new WP_REST_Request('POST','/blank-desk/v1/billing/backfill');
$req->set_body(wp_json_encode(['customer'=>$customer])); $req->set_header('Content-Type','application/json');
$out=bd_rest_stripe_backfill($req);
rcheck('recon-rest-ok', is_array($out) && ($out['status']??'')==='ok', json_encode($out));
$req=new WP_REST_Request('POST','/blank-desk/v1/billing/backfill');
$req->set_body(wp_json_encode(['customer'=>'bad'])); $req->set_header('Content-Type','application/json');
$out=bd_rest_stripe_backfill($req);
rcheck('recon-rest-400', $out instanceof WP_Error && (int)($out->get_error_data()['status']??0)===400);
wp_set_current_user(0);
$preq=new WP_REST_Request('POST','/blank-desk/v1/billing/backfill'); $preq->set_body(wp_json_encode(['customer'=>$customer])); $preq->set_header('Content-Type','application/json');
$resp=rest_do_request($preq);
rcheck('recon-rest-401-anon', $resp->get_status()===401 || $resp->get_status()===403, 'status='.$resp->get_status());

// Cron integration: due -> runs and writes last reconcile; again the same day -> skip.
update_option('bd_stripe_last_reconcile',['at'=>'2000-01-01 00:00:00','status'=>'ok'],false);
$out=bd_cron_run(5);
rcheck('recon-cron-runs', ($out['stripe_reconcile']??'')==='ok', json_encode($out));
$at1=(string)(bd_stripe_reconcile_last()['at']??'');
$out=bd_cron_run(5);
rcheck('recon-cron-once-a-day', ($out['stripe_reconcile']??'')==='not_due' && (string)(bd_stripe_reconcile_last()['at']??'')===$at1);

// Cleanup test config: restore any Stripe settings that existed before this suite.
remove_all_filters('bd_stripe_api_get');
foreach($savedStripe as $k=>$v){ if($v===null) delete_option($k); else update_option($k,$v,false); }
// Cleanup test rows: the unlinked job and the reader this suite made.
$wpdb->delete($wpdb->prefix.'bd_jobs',['kind'=>'stripe_event','target'=>$orphanID]);
if(!empty($uid)) wp_delete_user((int)$uid);
rcheck('recon-cleanup-gone', (int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}bd_jobs WHERE kind='stripe_event' AND target=%s",$orphanID))===0 && (empty($uid)||get_userdata((int)$uid)===false));
echo "\n".$GLOBALS['r_ok']." passed, ".$GLOBALS['r_fail']." failed\n";
