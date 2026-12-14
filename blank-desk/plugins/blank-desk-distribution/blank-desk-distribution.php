<?php
/**
 * Plugin Name: Blank Desk Distribution
 * Description: Newsletters, share links, social job queue. Never a live send in tests.
 * Version: 0.3.0
 * Requires at least: 6.5
 * Requires PHP: 8.2
 * Author: Eclectic Edition
 * Text Domain: blank-desk-distribution
 */
declare(strict_types=1);
defined('ABSPATH')||exit;

require_once dirname(__DIR__).'/blank-desk-core/src/BlankDesk.php';
use EclecticEdition\BlankDesk\SocialJobs;

add_action('plugins_loaded',function(){ global $wpdb; if(get_option('bd_jobs_table_v1')) return; require_once ABSPATH.'wp-admin/includes/upgrade.php'; $c=$wpdb->get_charset_collate();
 dbDelta("CREATE TABLE {$wpdb->prefix}bd_jobs (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 kind VARCHAR(32) NOT NULL,
 target VARCHAR(255) NOT NULL,
 payload LONGTEXT,
 status VARCHAR(16) NOT NULL DEFAULT 'queued',
 external_id VARCHAR(255) NOT NULL DEFAULT '',
 attempts INT NOT NULL DEFAULT 0,
 started_at DATETIME NULL,
 finished_at DATETIME NULL,
 last_error TEXT NULL,
 created_at DATETIME NOT NULL,
 PRIMARY KEY (id),
 KEY kind_status (kind,status),
 KEY status_created (status,created_at)
) $c;");
 update_option('bd_jobs_table_v1',1,false); },6);
add_action('plugins_loaded',function(){ global $wpdb; if(get_option('bd_jobs_table_v2')) return; require_once ABSPATH.'wp-admin/includes/upgrade.php'; $c=$wpdb->get_charset_collate();
 dbDelta("CREATE TABLE {$wpdb->prefix}bd_jobs (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 kind VARCHAR(32) NOT NULL,
 target VARCHAR(255) NOT NULL,
 payload LONGTEXT,
 status VARCHAR(16) NOT NULL DEFAULT 'queued',
 external_id VARCHAR(255) NOT NULL DEFAULT '',
 attempts INT NOT NULL DEFAULT 0,
 started_at DATETIME NULL,
 finished_at DATETIME NULL,
 last_error TEXT NULL,
 created_at DATETIME NOT NULL,
 PRIMARY KEY (id),
 KEY kind_status (kind,status),
 KEY status_created (status,created_at)
) $c;");
 update_option('bd_jobs_table_v2',1,false); },7);
add_action('plugins_loaded',function(){ global $wpdb; if(get_option('bd_jobs_table_v3')) return; require_once ABSPATH.'wp-admin/includes/upgrade.php'; $c=$wpdb->get_charset_collate();
 dbDelta("CREATE TABLE {$wpdb->prefix}bd_jobs (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 kind VARCHAR(32) NOT NULL,
 target VARCHAR(255) NOT NULL,
 payload LONGTEXT,
 status VARCHAR(16) NOT NULL DEFAULT 'queued',
 external_id VARCHAR(255) NOT NULL DEFAULT '',
 attempts INT NOT NULL DEFAULT 0,
 started_at DATETIME NULL,
 finished_at DATETIME NULL,
 last_error TEXT NULL,
 created_at DATETIME NOT NULL,
 PRIMARY KEY (id),
 KEY kind_status (kind,status),
 KEY status_created (status,created_at)
) $c;");
 update_option('bd_jobs_table_v3',1,false); },8);
function bd_queue_job(string $kind,string $target,array $payload): int { global $wpdb; $wpdb->insert("{$wpdb->prefix}bd_jobs",['kind'=>$kind,'target'=>$target,'payload'=>wp_json_encode($payload),'status'=>'queued','external_id'=>'','created_at'=>current_time('mysql',true)]); return (int)$wpdb->insert_id; } // BD-604: created_at is UTC, so the queue age does not move with the site timezone.
function bd_share_links(int $id): array { $u=bd_story_url($id); return ['copy'=>$u,'x'=>'https://twitter.com/intent/tweet?text='.rawurlencode(get_the_title($id)).'&url='.rawurlencode($u),'facebook'=>'https://www.facebook.com/sharer/sharer.php?u='.rawurlencode($u)]; }
// Social: one job per approved target, canonical URL only, no live send in tests.
function bd_queue_social(int $storyId,string $provider): array { if(get_post_status($storyId)!=='publish') return ['error'=>'not_published']; $job=SocialJobs::makeJob(['edition'=>get_post_meta($storyId,'bd_edition',true),'language'=>get_post_meta($storyId,'bd_language',true)],$provider,bd_story_url($storyId)); $id=bd_queue_job('social_post',$job['target'],$job+['story_id'=>$storyId]); return ['job_id'=>$id,'status'=>'queued','live_send'=>false,'url'=>$job['target']]; }
// Newsletter: queue a send, never send inside publish.
function bd_queue_newsletter(string $edition,string $language,array $storyIds): int { return bd_queue_job('newsletter',$edition.':'.$language,['edition'=>$edition,'language'=>$language,'stories'=>$storyIds,'suppressed'=>array_keys(get_option('bd_newsletter_suppression',[])?:[])]); }
// The worker lives in blank-desk-automation (bd_cron_run). It reads this queue
// and writes attempts, timestamps and the last error back on each job.
