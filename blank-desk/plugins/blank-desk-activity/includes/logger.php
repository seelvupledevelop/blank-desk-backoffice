<?php
/**
 * Activity log writer (BD-701). One table, one writer, minimal data.
 *
 * Event home, from the routing rule in docs/architecture/03-data-model.md:
 *   - UI, click, writer, editor and AI-action events  -> this table (bd_activity)
 *   - operational audit events (approve, publish, break-glass, failed login, 403) -> bd_audit, untouched
 *   - login and auth events                            -> blank-desk-users (bd_login_log)
 * Do not write the same event to two homes.
 */
defined('ABSPATH')||exit;

function bd_activity_table(): string { global $wpdb; return $wpdb->prefix.'bd_activity'; }

/** Days a row is kept. One option, one owner. */
function bd_activity_retention_days(): int { return max(1,(int)get_option('bd_activity_retention_days',180)); }

/**
 * Create the table, or add the columns this release needs to an older one. Idempotent: the second call
 * returns at once. dbDelta keeps existing rows.
 */
function bd_activity_install(): void {
    if(get_option('bd_activity_schema')==='2') return;
    global $wpdb;
    require_once ABSPATH.'wp-admin/includes/upgrade.php';
    $c=$wpdb->get_charset_collate();
    dbDelta("CREATE TABLE {$wpdb->prefix}bd_activity (
     id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
     user_id BIGINT NOT NULL DEFAULT 0,
     event VARCHAR(32) NOT NULL,
     target VARCHAR(191) NOT NULL DEFAULT '',
     description VARCHAR(255) NOT NULL DEFAULT '',
     desk VARCHAR(32) NOT NULL DEFAULT '',
     ip VARCHAR(64) NOT NULL DEFAULT '',
     context VARCHAR(255) NOT NULL DEFAULT '',
     created_at DATETIME NOT NULL,
     PRIMARY KEY  (id),
     KEY user_event (user_id,event),
     KEY created_at (created_at)
    ) $c;");
    update_option('bd_activity_schema','2',false);
}

/**
 * Purge at most once a day, on a normal load. The project uses real cron, not WP-Cron, so no event is scheduled
 * here: one option holds the last run time and the check is a single read.
 */
function bd_activity_maybe_purge(): void {
    if(!function_exists('bd_activity_table')) return;
    $last=(int)get_option('bd_activity_purged_at',0);
    if($last>time()-86400) return;
    if(get_option('bd_activity_schema')!=='2') return;
    update_option('bd_activity_purged_at',time(),false);
    bd_activity_purge();
}
add_action('plugins_loaded','bd_activity_maybe_purge',9);

/**
 * Record one activity event.
 *
 * Only the keys listed here are stored. Any other key is dropped, so a caller cannot put a password, a body
 * or a whole form into the log by accident.
 *
 * @param array{event?:string,action?:string,user_id?:int,target?:int|string,description?:string,desk?:string,context?:string} $event
 * @return int New row id, or 0 when the event had no usable name.
 */
function bd_activity_record(array $event): int {
    global $wpdb;
    $action=substr(sanitize_key((string)($event['event']??$event['action']??'')),0,32);
    if($action==='') return 0;
    $actor=isset($event['user_id'])?(int)$event['user_id']:get_current_user_id();
    $target=substr(sanitize_text_field((string)($event['target']??'')),0,191);
    $desc=substr(sanitize_text_field((string)($event['description']??'')),0,255);
    $desk=substr(sanitize_key((string)($event['desk']??'')),0,32);
    $ctx=substr(sanitize_text_field((string)($event['context']??'')),0,255);
    $ip=isset($_SERVER['REMOTE_ADDR'])?substr(sanitize_text_field((string)$_SERVER['REMOTE_ADDR']),0,64):'';
    $ok=$wpdb->insert(bd_activity_table(),[
        'user_id'=>max(0,$actor),
        'event'=>$action,
        'target'=>$target,
        'description'=>$desc,
        'desk'=>$desk,
        'ip'=>$ip,
        'context'=>$ctx,
        'created_at'=>current_time('mysql',true),
    ]);
    $id=$ok?(int)$wpdb->insert_id:0;
    if($id>0) do_action('bd_activity_event',$action,$actor,$target);
    return $id;
}

/**
 * Old name, same table. Readers code and tests call this with (event, user_id, context).
 * New code should call bd_activity_record().
 */
function bd_activity_log(string $event,int $user_id=0,string $context=''): void {
    bd_activity_record(['event'=>$event,'user_id'=>$user_id,'context'=>$context]);
}

/** Newest first, for the screen and tests. */
function bd_activity_recent(int $limit=20): array {
    global $wpdb;
    $limit=max(1,min(500,$limit));
    return $wpdb->get_results($wpdb->prepare(
        'SELECT * FROM '.bd_activity_table().' ORDER BY id DESC LIMIT %d',$limit
    ),ARRAY_A)?:[];
}

/** Rows per action for one day window, newest action first. */
function bd_activity_totals(int $days=7): array {
    global $wpdb;
    $since=gmdate('Y-m-d H:i:s',time()-max(1,$days)*86400);
    $rows=$wpdb->get_results($wpdb->prepare(
        'SELECT event, COUNT(*) AS n FROM '.bd_activity_table().' WHERE created_at >= %s GROUP BY event ORDER BY n DESC',$since
    ),ARRAY_A)?:[];
    $out=[]; foreach($rows as $r) $out[(string)$r['event']]=(int)$r['n'];
    return $out;
}

/** Delete rows older than the retention window. Returns the number of rows removed. */
function bd_activity_purge(int $days=0): int {
    global $wpdb;
    $days=$days>0?$days:bd_activity_retention_days();
    $cut=gmdate('Y-m-d H:i:s',time()-$days*86400);
    return (int)$wpdb->query($wpdb->prepare('DELETE FROM '.bd_activity_table().' WHERE created_at < %s',$cut));
}
