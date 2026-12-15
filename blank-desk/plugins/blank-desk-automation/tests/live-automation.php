<?php
/**
 * Live checks for automation: mapped commands, shared permission gate, bulk
 * section move, distribution queue, ads/media proposals and the admin screen.
 * Run: wp eval-file wp-content/plugins/blank-desk-automation/tests/live-automation.php
 */
defined('ABSPATH')||exit;
$GLOBALS['au_ok']=0; $GLOBALS['au_fail']=0;
function aucheck(string $name,bool $cond,string $detail=''):void{ $GLOBALS[$cond?'au_ok':'au_fail']++; echo ($cond?'PASS':'FAIL').' '.$name.($detail!==''?' — '.$detail:'')."\n"; }
global $wpdb;
$adminId=(int)(get_users(['role'=>'administrator','number'=>1,'fields'=>'ID'])[0]??0);
$chief=get_user_by('login','rome.chief'); $brussels=get_user_by('login','brussels.chief');
$hermes=get_user_by('login','hermes.service');
wp_set_current_user($adminId);
$stamp=(string)time();

// --- the command map and the published schema agree ---
$cmds=bd_ai_commands();
$schema=json_decode((string)@file_get_contents(dirname(__DIR__).'/schemas/commands.json'),true)?:[];
$schemaCmds=array_map('strval',(array)($schema['commands']??[]));
aucheck('automation-command-count', count($cmds)>=16 && isset($cmds['search-stories'],$cmds['save-editions']), (string)count($cmds));
aucheck('automation-schema-covers-map', $schemaCmds!==[] && array_diff($schemaCmds,array_keys($cmds))===[], implode(',',array_diff($schemaCmds,array_keys($cmds))));
aucheck('automation-map-covers-schema', array_diff(array_keys($cmds),$schemaCmds)===[], implode(',',array_diff(array_keys($cmds),$schemaCmds)));

// --- shared permission gate: admin, desk chief, service, subscriber ---
$sub=(int)wp_insert_user(['user_login'=>'automation.reader.'.$stamp,'user_email'=>'automation.'.$stamp.'@example.invalid','user_pass'=>wp_generate_password(24,true,true),'role'=>'subscriber']);
aucheck('automation-admin-allowed', bd_automation_authorize($adminId,'stories:plan')===true);
aucheck('automation-subscriber-denied', bd_automation_authorize($sub,'stories:plan')===false);

// --- bulk section move through the REST service ---
$s1=(int)wp_insert_post(['post_type'=>'bd_story','post_title'=>'Automation Move One '.$stamp,'post_name'=>'automation-move-one-'.$stamp,'post_status'=>'draft','post_content'=>'']);
$s2=(int)wp_insert_post(['post_type'=>'bd_story','post_title'=>'Automation Move Two '.$stamp,'post_name'=>'automation-move-two-'.$stamp,'post_status'=>'draft','post_content'=>'']);
foreach([$s1,$s2] as $sid){ update_post_meta($sid,'bd_edition','rome'); update_post_meta($sid,'bd_language','it'); update_post_meta($sid,'bd_primary_section','economy'); update_post_meta($sid,'bd_revision',1); }
wp_set_current_user((int)$chief->ID);
$req=new WP_REST_Request('POST','/blank-desk/v1/stories/bulk-section');
$req->set_header('content-type','application/json'); $req->set_body(wp_json_encode(['ids'=>[$s1,$s2],'section'=>'business']));
$move=bd_rest_bulk_section($req);
aucheck('automation-bulk-move-service', is_array($move)&&($move['ok']??false)===true&&get_post_meta($s1,'bd_primary_section',true)==='business'&&get_post_meta($s2,'bd_primary_section',true)==='business', is_wp_error($move)?$move->get_error_code():json_encode($move));
wp_set_current_user($sub);
$deny=bd_rest_bulk_section($req);
aucheck('automation-bulk-move-subscriber-403', is_wp_error($deny)&&$deny->get_error_code()==='bd_denied');
$denyCmd=bd_automation_run_ai_command('bulk-move-section',$sub,['ids'=>[$s1],'section'=>'culture']);
aucheck('automation-command-same-gate', is_wp_error($denyCmd)&&$denyCmd->get_error_code()==='bd_denied');
wp_set_current_user($adminId);
$okCmd=bd_automation_run_ai_command('bulk-move-section',$adminId,['ids'=>[$s1],'section'=>'culture']);
aucheck('automation-command-admin-runs', is_array($okCmd)&&isset($okCmd['results'])&&get_post_meta($s1,'bd_primary_section',true)==='culture');

// --- Cowboy uses the same gate ---
putenv('BD_COWBOY_MOCK=1');
wp_set_current_user($sub);
aucheck('automation-cowboy-subscriber-denied', (bd_cowboy_execute('search-stories',['edition'=>'rome'])['error']??'')==='denied');
wp_set_current_user($adminId);
aucheck('automation-cowboy-admin-runs', (bd_cowboy_execute('search-stories',['edition'=>'rome'])['ok']??false)===true);
putenv('BD_COWBOY_MOCK');

