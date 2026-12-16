<?php
/**
 * Live checks for Blank Desk Breaking Popup. Run:
 * wp eval-file wp-content/plugins/blank-desk-breaking-popup/tests/live-breaking-popup.php --allow-root
 * The test creates its own stories, requests, endpoints and user, checks every
 * surface, then removes what it made and restores the settings option.
 */
defined('ABSPATH')||exit;
$GLOBALS['bdbp_ok']=0; $GLOBALS['bdbp_fail']=0;
function bdbp_check(string $name,bool $cond,string $detail=''): void {
    $GLOBALS[$cond?'bdbp_ok':'bdbp_fail']++;
    echo ($cond?'PASS':'FAIL').' '.$name.($detail!==''?' - '.$detail:'')."\n";
}
function bdbp_cmd(string $cmd,array $params=[],int $uid=0): array|WP_Error {
    if(!function_exists('bd_automation_run_ai_command')) return new WP_Error('bdbp_no_automation','Automation is not active');
    return bd_automation_run_ai_command($cmd,$uid>0?$uid:get_current_user_id(),$params,'test');
}

global $wpdb;
$table=bd_popup_table();
$prevUser=get_current_user_id();
$admin=(int)(get_users(['role'=>'administrator','number'=>1,'fields'=>'ID'])[0]??0);
wp_set_current_user($admin);
$stamp=(string)time().'-'.wp_rand(100,999);

$settingsBackup=get_option('bd_popup_settings','__missing__');
$maxOutboxId=(int)$wpdb->get_var("SELECT COALESCE(MAX(id),0) FROM {$wpdb->prefix}bd_webhook_outbox");
$maxAuditId=(int)$wpdb->get_var("SELECT COALESCE(MAX(id),0) FROM {$wpdb->prefix}bd_audit");
$madePosts=[]; $madePopupIds=[]; $epId=0; $tempEditor=0; $madeImportance=[];

$editorId=(int)(get_users(['role'=>'editor','number'=>1,'fields'=>'ID'])[0]??0);
if($editorId<1){
    require_once ABSPATH.'wp-admin/includes/user.php';
    $editorId=(int)wp_insert_user([
        'user_login'=>'bd_popup_editor_'.str_replace('-','_',$stamp),
        'user_pass'=>wp_generate_password(24,true,true),
        'user_email'=>'bd_popup_editor_'.str_replace('-','_',$stamp).'@example.invalid',
        'role'=>'editor',
    ]);
    if($editorId>0) $tempEditor=$editorId;
}

$mkPost=function(string $title,string $status,string $desk,string $lang,string $lead='') use (&$madePosts): int {
    $id=(int)wp_insert_post([
        'post_type'=>'post','post_status'=>$status,
        'post_title'=>$title.' '.($GLOBALS['bdbp_stamp'] ?? ''),
        'post_content'=>'Body for '.$title,
        'post_excerpt'=>'',
        'post_name'=>sanitize_title($title.'-'.($GLOBALS['bdbp_stamp'] ?? '')),
    ]);
    if($id>0){
        $madePosts[]=$id;
        update_post_meta($id,'bd_edition',$desk);
        update_post_meta($id,'bd_language',$lang);
        update_post_meta($id,'bd_primary_section','economy');
        if($lead!=='') update_post_meta($id,'bd_lead',$lead);
    }
    return $id;
};
$GLOBALS['bdbp_stamp']=$stamp;
$setTier=function(int $id,string $tier) use ($admin,&$madeImportance): string {
    if(function_exists('bd_importance_set')){
        bd_importance_set($id,['tier'=>$tier,'score'=>80,'popup_allowed'=>true],$admin,'test');
        $madeImportance[]=$id;
    }
    return $tier;
};
$hookCounts=['requested'=>0,'approved'=>0,'rejected'=>0,'cancelled'=>0,'shown'=>0,'dismissed'=>0];
add_action('bd_popup_requested',function() use (&$hookCounts): void { $hookCounts['requested']++; },10,2);
add_action('bd_popup_approved',function() use (&$hookCounts): void { $hookCounts['approved']++; },10,3);
add_action('bd_popup_rejected',function() use (&$hookCounts): void { $hookCounts['rejected']++; },10,3);
add_action('bd_popup_cancelled',function() use (&$hookCounts): void { $hookCounts['cancelled']++; },10,3);
add_action('bd_popup_shown',function() use (&$hookCounts): void { $hookCounts['shown']++; },10,1);
add_action('bd_popup_dismissed',function() use (&$hookCounts): void { $hookCounts['dismissed']++; },10,1);

