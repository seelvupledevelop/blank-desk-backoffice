<?php
/** Gift subscriptions: a reader buys access for another reader. */
declare(strict_types=1);
defined('ABSPATH')||exit;

function bd_gifts(): array { $v=get_option('bd_gifts',[]); return is_array($v)?$v:[]; }
function bd_gift_save(array $all): void { update_option('bd_gifts',$all,false); }

function bd_gift_create(int $buyerUid,string $plan,string $recipientEmail='',string $message=''): array {
    if($buyerUid<=0) return ['error'=>'no_buyer'];
    $plan=sanitize_key($plan);
    if($plan==='') return ['error'=>'no_plan'];
    $code='GIFT-'.strtoupper(bin2hex(random_bytes(4))).'-'.strtoupper(bin2hex(random_bytes(4)));
    $all=bd_gifts();
    $all[$code]=[
        'buyer'=>$buyerUid,'plan'=>$plan,'recipient_email'=>sanitize_email($recipientEmail),
        'message'=>sanitize_textarea_field($message),'status'=>'pending','created_at'=>time(),'redeemed_by'=>0,'redeemed_at'=>0,
    ];
    bd_gift_save($all);
    bd_audit($buyerUid,'gift:'.$code,'created','ok');
    return ['ok'=>true,'code'=>$code,'plan'=>$plan];
}

function bd_gift_lookup(string $code): ?array {
    $code=trim($code);
    $all=bd_gifts();
    return isset($all[$code]) && is_array($all[$code]) ? $all[$code] : null;
}

function bd_gift_redeem(string $code,int $uid): array {
    if($uid<=0) return ['error'=>'no_user'];
    $code=trim($code);
    $all=bd_gifts();
    if(!isset($all[$code])||!is_array($all[$code])) return ['error'=>'not_found'];
    $g=$all[$code];
    if(($g['status']??'')!=='pending') return ['error'=>'already_redeemed'];
    $plan=(string)($g['plan']??'');
    if($plan==='') return ['error'=>'no_plan'];
    bd_apply_entitlement($uid,$plan,'active','','gift');
    $all[$code]['status']='redeemed';
    $all[$code]['redeemed_by']=$uid;
    $all[$code]['redeemed_at']=time();
    bd_gift_save($all);
    bd_audit($uid,'gift:'.$code,'redeemed','ok');
    return ['ok'=>true,'plan'=>$plan];
}

function bd_gift_list_for_buyer(int $uid): array {
    $out=[];
    foreach(bd_gifts() as $code=>$g){
        if(is_array($g) && (int)($g['buyer']??0)===$uid) $out[$code]=$g;
    }
    return $out;
}

add_action('rest_api_init',function(){
    register_rest_route('blank-desk/v1','billing/gift',[
        ['methods'=>'POST','callback'=>function(WP_REST_Request $r){
            return bd_gift_create(get_current_user_id(),(string)$r->get_param('plan'),(string)$r->get_param('recipient_email'),(string)$r->get_param('message'));
        },'permission_callback'=>function(){return is_user_logged_in();}],
    ]);
    register_rest_route('blank-desk/v1','billing/gift/redeem',[
        ['methods'=>'POST','callback'=>function(WP_REST_Request $r){
            return bd_gift_redeem((string)$r->get_param('code'),get_current_user_id());
        },'permission_callback'=>function(){return is_user_logged_in();}],
    ]);
});