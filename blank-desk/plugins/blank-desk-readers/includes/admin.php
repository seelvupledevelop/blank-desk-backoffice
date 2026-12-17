<?php
/**
 * Admin screens: Readers, Newsletter, Retention.
 * Each screen reads the same functions the REST layer and the front end use.
 */
declare(strict_types=1);
defined('ABSPATH')||exit;

add_action('admin_menu',function(){
    add_submenu_page('bd','Readers','Readers','manage_options','bd-readers','bd_admin_readers');
    add_submenu_page('bd','Reader newsletter','Reader newsletter','manage_options','bd-readers-newsletter','bd_admin_newsletter');
    add_submenu_page('bd','Retention','Retention','manage_options','bd-retention','bd_admin_retention');
    add_submenu_page('bd','Referrals','Referrals','manage_options','bd-referrals','bd_admin_referrals');
});

function bd_admin_readers(): void {
    if(!current_user_can('manage_options')) return;
    $search=isset($_GET['s'])?sanitize_text_field((string)$_GET['s']):'';
    $args=['role'=>'subscriber','number'=>100,'orderby'=>'registered','order'=>'DESC'];
    if($search!=='') $args['search']='*'.$search.'*';
    $users=get_users($args);
    $emails=[]; foreach($users as $u) $emails[]=(string)$u->user_email;
    $newsletter=function_exists('bd_newsletter_rows_for_emails')?bd_newsletter_rows_for_emails($emails):[];
    $counts=function_exists('bd_ui_reader_role_counts')?bd_ui_reader_role_counts():['paid'=>0,'free'=>0,'expired'=>0];
    bd_ui_page_open();
    bd_ui_header('Readers','Reader accounts, access, plan, newsletter state and provider status.');
    if(isset($_GET['bd_msg'])){
        $m=sanitize_key((string)$_GET['bd_msg']); $why=isset($_GET['bd_reason'])?sanitize_key((string)$_GET['bd_reason']):'';
        $ok=['manual_saved'=>'Reader access saved.','stripe_saved'=>'Stripe settings saved.','sent'=>'Test mail sent to the local catcher.','refused'=>'Test mail refused (catcher only).'];
        if(isset($ok[$m])) bd_ui_notice($ok[$m],'ok');
        else bd_ui_notice(($m==='stripe_error'?'Stripe settings refused':'Reader access refused').($why!==''?': '.$why:'.'),'bad');
    }
    echo '<div class="bd-ui-stat-grid"><div class="bd-ui-stat-card"><span class="bd-ui-stat-label">Paid</span><span class="bd-ui-stat-value">'.(int)$counts['paid'].'</span></div><div class="bd-ui-stat-card"><span class="bd-ui-stat-label">Free</span><span class="bd-ui-stat-value">'.(int)$counts['free'].'</span></div><div class="bd-ui-stat-card"><span class="bd-ui-stat-label">Expired</span><span class="bd-ui-stat-value">'.(int)$counts['expired'].'</span></div><div class="bd-ui-stat-card"><span class="bd-ui-stat-label">Listed readers</span><span class="bd-ui-stat-value">'.count($users).'</span></div></div>';
    echo '<div class="bd-ui-toolbar"><form method="get"><input type="hidden" name="page" value="bd-readers"><label class="screen-reader-text" for="bd-readers-search">Email or name</label><input id="bd-readers-search" type="search" name="s" value="'.esc_attr($search).'" placeholder="Email or name"><button class="button">Search</button></form><span class="description">'.esc_html('Global selector: '.bd_ui_pref_edition().' / '.bd_ui_pref_language()).'</span></div>';
    echo '<h2>Base totals</h2><p>'.esc_html('paid '.$counts['paid'].' · free '.$counts['free'].' · expired '.$counts['expired']).'</p>';
    if($users===[]){ echo bd_ui_empty('No readers match this view.'); }
    else {
        bd_ui_table_open();
        echo '<thead><tr><th>Reader</th><th>Email</th><th>Access</th><th>Plan</th><th>Until</th><th>Newsletter</th><th>Last login</th></tr></thead><tbody>';
        foreach($users as $u){
            $a=bd_reader_access((int)$u->ID); $row=$newsletter[strtolower((string)$u->user_email)]??null;
            echo '<tr><td>'.esc_html($u->display_name).'</td><td>'.esc_html($u->user_email).'</td><td><span data-bd-access="'.esc_attr($a['access']).'">'.bd_ui_badge((string)$a['access'],$a['access']==='paid'?'ok':($a['access']==='expired'?'bad':'')) .'</span></td><td>'.esc_html((string)$a['plan']).'</td><td>'.esc_html((string)get_user_meta($u->ID,'bd_access_until',true)).'</td><td>'.bd_ui_badge((string)($row['status']??'none')) .'</td><td>'.esc_html((string)get_user_meta($u->ID,'bd_last_login',true)).'</td></tr>';
        }
        echo '</tbody>';
        bd_ui_table_close();
    }
    echo '<p class="description">Paid is set by the billing adapter when a subscription is active. Free readers see the teaser. Retention runs daily; see the Retention screen.</p>';
    echo '<div class="bd-ui-form-section">'; bd_admin_readers_votes(); echo '</div>';
    echo '<div class="bd-ui-form-section"><h2>Metered paywall</h2><form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="bd_metered_save">';
    wp_nonce_field('bd_metered_save');
    echo '<p><label>Free stories per reader per month (6-10): <input type="number" min="6" max="10" name="bd_metered_allowance" value="'.esc_attr((string)bd_metered_allowance()).'"></label></p>';
    echo '<p><button class="button button-primary">Save allowance</button></p></form></div>';
    echo '<div class="bd-ui-form-section"><h2>First-click-free</h2><form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="bd_fcf_save">';
    wp_nonce_field('bd_fcf_save');
    $enabled=bd_fcf_enabled();
    echo '<p><label><input type="checkbox" name="bd_fcf_enabled" value="1" '.checked($enabled,true,false).'> Enable first-click-free (crawlers and first N reads see full story)</label></p>';
    echo '<p><label>Free stories per reader: <input type="number" min="1" max="10" name="bd_fcf_count" value="'.esc_attr((string)bd_fcf_count()).'"></label></p>';
    echo '<p><button class="button button-primary">Save first-click-free</button></p></form></div>';
    echo '<div class="bd-ui-form-section">'; bd_admin_readers_manual(); echo '</div>';
    echo '<div class="bd-ui-form-section">'; bd_admin_config_states(); echo '</div>';
    echo '<div class="bd-ui-form-section">'; bd_admin_readers_stripe(); echo '</div>';
    echo '<div class="bd-ui-form-section">'; bd_admin_readers_mail(); echo '</div>';
    bd_ui_page_close();
}

