<?php
/**
 * Live checks for UI phase 1: shared assets, grouped Blank Desk menu with the
 * same slugs and capabilities, top bar, and the real dashboard.
 *
 * Run: wp eval-file wp-content/plugins/blank-desk-core/tests/live-ui.php
 */
defined('ABSPATH')||exit;
$GLOBALS['ui_ok']=0; $GLOBALS['ui_fail']=0;
function uicheck(string $name,bool $pass,string $detail=''): void {
    $GLOBALS[$pass?'ui_ok':'ui_fail']++;
    echo ($pass?'PASS ':'FAIL ').$name.($detail!==''?' — '.$detail:'')."\n";
}
function uimenu(): array {
    global $submenu;
    $out=[];
    foreach((array)($submenu['bd']??[]) as $item) $out[(string)($item[2]??'')]=['title'=>(string)($item[0]??''),'cap'=>(string)($item[1]??'')];
    return $out;
}
$admin=(int)(get_users(['role'=>'administrator','number'=>1,'fields'=>'ID'])[0]??0);
wp_set_current_user($admin);

// 1. Shared files exist and carry the bd-ui- prefix.
$css=dirname(__DIR__).'/assets/admin.css';
$js=dirname(__DIR__).'/assets/admin.js';
uicheck('ui-assets-exist',is_file($css)&&is_file($js),$css.' '.$js);
uicheck('ui-css-prefix',is_file($css)&&str_contains((string)file_get_contents($css),'bd-ui-topbar')&&str_contains((string)file_get_contents($css),'bd-ui-card-grid'));
uicheck('ui-js-prefix',is_file($js)&&str_contains((string)file_get_contents($js),'bd-ui-nav-heading')&&str_contains((string)file_get_contents($js),'bdUi'));

// 2. Assets load only on Blank Desk screens.
uicheck('ui-screen-dashboard',bd_ui_is_desk_screen('toplevel_page_bd'));
uicheck('ui-screen-submenu',bd_ui_is_desk_screen('blank-desk_page_bd-mail')&&bd_ui_is_desk_screen('blank-desk_page_change-blocks'));
uicheck('ui-screen-other-false',!bd_ui_is_desk_screen('edit-post')&&!bd_ui_is_desk_screen('index.php'));
bd_ui_enqueue_assets('toplevel_page_bd');
uicheck('ui-assets-enqueued',wp_style_is('bd-ui-admin','enqueued')&&wp_script_is('bd-ui-admin','enqueued'));
$localized=(string)wp_scripts()->get_data('bd-ui-admin','data');
uicheck('ui-assets-localized',str_contains($localized,'bdUi')&&str_contains($localized,'bd-queue'));

// 3. One Blank Desk top menu; the moved screens keep their slugs and capabilities.
// WP-CLI does not set is_admin(), so load the two admin-only screen files here.
if(!function_exists('ChangeSeries\\menu')) require_once WP_PLUGIN_DIR.'/blank-desk-series/inc/screen.php';
if(!function_exists('ChangeMarket\\market_menu')) require_once WP_PLUGIN_DIR.'/blank-desk-market/inc/settings.php';
do_action('admin_menu');
global $menu,$submenu;
$top=[];
foreach((array)$menu as $m){ $slug=(string)($m[2]??''); if($slug!=='') $top[$slug]=(string)($m[1]??''); }
uicheck('ui-one-top-menu',isset($top['bd'])&&!isset($top['bd-mail'])&&!isset($top['bd-consent'])&&!isset($top['bd-backup'])&&!isset($top['bd-jobdesk'])&&!isset($top['bd-statdesk']),implode(',',array_keys($top)));
$sub=uimenu();
$expected=[
    'bd'=>'edit_posts',
    'bd-mail'=>'manage_options','bd-mail-log'=>'manage_options',
    'bd-consent'=>'manage_options','bd-backup'=>'manage_options',
    'bd-jobdesk'=>'manage_options','bd-statdesk'=>'manage_options',
    'change-blocks'=>'edit_posts','change-series'=>'edit_others_posts','change-market'=>'manage_options',
    'bd-queue'=>'edit_posts','bd-issues'=>'edit_posts','bd-bulk'=>'edit_posts',
    'bd-readers'=>'manage_options','bd-newsletter'=>'manage_options',
    'bd-health'=>'manage_options','bd-automation'=>'manage_options',
];
$capOk=true; $capDetail='';
foreach($expected as $slug=>$cap){
    if(!isset($sub[$slug])){ $capOk=false; $capDetail='missing '.$slug; break; }
    if($sub[$slug]['cap']!==$cap){ $capOk=false; $capDetail=$slug.' cap '.$sub[$slug]['cap'].' want '.$cap; break; }
}
uicheck('ui-menu-slugs-and-caps',$capOk,$capDetail);
uicheck('ui-home-label',($sub['bd']['title']??'')==='Home',(string)($sub['bd']['title']??''));

