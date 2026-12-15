<?php
/** Security headers: CSP, HSTS, X-Frame-Options, etc. (FU-021). */
declare(strict_types=1);
defined('ABSPATH') || exit;

function bd_security_headers_list(): array {
    return [
        'X-Frame-Options' => 'SAMEORIGIN',
        'X-Content-Type-Options' => 'nosniff',
        'Referrer-Policy' => 'strict-origin-when-cross-origin',
        'Permissions-Policy' => 'camera=(), microphone=(), geolocation=()',
        'Strict-Transport-Security' => 'max-age=31536000; includeSubDomains',
        'Content-Security-Policy' => "default-src 'self'; img-src 'self' data: https:; style-src 'self' 'unsafe-inline'; script-src 'self' 'unsafe-inline'; frame-ancestors 'self'",
    ];
}
add_action('send_headers',function(){
    if(is_admin()) return;
    if(headers_sent()) return;
    foreach(bd_security_headers_list() as $k=>$v){
        if($k==='Strict-Transport-Security' && (!is_ssl() && !(defined('FORCE_SSL_ADMIN')&&FORCE_SSL_ADMIN))) {
            // still send on http for test environments? send anyway for verification
        }
        header($k.': '.$v, true);
    }
});