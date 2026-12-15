<?php
defined('ABSPATH')||exit;
$GLOBALS['ax_ok']=0;$GLOBALS['ax_fail']=0;
function axcheck(string $n,bool $c,string $d=''):void{$GLOBALS[$c?'ax_ok':'ax_fail']++;echo ($c?'PASS':'FAIL').' '.$n.($d!==''?' - '.$d:'')."\n";}

$cl=bd_a11y_checklist();
axcheck('checklist-nonempty',count($cl)>=5);
$audit=bd_a11y_audit_page('<html lang="en"><img src="x.jpg"></html>');
axcheck('audit-alt-issue',count($audit['issues'])>=1);
$audit2=bd_a11y_audit_page('<html lang="en"><img src="x.jpg" alt="x"></html>');
axcheck('audit-clean-alt',count(array_filter($audit2['issues'],fn($i)=>$i['id']==='alt-text'))===0);

echo "\n".$GLOBALS['ax_ok']." passed, ".$GLOBALS['ax_fail']." failed\n";
exit($GLOBALS['ax_fail']?1:0);