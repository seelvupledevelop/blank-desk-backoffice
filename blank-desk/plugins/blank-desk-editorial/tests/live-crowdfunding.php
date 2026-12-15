<?php
defined('ABSPATH')||exit;
$GLOBALS['cf_ok']=0;$GLOBALS['cf_fail']=0;
function cfcheck(string $n,bool $c,string $d=''):void{$GLOBALS[$c?'cf_ok':'cf_fail']++;echo ($c?'PASS':'FAIL').' '.$n.($d!==''?' - '.$d:'')."\n";}

$stamp=(string)time();
$r=bd_crowdfund_create('Investigation '.$stamp,50000,'desc');
cfcheck('create-ok',!empty($r['ok']),json_encode($r));
$id=(int)$r['id'];
$pr=bd_crowdfund_pledge($id,1,10000);
cfcheck('pledge-ok',!empty($pr['ok']),json_encode($pr));
cfcheck('raised',($pr['raised']??0)===10000);
cfcheck('min-goal',isset(bd_crowdfund_create('x',100)['error']));
cfcheck('not-found',isset(bd_crowdfund_pledge(99999,1,100)['error']));

echo "\n".$GLOBALS['cf_ok']." passed, ".$GLOBALS['cf_fail']." failed\n";
exit($GLOBALS['cf_fail']?1:0);