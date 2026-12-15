<?php
/** Reader analytics and conversion tracking (FU-022). */
declare(strict_types=1);
defined('ABSPATH') || exit;

function bd_conversion_table(): string { global $wpdb; return $wpdb->prefix.'bd_conversions'; }
function bd_conversion_install(): void {
    global $wpdb;
    if((string)get_option('bd_conversion_schema','')==='1') return;
    require_once ABSPATH.'wp-admin/includes/upgrade.php';
    $charset=$wpdb->get_charset_collate(); $t=bd_conversion_table();
    dbDelta("CREATE TABLE $t (id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT, type VARCHAR(32) NOT NULL, story_id BIGINT NOT NULL DEFAULT 0, referrer VARCHAR(512) NOT NULL DEFAULT '', user_id BIGINT NOT NULL DEFAULT 0, created_at DATETIME NOT NULL, PRIMARY KEY (id), KEY type_day (type,created_at), KEY story (story_id)) $charset;");
    update_option('bd_conversion_schema','1',false);
}
add_action('plugins_loaded','bd_conversion_install',7);

function bd_conversion_record(string $type,int $storyId=0,string $referrer='',int $uid=0): int {
    global $wpdb;
    $type=sanitize_key($type); if($type==='') return 0;
    $ok=$wpdb->insert(bd_conversion_table(),[
        'type'=>$type,'story_id'=>$storyId,'referrer'=>substr(sanitize_text_field($referrer),0,512),
        'user_id'=>$uid>0?$uid:get_current_user_id(),'created_at'=>current_time('mysql',true),
    ]);
    return $ok?(int)$wpdb->insert_id:0;
}
function bd_conversion_report(int $days=30): array {
    global $wpdb;
    $since=gmdate('Y-m-d H:i:s',time()-max(1,$days)*86400);
    $rows=$wpdb->get_results($wpdb->prepare("SELECT type, COUNT(*) AS n FROM ".bd_conversion_table()." WHERE created_at >= %s GROUP BY type ORDER BY n DESC",$since),ARRAY_A)?:[];
    $out=[]; foreach($rows as $r) $out[(string)$r['type']]=(int)$r['n'];
    return $out;
}
function bd_conversion_by_story(int $storyId,int $days=30): int {
    global $wpdb;
    $since=gmdate('Y-m-d H:i:s',time()-max(1,$days)*86400);
    return (int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM ".bd_conversion_table()." WHERE story_id=%d AND created_at >= %s",$storyId,$since));
}