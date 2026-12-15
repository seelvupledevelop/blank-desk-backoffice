<?php
/**
 * Live checks for blank-desk-users (BD-702).
 * Run: wp eval-file wp-content/plugins/blank-desk-users/tests/live-user-log.php --allow-root
 */
defined('ABSPATH')||exit;
$GLOBALS['u_ok']=0; $GLOBALS['u_fail']=0;
function ucheck(string $name,bool $cond,string $detail=''): void { $GLOBALS[$cond?'u_ok':'u_fail']++; echo ($cond?'PASS':'FAIL').' '.$name.($detail!==''?' - '.$detail:'')."\n"; }
global $wpdb;
$t=bd_users_table();
$stamp=(string)time();

ucheck('table-exists',(bool)$wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s',$t)),$t);
$cols=array_map('strval',(array)$wpdb->get_col("SHOW COLUMNS FROM $t"));
ucheck('columns',!array_diff(['user_id','login_hash','result','reason','ip','created_at'],$cols),implode(',',$cols));
ucheck('no-password-column',!in_array('password',array_map('strtolower',$cols),true)&&!in_array('user_pass',$cols,true),implode(',',$cols));

$admin=(int)$wpdb->get_var("SELECT ID FROM {$wpdb->users} WHERE user_login='admin' LIMIT 1");
$user=get_user_by('id',$admin>0?$admin:1);
ucheck('admin-user-found',$user instanceof WP_User,'id='.($user?$user->ID:0));

// A real login hook writes one ok row.
$before=bd_users_counts(1)['ok'];
do_action('wp_login','probe.login.'.$stamp,$user);
$after=bd_users_counts(1)['ok'];
ucheck('login-hook-writes-ok',$after===$before+1,'ok '.$before.'->'.$after);

// A real failed login writes one fail row, and a hash, not the name.
do_action('wp_login_failed','nobody.'.$stamp.'@example.invalid');
$fails=bd_users_fail_count('nobody.'.$stamp.'@example.invalid',1);
ucheck('failed-login-counted',$fails===1,'fails='.$fails);
$failRow=$wpdb->get_row($wpdb->prepare("SELECT * FROM $t WHERE result='fail' AND login_hash=%s ORDER BY id DESC LIMIT 1",hash('sha256','nobody.'.$stamp.'@example.invalid')),ARRAY_A)?:[];
ucheck('fail-row-has-hash',($failRow['login_hash']??'')===hash('sha256','nobody.'.$stamp.'@example.invalid'),'hash len='.strlen((string)($failRow['login_hash']??'')));
ucheck('no-plain-text-address',!str_contains(wp_json_encode($failRow),'nobody.'),'row='.wp_json_encode(array_keys($failRow)));

// A password reset writes one reset row.
$resets=bd_users_counts(1)['reset'];
do_action('after_password_reset',$user);
ucheck('reset-hook-writes-reset',bd_users_counts(1)['reset']===$resets+1,'resets '.$resets.'->'.bd_users_counts(1)['reset']);

// An unknown result is refused, not stored under a guessed name.
$bad=bd_users_record('maybe',1,'x');
ucheck('bad-result-refused',$bad===0,'id='.$bad);

$recent=bd_users_recent(5);
ucheck('recent-newest-first',count($recent)>0&&(int)$recent[0]['id']>=(int)$recent[count($recent)-1]['id'],'rows='.count($recent));

// The screen escapes and needs the capability.
wp_set_current_user(1);
ob_start(); bd_users_admin(); $html=(string)ob_get_clean();
ucheck('screen-renders',str_contains($html,'Logins and password resets')&&str_contains($html,'Last 7 days'),'len='.strlen($html));
wp_set_current_user(0);
$anon=rest_do_request(new WP_REST_Request('GET','/blank-desk/v1/logins'));
ucheck('rest-refused-anonymous',in_array($anon->get_status(),[401,403],true),'status='.$anon->get_status());
wp_set_current_user(1);
$okR=rest_do_request(new WP_REST_Request('GET','/blank-desk/v1/logins'));
ucheck('rest-allowed-admin',$okR->get_status()===200&&is_array($okR->get_data()['counts']??null),'status='.$okR->get_status());

// Retention: an old row goes, a new row stays.
$old=bd_users_record('ok',1,'old.'.$stamp);
$wpdb->update($t,['created_at'=>gmdate('Y-m-d H:i:s',time()-400*86400)],['id'=>$old]);
bd_users_purge(180);
ucheck('purge-removes-old',(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $t WHERE id=%d",$old))===0);
ucheck('purge-keeps-new',(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $t WHERE id=%d",(int)($recent[0]['id']??0)))===1);


// --- new auth events ---
$tmp=(int)wp_insert_user(['user_login'=>'newauth.'.$stamp,'user_pass'=>wp_generate_password(16),'user_email'=>'newauth.'.$stamp.'@example.invalid','display_name'=>'New Auth','role'=>'subscriber']);
$reg=(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $t WHERE result='registered' AND user_id=%d",$tmp));
ucheck('registration-logged',$reg===1,'rows='.$reg);
do_action('bd_email_verified',$tmp);
$ver=(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $t WHERE result='verified' AND user_id=%d",$tmp));
ucheck('verification-logged',$ver===1,'rows='.$ver);
do_action('bd_mfa_verified',$tmp); do_action('bd_mfa_failed',$tmp);
$mfaOk=(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $t WHERE result='mfa_ok' AND user_id=%d",$tmp));
$mfaFail=(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $t WHERE result='mfa_fail' AND user_id=%d",$tmp));
ucheck('mfa-logged',$mfaOk===1&&$mfaFail===1,'ok='.$mfaOk.' fail='.$mfaFail);
do_action('password_changed',$tmp);
$pc=(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $t WHERE result='password_changed' AND user_id=%d",$tmp));
ucheck('password-change-logged',$pc===1,'rows='.$pc);
do_action('destroy_user_sessions',$tmp);
$sr=(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $t WHERE result='session_revoked' AND user_id=%d",$tmp));
ucheck('session-revoke-logged',$sr===1,'rows='.$sr);
$bad2=bd_users_record('registered',0,'');
ucheck('new-result-accepted',$bad2>0,'id='.$bad2);
$expU=bd_users_export('newauth.'.$stamp.'@example.invalid');
ucheck('export-own-rows',count($expU['data']??[])>=4,'rows='.count($expU['data']??[]));
$erU=bd_users_erase('newauth.'.$stamp.'@example.invalid');
$leftU=(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $t WHERE user_id=%d",$tmp));
ucheck('erase-anonymises',$leftU===0&&!empty($erU['items_removed']),'left='.$leftU);
require_once ABSPATH.'wp-admin/includes/user.php'; wp_delete_user($tmp);

// Clean up the probe rows this suite made.
$wpdb->query($wpdb->prepare('DELETE FROM '.$t.' WHERE login_hash IN (%s,%s) OR user_id=%d AND result IN (%s,%s) AND created_at >= %s',
    hash('sha256','probe.login.'.$stamp),hash('sha256','nobody.'.$stamp.'@example.invalid'),
    (int)($user?$user->ID:1),'ok','reset',gmdate('Y-m-d H:i:s',time()-300)));

echo "\n".$GLOBALS['u_ok'].' passed, '.$GLOBALS['u_fail']." failed\n";
if($GLOBALS['u_fail']>0) exit(1);
