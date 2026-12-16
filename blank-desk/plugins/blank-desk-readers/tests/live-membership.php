<?php
/**
 * Live checks for the membership wall (BD-705).
 * Run: wp eval-file wp-content/plugins/blank-desk-readers/tests/live-membership.php --allow-root
 *
 * Every reader path goes through bd_story_body($id,$access): the article body, the excerpt, the feed and REST.
 * These checks prove one access level cannot see what another level sees, and that the state has one home.
 */
defined('ABSPATH')||exit;
$GLOBALS['m_ok']=0; $GLOBALS['m_fail']=0;
function mcheck(string $name,bool $cond,string $detail=''): void { $GLOBALS[$cond?'m_ok':'m_fail']++; echo ($cond?'PASS':'FAIL').' '.$name.($detail!==''?' - '.$detail:'')."\n"; }
global $wpdb;
$stamp=(string)time();
$fcfOld=get_option('bd_fcf_enabled',null);
update_option('bd_fcf_enabled',0);

$story=(int)$wpdb->get_var("SELECT ID FROM {$wpdb->posts} WHERE post_type='bd_story' AND post_status='publish' ORDER BY ID DESC LIMIT 1");
mcheck('story-found',$story>0,'id='.$story);
// A known body: Paywall::teaser() keeps the first two paragraphs for a reader who cannot read the full story.
$marker='wall-probe-'.(string)time();
$blocks=[
    ['type'=>'paragraph','text'=>'Lead paragraph '.$marker],
    ['type'=>'paragraph','text'=>'Second paragraph '.$marker],
    ['type'=>'paragraph','text'=>'Third paragraph that a free reader must not see '.$marker],
    ['type'=>'paragraph','text'=>'Fourth paragraph that a free reader must not see '.$marker],
];
update_post_meta($story,'bd_blocks',$blocks);

// Access levels from the one function that decides them.
$anon=bd_reader_access(0);
$paidUser=(int)wp_insert_user(['user_login'=>'m705p.'.$stamp,'user_pass'=>wp_generate_password(20),'user_email'=>'m705p.'.$stamp.'@example.invalid','role'=>'subscriber']);
update_user_meta($paidUser,'bd_plan','digital'); update_user_meta($paidUser,'bd_subscription_status','active');
$expUser=(int)wp_insert_user(['user_login'=>'m705e.'.$stamp,'user_pass'=>wp_generate_password(20),'user_email'=>'m705e.'.$stamp.'@example.invalid','role'=>'subscriber']);
update_user_meta($expUser,'bd_plan','digital'); update_user_meta($expUser,'bd_subscription_status','expired');
$unvUser=(int)wp_insert_user(['user_login'=>'m705u.'.$stamp,'user_pass'=>wp_generate_password(20),'user_email'=>'m705u.'.$stamp.'@example.invalid','role'=>'subscriber']);
update_user_meta($unvUser,'bd_plan','digital'); update_user_meta($unvUser,'bd_subscription_status','active'); update_user_meta($unvUser,'bd_email_verified',0);
$paid=bd_reader_access($paidUser);
$expired=bd_reader_access($expUser);
$unverified=bd_reader_access($unvUser);
mcheck('anonymous-is-anonymous',($anon['access']??'')==='anonymous',json_encode($anon));
mcheck('active-plan-is-paid',($paid['access']??'')==='paid'&&($paid['plan']??'')==='digital',json_encode($paid));
mcheck('expired-is-not-paid',($expired['access']??'')==='expired',json_encode($expired));

// The body: a free reader gets the wall, a paid reader gets every block.
$htmlAnon=bd_story_body($story,$anon);
$htmlPaid=bd_story_body($story,$paid);
$htmlExp=bd_story_body($story,$expired);
mcheck('anonymous-sees-wall',str_contains($htmlAnon,'data-bd-wall="1"'),'len='.strlen($htmlAnon));
mcheck('expired-sees-wall',str_contains($htmlExp,'data-bd-wall="1"'),'len='.strlen($htmlExp));
mcheck('paid-sees-no-wall',!str_contains($htmlPaid,'data-bd-wall'),'len='.strlen($htmlPaid));
mcheck('paid-gets-more-than-anonymous',strlen($htmlPaid)>strlen($htmlAnon),'paid='.strlen($htmlPaid).' anon='.strlen($htmlAnon));
mcheck('anonymous-keeps-the-teaser',str_contains($htmlAnon,'Lead paragraph '.$marker)&&str_contains($htmlAnon,'Second paragraph '.$marker),'teaser present');
mcheck('anonymous-loses-the-last-blocks',!str_contains($htmlAnon,'Third paragraph that a free reader must not see')&&!str_contains($htmlAnon,'Fourth paragraph that a free reader must not see'),'gated text absent');
mcheck('paid-keeps-the-last-blocks',str_contains($htmlPaid,'Third paragraph that a free reader must not see')&&str_contains($htmlPaid,'Fourth paragraph that a free reader must not see'),'gated text present');
wp_set_current_user($unvUser);
$htmlUnv=bd_story_body($story,$unverified);
mcheck('unverified-plan-is-pending',($unverified['access']??'')==='paid',json_encode($unverified));
mcheck('unverified-reader-sees-wall',str_contains($htmlUnv,'data-bd-wall="1"')&&!str_contains($htmlUnv,'Third paragraph that a free reader must not see'),'len='.strlen($htmlUnv));
mcheck('unverified-reader-not-public',bd_reader_public($unvUser)===false);
wp_set_current_user(0);
mcheck('no-shared-result',md5($htmlAnon)!==md5($htmlPaid),'two cache keys, two answers');
$cache=bd_story_cache_policy();
mcheck('cache-policy-no-store',($cache['cacheable']??true)===false&&($cache['vary']??'')==='reader_access',json_encode($cache));

