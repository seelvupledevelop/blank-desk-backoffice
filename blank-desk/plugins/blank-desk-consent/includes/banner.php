<?php
/**
 * Banner. Shows only when no choice exists for the current policy version.
 * Choice save goes through the REST route (POST /blank-desk/v1/consent)
 * so the banner needs no page reload and no admin form. Withdrawal link
 * is printed in the footer by the reopen URL.
 */
declare(strict_types=1);
defined('ABSPATH')||exit;

add_action('wp_footer',function(){
    if(is_admin()) return;
    if(bd_consent_read()!==[]){
        // Withdrawal link: shown when a choice exists.
        echo '<p style="text-align:center;font-size:12px"><a href="'.esc_url(bd_consent_reopen_url()).'">Change cookie choice</a></p>';
        return;
    }
    $s=bd_consent_settings();
    $boxes='';
    foreach(['statistics','ads','media'] as $cat){
        $key='text_'.$cat;
        $boxes.='<label style="display:block;margin:4px 0"><input type="checkbox" data-cat="'.$cat.'"> '.esc_html((string)$s[$key]).'</label>';
    }
    echo '<div id="bd-consent-banner" data-version="'.esc_attr((string)BD_CONSENT_POLICY_VERSION).'" style="position:fixed;left:12px;right:12px;bottom:12px;max-width:560px;background:#fff;border:1px solid #ccc;padding:16px;z-index:99999;font-family:sans-serif">'
        .'<h2 style="margin:0 0 8px;font-size:18px">'.esc_html((string)$s['banner_title']).'</h2>'
        .'<p style="margin:0 0 8px">'.esc_html((string)$s['banner_text']).'</p>'
        .'<div id="bd-consent-custom" style="display:none">'.$boxes.'</div>'
        .'<div style="display:flex;gap:8px;flex-wrap:wrap">'
        .'<button type="button" data-act="all">'.esc_html((string)$s['accept_all']).'</button>'
        .'<button type="button" data-act="none">'.esc_html((string)$s['reject_all']).'</button>'
        .'<button type="button" data-act="custom">'.esc_html((string)$s['customize']).'</button>'
        .'<button type="button" data-act="save" style="display:none">'.esc_html((string)$s['save']).'</button>'
        .'</div></div>';
    echo '<script>(function(){'
        .'var b=document.getElementById("bd-consent-banner");if(!b)return;'
        .'var c=document.getElementById("bd-consent-custom");'
        .'function save(cats){var v=parseInt(b.getAttribute("data-version")||"1",10);var val=encodeURIComponent(JSON.stringify({version:v,categories:cats,at:new Date().toISOString()}));document.cookie="bd_consent="+val+"; path=/; max-age=31536000; SameSite=Lax";fetch("/wp-json/blank-desk/v1/consent",{method:"POST",headers:{"Content-Type":"application/json"},body:JSON.stringify({categories:cats})}).then(function(){b.remove();});}'
        .'b.addEventListener("click",function(e){var a=e.target.getAttribute("data-act");if(!a)return;'
        .'if(a==="custom"){c.style.display=c.style.display==="none"?"block":"none";b.querySelector("[data-act=save]").style.display="inline";return;}'
        .'if(a==="save"){var cats={};c.querySelectorAll("input[type=checkbox]").forEach(function(i){cats[i.getAttribute("data-cat")]=i.checked;});save(cats);return;}'
        .'if(a==="all"){save({statistics:true,ads:true,media:true});}else{save({statistics:false,ads:false,media:false});}});'
        .'})();</script>';
},1);

/** REST route: save the visitor choice. Open by design; the payload is only booleans. */
add_action('rest_api_init',function(){
    register_rest_route('blank-desk/v1','/consent',[
        'methods'=>'POST',
        'callback'=>'bd_consent_api_save',
        'permission_callback'=>'__return_true',
    ]);
});

function bd_consent_api_save(WP_REST_Request $req) {
    global $wpdb;
    $in=$req->get_json_params()?:[];
    $cats=[];
    foreach(['statistics','ads','media'] as $cat) $cats[$cat]=!empty($in['categories'][$cat]);
    // Same write as bd_consent_save(), without setcookie: a REST call cannot
    // set the visitor cookie reliably, so the value is also returned.
    $data=['version'=>BD_CONSENT_POLICY_VERSION,'categories'=>$cats+['functional'=>true],'at'=>gmdate('c')];
    $wpdb->insert(bd_consent_table(),[
        'version'=>BD_CONSENT_POLICY_VERSION,
        'categories'=>wp_json_encode($data['categories']),
        'created_at'=>current_time('mysql'),
    ]);
    do_action('bd_consent_changed',$data['categories']);
    return new WP_REST_Response(['ok'=>true,'choice'=>$data],200);
}
