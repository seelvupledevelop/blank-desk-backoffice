<?php
/**
 * Live checks for the Cowboy readiness surface.
 * Run: wp eval-file wp-content/plugins/blank-desk-automation/tests/live-cowboy.php
 */
defined('ABSPATH')||exit;
$GLOBALS['cb_ok']=0; $GLOBALS['cb_fail']=0;
function cbcheck(string $name,bool $cond,string $detail=''):void{ $GLOBALS[$cond?'cb_ok':'cb_fail']++; echo ($cond?'PASS':'FAIL').' '.$name.($detail!==''?' — '.$detail:'')."\n"; }

$adminId=(int)(get_users(['role'=>'administrator','number'=>1,'fields'=>'ID'])[0]??0); wp_set_current_user($adminId);
$st=bd_cowboy_status();
cbcheck('cowboy-status-key', in_array($st['status'],['not_configured','mock','ready'],true));
cbcheck('cowboy-aliases-nonempty', count($st['aliases'])>=1);

if(bd_cowboy_mock()){
    $out=bd_cowboy_execute($st['aliases'][0],['a'=>1]);
    cbcheck('cowboy-mock-executes', ($out['ok']??false)===true&&($out['mock']??false)===true);
    cbcheck('cowboy-unknown-command', (bd_cowboy_execute('nope.nope')['error']??'')==='unknown_command');
} elseif(bd_cowboy_configured()) {
    // configured: execution succeeds
    $out=bd_cowboy_execute($st['aliases'][0]??'x',['a'=>1]);
    cbcheck('cowboy-configured-executes', ($out['ok']??false)===true);
    cbcheck('cowboy-unknown-command', (bd_cowboy_execute('nope.nope')['error']??'')==='unknown_command');
} else {
    // not configured: execution must refuse
    $out=bd_cowboy_execute($st['aliases'][0]??'x');
    cbcheck('cowboy-unconfigured-refuses', ($out['error']??'')==='not_configured');
}

echo "\n".$GLOBALS['cb_ok']." passed, ".$GLOBALS['cb_fail']." failed\n";