// 1. Plugin loaded, table shape and commands.
bdbp_check('plugin-active',function_exists('bd_popup_request')&&function_exists('bd_popup_approve')&&function_exists('bd_popup_front_record'));
bdbp_check('table-exists',(string)$wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s',$table))===$table);
$cols=array_map('strval',(array)$wpdb->get_col("DESCRIBE $table"));
$wanted=['story_id','desk','language','tier','state','requested_by','requested_source','reviewed_by','reviewed_at','review_note','expires_at','shown_at','dismissed_at','created_at','updated_at'];
bdbp_check('table-columns',array_diff($wanted,$cols)===[]);
$reg=function_exists('bd_hermes_command_registry')?bd_hermes_command_registry():[];
bdbp_check('commands-registered',isset($reg['list-popup-queue'],$reg['request-popup'],$reg['cancel-popup'],$reg['get-popup-settings'],$reg['save-popup-settings'],$reg['preview-popup']));
bdbp_check('command-abilities',isset($reg['list-popup-queue'])&&$reg['list-popup-queue']['ability']==='popup:read'&&$reg['request-popup']['ability']==='popup:write'&&$reg['preview-popup']['kind']==='read');
bdbp_check('guard-scopes',function_exists('bd_guard_service_scopes')?in_array('popup:read',constant('BD_GUARD_SCOPES'),true)&&in_array('popup:write',constant('BD_GUARD_SCOPES'),true):true);
bdbp_check('events-catalog',function_exists('bd_events_catalog')?isset(bd_events_catalog()['popup.requested'],bd_events_catalog()['popup.shown'],bd_events_catalog()['popup.dismissed']):true);

// 2. Test stories and one test webhook endpoint.
$story1=$mkPost('Breaking Popup Live Story One','publish','rome','it','First lead for the breaking popup live test.');
$readerStory=$mkPost('Breaking Popup Live Reader Decoy','publish','rome','it','Decoy lead.');
$story2=$mkPost('Breaking Popup Live Story Two','publish','rome','it','Second lead.');
$story3=$mkPost('Breaking Popup Live Story Three','publish','rome','it','Third lead.');
$draftStory=$mkPost('Breaking Popup Live Draft','draft','rome','it','Draft lead.');
$otherStory=$mkPost('Breaking Popup Live London','publish','london','en','London lead.');
bdbp_check('stories-created',$story1>0&&$readerStory>0&&$story2>0&&$story3>0&&$draftStory>0&&$otherStory>0);
$nowStamp=gmdate('Y-m-d H:i:s');
$wpdb->insert($wpdb->prefix.'bd_webhook_endpoints',[
    'name'=>'breaking-popup-test-'.$stamp,'url'=>'https://example.invalid/hook','secret'=>'test-secret',
    'events'=>wp_json_encode(['popup.*']),'active'=>1,'created_at'=>$nowStamp,'updated_at'=>$nowStamp,
]);
$epId=(int)$wpdb->insert_id;

// 3. Settings: defaults, per-desk override, validation and commands.
$saved=bd_popup_save_settings('rome',[
    'enabled'=>true,'min_tier'=>'important','cooldown_minutes'=>10,'quiet_start'=>'','quiet_end'=>'',
    'expiry_minutes'=>60,'max_per_session'=>2,'auto_approve_level_a_breaking'=>false,
],$admin,'test');
bdbp_check('settings-saved',is_array($saved)&&$saved['min_tier']==='important'&&$saved['cooldown_minutes']===10&&$saved['max_per_session']===2&&$saved['expiry_minutes']===60,'error='.(is_wp_error($saved)?$saved->get_error_message():'none'));
bdbp_check('settings-per-desk',bd_popup_settings('rome')['min_tier']==='important'&&bd_popup_settings('london')['min_tier']==='breaking'&&bd_popup_settings('rome')['enabled']===true);
bdbp_check('settings-validation',is_wp_error(bd_popup_save_settings('rome',['quiet_start'=>'25:00'],$admin,'test'))&&is_wp_error(bd_popup_save_settings('rome',['min_tier'=>'urgent'],$admin,'test'))&&is_wp_error(bd_popup_save_settings('rome',['cooldown_minutes'=>-1],$admin,'test')));
$cmdGet=bdbp_cmd('get-popup-settings',['desk'=>'rome'],$admin);
bdbp_check('command-get-settings',!is_wp_error($cmdGet)&&!empty($cmdGet['ok'])&&($cmdGet['settings']['min_tier']??'')==='important',is_wp_error($cmdGet)?$cmdGet->get_error_message():'');
$cmdSave=bdbp_cmd('save-popup-settings',['desk'=>'rome','cooldown_minutes'=>12,'quiet_start'=>'','quiet_end'=>''],$admin);
bdbp_check('command-save-settings',!is_wp_error($cmdSave)&&($cmdSave['settings']['cooldown_minutes']??0)===12&&($cmdSave['settings']['min_tier']??'')==='important',is_wp_error($cmdSave)?$cmdSave->get_error_message():'');

// 4. Request validation, queue row, event and commands.
$setTier($story1,'important');
$setTier($story2,'breaking');
$setTier($story3,'breaking');
$req=bd_popup_request($story1,['tier'=>'breaking'],$admin,'test');
$expectedTier=function_exists('bd_importance_set')?'important':'breaking';
bdbp_check('request-pending',is_array($req)&&($req['state']??'')==='pending'&&$req['desk']==='rome'&&$req['language']==='it'&&$req['tier']===$expectedTier&&$req['story_id']===$story1,'error='.(is_wp_error($req)?$req->get_error_message():'none'));
$popup1=is_array($req)?(int)$req['id']:0;
if($popup1>0) $madePopupIds[]=$popup1;
bdbp_check('request-no-expiry-until-approved',is_array($req)&&$req['expires_at']===null);
bdbp_check('request-draft-refused',is_wp_error(bd_popup_request($draftStory,['tier'=>'breaking'],$admin,'test')));
bdbp_check('request-tier-minimum',is_wp_error(bd_popup_request($otherStory,['desk'=>'london','language'=>'en','tier'=>'routine'],$admin,'test')));
bd_popup_save_settings('london',['enabled'=>false],$admin,'test');
bdbp_check('request-disabled-desk',is_wp_error(bd_popup_request($otherStory,['desk'=>'london','language'=>'en','tier'=>'breaking'],$admin,'test')));
bdbp_check('request-duplicate-refused',is_wp_error(bd_popup_request($story1,['tier'=>'breaking'],$admin,'test')));
bdbp_check('hook-requested',$hookCounts['requested']===1,'calls '.$hookCounts['requested']);
$outRequested=(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}bd_webhook_outbox WHERE endpoint_id=%d AND event=%s",$epId,'popup.requested'));
bdbp_check('event-requested-queued',$outRequested>=1,'rows '.$outRequested);

$beforePreview=count(bd_popup_list(['desk'=>'rome','limit'=>200]));
$prev=bdbp_cmd('preview-popup',['story_id'=>$story1],$admin);
bdbp_check('command-preview',!is_wp_error($prev)&&!empty($prev['ok'])&&str_contains((string)($prev['html']??''),'Read story')&&str_contains((string)($prev['html']??''),get_the_title($story1))&&str_contains((string)($prev['html']??''),'New from'),is_wp_error($prev)?$prev->get_error_message():'');
bdbp_check('preview-no-queue-row',count(bd_popup_list(['desk'=>'rome','limit'=>200]))===$beforePreview);
$listCmd=bdbp_cmd('list-popup-queue',['desk'=>'rome','pending_only'=>true],$admin);
bdbp_check('command-list-queue',!is_wp_error($listCmd)&&(int)($listCmd['count']??0)>=1&&in_array($popup1,array_map(fn($r)=>(int)$r['id'],(array)($listCmd['popups']??[])),true));

// 5. Editor approval, expiry and commands.
$future=gmdate('Y-m-d H:i:s',time()+3600);
$approved=bd_popup_approve($popup1,$editorId,$future,'Approved for live test');
bdbp_check('approve-pending',is_array($approved)&&($approved['state']??'')==='approved'&&$approved['reviewed_by']===$editorId&&$approved['expires_at']===$future&&$approved['review_note']==='Approved for live test','error='.(is_wp_error($approved)?$approved->get_error_message():'none'));
bdbp_check('approve-bad-state',is_wp_error(bd_popup_approve($popup1,$editorId)));
bdbp_check('hook-approved',$hookCounts['approved']===1,'calls '.$hookCounts['approved']);

// 6. Front-end scope, rules, card markup and quiet hours.
$front=bd_popup_front_record(['desk'=>'rome','language'=>'it','mode'=>'landing','post_id'=>0]);
bdbp_check('front-landing-record',is_array($front)&&(int)$front['story_id']===$story1&&$front['headline']===get_the_title($story1)&&str_contains((string)$front['lead'],'First lead')&&str_contains((string)$front['eyebrow'],'New from')&&$front['url']!=='',is_array($front)?'':'none');
bdbp_check('front-wrong-desk-refused',bd_popup_front_record(['desk'=>'london','language'=>'en','mode'=>'landing','post_id'=>0])===null);
bdbp_check('front-wrong-language-refused',bd_popup_front_record(['desk'=>'rome','language'=>'en','mode'=>'landing','post_id'=>0])===null);
bdbp_check('front-global-refused',bd_popup_front_record(['desk'=>'global','language'=>'en','mode'=>'landing','post_id'=>0])===null);
bdbp_check('front-same-story-article-refused',bd_popup_front_record(['desk'=>'rome','language'=>'it','mode'=>'article','post_id'=>$story1])===null);
$frontArticle=bd_popup_front_record(['desk'=>'rome','language'=>'it','mode'=>'article','post_id'=>$readerStory]);
bdbp_check('front-desk-article-shows',is_array($frontArticle)&&(int)$frontArticle['story_id']===$story1);
bdbp_check('front-other-desk-article-refused',bd_popup_front_record(['desk'=>'rome','language'=>'it','mode'=>'article','post_id'=>$otherStory])===null);
$html=bd_popup_notice_html($front);
bdbp_check('card-html',str_contains($html,'id="bd-bp-popup"')&&str_contains($html,'role="region"')&&str_contains($html,'aria-labelledby="bd-bp-title"')&&str_contains($html,'data-bd-bp-close')&&str_contains($html,'data-bd-bp-link')&&str_contains($html,'Read story')&&str_contains($html,'data-event-url')&&str_contains($html,'hidden')&&str_contains($html,esc_html(get_the_title($story1))));
$frontSettings=bd_popup_settings('rome');
$quietNow=current_time('H:i');
$quietStart=gmdate('H:i',current_time('timestamp')-60);
$quietEnd=gmdate('H:i',current_time('timestamp')+120);
bd_popup_save_settings('rome',['quiet_start'=>$quietStart,'quiet_end'=>$quietEnd],$admin,'test');
bdbp_check('front-quiet-hours',bd_popup_front_record(['desk'=>'rome','language'=>'it','mode'=>'landing','post_id'=>0])===null,'now '.$quietNow.' window '.$quietStart.'-'.$quietEnd);
bd_popup_save_settings('rome',['quiet_start'=>'','quiet_end'=>'','min_tier'=>'breaking'],$admin,'test');
bdbp_check('front-min-tier',bd_popup_front_record(['desk'=>'rome','language'=>'it','mode'=>'landing','post_id'=>0])===null);
bd_popup_save_settings('rome',['min_tier'=>$frontSettings['min_tier']],$admin,'test');
bdbp_check('front-restored',bd_popup_front_record(['desk'=>'rome','language'=>'it','mode'=>'landing','post_id'=>0])!==null);

// 7. Reader events through the public REST route and webhook outbox.
$eventReq=function(string $event,int $storyId) use ($popup1): array {
    $r=new WP_REST_Request('POST','/blank-desk/v1/breaking-popup/event');
    $r->set_header('content-type','application/json');
    $r->set_body(wp_json_encode(['popup_id'=>$popup1,'story_id'=>$storyId,'event'=>$event]));
    $resp=rest_do_request($r);
    return ['status'=>$resp->get_status(),'data'=>$resp->get_data()];
};
$shown=$eventReq('shown',$story1);
bdbp_check('rest-event-shown',$shown['status']===200&&!empty($shown['data']['ok']),'status '.$shown['status']);
$dismissed=$eventReq('dismissed',$story1);
bdbp_check('rest-event-dismissed',$dismissed['status']===200&&!empty($dismissed['data']['ok']),'status '.$dismissed['status']);
$rowAfter=$wpdb->get_row($wpdb->prepare("SELECT * FROM $table WHERE id=%d",$popup1),ARRAY_A);
bdbp_check('reader-times-saved',is_array($rowAfter)&&!empty($rowAfter['shown_at'])&&!empty($rowAfter['dismissed_at']));
bdbp_check('rest-event-bad-name',$eventReq('closed',$story1)['status']===400);
bdbp_check('rest-event-wrong-story',$eventReq('shown',$story2)['status']===400);
$outShown=(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}bd_webhook_outbox WHERE endpoint_id=%d AND event=%s",$epId,'popup.shown'));
$outDismissed=(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}bd_webhook_outbox WHERE endpoint_id=%d AND event=%s",$epId,'popup.dismissed'));
bdbp_check('events-shown-dismissed-queued',$outShown>=1&&$outDismissed>=1,'shown '.$outShown.' dismissed '.$outDismissed);
bdbp_check('hooks-shown-dismissed',$hookCounts['shown']===1&&$hookCounts['dismissed']===1,'shown '.$hookCounts['shown'].' dismissed '.$hookCounts['dismissed']);

// 8. Cancel command, reject flow and command request/cancel by story.
$cancel1=bdbp_cmd('cancel-popup',['popup_id'=>$popup1,'note'=>'Cancel live test'],$admin);
bdbp_check('command-cancel-popup',!is_wp_error($cancel1)&&($cancel1['popup']['state']??'')==='cancelled',is_wp_error($cancel1)?$cancel1->get_error_message():'');
bdbp_check('cancel-bad-state',is_wp_error(bd_popup_cancel($popup1,$admin)));
bdbp_check('hook-cancelled',$hookCounts['cancelled']===1,'calls '.$hookCounts['cancelled']);
$cmdReq2=bdbp_cmd('request-popup',['story_id'=>$story2,'tier'=>'breaking','note'=>'From command'],$admin);
bdbp_check('command-request-popup',!is_wp_error($cmdReq2)&&($cmdReq2['popup']['state']??'')==='pending',is_wp_error($cmdReq2)?$cmdReq2->get_error_message():'');
$popup2=is_array($cmdReq2)?(int)($cmdReq2['popup']['id']??0):0;
if($popup2>0) $madePopupIds[]=$popup2;
$rejected=bd_popup_reject($popup2,$editorId,'Not needed');
bdbp_check('reject-pending',is_array($rejected)&&($rejected['state']??'')==='rejected'&&$rejected['review_note']==='Not needed','error='.(is_wp_error($rejected)?$rejected->get_error_message():'none'));
bdbp_check('reject-bad-state',is_wp_error(bd_popup_reject($popup2,$editorId)));
bdbp_check('hook-rejected',$hookCounts['rejected']===1,'calls '.$hookCounts['rejected']);
$cmdReq2b=bdbp_cmd('request-popup',['story_id'=>$story2,'tier'=>'breaking'],$admin);
$popup2b=is_array($cmdReq2b)?(int)($cmdReq2b['popup']['id']??0):0;
if($popup2b>0) $madePopupIds[]=$popup2b;
$cancelStory=bdbp_cmd('cancel-popup',['story_id'=>$story2],$admin);
bdbp_check('command-cancel-by-story',!is_wp_error($cancelStory)&&($cancelStory['popup']['state']??'')==='cancelled',is_wp_error($cancelStory)?$cancelStory->get_error_message():'');

// 9. Optional level A auto-approval for a breaking story.
bd_popup_save_settings('rome',['auto_approve_level_a_breaking'=>true],$admin,'test');
$auto=bd_popup_request($story3,['tier'=>'breaking','role_level'=>'A'],$admin,'test');
bdbp_check('auto-approve-level-a',is_array($auto)&&($auto['state']??'')==='approved'&&!empty($auto['expires_at'])&&$auto['reviewed_by']===$admin,'error='.(is_wp_error($auto)?$auto->get_error_message():'none'));
$popup3=is_array($auto)?(int)$auto['id']:0;
if($popup3>0) $madePopupIds[]=$popup3;
$levelB=bd_popup_request($story2,['tier'=>'breaking','role_level'=>'B'],$admin,'test');
bdbp_check('auto-approve-level-b-waits',is_array($levelB)&&($levelB['state']??'')==='pending','error='.(is_wp_error($levelB)?$levelB->get_error_message():'none'));
$popupB=is_array($levelB)?(int)$levelB['id']:0;
if($popupB>0) $madePopupIds[]=$popupB;
if($popupB>0) bd_popup_cancel($popupB,$admin,'test cleanup');

// 10. Expiry moves an approved popup to expired and hides it from readers.
$past=gmdate('Y-m-d H:i:s',time()-300);
$wpdb->update($table,['expires_at'=>$past],['id'=>$popup3]);
$hist=bdbp_cmd('list-popup-queue',['desk'=>'rome','history_only'=>true,'limit'=>100],$admin);
$expiredRow=null;
if(is_array($hist)) foreach((array)($hist['popups']??[]) as $r) if((int)$r['id']===$popup3) $expiredRow=$r;
bdbp_check('expiry-marks-expired',is_array($expiredRow)&&($expiredRow['state']??'')==='expired');
bdbp_check('expired-hidden-from-front',bd_popup_front_record(['desk'=>'rome','language'=>'it','mode'=>'landing','post_id'=>0])===null);
bdbp_check('expired-event-refused',is_wp_error(bd_popup_record_event($popup3,$story3,'shown')));

// 11. Admin screens render plain markup.
$pendingForScreen=bd_popup_request($story2,['tier'=>'breaking'],$admin,'test');
$pendingScreenId=is_array($pendingForScreen)?(int)$pendingForScreen['id']:0;
if($pendingScreenId>0) $madePopupIds[]=$pendingScreenId;
$_GET['desk']='rome';
$queueHtml='';
if(current_user_can('edit_posts')){
    ob_start(); bd_popup_admin_queue(); $queueHtml=(string)ob_get_clean();
}
bdbp_check('admin-queue-screen',str_contains($queueHtml,'Popup Queue')&&str_contains($queueHtml,get_the_title($story2))&&str_contains($queueHtml,'Approve')&&str_contains($queueHtml,'Reject'));
$rulesHtml='';
if(current_user_can('bd_manage_popup')){
    ob_start(); bd_popup_admin_rules(); $rulesHtml=(string)ob_get_clean();
}
unset($_GET['desk']);
bdbp_check('admin-rules-screen',str_contains($rulesHtml,'Popup Rules')&&str_contains($rulesHtml,'Minimum tier')&&str_contains($rulesHtml,'Preview'));
$historyHtml='';
ob_start(); bd_popup_admin_history(); $historyHtml=(string)ob_get_clean();
bdbp_check('admin-history-screen',str_contains($historyHtml,'Popup History')&&str_contains($historyHtml,'Cancelled')&&str_contains($historyHtml,'Expired'));

// 12. Cleanup test data and restore settings.
if($madePopupIds!==[]) $wpdb->query("DELETE FROM $table WHERE id IN (".implode(',',array_map('intval',$madePopupIds)).")");
if($madePosts!==[]) $wpdb->query("DELETE FROM $table WHERE story_id IN (".implode(',',array_map('intval',$madePosts)).")");
foreach($madePosts as $pid) wp_delete_post($pid,true);
if($madeImportance!==[]&&function_exists('bd_importance_clear')) foreach(array_unique($madeImportance) as $pid) bd_importance_clear($pid,$admin,'test');
if($epId>0){
    $wpdb->delete($wpdb->prefix.'bd_webhook_outbox',['endpoint_id'=>$epId]);
    $wpdb->delete($wpdb->prefix.'bd_webhook_endpoints',['id'=>$epId]);
}
$wpdb->query($wpdb->prepare("DELETE FROM {$wpdb->prefix}bd_webhook_outbox WHERE id>%d AND event LIKE 'popup.%%'",$maxOutboxId));
$wpdb->query($wpdb->prepare("DELETE FROM {$wpdb->prefix}bd_audit WHERE id>%d AND target LIKE 'popup:%%'",$maxAuditId));
if($settingsBackup==='__missing__') delete_option('bd_popup_settings');
else update_option('bd_popup_settings',$settingsBackup,false);
if($tempEditor>0) wp_delete_user($tempEditor);
wp_set_current_user($prevUser);

echo "\n".$GLOBALS['bdbp_ok'].' passed, '.$GLOBALS['bdbp_fail']." failed\n";
exit($GLOBALS['bdbp_fail']?1:0);
