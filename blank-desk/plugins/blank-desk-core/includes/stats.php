<?php
/**
 * Server-side view counts for stories (BD-608). Owned by the core plugin.
 *
 * Valid statistics, by this file's rules:
 *   - counted on the server, in a `wp_footer` run of a single published `bd_story`
 *   - one row per story per day: `views` goes up by one for each counted view
 *   - no cookie, no IP, no user agent, no user id, no session id
 *   - a preview, a feed, a REST call, a 404, a draft and an editor's own look are not counted
 *   - 90-day retention: a row older than 90 days is removed
 *
 * Read side: `GET /blank-desk/v1/stats` in the automation plugin, admin only.
 */
declare(strict_types=1);
defined('ABSPATH')||exit;

const BD_STATS_RETENTION_DAYS=90;

function bd_stats_table(): string {
    global $wpdb;
    return $wpdb->prefix.'bd_stats';
}

/** Create the table. Safe to call on every load: dbDelta only adds what is missing. */
function bd_stats_install(): void {
    global $wpdb;
    if((string)get_option('bd_stats_schema','')==='1') return;
    require_once ABSPATH.'wp-admin/includes/upgrade.php';
    $charset=$wpdb->get_charset_collate();
    $table=bd_stats_table();
    dbDelta("CREATE TABLE {$table} (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        story_id BIGINT NOT NULL,
        desk VARCHAR(64) NOT NULL DEFAULT '',
        language VARCHAR(16) NOT NULL DEFAULT '',
        day DATE NOT NULL,
        views BIGINT UNSIGNED NOT NULL DEFAULT 0,
        PRIMARY KEY (id),
        UNIQUE KEY story_day (story_id,day),
        KEY desk_day (desk,day),
        KEY language_day (language,day),
        KEY day_end (day)
    ) {$charset};");
    update_option('bd_stats_schema','1',false);
}
add_action('init','bd_stats_install',5);

/** Add one view for a story today. Returns true when a row was written or moved. */
function bd_stats_record(int $storyId, ?string $day=null): bool {
    global $wpdb;
    if($storyId<=0) return false;
    $table=bd_stats_table();
    $day=$day??current_time('Y-m-d');
    $desk=(string)get_post_meta($storyId,'bd_edition',true);
    $lang=(string)get_post_meta($storyId,'bd_language',true);
    // Data collection level gates how much we store. Without the consent plugin,
    // keep the previous full behaviour so installs without consent still work.
    if(function_exists('bd_data_level_includes')){
        if(!bd_data_level_includes('desk')) $desk='';
        if(!bd_data_level_includes('language')) $lang='';
    }
    $done=$wpdb->query($wpdb->prepare(
        "INSERT INTO {$table} (story_id,desk,language,day,views) VALUES (%d,%s,%s,%s,1)
         ON DUPLICATE KEY UPDATE views=views+1",
        $storyId,$desk,$lang,$day
    ));
    return $done!==false;
}

/** Views for one story today, or for a day you name. */
function bd_stats_views(int $storyId, ?string $day=null): int {
    global $wpdb;
    $table=bd_stats_table();
    $day=$day??current_time('Y-m-d');
    return (int)$wpdb->get_var($wpdb->prepare("SELECT views FROM {$table} WHERE story_id=%d AND day=%s",$storyId,$day));
}

/** Totals for a window: by story, by desk, by language, plus the grand total. */
function bd_stats_totals(string $from, string $to): array {
    global $wpdb;
    $table=bd_stats_table();
    $rows=$wpdb->get_results($wpdb->prepare(
        "SELECT story_id, desk, language, SUM(views) AS views FROM {$table}
         WHERE day >= %s AND day <= %s GROUP BY story_id, desk, language ORDER BY views DESC",
        $from,$to
    ),ARRAY_A)?:[];
    $stories=[];$desks=[];$langs=[];$total=0;
    foreach($rows as $r){
        $v=(int)$r['views']; $total+=$v;
        $stories[]=['story_id'=>(int)$r['story_id'],'desk'=>(string)$r['desk'],'language'=>(string)$r['language'],'views'=>$v];
        $desks[(string)$r['desk']]=($desks[(string)$r['desk']]??0)+$v;
        $langs[(string)$r['language']]=($langs[(string)$r['language']]??0)+$v;
    }
    arsort($desks); arsort($langs);
    return ['from'=>$from,'to'=>$to,'total'=>$total,'stories'=>$stories,'desks'=>$desks,'languages'=>$langs];
}

/** Delete all collected stats rows (used on policy change). */
function bd_stats_purge_all(): void {
    global $wpdb;
    $wpdb->query('TRUNCATE TABLE '.bd_stats_table());
}

/** Trim stored stats to the given data level. */
function bd_stats_trim_to_level(string $level): void {
    global $wpdb;
    $t=bd_stats_table();
    if($level==='minimal') {
        $wpdb->query("UPDATE {$t} SET desk='', language=''");
    }
}

/** Remove rows older than the retention window. Returns the deleted count. */
function bd_stats_purge_old(?string $today=null): int {
    global $wpdb;
    $today=$today??current_time('Y-m-d');
    $days=function_exists('bd_retention_days')?bd_retention_days():BD_STATS_RETENTION_DAYS;
    $cut=gmdate('Y-m-d',strtotime($today.' 00:00:00 UTC') - $days*86400);
    return (int)$wpdb->query($wpdb->prepare('DELETE FROM '.bd_stats_table().' WHERE day < %s',$cut));
}

/**
 * Count one view. Runs on wp_footer of a single story, because the desk article render includes the
 * theme's single template. Anything that is not a real reader's first look at a published story is skipped.
 */
function bd_stats_maybe_count(): void {
    if(!function_exists('is_singular')||!is_singular('bd_story')) return;
    if(is_admin()||wp_doing_ajax()||is_feed()||is_404()||is_preview()||is_customize_preview()) return;
    if(defined('REST_REQUEST')&&REST_REQUEST) return;
    if(defined('WP_CLI')&&WP_CLI) return;
    $id=(int)get_queried_object_id();
    if($id<=0||get_post_status($id)!=='publish') return;
    // A signed-in editor checking the page is not a reader. A subscriber or a guest is.
    if(is_user_logged_in()&&current_user_can('edit_post',$id)) return;
    bd_stats_record($id);
    $last=(string)get_option('bd_stats_last_purge','');
    if($last!==current_time('Y-m-d')){ bd_stats_purge_old(); update_option('bd_stats_last_purge',current_time('Y-m-d'),false); }
}
add_action('wp_footer','bd_stats_maybe_count',1);
