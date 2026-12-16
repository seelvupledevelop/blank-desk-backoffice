<?php
/**
 * Live checks for blank-desk-compat (TST-101).
 * The two change_* shims must return the new registry data, and the shortcode
 * must print one escaped link. Nothing here writes a story or a route.
 *
 * Run inside the stack:
 *   wp eval-file wp-content/plugins/blank-desk-compat/tests/live-compat.php
 */
global $wpdb;
$GLOBALS['c_ok']=0; $GLOBALS['c_fail']=0;
function ccheck(string $name,bool $pass,string $detail=''): void {
    if($pass){ $GLOBALS['c_ok']++; echo "PASS $name\n"; }
    else { $GLOBALS['c_fail']++; echo "FAIL $name $detail\n"; }
}
bd_seed();
$story=bd_find_story('test-article');
$storyUrl=$story?bd_story_url($story):'';
$made=[];
$placementId=0;

// 1. Both shims are registered, so old theme code finds them.
ccheck('shim-url-exists', function_exists('change_newspaper_url'));
ccheck('shim-plan-exists', function_exists('change_front_plan'));

// 2. The URL shim returns the one canonical URL from the new registry.
$out=change_newspaper_url(['id'=>$story]);
ccheck('shim-url-matches-core', is_string($out) && $out===$storyUrl && $out!=='', 'got='.$out.' want='.$storyUrl);

// 3. The URL shim keeps the old fallback: no id means the home URL, no fatal.
ccheck('shim-url-bad-id-home', change_newspaper_url(['id'=>0])===home_url('/'));
ccheck('shim-url-no-args-home', change_newspaper_url()===home_url('/'));

// 4. A real placement row: the plan shim must read the bd_placements table.
$editions=bd_editions_opt(); $first=is_array($editions)?(array_values($editions)[0]??[]):[];
$ed=(string)($first['code']??'rome'); $langs=array_keys((array)($first['languages']??[])); $lang=(string)($langs[0]??'it');
$wpdb->delete("{$wpdb->prefix}bd_placements",['edition'=>$ed,'language'=>$lang,'slot'=>'compat-test']);
$wpdb->insert("{$wpdb->prefix}bd_placements",['edition'=>$ed,'language'=>$lang,'slot'=>'compat-test','story_ids'=>wp_json_encode([$story]),'layout_token'=>'grid']);
$placementId=(int)$wpdb->insert_id;
$plan=change_front_plan(['edition'=>$ed,'language'=>$lang]);
$mine=array_values(array_filter($plan,fn($r)=>(string)$r['slot']==='compat-test'));
ccheck('shim-plan-reads-placement', $placementId>0 && count($mine)===1, 'rows='.count($plan));
ccheck('shim-plan-row-shape', isset($mine[0]['edition'],$mine[0]['language'],$mine[0]['slot'],$mine[0]['story_ids'])
    && $mine[0]['edition']===$ed && $mine[0]['language']===$lang
    && json_decode((string)$mine[0]['story_ids'],true)===[$story], json_encode($mine[0]??[]));

// 5. An unknown desk is an empty list, not a warning or a fatal.
ccheck('shim-plan-unknown-desk-empty', change_front_plan(['edition'=>'no-such-desk','language'=>'xx'])===[]);
ccheck('shim-plan-no-args-empty', change_front_plan()===[]);

// 6. The shims are reads only: two calls give the same answer.
ccheck('shim-plan-idempotent', change_front_plan(['edition'=>$ed,'language'=>$lang])===change_front_plan(['edition'=>$ed,'language'=>$lang]));

// 7. The shortcode prints one link to the canonical URL.
ccheck('shortcode-registered', shortcode_exists('bd_story'));
$html=do_shortcode('[bd_story id="'.$story.'"]');
ccheck('shortcode-link-canonical', str_contains($html,'href="'.esc_url($storyUrl).'"') && str_contains($html,esc_html(get_the_title($story))), $html);

// 8. The title is escaped, so a title with a special character is safe.
$escId=(int)wp_insert_post(['post_type'=>'bd_story','post_title'=>'Compat & Test','post_name'=>'compat-escape-test','post_status'=>'draft']);
$made[]=$escId;
$html=do_shortcode('[bd_story id="'.$escId.'"]');
// WordPress may write & as &#038; or &amp; here; both are safe. A bare & is not.
ccheck('shortcode-escapes-title', (bool)preg_match('~>Compat (?:&#038;|&amp;) Test</a>~',$html) && !str_contains($html,'>Compat & Test</a>'), $html);

