<?php
/**
 * Live tests for the reader module: registration, login, paid/free, cookie preferences,
 * newsletter double opt-in, retention and privacy.
 * Run: wp eval-file wp-content/plugins/blank-desk-readers/tests/live-readers.php
 */
global $wpdb;
$GLOBALS['r_fail']=0; $GLOBALS['r_ok']=0;
function rcheck(string $name,bool $cond,string $extra=''): void {
    if($cond){ $GLOBALS['r_ok']++; echo "PASS $name\n"; }
    else { $GLOBALS['r_fail']++; echo "FAIL $name $extra\n"; }
}
$stamp=(string)time();
$email="reader.$stamp@example.invalid";

// --- registration ---
$r=bd_register_reader(['email'=>$email,'password'=>'longenough1','display_name'=>'Test Reader','consent'=>'1','theme'=>'2','language'=>'it','newsletter'=>'1']);
rcheck('register-creates-user', ($r['user_id']??0)>0, json_encode($r));
$uid=(int)($r['user_id']??0);
$u=get_userdata($uid);
rcheck('register-role-subscriber', $u && in_array('subscriber',$u->roles,true));
rcheck('register-free-by-default', bd_reader_access($uid)['access']==='free');
rcheck('register-terms-consent-recorded', (int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}bd_consent WHERE email=%s AND kind='terms'",$email))===1);
rcheck('register-prefs-cookie',$u && (get_user_meta($uid,'bd_prefs',true)['theme']??'')==='2', wp_json_encode(get_user_meta($uid,'bd_prefs',true)));
rcheck('register-newsletter-pending', ($r['newsletter']['status']??'')==='pending', json_encode($r['newsletter']??null));
rcheck('register-duplicate-rejected', (bd_register_reader(['email'=>$email,'password'=>'longenough1','consent'=>'1'])['error']??'')==='exists');
rcheck('register-bad-email', (bd_register_reader(['email'=>'nope','password'=>'longenough1','consent'=>'1'])['error']??'')==='bad_email');
rcheck('register-weak-password', (bd_register_reader(['email'=>"x.$stamp@example.invalid",'password'=>'short','consent'=>'1'])['error']??'')==='weak_password');
rcheck('register-needs-consent', (bd_register_reader(['email'=>"y.$stamp@example.invalid",'password'=>'longenough1'])['error']??'')==='no_consent');
$anonReg=bd_register_reader(['email'=>"anon.$stamp@example.invalid",'password'=>'longenough1','consent'=>'1']);
$anonUser=(int)($anonReg['user_id']??0);
rcheck('register-display-name-not-email', $anonUser>0 && get_userdata($anonUser)->display_name!=="anon.$stamp@example.invalid", json_encode($anonReg));

// --- login ---
$ok=bd_login_reader($email,'longenough1');
rcheck('login-works', ($ok['user_id']??0)===$uid, json_encode($ok));
wp_set_current_user(0);
rcheck('login-wrong-password', (bd_login_reader($email,'wrongpassword')['error']??'')==='bad_login');
rcheck('login-sets-last-login', (string)get_user_meta($uid,'bd_last_login',true)!=='');

// --- paid and not paid ---
rcheck('free-is-not-paid', bd_is_paid($uid)===false);
bd_apply_entitlement($uid,'digital','active','cus_test');
rcheck('active-digital-is-paid', bd_is_paid($uid)===true);
rcheck('paid-label', str_contains(bd_plan_label($uid),'Digital'));
bd_apply_entitlement($uid,'digital','expired','cus_test');
rcheck('expired-is-not-paid', bd_is_paid($uid)===false && bd_reader_access($uid)['access']==='expired');
bd_apply_entitlement($uid,'annual','active','cus_test');
rcheck('annual-is-paid', bd_is_paid($uid)===true);

// --- cookie preferences ---
$p=bd_prefs_save(['theme'=>'3','language'=>'fr','edition'=>'brussels'],$uid);
rcheck('prefs-cookie-written', isset($_COOKIE['bd_prefs']) && str_contains(rawurldecode((string)$_COOKIE['bd_prefs']),'"theme":"3"'), (string)($_COOKIE['bd_prefs']??''));
rcheck('prefs-cookie-read-back', bd_prefs_get()['theme']==='3' && bd_prefs_get()['language']==='fr');
rcheck('prefs-user-meta-saved', (get_user_meta($uid,'bd_prefs',true)['edition']??'')==='brussels');
rcheck('prefs-invalid-theme-falls-back', bd_prefs_save(['theme'=>'9','language'=>'zzz'],$uid)['theme']==='1');

// --- newsletter double opt-in ---
$row=bd_newsletter_row($email);
rcheck('newsletter-row-pending', ($row['status']??'')==='pending');
$job=$wpdb->get_row("SELECT * FROM {$wpdb->prefix}bd_jobs WHERE kind='newsletter_confirm' ORDER BY id DESC LIMIT 1",ARRAY_A);
$payload=json_decode((string)($job['payload']??''),true)?:[];
$link=(string)($payload['link']??'');
parse_str((string)parse_url($link,PHP_URL_QUERY),$q);
rcheck('newsletter-confirm-link-queued', $link!=='' && isset($q['bd_token']), $link);
$bad=bd_newsletter_confirm($email,'deadbeef');
rcheck('newsletter-bad-token-rejected', ($bad['status']??'')==='bad_token');
$conf=bd_newsletter_confirm($email,(string)($q['bd_token']??''));
rcheck('newsletter-confirm-works', ($conf['status']??'')==='confirmed', json_encode($conf));
rcheck('newsletter-consent-recorded', (int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}bd_consent WHERE email=%s AND kind='newsletter' AND revoked_at IS NULL",$email))>=1);
rcheck('newsletter-already-confirmed', (bd_newsletter_subscribe($email)['status']??'')==='already');
$noTok=bd_newsletter_unsubscribe($email);
rcheck('newsletter-unsubscribe-needs-token', ($noTok['status']??'')==='bad_token' && bd_newsletter_status($email)==='confirmed', json_encode($noTok));
$un=bd_newsletter_unsubscribe($email,(string)($q['bd_token']??''));
rcheck('newsletter-unsubscribe-works', ($un['status']??'')==='unsubscribed', json_encode($un));
rcheck('unsubscribe-keeps-account', get_userdata($uid)!==false);
rcheck('unsubscribe-adds-suppression', isset((get_option('bd_newsletter_suppression',[])?:[])[$email]));
rcheck('resubscribe-after-unsubscribe-blocked', (bd_newsletter_subscribe($email)['status']??'')==='suppressed');

// --- retention ---
$old=$wpdb->query($wpdb->prepare("INSERT INTO {$wpdb->prefix}bd_audit (actor,target,action,outcome,request_id,created_at) VALUES (0,'retention-test','probe','ok','x',%s)",gmdate('Y-m-d H:i:s',time()-400*86400)));
$oldJob=$wpdb->query($wpdb->prepare("INSERT INTO {$wpdb->prefix}bd_jobs (kind,target,payload,status,external_id,created_at) VALUES ('old','x','{}','done','',%s)",gmdate('Y-m-d H:i:s',time()-400*86400)));
$wpdb->query($wpdb->prepare("INSERT INTO {$wpdb->prefix}bd_newsletter (email,user_id,edition,language,status,token_hash,consent_version,created_at) VALUES (%s,0,'','','pending','','v1',%s)",'stale.'.$stamp.'@example.invalid',gmdate('Y-m-d H:i:s',time()-400*86400)));
$before=(int)$wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}bd_audit WHERE target='retention-test'");
$run=bd_retention_run(['audit_days'=>180,'jobs_days'=>30,'newsletter_unconfirmed_days'=>7,'privacy_requests_days'=>30,'inactive_anonymize_days'=>0]);
$after=(int)$wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}bd_audit WHERE target='retention-test'");
rcheck('retention-audit-purged', $before===1 && $after===0, json_encode($run));
rcheck('retention-old-job-purged', (int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}bd_jobs WHERE kind='old' AND created_at < %s",gmdate('Y-m-d H:i:s',time()-399*86400)))===0);
rcheck('retention-stale-newsletter-purged', bd_newsletter_row('stale.'.$stamp.'@example.invalid')===null);
rcheck('retention-reports-counts', ($run['audit']??0)>=1 && ($run['jobs']??0)>=1 && ($run['newsletter']??0)>=1, json_encode($run));
rcheck('retention-last-run-stored', !empty(get_option('bd_retention_last_run')));
// inactive anonymisation touches free readers only
$old2=bd_register_reader(['email'=>"idle.$stamp@example.invalid",'password'=>'longenough1','consent'=>'1']);
$idle=(int)($old2['user_id']??0);
bd_newsletter_subscribe("idle.$stamp@example.invalid",'rome','it',$idle); // newsletter row with the plain address
update_user_meta($idle,'bd_last_login',gmdate('Y-m-d H:i:s',time()-400*86400));
$paidBefore=get_userdata($uid)->user_email;
$run2=bd_retention_run(['audit_days'=>0,'jobs_days'=>0,'newsletter_unconfirmed_days'=>0,'privacy_requests_days'=>0,'inactive_anonymize_days'=>30]);
rcheck('retention-anonymises-idle-free', ($run2['anonymized']??0)>=1 && str_contains((string)get_userdata($idle)->user_email,'deleted+'), json_encode($run2));
rcheck('retention-keeps-paying-reader', get_userdata($uid)->user_email===$paidBefore);
// an anonymised reader loses the plain address in the newsletter row and the consent record too
$plainC=(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}bd_newsletter WHERE email=%s","idle.$stamp@example.invalid"));
$plainP=(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}bd_consent WHERE email=%s","idle.$stamp@example.invalid"));
rcheck('retention-anonymise-clears-newsletter-email', $plainC===0);
rcheck('retention-anonymise-clears-consent-email', $plainP===0);

// --- privacy (kept working) ---
rcheck('privacy-email-only-retained', (bd_erase_reader($email)['items_removed']??true)===false);
$privacy=bd_privacy_request_issue($email);
rcheck('privacy-request-token-issued', ($privacy['ok']??false)===true && strlen((string)($privacy['token']??''))===64);
rcheck('privacy-wrong-token-refused', bd_privacy_request_verify($email,'wrong-token')===false);
rcheck('privacy-verified-erases', bd_privacy_request_verify($email,(string)($privacy['token']??''))===true && (bd_erase_reader($email)['items_removed']??false)===true);
// the privacy erase also renames the plain address in both tables
$erC=(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}bd_newsletter WHERE email=%s",$email));
$erP=(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}bd_consent WHERE email=%s",$email));
rcheck('privacy-erase-clears-newsletter-email', $erC===0);
rcheck('privacy-erase-clears-consent-email', $erP===0);

// --- Stripe state screen data (reader Stripe panel) ---
$su=bd_register_reader(['email'=>"stripe.$stamp@example.invalid",'password'=>'longenough1','consent'=>'1']);
$suid=(int)($su['user_id']??0);
update_user_meta($suid,'bd_plan','pro'); update_user_meta($suid,'bd_subscription_status','active');
update_user_meta($suid,'bd_customer','cus_test');
update_user_meta($suid,'bd_stripe_last_event',['id'=>'evt_test1','type'=>'invoice.paid','kind'=>'invoice','occurred_at'=>1700000000]);
$st=bd_stripe_reader_state($suid);
rcheck('stripe-reader-state', $st['plan']==='pro'&&$st['status']==='active'&&$st['customer']==='cus_test'&&($st['last_event']['id']??'')==='evt_test1');
bd_stripe_link_customer('cus_test',$suid);
rcheck('stripe-reader-state-linked', bd_stripe_reader_state($suid)['linked']===true);
update_option('bd_stripe_outcomes',[]);
bd_stripe_log_outcome(['id'=>'evt_test1','outcome'=>'applied','user_id'=>$suid,'plan'=>'pro','status'=>'active','type'=>'invoice.paid']);
bd_stripe_log_outcome(['id'=>'evt_test1','outcome'=>'replay','type'=>'invoice.paid']);
bd_stripe_log_outcome(['id'=>'evt_test2','outcome'=>'unlinked','customer'=>'cus_ghost','type'=>'invoice.paid']);
$outc=bd_stripe_outcomes(5);
rcheck('stripe-outcomes-log', ($outc[0]['outcome']??'')==='unlinked' && ($outc[1]['outcome']??'')==='replay' && ($outc[2]['outcome']??'')==='applied');
for($i=0;$i<205;$i++) bd_stripe_log_outcome(['id'=>'evt_cap_'.$i,'outcome'=>'applied']);
$cap=bd_stripe_outcomes(300);
rcheck('stripe-outcomes-capped', count($cap)===200 && ($cap[0]['id']??'')==='evt_cap_204' && ($cap[199]['id']??'')==='evt_cap_5');
update_option('bd_stripe_outcomes',[]);
bd_stripe_log_outcome(['id'=>'evt_test1','outcome'=>'applied','user_id'=>$suid,'plan'=>'pro','status'=>'active','type'=>'invoice.paid']);
bd_stripe_log_outcome(['id'=>'evt_test1','outcome'=>'replay','type'=>'invoice.paid']);
$admin=get_user_by('login','deskadmin'); wp_set_current_user((int)$admin->ID);
$_GET['uid']=$suid; ob_start(); bd_admin_readers(); $shot=(string)ob_get_clean();
rcheck('stripe-screen-state', str_contains($shot,'Stripe: reader state')&&str_contains($shot,'cus_test')&&str_contains($shot,'evt_test1'));
rcheck('stripe-screen-outcomes', str_contains($shot,'Recent Stripe events')&&str_contains($shot,"data-bd-stripe-outcome=\"replay\"")&&str_contains($shot,"data-bd-stripe-outcome=\"applied\""));
$_GET=array();
update_option('bd_stripe_outcomes',[]);
delete_option('bd_stripe_customers');

// --- failed reader mail is visible in the admin ---
// Mail leaves the queue via the transport adapter: queue it, drain, then it fails.
function bd_test_mail_down($pre,$atts){ return new WP_Error('forced','SMTP down (test)'); }
add_filter('pre_wp_mail','bd_test_mail_down',10,2);
$sendOk=bd_send_password_reset('deskadmin@example.invalid');
rcheck('reset-queues', $sendOk===true);
$jobId=(int)$wpdb->get_var($wpdb->prepare("SELECT id FROM {$wpdb->prefix}bd_jobs WHERE kind='password_reset' AND target='deskadmin@example.invalid' AND status='queued' ORDER BY id DESC LIMIT 1"));
bd_cron_run();
remove_filter('pre_wp_mail','bd_test_mail_down',10);
rcheck('reset-job-queued', $jobId>0);
$failJob=$wpdb->get_row($wpdb->prepare("SELECT status,last_error FROM {$wpdb->prefix}bd_jobs WHERE id=%d",$jobId),ARRAY_A);
rcheck('failed-send-recorded', $failJob!==null && ($failJob['status']??'')==='failed' && str_contains((string)($failJob['last_error']??''),'SMTP down'), json_encode($failJob));
// A successful send must not leave the one-time reset link in the job row.
$okQueue=bd_send_password_reset('deskadmin@example.invalid');
$okJob=(int)$wpdb->get_var($wpdb->prepare("SELECT id FROM {$wpdb->prefix}bd_jobs WHERE kind='password_reset' AND target='deskadmin@example.invalid' AND status='queued' ORDER BY id DESC LIMIT 1"));
bd_cron_run();
$okRow=$wpdb->get_row($wpdb->prepare("SELECT status,payload FROM {$wpdb->prefix}bd_jobs WHERE id=%d",$okJob),ARRAY_A)?:[];
$okPayload=json_decode((string)($okRow['payload']??''),true)?:[];
rcheck('reset-link-not-persisted', $okQueue===true && ($okRow['status']??'')==='sent' && !str_contains((string)($okRow['payload']??''),'action=rp') && !str_contains((string)($okRow['payload']??''),'key='), json_encode($okRow));
rcheck('reset-payload-redacted', ($okPayload['redacted']??false)===true);
wp_set_current_user((int)get_user_by('login','deskadmin')->ID);
ob_start(); bd_admin_readers(); $shot=(string)ob_get_clean();
rcheck('failed-mail-screen', str_contains($shot,'Failed mail')&&str_contains($shot,'deskadmin@example.invalid')&&str_contains($shot,'SMTP down'));
rcheck('mail-failed-message', (bd_account_messages()['mail_failed']??'')!=='');

// --- SMTP configuration states and the safe test send ---
rcheck('mail-test-gate', bd_mail_test_allowed()===true);
$t=bd_mail_test_send();
rcheck('mail-test-sends-to-catcher', ($t['ok']??false)===true);

echo "\n".$GLOBALS['r_ok']." passed, ".$GLOBALS['r_fail']." failed\n";
if($GLOBALS['r_fail']>0) exit(1);