/** Manual grant, extend and revoke. The only writer is bd_apply_entitlement(). */
function bd_manual_entitlement_change(int $uid,string $action,string $plan,int $days,string $reason): array {
    if(!current_user_can('manage_options')) return ['error'=>'denied'];
    $action=sanitize_key($action); $reason=trim(sanitize_text_field($reason));
    if($reason==='') return ['error'=>'reason_required'];
    if(mb_strlen($reason)>120) return ['error'=>'reason_too_long'];
    $u=get_userdata($uid); if(!$u||!in_array('subscriber',$u->roles,true)) return ['error'=>'no_reader'];
    $plans=['digital','premium','annual'];
    if($action==='revoke'){
        bd_apply_entitlement($uid,'free','none','', 'manual_revoke:'.$reason);
        delete_user_meta($uid,'bd_access_until');
        delete_user_meta($uid,'bd_manual_access');
        return ['ok'=>true,'access'=>'free','plan'=>'free','until'=>''];
    }
    if(!in_array($action,['grant','extend'],true)) return ['error'=>'bad_action'];
    if($days<1||$days>3650) return ['error'=>'bad_days'];
    if($action==='grant'){
        if(!in_array($plan,$plans,true)) return ['error'=>'bad_plan'];
    } else {
        $plan=(string)get_user_meta($uid,'bd_plan',true);
        if(!in_array($plan,$plans,true)) return ['error'=>'no_plan'];
    }
    $now=current_time('timestamp');
    $base=$now;
    if($action==='extend'){
        $current=(string)get_user_meta($uid,'bd_access_until',true);
        $ts=$current!==''?strtotime($current):false;
        if($ts!==false&&$ts>$base) $base=$ts;
    }
    $until=gmdate('Y-m-d H:i:s',$base+$days*86400);
    bd_apply_entitlement($uid,$plan,'active','', ($action==='grant'?'manual_grant:':'manual_extend:').$reason);
    update_user_meta($uid,'bd_access_until',$until);
    return ['ok'=>true,'access'=>'paid','plan'=>$plan,'until'=>$until];
}
/** Move a manual grant to expired after its end date. Stripe-managed readers are left alone. */
function bd_manual_entitlements_expire(): int {
    $now=gmdate('Y-m-d H:i:s'); $n=0;
    $users=get_users(['role'=>'subscriber','number'=>500,'meta_query'=>[
        ['key'=>'bd_access_until','value'=>$now,'compare'=>'<','type'=>'DATETIME'],
        ['key'=>'bd_subscription_status','value'=>'active'],
        ['key'=>'bd_manual_access','value'=>'1'],
    ]]);
    foreach($users as $u){
        bd_apply_entitlement((int)$u->ID,(string)get_user_meta($u->ID,'bd_plan',true),'expired','', 'manual_expired');
        delete_user_meta($u->ID,'bd_manual_access');
        $n++;
    }
    return $n;
}

