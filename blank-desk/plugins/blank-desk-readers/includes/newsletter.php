<?php
/**
 * Newsletter lists with double opt-in. One row per email. Consent is recorded.
 * No email is sent from this plugin: the confirmation link goes into the job queue,
 * which is the same queue the mail worker will read.
 */
declare(strict_types=1);
defined('ABSPATH')||exit;

const BD_NEWSLETTER_SCHEMA='1';

function bd_newsletter_install(bool $force=false): void {
    global $wpdb;
    if(!$force && (string)get_option('bd_newsletter_schema','')===BD_NEWSLETTER_SCHEMA) return;
    require_once ABSPATH.'wp-admin/includes/upgrade.php'; $c=$wpdb->get_charset_collate();
    dbDelta("CREATE TABLE {$wpdb->prefix}bd_newsletter (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 email VARCHAR(190) NOT NULL,
 user_id BIGINT NOT NULL DEFAULT 0,
 edition VARCHAR(64) NOT NULL DEFAULT '',
 language VARCHAR(16) NOT NULL DEFAULT '',
 status VARCHAR(16) NOT NULL DEFAULT 'pending',
 token_hash CHAR(64) NOT NULL DEFAULT '',
 consent_version VARCHAR(16) NOT NULL DEFAULT '',
 created_at DATETIME NOT NULL,
 confirmed_at DATETIME NULL,
 unsubscribed_at DATETIME NULL,
 soft_bounce_count INT UNSIGNED NOT NULL DEFAULT 0,
 PRIMARY KEY (id),
 UNIQUE KEY email (email),
 KEY status_created (status,created_at),
 KEY status_edition_language_id (status,edition,language,id)
) $c;");
    $c2="CREATE TABLE {$wpdb->prefix}bd_consent (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 user_id BIGINT NOT NULL DEFAULT 0,
 email VARCHAR(190) NOT NULL DEFAULT '',
 kind VARCHAR(32) NOT NULL,
 version VARCHAR(16) NOT NULL,
 granted_at DATETIME NOT NULL,
 revoked_at DATETIME NULL,
 PRIMARY KEY (id),
 KEY email_kind (email,kind)
) ".$wpdb->get_charset_collate().";";
    dbDelta($c2);
    $ok=true;
    foreach([$wpdb->prefix.'bd_newsletter',$wpdb->prefix.'bd_consent'] as $table){
        if((string)$wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s',$wpdb->esc_like($table)))!==$table){ $ok=false; break; }
    }
    if($ok) update_option('bd_newsletter_schema',BD_NEWSLETTER_SCHEMA,false);
}
add_action('plugins_loaded','bd_newsletter_install',7);

/** Compatibility alias: older callers use the old name. */
function bd_newsletter_table(bool $force=false): void { bd_newsletter_install($force); }

