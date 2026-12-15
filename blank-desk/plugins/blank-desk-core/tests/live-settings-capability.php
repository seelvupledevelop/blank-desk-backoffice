<?php
/**
 * Live checks that a plain subscriber cannot write any plugin settings screen.
 * Run: wp eval-file wp-content/plugins/blank-desk-core/tests/live-settings-capability.php --allow-root
 *
 * Each handler runs in a child PHP process. A correct handler calls wp_die() before
 * any write, so the child prints DENIED. A handler that redirects, exits or writes
 * prints ALLOWED or nothing, and this test fails.
 */
defined('ABSPATH')||exit;
global $wpdb;

$GLOBALS['s_ok']=0; $GLOBALS['s_fail']=0;
function scheck(string $name,bool $cond,string $detail=''): void {
    if($cond){ $GLOBALS['s_ok']++; echo "PASS $name\n"; }
    else { $GLOBALS['s_fail']++; echo "FAIL $name".($detail!==''?' — '.$detail:'')."\n"; }
}

$stamp=(string)time();
$sub=(int)wp_insert_user([
    'user_login'=>'settings.'.$stamp,
    'user_pass'=>wp_generate_password(24),
    'user_email'=>'settings.'.$stamp.'@example.invalid',
    'display_name'=>'Settings Probe',
    'role'=>'subscriber',
]);
wp_set_current_user($sub);

$child=sys_get_temp_dir().'/bd-settings-child-'.getmypid().'.php';
file_put_contents($child, <<<'PHP'
<?php
$root=$argv[1]; $uid=(int)$argv[2]; $mode=$argv[3]; $name=$argv[4]; $payload=json_decode(base64_decode($argv[5]),true)?:[];
define('WP_USE_THEMES',false);
require $root.'/wp-load.php';
wp_set_current_user($uid);
$_POST=$payload; $_REQUEST=$payload; $_SERVER['REQUEST_METHOD']='POST';
add_filter('wp_die_handler',function(){ return function($message,$title,$args){ throw new Exception('BD_DENIED'); }; });
try {
    if($mode==='action') do_action('admin_post_'.$name);
    else call_user_func($name);
    echo 'ALLOWED';
} catch(Throwable $e) {
    echo str_contains($e->getMessage(),'BD_DENIED')?'DENIED':'ERROR:'.$e->getMessage();
}
PHP
);

/**
 * Run one settings write as the subscriber. Valid nonce is supplied so the nonce
 * check cannot hide a missing capability check.
 */
function settings_child_denied(string $root,string $child,int $uid,string $mode,string $name,string $nonce,array $payload): array {
    $payload['_wpnonce']=wp_create_nonce($nonce);
    $cmd=escapeshellarg(PHP_BINARY).' '.escapeshellarg($child).' '.escapeshellarg($root).' '.(int)$uid.' '.escapeshellarg($mode).' '.escapeshellarg($name).' '.escapeshellarg(base64_encode((string)wp_json_encode($payload)));
    $des=[1=>['pipe','w'],2=>['pipe','w']];
    $p=proc_open($cmd,$des,$pipes);
    if(!is_resource($p)) return ['ok'=>false,'out'=>'','err'=>'proc_open failed'];
    $out=(string)stream_get_contents($pipes[1]); $err=(string)stream_get_contents($pipes[2]);
    fclose($pipes[1]); fclose($pipes[2]);
    $code=proc_close($p);
    return ['ok'=>str_contains($out,'DENIED'),'out'=>trim($out),'err'=>trim($err),'code'=>$code];
}

