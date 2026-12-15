<?php
/** Per-desk publish lock. One row per desk; a free or expired lock can be taken atomically. */
declare(strict_types=1);
defined('ABSPATH')||exit;

/**
 * Try to take the lock for one desk. The upsert only changes the row when it is expired or new;
 * the SELECT confirms the caller is the owner. Two callers can never own the same desk at once.
 */
function bd_news_lock_acquire(string $desk, string $owner, int $ttlSeconds=30, string $context=''): bool {
    global $wpdb;
    $t=bd_news_table('locks');
    $ttl=max(1,$ttlSeconds);
    $sql=$wpdb->prepare(
        "INSERT INTO $t (desk,owner,acquired_at,expires_at,context)
         VALUES (%s,%s,NOW(),DATE_ADD(NOW(), INTERVAL %d SECOND),%s)
         ON DUPLICATE KEY UPDATE
           owner=IF(expires_at<NOW(),VALUES(owner),owner),
           acquired_at=IF(expires_at<NOW(),NOW(),acquired_at),
           expires_at=IF(expires_at<NOW(),VALUES(expires_at),expires_at),
           context=IF(expires_at<NOW(),VALUES(context),context)",
        $desk,$owner,$ttl,$context
    );
    if (function_exists('bd_news_db_retry')) bd_news_db_retry($sql); else $wpdb->query($sql);
    $cur=$wpdb->get_var($wpdb->prepare("SELECT owner FROM $t WHERE desk=%s",$desk));
    return $cur===$owner;
}

/** Release the desk lock, only if this owner holds it. */
function bd_news_lock_release(string $desk, string $owner): bool {
    global $wpdb;
    $t=bd_news_table('locks');
    if (function_exists('bd_news_db_retry')) bd_news_db_retry($wpdb->prepare("DELETE FROM $t WHERE desk=%s AND owner=%s",$desk,$owner)); else $wpdb->query($wpdb->prepare("DELETE FROM $t WHERE desk=%s AND owner=%s",$desk,$owner));
    return $wpdb->rows_affected>0;
}

/** Current lock row for a desk, or null. */
function bd_news_lock_state(string $desk): ?array {
    global $wpdb;
    $t=bd_news_table('locks');
    $row=$wpdb->get_row($wpdb->prepare("SELECT * FROM $t WHERE desk=%s",$desk),ARRAY_A);
    return $row?:null;
}