function bd_admin_readers_manual(): void {
    $uid=isset($_GET['uid'])?absint($_GET['uid']):0;
    $u=$uid>0?get_userdata($uid):null;
    $plan=$u?(string)get_user_meta($uid,'bd_plan',true):'digital';
    echo '<h2>Manual reader access</h2><p class="description">Grant, extend or revoke one reader. The reason is required. Every change calls the one entitlement writer and leaves one audit row.</p>';
    echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="bd_reader_entitlement">';
    wp_nonce_field('bd_reader_entitlement');
    echo '<table class="form-table"><tr><th>Reader user ID</th><td><input type="number" min="1" name="user_id" required value="'.($uid>0?(int)$uid:'').'"></td></tr>';
    echo '<tr><th>Action</th><td><select name="operation"><option value="grant">Grant</option><option value="extend">Extend current plan</option><option value="revoke">Revoke</option></select></td></tr>';
    echo '<tr><th>Plan (grant only)</th><td><select name="plan">';
    foreach(['digital','premium','annual'] as $p) echo '<option value="'.esc_attr($p).'"'.selected($plan,$p,false).'>'.esc_html(ucfirst($p)).'</option>';
    echo '</select></td></tr>';
    echo '<tr><th>Days (grant/extend)</th><td><input type="number" min="1" max="3650" name="days" value="30"></td></tr>';
    echo '<tr><th>Reason</th><td><input type="text" name="reason" maxlength="120" required placeholder="For example: annual invoice paid"></td></tr></table>';
    echo '<p><button class="button button-primary">Save reader access</button></p></form>';
    if($u){
        $a=bd_reader_access($uid);
        echo '<p class="description">Current: '.esc_html($a['access'].' · '.$a['plan'].' · until '.(string)get_user_meta($uid,'bd_access_until',true)).'</p>';
    }
}

/** Failed reader mail, so a broken mail setting is visible without the database. */
function bd_admin_readers_mail(): void {
    global $wpdb;
    $kinds="('password_reset','newsletter_confirm','newsletter','email_verify','privacy_request')";
    $total=(int)$wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}bd_jobs WHERE status='failed' AND kind IN $kinds");
    // The reason a send failed is bd_jobs.last_error. The payload holds the mail body, not the error.
    $rows=$wpdb->get_results("SELECT id,kind,target,created_at,last_error,payload FROM {$wpdb->prefix}bd_jobs WHERE status='failed' AND kind IN $kinds ORDER BY id DESC LIMIT 20",ARRAY_A)?:[];
    echo '<h2>Failed mail</h2>';
    if($total<1){ echo '<p class="description">No failed reader mail on record.</p>'; return; }
    echo '<p class="notice notice-warning"><b>'.esc_html((string)$total).'</b> failed mail record(s). If these grow, the mail settings are broken; check SMTP before blaming readers.</p>';
    echo '<table class="widefat striped"><thead><tr><th>ID</th><th>Kind</th><th>To</th><th>Reason</th><th>When (UTC)</th></tr></thead><tbody>';
    foreach($rows as $r){
        $pl=json_decode((string)($r['payload']??''),true)?:[];
        $why=(string)($r['last_error']??''); if($why==='') $why=(string)($pl['error']??'no reason recorded');
        echo '<tr><td>'.(int)$r['id'].'</td><td>'.esc_html((string)$r['kind']).'</td><td>'.esc_html((string)$r['target']).'</td><td>'.esc_html($why).'</td><td>'.esc_html((string)$r['created_at']).'</td></tr>';
    }
    echo '</tbody></table><p class="description">A failed row is written for every send the mail layer could not make. Sent mail is not listed here.</p>';
}

/** One reader's Stripe state for the screen below. */
function bd_stripe_reader_state(int $uid): array {
    $last=get_user_meta($uid,'bd_stripe_last_event',true);
    return [
        'plan'=>(string)get_user_meta($uid,'bd_plan',true),
        'status'=>(string)get_user_meta($uid,'bd_subscription_status',true),
        'customer'=>(string)get_user_meta($uid,'bd_customer',true),
        'last_event'=>is_array($last)?$last:[],
        'linked'=>bd_stripe_customer_linked($uid),
    ];
}