// 4. Group order: Content before Desk before Audience before Operations before Automation.
$order=array_keys($sub);
$pos=function(string $slug) use ($order): int { $i=array_search($slug,$order,true); return $i===false?999:(int)$i; };
uicheck('ui-menu-group-order',$pos('bd-queue')<$pos('bd-editions')&&$pos('bd-editions')<$pos('bd-readers')&&$pos('bd-readers')<$pos('bd-health')&&$pos('bd-health')<$pos('bd-automation'),implode(',',array_slice($order,0,12)));

// 5. Top bar: brand, edition/language choice, stack badge and health chip.
if(!function_exists('set_current_screen')) require_once ABSPATH.'wp-admin/includes/screen.php';
if(function_exists('set_current_screen')) set_current_screen('toplevel_page_bd');
update_user_meta($admin,'bd_ui_edition','rome');
update_user_meta($admin,'bd_ui_language','it');
$prefs=bd_ui_prefs();
uicheck('ui-prefs-user-meta',$prefs['edition']==='rome'&&$prefs['language']==='it',json_encode($prefs));
ob_start(); bd_ui_top_bar(); $bar=(string)ob_get_clean();
uicheck('ui-topbar-renders',str_contains($bar,'bd-ui-topbar')&&str_contains($bar,'Blank Desk')&&str_contains($bar,'bd-ui-prefs')&&str_contains($bar,'bd-ui-badge')&&str_contains($bar,'bd-ui-chip'));
uicheck('ui-topbar-prefs-selected',str_contains($bar,'value="rome" selected')&&str_contains($bar,'value="it" selected'));
$_lbl=bd_ui_stack_label();
uicheck('ui-topbar-stack',str_contains($bar,$_lbl)&&bd_ui_stack_label()===$_lbl,$_lbl);
delete_transient('bd_ui_count_failed_jobs'); delete_transient('bd_ui_count_failed_deliveries'); delete_transient('bd_ui_count_users');
$health=bd_ui_health();
uicheck('ui-health-chip',in_array($health['state'],['ok','warn','bad'],true)&&in_array($health['label'],['Healthy','Warning','Attention'],true),json_encode($health));
if(function_exists('set_current_screen')) set_current_screen('edit-post');
ob_start(); bd_ui_top_bar(); $other=(string)ob_get_clean();
uicheck('ui-topbar-other-screen-empty',$other==='');
delete_user_meta($admin,'bd_ui_edition'); delete_user_meta($admin,'bd_ui_language');

