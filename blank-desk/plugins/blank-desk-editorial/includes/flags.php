<?php
/** Feature flags. */
declare(strict_types=1);
defined('ABSPATH')||exit;

function bd_flags(): array { $v=get_option('bd_feature_flags',[]); return is_array($v)?$v:[]; }
function bd_flag_set(string $name,array $cfg): void {
    $f=bd_flags(); $f[$name]=$cfg; update_option('bd_feature_flags',$f);
}
function bd_flag(string $name): bool {
    $f=bd_flags();
    if(!isset($f[$name])) return false;
    $cfg=$f[$name];
    if(!empty($cfg['enabled']) && $cfg['enabled']===false) return false;
    $pct=(int)($cfg['percent']??100);
    if($pct>=100) return true;
    if($pct<=0) return false;
    $allow=(array)($cfg['allow']??[]);
    $uid=get_current_user_id();
    if($uid>0 && in_array($uid,$allow,true)) return true;
    $bucket=abs(crc32($name.':'.$uid))%100;
    return $bucket < $pct;
}