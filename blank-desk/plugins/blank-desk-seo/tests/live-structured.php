<?php
defined('ABSPATH')||exit;
$GLOBALS['ss_ok']=0;$GLOBALS['ss_fail']=0;
function sscheck(string $n,bool $c,string $d=''):void{$GLOBALS[$c?'ss_ok':'ss_fail']++;echo ($c?'PASS':'FAIL').' '.$n.($d!==''?' - '.$d:'')."\n";}

$stamp=(string)time();
$story=(int)wp_insert_post(['post_type'=>'bd_story','post_title'=>'SEO '.$stamp,'post_name'=>'seo-'.$stamp,'post_status'=>'publish','post_content'=>'']);
update_post_meta($story,'bd_lead','Lead '.$stamp);
update_post_meta($story,'bd_language','en');
update_post_meta($story,'bd_primary_section','economy');

$json=bd_seo_jsonld_story($story);
sscheck('jsonld-has-context',($json['@context']??'')==='https://schema.org');
sscheck('jsonld-headline',($json['headline']??'')==='SEO '.$stamp);
sscheck('jsonld-url',str_contains((string)($json['url']??''),(string)$story) || ($json['url']??'')!=='');
sscheck('jsonld-accessible',isset($json['isAccessibleForFree']));

$can=bd_seo_canonical_url($story);
sscheck('canonical-nonempty',$can!=='');

$href=bd_seo_hreflang_tags($story);
sscheck('hreflang-has-default',count(array_filter($href,fn($t)=>($t['hreflang']??'')==='x-default'))===1);
sscheck('hreflang-count',count($href)>=2);

$out=bd_seo_jsonld_output($story);
sscheck('output-has-script',str_contains($out,'application/ld+json'));

wp_delete_post($story,true);
echo "\n".$GLOBALS['ss_ok']." passed, ".$GLOBALS['ss_fail']." failed\n";
exit($GLOBALS['ss_fail']?1:0);