// 6. Dashboard: real cards, links and attention list.
$data=bd_ui_dashboard_data();
$keys=['pending','changes','failed_jobs','backup','readers','paid','newsletter','views','cron_at','hermes','scopes','last_ai','failed_deliveries','attention'];
$shape=true; foreach($keys as $k) if(!array_key_exists($k,$data)) $shape=false;
uicheck('ui-dashboard-data-shape',$shape,implode(',',array_keys($data)));
ob_start(); bd_admin_page(); $html=(string)ob_get_clean();
uicheck('ui-dashboard-renders',str_contains($html,'bd-ui-dashboard')&&str_contains($html,'bd-ui-card-grid')&&str_contains($html,'What needs attention'));
uicheck('ui-dashboard-cards',str_contains($html,'Queue')&&str_contains($html,'Readers')&&str_contains($html,'Paid readers')&&str_contains($html,'Views today')&&str_contains($html,'Cron last run')&&str_contains($html,'Hermes identity'));
uicheck('ui-dashboard-links',str_contains($html,'page=bd-queue')&&str_contains($html,'page=bd-readers')&&str_contains($html,'page=bd-backup')&&str_contains($html,'page=bd-automation'));
uicheck('ui-dashboard-no-old-text',!str_contains($html,'See docs/ in the package'));
// 6b. Dashboard and health chip read cached user and job counts.
set_transient('bd_ui_count_failed_jobs',0,60); set_transient('bd_ui_count_failed_deliveries',77,60);
$hcWarn=bd_ui_health();
set_transient('bd_ui_count_failed_jobs',4242,60);
$hcBad=bd_ui_health();
uicheck('ui-health-count-cache',$hcWarn['state']==='warn'&&str_contains($hcWarn['detail'],'77 failed deliveries')&&$hcBad['state']==='bad'&&str_contains($hcBad['detail'],'4242 failed jobs'),json_encode([$hcWarn,$hcBad]));
set_transient('bd_ui_count_users',['readers'=>12345,'paid'=>678,'newsletter'=>90],60);
set_transient('bd_ui_count_failed_deliveries',5,60);
$d2=bd_ui_dashboard_data();
uicheck('ui-dashboard-count-cache',(int)$d2['readers']===12345&&(int)$d2['paid']===678&&(int)$d2['newsletter']===90&&(int)$d2['failed_jobs']===4242&&(int)$d2['failed_deliveries']===5,'r='.$d2['readers'].' p='.$d2['paid'].' n='.$d2['newsletter'].' j='.$d2['failed_jobs'].' d='.$d2['failed_deliveries']);
delete_transient('bd_ui_count_failed_jobs'); delete_transient('bd_ui_count_failed_deliveries'); delete_transient('bd_ui_count_users');
bd_ui_failed_jobs_count(); bd_ui_failed_deliveries_count(); $freshUsers=bd_ui_user_counts();
uicheck('ui-count-cache-set',get_transient('bd_ui_count_failed_jobs')!==false&&get_transient('bd_ui_count_failed_deliveries')!==false&&is_array(get_transient('bd_ui_count_users'))&&array_key_exists('readers',$freshUsers)&&array_key_exists('paid',$freshUsers)&&array_key_exists('newsletter',$freshUsers));
delete_transient('bd_ui_count_users');
$sqlUsers=bd_ui_user_counts();
$coreCounts=count_users();
uicheck('ui-user-count-sql-matches-core',(int)$sqlUsers['readers']===(int)($coreCounts['avail_roles']['subscriber']??0),'sql='.(int)$sqlUsers['readers'].' core='.(int)($coreCounts['avail_roles']['subscriber']??0));
// 6b2. Schema options plus a request memo avoid SHOW TABLES LIKE on count misses; missing tables stay safe.
global $wpdb;
$showTables=0;
$showCounter=function($q) use (&$showTables): string { if(stripos(ltrim((string)$q),'SHOW TABLES')===0) $showTables++; return (string)$q; };
add_filter('query',$showCounter,10,1);
unset($GLOBALS['bd_ui_table_exists']);
$showTables=0; delete_transient('bd_ui_count_users'); delete_transient('bd_ui_count_failed_deliveries');
$coldCounts=bd_ui_user_counts(); $coldFailed=bd_ui_failed_deliveries_count(); $coldShow=$showTables;
$showTables=0; $warmCounts=bd_ui_user_counts(); $warmFailed=bd_ui_failed_deliveries_count(); $warmShow=$showTables;
$showTables=0; delete_transient('bd_ui_count_users'); delete_transient('bd_ui_count_failed_deliveries');
bd_ui_user_counts(); bd_ui_failed_deliveries_count(); $repeatShow=$showTables;
remove_filter('query',$showCounter,10);
uicheck('ui-count-no-show-tables',$coldShow===0&&$warmShow===0&&$repeatShow===0&&$coldCounts===$warmCounts&&$coldFailed===$warmFailed,'cold='.$coldShow.' warm='.$warmShow.' repeat='.$repeatShow);
unset($GLOBALS['bd_ui_table_exists']);
$oldSchemaOpt=get_option('bd_newsletter_schema','__missing__');
update_option('bd_newsletter_schema','stale-test',false);
$showTables=0; add_filter('query',$showCounter,10,1);
delete_transient('bd_ui_count_users'); bd_ui_user_counts(); $staleShow=$showTables;
remove_filter('query',$showCounter,10);
if($oldSchemaOpt==='__missing__') delete_option('bd_newsletter_schema'); else update_option('bd_newsletter_schema',$oldSchemaOpt,false);
uicheck('ui-count-stale-schema-falls-back',$staleShow===1,'show='.$staleShow);
unset($GLOBALS['bd_ui_table_exists']);
$missingTable=$wpdb->prefix.'bd_ui_missing_'.getmypid();
$beforeQ=$wpdb->num_queries; $missingFirst=bd_ui_table_exists($missingTable); $firstQ=$wpdb->num_queries-$beforeQ;
$beforeQ=$wpdb->num_queries; $missingSecond=bd_ui_table_exists($missingTable); $secondQ=$wpdb->num_queries-$beforeQ;
uicheck('ui-count-missing-table-zero-safe',$missingFirst===false&&$missingSecond===false&&$firstQ===1&&$secondQ===0,'q='.$firstQ.'/'.$secondQ);
unset($GLOBALS['bd_ui_table_exists']);
delete_transient('bd_ui_count_failed_jobs'); delete_transient('bd_ui_count_failed_deliveries'); delete_transient('bd_ui_count_users');

