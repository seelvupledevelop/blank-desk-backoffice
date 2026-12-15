<?php
/** Crowdfunding for investigations. */
declare(strict_types=1);
defined('ABSPATH')||exit;

function bd_crowdfund_campaigns(): array { $v=get_option('bd_crowdfund',[]); return is_array($v)?$v:[]; }
function bd_crowdfund_create(string $title,int $goalCents,string $description=''): array {
    $title=sanitize_text_field($title);
    if($title==='') return ['error'=>'no_title'];
    if($goalCents<10000) return ['error'=>'min_goal'];
    $all=bd_crowdfund_campaigns();
    $id=count($all)+1;
    $all[]=['id'=>$id,'title'=>$title,'goal_cents'=>$goalCents,'raised_cents'=>0,'description'=>sanitize_textarea_field($description),'status'=>'open','created_at'=>time(),'pledges'=>[]];
    update_option('bd_crowdfund',$all,false);
    bd_audit(get_current_user_id(),'crowdfund:'.$id,'created','ok');
    return ['ok'=>true,'id'=>$id];
}
function bd_crowdfund_pledge(int $campaignId,int $uid,int $amountCents): array {
    $all=bd_crowdfund_campaigns();
    foreach($all as $i=>$c){
        if((int)($c['id']??0)!==$campaignId) continue;
        if(($c['status']??'')!=='open') return ['error'=>'closed'];
        $all[$i]['raised_cents']+=(int)$amountCents;
        $all[$i]['pledges'][]=['user_id'=>$uid,'amount_cents'=>$amountCents,'at'=>time()];
        update_option('bd_crowdfund',$all,false);
        bd_audit($uid,'crowdfund:'.$campaignId,'pledge','ok');
        return ['ok'=>true,'raised'=>$all[$i]['raised_cents'],'goal'=>$all[$i]['goal_cents']];
    }
    return ['error'=>'not_found'];
}