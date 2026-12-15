<?php
defined('ABSPATH')||exit;
$GLOBALS['gp_ok']=0;$GLOBALS['gp_fail']=0;
function gpcheck(string $n,bool $c,string $d=''):void{$GLOBALS[$c?'gp_ok':'gp_fail']++;echo ($c?'PASS':'FAIL').' '.$n.($d!==''?' - '.$d:'')."\n";}

$stamp=(string)time();
$u=(int)wp_insert_user(['user_login'=>'gp.'.$stamp,'user_pass'=>wp_generate_password(20),'user_email'=>'gp.'.$stamp.'@example.invalid','role'=>'subscriber']);
update_user_meta($u,'bd_plan','digital');
$json=bd_gdpr_export_json($u);
gpcheck('json-valid',json_decode($json)!==null);
gpcheck('contains-email',str_contains($json,$u?get_userdata($u)->user_email:''));
gpcheck('bad-user','{}'===bd_gdpr_export_json(0));

require_once ABSPATH.'wp-admin/includes/user.php';
wp_delete_user($u);
echo "\n".$GLOBALS['gp_ok']." passed, ".$GLOBALS['gp_fail']." failed\n";
exit($GLOBALS['gp_fail']?1:0);