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
// --- signup email verification ---
$anonEmail="anon.$stamp@example.invalid";
rcheck('signup-unverified', $anonUser>0 && bd_email_verified($anonUser)===false && bd_reader_public($anonUser)===false);
$vlink=(string)($anonReg['verification']['link']??'');
parse_str((string)parse_url($vlink,PHP_URL_QUERY),$vq);
rcheck('signup-verification-link-issued', $vlink!=='' && strlen((string)($vq['bd_token']??''))===64, $vlink);
rcheck('signup-verification-wrong-token', (bd_email_verify($anonEmail,'deadbeef')['status']??'')==='bad_token');
update_user_meta($anonUser,'bd_email_verify_expires',time()-10);
rcheck('signup-verification-expired', (bd_email_verify($anonEmail,(string)($vq['bd_token']??''))['status']??'')==='expired');
$resent=bd_email_verification_send($anonUser);
parse_str((string)parse_url((string)($resent['link']??''),PHP_URL_QUERY),$rq);
rcheck('signup-verification-resend', ($resent['status']??'')==='sent' && strlen((string)($rq['bd_token']??''))===64, json_encode($resent));
rcheck('signup-verification-verifies', (bd_email_verify($anonEmail,(string)($rq['bd_token']??''))['status']??'')==='verified' && bd_email_verified($anonUser)===true && bd_reader_public($anonUser)===true);
rcheck('signup-verification-reused', (bd_email_verify($anonEmail,(string)($rq['bd_token']??''))['status']??'')==='already');
// A reader created before this feature has no flag, so remains verified.
$legacyId=(int)wp_insert_user(['user_login'=>'legacy.'.$stamp,'user_pass'=>wp_generate_password(20),'user_email'=>'legacy.'.$stamp.'@example.invalid','role'=>'subscriber']);
rcheck('legacy-reader-stays-verified', $legacyId>0 && bd_email_verified($legacyId)===true && bd_reader_public($legacyId)===true);
// The queued verification link is redacted after a successful send.
bd_cron_run();
$vjob=(int)($resent['job_id']??0);
$vrow=$wpdb->get_row($wpdb->prepare("SELECT status,payload FROM {$wpdb->prefix}bd_jobs WHERE id=%d",$vjob),ARRAY_A)?:[];
rcheck('verification-link-not-persisted', ($vrow['status']??'')==='sent' && !str_contains((string)($vrow['payload']??''),'bd_token'), json_encode($vrow));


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
// --- manual grant, extend and revoke (admin only) ---
$admins=get_users(['role'=>'administrator','number'=>1]);
$adminId=(int)($admins[0]->ID??0);
wp_set_current_user($adminId);
$accessOf=function(int $id) use($adminId): array { wp_set_current_user(0); $a=bd_reader_access($id); wp_set_current_user($adminId); return $a; };
update_user_meta($uid,'bd_email_verified',1);
$auditTarget='reader:'.$uid;
$auditCount=fn()=> (int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}bd_audit WHERE target=%s",$auditTarget));
$beforeAudit=$auditCount();
$grant=bd_manual_entitlement_change($uid,'grant','digital',30,'annual invoice paid');
rcheck('manual-grant-ok', ($grant['ok']??false)===true && ($grant['plan']??'')==='digital' && ($accessOf($uid)['access']??'')==='paid', json_encode($grant));
rcheck('manual-grant-until', (string)get_user_meta($uid,'bd_access_until',true)!=='' && strtotime((string)get_user_meta($uid,'bd_access_until',true))>time());
rcheck('manual-grant-one-audit', $auditCount()===$beforeAudit+1);
$grantAction=(string)$wpdb->get_var($wpdb->prepare("SELECT action FROM {$wpdb->prefix}bd_audit WHERE target=%s ORDER BY id DESC LIMIT 1",$auditTarget));
rcheck('manual-grant-reason-audit', str_contains($grantAction,'manual_grant') && str_contains($grantAction,'annualinvoicepaid') && !str_contains($grantAction,'token'), $grantAction);
$oldUntil=(string)get_user_meta($uid,'bd_access_until',true);
$extend=bd_manual_entitlement_change($uid,'extend','digital',10,'support extension');
rcheck('manual-extend-ok', ($extend['ok']??false)===true && strtotime((string)get_user_meta($uid,'bd_access_until',true))>strtotime($oldUntil), json_encode($extend));
rcheck('manual-extend-one-audit', $auditCount()===$beforeAudit+2);
update_user_meta($uid,'bd_access_until',gmdate('Y-m-d H:i:s',time()-60));
$expired=bd_manual_entitlements_expire();
rcheck('manual-expiry', $expired>=1 && ($accessOf($uid)['access']??'')==='expired', (string)$expired);
rcheck('manual-expiry-one-audit', $auditCount()===$beforeAudit+3);
$revoke=bd_manual_entitlement_change($uid,'revoke','digital',0,'chargeback');
rcheck('manual-revoke-ok', ($revoke['ok']??false)===true && ($accessOf($uid)['access']??'')==='free' && (string)get_user_meta($uid,'bd_access_until',true)==='', json_encode($revoke));
rcheck('manual-revoke-one-audit', $auditCount()===$beforeAudit+4);
rcheck('manual-reason-required', (bd_manual_entitlement_change($uid,'grant','digital',30,'')['error']??'')==='reason_required' && $auditCount()===$beforeAudit+4);
wp_set_current_user($uid);
rcheck('manual-subscriber-denied', (bd_manual_entitlement_change($uid,'grant','digital',30,'self grant')['error']??'')==='denied' && $auditCount()===$beforeAudit+4);
wp_set_current_user($adminId);
update_user_meta($uid,'bd_email_verified',1);


