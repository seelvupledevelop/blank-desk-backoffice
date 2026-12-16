<?php
defined('ABSPATH')||exit;
$GLOBALS['fcf_ok']=0;$GLOBALS['fcf_fail']=0;
function fcfcheck(string $n,bool $c,string $d=''):void{$GLOBALS[$c?'fcf_ok':'fcf_fail']++;echo ($c?'PASS':'FAIL').' '.$n.($d!==''?' - '.$d:'')."\n";}

// toggle off for the test, then restore the prior values
$oldFcf=get_option('bd_fcf_enabled',null);
$oldFcfCount=get_option('bd_fcf_count',null);
update_option('bd_fcf_enabled',false);
update_option('bd_fcf_count',2);
fcfcheck('disabled',!bd_fcf_enabled());
fcfcheck('count-clamp',bd_fcf_count()===2);

// enable
update_option('bd_fcf_enabled',true);
fcfcheck('enabled',bd_fcf_enabled());

// crawler detection via UA
$_SERVER['HTTP_USER_AGENT']='Googlebot/2.1';
fcfcheck('crawler-detected',bd_fcf_is_crawler());
$_SERVER['HTTP_USER_AGENT']='Mozilla/5.0';
fcfcheck('not-crawler',!bd_fcf_is_crawler());

// count limit for a user
$stamp=(string)time();
$u=(int)wp_insert_user(['user_login'=>'fcf.'.$stamp,'user_pass'=>wp_generate_password(20),'user_email'=>'fcf.'.$stamp.'@example.invalid','role'=>'subscriber']);
delete_user_meta($u,'bd_fcf_reads');
fcfcheck('can-read-1',bd_fcf_can_read($u,101));
bd_fcf_record($u,101);
fcfcheck('can-read-2',bd_fcf_can_read($u,102));
bd_fcf_record($u,102);
fcfcheck('blocked-after-count',!bd_fcf_can_read($u,103));
fcfcheck('already-read-still-ok',bd_fcf_can_read($u,101));

// bad count clamp
update_option('bd_fcf_count',0);
fcfcheck('count-min',bd_fcf_count()===1);
update_option('bd_fcf_count',99);
fcfcheck('count-max',bd_fcf_count()===10);
update_option('bd_fcf_count',2);

require_once ABSPATH.'wp-admin/includes/user.php';
wp_delete_user($u);
if($oldFcf===null) delete_option('bd_fcf_enabled'); else update_option('bd_fcf_enabled',$oldFcf);
if($oldFcfCount===null) delete_option('bd_fcf_count'); else update_option('bd_fcf_count',$oldFcfCount);
echo "\n".$GLOBALS['fcf_ok']." passed, ".$GLOBALS['fcf_fail']." failed\n";
exit($GLOBALS['fcf_fail']?1:0);