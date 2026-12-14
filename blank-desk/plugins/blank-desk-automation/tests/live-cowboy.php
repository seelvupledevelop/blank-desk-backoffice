<?php
/**
 * Live checks for the Cowboy readiness surface.
 * Run: wp eval-file wp-content/plugins/blank-desk-automation/tests/live-cowboy.php
 */
defined('ABSPATH')||exit;
$GLOBALS['cb_ok']=0; $GLOBALS['cb_fail']=0;
function cbcheck(string $name,bool $cond,string $detail=''):void{ $GLOBALS[$cond?'cb_ok':'cb_fail']++; echo ($cond?'PASS':'FAIL').' '.$name.($detail!==''?' — '.$detail:'')."\n"; }

$st=bd_cowboy_status();
cbcheck('cowboy-status-key', in_array($st['status'],['not_configured','mock','ready'],true));
cbcheck('cowboy-aliases-nonempty', count($st['aliases'])>=1);

if(bd_cowboy_mock()){
    $out=bd_cowboy_execute($st['aliases'][0],['a'=>1]);
    cbcheck('cowboy-mock-executes', ($out['ok']??false)===true&&($out['mock']??false)===true);
    cbcheck('cowboy-unknown-command', (bd_cowboy_execute('nope.nope')['error']??'')==='unknown_command');
} else {
    // never configured here: execution must refuse
    $out=bd_cowboy_execute($st['aliases'][0]??'x');
    cbcheck('cowboy-unconfigured-refuses', ($out['error']??'')==='not_configured');
}

echo "\n".$GLOBALS['cb_ok']." passed, ".$GLOBALS['cb_fail']." failed\n";
