<?php
/** Magic-link (passwordless) login. */
declare(strict_types=1);
defined('ABSPATH')||exit;

function bd_magic_link_issue(string $email): array {
    $email=sanitize_email($email);
    if(!is_email($email)) return ['error'=>'bad_email'];
    $u=get_user_by('email',$email);
    if(!$u) return ['error'=>'no_user'];
    $token=bin2hex(random_bytes(24));
    $hash=hash('sha256',$token);
    $rows=get_option('bd_magic_links',[])?:[];
    $rows[$hash]=['user_id'=>$u->ID,'email'=>$email,'expires'=>time()+900,'used'=>false];
    update_option('bd_magic_links',$rows,false);
    $link=add_query_arg(['bd_magic'=>$token],home_url('/account/'));
    bd_audit($u->ID,'reader:'.$u->ID,'magic_link:issued','ok');
    return ['ok'=>true,'token'=>$token,'link'=>$link,'expires'=>$rows[$hash]['expires']];
}

function bd_magic_link_verify(string $token): array {
    $token=trim($token);
    if($token==='') return ['error'=>'no_token'];
    $hash=hash('sha256',$token);
    $rows=get_option('bd_magic_links',[])?:[];
    $row=$rows[$hash]??null;
    if(!is_array($row)) return ['error'=>'not_found'];
    if(!empty($row['used'])) return ['error'=>'used'];
    if((int)($row['expires']??0)<time()) return ['error'=>'expired'];
    $uid=(int)($row['user_id']??0);
    if($uid<=0||!get_userdata($uid)) return ['error'=>'no_user'];
    $rows[$hash]['used']=true;
    update_option('bd_magic_links',$rows,false);
    wp_set_current_user($uid);
    bd_audit($uid,'reader:'.$uid,'magic_link:verified','ok');
    return ['ok'=>true,'user_id'=>$uid];
}