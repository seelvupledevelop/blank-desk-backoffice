<?php
defined('ABSPATH')||exit;
$GLOBALS['du_ok']=0;$GLOBALS['du_fail']=0;
function ducheck(string $n,bool $c,string $d=''):void{$GLOBALS[$c?'du_ok':'du_fail']++;echo ($c?'PASS':'FAIL').' '.$n.($d!==''?' - '.$d:'')."\n";}

$stamp=(string)time();
$u=(int)wp_insert_user(['user_login'=>'du.'.$stamp,'user_pass'=>wp_generate_password(20),'user_email'=>'du.'.$stamp.'@example.invalid','role'=>'subscriber']);
update_user_meta($u,'bd_plan','digital');update_user_meta($u,'bd_subscription_status','active');

$r=bd_dunning_record_failure($u,'card_declined');
ducheck('record-failure', !empty($r['ok']) && $r['attempts']===1 && $r['status']==='retrying', json_encode($r));
ducheck('next-retry-set', (int)(bd_dunning_state($u)['next_retry']??0) > time());
ducheck('not-due-immediately', bd_dunning_retry_due($u)===false);

// force due
$st=bd_dunning_state($u);$st['next_retry']=time()-1;update_user_meta($u,'bd_dunning',$st);
ducheck('due-now', bd_dunning_retry_due($u)===true);

// successful retry recovers
add_filter('bd_dunning_retry_result',function(){return true;},999);
$r2=bd_dunning_run_retry($u);
ducheck('recovered', !empty($r2['recovered']), json_encode($r2));
ducheck('cleared', bd_dunning_state($u)===[]);
ducheck('status-active', (string)get_user_meta($u,'bd_subscription_status',true)==='active');
remove_all_filters('bd_dunning_retry_result');

// failed retries until cancel
$u2=(int)wp_insert_user(['user_login'=>'du2.'.$stamp,'user_pass'=>wp_generate_password(20),'user_email'=>'du2.'.$stamp.'@example.invalid','role'=>'subscriber']);
update_user_meta($u2,'bd_plan','digital');update_user_meta($u2,'bd_subscription_status','active');
bd_dunning_record_failure($u2,'card_declined');
add_filter('bd_dunning_retry_result',function(){return false;},999);
$sched=bd_dunning_schedule();
// run through all attempts
for($i=0;$i<count($sched)+1;$i++){
    $st=bd_dunning_state($u2);if(($st['status']??'')!=='retrying')break;
    $st['next_retry']=time()-1;update_user_meta($u2,'bd_dunning',$st);
    bd_dunning_run_retry($u2);
}
$final=bd_dunning_state($u2);
ducheck('cancelled-after-max', ($final['status']??'')==='cancelled', json_encode($final));
ducheck('subscription-cancelled', (string)get_user_meta($u2,'bd_subscription_status',true)==='cancelled');
remove_all_filters('bd_dunning_retry_result');

// process_due
$u3=(int)wp_insert_user(['user_login'=>'du3.'.$stamp,'user_pass'=>wp_generate_password(20),'user_email'=>'du3.'.$stamp.'@example.invalid','role'=>'subscriber']);
update_user_meta($u3,'bd_plan','digital');update_user_meta($u3,'bd_subscription_status','active');
bd_dunning_record_failure($u3,'card_declined');
$st=bd_dunning_state($u3);$st['next_retry']=time()-1;update_user_meta($u3,'bd_dunning',$st);
add_filter('bd_dunning_retry_result',function(){return true;},999);
$proc=bd_dunning_process_due();
ducheck('process-due-counts', ($proc['processed']??0)>=1, json_encode($proc));
remove_all_filters('bd_dunning_retry_result');

require_once ABSPATH.'wp-admin/includes/user.php';
foreach([$u,$u2,$u3] as $x) wp_delete_user($x);
echo "\n".$GLOBALS['du_ok']." passed, ".$GLOBALS['du_fail']." failed\n";
exit($GLOBALS['du_fail']?1:0);