// --- cookie preferences ---
$p=bd_prefs_save(['theme'=>'3','language'=>'fr','edition'=>'brussels'],$uid);
rcheck('prefs-cookie-written', isset($_COOKIE['bd_prefs']) && str_contains(rawurldecode((string)$_COOKIE['bd_prefs']),'"theme":"3"'), (string)($_COOKIE['bd_prefs']??''));
rcheck('prefs-cookie-read-back', bd_prefs_get()['theme']==='3' && bd_prefs_get()['language']==='fr');
rcheck('prefs-user-meta-saved', (get_user_meta($uid,'bd_prefs',true)['edition']??'')==='brussels');
rcheck('prefs-invalid-theme-falls-back', bd_prefs_save(['theme'=>'9','language'=>'zzz'],$uid)['theme']==='1');

// --- newsletter double opt-in ---
$row=bd_newsletter_row($email);
rcheck('newsletter-row-pending', ($row['status']??'')==='pending');
// Take the link from the registration result, not from bd_jobs: the cron worker may
// have sent the mail and redacted the job before this test reads it.
$link=(string)($r['newsletter']['link']??'');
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
rcheck('unsubscribe-adds-suppression', bd_newsletter_row($email)['status']==='unsubscribed' && bd_newsletter_is_suppressed($email) && !isset((get_option('bd_newsletter_suppression',[])?:[])[$email]));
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


