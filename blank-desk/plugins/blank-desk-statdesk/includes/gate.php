<?php
/**
 * Consent gate and beacon. The heatmap request runs only when the visitor
 * allowed the statistics category. Without that choice the footer prints
 * nothing: no script tag, no REST URL, and the endpoint refuses the write.
 * The consent gate is blank-desk-consent: bd_consent_allows('statistics').
 */
declare(strict_types=1);
defined('ABSPATH')||exit;

/** Desk and language for the current page view. Story meta first, then URL segments. */
function bd_statdesk_context(): array {
    $desk=''; $lang='';
    if(function_exists('is_singular')&&is_singular('bd_story')){
        $id=(int)get_queried_object_id();
        if($id>0){ $desk=(string)get_post_meta($id,'bd_edition',true); $lang=(string)get_post_meta($id,'bd_language',true); }
    }
    if($desk===''&&isset($_SERVER['REQUEST_URI'])){
        $path=(string)parse_url((string)$_SERVER['REQUEST_URI'],PHP_URL_PATH);
        $parts=array_values(array_filter(explode('/',trim($path,'/'))));
        $eds=function_exists('bd_routes')?get_option('bd_editions',[]):get_option('bd_editions',[]);
        if(is_array($eds)){
            foreach($eds as $e){
                if(!is_array($e)||empty($e['segment'])) continue;
                if(isset($parts[0])&&strcasecmp((string)$parts[0],(string)$e['segment'])===0){
                    $desk=(string)($e['code']??'');
                    if(isset($parts[1])&&!empty($e['languages'])&&is_array($e['languages'])){
                        foreach($e['languages'] as $code=>$l){
                            if(isset($l['segment'])&&strcasecmp((string)$parts[1],(string)$l['segment'])===0){ $lang=(string)$code; break; }
                        }
                    }
                    if($lang===''&&!empty($e['primary_language'])) $lang=(string)$e['primary_language'];
                    break;
                }
            }
        }
    }
    return [sanitize_key($desk),preg_replace('/[^a-z]/','',strtolower($lang))??''];
}

/** Print the gated beacon script. Without statistics consent nothing is printed. */
add_action('wp_footer',function(){
    if(is_admin()||is_feed()||(defined('REST_REQUEST')&&REST_REQUEST)||(defined('WP_CLI')&&WP_CLI)) return;
    if(function_exists('is_preview')&&is_preview()) return;
    if(function_exists('is_404')&&is_404()) return;
    [$desk,$lang]=bd_statdesk_context();
    $endpoint=esc_url_raw(rest_url('blank-desk/v1/statdesk/hit'));
    $nonce=wp_create_nonce('bd_statdesk_hit');
    $tag='<script id="bd-statdesk-hit" src="'.esc_url(plugins_url('assets/statdesk.js',BD_STATDESK_FILE)).'?ver='.rawurlencode(BD_STATDESK_VERSION).'"'
        .' data-endpoint="'.esc_attr($endpoint).'"'
        .' data-nonce="'.esc_attr($nonce).'"'
        .' data-desk="'.esc_attr($desk).'"'
        .' data-language="'.esc_attr($lang).'" defer></script>';
    if(function_exists('bd_consent_gate')) $tag=bd_consent_gate('statistics',$tag);
    elseif(!bd_statdesk_consent_ok()) $tag='';
    echo $tag;
},5);
