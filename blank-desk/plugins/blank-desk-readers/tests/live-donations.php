<?php
defined('ABSPATH')||exit;
$GLOBALS['dn_ok']=0;$GLOBALS['dn_fail']=0;
function dncheck(string $n,bool $c,string $d=''):void{$GLOBALS[$c?'dn_ok':'dn_fail']++;echo ($c?'PASS':'FAIL').' '.$n.($d!==''?' - '.$d:'')."\n";}

$stamp=(string)time();
$u=(int)wp_insert_user(['user_login'=>'dn.'.$stamp,'user_pass'=>wp_generate_password(20),'user_email'=>'dn.'.$stamp.'@example.invalid','role'=>'subscriber']);
$r=bd_donation_create($u,1000,'supporter');
dncheck('create-ok',!empty($r['ok']),json_encode($r));
$mine=bd_donations_for_user($u);
dncheck('listed',count($mine)===1);
dncheck('min-amount',isset(bd_donation_create($u,50)['error']));
$tiers=bd_donation_tiers();
dncheck('tiers-nonempty',count($tiers)>=3);

require_once ABSPATH.'wp-admin/includes/user.php';
wp_delete_user($u);
echo "\n".$GLOBALS['dn_ok']." passed, ".$GLOBALS['dn_fail']." failed\n";
exit($GLOBALS['dn_fail']?1:0);