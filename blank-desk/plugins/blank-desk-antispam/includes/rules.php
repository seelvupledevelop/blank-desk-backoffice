<?php
/**
 * Settings, allow and block lists, IP hashing, rate limiting and audit.
 */
declare(strict_types=1);
defined('ABSPATH')||exit;

function bd_spam_lower(string $text): string {
    return function_exists('mb_strtolower')?mb_strtolower($text,'UTF-8'):strtolower($text);
}

function bd_spam_truncate(string $text,int $length): string {
    if(function_exists('mb_strlen')&&function_exists('mb_substr')){
        return mb_strlen($text,'UTF-8')>$length?mb_substr($text,0,$length,'UTF-8'):$text;
    }
    return strlen($text)>$length?substr($text,0,$length):$text;
}

function bd_spam_utc_now(): string {
    return gmdate('Y-m-d H:i:s');
}

function bd_spam_default_settings(): array {
    return [
        'enabled'=>true,
        'protect_comments'=>true,
        'protect_forms'=>true,
        'mode'=>'live',
        'spam_threshold'=>0.90,
        'hold_threshold'=>0.70,
        'rate_limit'=>8,
        'rate_window'=>600,
        'retention_days'=>30,
    ];
}

/** Clamp and normalise one settings array. */
function bd_spam_normalise_settings(array $s): array {
    $d=bd_spam_default_settings();
    $s=array_merge($d,$s);
    $s['enabled']=(bool)$s['enabled'];
    $s['protect_comments']=(bool)$s['protect_comments'];
    $s['protect_forms']=(bool)$s['protect_forms'];
    $s['mode']=in_array($s['mode'],['live','test'],true)?(string)$s['mode']:'live';
    $spam=(float)$s['spam_threshold']; if($spam<0.50||$spam>0.999) $spam=0.90;
    $hold=(float)$s['hold_threshold']; if($hold<0.10||$hold>0.99) $hold=0.70;
    if($hold>=$spam) $hold=max(0.10,round($spam-0.10,2));
    $s['spam_threshold']=round($spam,3);
    $s['hold_threshold']=round($hold,3);
    $s['rate_limit']=max(0,min(1000,(int)$s['rate_limit']));
    $s['rate_window']=max(60,min(86400,(int)$s['rate_window']));
    $s['retention_days']=max(1,min(3650,(int)$s['retention_days']));
    return $s;
}

function bd_spam_settings(): array {
    $saved=get_option('bd_spam_settings',[]);
    if(!is_array($saved)) $saved=[];
    return bd_spam_normalise_settings($saved);
}

/** Save settings from the admin form. Missing checkboxes mean off. */
function bd_spam_save_settings(array $input): array {
    $clean=bd_spam_normalise_settings([
        'enabled'=>!empty($input['enabled']),
        'protect_comments'=>!empty($input['protect_comments']),
        'protect_forms'=>!empty($input['protect_forms']),
        'mode'=>(string)($input['mode']??'live'),
        'spam_threshold'=>(float)($input['spam_threshold']??0.90),
        'hold_threshold'=>(float)($input['hold_threshold']??0.70),
        'rate_limit'=>(int)($input['rate_limit']??8),
        'rate_window'=>(int)($input['rate_window']??600),
        'retention_days'=>(int)($input['retention_days']??30),
    ]);
    update_option('bd_spam_settings',$clean,false);
    return $clean;
}

/** Create settings, lists, salt and stats once. Existing values are kept. */
function bd_spam_install_defaults(): void {
    if(get_option('bd_spam_settings',null)===null) update_option('bd_spam_settings',bd_spam_default_settings(),false);
    bd_spam_salt();
    foreach(['blocklist','allowlist'] as $kind){
        if(get_option('bd_spam_'.$kind,null)===null) update_option('bd_spam_'.$kind,['email'=>[],'domain'=>[],'keyword'=>[],'ip'=>[]],false);
    }
    if(get_option('bd_spam_stats',null)===null){
        update_option('bd_spam_stats',['checked'=>0,'spam'=>0,'hold'=>0,'ham'=>0,'blocked'=>0,'learned_spam'=>0,'learned_ham'=>0,'since'=>gmdate('Y-m-d H:i:s')],false);
    }
}

function bd_spam_salt(): string {
    $salt=(string)get_option('bd_spam_salt','');
    if($salt===''){
        try{ $salt=bin2hex(random_bytes(32)); }catch(Throwable $e){ $salt=hash('sha256',wp_salt('auth').'bd-spam'); }
        update_option('bd_spam_salt',$salt,false);
    }
    return $salt;
}

/** One-way keyed hash of an IP address. Raw IPs are never stored. */
function bd_spam_ip_hash(string $ip): string {
    $ip=trim($ip);
    if($ip==='') return '';
    $packed=@inet_pton($ip);
    $normal=$packed!==false?bin2hex($packed):strtolower($ip);
    return hash_hmac('sha256',$normal,bd_spam_salt());
}

