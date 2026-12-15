<?php
defined('ABSPATH')||exit;
$GLOBALS['fd_ok']=0;$GLOBALS['fd_fail']=0;
function fdcheck(string $n,bool $c,string $d=''):void{$GLOBALS[$c?'fd_ok':'fd_fail']++;echo ($c?'PASS':'FAIL').' '.$n.($d!==''?' - '.$d:'')."\n";}

$stamp=(string)time();
$story=(int)wp_insert_post(['post_type'=>'bd_story','post_title'=>'Feed '.$stamp,'post_name'=>'feed-'.$stamp,'post_status'=>'publish','post_content'=>'']);
update_post_meta($story,'bd_primary_section','economy');
update_post_meta($story,'bd_lead','lead '.$stamp);

$f=bd_rss_desk_feed('economy');
fdcheck('desk-feed-has-item',str_contains($f,'Feed '.$stamp));
fdcheck('desk-feed-rss',str_contains($f,'<rss'));

$authorFeed=bd_rss_author_feed(get_current_user_id()?:1);
fdcheck('author-feed-rss',str_contains($authorFeed,'<rss'));

wp_delete_post($story,true);
echo "\n".$GLOBALS['fd_ok']." passed, ".$GLOBALS['fd_fail']." failed\n";
exit($GLOBALS['fd_fail']?1:0);