function bd_admin_readers_stripe(): void {
    $uid=isset($_GET['uid'])?absint($_GET['uid']):0;
    echo '<h2>Stripe: reader state</h2><p class="description">Plan, subscription, Stripe customer and the last event seen for one reader. Admins only.</p>';
    echo '<form method="get"><input type="hidden" name="page" value="bd-readers"><label>User ID <input type="number" name="uid" min="1" value="'.($uid>0?(int)$uid:'').'"></label> <button class="button">Look up</button></form>';
    if($uid>0&&($st_user=get_userdata($uid))){
        $st=bd_stripe_reader_state($uid); $le=$st['last_event'];
        $lastTxt=!empty($le)?((string)($le['id']??'')).' · '.((string)($le['type']??'')).' · '.((string)($le['kind']??'')).' · '.gmdate('Y-m-d H:i:s',(int)($le['occurred_at']??0)):'—';
        echo '<table class="widefat striped"><tbody>';
        echo '<tr><th>Reader</th><td>'.esc_html($st_user->display_name.' ('.$st_user->user_email.')').'</td></tr>';
        echo '<tr><th>Plan (bd_plan)</th><td>'.esc_html($st['plan']?:'—').'</td></tr>';
        echo '<tr><th>Subscription status (bd_subscription_status)</th><td>'.esc_html($st['status']?:'—').'</td></tr>';
        echo '<tr><th>Stripe customer (bd_customer)</th><td>'.esc_html($st['customer']?:'—').'</td></tr>';
        echo '<tr><th>Linked in customer map</th><td>'.($st['linked']?'yes':'no').'</td></tr>';
        echo '<tr><th>Last event (bd_stripe_last_event)</th><td>'.esc_html($lastTxt).'</td></tr>';
        echo '</tbody></table>';
    } elseif($uid>0){
        echo '<p class="description">No reader has that user ID.</p>';
    }
    echo '<h2>Recent Stripe events</h2><p class="description">Newest first, from the outcome log: applied, replay, stale, unlinked, ignored, bad signature.</p>';
    $evs=bd_stripe_outcomes(20);
    if($evs){
        echo '<table class="widefat striped"><thead><tr><th>Event</th><th>Outcome</th><th>Type</th><th>Detail</th><th>When (UTC)</th></tr></thead><tbody>';
        foreach($evs as $e){
            $detail=(string)($e['customer']??($e['plan']??''));
            if(isset($e['user_id'])) $detail.=($detail!==''?' · ':'').'user '.(int)$e['user_id'];
            echo '<tr><td>'.esc_html((string)($e['id']?:'—')).'</td><td><span data-bd-stripe-outcome="'.esc_attr((string)$e['outcome']).'">'.esc_html((string)$e['outcome']).'</span></td><td>'.esc_html((string)($e['type']??'—')).'</td><td>'.esc_html($detail).'</td><td>'.esc_html(gmdate('Y-m-d H:i:s',(int)($e['at']??0))).'</td></tr>';
        }
        echo '</tbody></table>';
    } else {
        echo '<p class="description">No Stripe events recorded yet.</p>';
    }
}

function bd_admin_newsletter(): void {
    if(!current_user_can('manage_options')) return;
    global $wpdb;
    $rows=$wpdb->get_results("SELECT * FROM {$wpdb->prefix}bd_newsletter ORDER BY created_at DESC LIMIT 200",ARRAY_A)?:[];
    $t=bd_newsletter_totals();
    echo '<div class="wrap"><h1>Newsletter</h1>';
    echo '<p>'.esc_html('Confirmed '.$t['confirmed'].' · Pending '.$t['pending'].' · Unsubscribed '.$t['unsubscribed']).'</p>';
    echo '<table class="widefat striped"><thead><tr><th>Email</th><th>Status</th><th>Edition</th><th>Language</th><th>Created</th><th>Confirmed</th></tr></thead><tbody>';
    foreach($rows as $r){ echo '<tr><td>'.esc_html($r['email']).'</td><td>'.esc_html($r['status']).'</td><td>'.esc_html($r['edition']).'</td><td>'.esc_html($r['language']).'</td><td>'.esc_html($r['created_at']).'</td><td>'.esc_html((string)$r['confirmed_at']).'</td></tr>'; }
    echo '</tbody></table><p class="description">Double opt-in. The confirmation link is queued as a job; no email is sent by this plugin.</p>';
    // Campaign: queue a send and test send.
    $camps=$wpdb->get_results("SELECT * FROM {$wpdb->prefix}bd_jobs WHERE kind='newsletter' ORDER BY id DESC LIMIT 10",ARRAY_A)?:[];
    echo '<h2>Campaigns</h2><table class="widefat striped"><thead><tr><th>Target</th><th>Status</th><th>Sent</th><th>Failed</th><th>Attempts</th><th>Finished</th><th>Error</th></tr></thead><tbody>';
    foreach($camps as $c){
        $pl=json_decode((string)($c['payload']??''),true)?:[];
        echo '<tr><td>'.esc_html((string)$c['target']).'</td><td>'.esc_html((string)$c['status']).'</td><td>'.esc_html((string)($pl['sent']??($c['external_id']??''))).'</td><td>'.esc_html((string)($pl['failed']??0)).'</td><td>'.esc_html((string)($c['attempts']??0)).'</td><td>'.esc_html((string)($c['finished_at']??'')).'</td><td>'.esc_html((string)($c['last_error']??'')).'</td></tr>';
    }
    echo '</tbody></table>';
    bd_admin_newsletter_failed();
    $storyOpts='';
    foreach(get_posts(['post_type'=>'post','post_status'=>'publish','posts_per_page'=>50,'orderby'=>'date','order'=>'DESC']) as $post){
        $storyOpts.='<option value="'.(int)$post->ID.'">#'.(int)$post->ID.' '.esc_html(get_the_title($post)).'</option>';
    }
    echo '<h2>Queue a campaign</h2><p class="description">Sent in batches by the cron runner. Progress stays on the job.</p>';
    echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="bd_newsletter_queue">'.wp_nonce_field('bd_newsletter_queue');
    echo '<input type="text" size="18" name="edition" placeholder="edition (e.g. rome)"><input type="text" size="10" name="language" placeholder="language (it)">';
    echo '<select name="stories[]" multiple size="6" style="min-width:280px">'.$storyOpts.'</select>';
    echo '<p><button class="button button-primary">Queue send</button></p></form>';
    echo '<h2>Test send</h2><p class="description">Sends one mail with [TEST] in the subject. The List-Unsubscribe header is included.</p>';
    echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="bd_newsletter_test">'.wp_nonce_field('bd_newsletter_test');
    echo '<input type="email" size="30" name="to" placeholder="you@example.com" required><input type="text" size="18" name="edition" placeholder="edition"><input type="text" size="10" name="language" placeholder="language">';
    echo '<select name="stories[]" multiple size="4" style="min-width:280px">'.$storyOpts.'</select>';
    echo '<p><button class="button">Send test</button></p></form></div>';
}