// 9. An unknown id gives the home link, no fatal and no empty href.
$html=do_shortcode('[bd_story id="999999"]');
ccheck('shortcode-unknown-id-home', str_contains($html,'href="'.esc_url(home_url('/')).'"'), $html);

// 10. The written inventory names preserved, replaced and retired surfaces.
$map=bd_compat_map();
ccheck('compat-map-sections', isset($map['preserved'],$map['replaced'],$map['retired']) && count($map['preserved'])>=3 && count($map['replaced'])>=3 && count($map['retired'])>=2, json_encode(array_map('count',$map)));

// 11. Every legacy helper is defined, including retired ones, so old theme code never fatals.
$legacyHelpers=['change_account_url','change_ad_island','change_blocks_cards','change_can_approve','change_market_chart','change_paywall_box','change_subscribe_url','change_video_player','change_wire_strip','change_xmlrpc_methods'];
$missingHelpers=array_values(array_filter($legacyHelpers,fn($n)=>!function_exists($n)));
ccheck('compat-helpers-defined', $missingHelpers===[], implode(',',$missingHelpers));
ccheck('compat-helper-urls', change_account_url()===home_url('/account/') && change_subscribe_url()===home_url('/subscribe/'));
ccheck('compat-helper-retired-safe', is_string(change_shield_is_blocked()) && change_shield_is_blocked()==='');

// 12. Legacy shortcodes are registered and render through current services.
$legacyShortcodes=['change_ad','change_advert','change_calendar','change_cards','change_carousel','change_chart','change_coins','change_convert','change_editions','change_episode_player','change_episodes','change_grid','change_headliner','change_headlines','change_heatmap','change_market_news','change_market_quotes','change_market_ticker','change_news_ticker','change_quote','change_quotes','change_readers_account','change_readers_saved','change_screener','change_section_head','change_series_box','change_series_list','change_series_nav','change_series_posts','change_subscribe'];
$missingShort=array_values(array_filter($legacyShortcodes,fn($n)=>!shortcode_exists($n)));
ccheck('compat-shortcodes-defined', $missingShort===[], implode(',',$missingShort));
ccheck('compat-account-shortcode', str_contains(do_shortcode('[change_readers_account label="Account"]'),home_url('/account/')));
// Use a slot that cannot match any placement. The default front_grid slot can hold an
// active ad from the ads suite or a live placement; the default slot must not make this check flaky.
ccheck('compat-retired-shortcode-empty', do_shortcode('[change_advert slot="no_such_slot"]')==='');

