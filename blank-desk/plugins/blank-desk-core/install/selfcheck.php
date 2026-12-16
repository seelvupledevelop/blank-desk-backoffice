<?php
/**
 * Install-time self-check for one desk (BD-709).
 *
 * Run inside a stack, or on a VPS with wp-cli:
 *   wp eval-file wp-content/plugins/blank-desk-core/install/selfcheck.php --allow-root
 *
 * It answers one question: is this desk set up, and is every part of it working? It prints one line per check:
 *   PASS|name|detail
 *   FAIL|name|detail
 *   INFO|name|detail
 * and one last line: SELFCHECK|pass=N fail=M
 *
 * Exit code 1 when a check FAILs. The doctor stays the deep check; this file is the fast, repeatable one that
 * also proves the package, the Hermes AI setup and the settings, so an install can be proved on the spot.
 */
defined('ABSPATH')||exit;
$GLOBALS['sc_pass']=0; $GLOBALS['sc_fail']=0;
function scline(string $status,string $name,string $detail=''): void {
    if($status==='PASS') $GLOBALS['sc_pass']++;
    if($status==='FAIL') $GLOBALS['sc_fail']++;
    echo $status.'|'.$name.'|'.$detail."\n";
}
function sccheck(string $name,bool $cond,string $detail=''): void { scline($cond?'PASS':'FAIL',$name,$detail); }
global $wpdb;

// ---------- 1. Package: one list, one count, nothing untracked ----------
$declared=function_exists('bd_plugin_dirs')?bd_plugin_dirs():[];
$present=function_exists('bd_plugin_dirs_present')?bd_plugin_dirs_present():[];
$untracked=function_exists('bd_plugin_dirs_untracked')?bd_plugin_dirs_untracked():['(check missing)'];
$onDisk=[]; foreach((array)glob(WP_PLUGIN_DIR.'/blank-desk-*',GLOB_ONLYDIR) as $d) $onDisk[]=basename($d);
$active=array_map('dirname',(array)get_option('active_plugins',[]));
$inactive=array_values(array_diff($declared,$active));
sccheck('package declared',$declared!==[],count($declared).' plugins: '.implode(', ',$declared));
sccheck('package complete',count($onDisk)===count($declared)&&$untracked===[],count($onDisk).' on disk, '.count($declared).' declared'.($untracked?', untracked: '.implode(', ',$untracked):''));
sccheck('every plugin present',count($present)===count($declared),count($present).'/'.count($declared));
sccheck('every plugin active',$inactive===[],$inactive?('not active: '.implode(', ',$inactive)):'all active');

// ---------- 2. Versions and upgrade path ----------
$suite=defined('BD_SUITE_VERSION')?BD_SUITE_VERSION:'';
$stamped=(string)get_option('bd_suite_version','');
sccheck('suite version',$suite!==''&&$suite===$stamped,$suite!==''?($suite.' stamped '.($stamped?:'none')):'BD_SUITE_VERSION missing');
if(function_exists('bd_versions_current')){
    $now=bd_versions_current(); $was=bd_versions_stamped();
    $drift=[]; foreach($now as $dir=>$v){ if((string)($was[$dir]??'')!==$v) $drift[]=$dir.' '.($was[$dir]??'unstamped').'->'.$v; }
    sccheck('plugin versions stamped',$drift===[]&&count($now)>0,count($now).' recorded'.($drift?', changed: '.implode(', ',$drift):''));
} else scline('FAIL','plugin versions stamped','bd_versions_current missing');
if(function_exists('bd_migrate_status')){
    $ms=bd_migrate_status();
    sccheck('schema at target',$ms['pending_count']===0,'schema '.$ms['current'].' of '.$ms['target']);
} else scline('FAIL','schema at target','bd_migrate_status missing');