/**
 * Failed campaign sends, per address. The campaign counters only show
 * "N failed"; this shows who and why.
 */
function bd_admin_newsletter_failed(): void {
    $all=(array)get_option('bd_campaign_failures',[]);
    $total=count($all);
    echo '<h2>Failed campaign sends</h2>';
    if($total<1){ echo '<p class="description">No failed campaign sends on record.</p>'; return; }
    echo '<p class="notice notice-warning"><b>'.esc_html((string)$total).'</b> failed campaign send(s) on record. If these grow, the mail settings are broken.</p>';
    echo '<table class="widefat striped"><thead><tr><th>Email</th><th>Reason</th><th>Campaign</th><th>When (UTC)</th></tr></thead><tbody>';
    foreach(bd_campaign_failures(20) as $f){
        echo '<tr><td>'.esc_html((string)($f['email']??'—')).'</td><td>'.esc_html((string)($f['reason']??'no reason recorded')).'</td><td>'.esc_html((string)($f['campaign']??'—')).'</td><td>'.esc_html(gmdate('Y-m-d H:i:s',(int)($f['at']??0))).'</td></tr>';
    }
    echo '</tbody></table><p class="description">The newest 500 failures are kept (bd_campaign_failures). Sent mail is not listed here.</p>';
}

/** SMTP and Stripe configuration states. A state is always shown: not configured, configured test, or configured live. */
function bd_admin_config_states(): void {
    echo '<h2>Configuration</h2>';
    echo '<table class="widefat striped"><tbody>';
    $mail=bd_mail_config();
    echo '<tr><th>SMTP</th><td>';
    if($mail['host']==='') echo 'not configured. Set BD_SMTP_HOST (and port, encryption, user, password) in wp-config.php or as BD_MAIL_HOST / BD_MAIL_PORT environment variables. Until then WordPress falls back to mail().';
    else {
        echo 'configured: host '.esc_html($mail['host']).' · port '.esc_html((string)$mail['port']).' · encryption '.esc_html($mail['encryption']).' · from '.esc_html($mail['from']).'. The password is never shown.';
        if(bd_mail_test_allowed()){
            echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'" style="display:inline"><input type="hidden" name="action" value="bd_mail_test">';
            wp_nonce_field('bd_mail_test');
            echo ' <button class="button">Send test to catcher</button></form> (catcher only — never the real internet).';
        }
    }
    echo '</td></tr>';
    $st=bd_stripe_config();
    $outcomes=bd_stripe_outcomes(1);
    $last=$outcomes[0]??null;
    echo '<tr><th>Stripe</th><td>';
    if(!bd_stripe_configured()) echo 'not configured. Set BD_STRIPE_SECRET_KEY and BD_STRIPE_WEBHOOK_SECRET in wp-config.php or the environment, or in the Stripe settings form below. Until then the webhook route answers 503 and the fake adapter serves tests only.';
    else echo 'configured ('.esc_html((string)($st['mode']??'test')).' mode). Webhook: <code>'.esc_html(rest_url('blank-desk/v1/webhooks/stripe')).'</code>. Keys are never shown. Prices: '.esc_html((string)count($st['prices']??[])).'.';
    if($last) echo ' Last event: '.esc_html((string)($last['outcome']??'')).' ('.esc_html(gmdate('Y-m-d H:i:s',(int)($last['at']??0))).' UTC).';
    echo '</td></tr>';
    if(function_exists('bd_social_login_providers')){
        foreach(bd_social_login_providers() as $p){
            $label=bd_social_provider_label($p); $mode=bd_social_login_mode($p);
            $envId=$p==='vk'?'BD_VK_CLIENT_ID':'BD_GOOGLE_CLIENT_ID'; $envSec=$p==='vk'?'BD_VK_CLIENT_SECRET':'BD_GOOGLE_CLIENT_SECRET';
            echo '<tr><th>'.esc_html($label.' reader sign-in').'</th><td>';
            if($mode==='live') echo 'configured (live OAuth 2.0). Redirect URI: <code>'.esc_html(bd_social_redirect_uri()).'</code>. Secrets are never shown.';
            elseif($mode==='mock') echo 'local test mode: no credentials set, so the local site shows a test profile screen. Set <code>'.esc_html($envId).'</code> and <code>'.esc_html($envSec).'</code> for live sign-in. Redirect URI: <code>'.esc_html(bd_social_redirect_uri()).'</code>.';
            else echo 'not configured. Set <code>'.esc_html($envId).'</code> and <code>'.esc_html($envSec).'</code>. Redirect URI: <code>'.esc_html(bd_social_redirect_uri()).'</code>.';
            echo '</td></tr>';
        }
    }
    echo '</tbody></table><p class="description">Credentials live in wp-config.php or the environment, or in the database through the Stripe settings form below. Keys are never displayed and never go in the repository. wp-config constants and environment variables win over the form. See the runbook.</p>';
    bd_admin_stripe_settings_form();
}

