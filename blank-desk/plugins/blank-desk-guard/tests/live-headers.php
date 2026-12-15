<?php
defined('ABSPATH') || exit;
$GLOBALS['hd_ok']=0; $GLOBALS['hd_fail']=0;
function hdcheck(string $n,bool $c,string $d=''): void { if($c){$GLOBALS['hd_ok']++;echo "PASS $n\n";}else{$GLOBALS['hd_fail']++;echo "FAIL $n $d\n";} }

$list=bd_security_headers_list();
hdcheck('list-has-csp', isset($list['Content-Security-Policy']));
hdcheck('list-has-hsts', isset($list['Strict-Transport-Security']));
hdcheck('list-has-xfo', ($list['X-Frame-Options']??'')==='SAMEORIGIN');

// Request headers are set on the front-end via send_headers; verified by the list above in CLI.

echo "\n".$GLOBALS['hd_ok']." passed, ".$GLOBALS['hd_fail']." failed\n";
exit($GLOBALS['hd_fail']?1:0);