// 6c. Dashboard queue counts: bounded desktop count helper, cached per user.
global $wpdb;
$qKey='bd_ui_count_queue_'.$admin;
delete_transient($qKey);
$qBasePending=bd_queue_count($admin,'pending_review',200);
$qBaseChanges=bd_queue_count($admin,'changes_requested',200);
$qIds=[];
$mkQueue=function(string $status,string $title) use (&$qIds): int { $id=(int)wp_insert_post(['post_type'=>'bd_story','post_title'=>$title,'post_status'=>$status,'post_content'=>'']); update_post_meta($id,'bd_edition','rome'); update_post_meta($id,'bd_language','it'); update_post_meta($id,'bd_primary_section','economy'); $qIds[]=$id; return $id; };
$qP1=$mkQueue('pending_review','UI P2 pending 1'); $qP2=$mkQueue('pending_review','UI P2 pending 2'); $qC1=$mkQueue('changes_requested','UI P2 changes 1'); $qD1=$mkQueue('draft','UI P2 draft 1'); $qA1=$mkQueue('approved','UI P2 approved 1');
$qAfterPending=bd_queue_count($admin,'pending_review',200);
$qAfterChanges=bd_queue_count($admin,'changes_requested',200);
uicheck('ui-queue-count-helper',$qAfterPending===$qBasePending+2&&$qAfterChanges===$qBaseChanges+1,'base='.$qBasePending.'/'.$qBaseChanges.' after='.$qAfterPending.'/'.$qAfterChanges);
$qPendingRows=bd_queue_rows($admin,'pending_review',200); $qPendingIds=array_column($qPendingRows,'id');
$qChangesRows=bd_queue_rows($admin,'changes_requested',200); $qChangesIds=array_column($qChangesRows,'id');
$qPendingOnly=true; foreach($qPendingRows as $row){ if(($row['status']??'')!=='pending_review') $qPendingOnly=false; }
$qChangesOnly=true; foreach($qChangesRows as $row){ if(($row['status']??'')!=='changes_requested') $qChangesOnly=false; }
uicheck('ui-queue-rows-filter-pending',$qPendingOnly&&in_array($qP1,$qPendingIds,true)&&in_array($qP2,$qPendingIds,true)&&!in_array($qC1,$qPendingIds,true)&&!in_array($qD1,$qPendingIds,true)&&!in_array($qA1,$qPendingIds,true),wp_json_encode(array_column($qPendingRows,'status')));
uicheck('ui-queue-rows-filter-changes',$qChangesOnly&&in_array($qC1,$qChangesIds,true)&&!in_array($qP1,$qChangesIds,true)&&!in_array($qD1,$qChangesIds,true)&&!in_array($qA1,$qChangesIds,true),wp_json_encode(array_column($qChangesRows,'status')));
delete_transient($qKey);
$dQueue=bd_ui_dashboard_data();
$qCached=get_transient($qKey);
uicheck('ui-dashboard-queue-counts',(int)$dQueue['pending']===$qBasePending+2&&(int)$dQueue['changes']===$qBaseChanges+1&&is_array($qCached)&&(int)($qCached['pending']??-1)===(int)$dQueue['pending']&&(int)($qCached['changes']??-1)===(int)$dQueue['changes'],'pending='.$dQueue['pending'].' changes='.$dQueue['changes'].' base='.$qBasePending.'/'.$qBaseChanges);
$queueStoryQueries=0;
$qCb=function($q) use (&$queueStoryQueries){ if(str_starts_with(ltrim($q),'SELECT')&&str_contains($q,'bd_story')) $queueStoryQueries++; return $q; };
add_filter('query',$qCb);
$dQueue2=bd_ui_dashboard_data();
remove_filter('query',$qCb);
uicheck('ui-dashboard-queue-cache-hit',$queueStoryQueries===0&&(int)$dQueue2['pending']===(int)$dQueue['pending']&&(int)$dQueue2['changes']===(int)$dQueue['changes'],'story_queries='.$queueStoryQueries);
$noDeskTag=getmypid().'_'.time();
$noDesk=(int)wp_insert_user(['user_login'=>'ui.nodesk.'.$noDeskTag,'user_email'=>'ui.nodesk.'.$noDeskTag.'@example.invalid','user_pass'=>wp_generate_password(24,true,true),'role'=>'subscriber']);
uicheck('ui-queue-count-rights',$noDesk>0&&bd_queue_count($noDesk,'pending_review',200)===0);
if($noDesk>0){ require_once ABSPATH.'wp-admin/includes/user.php'; wp_delete_user($noDesk); }
foreach($qIds as $qid) wp_delete_post($qid,true);
delete_transient($qKey);