/** Stripe mode, masked keys, prices and billing periods. Empty key fields keep the stored key. */
function bd_admin_stripe_settings_form(): void {
    $c=bd_stripe_config();
    $secretSet=(string)($c['secret_key']??'')!=='';
    $hookSet=(string)($c['webhook_secret']??'')!=='';
    $secretConst=(defined('BD_STRIPE_SECRET_KEY')&&(string)constant('BD_STRIPE_SECRET_KEY')!=='')||(getenv('BD_STRIPE_SECRET_KEY')!==false&&getenv('BD_STRIPE_SECRET_KEY')!=='');
    $hookConst=(defined('BD_STRIPE_WEBHOOK_SECRET')&&(string)constant('BD_STRIPE_WEBHOOK_SECRET')!=='')||(getenv('BD_STRIPE_WEBHOOK_SECRET')!==false&&getenv('BD_STRIPE_WEBHOOK_SECRET')!=='');
    echo '<h2>Stripe settings</h2>';
    echo '<p class="description">Test mode uses a test key and webhook secret and moves no real money. Test card: 4242 4242 4242 4242, any future date, any three digits. The secret and webhook fields are write-only: leave empty to keep the stored value.</p>';
    echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'">';
    echo '<input type="hidden" name="action" value="bd_stripe_settings">';
    wp_nonce_field('bd_stripe_settings');
    echo '<table class="form-table" role="presentation"><tbody>';
    echo '<tr><th scope="row"><label for="bd-stripe-mode">Mode</label></th><td><select id="bd-stripe-mode" name="mode"><option value="test" '.selected((string)($c['mode']??'test'),'test',false).'>Test</option><option value="live" '.selected((string)($c['mode']??'test'),'live',false).'>Live</option></select></td></tr>';
    echo '<tr><th scope="row"><label for="bd-stripe-secret">Secret key</label></th><td><input type="password" id="bd-stripe-secret" name="secret_key" class="regular-text" autocomplete="off" placeholder="'.esc_attr($secretConst?'Set in wp-config or env':($secretSet?'Stored (leave empty to keep)':'sk_test_... or rk_test_...')).'"><p class="description">Use the test key in test mode. A live key in test mode and a test key in live mode are refused.</p></td></tr>';
    echo '<tr><th scope="row"><label for="bd-stripe-webhook">Webhook secret</label></th><td><input type="password" id="bd-stripe-webhook" name="webhook_secret" class="regular-text" autocomplete="off" placeholder="'.esc_attr($hookConst?'Set in wp-config or env':($hookSet?'Stored (leave empty to keep)':'whsec_...')).'"><p class="description">Webhook URL: <code>'.esc_html(rest_url('blank-desk/v1/webhooks/stripe')).'</code></p></td></tr>';
    echo '<tr><th scope="row"><label for="bd-stripe-currency">Currency</label></th><td><input type="text" id="bd-stripe-currency" name="currency" class="small-text" maxlength="3" value="'.esc_attr((string)($c['currency']??'usd')).'"> <span class="description">Three-letter code, lower case (for example eur or usd).</span></td></tr>';
    foreach(['digital'=>'Digital','premium'=>'Premium','annual'=>'Annual'] as $plan=>$label){
        $amount=(int)($c['prices'][$plan]??0);
        $period=(string)($c['periods'][$plan]??($plan==='annual'?'year':'month'));
        echo '<tr><th scope="row"><label for="bd-stripe-price-'.esc_attr($plan).'">'.esc_html($label).' price</label></th><td><input type="number" id="bd-stripe-price-'.esc_attr($plan).'" name="price['.esc_attr($plan).']" min="0" step="1" class="small-text" value="'.esc_attr((string)$amount).'"> cents · <label class="screen-reader-text" for="bd-stripe-period-'.esc_attr($plan).'">'.esc_html($label).' period</label><select id="bd-stripe-period-'.esc_attr($plan).'" name="period['.esc_attr($plan).']"><option value="month" '.selected($period,'month',false).'>per month</option><option value="year" '.selected($period,'year',false).'>per year</option></select><p class="description">Amount in the smallest unit (cents for EUR/USD). Zero hides the plan from sale.</p></td></tr>';
    }
    echo '</tbody></table>';
    echo '<p><button class="button button-primary" type="submit">Save Stripe settings</button></p>';
    echo '</form>';
}

