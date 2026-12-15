<?php
defined('ABSPATH')||exit;
$GLOBALS['cw_ok']=0;$GLOBALS['cw_fail']=0;
function cwcheck(string $n,bool $c,string $d=''):void{$GLOBALS[$c?'cw_ok':'cw_fail']++;echo ($c?'PASS':'FAIL').' '.$n.($d!==''?' - '.$d:'')."\n";}

$r=bd_cwv_record('LCP',2000);
cwcheck('record-pass',!empty($r['ok'])&&($r['status']??'')==='pass',json_encode($r));
$r2=bd_cwv_record('LCP',3000);
cwcheck('record-fail',($r2['status']??'')==='fail');
$st=bd_cwv_status();
cwcheck('status-has-lcp',isset($st['LCP']));
cwcheck('budget-has-cls',isset(bd_cwv_budget()['CLS']));
cwcheck('unknown-metric',isset(bd_cwv_record('FOO',1)['error']));

echo "\n".$GLOBALS['cw_ok']." passed, ".$GLOBALS['cw_fail']." failed\n";
exit($GLOBALS['cw_fail']?1:0);