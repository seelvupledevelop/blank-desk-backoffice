<?php
defined('ABSPATH')||exit;
$GLOBALS['rf_ok']=0;$GLOBALS['rf_fail']=0;
function rfcheck(string $n,bool $c,string $d=''):void{$GLOBALS[$c?'rf_ok':'rf_fail']++;echo ($c?'PASS':'FAIL').' '.$n.($d!==''?' - '.$d:'')."\n";}

$stamp=(string)time();
$email='rf.'.$stamp.'@example.invalid';
global $wpdb;
$wpdb->insert("{$wpdb->prefix}bd_newsletter",['email'=>$email,'status'=>'active']);

$token=bd_rfc8058_token($email);
rfcheck('verify-token',bd_rfc8058_verify($email,$token)===true);
rfcheck('verify-bad',bd_rfc8058_verify($email,'nope')===false);

$url=bd_rfc8058_url($email);
rfcheck('url-has-token',str_contains($url,'bd_utoken='));
$hdrs=bd_rfc8058_headers($email);
rfcheck('header-unsubscribe',isset($hdrs['List-Unsubscribe']));
rfcheck('header-post',isset($hdrs['List-Unsubscribe-Post']));

$r=bd_rfc8058_one_click($email,$token);
rfcheck('one-click-ok',!empty($r['ok']),json_encode($r));
$row=$wpdb->get_row($wpdb->prepare("SELECT status FROM {$wpdb->prefix}bd_newsletter WHERE email=%s",$email),ARRAY_A);
rfcheck('status-unsubscribed',($row['status']??'')==='unsubscribed');

// pref centre
$u=(int)wp_insert_user(['user_login'=>'rfu.'.$stamp,'user_pass'=>wp_generate_password(20),'user_email'=>'rfu.'.$stamp.'@example.invalid','role'=>'subscriber']);
$pr=bd_pref_centre_save($u,['frequency'=>'daily','topics'=>['economy']]);
rfcheck('pref-save',!empty($pr['ok']),json_encode($pr));
$pg=bd_pref_centre_get($u);
rfcheck('pref-get',($pg['frequency']??'')==='daily');

require_once ABSPATH.'wp-admin/includes/user.php';
wp_delete_user($u);
echo "\n".$GLOBALS['rf_ok']." passed, ".$GLOBALS['rf_fail']." failed\n";
exit($GLOBALS['rf_fail']?1:0);