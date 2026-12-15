<?php
/**
 * Delivery log. One row per send attempt. No mail body is stored. The To
 * address is the reader address the desk already stores for consent, so the
 * log carries no new personal data. 90-day retention.
 */
declare(strict_types=1);
defined('ABSPATH')||exit;

function bd_mail_log_table(): string {
    global $wpdb;
    return $wpdb->prefix.'bd_mail_log';
}

/** Create the table. Safe on every load: dbDelta only adds what is missing. */
function bd_mail_install(): void {
    global $wpdb;
    if((string)get_option('bd_mail_schema','')==='1') return;
    require_once ABSPATH.'wp-admin/includes/upgrade.php';
    $charset=$wpdb->get_charset_collate();
    $table=bd_mail_log_table();
    dbDelta("CREATE TABLE {$table} (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        stream VARCHAR(32) NOT NULL DEFAULT 'transactional',
        kind VARCHAR(64) NOT NULL DEFAULT '',
        to_address VARCHAR(254) NOT NULL DEFAULT '',
        subject VARCHAR(254) NOT NULL DEFAULT '',
        status VARCHAR(16) NOT NULL DEFAULT 'queued',
        error VARCHAR(500) NOT NULL DEFAULT '',
        created_at DATETIME NOT NULL,
        PRIMARY KEY (id),
        KEY stream_day (stream,created_at),
        KEY status_day (status,created_at),
        KEY day_end (created_at)
    ) {$charset};");
    update_option('bd_mail_schema','1',false);
}

/** Write one log row. Returns the row id, or 0 when the write failed. */
function bd_mail_log(string $stream,string $kind,string $to,string $subject,string $status,string $error=''): int {
    global $wpdb;
    if(!bd_mail_stream_valid($stream)) $stream='transactional';
    $ok=$wpdb->insert(bd_mail_log_table(),[
        'stream'=>$stream,'kind'=>$kind,'to_address'=>substr($to,0,254),
        'subject'=>substr($subject,0,254),'status'=>$status,
        'error'=>substr($error,0,500),'created_at'=>current_time('mysql'),
    ]);
    return $ok?$wpdb->insert_id:0;
}

/** Recent rows for one stream, newest first. */
function bd_mail_log_recent(string $stream,int $limit=50): array {
    global $wpdb;
    if(!bd_mail_stream_valid($stream)) $stream='transactional';
    $rows=$wpdb->get_results($wpdb->prepare(
        'SELECT * FROM '.bd_mail_log_table().' WHERE stream=%s ORDER BY id DESC LIMIT %d',$stream,$limit
    ),ARRAY_A);
    return is_array($rows)?$rows:[];
}

/** Counts by stream and status inside the retention window. */
function bd_mail_log_counts(): array {
    global $wpdb;
    $out=['transactional'=>['sent'=>0,'failed'=>0],'newsletter'=>['sent'=>0,'failed'=>0]];
    $rows=$wpdb->get_results('SELECT stream,status,COUNT(*) AS n FROM '.bd_mail_log_table().' GROUP BY stream,status',ARRAY_A);
    foreach((array)$rows as $r){
        $s=(string)$r['stream']; $st=(string)$r['status'];
        if(isset($out[$s])&&in_array($st,['sent','failed'],true)) $out[$s][$st]=(int)$r['n'];
    }
    return $out;
}

/** Remove rows older than the retention window. Returns the deleted count. */
function bd_mail_purge_old(?string $today=null): int {
    global $wpdb;
    $today=$today??current_time('Y-m-d');
    $cut=gmdate('Y-m-d H:i:s',strtotime($today.' 00:00:00 UTC')-BD_MAIL_LOG_RETENTION_DAYS*86400);
    return (int)$wpdb->query($wpdb->prepare('DELETE FROM '.bd_mail_log_table().' WHERE created_at < %s',$cut));
}
