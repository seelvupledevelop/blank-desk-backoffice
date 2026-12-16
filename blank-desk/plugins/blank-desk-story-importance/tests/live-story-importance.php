<?php
/**
 * Live checks for Blank Desk Story Importance. Run:
 * wp eval-file wp-content/plugins/blank-desk-story-importance/tests/live-story-importance.php --allow-root
 * The test creates one story, checks every surface, then removes what it made.
 */
defined('ABSPATH')||exit;
$GLOBALS['bdsi_ok']=0; $GLOBALS['bdsi_fail']=0;
function bdsi_check(string $name,bool $cond,string $detail=''): void {
    $GLOBALS[$cond?'bdsi_ok':'bdsi_fail']++;
    echo ($cond?'PASS':'FAIL').' '.$name.($detail!==''?' - '.$detail:'')."\n";
}
function bdsi_ai(string $cmd,array $body=[]): array {
    $r=new WP_REST_Request('POST','/blank-desk/v1/ai/'.$cmd);
    $r->set_param('command',$cmd);
    $r->set_header('content-type','application/json');
    $r->set_body(wp_json_encode($body));
    $resp=rest_do_request($r);
    return ['status'=>$resp->get_status(),'data'=>$resp->get_data()];
}

global $wpdb;
$table=bd_importance_table();
$prevUser=get_current_user_id();
$admin=(int)(get_users(['role'=>'administrator','number'=>1,'fields'=>'ID'])[0]??0);
wp_set_current_user($admin);

