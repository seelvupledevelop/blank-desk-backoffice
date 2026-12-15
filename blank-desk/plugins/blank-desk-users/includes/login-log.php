<?php
/**
 * Login and auth event log (BD-702). One table, one writer.
 *
 * Minimal data, GDPR: user id, result, a hash of the attempted login name, the IP (security only) and the time.
 * No password is read, stored or compared here. The login name is hashed so the log shows the same name twice
 * without holding the address in plain text.
 *
 * Event home: login and auth events belong here. UI and click events belong to blank-desk-activity. Operational
 * audit events stay in bd_audit.
 */
defined('ABSPATH')||exit;

function bd_users_table(): string { global $wpdb; return $wpdb->prefix.'bd_login_log'; }
function bd_users_retention_days(): int { return max(1,(int)get_option('bd_login_retention_days',180)); }

function bd_users_install(): void {
    if(get_option('bd_login_log_schema')==='2') return;
    global $wpdb;
    require_once ABSPATH.'wp-admin/includes/upgrade.php';
    $c=$wpdb->get_charset_collate();
    dbDelta("CREATE TABLE {$wpdb->prefix}bd_login_log (
     id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
     user_id BIGINT NOT NULL DEFAULT 0,
     login_hash CHAR(64) NOT NULL DEFAULT '',
     result VARCHAR(16) NOT NULL,
     reason VARCHAR(64) NOT NULL DEFAULT '',
     ip VARCHAR(64) NOT NULL DEFAULT '',
     created_at DATETIME NOT NULL,
     PRIMARY KEY  (id),
     KEY user_result (user_id,result),
     KEY created_at (created_at),
     KEY login_hash_created (login_hash, created_at)
    ) $c;");
    // Only bump the guard after the new index actually exists.
    $idx=$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM information_schema.statistics WHERE table_schema=%s AND table_name=%s AND index_name='login_hash_created'",$wpdb->dbname,$wpdb->prefix.'bd_login_log'));
    if((int)$idx>0) update_option('bd_login_log_schema','2',false);
}

/** Purge at most once a day on a normal load. Real cron only: this plugin schedules no WP-Cron event. */
function bd_users_maybe_purge(): void {
    if(!function_exists('bd_users_table')) return;
    if(get_option('bd_login_log_schema')!=='2') return;
    $last=(int)get_option('bd_login_purged_at',0);
    if($last>time()-86400) return;
    update_option('bd_login_purged_at',time(),false);
    bd_users_purge();
}
add_action('plugins_loaded','bd_users_maybe_purge',9);

/**
 * Record one auth event.
 *
 * @param string $result ok | fail | reset | logout
 * @return int New row id, 0 on a bad result.
 */
function bd_users_record(string $result,int $user_id=0,string $login='',string $reason=''): int {
    global $wpdb;
    $result=sanitize_key($result);
    if(!in_array($result,['ok','fail','reset','logout','registered','verified','verify_failed','mfa_ok','mfa_fail','password_changed','session_revoked'],true)) return 0;
    $hash=$login===''?'':hash('sha256',strtolower(trim($login)));
    $ip=isset($_SERVER['REMOTE_ADDR'])?substr(sanitize_text_field((string)$_SERVER['REMOTE_ADDR']),0,64):'';
    $ok=$wpdb->insert(bd_users_table(),[
        'user_id'=>max(0,$user_id),
        'login_hash'=>$hash,
        'result'=>$result,
        'reason'=>substr(sanitize_key($reason),0,64),
        'ip'=>$ip,
        'created_at'=>current_time('mysql',true),
    ]);
    return $ok?(int)$wpdb->insert_id:0;
}

add_action('wp_login',function(string $login,\WP_User $user): void {
    bd_users_record('ok',(int)$user->ID,$login);
},10,2);

add_action('wp_login_failed',function(string $username): void {
    $u=get_user_by('login',$username);
    $uid=$u instanceof \WP_User?(int)$u->ID:0;
    if($uid===0){ $byMail=get_user_by('email',$username); if($byMail instanceof \WP_User) $uid=(int)$byMail->ID; }
    bd_users_record('fail',$uid,$username,'bad_credentials');
});

add_action('after_password_reset',function(\WP_User $user): void {
    bd_users_record('reset',(int)$user->ID,(string)$user->user_login,'password_reset');
});

add_action('wp_logout',function(int $uid): void {
    bd_users_record('logout',(int)$uid,'');
});
add_action('user_register',function(int $uid): void {
    $u=get_userdata($uid); bd_users_record('registered',$uid,$u?(string)$u->user_login:'');
});
add_action('bd_email_verified',function(int $uid): void {
    $u=get_userdata($uid); bd_users_record('verified',$uid,$u?(string)$u->user_login:'');
});
add_action('bd_mfa_verified',function(int $uid): void {
    $u=get_userdata($uid); bd_users_record('mfa_ok',$uid,$u?(string)$u->user_login:'');
});
add_action('bd_mfa_failed',function(int $uid): void {
    $u=get_userdata($uid); bd_users_record('mfa_fail',$uid,$u?(string)$u->user_login:'');
});
add_action('password_changed',function(int $uid): void {
    $u=get_userdata($uid); bd_users_record('password_changed',$uid,$u?(string)$u->user_login:'');
});
add_action('destroy_user_sessions',function(int $uid): void {
    $u=get_userdata($uid); bd_users_record('session_revoked',$uid,$u?(string)$u->user_login:'');
});

/** Newest first. */
function bd_users_recent(int $limit=50): array {
    global $wpdb;
    $limit=max(1,min(500,$limit));
    return $wpdb->get_results($wpdb->prepare('SELECT * FROM '.bd_users_table().' ORDER BY id DESC LIMIT %d',$limit),ARRAY_A)?:[];
}

/** How many ok, fail, reset and logout rows in the last N days. */
function bd_users_counts(int $days=7): array {
    global $wpdb;
    $since=gmdate('Y-m-d H:i:s',time()-max(1,$days)*86400);
    $rows=$wpdb->get_results($wpdb->prepare('SELECT result, COUNT(*) AS n FROM '.bd_users_table().' WHERE created_at >= %s GROUP BY result',$since),ARRAY_A)?:[];
    $out=['ok'=>0,'fail'=>0,'reset'=>0,'logout'=>0,'registered'=>0,'verified'=>0,'verify_failed'=>0,'mfa_ok'=>0,'mfa_fail'=>0,'password_changed'=>0,'session_revoked'=>0];
    foreach($rows as $r) $out[(string)$r['result']]=(int)$r['n'];
    return $out;
}

/** One lookup a security person needs: how often one name failed. Uses the hash, never the plain name. */
function bd_users_fail_count(string $login,int $hours=24): int {
    global $wpdb;
    $hash=hash('sha256',strtolower(trim($login)));
    $since=gmdate('Y-m-d H:i:s',time()-max(1,$hours)*3600);
    return (int)$wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM '.bd_users_table()." WHERE result='fail' AND login_hash=%s AND created_at >= %s",$hash,$since));
}

function bd_users_purge(int $days=0): int {
    global $wpdb;
    $days=$days>0?$days:bd_users_retention_days();
    $cut=gmdate('Y-m-d H:i:s',time()-$days*86400);
    return (int)$wpdb->query($wpdb->prepare('DELETE FROM '.bd_users_table().' WHERE created_at < %s',$cut));
}