function bd_spam_email_domain(string $email): string {
    $email=bd_spam_lower(trim($email));
    $pos=strrpos($email,'@');
    return $pos===false?'':trim(substr($email,$pos+1));
}

/** Parse a textarea into clean, lower-case entries. IP entries are hashed. */
function bd_spam_sanitize_list(string $type,string $raw): array {
    $out=[];
    foreach(preg_split('/\r\n|\r|\n/',$raw)?:[] as $line){
        $v=trim((string)$line);
        if($v==='') continue;
        if($type==='email'){
            $v=bd_spam_lower($v);
            if(str_starts_with($v,'@')){
                $dom=substr($v,1);
                if(!preg_match('/^[a-z0-9]([a-z0-9.-]*[a-z0-9])?\.[a-z]{2,}$/',$dom)) continue;
            } elseif(!is_email($v)) continue;
            $out[]=$v;
        } elseif($type==='domain'){
            $v=bd_spam_lower($v);
            $v=preg_replace('/^(\*\.|@)/','',$v)?:'';
            if($v===''||!preg_match('/^[a-z0-9]([a-z0-9.-]*[a-z0-9])?\.[a-z]{2,}$/',$v)) continue;
            $out[]=$v;
        } elseif($type==='keyword'){
            $v=bd_spam_lower($v);
            if($v==='') continue;
            $out[]=bd_spam_truncate($v,100);
        } elseif($type==='ip'){
            if(filter_var($v,FILTER_VALIDATE_IP)===false) continue;
            $out[]=bd_spam_ip_hash($v);
        } else continue;
        $out=array_values(array_unique($out));
    }
    return $out;
}

function bd_spam_list_valid_kind(string $kind): bool {
    return in_array($kind,['blocklist','allowlist'],true);
}

function bd_spam_list_valid_type(string $type): bool {
    return in_array($type,['email','domain','keyword','ip'],true);
}

function bd_spam_list(string $kind,string $type): array {
    if(!bd_spam_list_valid_kind($kind)||!bd_spam_list_valid_type($type)) return [];
    $all=get_option('bd_spam_'.$kind,[]);
    if(!is_array($all)) $all=[];
    $list=$all[$type]??[];
    return is_array($list)?array_values(array_map('strval',$list)):[];
}

function bd_spam_lists_all(string $kind): array {
    $out=[];
    foreach(['email','domain','keyword','ip'] as $type) $out[$type]=bd_spam_list($kind,$type);
    return $out;
}

function bd_spam_save_list(string $kind,string $type,string $raw): array {
    if(!bd_spam_list_valid_kind($kind)||!bd_spam_list_valid_type($type)) return [];
    $clean=bd_spam_sanitize_list($type,$raw);
    $all=get_option('bd_spam_'.$kind,[]);
    if(!is_array($all)) $all=[];
    $all[$type]=$clean;
    update_option('bd_spam_'.$kind,$all,false);
    return $clean;
}

/** Add entries to a list without removing existing entries. */
function bd_spam_add_to_list(string $kind,string $type,string $raw): array {
    if(!bd_spam_list_valid_kind($kind)||!bd_spam_list_valid_type($type)) return [];
    $new=array_merge(bd_spam_list($kind,$type),bd_spam_sanitize_list($type,$raw));
    $new=array_values(array_unique($new));
    $all=get_option('bd_spam_'.$kind,[]);
    if(!is_array($all)) $all=[];
    $all[$type]=$new;
    update_option('bd_spam_'.$kind,$all,false);
    return $new;
}

function bd_spam_rate_key(string $ipHash): string {
    return 'bd_spam_rl_'.substr($ipHash,0,24);
}

function bd_spam_rate_count(string $ipHash): int {
    if($ipHash==='') return 0;
    return (int)get_transient(bd_spam_rate_key($ipHash));
}

/** Count this request. Returns true when the limit is already reached. */
function bd_spam_rate_hit(string $ipHash,int $limit,int $window): bool {
    if($limit<1||$ipHash==='') return false;
    $key=bd_spam_rate_key($ipHash);
    $count=(int)get_transient($key);
    if($count>=$limit) return true;
    set_transient($key,$count+1,max(1,$window));
    return false;
}

function bd_spam_rate_reset(string $ipHash): void {
    if($ipHash!=='') delete_transient(bd_spam_rate_key($ipHash));
}

/** Write one audit row when the Blank Desk audit service is present. */
function bd_spam_audit(string $target,string $action,string $outcome='ok'): void {
    if(function_exists('bd_audit')) bd_audit(get_current_user_id(),$target,$action,$outcome);
}
