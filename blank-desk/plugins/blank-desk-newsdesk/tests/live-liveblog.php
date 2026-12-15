<?php
defined('ABSPATH') || exit;
$GLOBALS['lb_ok']=0; $GLOBALS['lb_fail']=0;
function lbcheck(string $n,bool $c,string $d=''): void { if($c){$GLOBALS['lb_ok']++;echo "PASS $n\n";}else{$GLOBALS['lb_fail']++;echo "FAIL $n $d\n";} }

$stamp=(string)time();
$id=(int)wp_insert_post(['post_type'=>'bd_story','post_title'=>'Live Blog '.$stamp,'post_name'=>'lb-'.$stamp,'post_status'=>'publish']);
lbcheck('story-created', $id>0);

// Append updates in order.
$r1=bd_live_blog_append($id,'First update',1);
$r2=bd_live_blog_append($id,'Second update',1);
lbcheck('append-ok', !empty($r1['ok']) && !empty($r2['ok']), wp_json_encode([$r1,$r2]));
lbcheck('count', (int)($r2['count']??0)===2);

$updates=bd_live_blog_updates($id);
lbcheck('enabled', bd_live_blog_enabled($id)===true);
lbcheck('updates-count', count($updates)===2);
lbcheck('order-asc', (int)($updates[0]['at']??0)<=(int)($updates[1]['at']??0));
lbcheck('text-stored', ($updates[0]['text']??'')==='First update' && ($updates[1]['text']??'')==='Second update');

// Empty append rejected.
$r0=bd_live_blog_append($id,'',1);
lbcheck('empty-rejected', isset($r0['error']));

// Render contains both texts and timestamps.
$render=bd_live_blog_render($id);
lbcheck('render-has-first', str_contains($render,'First update'));
lbcheck('render-has-second', str_contains($render,'Second update'));
lbcheck('render-has-time', str_contains($render,'<time'));

// Non-live story renders empty.
$id2=(int)wp_insert_post(['post_type'=>'bd_story','post_title'=>'Not live '.$stamp,'post_name'=>'nlb-'.$stamp,'post_status'=>'publish']);
lbcheck('nonlive-empty', bd_live_blog_render($id2)==='');

// Cleanup.
wp_delete_post($id,true); wp_delete_post($id2,true);
echo "\n".$GLOBALS['lb_ok']." passed, ".$GLOBALS['lb_fail']." failed\n";
exit($GLOBALS['lb_fail']?1:0);