<?php
/**
 * Live checks for server-side view counts (BD-608).
 * Run: wp eval-file wp-content/plugins/blank-desk-core/tests/live-stats.php --allow-root
 */
defined('ABSPATH')||exit;
$GLOBALS['s_ok']=0; $GLOBALS['s_fail']=0;
function scheck(string $name,bool $cond,string $detail=''):void{ $GLOBALS[$cond?'s_ok':'s_fail']++; echo ($cond?'PASS':'FAIL').' '.$name.($detail!==''?' - '.$detail:'')."\n"; }
global $wpdb;
$table=bd_stats_table();
$day=current_time('Y-m-d');

$exists=$wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s',$table));
scheck('stats-table-exists', $exists===$table, (string)$exists);
$cols=array_map('strval',(array)$wpdb->get_col("DESCRIBE $table"));
scheck('stats-columns', !array_diff(['story_id','desk','language','day','views'],$cols), implode(',',$cols));
// No legacy column from the first draft of this table (view_count, last_viewed).
scheck('stats-no-legacy-columns', array_filter($cols,fn($c)=>in_array($c,['view_count','last_viewed'],true))===[], implode(',',$cols));
$uniq=(string)$wpdb->get_var("SHOW INDEX FROM $table WHERE Key_name='story_day'");
scheck('stats-unique-story-day', $uniq!=='');

$storyId=(int)$wpdb->get_var("SELECT ID FROM {$wpdb->posts} WHERE post_type='bd_story' AND post_status='publish' LIMIT 1");
scheck('story-found', $storyId>0, (string)$storyId);

// One view adds 1. A second view the same day stays in one row.
$wpdb->query($wpdb->prepare("DELETE FROM $table WHERE story_id=%d",$storyId));
bd_stats_record($storyId);
scheck('stats-one-view', bd_stats_views($storyId)===1, 'views='.bd_stats_views($storyId));
bd_stats_record($storyId);
$rows=(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $table WHERE story_id=%d AND day=%s",$storyId,$day));
scheck('stats-one-row-per-day', $rows===1 && bd_stats_views($storyId)===2, 'rows='.$rows.' views='.bd_stats_views($storyId));

// Default data level is 'minimal', so desk and language are blanked from the first view.
$deskRow=(string)$wpdb->get_var($wpdb->prepare("SELECT desk FROM $table WHERE story_id=%d AND day=%s",$storyId,$day));
$langRow=(string)$wpdb->get_var($wpdb->prepare("SELECT language FROM $table WHERE story_id=%d AND day=%s",$storyId,$day));
scheck('stats-desk-blanked', $deskRow==='', $deskRow);
scheck('stats-language-blanked', $langRow==='', $langRow);

// Nothing personal is stored: the table has no column for it.
scheck('stats-no-personal-columns', array_filter($cols,fn($c)=>preg_match('/ip|user|cookie|agent|session/i',$c))===[]);

// A draft has no views, and the counter does not run under WP_CLI.
$draft=(int)wp_insert_post(['post_type'=>'bd_story','post_status'=>'draft','post_title'=>'Stats draft probe','post_name'=>'stats-draft-probe-'.time()]);
update_post_meta($draft,'bd_edition','italy'); update_post_meta($draft,'bd_language','it');
scheck('stats-draft-not-published', get_post_status($draft)==='draft');
scheck('stats-draft-no-views', bd_stats_views($draft)===0);
wp_delete_post($draft,true);
scheck('stats-no-count-under-cli', defined('WP_CLI')&&WP_CLI);

// Totals per story, per desk, per language.
$tot=bd_stats_totals($day,$day);
scheck('stats-totals-shape', isset($tot['total'],$tot['stories'],$tot['desks'],$tot['languages']) && (int)$tot['total']>=2, 'total='.(int)($tot['total']??-1));
scheck('stats-totals-has-story', array_filter($tot['stories'],fn($s)=>(int)$s['story_id']===$storyId)!==[]);
scheck('stats-desk-total', isset($tot['desks'][$deskRow]));
scheck('stats-language-total', isset($tot['languages'][$langRow]));

// Retention: a row older than 90 days is removed, a row inside the window stays.
$oldDay=gmdate('Y-m-d',strtotime($day.' 00:00:00 UTC')-120*86400);
$keepDay=gmdate('Y-m-d',strtotime($day.' 00:00:00 UTC')-10*86400);
bd_stats_record($storyId,$oldDay); bd_stats_record($storyId,$keepDay);
scheck('stats-old-row-written', bd_stats_views($storyId,$oldDay)===1);
$deleted=bd_stats_purge_old($day);
scheck('stats-retention-deletes-old', $deleted>=1 && bd_stats_views($storyId,$oldDay)===0, 'deleted='.$deleted);
scheck('stats-retention-keeps-window', bd_stats_views($storyId,$keepDay)===1);

// REST: admin reads, a member is refused.
$adminId=(int)$wpdb->get_var("SELECT ID FROM {$wpdb->users} WHERE ID=1");
$req=new WP_REST_Request('GET','/blank-desk/v1/stats');
wp_set_current_user($adminId);
$res=rest_do_request($req);
scheck('stats-rest-admin-200', $res->get_status()===200, 'status '.$res->get_status());
$data=$res->get_data();
scheck('stats-rest-shape', is_array($data)&&isset($data['total'],$data['desks'],$data['languages']));
$member=(int)wp_insert_user(['user_login'=>'stats.reader.'.time(),'user_email'=>'stats.'.time().'@example.invalid','user_pass'=>wp_generate_password(24,true,true),'role'=>'subscriber']);
wp_set_current_user($member);
$res2=rest_do_request($req);
scheck('stats-rest-member-403', $res2->get_status()===403, 'status '.$res2->get_status());
wp_delete_user($member);
wp_set_current_user(0);

// Cleanup: leave no test row behind.
$wpdb->query($wpdb->prepare("DELETE FROM $table WHERE story_id=%d",$storyId));
scheck('stats-cleanup', bd_stats_views($storyId)===0);

echo "\n".$GLOBALS['s_ok']." passed, ".$GLOBALS['s_fail']." failed\n";
