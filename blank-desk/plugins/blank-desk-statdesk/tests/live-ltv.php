<?php
defined('ABSPATH')||exit;
$GLOBALS['lv_ok']=0;$GLOBALS['lv_fail']=0;
function lvcheck(string $n,bool $c,string $d=''):void{$GLOBALS[$c?'lv_ok':'lv_fail']++;echo ($c?'PASS':'FAIL').' '.$n.($d!==''?' - '.$d:'')."\n";}

$stamp=(string)time();
$u=(int)wp_insert_user(['user_login'=>'lv.'.$stamp,'user_pass'=>wp_generate_password(20),'user_email'=>'lv.'.$stamp.'@example.invalid','role'=>'subscriber']);
update_user_meta($u,'bd_plan','digital');
update_user_meta($u,'bd_subscribed_at',time()-60*DAY_IN_SECONDS);
$ltv=bd_ltv_for_user($u);
lvcheck('ltv-has-months',isset($ltv['months'])&&$ltv['months']>=2,json_encode($ltv));
$churn=bd_churn_rate(30);
lvcheck('churn-has-rate',isset($churn['churn_rate']));
lvcheck('bad-user-ltv',(bd_ltv_for_user(0)['ltv']??0)===0);

require_once ABSPATH.'wp-admin/includes/user.php';
wp_delete_user($u);
echo "\n".$GLOBALS['lv_ok']." passed, ".$GLOBALS['lv_fail']." failed\n";
exit($GLOBALS['lv_fail']?1:0);