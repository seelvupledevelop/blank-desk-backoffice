<?php
/** Schema for the local-news pipeline. Seven tables, all prefixed bd_news_. */
declare(strict_types=1);
defined('ABSPATH')||exit;

function bd_news_table(string $name): string {
    global $wpdb;
    return $wpdb->prefix.'bd_news_'.$name;
}

function bd_news_schema_sql(): array {
    global $wpdb;
    $charset=$wpdb->get_charset_collate();
    $p=$wpdb->prefix;
    return [
        "CREATE TABLE {$p}bd_news_jobs (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 desk VARCHAR(40) NOT NULL,
 day DATE NOT NULL,
 stage VARCHAR(16) NOT NULL,
 source_key CHAR(64) NOT NULL,
 source_url VARCHAR(1024) NOT NULL DEFAULT '',
 payload LONGTEXT NULL,
 state VARCHAR(16) NOT NULL DEFAULT 'new',
 worker_id VARCHAR(120) NOT NULL DEFAULT '',
 claim_token VARCHAR(40) NOT NULL DEFAULT '',
 lease_until DATETIME(3) NULL,
 attempts INT UNSIGNED NOT NULL DEFAULT 0,
 max_attempts INT UNSIGNED NOT NULL DEFAULT 3,
 available_at DATETIME(3) NOT NULL,
 error TEXT NULL,
 result LONGTEXT NULL,
 created_at DATETIME NOT NULL,
 updated_at DATETIME NOT NULL,
 finished_at DATETIME NULL,
 PRIMARY KEY  (id),
 UNIQUE KEY job_once (desk,stage,source_key),
 KEY claim_idx (stage,state,available_at,lease_until),
 KEY desk_day (desk,day,stage,state)
) $charset;",
        "CREATE TABLE {$p}bd_news_items (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 desk VARCHAR(40) NOT NULL,
 day DATE NOT NULL,
 source_key CHAR(64) NOT NULL,
 source_url VARCHAR(1024) NOT NULL DEFAULT '',
 title VARCHAR(500) NOT NULL DEFAULT '',
 summary TEXT NULL,
 content_hash CHAR(64) NOT NULL,
 source_name VARCHAR(190) NOT NULL DEFAULT '',
 section VARCHAR(64) NOT NULL DEFAULT 'economy',
 origin VARCHAR(16) NOT NULL DEFAULT 'local',
 origin_desk VARCHAR(40) NOT NULL DEFAULT '',
 origin_post_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
 published_at DATETIME NULL,
 status VARCHAR(16) NOT NULL DEFAULT 'collected',
 fetched_at DATETIME NOT NULL,
 created_at DATETIME NOT NULL,
 updated_at DATETIME NOT NULL,
 PRIMARY KEY  (id),
 UNIQUE KEY item_url (desk,source_key),
 UNIQUE KEY item_text (desk,content_hash),
 KEY desk_day (desk,day,origin)
) $charset;",
        "CREATE TABLE {$p}bd_news_drafts (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 desk VARCHAR(40) NOT NULL,
 day DATE NOT NULL,
 source_key CHAR(64) NOT NULL,
 language VARCHAR(10) NOT NULL,
 title VARCHAR(500) NOT NULL DEFAULT '',
 lead TEXT NULL,
 body MEDIUMTEXT NULL,
 section VARCHAR(64) NOT NULL DEFAULT 'economy',
 provider VARCHAR(80) NOT NULL DEFAULT '',
 quotes_json LONGTEXT NULL,
 tags_json LONGTEXT NULL,
 wp_post_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
 published_at DATETIME NULL,
 created_at DATETIME NOT NULL,
 updated_at DATETIME NOT NULL,
 PRIMARY KEY  (id),
 UNIQUE KEY draft_once (desk,source_key,language),
 KEY wp_post (wp_post_id),
 KEY desk_day (desk,day)
) $charset;",
        "CREATE TABLE {$p}bd_news_reviews (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 job_id BIGINT UNSIGNED NOT NULL,
 desk VARCHAR(40) NOT NULL,
 day DATE NOT NULL,
 stage VARCHAR(16) NOT NULL,
 source_key CHAR(64) NOT NULL,
 source_url VARCHAR(1024) NOT NULL DEFAULT '',
 attempts INT UNSIGNED NOT NULL DEFAULT 0,
 error TEXT NULL,
 status VARCHAR(16) NOT NULL DEFAULT 'open',
 created_at DATETIME NOT NULL,
 resolved_at DATETIME NULL,
 resolved_by VARCHAR(120) NOT NULL DEFAULT '',
 PRIMARY KEY  (id),
 UNIQUE KEY review_job (job_id),
 KEY desk_day (desk,day,status)
) $charset;",
        "CREATE TABLE {$p}bd_news_locks (
 desk VARCHAR(40) NOT NULL,
 owner VARCHAR(120) NOT NULL,
 acquired_at DATETIME NOT NULL,
 expires_at DATETIME NOT NULL,
 context VARCHAR(190) NOT NULL DEFAULT '',
 PRIMARY KEY  (desk)
) $charset;",
        "CREATE TABLE {$p}bd_news_days (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 desk VARCHAR(40) NOT NULL,
 day DATE NOT NULL,
 quota INT NOT NULL DEFAULT 20,
 languages VARCHAR(190) NOT NULL DEFAULT '',
 fetched INT NOT NULL DEFAULT 0,
 dup_url INT NOT NULL DEFAULT 0,
 dup_text INT NOT NULL DEFAULT 0,
 unique_items INT NOT NULL DEFAULT 0,
 kept_local INT NOT NULL DEFAULT 0,
 from_nearby INT NOT NULL DEFAULT 0,
 from_global INT NOT NULL DEFAULT 0,
 over_quota INT NOT NULL DEFAULT 0,
 shortfall INT NOT NULL DEFAULT 0,
 published_stories INT NOT NULL DEFAULT 0,
 published_versions INT NOT NULL DEFAULT 0,
 status VARCHAR(20) NOT NULL DEFAULT 'collected',
 log LONGTEXT NULL,
 created_at DATETIME NOT NULL,
 updated_at DATETIME NOT NULL,
 PRIMARY KEY  (id),
 UNIQUE KEY day_once (desk,day)
) $charset;",
        "CREATE TABLE {$p}bd_news_intake (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 desk VARCHAR(40) NOT NULL,
 day DATE NOT NULL,
 language VARCHAR(10) NOT NULL,
 section VARCHAR(64) NOT NULL,
 content_hash CHAR(64) NOT NULL,
 job_key VARCHAR(190) NULL DEFAULT NULL,
 source_url VARCHAR(1024) NOT NULL DEFAULT '',
 source_key CHAR(64) NOT NULL DEFAULT '',
 title VARCHAR(500) NOT NULL DEFAULT '',
 lead TEXT NULL,
 body MEDIUMTEXT NULL,
 raw_json LONGTEXT NOT NULL,
 quotes_json LONGTEXT NULL,
 tags_json LONGTEXT NULL,
 status VARCHAR(16) NOT NULL DEFAULT 'imported',
 quote_check VARCHAR(16) NOT NULL DEFAULT 'none',
 source_item_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
 job_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
 draft_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
 post_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
 error TEXT NULL,
 created_at DATETIME NOT NULL,
 updated_at DATETIME NOT NULL,
 PRIMARY KEY  (id),
 UNIQUE KEY intake_hash (desk,content_hash),
 UNIQUE KEY intake_jobkey (desk,job_key),
 KEY desk_day (desk,day),
 KEY source_key (desk,source_key)
) $charset;",
    ];
}

/** Create or repair the seven pipeline tables. Idempotent; a version option keeps the fast path. */
function bd_news_install(bool $force=false): void {
    if (!$force && (string)get_option('bd_news_db_version','')===BD_NEWS_DB_VERSION) return;
    global $wpdb;
    require_once ABSPATH.'wp-admin/includes/upgrade.php';
    foreach (bd_news_schema_sql() as $sql) dbDelta($sql);
    update_option('bd_news_db_version',BD_NEWS_DB_VERSION,false);
}