// --- self-service privacy page and one-time token ---
$privEmail="priv.$stamp@example.invalid";
$priv=bd_register_reader(['email'=>$privEmail,'password'=>'longenough1','consent'=>'1']);
$privId=(int)($priv['user_id']??0);
update_user_meta($privId,'bd_email_verified',1);
wp_set_current_user($privId);
$pmail=bd_privacy_request_mail($privId,'export');
parse_str((string)parse_url((string)($pmail['link']??''),PHP_URL_QUERY),$pq);
rcheck('privacy-mail-queued', ($pmail['ok']??false)===true && strlen((string)($pq['bd_token']??''))===64, json_encode($pmail));
bd_cron_run();
$pjob=$wpdb->get_row($wpdb->prepare("SELECT status,payload FROM {$wpdb->prefix}bd_jobs WHERE id=%d",(int)($pmail['job_id']??0)),ARRAY_A)?:[];
rcheck('privacy-link-not-persisted', ($pjob['status']??'')==='sent' && !str_contains((string)($pjob['payload']??''),'bd_token'), json_encode($pjob));
$_GET=['bd_email'=>'someone.else@example.invalid','bd_token'=>(string)($pq['bd_token']??'')];
rcheck('privacy-cross-reader-refused', str_contains(bd_account_render('privacy'),'data-bd-privacy="wrong_reader"'));
$_GET=['bd_email'=>$privEmail,'bd_token'=>(string)($pq['bd_token']??'')];
$exportPage=bd_account_render('privacy');
rcheck('privacy-export-page', str_contains($exportPage,'data-bd-privacy="export"') && !str_contains($exportPage,'data-bd-privacy="erase_confirm"') && !str_contains($exportPage,(string)($pq['bd_token']??'x')));
$pmail2=bd_privacy_request_mail($privId,'erase');
parse_str((string)parse_url((string)($pmail2['link']??''),PHP_URL_QUERY),$pq2);
$_GET=['bd_email'=>$privEmail,'bd_token'=>(string)($pq2['bd_token']??'')];
$erasePage=bd_account_render('privacy');
rcheck('privacy-erase-confirm', str_contains($erasePage,'data-bd-privacy="erase_confirm"') && str_contains($erasePage,'bd_privacy_erase'));
rcheck('privacy-other-reader-cannot-erase', strcasecmp(wp_get_current_user()->user_email,$privEmail)===0);
$_GET=[];
$erased=bd_erase_reader($privEmail);
rcheck('privacy-self-erase', ($erased['items_removed']??false)===true && str_contains((string)get_userdata($privId)->user_email,'deleted+'));
wp_set_current_user($adminId);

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

// --- Readers screen P2 cache: newsletter preload and global role cards ---
$adminId=(int)(get_user_by('login','deskadmin')->ID??0);
wp_set_current_user($adminId);
$mapEmail1='map.'.$stamp.'@example.invalid'; $mapEmail2='map2.'.$stamp.'@example.invalid';
$wpdb->insert("{$wpdb->prefix}bd_newsletter",['email'=>$mapEmail1,'user_id'=>0,'edition'=>'rome','language'=>'it','status'=>'confirmed','token_hash'=>'','consent_version'=>'v1','created_at'=>current_time('mysql')]);
$wpdb->insert("{$wpdb->prefix}bd_newsletter",['email'=>$mapEmail2,'user_id'=>0,'edition'=>'rome','language'=>'it','status'=>'pending','token_hash'=>'','consent_version'=>'v1','created_at'=>current_time('mysql')]);
$map=bd_newsletter_rows_for_emails([strtoupper($mapEmail1),$mapEmail2,'missing.'.$stamp.'@example.invalid']);
rcheck('readers-newsletter-preload-map', is_array($map)&&($map[$mapEmail1]['status']??'')==='confirmed'&&($map[$mapEmail2]['status']??'')==='pending'&&!isset($map['missing.'.$stamp.'@example.invalid']), json_encode(array_keys($map)));
$wpdb->delete("{$wpdb->prefix}bd_newsletter",['email'=>$mapEmail1]); $wpdb->delete("{$wpdb->prefix}bd_newsletter",['email'=>$mapEmail2]);
delete_transient('bd_ui_count_users'); delete_transient('bd_ui_count_reader_roles');
$roles=bd_ui_reader_role_counts();
$nlQueries=0;
$nlCb=function($q) use (&$nlQueries){ if(str_contains($q,'bd_newsletter')) $nlQueries++; return $q; };
add_filter('query',$nlCb);
ob_start(); bd_admin_readers(); $readersShot=(string)ob_get_clean();
remove_filter('query',$nlCb);
rcheck('readers-newsletter-preload-one-query', $nlQueries===1, 'newsletter queries='.$nlQueries);
rcheck('readers-cards-use-global-counts', str_contains($readersShot,'<span class="bd-ui-stat-label">Paid</span><span class="bd-ui-stat-value">'.(int)$roles['paid'].'</span>')&&str_contains($readersShot,'<span class="bd-ui-stat-label">Free</span><span class="bd-ui-stat-value">'.(int)$roles['free'].'</span>')&&str_contains($readersShot,'<span class="bd-ui-stat-label">Expired</span><span class="bd-ui-stat-value">'.(int)$roles['expired'].'</span>'), json_encode($roles));
set_transient('bd_ui_count_reader_roles',['paid'=>111,'free'=>222,'expired'=>333],60);
ob_start(); bd_admin_readers(); $cardShot=(string)ob_get_clean();
rcheck('readers-cards-read-cache', str_contains($cardShot,'<span class="bd-ui-stat-label">Paid</span><span class="bd-ui-stat-value">111</span>')&&str_contains($cardShot,'<span class="bd-ui-stat-label">Free</span><span class="bd-ui-stat-value">222</span>')&&str_contains($cardShot,'<span class="bd-ui-stat-label">Expired</span><span class="bd-ui-stat-value">333</span>'));
delete_transient('bd_ui_count_reader_roles'); delete_transient('bd_ui_count_users');

