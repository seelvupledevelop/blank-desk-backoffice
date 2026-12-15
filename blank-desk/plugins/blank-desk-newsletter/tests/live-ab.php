<?php
defined('ABSPATH') || exit;
$GLOBALS['ab_ok']=0; $GLOBALS['ab_fail']=0;
function abcheck(string $n,bool $c,string $d=''): void { if($c){$GLOBALS['ab_ok']++;echo "PASS $n\n";}else{$GLOBALS['ab_fail']++;echo "FAIL $n $d\n";} }

// Use an existing list; fallback to 'general' if present else create? Use first list.
$listKey='global';
$save=bd_nl_save(['list_key'=>$listKey,'subject'=>'Subj A','body'=>'<p>A</p>']);
abcheck('campaign-saved', ($save['ok']??false)===true, wp_json_encode($save));
$cid=(int)($save['id']??0);
$v1=bd_nl_ab_add($cid,'a','Subject A','<p>A</p>');
$v2=bd_nl_ab_add($cid,'b','Subject B','<p>B</p>');
abcheck('variants-added', ($v1['ok']??false)===true && ($v2['ok']??false)===true);
$vs=bd_nl_ab_variants($cid);
abcheck('variants-count', count($vs)===2, (string)count($vs));
// record metrics
bd_nl_ab_record((int)$vs[0]['id'],'sent',10);
bd_nl_ab_record((int)$vs[0]['id'],'opens',4);
bd_nl_ab_record((int)$vs[1]['id'],'sent',10);
bd_nl_ab_record((int)$vs[1]['id'],'opens',7);
$winner=bd_nl_ab_winner($cid);
abcheck('winner-variant-b', is_array($winner) && ($winner['variant']??'')==='b', wp_json_encode($winner));

// cleanup
global $wpdb;
$wpdb->delete(bd_nl_ab_table(),['campaign_id'=>$cid]);
$wpdb->delete(bd_nl_table(),['id'=>$cid]);
echo "\n".$GLOBALS['ab_ok']." passed, ".$GLOBALS['ab_fail']." failed\n";
exit($GLOBALS['ab_fail']?1:0);