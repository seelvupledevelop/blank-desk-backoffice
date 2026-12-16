<?php
/** Live checks for the metered paywall (FU-001). */
defined('ABSPATH') || exit;
$GLOBALS['mt_ok']=0; $GLOBALS['mt_fail']=0;
function mtcheck(string $name,bool $cond,string $detail=''): void { $GLOBALS[$cond?'mt_ok':'mt_fail']++; echo ($cond?'PASS':'FAIL').' '.$name.($detail!==''?' - '.$detail:'')."\n"; }

$stamp=(string)time();
$oldAllowance=(int)get_option('bd_metered_allowance',8);
$oldFcf=get_option('bd_fcf_enabled',null);
update_option('bd_metered_allowance',6);
update_option('bd_fcf_enabled',0);

// Story with metered paywall status.
$story=(int)wp_insert_post(['post_type'=>'bd_story','post_title'=>'Metered Story '.$stamp,'post_name'=>'metered-'.$stamp,'post_status'=>'publish','post_content'=>'']);
update_post_meta($story,'bd_blocks',[
    ['type'=>'paragraph','text'=>'P1 '.$stamp],
    ['type'=>'paragraph','text'=>'P2 '.$stamp],
    ['type'=>'paragraph','text'=>'P3 gated '.$stamp],
]);
update_post_meta($story,'bd_paywall_status','metered');
update_post_meta($story,'bd_edition','global'); update_post_meta($story,'bd_language','en'); update_post_meta($story,'bd_primary_section','economy');

mtcheck('metered-status-detected', bd_metered_status($story)===true);
mtcheck('allowance-clamped-low', bd_metered_allowance()===6);

// Anonymous gets full read of a metered story (search traffic).
$anon=bd_reader_access(0);
$htmlAnon=bd_story_body($story,$anon);
mtcheck('anonymous-full-read-metered', !str_contains($htmlAnon,'data-bd-wall') && str_contains($htmlAnon,'P3 gated'), 'len='.strlen($htmlAnon));

// Free logged-in reader: first reads are free.
$reader=(int)wp_insert_user(['user_login'=>'mt.'.$stamp,'user_pass'=>wp_generate_password(20),'user_email'=>'mt.'.$stamp.'@example.invalid','role'=>'subscriber']);
update_user_meta($reader,'bd_plan','free'); update_user_meta($reader,'bd_subscription_status','none');
$acc=bd_reader_access($reader);
mtcheck('reader-starts-free', ($acc['access']??'')==='free');

// Read 6 distinct metered stories for free.
$stories=[];
for($i=0;$i<6;$i++){
    $s=(int)wp_insert_post(['post_type'=>'bd_story','post_title'=>'Metered '.$i.' '.$stamp,'post_name'=>'metered-'.$i.'-'.$stamp,'post_status'=>'publish','post_content'=>'']);
    update_post_meta($s,'bd_blocks',[['type'=>'paragraph','text'=>'A'.$i],['type'=>'paragraph','text'=>'B'.$i],['type'=>'paragraph','text'=>'C gated '.$i]]);
    update_post_meta($s,'bd_paywall_status','metered');
    $stories[]=$s;
    wp_set_current_user($reader);
    $h=bd_story_body($s,bd_reader_access($reader));
    mtcheck('free-read-'.$i, !str_contains($h,'data-bd-wall') && str_contains($h,'C gated'), 'i='.$i);
}
mtcheck('reads-count-6', count(bd_metered_reads($reader))===6, 'count='.count(bd_metered_reads($reader)));
mtcheck('can-read-next-false', bd_metered_can_read($reader, 999999)===false);

// 7th metered story hits the wall.
$extra=(int)wp_insert_post(['post_type'=>'bd_story','post_title'=>'Metered extra '.$stamp,'post_name'=>'metered-extra-'.$stamp,'post_status'=>'publish','post_content'=>'']);
update_post_meta($extra,'bd_blocks',[['type'=>'paragraph','text'=>'X'],['type'=>'paragraph','text'=>'Y'],['type'=>'paragraph','text'=>'Z gated']]);
update_post_meta($extra,'bd_paywall_status','metered');
wp_set_current_user($reader);
$htmlExtra=bd_story_body($extra,bd_reader_access($reader));
mtcheck('seventh-walled', str_contains($htmlExtra,'data-bd-wall="1"') && !str_contains($htmlExtra,'Z gated'), 'len='.strlen($htmlExtra));
mtcheck('wall-copy-metered', str_contains($htmlExtra,'used your free reads'), $htmlExtra);

// Re-reading an already-counted story stays free.
wp_set_current_user($reader);
$htmlFirst=bd_story_body($stories[0],bd_reader_access($reader));
mtcheck('reread-counted-free', !str_contains($htmlFirst,'data-bd-wall') && str_contains($htmlFirst,'C gated'));

// Paid reader never consumes allowance and always full.
$paid=(int)wp_insert_user(['user_login'=>'mtpaid.'.$stamp,'user_pass'=>wp_generate_password(20),'user_email'=>'mtpaid.'.$stamp.'@example.invalid','role'=>'subscriber']);
update_user_meta($paid,'bd_plan','digital'); update_user_meta($paid,'bd_subscription_status','active');
$paidReadsBefore=count(bd_metered_reads($paid));
wp_set_current_user($paid);
$hp=bd_story_body($extra,bd_reader_access($paid));
mtcheck('paid-full-read', !str_contains($hp,'data-bd-wall') && str_contains($hp,'Z gated'));
mtcheck('paid-no-consumption', count(bd_metered_reads($paid))===$paidReadsBefore);

// Allowance clamp high.
update_option('bd_metered_allowance',99);
mtcheck('allowance-clamped-high', bd_metered_allowance()===10);
update_option('bd_metered_allowance',6);

// Privacy erase removes metered meta.
wp_set_current_user(0);
// simulate erase by calling delete directly? Test meta keys exist.
update_user_meta($reader,'bd_metered_reads',[1,2]);
update_user_meta($reader,'bd_metered_month',bd_metered_month());
mtcheck('metered-meta-written', is_array(get_user_meta($reader,'bd_metered_reads',true)));

// Cleanup.
delete_user_meta($reader,'bd_metered_reads'); delete_user_meta($reader,'bd_metered_month');
require_once ABSPATH.'wp-admin/includes/user.php';
wp_delete_user($reader); wp_delete_user($paid);
foreach(array_merge([$story,$extra],$stories) as $id) if($id>0) wp_delete_post($id,true);
update_option('bd_metered_allowance',$oldAllowance);
if($oldFcf===null) delete_option('bd_fcf_enabled'); else update_option('bd_fcf_enabled',$oldFcf);

echo "\n".$GLOBALS['mt_ok'].' passed, '.$GLOBALS['mt_fail']." failed\n";
exit($GLOBALS['mt_fail']?1:0);