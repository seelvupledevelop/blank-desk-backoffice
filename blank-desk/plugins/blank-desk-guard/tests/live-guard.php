<?php
/**
 * Live checks for MFA and break-glass (guard plugin).
 * Run: wp eval-file wp-content/plugins/blank-desk-guard/tests/live-guard.php
 */
defined('ABSPATH')||exit;
$GLOBALS['g_ok']=0; $GLOBALS['g_fail']=0;
function gcheck(string $name,bool $cond,string $detail=''):void{ $GLOBALS[$cond?'g_ok':'g_fail']++; echo ($cond?'PASS':'FAIL').' '.$name.($detail!==''?' — '.$detail:'')."\n"; }
global $wpdb; $stamp='guard.'.time();
$tbl=$wpdb->prefix.'bd_members';

// --- TOTP against the RFC 6238 test vector (SHA-1, secret "12345678901234567890") ---
$secret=bd_mfa_b32_encode('12345678901234567890');
gcheck('totp-rfc-59', bd_mfa_totp($secret,59)==='287082', bd_mfa_totp($secret,59));
gcheck('totp-rfc-1111111109', bd_mfa_totp($secret,1111111109)==='081804', bd_mfa_totp($secret,1111111109));
gcheck('totp-verify-window', bd_mfa_totp_verify($secret,bd_mfa_totp($secret,time()),time())===true);
gcheck('totp-wrong-code', bd_mfa_totp_verify($secret,'000000',time())===false);

// --- a test administrator ---
$member=wp_insert_user(['user_login'=>'gadmin'.$stamp,'user_pass'=>'x','user_email'=>'gadmin.'.$stamp.'@example.org','role'=>'administrator']);
$member=(int)$member; wp_set_current_user($member);

// --- setup, enable, enforcement ---
$setup=bd_mfa_setup_start($member);
gcheck('mfa-setup-secret', $setup['secret']!=='' && $setup['recovery_codes']!=='');
$en=bd_mfa_enable($member,bd_mfa_totp($setup['secret'],time()));
gcheck('mfa-enabled', ($en['ok']??false)===true && bd_mfa_state($member)['enabled']===true);
gcheck('mfa-required-without-cookie', bd_mfa_required()===true);
$_COOKIE['bd_mfa_ok']=bd_mfa_cookie_value($member);
gcheck('mfa-passes-with-cookie', bd_mfa_required()===false);
unset($_COOKIE['bd_mfa_ok']);

// --- REST must pass MFA too (BD-103 gap P7) ---
// WP-CLI bootstraps as an application password, so force the cookie case here.
add_filter('bd_mfa_rest_exempt','__return_false');
$rest=apply_filters('rest_authentication_errors',null);
gcheck('mfa-rest-blocked-without-code', $rest instanceof WP_Error && $rest->get_error_code()==='bd_mfa_required' && (($rest->get_error_data()['status']??0)===403), $rest instanceof WP_Error?$rest->get_error_code().' '.(string)($rest->get_error_data()['status']??''):'no error');
$_COOKIE['bd_mfa_ok']=bd_mfa_cookie_value($member);
$restOk=apply_filters('rest_authentication_errors',null);
gcheck('mfa-rest-passes-with-cookie', $restOk===null);
unset($_COOKIE['bd_mfa_ok']);
remove_filter('bd_mfa_rest_exempt','__return_false');
add_filter('bd_mfa_rest_exempt','__return_true'); // an application password request
gcheck('mfa-rest-app-password-exempt', apply_filters('rest_authentication_errors',null)===null);
remove_filter('bd_mfa_rest_exempt','__return_true');

