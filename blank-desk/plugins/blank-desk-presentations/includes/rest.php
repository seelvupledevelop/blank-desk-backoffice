<?php
/**
 * REST routes for presentation settings. Humans and Hermes use the same route.
 * GET  /blank-desk/v1/presentations?edition=global&language=en
 * POST /blank-desk/v1/presentations  {edition, language, settings:{...}}
 */
declare(strict_types=1);
defined('ABSPATH')||exit;

function bd_pres_can_edit(): bool {
    $u=get_current_user_id();
    if($u<1) return false;
    if(current_user_can('edit_posts')||current_user_can('manage_options')) return true;
    if(function_exists('bd_has_service') && bd_has_service($u)) return true;
    return false;
}

add_action('rest_api_init',function(): void {
    register_rest_route('blank-desk/v1','/presentations',[
        ['methods'=>'GET','callback'=>'bd_pres_rest_get','permission_callback'=>'bd_pres_can_edit'],
        ['methods'=>'POST','callback'=>'bd_pres_rest_save','permission_callback'=>'bd_pres_can_edit'],
    ]);
});

function bd_pres_rest_get(WP_REST_Request $r): array|WP_Error {
    $edition=sanitize_key((string)($r->get_param('edition')?:'global'));
    $language=sanitize_key((string)($r->get_param('language')?:''));
    $err=bd_pres_target_error($edition,$language);
    if($err!==null) return new WP_Error('bd_pres_'.$err,$err,['status'=>400]);
    return bd_pres_get_full($edition,$language);
}

function bd_pres_rest_save(WP_REST_Request $r): array|WP_Error {
    $d=$r->get_json_params();
    if(!is_array($d)) $d=$r->get_params();
    $edition=sanitize_key((string)($d['edition']??'global'));
    $language=sanitize_key((string)($d['language']??''));
    $settings=$d['settings']??$d;
    if(!is_array($settings)) return new WP_Error('bd_pres_bad_settings','settings required',['status'=>400]);
    $res=bd_pres_save($edition,$language,$settings,get_current_user_id());
    if(isset($res['error'])) return new WP_Error('bd_pres_'.$res['error'],(string)$res['error'],['status'=>400]);
    return $res;
}
