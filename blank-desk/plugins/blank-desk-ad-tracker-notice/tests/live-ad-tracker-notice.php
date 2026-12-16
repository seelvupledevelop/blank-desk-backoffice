<?php
/**
 * Live checks for Blank Desk Ad & Tracker Notice. Run:
 * wp eval-file wp-content/plugins/blank-desk-ad-tracker-notice/tests/live-ad-tracker-notice.php --allow-root
 *
 * The suite restores every option and filter it touches.
 */
defined('ABSPATH')||exit;
$GLOBALS['bdatn_ok']=0; $GLOBALS['bdatn_fail']=0;
function bdatn_check(string $name,bool $cond,string $detail=''): void {
    $GLOBALS[$cond?'bdatn_ok':'bdatn_fail']++;
    echo ($cond?'PASS':'FAIL').' '.$name.($detail!==''?' - '.$detail:'')."\n";
}

bdatn_check('plugin active',function_exists('bd_atn_status'));
$status=bd_atn_status();
bdatn_check('status shape',isset($status['advert_block'],$status['tracker'],$status['warn']));
bdatn_check('advert block detected on',!empty($status['advert_block']['enabled']),'detail='.(string)$status['advert_block']['detail']);
bdatn_check('tracker detected on',!empty($status['tracker']['enabled']),'detail='.(string)$status['tracker']['detail']);
bdatn_check('warning on when either is on',$status['warn']===true);
bdatn_check('notice assets exist',is_readable(BD_ATN_DIR.'assets/notice.css')&&is_readable(BD_ATN_DIR.'assets/notice.js')&&is_readable(BD_ATN_DIR.'assets/img/chrome.svg')&&is_readable(BD_ATN_DIR.'assets/img/privacy-badger.png')&&is_readable(BD_ATN_DIR.'assets/img/ghostery.svg'));
$content=bd_atn_content_html($status,false,false);
bdatn_check('short notice wording is kept',str_contains($content,'Ads and tracking on this site')&&str_contains($content,'This site uses the following:')&&str_contains($content,'<details class="bd-atn__more"'));
bdatn_check('how-to is expandable',str_contains($content,'How to limit ads and tracking')&&str_contains($content,'<summary>'));
$help=bd_atn_help_html();
bdatn_check('Chrome steps and shortcuts are present',str_contains($help,'Block third-party cookies')&&str_contains($help,'Block ads on sites that show intrusive or misleading ads')&&str_contains($help,'chrome://settings/cookies')&&str_contains($help,'chrome://settings/content/ads'));
bdatn_check('add-on advice is present',str_contains($help,'Privacy Badger')&&str_contains($help,'By EFF')&&str_contains($help,'Ghostery')&&str_contains($help,'By Ghostery GmbH')&&str_contains($help,'chromewebstore.google.com'));

// Switch the Advert block off in the option and check the result.
$offBefore=get_option('change_blocks_off',null);
$offList=is_array($offBefore)?array_values(array_map('strval',$offBefore)):[];
if(!in_array('change/blocks-ad',$offList,true)) $offList[]='change/blocks-ad';
update_option('change_blocks_off',$offList,false);
$offStatus=bd_atn_advert_block_status();
bdatn_check('advert block off when switched off',$offStatus['enabled']===false,'detail='.(string)$offStatus['detail']);
if($offBefore===null) delete_option('change_blocks_off'); else update_option('change_blocks_off',$offBefore,false);
$onStatus=bd_atn_advert_block_status();
bdatn_check('advert block on after restore',$onStatus['enabled']===!empty($status['advert_block']['enabled']));

// Tracker filter can turn the warning off.
add_filter('bd_atn_tracker_enabled','__return_false');
$trackerOff=bd_atn_tracker_status();
bdatn_check('tracker filter off',$trackerOff['enabled']===false);
remove_filter('bd_atn_tracker_enabled','__return_false');
$trackerOn=bd_atn_tracker_status();
bdatn_check('tracker on after filter restore',$trackerOn['enabled']===!empty($status['tracker']['enabled']));

// Both filters off: no warning.
add_filter('bd_atn_advert_block_enabled','__return_false');
add_filter('bd_atn_tracker_enabled','__return_false');
$bothOff=bd_atn_status();
bdatn_check('warning off when both checks are off',$bothOff['warn']===false);
remove_filter('bd_atn_advert_block_enabled','__return_false');
remove_filter('bd_atn_tracker_enabled','__return_false');

echo "Summary: passed=".$GLOBALS['bdatn_ok'].' failed='.$GLOBALS['bdatn_fail']."\n";