// 13. Migration path: dry run writes nothing, apply is idempotent, verify, rollback.
$adminId=(int)(get_users(['role'=>'administrator','number'=>1,'fields'=>'ID'])[0]??0); wp_set_current_user($adminId);
$mstamp=(string)time();
$rows=[
 ['old_id'=>'compat-old-a-'.$mstamp,'title'=>'Compat Migrated A '.$mstamp,'slug'=>'compat-migrated-a-'.$mstamp,'edition'=>$ed,'language'=>$lang,'section'=>'economy','content'=>'Migrated body A','old_url'=>'/old/compat-a-'.$mstamp],
 ['old_id'=>'compat-old-b-'.$mstamp,'title'=>'Compat Migrated B '.$mstamp,'slug'=>'compat-migrated-b-'.$mstamp,'edition'=>$ed,'language'=>$lang,'section'=>'economy','content'=>'Migrated body B'],
];
$dry=bd_compat_migration_plan($rows);
$pre=get_posts(['post_type'=>'bd_story','post_status'=>'any','posts_per_page'=>-1,'meta_key'=>'bd_legacy_id','meta_value'=>'compat-old-a-'.$mstamp]);
ccheck('compat-migration-dry-run', ($dry['dry_run']??false)===true && ($dry['counts']['create']??0)===2 && $pre===[], json_encode($dry['counts']??[]));
$apply=bd_compat_migration_apply($rows,$adminId);
$verify=bd_compat_migration_verify($rows);
ccheck('compat-migration-apply', ($apply['ok']??false)===true && count($apply['created']??[])===2 && ($verify['verified']??0)===2, json_encode($apply));
$again=bd_compat_migration_apply($rows,$adminId);
ccheck('compat-migration-idempotent', ($again['ok']??false)===true && count($again['created']??[])===0, json_encode($again));
$mpost=get_posts(['post_type'=>'bd_story','post_status'=>'any','posts_per_page'=>1,'meta_key'=>'bd_legacy_id','meta_value'=>'compat-old-a-'.$mstamp]);
$newId=(int)($mpost[0]->ID??0);
$red=(string)$wpdb->get_var($wpdb->prepare("SELECT to_path FROM {$wpdb->prefix}bd_redirects WHERE from_path=%s",'old/compat-a-'.$mstamp));
ccheck('compat-migration-story-and-redirect', $newId>0 && get_post_status($newId)==='draft' && $red!=='' && str_contains($red,'compat-migrated-a-'.$mstamp), 'post='.$newId.' to='.$red);
$roll=bd_compat_migration_rollback((string)($apply['run_id']??''),$adminId);
$left=get_posts(['post_type'=>'bd_story','post_status'=>'any','posts_per_page'=>-1,'meta_key'=>'bd_legacy_id','meta_value'=>'compat-old-a-'.$mstamp]);
$redLeft=(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}bd_redirects WHERE from_path=%s",'old/compat-a-'.$mstamp));
ccheck('compat-migration-rollback', ($roll['ok']??false)===true && ($roll['deleted']??0)===2 && $left===[] && $redLeft===0, json_encode($roll));


// HG-212: run-migration command (dry run, confirm gate, apply, rollback).
$cmdRow=['old_id'=>'compat-old-c-'.$mstamp,'title'=>'Compat Cmd C '.$mstamp,'slug'=>'compat-cmd-c-'.$mstamp,'edition'=>$ed,'language'=>$lang,'section'=>'economy','content'=>'Command migrated body'];
$cmdDry=bd_automation_run_ai_command('run-migration',$adminId,['rows'=>[$cmdRow],'dry_run'=>true]);
$cmdPre=get_posts(['post_type'=>'bd_story','post_status'=>'any','posts_per_page'=>-1,'meta_key'=>'bd_legacy_id','meta_value'=>'compat-old-c-'.$mstamp]);
ccheck('compat-migration-command-dry-run', !is_wp_error($cmdDry) && ($cmdDry['dry_run']??false)===true && $cmdPre===[], is_wp_error($cmdDry)?$cmdDry->get_error_code():'posts '.count($cmdPre));
$cmdNoConfirm=bd_automation_run_ai_command('run-migration',$adminId,['rows'=>[$cmdRow]]);
ccheck('compat-migration-command-confirm-required', is_wp_error($cmdNoConfirm) && $cmdNoConfirm->get_error_code()==='bd_confirm_required', is_wp_error($cmdNoConfirm)?$cmdNoConfirm->get_error_code():'no error');
$cmdApply=bd_automation_run_ai_command('run-migration',$adminId,['rows'=>[$cmdRow],'confirm'=>true]);
$cmdPost=get_posts(['post_type'=>'bd_story','post_status'=>'any','posts_per_page'=>1,'meta_key'=>'bd_legacy_id','meta_value'=>'compat-old-c-'.$mstamp]);
ccheck('compat-migration-command-apply', !is_wp_error($cmdApply) && ($cmdApply['ok']??false)===true && count($cmdApply['created']??[])===1 && count($cmdPost)===1, is_wp_error($cmdApply)?$cmdApply->get_error_code():json_encode($cmdApply));
$cmdAudit=(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}bd_audit WHERE target=%s AND outcome='ok'",'command:run-migration'));
ccheck('compat-migration-command-audited', $cmdAudit>0, 'rows='.$cmdAudit);
if(!empty($cmdApply['run_id'])) bd_compat_migration_rollback((string)$cmdApply['run_id'],$adminId);

// Clean up what this test made.
foreach($made as $id) if($id>0) wp_delete_post($id,true);
if($placementId>0) $wpdb->delete("{$wpdb->prefix}bd_placements",['id'=>$placementId]);

echo "\n".$GLOBALS['c_ok'].' passed, '.$GLOBALS['c_fail']." failed\n";
