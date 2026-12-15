<?php
/**
 * Operator verification for one desk and day. Prints counts, queue health, day log,
 * a sample translation pair and its resolved URLs.
 *
 * Usage: BD_VERIFY_DESK=rome BD_VERIFY_DAY=2026-12-15 wp eval-file wp-content/plugins/blank-desk-newsdesk/bin/verify-day.php
 */
defined('ABSPATH')||exit;
global $wpdb;
$day=trim((string)(getenv('BD_VERIFY_DAY') ?: gmdate('Y-m-d')));
$desk=trim((string)(getenv('BD_VERIFY_DESK') ?: 'rome'));
$j=bd_news_table('jobs'); $it=bd_news_table('items'); $dt=bd_news_table('drafts'); $lr=bd_news_table('locks'); $rv=bd_news_table('reviews');
echo "desk=$desk day=$day\n";
echo 'items='.(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $it WHERE desk=%s AND day=%s",$desk,$day))."\n";
echo 'drafts='.(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $dt WHERE desk=%s AND day=%s",$desk,$day))."\n";
echo 'drafts_with_post='.(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $dt WHERE desk=%s AND day=%s AND wp_post_id>0",$desk,$day))."\n";
$langs=$wpdb->get_results($wpdb->prepare("SELECT language,COUNT(*) c FROM $dt WHERE desk=%s AND day=%s GROUP BY language ORDER BY language",$desk,$day),ARRAY_A);
echo 'draft_languages='.implode(',',array_map(fn($r)=>$r['language'].'='.$r['c'],(array)$langs))."\n";
$posts=(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->postmeta} m JOIN {$wpdb->posts} p ON p.ID=m.post_id JOIN {$wpdb->postmeta} e ON e.post_id=p.ID AND e.meta_key='bd_edition' AND e.meta_value=%s WHERE m.meta_key='bd_news_day' AND m.meta_value=%s AND p.post_type='bd_story' AND p.post_status='publish'",$desk,$day));
echo "posts_published=$posts\n";
echo 'jobs_total='.(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $j WHERE desk=%s AND day=%s",$desk,$day))."\n";
echo 'jobs_done='.(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $j WHERE desk=%s AND day=%s AND state='done'",$desk,$day))."\n";
echo 'jobs_failed='.(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $j WHERE desk=%s AND day=%s AND state='failed'",$desk,$day))."\n";
echo 'jobs_pending='.(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $j WHERE desk=%s AND day=%s AND state IN ('new','working')",$desk,$day))."\n";
echo 'duplicate_job_groups='.(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM (SELECT 1 FROM $j WHERE desk=%s AND day=%s GROUP BY desk,stage,source_key HAVING COUNT(*)>1) x",$desk,$day))."\n";
echo 'jobs_attempts_not_1='.(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $j WHERE desk=%s AND day=%s AND attempts<>1",$desk,$day))."\n";
echo 'distinct_workers='.(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(DISTINCT worker_id) FROM $j WHERE desk=%s AND day=%s",$desk,$day))."\n";
echo 'stale_leases='.(int)$wpdb->get_var("SELECT COUNT(*) FROM $j WHERE state='working' AND lease_until<NOW(3)")."\n";
echo 'locks_held='.(int)$wpdb->get_var("SELECT COUNT(*) FROM $lr WHERE expires_at>=NOW()")."\n";
echo 'open_reviews='.(int)$wpdb->get_var("SELECT COUNT(*) FROM $rv WHERE status='open'")."\n";
$d=bd_news_day_get($desk,$day);
if ($d) {
    echo "daylog=status:{$d['status']} quota:{$d['quota']} fetched:{$d['fetched']} dup_url:{$d['dup_url']} dup_text:{$d['dup_text']} unique:{$d['unique_items']} kept_local:{$d['kept_local']} from_nearby:{$d['from_nearby']} from_global:{$d['from_global']} over_quota:{$d['over_quota']} shortfall:{$d['shortfall']} published_stories:{$d['published_stories']} published_versions:{$d['published_versions']} languages:{$d['languages']}\n";
} else {
    echo "daylog=missing\n";
}
$first=(int)$wpdb->get_var($wpdb->prepare("SELECT wp_post_id FROM $dt WHERE desk=%s AND day=%s AND language<>'en' ORDER BY id ASC LIMIT 1",$desk,$day));
if ($first<=0) $first=(int)$wpdb->get_var($wpdb->prepare("SELECT wp_post_id FROM $dt WHERE desk=%s AND day=%s AND wp_post_id>0 ORDER BY id ASC LIMIT 1",$desk,$day));
if ($first>0) {
    $tr=bd_story_translations($first);
    echo 'sample_post='.$first.' translations='.count($tr).' langs='.implode(',',array_map(fn($x)=>$x['language'],$tr)).' group='.get_post_meta($first,'bd_story_group',true)."\n";
    foreach ($tr as $t) {
        $pid=(int)$t['id']; $url=bd_story_url($pid); $path=(string)wp_parse_url($url,PHP_URL_PATH); $res=bd_routes()->resolve($path);
        echo '  post='.$pid.' lang='.$t['language'].' edition='.get_post_meta($pid,'bd_edition',true).' section='.get_post_meta($pid,'bd_primary_section',true)
            .' path='.$path.' resolve='.($res['type']??'?').'/'.($res['edition']??'').'/'.($res['language']??'').'/'.($res['section']??'').'/'.($res['slug']??'')."\n";
    }
}
$bad=0;
foreach ((array)$wpdb->get_results($wpdb->prepare("SELECT wp_post_id,language FROM $dt WHERE desk=%s AND day=%s AND wp_post_id>0",$desk,$day),ARRAY_A) as $r) {
    $pid=(int)$r['wp_post_id'];
    if (get_post_type($pid)!=='bd_story' || get_post_status($pid)!=='publish') $bad++;
    if (get_post_meta($pid,'bd_edition',true)!==$desk) $bad++;
    if (get_post_meta($pid,'bd_language',true)!==$r['language']) $bad++;
    if (get_post_meta($pid,'bd_primary_section',true)==='' || get_post_meta($pid,'bd_story_group',true)==='' || get_post_meta($pid,'bd_lead',true)==='' || !is_array(get_post_meta($pid,'bd_blocks',true))) $bad++;
}
echo "meta_checks_bad=$bad\n";
