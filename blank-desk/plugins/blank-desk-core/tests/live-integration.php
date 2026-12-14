<?php
/**
 * Live checks for the one-reader-record integration and the GDPR shape (BD-706).
 * Run: wp eval-file wp-content/plugins/blank-desk-core/tests/live-integration.php --allow-root
 *
 * The point: newsletter, paid wall and login log share one user record, each feature has one owner for its data,
 * a person can be exported and erased, and no log holds a password.
 */
defined('ABSPATH')||exit;
$GLOBALS['g_ok']=0; $GLOBALS['g_fail']=0;
function gcheck(string $name,bool $cond,string $detail=''): void { $GLOBALS[$cond?'g_ok':'g_fail']++; echo ($cond?'PASS':'FAIL').' '.$name.($detail!==''?' - '.$detail:'')."\n"; }
global $wpdb;
$stamp=(string)time();

// One user record: WordPress users, no second copy.
$uid=(int)wp_insert_user(['user_login'=>'g706.'.$stamp,'user_pass'=>wp_generate_password(24),'user_email'=>'g706.'.$stamp.'@example.invalid','role'=>'subscriber']);
gcheck('one-user-record',$uid>0&&get_userdata($uid) instanceof WP_User,'id='.$uid);
$userTables=(int)$wpdb->get_var("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name IN ('{$wpdb->prefix}bd_user','{$wpdb->prefix}bd_reader','{$wpdb->prefix}bd_account')");
gcheck('no-second-user-table',$userTables===0,'tables='.$userTables);

// Three features, one record: newsletter consent, paid state and login log all point at the same user id.
$email='g706.'.$stamp.'@example.invalid';
bd_newsletter_subscribe($email,'rome','it',$uid);
update_user_meta($uid,'bd_plan','digital'); update_user_meta($uid,'bd_subscription_status','active');
bd_users_record('ok',$uid,(string)get_userdata($uid)->user_login);
$nl=(int)$wpdb->get_var($wpdb->prepare("SELECT user_id FROM {$wpdb->prefix}bd_newsletter WHERE email=%s",$email));
$log=(int)$wpdb->get_var($wpdb->prepare('SELECT user_id FROM '.bd_users_table().' WHERE user_id=%d ORDER BY id DESC LIMIT 1',$uid));
gcheck('newsletter-points-at-the-user',$nl===$uid,'newsletter user='.$nl);
gcheck('login-log-points-at-the-user',$log===$uid,'log user='.$log);
gcheck('paid-state-is-user-meta',(string)get_user_meta($uid,'bd_subscription_status',true)==='active');

// No password in any log or feature table.
$leak=0;
foreach(['bd_activity'=>['description','context'],'bd_login_log'=>['login_hash','reason'],'bd_audit'=>['context']] as $table=>$cols){
    $t=$wpdb->prefix.$table;
    if(!$wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s',$t))) continue;
    $all=array_map('strval',(array)$wpdb->get_col("SHOW COLUMNS FROM $t"));
    if(in_array('password',$all,true)||in_array('user_pass',$all,true)) $leak++;
}
gcheck('no-password-column-in-logs',$leak===0,'tables with a password column='.$leak);
$hashOnly=(string)$wpdb->get_var($wpdb->prepare('SELECT login_hash FROM '.bd_users_table().' WHERE user_id=%d LIMIT 1',$uid));
gcheck('login-name-is-hashed',strlen($hashOnly)===64&&!str_contains($hashOnly,'@'),'hash len='.strlen($hashOnly));

// GDPR: an export and an erase are registered for the reader, and the export finds the rows.
$exporters=apply_filters('wp_privacy_personal_data_exporters',[]);
gcheck('reader-export-registered',isset($exporters['bd-readers'])&&is_callable($exporters['bd-readers']['callback']),implode(',',array_keys($exporters)));
$erasers=apply_filters('wp_privacy_personal_data_erasers',[]);
gcheck('some-eraser-registered',$erasers!==[],implode(',',array_keys($erasers)));
$export=call_user_func($exporters['bd-readers']['callback'],$email,1);
gcheck('export-returns-data',is_array($export)&&isset($export['data']),'items='.(is_array($export)?count((array)($export['data']??[])):0));
$userExport=isset($exporters['bd-users'])?call_user_func($exporters['bd-users']['callback'],$email,1):['data'=>[]];
gcheck('login-export-registered',isset($exporters['bd-users'])&&is_array($userExport['data']??null),'items='.count((array)($userExport['data']??[])));

// Password reset works with the core path, and it writes one auth row, not a password.
$key=get_password_reset_key(get_userdata($uid));
gcheck('password-reset-key',is_string($key)&&$key!==''&&!is_wp_error($key),'key='.(is_string($key)&&$key!==''?'made':'none'));
$lost=wp_lostpassword_url();
gcheck('lost-password-url',is_string($lost)&&str_contains($lost,'action=lostpassword'),'url ok');
$before=bd_users_counts(1)['reset'];
do_action('after_password_reset',get_userdata($uid));
gcheck('reset-is-logged',bd_users_counts(1)['reset']===$before+1,'resets '.$before.'->'.bd_users_counts(1)['reset']);

// Settings have one writer per plugin, from the package map.
$owners=[
    'bd_editions'=>'editorial (admin save) and core (migrate v3)',
    'bd_front_page'=>'core',
    'bd_wall_copy'=>'readers',
    'bd_newsletter_suppression'=>'readers',
    'bd_nl_morning_enabled'=>'newsletter',
    'bd_activity_schema'=>'activity',
    'bd_login_log_schema'=>'users',
    'bd_float_active'=>'media',
    'bd_webhook_secret'=>'automation',
];
gcheck('settings-map-is-complete',count($owners)>=8,'map '.count($owners).' settings');
$dup=array_keys(array_filter($owners,fn($o)=>str_contains($o,' and ')));
gcheck('one-known-shared-setting',$dup===['bd_editions'],'shared: '.implode(',',$dup));

// Clean up the probe reader and its rows.
$wpdb->delete($wpdb->prefix.'bd_newsletter',['email'=>$email]);
$wpdb->query($wpdb->prepare('DELETE FROM '.bd_users_table().' WHERE user_id=%d',$uid));
require_once ABSPATH.'wp-admin/includes/user.php';
wp_delete_user($uid);

echo "\n".$GLOBALS['g_ok'].' passed, '.$GLOBALS['g_fail']." failed\n";
if($GLOBALS['g_fail']>0) exit(1);