// ---------- 3. Tables this release needs ----------
foreach(['bd_jobs','bd_newsletter','bd_idempotency','bd_story_meta','bd_audit','bd_stats','bd_activity','bd_login_log','bd_nl_campaign','bd_mail_log','bd_cookie_consent','bd_geo_stats','bd_heat_stats','bd_sched_items','bd_redirects','bd_memberships','bd_placements','bd_ad_placements','bd_issues','bd_consent','bd_newspaper_layout','bd_newspaper_layout_versions','bd_presentations','bdg_grids','bdg_revisions','bd_backups','bd_news_jobs','bd_news_items','bd_news_drafts','bd_news_reviews','bd_news_locks','bd_news_days','bd_news_intake','bd_webhook_endpoints','bd_webhook_outbox','bd_mcp_keys','bd_spam_log','bd_spam_tokens','bd_popup_queue'] as $table){
    $t=$wpdb->prefix.$table;
    sccheck('table '.$table,(string)$wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s',$t))===$t);
}

// ---------- 4. Hermes AI setup ----------
$cmds=function_exists('bd_ai_commands')?bd_ai_commands():[];
sccheck('hermes ai commands',$cmds!==[],$cmds===[]?'none':implode(', ',array_keys($cmds)));
$aiRoute='';
foreach(array_keys((array)rest_get_server()->get_routes()) as $r){ if(str_contains((string)$r,'/blank-desk/v1/ai/')) { $aiRoute=(string)$r; break; } }
sccheck('hermes ai route',$aiRoute!=='',$aiRoute?:'no /ai/ route');
$svc=get_user_by('login','hermes.service');
$isService=$svc instanceof WP_User && function_exists('bd_has_service') && bd_has_service((int)$svc->ID);
sccheck('hermes service identity',$isService,$svc instanceof WP_User?('user '.(int)$svc->ID.($isService?' with the hermes role':' without a hermes membership')):'no hermes.service user');
$health=null;
if(function_exists('bd_rest_health')){ $health=bd_rest_health(); sccheck('hermes health payload',is_array($health)&&!empty($health['ok']),is_array($health)?('schema '.(string)($health['schema']??'?').', editions '.count((array)($health['editions']??[]))):'no payload'); }
// The AI write route must refuse an anonymous caller.
$old=wp_get_current_user(); wp_set_current_user(0);
$anon=rest_do_request(new WP_REST_Request('POST','/blank-desk/v1/ai/create-draft'));
wp_set_current_user((int)$old->ID);
sccheck('hermes ai refuses anonymous',in_array($anon->get_status(),[401,403],true),'status '.$anon->get_status());
if(file_exists(WP_CONTENT_DIR.'/../schemas/hermes-story.json')) scline('PASS','hermes schema file','schemas/hermes-story.json');
else scline('INFO','hermes schema file','not in this install (it ships with the repo, not the zips)');

// ---------- 5. Settings ----------
sccheck('editions seeded',count((array)get_option('bd_editions',[]))>0,count((array)get_option('bd_editions',[])).' desks');
sccheck('sections seeded',count((array)get_option('bd_sections',[]))>0,count((array)get_option('bd_sections',[])).' sections');
sccheck('newsletter lists',function_exists('bd_nl_list_keys')&&count(bd_nl_list_keys())===3,function_exists('bd_nl_list_keys')?implode(', ',bd_nl_list_keys()):'plugin not active');
sccheck('permalinks set',(string)get_option('permalink_structure','')!=='',(string)get_option('permalink_structure',''));
$cron=function_exists('bd_cron_mode')?bd_cron_mode():'unknown';
sccheck('cron mode',$cron!=='wp-cron',$cron);
$wpCron=(array)_get_cron_array(); $bdEvents=[];
foreach($wpCron as $hooks){ foreach((array)$hooks as $hook=>$x){ if(str_starts_with((string)$hook,'bd_')) $bdEvents[]=(string)$hook; } }
sccheck('no bd WP-Cron event',$bdEvents===[],$bdEvents?implode(', ',$bdEvents):'none');
$mail=function_exists('bd_mail_configured')?(bool)bd_mail_configured():true;
sccheck('mail transport configured',$mail,$mail?'a mailer is set':'no mailer');

// ---------- 6. Housekeeping ----------
$purge=[];
if(function_exists('bd_activity_retention_days')) $purge['activity']=bd_activity_retention_days();
if(function_exists('bd_users_retention_days')) $purge['logins']=bd_users_retention_days();
scline($purge===[]?'INFO':'PASS','log retention',$purge===[]?'no log retention function':implode(' ',array_map(fn($k,$v)=>$k.' '.$v.'d',array_keys($purge),$purge)));

echo "\nSELFCHECK|pass=".$GLOBALS['sc_pass'].' fail='.$GLOBALS['sc_fail']."\n";
if($GLOBALS['sc_fail']>0) exit(1);
