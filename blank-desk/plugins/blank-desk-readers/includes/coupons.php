<?php
/** Coupons: promo codes for checkout. */
declare(strict_types=1);
defined('ABSPATH')||exit;

function bd_coupon_create(string $code,float $percent=0,float $amount=0,int $maxUses=0,int $expiresDays=30): int {
    $code=strtoupper(trim($code));
    if($code==='') return 0;
    $opts=get_option('bd_coupons',[]);
    if(!is_array($opts)) $opts=[];
    $opts[$code]=['percent'=>$percent,'amount'=>$amount,'uses'=>0,'max_uses'=>$maxUses,'expires'=>time()+$expiresDays*86400];
    update_option('bd_coupons',$opts);
    if(function_exists('bd_audit')) bd_audit(0,'coupon','created',$code);
    return 1;
}
function bd_coupon_valid(string $code): bool {
    $code=strtoupper(trim($code));
    $opts=get_option('bd_coupons',[]);
    if(!is_array($opts)||!isset($opts[$code])) return false;
    $c=$opts[$code];
    if(!empty($c['expires']) && time()>(int)$c['expires']) return false;
    if(!empty($c['max_uses']) && (int)$c['uses']>=(int)$c['max_uses']) return false;
    return true;
}
function bd_coupon_apply(string $code,float $price): float {
    if(!bd_coupon_valid($code)) return $price;
    $opts=get_option('bd_coupons',[]);
    $c=$opts[strtoupper(trim($code))];
    if((float)$c['percent']>0) $price=$price*(1-(float)$c['percent']/100);
    if((float)$c['amount']>0) $price=max(0,$price-(float)$c['amount']);
    return round($price,2);
}
function bd_coupon_redeem(string $code): bool {
    $code=strtoupper(trim($code));
    $opts=get_option('bd_coupons',[]);
    if(!is_array($opts)||!isset($opts[$code])) return false;
    $opts[$code]['uses']=(int)$opts[$code]['uses']+1;
    update_option('bd_coupons',$opts);
    return true;
}