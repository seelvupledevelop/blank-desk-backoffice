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

require_once __DIR__.'/includes/core-fallback.php';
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
add_action('plugins_loaded',function(){ global $wpdb; if(get_option('bd_jobs_table_v4')) return; require_once ABSPATH.'wp-admin/includes/upgrade.php'; $c=$wpdb->get_charset_collate();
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
 KEY status_created (status,created_at),
 KEY status_id (status,id)
) $c;");
 update_option('bd_jobs_table_v4',1,false); },9);
if(!function_exists('bd_queue_job')){ function bd_queue_job(string $kind,string $target,array $payload): int { global $wpdb; $wpdb->insert("{$wpdb->prefix}bd_jobs",['kind'=>$kind,'target'=>$target,'payload'=>wp_json_encode($payload),'status'=>'queued','external_id'=>'','created_at'=>current_time('mysql',true)]); return (int)$wpdb->insert_id; } } // BD-604: created_at is UTC, so the queue age does not move with the site timezone.
function bd_share_links(int $id): array { $u=bd_story_url($id); return ['copy'=>$u,'x'=>'https://twitter.com/intent/tweet?text='.rawurlencode(get_the_title($id)).'&url='.rawurlencode($u),'facebook'=>'https://www.facebook.com/sharer/sharer.php?u='.rawurlencode($u)]; }
// Social: one pending job per target, canonical URL only. An operator approves before it can send.
function bd_queue_social(int $storyId,string $provider): array {
    if(get_post_status($storyId)!=='publish') return ['error'=>'not_published'];
    $provider=sanitize_key($provider); if($provider==='') return ['error'=>'bad_provider'];
    $url=bd_story_url($storyId);
    $job=SocialJobs::makeJob(['edition'=>get_post_meta($storyId,'bd_edition',true),'language'=>get_post_meta($storyId,'bd_language',true)],$provider,$url);
    global $wpdb;
    $id=bd_queue_job('social_post',$job['target'],$job+['story_id'=>$storyId,'approval'=>['decision'=>'pending']]);
    // The row itself starts as pending_approval: the worker only takes status 'queued', and bd_social_approve
    // refuses any other state, so the approval gate must live in the row, not only in the return value.
    if($id>0) $wpdb->update("{$wpdb->prefix}bd_jobs",['status'=>'pending_approval'],['id'=>$id]);
    return ['job_id'=>$id,'status'=>'pending_approval','live_send'=>false,'url'=>$job['target'],'provider'=>$provider];
}
/** Pending social jobs for the approval screen. */
function bd_social_jobs(string $status='pending_approval',int $limit=50): array {
    global $wpdb; $status=sanitize_key($status); $limit=max(1,min(200,$limit));
    return $wpdb->get_results($wpdb->prepare("SELECT * FROM {$wpdb->prefix}bd_jobs WHERE kind='social_post' AND status=%s ORDER BY id DESC LIMIT %d",$status,$limit),ARRAY_A)?:[];
}
function bd_social_job(int $id): ?array { global $wpdb; $r=$wpdb->get_row($wpdb->prepare("SELECT * FROM {$wpdb->prefix}bd_jobs WHERE id=%d AND kind='social_post'",$id),ARRAY_A); return $r?:null; }
/** Approve one social post. The final WordPress URL is already in the job target. */
function bd_social_approve(int $id,int $uid): array {
    global $wpdb;
    if(!current_user_can('manage_options')) return ['error'=>'denied'];
    $row=bd_social_job($id); if(!$row) return ['error'=>'not_found'];
    if(($row['status']??'')!=='pending_approval') return ['error'=>'bad_state'];
    $payload=json_decode((string)$row['payload'],true)?:[];
    $payload['approval']=['by'=>$uid,'at'=>current_time('mysql',true),'decision'=>'approved'];
    $wpdb->update("{$wpdb->prefix}bd_jobs",['status'=>'queued','payload'=>wp_json_encode($payload)],['id'=>$id]);
    if(function_exists('bd_audit')) bd_audit($uid,'socialjob:'.$id,'approve','ok');
    return ['ok'=>true,'job_id'=>$id,'status'=>'queued','url'=>(string)$row['target'],'live_send'=>false];
}
/** Reject one social post: it stays out of the worker queue. */
function bd_social_reject(int $id,int $uid): array {
    global $wpdb;
    if(!current_user_can('manage_options')) return ['error'=>'denied'];
    $row=bd_social_job($id); if(!$row) return ['error'=>'not_found'];
    if(($row['status']??'')!=='pending_approval') return ['error'=>'bad_state'];
    $payload=json_decode((string)$row['payload'],true)?:[];
    $payload['approval']=['by'=>$uid,'at'=>current_time('mysql',true),'decision'=>'rejected'];
    $wpdb->update("{$wpdb->prefix}bd_jobs",['status'=>'rejected','payload'=>wp_json_encode($payload)],['id'=>$id]);
    if(function_exists('bd_audit')) bd_audit($uid,'socialjob:'.$id,'reject','ok');
    return ['ok'=>true,'job_id'=>$id,'status'=>'rejected'];
}
/** Edition newsletter signup with explicit consent. It stores a subscriber; it never sends inside the request. */
function bd_newsletter_signup(string $email,string $edition,string $language,bool $consent): array {
    $email=sanitize_email($email); $edition=sanitize_key($edition); $language=sanitize_key($language);
    if(!is_email($email)) return ['error'=>'bad_email'];
    if($edition==='') return ['error'=>'no_desk'];
    if($language==='') return ['error'=>'bad_language'];
    if(function_exists('bd_editions_opt')){ $found=false; foreach((array)bd_editions_opt() as $e){ if((string)($e['code']??'')===$edition){ $found=true; break; } } if(!$found) return ['error'=>'no_desk']; }
    if(!$consent) return ['error'=>'consent_required'];
    $key=strtolower($email); $all=get_option('bd_newsletter_subscribers',[]); if(!is_array($all)) $all=[];
    $existing=$all[$key]??null;
    if(is_array($existing)) return ['ok'=>true,'email'=>$email,'edition'=>(string)($existing['edition']??$edition),'language'=>(string)($existing['language']??$language),'status'=>(string)($existing['status']??'subscribed'),'duplicate'=>true];
    $all[$key]=['email'=>$email,'edition'=>$edition,'language'=>$language,'status'=>'subscribed','consent_at'=>current_time('mysql',true),'source'=>'signup'];
    update_option('bd_newsletter_subscribers',$all,false);
    if(function_exists('bd_audit')) bd_audit(0,'newsletter_signup','subscriber','ok');
    return ['ok'=>true,'email'=>$email,'edition'=>$edition,'language'=>$language,'status'=>'subscribed','duplicate'=>false];
}
function bd_newsletter_signup_form(string $edition='',string $language=''): string {
    $action=esc_url(admin_url('admin-post.php'));
    return '<form class="bd-newsletter-signup" method="post" action="'.$action.'">'
        .'<input type="hidden" name="action" value="bd_newsletter_signup">'
        .wp_nonce_field('bd_newsletter_signup','_wpnonce',true,false)
        .'<input type="hidden" name="edition" value="'.esc_attr($edition).'"><input type="hidden" name="language" value="'.esc_attr($language).'">'
        .'<p><label>Email <input type="email" name="email" required></label></p>'
        .'<p><label><input type="checkbox" name="consent" value="1" required> I agree to receive this edition newsletter. Consent can be withdrawn at any time.</label></p>'
        .'<p><button type="submit">Sign up</button></p></form>';
}
add_shortcode('bd_newsletter_signup',function($atts=[]): string { $a=shortcode_atts(['edition'=>'','language'=>''],(array)$atts,'bd_newsletter_signup'); return bd_newsletter_signup_form((string)$a['edition'],(string)$a['language']); });
add_action('admin_post_nopriv_bd_newsletter_signup',function(){ bd_distribution_handle_signup(); });
add_action('admin_post_bd_newsletter_signup',function(){ bd_distribution_handle_signup(); });
function bd_distribution_handle_signup(): void {
    check_admin_referer('bd_newsletter_signup');
    $r=bd_newsletter_signup((string)($_POST['email']??''),(string)($_POST['edition']??''),(string)($_POST['language']??''),!empty($_POST['consent']));
    $to=wp_get_referer()?:home_url('/');
    $to=add_query_arg('bd_newsletter',isset($r['error'])?'error':'ok',$to);
    if(isset($r['error'])) $to=add_query_arg('bd_reason',$r['error'],$to);
    wp_safe_redirect($to); exit;
}
require_once __DIR__.'/includes/admin.php';
require_once __DIR__.'/includes/push-prefs.php';
// Newsletter: queue a send, never send inside publish.
function bd_queue_newsletter(string $edition,string $language,array $storyIds): int { return bd_queue_job('newsletter',$edition.':'.$language,['edition'=>$edition,'language'=>$language,'stories'=>$storyIds,'sent'=>0,'failed'=>0,'skipped'=>0,'offset'=>0,'after_id'=>0]); }
// The worker lives in blank-desk-automation (bd_cron_run). It reads this queue
// and writes attempts, timestamps and the last error back on each job.
