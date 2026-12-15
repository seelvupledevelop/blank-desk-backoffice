<?php
/** Funnel analytics. */
declare(strict_types=1);
defined('ABSPATH')||exit;

function bd_funnel_steps(): array {
    $v=get_option('bd_funnel_steps',['signup','verify','subscribe','pay']);
    return is_array($v)?$v:['signup','verify','subscribe','pay'];
}
function bd_funnel_window(): int { $v=(int)get_option('bd_funnel_window_days',30); return $v<1?1:($v>90?90:$v); }
function bd_funnel_record(string $step,int $uid=0): void {
    if($uid<=0) $uid=get_current_user_id();
    $log=get_option('bd_funnel_log',[]);
    if(!is_array($log)) $log=[];
    $log[]=['step'=>$step,'uid'=>$uid,'t'=>time()];
    // keep last 5000
    if(count($log)>5000) $log=array_slice($log,-5000);
    update_option('bd_funnel_log',$log);
}
function bd_funnel_counts(): array {
    $log=get_option('bd_funnel_log',[]);
    $out=[]; foreach(bd_funnel_steps() as $s) $out[$s]=0;
    if(!is_array($log)) return $out;
    $cut=time()-bd_funnel_window()*86400;
    foreach($log as $r){ if(($r['t']??0)<$cut) continue; $s=$r['step']??''; if(isset($out[$s])) $out[$s]++; }
    return $out;
}