<?php
/** Referral program: a reader invites another reader. */
declare(strict_types=1);
defined('ABSPATH')||exit;

function bd_referral_code(int $uid): string {
    if($uid<=0) return '';
    $code=(string)get_user_meta($uid,'bd_referral_code',true);
    if($code===''){
        $code='REF-'.strtoupper(bin2hex(random_bytes(4)));
        update_user_meta($uid,'bd_referral_code',$code);
    }
    return $code;
}

function bd_referral_link(int $uid): string {
    if($uid<=0) return '';
    return add_query_arg('bd_ref',bd_referral_code($uid),home_url('/'));
}

function bd_referral_by_code(string $code): int {
    $code=trim($code);
    if($code==='') return 0;
    global $wpdb;
    $uid=(int)$wpdb->get_var($wpdb->prepare("SELECT user_id FROM {$wpdb->usermeta} WHERE meta_key='bd_referral_code' AND meta_value=%s",$code));
    return $uid>0?$uid:0;
}

function bd_referral_extend_access(int $uid,int $days): void {
    if($uid<=0||$days<1) return;
    if(function_exists('bd_apply_entitlement')) bd_apply_entitlement($uid,'digital','active','', 'referral_credit');
    $until=gmdate('Y-m-d H:i:s',time()+$days*86400);
    update_user_meta($uid,'bd_access_until',$until);
    update_user_meta($uid,'bd_referral_credit_applied',1);
    if(function_exists('bd_audit')) bd_audit($uid,'reader:'.$uid,'referral:credit','days '.$days);
}

function bd_referral_redeem(string $code,int $newUid): array {
    if($newUid<=0) return ['error'=>'no_user'];
    $inviter=bd_referral_by_code($code);
    if($inviter<=0) return ['error'=>'bad_code'];
    if($inviter===$newUid) return ['error'=>'self_referral'];
    if((int)get_user_meta($newUid,'bd_referred_by',true)>0) return ['error'=>'already_referred'];
    update_user_meta($newUid,'bd_referred_by',$inviter);
    update_user_meta($newUid,'bd_referral_code_used',$code);
    // credit: count referrals for inviter
    $count=(int)get_user_meta($inviter,'bd_referral_count',true)+1;
    update_user_meta($inviter,'bd_referral_count',$count);
    // reward fulfillment: grant a free month to both sides
    $reward_days=(int)get_option('bd_referral_reward_days',30);
    if($reward_days<1) $reward_days=30;
    $inv_credit=(int)get_user_meta($inviter,'bd_referral_credit_days',true)+$reward_days;
    $ive_credit=(int)get_user_meta($newUid,'bd_referral_credit_days',true)+$reward_days;
    update_user_meta($inviter,'bd_referral_credit_days',$inv_credit);
    update_user_meta($newUid,'bd_referral_credit_days',$ive_credit);
    // wire credit into entitlement/billing path: extend paid access
    bd_referral_extend_access($inviter,$reward_days);
    bd_referral_extend_access($newUid,$reward_days);
    bd_audit($inviter,'reader:'.$inviter,'referral:invited','ok');
    bd_audit($newUid,'reader:'.$newUid,'referral:joined','ok');
    return ['ok'=>true,'inviter'=>$inviter,'count'=>$count,'reward_days'=>$reward_days,'inviter_credit'=>$inv_credit,'invitee_credit'=>$ive_credit];
}

function bd_referral_stats(int $uid): array {
    if($uid<=0) return ['code'=>'','count'=>0,'link'=>''];
    return ['code'=>bd_referral_code($uid),'count'=>(int)get_user_meta($uid,'bd_referral_count',true),'link'=>bd_referral_link($uid)];
}