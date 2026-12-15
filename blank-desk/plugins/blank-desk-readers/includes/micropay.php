<?php
/** Micropayments: pay-per-article via Stripe Payment Links. */
declare(strict_types=1);
defined('ABSPATH')||exit;

function bd_micropay_price_cents(): int { return (int)get_option('bd_micropay_price_cents',200); }
function bd_micropay_set_price(int $cents): void { if($cents<50) $cents=50; update_option('bd_micropay_price_cents',$cents); }

function bd_micropay_links(): array { $v=get_option('bd_micropay_links',[]); return is_array($v)?$v:[]; }

function bd_micropay_create_link(int $storyId): array {
    if($storyId<=0) return ['error'=>'no_story'];
    $c=bd_stripe_config();
    if(($c['secret_key']??'')==='') return ['error'=>'not_configured'];
    $amount=bd_micropay_price_cents();
    $res=bd_stripe_api_post('payment_links',['line_items[0][price_data][currency]'=>$c['currency'],'line_items[0][price_data][unit_amount]'=>$amount,'line_items[0][price_data][product_data][name]'=>'Article: '.get_the_title($storyId),'line_items[0][quantity]'=>1,'metadata[story_id]'=>(string)$storyId]);
    $url=(string)($res['url']??'');
    if($url==='') return ['error'=>'api_failed'];
    $links=bd_micropay_links(); $links[$storyId]=$url; update_option('bd_micropay_links',$links,false);
    bd_audit(0,'micropay:'.$storyId,'link_created','ok');
    return ['ok'=>true,'url'=>$url,'amount'=>$amount];
}

function bd_micropay_link_for(int $storyId): string {
    $links=bd_micropay_links();
    return (string)($links[$storyId]??'');
}

/** Grant one-time read access to a story for a user (after payment). */
function bd_micropay_grants(): array { $v=get_option('bd_micropay_grants',[]); return is_array($v)?$v:[]; }
function bd_micropay_grant(int $uid,int $storyId): void {
    if($uid<=0||$storyId<=0) return;
    $g=bd_micropay_grants();
    $key=$uid.':'.$storyId;
    $g[$key]=time();
    update_option('bd_micropay_grants',$g,false);
    bd_audit($uid,'micropay:'.$storyId,'granted','ok');
}
function bd_micropay_has_access(int $uid,int $storyId): bool {
    if($uid<=0) return false;
    $g=bd_micropay_grants();
    return isset($g[$uid.':'.$storyId]);
}

function bd_micropay_can_read(int $uid,int $storyId): bool {
    if(bd_is_paid($uid)) return true;
    return bd_micropay_has_access($uid,$storyId);
}

add_action('rest_api_init',function(){
    register_rest_route('blank-desk/v1','billing/micropay/link',[
        ['methods'=>'POST','callback'=>function(WP_REST_Request $r){ return bd_micropay_create_link((int)$r->get_param('story_id')); },'permission_callback'=>function(){ return is_user_logged_in(); }],
    ]);
    register_rest_route('blank-desk/v1','billing/micropay/grant',[
        ['methods'=>'POST','callback'=>function(WP_REST_Request $r){ bd_micropay_grant(get_current_user_id(),(int)$r->get_param('story_id')); return ['ok'=>true]; },'permission_callback'=>function(){ return current_user_can('manage_options'); }],
    ]);
});