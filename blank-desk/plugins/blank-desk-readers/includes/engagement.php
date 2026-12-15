<?php
/** Engagement signals: win-back, churn, send-time, digest, personal feed, recommendations. */
declare(strict_types=1);
defined('ABSPATH')||exit;

// win-back
function bd_winback_inactive_days(): int { $v=(int)get_option('bd_winback_inactive_days',30); return $v<1?1:($v>365?365:$v); }
function bd_winback_max_sends(): int { $v=(int)get_option('bd_winback_max_sends',3); return $v<1?1:($v>10?10:$v); }
function bd_winback_candidates(int $limit=50): array {
    global $wpdb;
    $days=bd_winback_inactive_days();
    $cut=gmdate('Y-m-d H:i:s',time()-$days*86400);
    $rows=$wpdb->get_results($wpdb->prepare("SELECT u.ID,u.user_email FROM {$wpdb->users} u LEFT JOIN {$wpdb->usermeta} m ON m.user_id=u.ID AND m.meta_key='bd_last_read_at' WHERE (m.meta_value IS NULL OR m.meta_value<%s) LIMIT %d",$cut,$limit),ARRAY_A);
    return is_array($rows)?$rows:[];
}
function bd_winback_queue(int $limit=10): int {
    $n=0;
    foreach(bd_winback_candidates($limit) as $r){
        if(function_exists('bd_queue_job')){ bd_queue_job('mail','winback_'.(int)$r['ID'],['to'=>$r['user_email']]); $n++; }
    }
    if(function_exists('bd_audit')) bd_audit(0,'engagement','winback queued','count '.$n);
    return $n;
}

// churn
function bd_churn_threshold(): float { $v=(float)get_option('bd_churn_threshold',0.7); return max(0,min(1,$v)); }
function bd_churn_lookback(): int { $v=(int)get_option('bd_churn_lookback_days',30); return $v<1?1:($v>90?90:$v); }
function bd_churn_score(int $uid): float {
    $last=(int)get_user_meta($uid,'bd_last_read_at',true);
    $days=$last>0?floor((time()-$last)/86400):bd_churn_lookback();
    return round(min(1,$days/bd_churn_lookback()),2);
}
function bd_churn_at_risk(int $limit=50): array {
    $users=get_users(['role'=>'subscriber','number'=>$limit]);
    $out=[];
    foreach($users as $u){ $s=bd_churn_score((int)$u->ID); if($s>=bd_churn_threshold()) $out[]=['uid'=>(int)$u->ID,'score'=>$s]; }
    return $out;
}

// send-time
function bd_sendtime_default_hour(): int { $v=(int)get_option('bd_sendtime_default_hour',8); return max(0,min(23,$v)); }
function bd_sendtime_min_opens(): int { $v=(int)get_option('bd_sendtime_min_opens',5); return $v<1?1:($v>50?50:$v); }
function bd_sendtime_best_hour(int $uid): int { $h=(int)get_user_meta($uid,'bd_best_send_hour',true); return $h>=0 && $h<=23 ? $h : bd_sendtime_default_hour(); }
function bd_sendtime_set(int $uid,int $hour): void { if($hour<0||$hour>23) return; update_user_meta($uid,'bd_best_send_hour',$hour); }

// digest
function bd_digest_frequency(): string { $v=(string)get_option('bd_digest_frequency','weekly'); return in_array($v,['daily','weekly'],true)?$v:'weekly'; }
function bd_digest_max_items(): int { $v=(int)get_option('bd_digest_max_items',8); return $v<1?1:($v>20?20:$v); }
function bd_digest_build(int $uid): array {
    $items=bd_personal_feed($uid);
    $items=array_slice($items,0,bd_digest_max_items());
    if(function_exists('bd_audit')) bd_audit($uid,'engagement','digest built','items '.count($items));
    return $items;
}

// personal feed
function bd_personal_items(): int { $v=(int)get_option('bd_personal_items',12); return $v<1?1:($v>50?50:$v); }
function bd_personal_recency_weight(): float { $v=(float)get_option('bd_personal_recency_weight',0.4); return max(0,min(1,$v)); }
function bd_personal_feed(int $uid=0): array {
    if($uid<=0) $uid=get_current_user_id();
    $q=new WP_Query(['post_type'=>'bd_story','posts_per_page'=>bd_personal_items(),'orderby'=>'date','order'=>'DESC']);
    return $q->posts;
}

// reco
function bd_reco_min_reads(): int { $v=(int)get_option('bd_reco_min_reads',3); return $v<1?1:($v>20?20:$v); }
function bd_reco_max_items(): int { $v=(int)get_option('bd_reco_max_items',6); return $v<1?1:($v>20?20:$v); }
function bd_reco_for(int $uid=0): array {
    if($uid<=0) $uid=get_current_user_id();
    $reads=get_user_meta($uid,'bd_read_history',true);
    if(!is_array($reads)||count($reads)<bd_reco_min_reads()) return [];
    $q=new WP_Query(['post_type'=>'bd_story','posts_per_page'=>bd_reco_max_items(),'orderby'=>'rand']);
    return $q->posts;
}