// --- distribution queue command, approval and final URL ---
$pub=(int)wp_insert_post(['post_type'=>'bd_story','post_title'=>'Automation Share '.$stamp,'post_name'=>'automation-share-'.$stamp,'post_status'=>'publish','post_content'=>'']);
update_post_meta($pub,'bd_edition','rome'); update_post_meta($pub,'bd_language','it'); update_post_meta($pub,'bd_primary_section','economy');
$share=bd_automation_run_ai_command('queue-post',$adminId,['id'=>$pub,'provider'=>'x']);
$jobId=(int)($share['job_id']??0);
$jrow=$jobId?$wpdb->get_row($wpdb->prepare("SELECT * FROM {$wpdb->prefix}bd_jobs WHERE id=%d",$jobId),ARRAY_A):[];
aucheck('automation-queue-post-pending', is_array($share)&&$jobId>0&&($share['status']??'')==='pending_approval'&&($jrow['target']??'')===bd_story_url($pub), json_encode($share));
$appr=bd_social_approve($jobId,$adminId);
aucheck('automation-queue-post-approved', ($appr['ok']??false)===true&&($appr['url']??'')===bd_story_url($pub)&&(string)$wpdb->get_var($wpdb->prepare("SELECT status FROM {$wpdb->prefix}bd_jobs WHERE id=%d",$jobId))==='queued');

$nl=bd_automation_run_ai_command('queue-newsletter',$adminId,['edition'=>'rome','language'=>'it','stories'=>[$pub]]);
$nlId=(int)($nl['job_id']??0);
aucheck('automation-queue-newsletter', is_array($nl)&&$nlId>0&&(string)$wpdb->get_var($wpdb->prepare("SELECT kind FROM {$wpdb->prefix}bd_jobs WHERE id=%d",$nlId))==='newsletter', json_encode($nl));

// --- ads and media proposals are authorized commands; approval stays with the operator ---
$ad=bd_automation_run_ai_command('propose-placement',$adminId,['slot'=>'front_grid','size'=>'300x250','unit'=>'ca-pub-AUTO'.$stamp,'campaign'=>'auto-'.$stamp,'active'=>1]);
$adId=(int)($ad['id']??0);
aucheck('automation-propose-placement', is_array($ad)&&$adId>0&&($ad['approval']??'')==='pending');
if($adId>0) bd_ad_placement_delete($adId);
$yt=bd_automation_run_ai_command('queue-youtube-upload',$adminId,['media_id'=>31,'language'=>'it']);
$ytId=(int)($yt['job_id']??0);
aucheck('automation-queue-youtube', is_array($yt)&&$ytId>0&&($yt['privacy']??'')==='private'&&array_key_exists('approval',$yt) && $yt['approval']===null);
$pw=bd_automation_run_ai_command('propose-paywall',$adminId,['id'=>$pub,'paywall_status'=>'paid']);
aucheck('automation-propose-paywall', is_array($pw)&&($pw['paywall_status']??'')==='paid'&&get_post_meta($pub,'bd_paywall_status',true)==='paid');

// --- newsletter Hermes commands: draft and Morning mail through the shared gate ---
$nlDraft=bd_automation_run_ai_command('draft-newsletter',$adminId,['list_key'=>'rome-en','subject'=>'Automation draft '.$stamp,'body'=>'<p>Draft from automation</p>']);
aucheck('automation-draft-newsletter',is_array($nlDraft)&&($nlDraft['ok']??false)===true&&($nlDraft['status']??'')==='draft',is_wp_error($nlDraft)?$nlDraft->get_error_code():json_encode($nlDraft));
$nlDid=(int)($nlDraft['id']??0);
delete_option('bd_nl_morning_enabled');
$nlMorn=bd_automation_run_ai_command('queue-morning-mail',$adminId,['list_key'=>'rome-it']);
$nmRes=$nlMorn['results']['rome-it']??[];
aucheck('automation-morning-mail-off-respected',is_array($nlMorn)&&($nlMorn['ok']??false)===true&&($nmRes['queued']??true)===false,json_encode($nmRes));
if($nlDid>0) $wpdb->delete($wpdb->prefix.'bd_nl_campaign',['id'=>$nlDid]);

// --- the admin screen is registered and renders the same command list ---
wp_set_current_user($adminId);
do_action('admin_menu');
global $submenu;
$slugs=array_column((array)($submenu['bd']??[]),2);
aucheck('automation-admin-menu', in_array('bd-automation',$slugs,true), implode(',',$slugs));
ob_start(); bd_admin_automation(); $html=(string)ob_get_clean();
aucheck('automation-admin-screen', str_contains($html,'Automation')&&str_contains($html,'bulk-move-section')&&str_contains($html,'queue-post'));

// --- cleanup ---
foreach(array_filter([$jobId,$nlId,$ytId]) as $jid) $wpdb->delete("{$wpdb->prefix}bd_jobs",['id'=>$jid]);
foreach([$s1,$s2,$pub] as $sid) if($sid>0) wp_delete_post($sid,true);
wp_delete_user($sub);
delete_user_meta($adminId,'bd_service_scopes');
echo "\n".$GLOBALS['au_ok'].' passed, '.$GLOBALS['au_fail']." failed\n";