// 7. UI phase 2: shared classes on every requested screen, and the global selector.
$cssText=(string)file_get_contents($css);
uicheck('ui-css-phase2',str_contains($cssText,'.bd-ui-table-scroll')&&str_contains($cssText,'.bd-ui-form-section')&&str_contains($cssText,'.bd-ui-stat-grid')&&str_contains($cssText,'.bd-ui-global-selector')&&str_contains($cssText,'.bd-ui-notice'));
uicheck('ui-js-global-selector',str_contains((string)file_get_contents($js),'.bd-ui-global-selector'));
uicheck('ui-helpers-exist',function_exists('bd_ui_page_open')&&function_exists('bd_ui_header')&&function_exists('bd_ui_notice')&&function_exists('bd_ui_table_open')&&function_exists('bd_ui_badge')&&function_exists('bd_ui_empty'));
uicheck('ui-pref-helpers',bd_ui_pref_edition()==='global'&&bd_ui_pref_language()==='en');
update_user_meta($admin,'bd_ui_edition','rome'); update_user_meta($admin,'bd_ui_language','it');
uicheck('ui-pref-helpers-can-change',bd_ui_pref_edition()==='rome'&&bd_ui_pref_language()==='it');
if(function_exists('set_current_screen')) set_current_screen('toplevel_page_bd');
ob_start(); bd_ui_top_bar(); $bar2=(string)ob_get_clean();
uicheck('ui-global-selector-markup',str_contains($bar2,'data-bd-ui-global-selector="1"')&&str_contains($bar2,'bd-ui-prefs-label')&&str_contains($bar2,'aria-label="Global edition and language"'));
$_GET=[]; wp_set_current_user($admin);
$screens=[
    'queue'=>['bd_admin_queue',false,true],
    'issues'=>['bd_admin_issues',false,true],
    'bulk'=>['bd_admin_bulk',false,true],
    'ads'=>['bd_admin_ads',false,true],
    'readers'=>['bd_admin_readers',true,true],
    'newsletter-campaigns'=>['bd_nl_admin',true,true],
    'backup'=>['bd_backup_admin_page',false,true],
    'jobdesk'=>['bd_sched_admin_page',true,true],
    'statdesk'=>['bd_statdesk_admin_page',true,true],
    'blocks'=>['ChangeBlocks\\screen_page',false,true,true],
    'series'=>['ChangeSeries\\screen',false,true,true],
    'markets'=>['ChangeMarket\\screen',false,true,false],
];
foreach($screens as $key=>$spec){
    [$fn,$wantStats,$wantSection]=$spec; $wantTable=$spec[3]??true;
    if(!function_exists($fn)){ uicheck('ui-screen-'.$key,false,'function missing'); continue; }
    ob_start(); $fn(); $out=(string)ob_get_clean();
    $hasPage=str_contains($out,'bd-ui-page')&&str_contains($out,'bd-ui-page-header');
    $hasTable=!$wantTable||str_contains($out,'bd-ui-table-scroll')||str_contains($out,'bd-ui-empty');
    $hasStats=!$wantStats||str_contains($out,'bd-ui-stat-grid');
    $hasSection=!$wantSection||str_contains($out,'bd-ui-form-section')||str_contains($out,'bd-ui-notice')||str_contains($out,'bd-ui-toolbar')||str_contains($out,'bd-ui-tabs');
    uicheck('ui-screen-'.$key,$hasPage&&$hasTable&&$hasStats&&$hasSection,'page='.(int)$hasPage.' table='.(int)$hasTable.' stats='.(int)$hasStats.' section='.(int)$hasSection);
}
ob_start(); bd_admin_ads(); $adsShot=(string)ob_get_clean();
uicheck('ui-global-pref-fills-ads',str_contains($adsShot,'value="rome" placeholder="(any desk)"')&&str_contains($adsShot,'value="it" placeholder="(any language)"'));
ob_start(); bd_nl_admin(); $nlShot=(string)ob_get_clean();
uicheck('ui-global-pref-fills-newsletter',str_contains($nlShot,'value="rome-it" selected'));
delete_user_meta($admin,'bd_ui_edition'); delete_user_meta($admin,'bd_ui_language');