add_action('admin_post_bd_reader_entitlement',function(){
    check_admin_referer('bd_reader_entitlement');
    if(!current_user_can('manage_options')) wp_die('Denied',403);
    $r=bd_manual_entitlement_change((int)($_POST['user_id']??0),(string)($_POST['operation']??''),(string)($_POST['plan']??'digital'),(int)($_POST['days']??0),(string)($_POST['reason']??''));
    $q=['page'=>'bd-readers','uid'=>(int)($_POST['user_id']??0),'bd_msg'=>isset($r['error'])?'manual_error':'manual_saved'];
    if(isset($r['error'])) $q['bd_reason']=$r['error'];
    wp_safe_redirect(add_query_arg($q,admin_url('admin.php'))); exit;
});
add_action('admin_post_bd_mail_test',function(){
    check_admin_referer('bd_mail_test');
    if(!current_user_can('manage_options')) wp_die('Denied',403);
    $r=bd_mail_test_send();
    $msg=!empty($r['ok'])?'sent':'refused';
    wp_safe_redirect(add_query_arg(['page'=>'bd-readers','bd_msg'=>$msg],admin_url('admin.php'))); exit;
});
add_action('admin_post_bd_stripe_settings',function(){
    if(!current_user_can('manage_options')) wp_die('Denied',403);
    check_admin_referer('bd_stripe_settings');
    $r=bd_stripe_settings_save(wp_unslash($_POST));
    $q=['page'=>'bd-readers','bd_msg'=>isset($r['error'])?'stripe_error':'stripe_saved'];
    if(isset($r['error'])) $q['bd_reason']=$r['error'];
    wp_safe_redirect(add_query_arg($q,admin_url('admin.php'))); exit;
});

add_action('admin_post_bd_newsletter_queue',function(){
    check_admin_referer('bd_newsletter_queue');
    if(!current_user_can('manage_options')) wp_die('Denied',403);
    if(!current_user_can('manage_options')) wp_die('Denied',403);
    $stories=array_filter(array_map('intval',(array)($_POST['stories']??[])));
    $id=bd_campaign_queue(sanitize_key((string)($_POST['edition']??'')),sanitize_key((string)($_POST['language']??'')),$stories);
    bd_audit(0,'campaign:'.$id,'queue','ok');
    wp_safe_redirect(admin_url('admin.php?page=bd-readers-newsletter&bd=queued_'.$id)); exit;
});
add_action('admin_post_bd_newsletter_test',function(){
    check_admin_referer('bd_newsletter_test');
    if(!current_user_can('manage_options')) wp_die('Denied',403);
    if(!current_user_can('manage_options')) wp_die('Denied',403);
    $r=bd_newsletter_test_send(['to'=>(string)($_POST['to']??''),'edition'=>sanitize_key((string)($_POST['edition']??'')), 'language'=>sanitize_key((string)($_POST['language']??'')), 'stories'=>array_filter(array_map('intval',(array)($_POST['stories']??[])))]);
    wp_safe_redirect(admin_url('admin.php?page=bd-readers-newsletter&bd='.($r['ok']?'test_sent':'test_failed'))); exit;
});

function bd_admin_referrals(): void {
    if(!current_user_can('manage_options')) return;
    $users=get_users(['role'=>'subscriber','number'=>200,'orderby'=>'registered','order'=>'DESC']);
    echo '<div class="wrap"><h1>Referrals</h1>';
    echo '<table class="widefat striped"><thead><tr><th>Reader</th><th>Email</th><th>Referrals</th><th>Credit days</th><th>Access until</th><th>Grant credit</th></tr></thead><tbody>';
    foreach($users as $u){
        $cnt=(int)get_user_meta($u->ID,'bd_referral_count',true);
        $cred=(int)get_user_meta($u->ID,'bd_referral_credit_days',true);
        $until=(string)get_user_meta($u->ID,'bd_access_until',true);
        echo '<tr><td>'.esc_html($u->display_name).'</td><td>'.esc_html($u->user_email).'</td><td>'.esc_html((string)$cnt).'</td><td>'.esc_html((string)$cred).'</td><td>'.esc_html($until?:'—').'</td>';
        echo '<td><form method="post" action="'.esc_url(admin_url('admin-post.php')).'" style="display:inline"><input type="hidden" name="action" value="bd_referral_credit_grant"><input type="hidden" name="user_id" value="'.(int)$u->ID.'">';
        wp_nonce_field('bd_referral_credit_grant');
        echo '<input type="number" name="days" min="1" max="365" value="30" style="width:60px"> <button class="button">Grant</button></form></td></tr>';
    }
    echo '</tbody></table></div>';
}

add_action('admin_post_bd_referral_credit_grant',function(){
    if(!current_user_can('manage_options')) wp_die('Denied',403);
    check_admin_referer('bd_referral_credit_grant');
    $uid=(int)($_POST['user_id']??0);
    $days=(int)($_POST['days']??0);
    if($days<1||$days>365) $days=30;
    if(function_exists('bd_referral_extend_access')) bd_referral_extend_access($uid,$days);
    $cur=(int)get_user_meta($uid,'bd_referral_credit_days',true);
    update_user_meta($uid,'bd_referral_credit_days',$cur+$days);
    if(function_exists('bd_audit')) bd_audit(get_current_user_id(),'reader:'.$uid,'referral:manual_credit','days '.$days);
    wp_safe_redirect(admin_url('admin.php?page=bd-referrals&bd=granted')); exit;
});