// 1. Plugin loaded and table shape.
bdsi_check('plugin-active',function_exists('bd_importance_get')&&function_exists('bd_importance_set'));
bdsi_check('table-exists',(string)$wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s',$table))===$table);
$cols=array_map('strval',(array)$wpdb->get_col("DESCRIBE $table"));
$wanted=['story_id','revision','desk','language','tier','score','reasons','evidence','popup_allowed','popup_priority','popup_expires_at','homepage_weight','manual','importance_version','updated_by','created_at','updated_at'];
bdsi_check('table-columns',array_diff($wanted,$cols)===[]);
bdsi_check('table-unique-story-key',(string)$wpdb->get_var("SHOW INDEX FROM $table WHERE Key_name='story_id'")!=='');

// 2. Make a test story.
$stamp=(string)time();
$postId=(int)wp_insert_post([
    'post_title'=>'Importance live test '.$stamp,
    'post_content'=>'Test story body.',
    'post_status'=>'publish',
    'post_type'=>'post',
    'post_name'=>'importance-live-test-'.$stamp,
]);
bdsi_check('test-story-created',$postId>0);
update_post_meta($postId,'bd_edition','rome');
update_post_meta($postId,'bd_language','it');

$hookCalls=0;
add_action('bd_importance_changed',function() use (&$hookCalls): void { $hookCalls++; },10,4);

// 3. Default record.
$default=bd_importance_get($postId);
bdsi_check('default-record',($default['exists']??true)===false&&$default['tier']==='routine'&&$default['score']===0);

// 4. Save full record; check table, meta cache, action and outbox event.
$future=gmdate('Y-m-d H:i:s',time()+3600);
$nowStamp=gmdate('Y-m-d H:i:s');
$epBefore=(int)$wpdb->get_var("SELECT COALESCE(MAX(id),0) FROM {$wpdb->prefix}bd_webhook_endpoints");
$wpdb->insert($wpdb->prefix.'bd_webhook_endpoints',[
    'name'=>'story-importance-test-'.$stamp,'url'=>'https://example.invalid/hook','secret'=>'test-secret',
    'events'=>wp_json_encode(['story.importance_changed']),'active'=>1,
    'created_at'=>$nowStamp,'updated_at'=>$nowStamp,
]);
$epId=(int)$wpdb->insert_id;
$saved=bd_importance_set($postId,[
    'tier'=>'important','score'=>72,'reasons'=>"affects local transport\nofficial document",
    'evidence'=>['https://example.org/doc'],'popup_allowed'=>true,'popup_priority'=>80,
    'popup_expires_at'=>$future,'homepage_weight'=>65,
],$admin,'test');
bdsi_check('set-full-record',is_array($saved)&&($saved['tier']??'')==='important'&&($saved['score']??0)===72,'error='.(is_wp_error($saved)?$saved->get_error_message():'none'));
bdsi_check('set-reasons-split',$saved['reasons']===['affects local transport','official document']);
bdsi_check('set-version-bumped',($saved['importance_version']??'')==='1'&&($saved['revision']??0)===1);
$row=$wpdb->get_row($wpdb->prepare("SELECT * FROM $table WHERE story_id=%d",$postId),ARRAY_A);
bdsi_check('table-row-written',is_array($row)&&(string)$row['tier']==='important'&&(int)$row['score']===72&&(int)$row['popup_allowed']===1&&(int)$row['homepage_weight']===65);
bdsi_check('table-desk-language-from-post',is_array($row)&&$row['desk']==='rome'&&$row['language']==='it');
bdsi_check('meta-cache-score',(int)get_post_meta($postId,'bd_importance_score',true)===72);
bdsi_check('meta-cache-tier',(string)get_post_meta($postId,'bd_importance_tier',true)==='important');
bdsi_check('meta-cache-reasons',json_decode((string)get_post_meta($postId,'bd_importance_reasons',true),true)===['affects local transport','official document']);
bdsi_check('hook-fired-once',$hookCalls===1,'calls '.$hookCalls);
$outbox=(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}bd_webhook_outbox WHERE endpoint_id=%d AND event=%s",$epId,'story.importance_changed'));
bdsi_check('webhook-event-queued',$outbox>=1,'rows '.$outbox);
$wpdb->delete($wpdb->prefix.'bd_webhook_outbox',['endpoint_id'=>$epId]);
$wpdb->delete($wpdb->prefix.'bd_webhook_endpoints',['id'=>$epId]);

// 5. Partial update keeps the other fields.
$partial=bd_importance_set($postId,['homepage_weight'=>90],$admin,'test');
bdsi_check('partial-keeps-tier',$partial['tier']==='important'&&$partial['score']===72&&$partial['homepage_weight']===90);
bdsi_check('partial-version-bumped',$partial['importance_version']==='2');
$byScore=bd_importance_set($postId,['score'=>85],$admin,'test');
bdsi_check('score-only-sets-tier',$byScore['tier']==='breaking'&&$byScore['score']===85);

// 6. Invalid input returns WP_Error and changes nothing.
$bad=bd_importance_set($postId,['tier'=>'urgent'],$admin,'test');
bdsi_check('invalid-tier-rejected',is_wp_error($bad));
$badDate=bd_importance_set($postId,['popup_expires_at'=>'not-a-date'],$admin,'test');
bdsi_check('invalid-expiry-rejected',is_wp_error($badDate));
bdsi_check('invalid-changed-nothing',bd_importance_get($postId)['tier']==='breaking');

// 7. Popup gate helper and filter.
bdsi_check('popup-allowed-now',bd_importance_should_popup($postId)===true);
$past=gmdate('Y-m-d H:i:s',time()-60);
bd_importance_set($postId,['popup_expires_at'=>$past],$admin,'test');
bdsi_check('popup-expired-false',bd_importance_should_popup($postId)===false);
bd_importance_set($postId,['popup_expires_at'=>$future],$admin,'test');
$filterFn=function(bool $allowed): bool { return false; };
add_filter('bd_importance_should_popup',$filterFn,10,1);
bdsi_check('popup-filter-can-block',bd_importance_should_popup($postId)===false);
remove_filter('bd_importance_should_popup',$filterFn,10);

// 8. List and filters.
$list=bd_importance_list(['desk'=>'rome','language'=>'it','tier'=>'breaking']);
$ids=array_map(fn($r)=>(int)$r['story_id'],$list);
bdsi_check('list-finds-story',in_array($postId,$ids,true),'count '.count($list));
$listRow=$list[array_search($postId,$ids,true)]??[];
bdsi_check('list-row-has-story-fields',($listRow['title']??'')!==''&&($listRow['status']??'')==='publish'&&($listRow['url']??'')!=='');
bdsi_check('list-tier-filter-excludes',!in_array($postId,array_map(fn($r)=>(int)$r['story_id'],bd_importance_list(['tier'=>'routine'])),true));
bdsi_check('list-min-score-filters',!in_array($postId,array_map(fn($r)=>(int)$r['story_id'],bd_importance_list(['min_score'=>90])),true));

// 9. Hermes commands: registry, REST read/write/clear, schema check.
if(function_exists('bd_hermes_command_registry')){
    $reg=bd_hermes_command_registry();
    bdsi_check('commands-registered',isset($reg['get-story-importance'],$reg['set-story-importance'],$reg['list-important-stories'],$reg['clear-story-importance']));
    bdsi_check('command-abilities',$reg['get-story-importance']['ability']==='importance:read'&&$reg['set-story-importance']['ability']==='importance:write'&&$reg['clear-story-importance']['kind']==='destructive');
    $get=bdsi_ai('get-story-importance',['story_id'=>$postId]);
    bdsi_check('rest-get',($get['status']??0)===200&&(($get['data']['result']['importance']['score']??-1)===85),'status '.($get['status']??'?'));
    $set=bdsi_ai('set-story-importance',['story_id'=>$postId,'tier'=>'notable','score'=>45,'reasons'=>['test reason']]);
    bdsi_check('rest-set',($set['status']??0)===200&&(($set['data']['result']['importance']['tier']??'')==='notable'&&($set['data']['result']['importance']['score']??0)===45),'status '.($set['status']??'?'));
    $badSet=bdsi_ai('set-story-importance',['story_id'=>$postId,'tier'=>'urgent']);
    bdsi_check('rest-schema-rejects-bad-tier',($badSet['status']??0)===400,'status '.($badSet['status']??'?'));
    $listCmd=bdsi_ai('list-important-stories',['desk'=>'rome','tier'=>'notable']);
    $listIds=array_map(fn($r)=>(int)$r['story_id'],(array)($listCmd['data']['result']['stories']??[]));
    bdsi_check('rest-list',($listCmd['status']??0)===200&&in_array($postId,$listIds,true),'status '.($listCmd['status']??'?'));
    $noConfirm=bdsi_ai('clear-story-importance',['story_id'=>$postId]);
    bdsi_check('rest-clear-needs-confirm',($noConfirm['status']??0)===412,'status '.($noConfirm['status']??'?'));
    $confirm=bdsi_ai('clear-story-importance',['story_id'=>$postId,'confirm'=>true]);
    bdsi_check('rest-clear',($confirm['status']??0)===200&&(($confirm['data']['result']['cleared']??false)===true),'status '.($confirm['status']??'?'));
    bdsi_check('clear-removed-row',(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $table WHERE story_id=%d",$postId))===0);
    bdsi_check('clear-removed-meta',(string)get_post_meta($postId,'bd_importance_tier',true)==='');
    $getGone=bdsi_ai('get-story-importance',['story_id'=>$postId]);
    bdsi_check('get-after-clear-default',($getGone['status']??0)===200&&(($getGone['data']['result']['importance']['exists']??true)===false));
} else {
    bdsi_check('commands-registered',false,'automation plugin not active');
}

// 10. Metadata box registered for posts.
bdsi_check('meta-box-hook',has_action('add_meta_boxes','bd_importance_add_meta_box')!==false);

// Cleanup.
wp_delete_post($postId,true);
$wpdb->delete($table,['story_id'=>$postId]);
bd_importance_delete_meta($postId);
wp_set_current_user($prevUser);
echo "\nSTORY IMPORTANCE: {$GLOBALS['bdsi_ok']} passed, {$GLOBALS['bdsi_fail']} failed\n";
