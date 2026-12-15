<?php
/**
 * REST routes for StatDesk:
 *   POST /blank-desk/v1/statdesk/hit    public beacon; refuses without statistics consent
 *   GET  /blank-desk/v1/statdesk        admin only; map and heatmap totals
 */
declare(strict_types=1);
defined('ABSPATH')||exit;

add_action('rest_api_init',function(){
    register_rest_route('blank-desk/v1','/statdesk/hit',[
        'methods'=>'POST',
        'callback'=>'bd_statdesk_api_hit',
        'permission_callback'=>'__return_true',
    ]);
    register_rest_route('blank-desk/v1','/statdesk',[
        'methods'=>'GET',
        'callback'=>'bd_statdesk_api_totals',
        'permission_callback'=>function(){ return current_user_can('manage_options'); },
    ]);
});

/** Beacon hit. Consent is checked here too, not only in the page output. */
function bd_statdesk_api_hit(WP_REST_Request $req) {
    if(!bd_statdesk_consent_ok()) return new WP_REST_Response(['ok'=>false,'error'=>'consent_required'],403);
    $in=$req->get_json_params();
    if(!is_array($in)) $in=[];
    $nonce=(string)($in['nonce']??'');
    if($nonce!==''&&!wp_verify_nonce($nonce,'bd_statdesk_hit')) return new WP_REST_Response(['ok'=>false,'error'=>'bad_nonce'],403);
    $desk=(string)($in['desk']??'');
    $language=(string)($in['language']??'');
    // Desk must exist in the editions registry, else it is stored empty.
    $eds=get_option('bd_editions',[]);
    if ($desk!=='' && is_array($eds)) {
        $codes=array_map(fn($e)=>(string)($e['code']??''),$eds);
        if(!in_array($desk,$codes,true)) $desk='';
    }
    $country=bd_statdesk_country_from_request();
    $ok=bd_statdesk_record($country,$desk,$language);
    return new WP_REST_Response(['ok'=>$ok,'recorded'=>$ok],200);
}

/** Admin totals for the map, tables and heatmap. Default window: 7 days. */
function bd_statdesk_api_totals(WP_REST_Request $req) {
    $to=(string)($req->get_param('to')?:current_time('Y-m-d'));
    $from=(string)($req->get_param('from')?:gmdate('Y-m-d',strtotime($to.' 00:00:00 UTC')-6*86400));
    $desk=(string)($req->get_param('desk')?:'');
    $totals=bd_statdesk_totals($from,$to,$desk);
    $totals['top_stories']=bd_statdesk_top_stories($from,$to,10);
    return new WP_REST_Response($totals,200);
}
