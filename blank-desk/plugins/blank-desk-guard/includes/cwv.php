<?php
/** Core Web Vitals monitoring and budget. */
declare(strict_types=1);
defined('ABSPATH')||exit;

function bd_cwv_budget(): array {
    return ['LCP'=>2500,'CLS'=>0.1,'INP'=>200,'FCP'=>1800];
}
function bd_cwv_record(string $metric,float $value): array {
    $metric=strtoupper(sanitize_text_field($metric));
    $budget=bd_cwv_budget();
    if(!isset($budget[$metric])) return ['error'=>'unknown_metric'];
    $threshold=(float)$budget[$metric];
    $status=$value<=$threshold?'pass':'fail';
    $log=get_option('bd_cwv_log',[])?:[]; if(!is_array($log)) $log=[];
    $log[]=['metric'=>$metric,'value'=>$value,'threshold'=>$threshold,'status'=>$status,'at'=>time()];
    if(count($log)>500) $log=array_slice($log,-500);
    update_option('bd_cwv_log',$log,false);
    return ['ok'=>true,'metric'=>$metric,'value'=>$value,'threshold'=>$threshold,'status'=>$status];
}
function bd_cwv_status(): array {
    $log=get_option('bd_cwv_log',[])?:[];
    $out=[];
    foreach(bd_cwv_budget() as $m=>$t){
        $vals=array_values(array_filter($log,fn($r)=>($r['metric']??'')===$m));
        $latest=$vals?end($vals):null;
        $out[$m]=['threshold'=>$t,'latest'=>$latest['value']??null,'status'=>$latest['status']??'unknown'];
    }
    return $out;
}