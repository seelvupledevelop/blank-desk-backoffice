<?php
/** Push notification preferences per desk. */
declare(strict_types=1);
defined('ABSPATH')||exit;

function bd_push_prefs(int $uid): array {
    if($uid<=0) return [];
    $v=get_user_meta($uid,'bd_push_prefs',true);
    return is_array($v)?$v:[];
}
function bd_push_prefs_set(int $uid,array $desks): array {
    if($uid<=0) return ['error'=>'no_user'];
    $clean=array_values(array_filter(array_map('sanitize_key',$desks)));
    update_user_meta($uid,'bd_push_prefs',$clean);
    bd_audit($uid,'reader:'.$uid,'push_prefs:saved','ok');
    return ['ok'=>true,'desks'=>$clean];
}
function bd_push_opted_in(int $uid,string $desk): bool {
    $prefs=bd_push_prefs($uid);
    return in_array(sanitize_key($desk),$prefs,true);
}