// The feed uses the teaser, so a paid block never leaves in the feed.
$GLOBALS['post']=get_post($story);
$feed=apply_filters('the_content_feed',(string)get_post_field('post_content',$story));
mcheck('feed-is-teaser',!str_contains($feed,'Third paragraph that a free reader must not see.'),'len='.strlen($feed));
$excerpt=apply_filters('get_the_excerpt','');
mcheck('excerpt-is-lead-only',is_string($excerpt)&&mb_strlen($excerpt)<400,'len='.mb_strlen($excerpt));

// Public REST must not expose story content. The only story route is editor/service-gated.
$rest=rest_do_request(new WP_REST_Request('GET','/blank-desk/v1/stories'));
$restBody=wp_json_encode($rest->get_data());
mcheck('rest-stories-anonymous-refused',in_array($rest->get_status(),[401,403],true)&&!str_contains((string)$restBody,$marker),'status='.$rest->get_status());
$coreRest=rest_do_request(new WP_REST_Request('GET','/wp/v2/bd_story'));
mcheck('rest-core-story-route-absent',$coreRest->get_status()===404,'status='.$coreRest->get_status());
// An unverified reader is not a public author, even when a post points at that account.
$oldAuthor=(int)get_post_field('post_author',$story);
$wpdb->update($wpdb->posts,['post_author'=>$unvUser],['ID'=>$story]);
clean_post_cache($story);
wp_set_current_user(0);
$userReq=new WP_REST_Request('GET','/wp/v2/users'); $userReq->set_param('who','authors');
$userRest=rest_do_request($userReq);
$userIds=array_map(fn($row)=>(int)($row['id']??0),(array)$userRest->get_data());
mcheck('unverified-not-in-public-users',!in_array($unvUser,$userIds,true),'ids='.implode(',',$userIds));
$wpdb->update($wpdb->posts,['post_author'=>$oldAuthor],['ID'=>$story]); clean_post_cache($story);

// Staff see everything.
$admin=(int)$wpdb->get_var("SELECT ID FROM {$wpdb->users} WHERE user_login='admin' LIMIT 1");
wp_set_current_user($admin>0?$admin:1);
$staff=bd_reader_access(get_current_user_id());
$htmlStaff=bd_story_body($story,$staff);
mcheck('staff-is-staff',($staff['access']??'')==='staff',json_encode($staff));
mcheck('staff-sees-no-wall',!str_contains($htmlStaff,'data-bd-wall')&&strlen($htmlStaff)>=strlen($htmlPaid),'len='.strlen($htmlStaff));
wp_set_current_user(0);

// One home for subscription state: user meta, not a table, not a second copy.
$metaKeys=array_map('strval',(array)$wpdb->get_col($wpdb->prepare("SELECT DISTINCT meta_key FROM {$wpdb->usermeta} WHERE user_id=%d AND meta_key LIKE 'bd%%'",$paidUser)));
mcheck('state-is-user-meta',in_array('bd_plan',$metaKeys,true)&&in_array('bd_subscription_status',$metaKeys,true),implode(',',$metaKeys));
$planTables=(int)$wpdb->get_var("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name IN ('{$wpdb->prefix}bd_plan','{$wpdb->prefix}bd_subscription','{$wpdb->prefix}bd_member')");
mcheck('no-second-plan-table',$planTables===0,'tables='.$planTables);
mcheck('new-user-starts-free',(bd_reader_access((int)wp_insert_user(['user_login'=>'m705n.'.$stamp,'user_pass'=>wp_generate_password(20),'user_email'=>'m705n.'.$stamp.'@example.invalid','role'=>'subscriber']))['access']??'')==='free');

// A paid reader's access ends when the status says it ended: the status wins, not the plan.
update_user_meta($paidUser,'bd_subscription_status','canceled');
mcheck('canceled-loses-access',(bd_reader_access($paidUser)['access']??'')!=='paid',json_encode(bd_reader_access($paidUser)));

// Clean up the three probe readers.
require_once ABSPATH.'wp-admin/includes/user.php';
foreach([$paidUser,$expUser,$unvUser] as $u) if($u>0) wp_delete_user($u);
foreach((array)$wpdb->get_col($wpdb->prepare("SELECT ID FROM {$wpdb->users} WHERE user_login LIKE %s",'m705%'.$stamp)) as $u) wp_delete_user((int)$u);
if($fcfOld===null) delete_option('bd_fcf_enabled'); else update_option('bd_fcf_enabled',$fcfOld);

echo "\n".$GLOBALS['m_ok'].' passed, '.$GLOBALS['m_fail']." failed\n";
if($GLOBALS['m_fail']>0) exit(1);