function bd_consent_record(string $email,string $kind,string $version,int $uid=0,?string $revokedAt=null): void {
    global $wpdb;
    $wpdb->insert("{$wpdb->prefix}bd_consent",['user_id'=>$uid,'email'=>strtolower($email),'kind'=>$kind,'version'=>$version,'granted_at'=>current_time('mysql'),'revoked_at'=>$revokedAt]);
}
function bd_newsletter_row(string $email): ?array {
    global $wpdb; $r=$wpdb->get_row($wpdb->prepare("SELECT * FROM {$wpdb->prefix}bd_newsletter WHERE email=%s",strtolower($email)),ARRAY_A);
    return $r?:null;
}
/** Newsletter rows for many emails in one query, keyed by lowercase email. */
function bd_newsletter_rows_for_emails(array $emails): array {
    global $wpdb;
    $clean=[];
    foreach($emails as $email){ $email=strtolower(trim((string)$email)); if($email!==''&&is_email($email)) $clean[$email]=$email; }
    if(!$clean) return [];
    $clean=array_values($clean);
    $placeholders=implode(',',array_fill(0,count($clean),'%s'));
    $rows=$wpdb->get_results($wpdb->prepare("SELECT * FROM {$wpdb->prefix}bd_newsletter WHERE email IN ($placeholders)",$clean),ARRAY_A)?:[];
    $out=[];
    foreach($rows as $row) $out[strtolower((string)$row['email'])]=$row;
    return $out;
}
function bd_newsletter_status(string $email): string { return bd_newsletter_row($email)['status']??'none'; }
/** Suppression lives in bd_newsletter.status; the old option is a read-only legacy fallback. */
function bd_newsletter_is_suppressed(string $email): bool {
    $email=strtolower(trim($email));
    $row=bd_newsletter_row($email);
    if($row && in_array((string)$row['status'],['unsubscribed','bounced'],true)) return true;
    $legacy=get_option('bd_newsletter_suppression',[]);
    return is_array($legacy)&&isset($legacy[$email]);
}
function bd_newsletter_link(string $kind,string $email,string $token): string {
    return add_query_arg(['bd_email'=>rawurlencode($email),'bd_token'=>$token],bd_account_url($kind==='confirm'?'confirm':'unsubscribe'));
}
function bd_newsletter_subscribe(string $email,string $edition='',string $language='',int $uid=0): array {
    global $wpdb;
    $email=sanitize_email($email);
    if(!is_email($email)) return ['status'=>'invalid'];
    $row=bd_newsletter_row($email);
    if($row && in_array((string)$row['status'],['unsubscribed','bounced'],true)) return ['status'=>'suppressed'];
    if(bd_newsletter_is_suppressed($email)) return ['status'=>'suppressed'];
    if($row && $row['status']==='confirmed') return ['status'=>'already','link'=>''];

    $token=bin2hex(random_bytes(16));
    $data=['email'=>$email,'user_id'=>$uid,'edition'=>sanitize_key($edition),'language'=>sanitize_key($language),'status'=>'pending','token_hash'=>hash('sha256',$token),'consent_version'=>'v1','created_at'=>current_time('mysql'),'confirmed_at'=>null,'unsubscribed_at'=>null];
    if($row) $wpdb->update("{$wpdb->prefix}bd_newsletter",$data,['id'=>$row['id']]);
    else $wpdb->insert("{$wpdb->prefix}bd_newsletter",$data);
    $link=bd_newsletter_link('confirm',$email,$token);
    $unsub=bd_newsletter_link('unsubscribe',$email,$token);
    $html=bd_mail_wrap('Confirm your newsletter subscription',
        '<p>Hello,</p><p>Please confirm your newsletter subscription for '.esc_html((string)get_bloginfo('name')).'.</p>'
        .'<p><a href="'.esc_url($link).'" style="display:inline-block;padding:10px 16px;background:#8a1c1c;color:#fff;text-decoration:none">Confirm subscription</a></p>'
        .'<p>If the button does not work, open this link:<br>'.esc_html($link).'</p>'
        .'<p>Did not ask for this? <a href="'.esc_url($unsub).'">Unsubscribe</a>.</p>');
    $text="Confirm your newsletter subscription: $link\n\nUnsubscribe: $unsub\n";
    $mail=bd_mail_outbox('newsletter_confirm',$email,'Confirm your newsletter subscription',$text,$html,['email'=>$email,'link'=>$link,'unsubscribe'=>$unsub,'edition'=>$data['edition'],'language'=>$data['language']]);
    return ['status'=>'pending','job_id'=>$mail['job_id'],'link'=>$link,'unsubscribe'=>$unsub,'mail'=>$mail['ok']?'sent':'failed'];
}
function bd_newsletter_confirm(string $email,string $token): array {
    global $wpdb;
    $row=bd_newsletter_row($email);
    if(!$row) return ['status'=>'unknown'];
    if(!hash_equals((string)$row['token_hash'],hash('sha256',$token))) return ['status'=>'bad_token'];
    $wpdb->update("{$wpdb->prefix}bd_newsletter",['status'=>'confirmed','confirmed_at'=>current_time('mysql')],['id'=>$row['id']]);
    bd_consent_record($email,'newsletter',$row['consent_version']?:'v1',(int)$row['user_id']);
    bd_audit(0,'newsletter:'.strtolower($email),'confirm','ok');
    return ['status'=>'confirmed'];
}
function bd_newsletter_unsubscribe(string $email,string $token='',bool $internal=false): array {
    global $wpdb;
    $row=bd_newsletter_row($email);
    if(!$row) return ['status'=>'unknown'];
    // A public unsubscribe link must carry the token. Only a server-side caller that has
    // already checked a signed one-click MAC may skip it.
    if(!$internal){
        if($token==='') return ['status'=>'bad_token'];
        if(!hash_equals((string)$row['token_hash'],hash('sha256',$token))) return ['status'=>'bad_token'];
    }
    $wpdb->update("{$wpdb->prefix}bd_newsletter",['status'=>'unsubscribed','unsubscribed_at'=>current_time('mysql')],['id'=>$row['id']]);
    bd_consent_record($email,'newsletter','v1',(int)$row['user_id'],current_time('mysql'));
    bd_audit(0,'newsletter:'.strtolower($email),'unsubscribe','ok');
    return ['status'=>'unsubscribed']; // the reader account is never deleted here
}
function bd_newsletter_totals(): array {
    global $wpdb;
    $out=['pending'=>0,'confirmed'=>0,'unsubscribed'=>0];
    foreach($wpdb->get_results("SELECT status,COUNT(*) c FROM {$wpdb->prefix}bd_newsletter GROUP BY status",ARRAY_A)?:[] as $r) $out[$r['status']]=(int)$r['c'];
    return $out;
}
