<?php
/** First-click-free: let crawlers and first N reads see the full story. */
declare(strict_types=1);
defined('ABSPATH')||exit;

function bd_fcf_enabled(): bool { return (bool)get_option('bd_fcf_enabled',true); }
function bd_fcf_count(): int {
    $v=(int)get_option('bd_fcf_count',3);
    if($v<1) $v=1; if($v>10) $v=10;
    return $v;
}
function bd_fcf_is_crawler(): bool {
    $ua=(string)($_SERVER['HTTP_USER_AGENT']??'');
    $bots=['Googlebot','Bingbot','Slurp','DuckDuckBot','Baiduspider','YandexBot','facebookexternalhit','Twitterbot'];
    foreach($bots as $b) if(stripos($ua,$b)!==false) return true;
    return false;
}

function bd_fcf_reads(int $uid=0): array {
    if($uid>0){
        $v=get_user_meta($uid,'bd_fcf_reads',true);
        return is_array($v)?$v:[];
    }
    $ip=preg_replace('/[^0-9a-f:.]/','', (string)($_SERVER['REMOTE_ADDR']??''));
    $v=get_transient('bd_fcf_ip_'.md5($ip));
    return is_array($v)?$v:[];
}
function bd_fcf_record(int $uid=0,int $storyId=0): void {
    if($storyId<=0) return;
    if($uid>0){
        $reads=bd_fcf_reads($uid);
        if(!in_array($storyId,$reads,true)) $reads[]=$storyId;
        update_user_meta($uid,'bd_fcf_reads',$reads);
    } else {
        $ip=preg_replace('/[^0-9a-f:.]/','', (string)($_SERVER['REMOTE_ADDR']??''));
        $reads=bd_fcf_reads(0);
        if(!in_array($storyId,$reads,true)) $reads[]=$storyId;
        set_transient('bd_fcf_ip_'.md5($ip),$reads, DAY_IN_SECONDS);
    }
}
function bd_fcf_can_read(int $uid=0,int $storyId=0): bool {
    if(!bd_fcf_enabled()) return false;
    if(bd_fcf_is_crawler()) return true;
    $reads=bd_fcf_reads($uid);
    if(in_array($storyId,$reads,true)) return true;
    return count($reads) < bd_fcf_count();
}

// Admin save.
add_action('admin_post_bd_fcf_save',function(){
    if(!current_user_can('manage_options')) wp_die('Denied',403);
    check_admin_referer('bd_fcf_save');
    update_option('bd_fcf_enabled', isset($_POST['bd_fcf_enabled'])?1:0);
    $v=(int)($_POST['bd_fcf_count']??3);
    if($v<1) $v=1; if($v>10) $v=10;
    update_option('bd_fcf_count',$v);
    wp_safe_redirect(admin_url('admin.php?page=bd-readers&bd_msg=fcf_saved'));
    exit;
});

// Default options.
add_action('init',function(){
    if(get_option('bd_fcf_enabled')===false) add_option('bd_fcf_enabled',true);
    if(get_option('bd_fcf_count')===false) add_option('bd_fcf_count',3);
});