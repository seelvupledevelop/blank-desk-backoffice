<?php
defined('ABSPATH') || exit;
$GLOBALS['an_ok']=0; $GLOBALS['an_fail']=0;
function ancheck(string $n,bool $c,string $d=''): void { if($c){$GLOBALS['an_ok']++;echo "PASS $n\n";}else{$GLOBALS['an_fail']++;echo "FAIL $n $d\n";} }

$stamp=(string)time();
$story=(int)wp_insert_post(['post_type'=>'bd_story','post_title'=>'Conv '.$stamp,'post_name'=>'conv-'.$stamp,'post_status'=>'publish']);
// record conversions
$id1=bd_conversion_record('signup',$story,'https://example.invalid/post',1);
$id2=bd_conversion_record('paid',$story,'https://example.invalid/post',1);
ancheck('record-signup', $id1>0);
ancheck('record-paid', $id2>0);
// report
$rep=bd_conversion_report(30);
ancheck('report-signup', ($rep['signup']??0)>=1);
ancheck('report-paid', ($rep['paid']??0)>=1);
// by story
$cnt=bd_conversion_by_story($story,30);
ancheck('by-story', $cnt>=2, 'count='.$cnt);

// cleanup
global $wpdb;
$wpdb->delete(bd_conversion_table(),['story_id'=>$story]);
wp_delete_post($story,true);
echo "\n".$GLOBALS['an_ok']." passed, ".$GLOBALS['an_fail']." failed\n";
exit($GLOBALS['an_fail']?1:0);