<?php
/**
 * Reader preferences: theme (1 traditional, 2 light, 3 dark), language, edition, local/Global mix.
 * Stored in the browser cookie bd_prefs so the choice is recalled on every request,
 * and mirrored to user meta when the reader is logged in.
 */
declare(strict_types=1);
defined('ABSPATH')||exit;

use EclecticEdition\BlankDesk\Prefs;

function bd_prefs_get(): array {
    $raw=isset($_COOKIE[Prefs::COOKIE])?(string)wp_unslash($_COOKIE[Prefs::COOKIE]):null; // WordPress slashes request data
    if($raw!==null && $raw!=='') return Prefs::decode($raw);
    $uid=get_current_user_id();
    if($uid){
        $saved=get_user_meta($uid,'bd_prefs',true);
        if(is_array($saved)&&$saved){ $p=Prefs::sanitize($saved); bd_prefs_cookie($p); return $p; }
    }
    return Prefs::DEFAULT;
}
function bd_prefs_for_user(int $uid): array {
    $saved=get_user_meta($uid,'bd_prefs',true);
    return is_array($saved)&&$saved?Prefs::sanitize($saved):Prefs::DEFAULT;
}
function bd_prefs_cookie(array $prefs): void {
    $p=Prefs::sanitize($prefs);
    $_COOKIE[Prefs::COOKIE]=Prefs::encode($p); // server-side reads see it at once, even after output
    if(headers_sent()) return;
    setcookie(Prefs::COOKIE,Prefs::encode($p),[
        'expires'=>time()+365*86400,
        'path'=>defined('COOKIEPATH')&&COOKIEPATH?COOKIEPATH:'/',
        'domain'=>defined('COOKIE_DOMAIN')&&COOKIE_DOMAIN?COOKIE_DOMAIN:'',
        'secure'=>is_ssl(),
        'httponly'=>false, // the reader may read its own preference cookie in the browser
        'samesite'=>'Lax',
    ]);
}
function bd_prefs_save(array $prefs,int $uid=0): array {
    $p=Prefs::sanitize($prefs);
    bd_prefs_cookie($p);
    if($uid) update_user_meta($uid,'bd_prefs',$p);
    return $p;
}
// Theme and language reach the page without a theme edit.
add_filter('body_class',function($classes){ $p=bd_prefs_get(); $classes[]='bd-theme-'.(int)$p['theme']; if($p['language']!=='') $classes[]='bd-lang-'.$p['language']; return $classes; });
add_filter('language_attributes',function($out){ $p=bd_prefs_get(); if($p['language']!=='') return preg_replace('/lang="[^"]*"/','lang="'.esc_attr($p['language']).'"',$out) ?: $out; return $out; });
add_action('wp_head',function(){ $p=bd_prefs_get(); $colors=['1'=>['bg'=>'#fbf7ef','fg'=>'#1d1d1b','accent'=>'#8a1c1c'],'2'=>['bg'=>'#ffffff','fg'=>'#191919','accent'=>'#0b5cad'],'3'=>['bg'=>'#121212','fg'=>'#ececec','accent'=>'#f0c040']];
 $c=$colors[$p['theme']]??$colors['1'];
 echo '<style id="bd-prefs">body.bd-theme-1,body.bd-theme-2,body.bd-theme-3{--bd-bg:'.esc_attr($c['bg']).';--bd-fg:'.esc_attr($c['fg']).';--bd-accent:'.esc_attr($c['accent']).'}body.bd-theme-1,body.bd-theme-2,body.bd-theme-3{background:var(--bd-bg);color:var(--bd-fg)}.bd-prefs-note{font-size:.85em;opacity:.75}</style>'."\n"; },30);
// Preference form handler (dashboard).
function bd_handle_prefs(): void {
    check_admin_referer('bd_prefs');
    $p=bd_prefs_save(['theme'=>$_POST['bd_theme']??'1','language'=>$_POST['bd_language']??'','edition'=>$_POST['bd_edition']??'','mix'=>$_POST['bd_mix']??'balanced'],get_current_user_id());
    bd_audit(get_current_user_id(),'reader:'.get_current_user_id(),'prefs:'.$p['theme'],'ok');
    wp_safe_redirect(add_query_arg('bd_msg','prefs_saved',bd_account_url('dashboard')));
    exit;
}
add_action('admin_post_bd_prefs','bd_handle_prefs');
add_action('admin_post_nopriv_bd_prefs','bd_handle_prefs');
