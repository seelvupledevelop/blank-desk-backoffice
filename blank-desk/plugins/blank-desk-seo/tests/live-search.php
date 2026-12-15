<?php
/** Live checks for Tier 0 public search (FU-003). */
defined('ABSPATH') || exit;
$GLOBALS['sr_ok']=0; $GLOBALS['sr_fail']=0;
function srcheck(string $name,bool $cond,string $detail=''): void { $GLOBALS[$cond?'sr_ok':'sr_fail']++; echo ($cond?'PASS':'FAIL').' '.$name.($detail!==''?' - '.$detail:'')."\n"; }

$stamp=(string)time();
$made=[];

// Story A: title match, lead match, rome/en/economy.
$a=(int)wp_insert_post(['post_type'=>'bd_story','post_title'=>'Searchable Title Alpha '.$stamp,'post_name'=>'sr-a-'.$stamp,'post_status'=>'publish','post_content'=>'','post_date'=>gmdate('Y-m-d H:i:s')]);
update_post_meta($a,'bd_lead','leading text about markets');
update_post_meta($a,'bd_edition','rome'); update_post_meta($a,'bd_language','it'); update_post_meta($a,'bd_primary_section','economy');
$made[]=$a;

// Story B: title match only, global/it/finance, older date.
$b=(int)wp_insert_post(['post_type'=>'bd_story','post_title'=>'Searchable Title Beta '.$stamp,'post_name'=>'sr-b-'.$stamp,'post_status'=>'publish','post_content'=>'','post_date'=>gmdate('Y-m-d H:i:s', time()-86400*10)]);
update_post_meta($b,'bd_lead','other lead');
update_post_meta($b,'bd_edition','global'); update_post_meta($b,'bd_language','en'); update_post_meta($b,'bd_primary_section','finance');
$made[]=$b;

// Story C: no match.
$c=(int)wp_insert_post(['post_type'=>'bd_story','post_title'=>'Unrelated Story '.$stamp,'post_name'=>'sr-c-'.$stamp,'post_status'=>'publish','post_content'=>'']);
update_post_meta($c,'bd_lead','nothing here');
update_post_meta($c,'bd_edition','rome'); update_post_meta($c,'bd_language','en'); update_post_meta($c,'bd_primary_section','economy');
$made[]=$c;

// Title search.
$r=bd_public_search('Searchable Title Alpha '.$stamp, []);
srcheck('title-search-finds-a', count($r['results'])===1 && $r['results'][0]['id']===$a, 'count='.count($r['results']));

// Lead search.
$r=bd_public_search('markets', []);
$ids=array_column($r['results'],'id');
srcheck('lead-search-finds-a', in_array($a,$ids,true), wp_json_encode($ids));

// No match returns empty.
$r=bd_public_search('zzzznomatch'.$stamp, []);
srcheck('no-match-empty', $r['count']===0);

// Desk filter.
$r=bd_public_search('Searchable', ['desk'=>'rome']);
$ids=array_column($r['results'],'id');
srcheck('desk-filter-rome', in_array($a,$ids,true) && !in_array($b,$ids,true), wp_json_encode($ids));

// Language filter.
$r=bd_public_search('Searchable', ['language'=>'it']);
$ids=array_column($r['results'],'id');
srcheck('lang-filter-it', in_array($a,$ids,true) && !in_array($b,$ids,true), wp_json_encode($ids));
$r=bd_public_search('Searchable', ['language'=>'en']);
$ids=array_column($r['results'],'id');
srcheck('lang-filter-en', in_array($b,$ids,true) && !in_array($a,$ids,true), wp_json_encode($ids));

// Section filter.
$r=bd_public_search('Searchable', ['section'=>'finance']);
$ids=array_column($r['results'],'id');
srcheck('section-filter-finance', in_array($b,$ids,true) && !in_array($a,$ids,true), wp_json_encode($ids));

// Date filter from/to.
$r=bd_public_search('Searchable', ['from'=>gmdate('Y-m-d', time()-86400*2)]);
$ids=array_column($r['results'],'id');
srcheck('date-from-excludes-old', in_array($a,$ids,true) && !in_array($b,$ids,true), wp_json_encode($ids));

// Keyset pagination: limit via function? Use cursor. Insert many? Instead test cursor param.
// First page with 1 result, then cursor.
$r1=bd_public_search('Searchable', [], 0, 1);
srcheck('page1-one', $r1['count']===1 && $r1['next_cursor']>0, 'count='.$r1['count']);
$r2=bd_public_search('Searchable', [], $r1['next_cursor'], 1);
srcheck('page2-different', $r2['count']>=1 && $r2['results'][0]['id']!==$r1['results'][0]['id'], 'ids='.$r1['results'][0]['id'].'/'.$r2['results'][0]['id']);

// Rate limit function returns bool.
$v=bd_search_rate_limit_ok();
srcheck('rate-limit-bool', is_bool($v));

// Cleanup.
foreach($made as $id) if($id>0) wp_delete_post($id,true);
echo "\n".$GLOBALS['sr_ok']." passed, ".$GLOBALS['sr_fail']." failed\n";
exit($GLOBALS['sr_fail']?1:0);