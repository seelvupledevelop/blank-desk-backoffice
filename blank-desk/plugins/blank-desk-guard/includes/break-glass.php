<?php
/**
 * Break-glass: regain admin access behind a one-time link.
 * The operator mints a token with shell access (wp eval), which proves
 * control of the server. The link works once, within 15 minutes, and every
 * step is audited in bd_audit. See the runbook "Break-glass and lockout".
 */
declare(strict_types=1);
defined('ABSPATH')||exit;

/** Mint a token for a user. Shell-only by design: you need server access. */
function bd_break_glass_mint(int $uid, int $minutes=15): string {
    if(get_userdata($uid)===false) return '';
    $token=wp_generate_password(48,false);
    update_user_meta($uid,'bd_break_glass',['hash'=>wp_hash($token,'auth'),'expires'=>time()+max(1,$minutes)*60]);
    bd_audit(0,"breakglass:$uid",'minted','ok');
    return get_rest_url(null,'blank-desk/v1/break-glass').'?t='.$token;
}
/** Redeem a token: signs the user in, clears the token, audits the use. */
function bd_break_glass_redeem(string $token): array {
    global $wpdb;
    $hash=wp_hash($token,'auth');
    $rows=$wpdb->get_results("SELECT user_id, meta_value FROM {$wpdb->usermeta} WHERE meta_key='bd_break_glass'",ARRAY_A)?:[];
    foreach($rows as $r){
        $m=maybe_unserialize($r['meta_value']);
        if(!is_array($m)) continue;
        if(!hash_equals((string)($m['hash']??''),$hash)) continue;
        if((int)($m['expires']??0)<time()){
            delete_user_meta((int)$r['user_id'],'bd_break_glass');
            return ['error'=>'expired'];
        }
        $uid=(int)$r['user_id'];
        delete_user_meta($uid,'bd_break_glass');
        bd_audit($uid,"breakglass:$uid",'used','ok');
        wp_set_current_user($uid);
        wp_set_auth_cookie($uid,true);
        return ['ok'=>true,'user'=>$uid];
    }
    bd_audit(0,'breakglass','bad_token','refused');
    return ['error'=>'bad_token'];
}
add_action('rest_api_init',function(){
    register_rest_route('blank-desk/v1','/break-glass',[
        'methods'=>'GET',
        'permission_callback'=>'__return_true',
        'callback'=>function($req){
            $token=(string)$req->get_param('t');
            if($token==='') return new WP_Error('blank','A token is required.',['status'=>401]);
            $r=bd_break_glass_redeem($token);
            if(isset($r['error'])) return new WP_Error('blank','The link is not valid or has expired.',['status'=>410]);
            wp_safe_redirect(admin_url()); exit;
        },
    ]);
});