// --- SMTP configuration states and the safe test send ---
rcheck('mail-test-gate', bd_mail_test_allowed()===true);
$t=bd_mail_test_send();
rcheck('mail-test-sends-to-catcher', ($t['ok']??false)===true);


// HG-201: reader-set-status command through the entitlement path.
$cmdAdmin=(int)(get_users(['role'=>'administrator','number'=>1,'fields'=>'ID'])[0]??0);
wp_set_current_user($cmdAdmin);
$cmdReaderEmail='cmd.reader.'.$stamp.'@example.invalid';
$cmdUid=(int)wp_insert_user(['user_login'=>'cmd.reader.'.$stamp,'user_email'=>$cmdReaderEmail,'user_pass'=>wp_generate_password(24,true,true),'role'=>'subscriber']);
$paidCmd=bd_automation_run_ai_command('reader-set-status',$cmdAdmin,['user_id'=>$cmdUid,'status'=>'paid','plan'=>'digital','days'=>7,'reason'=>'live_test']);
rcheck('reader-cmd-paid', !is_wp_error($paidCmd) && ($paidCmd['subscription_status']??'')==='active' && get_user_meta($cmdUid,'bd_plan',true)==='digital' && get_user_meta($cmdUid,'bd_access_until',true)!=='', is_wp_error($paidCmd)?$paidCmd->get_error_code():json_encode($paidCmd));
$dryCmd=bd_automation_run_ai_command('reader-set-status',$cmdAdmin,['user_id'=>$cmdUid,'status'=>'free','dry_run'=>true]);
rcheck('reader-cmd-dry-run', !is_wp_error($dryCmd) && ($dryCmd['dry_run']??false)===true && get_user_meta($cmdUid,'bd_subscription_status',true)==='active', is_wp_error($dryCmd)?$dryCmd->get_error_code():json_encode($dryCmd));
$freeCmd=bd_automation_run_ai_command('reader-set-status',$cmdAdmin,['user_id'=>$cmdUid,'status'=>'free']);
rcheck('reader-cmd-free', !is_wp_error($freeCmd) && ($freeCmd['subscription_status']??'')==='none' && get_user_meta($cmdUid,'bd_plan',true)==='free', is_wp_error($freeCmd)?$freeCmd->get_error_code():json_encode($freeCmd));
$readerAudit=(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}bd_audit WHERE target=%s AND outcome='ok'",'command:reader-set-status'));
rcheck('reader-cmd-audited', $readerAudit>0, 'rows='.$readerAudit);
require_once ABSPATH.'wp-admin/includes/user.php'; wp_delete_user($cmdUid);

echo "\n".$GLOBALS['r_ok']." passed, ".$GLOBALS['r_fail']." failed\n";
if($GLOBALS['r_fail']>0) exit(1);
