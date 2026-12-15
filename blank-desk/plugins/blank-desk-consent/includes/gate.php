<?php
/**
 * Script gate. The banner forbids nothing by itself. This file is the part
 * that keeps scripts out: every ad network script, every YouTube embed and
 * every statistics script must pass the gate before it is printed.
 *
 * Providers on this desk and their category:
 *   ads networks (blank-desk-ads) ...... ads. The ad selector takes a consent
 *                                        flag; the caller passes
 *                                        bd_consent_allows('ads').
 *   YouTube embeds (blank-desk-media) .. media. The embed takes a consent flag;
 *                                        the caller passes bd_consent_allows('media').
 *   server-side view counts (core) .... statistics. No cookie is stored, the
 *                                        flag is logged for the privacy review.
 *   login, MFA, reader prefs .......... functional. Always on.
 *
 * Scripts are printed through bd_consent_gate(), or not printed at all.
 */
declare(strict_types=1);
defined('ABSPATH')||exit;

/** Print scripts for one category only when the visitor allowed it. */
function bd_consent_gate(string $category,string $html): string {
    return bd_consent_allows($category)?$html:'';
}

/** Statistics gate flag for the privacy review. */
function bd_consent_statistics_on(): bool { return bd_consent_allows('statistics'); }

/**
 * Does the current data collection level include this feature?
 *   minimal  : country + day only
 *   standard : + desk + language
 *   full     : + hour heatmap
 * Unknown features are off unless the level is 'full'.
 */
function bd_data_level_includes(string $feature): bool {
    $level=function_exists('bd_data_level')?bd_data_level():BD_CONSENT_DATA_LEVEL_DEFAULT;
    $map=[
        'country'=>true,
        'day'=>true,
        'desk'=>['standard','full'],
        'language'=>['standard','full'],
        'hour'=>['full'],
    ];
    if(!isset($map[$feature])) return $level==='full';
    $rule=$map[$feature];
    if($rule===true) return true;
    return in_array($level,$rule,true);
}

/** Withdrawal: one link closes the choice and re-opens the banner. */
function bd_consent_reopen_url(): string {
    return add_query_arg('bd_consent','reopen',home_url('/'));
}
add_action('init',function(){
    if(isset($_GET['bd_consent'])&&$_GET['bd_consent']==='reopen'){
        setcookie(BD_CONSENT_COOKIE,'',['expires'=>time()-DAY_IN_SECONDS,'path'=>'/','secure'=>is_ssl(),'samesite'=>'Lax']);
    }
},1);