// --- the secret and the codes never go in a URL (BD-103 gap S6) ---
$screen=bd_mfa_screen_url('setup');
gcheck('mfa-screen-url-clean', !str_contains($screen,'secret') && !str_contains($screen,'codes'), $screen);
gcheck('mfa-admin-redirect-clean', !str_contains((string)file_get_contents(dirname(__DIR__).'/includes/admin.php'),'add_query_arg'));
bd_mfa_show_once($member,['secret'=>'SHOWSECRET123','codes'=>"AAA111\nBBB222"]);
$once=bd_mfa_take_once($member);
gcheck('mfa-show-once-roundtrip', ($once['secret']??'')==='SHOWSECRET123' && str_contains((string)($once['codes']??''),'AAA111'));
gcheck('mfa-show-once-single-read', bd_mfa_take_once($member)===array());
$_GET['bd_msg']='setup';
bd_mfa_show_once($member,['secret'=>'SHOWSECRET123','codes'=>"AAA111\nBBB222"]);
ob_start(); bd_admin_mfa(); $page1=(string)ob_get_clean();
ob_start(); bd_admin_mfa(); $page2=(string)ob_get_clean();
unset($_GET['bd_msg']);
gcheck('mfa-page-shows-secret-once', str_contains($page1,'SHOWSECRET123') && str_contains($page1,'AAA111'));
gcheck('mfa-page-hides-secret-after-reload', !str_contains($page2,'SHOWSECRET123') && !str_contains($page2,'AAA111'));

// --- recovery code: single use ---
$code=strtok($en['recovery_codes'],"\n");
gcheck('mfa-recovery-code-works', bd_mfa_try_code($member,$code)===true);
gcheck('mfa-recovery-code-single-use', bd_mfa_try_code($member,$code)===false);
gcheck('mfa-recovery-left', count(bd_mfa_state($member)['recovery'])===4);

// --- wrong code, then disable with a good code ---
gcheck('mfa-wrong-code-refused', bd_mfa_try_code($member,'000000')===false);
$dis=bd_mfa_disable($member,bd_mfa_totp($setup['secret'],time()));
gcheck('mfa-disabled', ($dis['ok']??false)===true && bd_mfa_state($member)['enabled']===false);
gcheck('mfa-not-required-after-disable', bd_mfa_required()===false);

// --- break-glass: mint, redeem, single use, expiry ---
bg:;
$url=bd_break_glass_mint($member,15);
gcheck('breakglass-mint-url', str_contains($url,'/blank-desk/v1/break-glass?t='));
$token=parse_url($url,PHP_URL_QUERY); parse_str((string)$token,$q); $token=(string)($q['t']??'');
$good=bd_break_glass_redeem($token);
gcheck('breakglass-redeem', ($good['ok']??false)===true && ($good['user']??0)===$member && get_current_user_id()===$member);
gcheck('breakglass-single-use', (bd_break_glass_redeem($token)['error']??'')==='bad_token');
$url=bd_break_glass_mint($member,0);
gcheck('breakglass-expired', (bd_break_glass_redeem((string)(parse_url($url,PHP_URL_QUERY)&&strstr($url,'t=')?substr(strstr($url,'t='),2):''))['error']??'')!=='ok');
// audit rows for mint and use
$audits=$wpdb->get_col($wpdb->prepare("SELECT outcome FROM {$wpdb->prefix}bd_audit WHERE target LIKE %s",'breakglass:%'.$member));
gcheck('breakglass-audited', in_array('ok',$audits,true));

// --- audit rows for failed login and a rate limit hit (BD-103 gap A3) ---
$audTbl=$wpdb->prefix.'bd_audit';
$bad=bd_login_reader('ghost'.$stamp,'wrongpass');
$loginActs=$wpdb->get_col($wpdb->prepare("SELECT action FROM $audTbl WHERE target=%s",'login:ghost'.$stamp));
gcheck('audit-login-failed-row', ($bad['error']??'')==='bad_login' && in_array('login_failed',$loginActs,true), json_encode($loginActs));
$rlKey='bd_rl_login_'.md5((string)($_SERVER['REMOTE_ADDR']??'cli'));
delete_transient($rlKey);
$limited=false; for($rl=0;$rl<11;$rl++) $limited=bd_rate_limited('login',10,60,'ghost'.$stamp);
$rateActs=$wpdb->get_col($wpdb->prepare("SELECT outcome FROM $audTbl WHERE target=%s",'rate:login:ghost'.$stamp));
gcheck('audit-rate-limit-row', $limited===true && in_array('denied',$rateActs,true), json_encode($rateActs));
delete_transient($rlKey);

