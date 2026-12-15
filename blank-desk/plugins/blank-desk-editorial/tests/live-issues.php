<?php
defined('ABSPATH') || exit;
$GLOBALS['is_ok']=0; $GLOBALS['is_fail']=0;
function ischeck(string $n,bool $c,string $d=''): void { if($c){$GLOBALS['is_ok']++;echo "PASS $n\n";}else{$GLOBALS['is_fail']++;echo "FAIL $n $d\n";} }

$romeChief=get_user_by('login','rome.chief');
$rcId=$romeChief?$romeChief->ID:0;
ischeck('chief-user', $rcId>0);

global $wpdb;
$wpdb->query("DELETE FROM {$wpdb->prefix}bd_issues WHERE edition='rome' AND volume>=990");
$vol=990; $num=1;
$iss=bd_issue_create('rome',$vol,$num,gmdate('Y-m-d'),'it',$rcId);
ischeck('issue-created', ($iss['ok']??false)===true, wp_json_encode($iss));
$iid=(int)($iss['id']??0);
$st=bd_issue_set_status($iid,'published',$rcId);
ischeck('published', ($st['ok']??false)===true, wp_json_encode($st));
// lock it
$lk=bd_issue_lock($iid,$rcId);
ischeck('lock-ok', ($lk['ok']??false)===true, wp_json_encode($lk));
ischeck('is-locked', bd_issue_is_locked($iid)===true);
// set_status now refused
$st2=bd_issue_set_status($iid,'draft',$rcId);
ischeck('locked-blocks-status', ($st2['error']??'')==='locked', wp_json_encode($st2));
// unlock
$ul=bd_issue_unlock($iid,$rcId);
ischeck('unlock-ok', ($ul['ok']??false)===true);
// archive lists published issues
$arch=bd_issue_archive_rows('rome');
$found=array_values(array_filter($arch,fn($r)=>$r['id']===$iid));
ischeck('archive-lists-published', count($found)===1, wp_json_encode($arch));

// cleanup
$wpdb->delete("{$wpdb->prefix}bd_issues",['id'=>$iid]);
echo "\n".$GLOBALS['is_ok']." passed, ".$GLOBALS['is_fail']." failed\n";
exit($GLOBALS['is_fail']?1:0);