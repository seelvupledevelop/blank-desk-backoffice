<?php
/**
 * Automatic data retention. One daily job, one policy, one audit row per run.
 * Defaults: audit 180 days, finished jobs 30 days, unconfirmed newsletter 7 days,
 * verified privacy request records 30 days, inactive account anonymisation off (0).
 */
declare(strict_types=1);
defined('ABSPATH')||exit;

use EclecticEdition\BlankDesk\Retention;

function bd_retention_policy(): array { return Retention::policy((array)get_option('bd_retention',[])); }

// The daily run comes from bd_cron_run (real cron), not WP-Cron. No event is scheduled.

function bd_retention_run(?array $policy=null): array { // called once a day by bd_cron_run, or by the admin screen
    global $wpdb;
    $policy=Retention::policy($policy??(array)get_option('bd_retention',[]));
    $now=time(); $cut=fn(int $d)=>gmdate('Y-m-d H:i:s',$now-$d*86400);
    $out=['audit'=>0,'jobs'=>0,'newsletter'=>0,'privacy_requests'=>0,'anonymized'=>0,'manual_expired'=>0];

    if($policy['audit_days']>0){ $out['audit']=(int)$wpdb->query($wpdb->prepare("DELETE FROM {$wpdb->prefix}bd_audit WHERE created_at < %s",$cut($policy['audit_days']))); }
    if($policy['jobs_days']>0){ $out['jobs']=(int)$wpdb->query($wpdb->prepare("DELETE FROM {$wpdb->prefix}bd_jobs WHERE status IN ('done','failed') AND created_at < %s",$cut($policy['jobs_days']))); }
    if($policy['newsletter_unconfirmed_days']>0){ $out['newsletter']=(int)$wpdb->query($wpdb->prepare("DELETE FROM {$wpdb->prefix}bd_newsletter WHERE status='pending' AND created_at < %s",$cut($policy['newsletter_unconfirmed_days']))); }

    if($policy['privacy_requests_days']>0){
        $reqs=get_option('bd_privacy_requests',[])?:[]; $keep=[];
        foreach($reqs as $email=>$r){ if((int)($r['at']??0) >= $now-$policy['privacy_requests_days']*86400) $keep[$email]=$r; else $out['privacy_requests']++; }
        if($out['privacy_requests']>0) update_option('bd_privacy_requests',$keep,false);
    }

    if($policy['inactive_anonymize_days']>0){
        $cutoff=$cut($policy['inactive_anonymize_days']);
        $users=get_users(['role'=>'subscriber','number'=>500,'meta_query'=>[['key'=>'bd_last_login','value'=>$cutoff,'compare'=>'<','type'=>'DATE']]]);
        foreach($users as $u){
            $status=(string)get_user_meta($u->ID,'bd_subscription_status',true);
            if($status==='active') continue; // never touch a paying reader
            $plain=strtolower($u->user_email); $anon=Retention::anonymizeEmail($u->ID);
            wp_update_user(['ID'=>$u->ID,'user_email'=>$anon,'display_name'=>Retention::anonymizedName($u->ID)]);
            // The plain address must not survive in the newsletter row or the
            // consent record either.
            $wpdb->update("{$wpdb->prefix}bd_newsletter",['email'=>$anon],['email'=>$plain]);
            $wpdb->update("{$wpdb->prefix}bd_consent",['email'=>$anon],['email'=>$plain]);
            // Anonymise across the remaining surfaces that carry the reader address or id.
            if($wpdb->get_var("SHOW TABLES LIKE '{$wpdb->prefix}bd_activity'")==="{$wpdb->prefix}bd_activity") $wpdb->update("{$wpdb->prefix}bd_activity",['user_id'=>0],['user_id'=>$u->ID]);
            if($wpdb->get_var("SHOW TABLES LIKE '{$wpdb->prefix}bd_mail_log'")==="{$wpdb->prefix}bd_mail_log") $wpdb->update("{$wpdb->prefix}bd_mail_log",['to_address'=>$anon],['to_address'=>$plain]);
            if($wpdb->get_var("SHOW TABLES LIKE '{$wpdb->prefix}bd_memberships'")==="{$wpdb->prefix}bd_memberships") $wpdb->delete("{$wpdb->prefix}bd_memberships",['user_id'=>$u->ID]);
            foreach(['bd_prefs','bd_saved'] as $k) delete_user_meta($u->ID,$k);
            if(function_exists('bd_vote_forget_user')) bd_vote_forget_user($u->ID);
            $out['anonymized']++;
        }
    }
    if(function_exists('bd_manual_entitlements_expire')) $out['manual_expired']=bd_manual_entitlements_expire();
    update_option('bd_retention_last_run',['at'=>current_time('mysql'),'counts'=>$out],false);
    bd_audit(0,'retention','run','ok');
    return $out;
}

add_action('admin_post_bd_retention_save',function(){
    check_admin_referer('bd_retention_save');
    if(!current_user_can('manage_options')) wp_die('Denied',403);
    update_option('bd_retention',Retention::policy((array)($_POST['bd_retention']??[])),false);
    wp_safe_redirect(admin_url('admin.php?page=bd-retention&bd=policy_saved')); exit;
});
add_action('admin_post_bd_retention_now',function(){
    check_admin_referer('bd_retention_now');
    if(!current_user_can('manage_options')) wp_die('Denied',403);
    bd_retention_run();
    wp_safe_redirect(admin_url('admin.php?page=bd-retention&bd=ran')); exit;
});
