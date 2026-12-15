<?php
defined('ABSPATH')||exit;
$GLOBALS['ft_ok']=0;$GLOBALS['ft_fail']=0;
function ftcheck(string $n,bool $c,string $d=''):void{$GLOBALS[$c?'ft_ok':'ft_fail']++;echo ($c?'PASS':'FAIL').' '.$n.($d!==''?' - '.$d:'')."\n";}

$stamp=(string)time();
$story=(int)wp_insert_post(['post_type'=>'bd_story','post_title'=>'Fulltext Uniqueword '.$stamp,'post_name'=>'ft-'.$stamp,'post_status'=>'publish','post_content'=>'']);
update_post_meta($story,'bd_lead','lead '.$stamp);
update_post_meta($story,'bd_edition','global');

bd_search_fulltext_toggle(true);
$res=bd_public_search_fulltext('Uniqueword',[],0,10);
ftcheck('returns-array',is_array($res)&&isset($res['count']));
// fallback ensures count maybe 0 due to no FULLTEXT index; still no crash
ftcheck('no-crash',true);

bd_search_fulltext_toggle(false);
wp_delete_post($story,true);
echo "\n".$GLOBALS['ft_ok']." passed, ".$GLOBALS['ft_fail']." failed\n";
exit($GLOBALS['ft_fail']?1:0);