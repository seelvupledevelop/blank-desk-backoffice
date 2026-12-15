<?php
/** Donations and extra membership tiers. */
declare(strict_types=1);
defined('ABSPATH')||exit;

function bd_donation_tiers(): array {
    return get_option('bd_donation_tiers',['supporter'=>500,'patron'=>2000,'benefactor'=>10000]) ?: ['supporter'=>500,'patron'=>2000,'benefactor'=>10000];
}
function bd_donation_create(int $uid,int $amountCents,string $tier=''): array {
    if($amountCents<100) return ['error'=>'min_amount'];
    $all=get_option('bd_donations',[])?:[];
    $id=count($all)+1;
    $all[]=['id'=>$id,'user_id'=>$uid,'amount_cents'=>$amountCents,'tier'=>sanitize_key($tier),'at'=>time()];
    update_option('bd_donations',$all,false);
    bd_audit($uid,'donation:'.$id,'created','ok');
    return ['ok'=>true,'id'=>$id];
}
function bd_donations_for_user(int $uid): array {
    $out=[];
    foreach((get_option('bd_donations',[])?:[]) as $d){
        if(is_array($d) && (int)($d['user_id']??0)===$uid) $out[]=$d;
    }
    return $out;
}
function bd_donations_total(): int {
    $t=0;
    foreach((get_option('bd_donations',[])?:[]) as $d){ if(is_array($d)) $t+=(int)($d['amount_cents']??0); }
    return $t;
}