// 7b. Layout blocks usage: one pass, cached, cleared on save.
wp_set_current_user($admin);
delete_transient('change_blocks_usage_v1');
$usageBase=ChangeBlocks\usage_counts(true);
$bIds=[];
$bPage=(int)wp_insert_post(['post_type'=>'page','post_status'=>'publish','post_title'=>'UI blocks page','post_content'=>'<!-- wp:change/blocks-grid /-->']); $bIds[]=$bPage;
$bPost=(int)wp_insert_post(['post_type'=>'post','post_status'=>'publish','post_title'=>'UI blocks post','post_content'=>'[change_grid count="4"]']); $bIds[]=$bPost;
$bShortPage=(int)wp_insert_post(['post_type'=>'page','post_status'=>'publish','post_title'=>'UI blocks short page','post_content'=>'[change_tape count="3"]']); $bIds[]=$bShortPage;
$usageNew=ChangeBlocks\usage_counts(true);
$gridBase=(int)($usageBase['blocks']['change/blocks-grid']??0); $gridNew=(int)($usageNew['blocks']['change/blocks-grid']??0);
$tickerBase=(int)($usageBase['blocks']['change/blocks-ticker']??0); $tickerNew=(int)($usageNew['blocks']['change/blocks-ticker']??0);
uicheck('ui-blocks-usage-counts',$gridNew===$gridBase+2&&$tickerNew===$tickerBase+1&&(int)$usageNew['pages_with_block']===(int)$usageBase['pages_with_block']+2&&(int)$usageNew['all_with_block']===(int)$usageBase['all_with_block']+3,json_encode(['grid'=>$gridBase.'->'.$gridNew,'ticker'=>$tickerBase.'->'.$tickerNew,'pages'=>(int)$usageBase['pages_with_block'].'->'.(int)$usageNew['pages_with_block']]));
$qBefore=$wpdb->num_queries; $uCached=ChangeBlocks\screen_usage('change/blocks-grid'); $qUsage=$wpdb->num_queries-$qBefore;
uicheck('ui-blocks-usage-cache-hit',$uCached===$gridNew&&$qUsage===0,'usage='.$uCached.' queries='.$qUsage);
delete_transient('change_blocks_usage_v1');
$qBefore=$wpdb->num_queries; ob_start(); ChangeBlocks\screen_page(); ob_end_clean(); $qScreen=$wpdb->num_queries-$qBefore;
$screenCached=get_transient('change_blocks_usage_v1');
uicheck('ui-blocks-screen-one-pass-cache',is_array($screenCached)&&isset($screenCached['blocks'])&&$qScreen<=6,'queries='.$qScreen);
uicheck('ui-blocks-command-uses-cache',ChangeBlocks\command_pages_with_block()===(int)($screenCached['all_with_block']??-1));
wp_update_post(['ID'=>$bPage,'post_content'=>'<!-- wp:change/blocks-quote /-->']);
uicheck('ui-blocks-usage-cache-clears-on-save',get_transient('change_blocks_usage_v1')===false);
foreach($bIds as $bId) wp_delete_post($bId,true);
delete_transient('change_blocks_usage_v1');