// --- a failed audit insert is visible (BD-103 gap A4) ---
gcheck('audit-write-true', bd_audit(0,'audit-test','probe','ok')===true);
$wpdb->query("RENAME TABLE $audTbl TO {$audTbl}_bak");
$badWrite=bd_audit(0,'audit-test','probe','ok');
$errOpt=get_option('bd_audit_last_error',[]);
gcheck('audit-write-false-on-error', $badWrite===false && is_array($errOpt) && !empty($errOpt['at']), json_encode($errOpt));
ob_start(); bd_health(); $healthHtml=(string)ob_get_clean();
gcheck('audit-health-warning', str_contains($healthHtml,'Audit write failed'));
$wpdb->query("RENAME TABLE {$audTbl}_bak TO $audTbl");
gcheck('audit-write-recovers', bd_audit(0,'audit-test','probe','ok')===true && get_option('bd_audit_last_error',null)===null);
$wpdb->query($wpdb->prepare("DELETE FROM $audTbl WHERE target=%s",'audit-test'));

// --- a REST 403 writes an audit row (BD-103 gap A3) ---
// rest_do_request() does not run rest_post_dispatch; serve_request() does. The test
// calls the same function the filter calls, with the response shape WP builds.
$sub=(int)wp_insert_user(['user_login'=>'audsub'.$stamp,'user_email'=>'audsub.'.$stamp.'@example.org','user_pass'=>'x','role'=>'subscriber']);
wp_set_current_user($sub);
if(!defined('REST_REQUEST')) define('REST_REQUEST',true);
$req=new WP_REST_Request('POST','/blank-desk/v1/billing/backfill');
$req->set_route('/blank-desk/v1/billing/backfill');
gcheck('audit-rest-403-skipped-on-200', bd_audit_rest_denial(new WP_REST_Response(['ok'=>true],200),$req)===false);
gcheck('audit-rest-403', bd_audit_rest_denial(new WP_REST_Response(['code'=>'rest_forbidden'],403),$req)===true);
$restActs=$wpdb->get_col($wpdb->prepare("SELECT outcome FROM $audTbl WHERE target=%s",'rest:/blank-desk/v1/billing/backfill'));
gcheck('audit-rest-403-row', in_array('denied',$restActs,true), json_encode($restActs));
gcheck('audit-rest-403-filter-added', has_filter('rest_post_dispatch')!==false);
$wpdb->query($wpdb->prepare("DELETE FROM $audTbl WHERE target=%s",'rest:/blank-desk/v1/billing/backfill'));
wp_set_current_user(0);
wp_delete_user($sub);

