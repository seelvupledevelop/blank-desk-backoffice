<?php
defined('ABSPATH')||exit;
$GLOBALS['pa_ok']=0;$GLOBALS['pa_fail']=0;
function pacheck(string $n,bool $c,string $d=''):void{$GLOBALS[$c?'pa_ok':'pa_fail']++;echo ($c?'PASS':'FAIL').' '.$n.($d!==''?' - '.$d:'')."\n";}

bd_paywall_ab_set([['copy'=>'Copy A','allowance'=>6],['copy'=>'Copy B','allowance'=>8]]);
$vs=bd_paywall_ab_variants();
pacheck('variants-set',count($vs)===2);
$p=bd_paywall_ab_pick(42);
pacheck('pick-has-copy',isset($p['copy'])&&isset($p['allowance']));
bd_paywall_ab_record(0,'view');bd_paywall_ab_record(0,'conversion');
$stats=get_option('bd_paywall_ab_stats',[]);
pacheck('stats-recorded',isset($stats['0'])&&$stats['0']['views']>=1);

echo "\n".$GLOBALS['pa_ok']." passed, ".$GLOBALS['pa_fail']." failed\n";
exit($GLOBALS['pa_fail']?1:0);