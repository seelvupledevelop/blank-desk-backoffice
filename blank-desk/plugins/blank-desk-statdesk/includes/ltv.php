<?php
/** LTV and churn reporting. */
declare(strict_types=1);
defined('ABSPATH')||exit;

function bd_ltv_for_user(int $uid): array {
    if($uid<=0) return ['ltv'=>0,'months'=>0];
    $plan=(string)get_user_meta($uid,'bd_plan',true);
    $prices=bd_billing_prices();
    $monthly=(int)($prices[$plan]??0);
    $started=(int)get_user_meta($uid,'bd_subscribed_at',true);
    if($started<=0) $started=time();
    $months=max(1,(int)floor((time()-$started)/ (30*DAY_IN_SECONDS))+1);
    return ['plan'=>$plan,'monthly_cents'=>$monthly,'months'=>$months,'ltv_cents'=>$monthly*$months];
}
function bd_churn_rate(int $days=30): array {
    global $wpdb;
    $since=gmdate('Y-m-d H:i:s',time()-$days*DAY_IN_SECONDS);
    $total=(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->users}"));
    $cancelled=(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->usermeta} WHERE meta_key='bd_subscription_status' AND meta_value='cancelled'"));
    $rate=$total>0?round($cancelled/$total*100,2):0;
    return ['window_days'=>$days,'total_users'=>$total,'cancelled'=>$cancelled,'churn_rate'=>$rate];
}