// 8. Editor access to Layout blocks and Series order under Blank Desk.
$editorLogin='bd_ui_editor_'.getmypid().'_'.time();
$editor=wp_create_user($editorLogin,wp_generate_password(24),$editorLogin.'@example.invalid');
if(is_wp_error($editor)||!$editor){
    uicheck('ui-editor-create',false,is_wp_error($editor)?$editor->get_error_message():'no id');
} else {
    $editor=(int)$editor;
    $eu=get_userdata($editor); if($eu) $eu->set_role('editor');
    wp_set_current_user($editor);
    uicheck('ui-editor-caps',current_user_can('edit_posts')&&current_user_can('edit_others_posts')&&!current_user_can('manage_options'));
    if(!function_exists('user_can_access_admin_page')) require_once ABSPATH.'wp-admin/includes/plugin.php';
    $oldPagenow=$GLOBALS['pagenow']??null; $oldPluginPage=$GLOBALS['plugin_page']??null;
    $oldSelf=$GLOBALS['self']??null; $oldParentFile=$GLOBALS['parent_file']??null; $oldSubmenuFile=$GLOBALS['submenu_file']??null; $oldPhpSelf=$_SERVER['PHP_SELF']??null;
    $GLOBALS['pagenow']='admin.php';
    $GLOBALS['plugin_page']='change-blocks'; $canBlocks=user_can_access_admin_page();
    $GLOBALS['plugin_page']='change-series'; $canSeries=user_can_access_admin_page();
    uicheck('ui-editor-direct-access',$canBlocks&&$canSeries,'blocks='.(int)$canBlocks.' series='.(int)$canSeries);
    $_GET=[];
    ob_start(); ChangeBlocks\screen_page(); $bOut=(string)ob_get_clean();
    ob_start(); ChangeSeries\screen(); $sOut=(string)ob_get_clean();
    uicheck('ui-editor-screen-render',str_contains($bOut,'bd-ui-page')&&str_contains($sOut,'bd-ui-page')&&!str_contains($bOut,'Not allowed')&&!str_contains($sOut,'Not allowed'));
    $dieHandler=function(){ return function($message,$title,$args){ throw new RuntimeException('BD_DENIED'); }; };
    add_filter('wp_die_handler',$dieHandler,999);
    $dashboardDenied=false;
    try { bd_admin_page(); } catch(Throwable $e) { $dashboardDenied=str_contains($e->getMessage(),'BD_DENIED'); }
    remove_filter('wp_die_handler',$dieHandler,999);
    uicheck('ui-editor-dashboard-denied',$dashboardDenied);
    global $menu,$submenu;
    $adminSub=$submenu['bd']??[]; $adminMenu=$menu??[];
    bd_ui_order_menu();
    $editorHasHome=isset(uimenu()['bd']);
    $GLOBALS['self']='admin.php'; $GLOBALS['parent_file']=''; $GLOBALS['submenu_file']=''; $_SERVER['PHP_SELF']='/wp-admin/admin.php';
    ob_start(); require_once ABSPATH.'wp-admin/menu-header.php'; $nav=(string)ob_get_clean();
    uicheck('ui-editor-menu-visible',!$editorHasHome&&str_contains($nav,'toplevel_page_bd')&&str_contains($nav,'Layout blocks')&&str_contains($nav,'Series order'),'home='.(int)$editorHasHome);
    $submenu['bd']=$adminSub; $menu=$adminMenu;
    if($oldPagenow===null) unset($GLOBALS['pagenow']); else $GLOBALS['pagenow']=$oldPagenow;
    if($oldPluginPage===null) unset($GLOBALS['plugin_page']); else $GLOBALS['plugin_page']=$oldPluginPage;
    if($oldSelf===null) unset($GLOBALS['self']); else $GLOBALS['self']=$oldSelf;
    if($oldParentFile===null) unset($GLOBALS['parent_file']); else $GLOBALS['parent_file']=$oldParentFile;
    if($oldSubmenuFile===null) unset($GLOBALS['submenu_file']); else $GLOBALS['submenu_file']=$oldSubmenuFile;
    if($oldPhpSelf===null) unset($_SERVER['PHP_SELF']); else $_SERVER['PHP_SELF']=$oldPhpSelf;
    wp_set_current_user($admin);
    require_once ABSPATH.'wp-admin/includes/user.php'; wp_delete_user($editor);
}

echo "\n".$GLOBALS['ui_ok'].' passed, '.$GLOBALS['ui_fail']." failed\n";
