<?php
defined('ABSPATH')||exit;
$GLOBALS['ha_ok']=0;$GLOBALS['ha_fail']=0;
function hacheck(string $n,bool $c,string $d=''):void{$GLOBALS[$c?'ha_ok':'ha_fail']++;echo ($c?'PASS':'FAIL').' '.$n.($d!==''?' - '.$d:'')."\n";}

$stamp=(string)time();
$story=(int)wp_insert_post(['post_type'=>'bd_story','post_title'=>'Headline '.$stamp,'post_name'=>'hl-'.$stamp,'post_status'=>'publish','post_content'=>'']);
bd_headline_ab_set($story,['Variant A '.$stamp,'Variant B '.$stamp]);
$vs=bd_headline_ab_variants($story);
hacheck('variants-set',count($vs)===2);
$p=bd_headline_ab_pick($story);
hacheck('pick-nonempty',$p!=='');
bd_headline_ab_record_click($story,1);
bd_headline_ab_set_winner($story,2);
hacheck('winner-set',(int)get_post_meta($story,'bd_headline_winner',true)===2);
hacheck('pick-winner',bd_headline_ab_pick($story)==='Variant B '.$stamp);

wp_delete_post($story,true);
echo "\n".$GLOBALS['ha_ok']." passed, ".$GLOBALS['ha_fail']." failed\n";
exit($GLOBALS['ha_fail']?1:0);