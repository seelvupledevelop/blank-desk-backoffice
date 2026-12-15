<?php
/** Newsletter A/B testing and send-time optimization (FU-023). */
declare(strict_types=1);
defined('ABSPATH') || exit;

function bd_nl_ab_table(): string { global $wpdb; return $wpdb->prefix.'bd_nl_ab'; }
function bd_nl_ab_install(): void {
    global $wpdb;
    if((string)get_option('bd_nl_ab_schema','')==='1') return;
    require_once ABSPATH.'wp-admin/includes/upgrade.php';
    $c=$wpdb->get_charset_collate();
    dbDelta("CREATE TABLE ".bd_nl_ab_table()." (id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT, campaign_id BIGINT NOT NULL, variant VARCHAR(8) NOT NULL, subject VARCHAR(191) NOT NULL DEFAULT '', body LONGTEXT NULL, sent INT NOT NULL DEFAULT 0, opens INT NOT NULL DEFAULT 0, clicks INT NOT NULL DEFAULT 0, created_at DATETIME NOT NULL, PRIMARY KEY (id), KEY campaign (campaign_id)) $c;");
    update_option('bd_nl_ab_schema','1',false);
}
add_action('plugins_loaded','bd_nl_ab_install',7);

function bd_nl_ab_add(int $campaignId,string $variant,string $subject,string $body): array {
    global $wpdb;
    $variant=sanitize_key($variant); if($variant==='') $variant='a';
    $wpdb->insert(bd_nl_ab_table(),['campaign_id'=>$campaignId,'variant'=>$variant,'subject'=>substr(sanitize_text_field($subject),0,191),'body'=>wp_kses_post($body),'sent'=>0,'opens'=>0,'clicks'=>0,'created_at'=>current_time('mysql',true)]);
    return ['ok'=>true,'id'=>(int)$wpdb->insert_id];
}
function bd_nl_ab_variants(int $campaignId): array {
    global $wpdb;
    return $wpdb->get_results($wpdb->prepare('SELECT * FROM '.bd_nl_ab_table().' WHERE campaign_id=%d ORDER BY id ASC',$campaignId),ARRAY_A)?:[];
}
function bd_nl_ab_record(int $variantId,string $metric,int $n=1): bool {
    global $wpdb;
    $metric=sanitize_key($metric);
    if(!in_array($metric,['sent','opens','clicks'],true)) return false;
    $col=$metric==='opens'?'opens':($metric==='clicks'?'clicks':'sent');
    return $wpdb->query($wpdb->prepare("UPDATE ".bd_nl_ab_table()." SET $col=$col+%d WHERE id=%d",max(1,$n),$variantId))!==false;
}
function bd_nl_ab_winner(int $campaignId): ?array {
    $vs=bd_nl_ab_variants($campaignId);
    if(count($vs)<2) return null;
    $best=null;
    foreach($vs as $v){
        $opens=(int)$v['opens']; $sent=max(1,(int)$v['sent']);
        $rate=$opens/$sent;
        if($best===null || $rate>$best['rate']) $best=['variant'=>$v,'rate'=>$rate];
    }
    return $best['variant']??null;
}