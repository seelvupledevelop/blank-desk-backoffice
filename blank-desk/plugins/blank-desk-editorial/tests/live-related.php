<?php
defined('ABSPATH') || exit;
$GLOBALS['rl_ok']=0; $GLOBALS['rl_fail']=0;
function rlcheck(string $n,bool $c,string $d=''): void { if($c){$GLOBALS['rl_ok']++;echo "PASS $n\n";}else{$GLOBALS['rl_fail']++;echo "FAIL $n $d\n";} }

$stamp=(string)time();
$ids=[];
$a=(int)wp_insert_post(['post_type'=>'bd_story','post_title'=>'Rel A '.$stamp,'post_name'=>'rel-a-'.$stamp,'post_status'=>'publish']);
update_post_meta($a,'bd_edition','rome'); update_post_meta($a,'bd_language','it'); update_post_meta($a,'bd_primary_section','economy');
$ids[]=$a;
$b=(int)wp_insert_post(['post_type'=>'bd_story','post_title'=>'Rel B '.$stamp,'post_name'=>'rel-b-'.$stamp,'post_status'=>'publish']);
update_post_meta($b,'bd_edition','rome'); update_post_meta($b,'bd_language','it'); update_post_meta($b,'bd_primary_section','economy');
$ids[]=$b;
$c=(int)wp_insert_post(['post_type'=>'bd_story','post_title'=>'Rel C '.$stamp,'post_name'=>'rel-c-'.$stamp,'post_status'=>'publish']);
update_post_meta($c,'bd_edition','global'); update_post_meta($c,'bd_language','en'); update_post_meta($c,'bd_primary_section','finance');
$ids[]=$c;

$rel=bd_related_stories($a,5);
$relIds=array_column($rel,'id');
rlcheck('related-same-section', in_array($b,$relIds,true) && !in_array($a,$relIds,true), wp_json_encode($relIds));
rlcheck('related-excludes-other-section', !in_array($c,$relIds,true), wp_json_encode($relIds));

// Most-read: insert a stat row for story b.
global $wpdb;
$table=$wpdb->prefix.'bd_stats';
if($wpdb->get_var("SHOW TABLES LIKE '$table'")===$table){
    $wpdb->insert($table,['story_id'=>$b,'desk'=>'rome','language'=>'it','day'=>gmdate('Y-m-d'),'views'=>100]);
    $mr=bd_most_read_stories(5,7);
    $mrIds=array_column($mr,'id');
    rlcheck('most-read-includes-b', in_array($b,$mrIds,true), wp_json_encode($mrIds));
}

// Cleanup.
foreach($ids as $id) if($id>0) wp_delete_post($id,true);
$wpdb->delete($table,['story_id'=>$b]);
echo "\n".$GLOBALS['rl_ok']." passed, ".$GLOBALS['rl_fail']." failed\n";
exit($GLOBALS['rl_fail']?1:0);