// Settings actions and the nonce each handler expects. The payload is valid enough
// to reach the capability check, never enough to write if the check is missing.
$actions=[
    ['bd_editions_save','bd_editions_save',['editions'=>[]]],
    ['bd_queue_decide','bd_queue_decide',['story'=>0,'decision'=>'approve']],
    ['bd_story_workflow','bd_story_workflow',['story'=>0,'op'=>'retract']],
    ['bd_media_rights','bd_media_rights',['story'=>0,'rights'=>'owned']],
    ['bd_front_save','bd_front_save',['edition_language'=>'rome:it','slots'=>[]]],
    ['bd_import','bd_import',['rows'=>'[]']],
    ['bd_issue_create','bd_issue_create',['edition_language'=>'rome:it','volume'=>1,'issue_number'=>1,'issue_date'=>'2026-01-01']],
    ['bd_issue_status','bd_issue_status',['issue'=>0,'status'=>'open']],
    ['bd_bulk_plan','bd_bulk_plan',['ids'=>[],'bulk_action'=>'approve']],
    ['bd_bulk_execute','bd_bulk_execute',['job'=>0,'digest'=>'x']],
    ['bd_social_decide','bd_social_decide',['job'=>0,'decision'=>'approve']],
    ['bd_ad_save','bd_ad_save',['name'=>'front_top','size'=>'728x90','network'=>'adsense','ad_unit'=>'u','active'=>1]],
    ['bd_ad_placement_save','bd_ad_placement_save',['slot'=>'front_top','size'=>'728x90','campaign'=>'probe','unit'=>'u']],
    ['bd_ad_placement_approve','bd_ad_placement_approve',['id'=>0]],
    ['bd_ad_placement_reject','bd_ad_placement_reject',['id'=>0]],
    ['bd_ad_placement_delete','bd_ad_placement_delete',['id'=>0]],
    ['bd_ads_txt_save','bd_ads_txt_save',['lines'=>'probe']],
    ['bd_guard_scopes_save','bd_guard_scopes_save',['user_id'=>$sub,'scopes'=>[]]],
    ['bd_pres_save','bd_pres_save',['edition'=>'global','language'=>'','lead_ids'=>'']],
    ['bd_nl_save','bd_nl_save',['id'=>0,'list_key'=>'main','subject'=>'probe','body'=>'probe']],
    ['bd_automation_run','bd_automation_run',['command'=>'search','payload'=>'{}']],
    ['bd_newsletter_queue','bd_newsletter_queue',['edition'=>'rome','language'=>'it','stories'=>[]]],
    ['bd_newsletter_test','bd_newsletter_test',['to'=>'probe@example.invalid','edition'=>'rome','language'=>'it','stories'=>[]]],
    ['bd_retention_save','bd_retention_save',['bd_retention'=>[]]],
    ['bd_retention_now','bd_retention_now',[]],
    ['bd_reader_entitlement','bd_reader_entitlement',['user_id'=>$sub,'operation'=>'grant','plan'=>'digital','days'=>30,'reason'=>'self grant']],
];
foreach($actions as [$action,$nonce,$payload]){
    $r=settings_child_denied(ABSPATH,$child,$sub,'action',$action,$nonce,$payload);
    scheck('subscriber-denied-'.$action,$r['ok'],'out='.$r['out'].' err='.$r['err'].' code='.$r['code']);
}

// Two settings screens keep their POST handler in the page callback.
$pages=[
    ['bd_front_page_admin','bd_fp_save',['bd_fp_save'=>'1','ids'=>[]]],
    ['bd_mail_admin_page','bd_mail_settings',['bd_mail_save'=>'1','host'=>'bad.example']],
    ['bd_consent_admin_page','bd_consent_settings',['bd_consent_save'=>'1','banner_title'=>'probe']],
];
foreach($pages as [$callback,$nonce,$payload]){
    $r=settings_child_denied(ABSPATH,$child,$sub,'callback',$callback,$nonce,$payload);
    scheck('subscriber-denied-'.$callback,$r['ok'],'out='.$r['out'].' err='.$r['err'].' code='.$r['code']);
}

// Direct save functions must refuse the subscriber too, not only the menu.
$direct=[];
$direct['bd_save_editions']=(bd_save_editions([],$sub)['error']??'')==='denied';
$direct['bd_front_plan_save']=(bd_front_plan_save($sub,'rome','it',[])['error']??'')==='denied';
$direct['bd_pres_save']=(bd_pres_save('global','',[],$sub)['error']??'')==='denied';
$direct['bd_ad_slot_save']=(bd_ad_slot_save($sub,['name'=>'front_top','size'=>'728x90','network'=>'adsense','ad_unit'=>'u'])['error']??'')==='denied';
$direct['bd_manual_entitlement_change']=(bd_manual_entitlement_change($sub,'grant','digital',30,'self')['error']??'')==='denied';
foreach($direct as $name=>$ok) scheck('subscriber-direct-'.$name,$ok);

// Proof the subscriber still works as a reader: no accidental role change.
scheck('subscriber-remains-subscriber',in_array('subscriber',get_userdata($sub)->roles,true));

// The two front-page screens have different labels and different data.
$admins=get_users(['role'=>'administrator','number'=>1]);
$admin=(int)($admins[0]->ID??0);
wp_set_current_user($admin);
ob_start(); bd_front_page_admin(); $fp=(string)ob_get_clean();
ob_start(); bd_admin_front(); $desk=(string)ob_get_clean();
scheck('label-global-front-page',str_contains($fp,'Global front page')&&!str_contains($fp,'<h1>Front page</h1>'));
scheck('label-desk-front-page',str_contains($desk,'Desk front page')&&!str_contains($desk,'<h1>Front page</h1>'));
scheck('labels-are-distinct',str_contains($fp,'Global front page')&&str_contains($desk,'Desk front page'));
wp_set_current_user(0);
@unlink($child);
require_once ABSPATH.'wp-admin/includes/user.php';
wp_delete_user($sub);

echo "\n".$GLOBALS['s_ok'].' passed, '.$GLOBALS['s_fail']." failed\n";
if($GLOBALS['s_fail']>0) exit(1);