function bd_admin_readers_votes(): void {
    if(!current_user_can('manage_options')) return;
    $data=function_exists('bd_vote_admin_totals')?bd_vote_admin_totals(25):['totals'=>['up'=>0,'down'=>0,'total'=>0,'score'=>0],'items'=>[]];
    $t=$data['totals'];
    echo '<h2>Reader votes</h2>';
    if(function_exists('bd_votes_enabled') && !bd_votes_enabled()) echo '<p class="description">Voting is off. Enable the <code>votes</code> feature flag to show the vote control.</p>';
    echo '<div class="bd-ui-stat-grid">';
    echo '<div class="bd-ui-stat-card"><span class="bd-ui-stat-label">Total votes</span><span class="bd-ui-stat-value">'.(int)$t['total'].'</span></div>';
    echo '<div class="bd-ui-stat-card"><span class="bd-ui-stat-label">Up votes</span><span class="bd-ui-stat-value">'.(int)$t['up'].'</span></div>';
    echo '<div class="bd-ui-stat-card"><span class="bd-ui-stat-label">Down votes</span><span class="bd-ui-stat-value">'.(int)$t['down'].'</span></div>';
    echo '<div class="bd-ui-stat-card"><span class="bd-ui-stat-label">Net score</span><span class="bd-ui-stat-value">'.(int)$t['score'].'</span></div>';
    echo '</div>';
    if($data['items']===[]){
        if(function_exists('bd_ui_empty')) echo bd_ui_empty('No votes yet.'); else echo '<p>No votes yet.</p>';
        return;
    }
    if(function_exists('bd_ui_table_open')) bd_ui_table_open(); else echo '<div class="bd-ui-table-scroll"><table class="widefat striped">';
    echo '<thead><tr><th>Item</th><th>Type</th><th>Status</th><th>Up</th><th>Down</th><th>Total</th><th>Net</th><th>Last vote</th></tr></thead><tbody>';
    foreach($data['items'] as $row){
        $id=(int)$row['item_id'];
        $title=(string)$row['title']!==''?(string)$row['title']:'(no title)';
        $edit=get_edit_post_link($id);
        echo '<tr><td>'.($edit?'<a href="'.esc_url($edit).'">'.esc_html($title).'</a>':esc_html($title)).'</td>';
        echo '<td>'.esc_html((string)$row['post_type']).'</td><td>'.esc_html((string)$row['post_status']).'</td>';
        echo '<td>'.(int)$row['up'].'</td><td>'.(int)$row['down'].'</td><td>'.(int)$row['total'].'</td><td>'.(int)$row['score'].'</td>';
        echo '<td>'.esc_html((string)$row['last_vote']).'</td></tr>';
    }
    echo '</tbody>';
    if(function_exists('bd_ui_table_close')) bd_ui_table_close(); else echo '</table></div>';
    echo '<p class="description">Totals come from local vote rows. Voting requires a signed-in reader account.</p>';
}

function bd_admin_retention(): void {
    if(!current_user_can('manage_options')) return;
    $p=bd_retention_policy(); $last=get_option('bd_retention_last_run',[]);
    if(isset($_GET['bd'])) echo '<div class="notice notice-success"><p>'.esc_html(sanitize_key((string)$_GET['bd'])==='ran'?'Retention ran.':'Policy saved.').'</p></div>';
    echo '<div class="wrap"><h1>Data retention</h1><p>One daily job deletes what the policy says. 0 means keep for ever.</p>';
    echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="bd_retention_save">';
    wp_nonce_field('bd_retention_save');
    $fields=['audit_days'=>'Audit log (days)','jobs_days'=>'Finished jobs (days)','newsletter_unconfirmed_days'=>'Unconfirmed newsletter (days)','privacy_requests_days'=>'Verified privacy request records (days)','inactive_anonymize_days'=>'Anonymise inactive free readers (days, 0 = off)'];
    echo '<table class="form-table">';
    foreach($fields as $k=>$label){ echo '<tr><th>'.esc_html($label).'</th><td><input type="number" min="0" name="bd_retention['.esc_attr($k).']" value="'.esc_attr((string)$p[$k]).'"></td></tr>'; }
    echo '</table><p><button class="button button-primary">Save policy</button></p></form>';
    echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="bd_retention_now">';
    wp_nonce_field('bd_retention_now');
    echo '<p><button class="button">Run retention now</button></p></form>';
    if($last) echo '<p>Last run: '.esc_html((string)($last['at']??'')).' — '.esc_html(wp_json_encode($last['counts']??[])).'</p>';
    echo '<p class="description">Reader data is also covered by the WordPress privacy exporter and eraser. Email alone is never enough to delete an account: a verified request is required.</p></div>';
}
