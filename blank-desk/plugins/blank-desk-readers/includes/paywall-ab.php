<?php
/** Paywall A/B: variants for wall copy and allowance. */
declare(strict_types=1);
defined('ABSPATH')||exit;

function bd_paywall_ab_variants(): array {
    $v=get_option('bd_paywall_ab_variants',[]);
    return is_array($v)?$v:[];
}
function bd_paywall_ab_set(array $variants): void {
    $clean=[];
    foreach($variants as $variant){
        if(!is_array($variant)) continue;
        $clean[]=['copy'=>sanitize_text_field((string)($variant['copy']??'')),'allowance'=>max(6,min(10,(int)($variant['allowance']??8)))];
    }
    update_option('bd_paywall_ab_variants',$clean);
}
function bd_paywall_ab_pick(int $uid=0): array {
    $variants=bd_paywall_ab_variants();
    if(!$variants) return ['copy'=>(string)get_option('bd_wall_copy','Subscribe to read the full story.'),'allowance'=>bd_metered_allowance()];
    $idx=$uid>0 ? (abs(crc32((string)$uid)) % count($variants)) : (abs(crc32((string)($_SERVER['REMOTE_ADDR']??''))) % count($variants));
    return $variants[$idx];
}
function bd_paywall_ab_record(int $variantIndex,string $outcome): void {
    $key='bd_paywall_ab_stats';
    $v=get_option($key,[])?:[]; if(!is_array($v)) $v=[];
    $i=(string)$variantIndex;
    if(!isset($v[$i])) $v[$i]=['views'=>0,'conversions'=>0];
    if($outcome==='view') $v[$i]['views']++;
    if($outcome==='conversion') $v[$i]['conversions']++;
    update_option($key,$v,false);
}