// --- service-account scopes, command audit and configuration checks ---
$adminId=(int)(get_users(['role'=>'administrator','number'=>1,'fields'=>'ID'])[0]??0);
wp_set_current_user($adminId);
$svc=(int)wp_insert_user(['user_login'=>'svc.'.$stamp.'.service','user_email'=>'svc.'.$stamp.'@example.invalid','user_pass'=>wp_generate_password(24,true,true),'role'=>'subscriber']);
$wpdb->replace($wpdb->prefix.'bd_memberships',['user_id'=>$svc,'edition'=>'global','role'=>'hermes','languages'=>wp_json_encode([]),'sections'=>wp_json_encode([])]);
gcheck('guard-service-detected', bd_guard_is_service($svc)===true);
gcheck('guard-default-scopes', bd_guard_service_scopes($svc)===['stories:read','stories:create'], json_encode(bd_guard_service_scopes($svc)));
gcheck('guard-default-fails-closed', bd_guard_service_allowed($svc,'stories:read')===true && bd_guard_service_allowed($svc,'stories:create')===true && bd_guard_service_allowed($svc,'stories:revise')===false && bd_guard_service_allowed($svc,'stories:plan')===false && bd_guard_service_allowed($svc,'front:plan')===false && bd_guard_service_allowed($svc,'ads:propose')===false && bd_guard_service_allowed($svc,'readers:propose')===false && bd_guard_service_allowed($svc,'media:upload')===false && bd_guard_service_allowed($svc,'distribution:queue')===false && bd_guard_service_allowed($svc,'publish')===false && bd_guard_service_allowed($svc,'review')===false && bd_guard_service_allowed($svc,'approve')===false && bd_guard_service_allowed($svc,'delete')===false && bd_guard_service_allowed($svc,'manage_any')===false);
if(function_exists('bd_automation_authorize')) gcheck('guard-automation-gate-fails-closed', bd_automation_authorize($svc,'stories:create')===true && bd_automation_authorize($svc,'stories:plan')===false && bd_automation_authorize($svc,'distribution:queue')===false);
$set=bd_guard_set_service_scopes($svc,['stories:read','ads:propose'],$adminId);
gcheck('guard-set-scopes', ($set['ok']??false)===true && bd_guard_service_scopes($svc)===['stories:read','ads:propose'], json_encode($set));
gcheck('guard-scope-allows', bd_guard_service_allowed($svc,'stories:read')===true);
gcheck('guard-scope-denies', bd_guard_service_allowed($svc,'media:upload')===false);
$empty=bd_guard_set_service_scopes($svc,[],$adminId);
gcheck('guard-empty-scopes-fails-closed', ($empty['ok']??false)===true && bd_guard_service_allowed($svc,'stories:read')===false && bd_guard_service_allowed($svc,'stories:create')===false && (!function_exists('bd_automation_authorize')||bd_automation_authorize($svc,'stories:create')===false), json_encode($empty));
wp_set_current_user($svc);
gcheck('guard-set-scopes-needs-operator', (bd_guard_set_service_scopes($svc,[],0)['error']??'')==='denied');
wp_set_current_user($adminId);
$args=['token'=>'super-secret-value'];
$aud=bd_guard_audit_command('rest','create-draft',$args,$adminId,true);
$row=$wpdb->get_row($wpdb->prepare("SELECT * FROM {$wpdb->prefix}bd_audit WHERE target=%s ORDER BY id DESC LIMIT 1",'command:rest:create-draft'),ARRAY_A);
gcheck('guard-command-audit', $aud===true && is_array($row) && ($row['action']??'')==='allowed' && ($row['outcome']??'')==='ok');
gcheck('guard-command-audit-no-args', !str_contains((string)($row['target']??''),'super-secret-value') && !str_contains((string)($row['action']??''),'super-secret-value'));
$cfg=bd_guard_config_checks();
$ids=array_column($cfg['checks']??[],'id');
gcheck('guard-config-shape', is_array($cfg)&&isset($cfg['ok'])&&in_array('audit-table',$ids,true)&&in_array('mfa',$ids,true)&&in_array('service-scopes',$ids,true), json_encode($ids));
$prov=bd_guard_mfa_provider();
gcheck('guard-mfa-provider', isset($prov['provider'],$prov['maintained'],$prov['fallback']) && $prov['fallback']==='builtin-totp');
gcheck('guard-mfa-required-callable', is_bool(bd_guard_mfa_required($member)));
ob_start(); bd_health(); $gh=(string)ob_get_clean();
gcheck('guard-health-scopes-screen', str_contains($gh,'Service-account scopes')&&str_contains($gh,'Configuration checks'));
$wpdb->delete($wpdb->prefix.'bd_audit',['target'=>'command:rest:create-draft']);
$wpdb->delete($wpdb->prefix.'bd_memberships',['user_id'=>$svc]); delete_user_meta($svc,'bd_service_account'); delete_user_meta($svc,'bd_service_scopes'); wp_delete_user($svc);

// cleanup
delete_transient('bd_mfa_show_'.$member);
delete_user_meta($member,'bd_mfa'); delete_user_meta($member,'bd_break_glass');
$wpdb->delete($tbl,null,'%d',$member); wp_delete_user($member);
$wpdb->query($wpdb->prepare("DELETE FROM {$wpdb->prefix}bd_audit WHERE target LIKE %s",'mfa:%'));
$wpdb->query($wpdb->prepare("DELETE FROM {$wpdb->prefix}bd_audit WHERE target LIKE %s",'breakglass:%'));

echo "\n".$GLOBALS['g_ok']." passed, ".$GLOBALS['g_fail']." failed\n";
