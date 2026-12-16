<?php
/**
 * Live checks for ad slots, placements, house ads and ads.txt (ads plugin).
 * Run: wp eval-file wp-content/plugins/blank-desk-ads/tests/live-ads.php
 */
defined('ABSPATH')||exit;
$GLOBALS['ad_ok']=0; $GLOBALS['ad_fail']=0;
function adcheck(string $name,bool $cond,string $detail=''):void{ $GLOBALS[$cond?'ad_ok':'ad_fail']++; echo ($cond?'PASS':'FAIL').' '.$name.($detail!==''?' — '.$detail:'')."\n"; }
global $wpdb;
$admins=get_users(['role'=>'administrator','number'=>1,'fields'=>'ID']);
$adminId=(int)($admins[0]??0);
wp_set_current_user($adminId);
$tbl=$wpdb->prefix.'bd_ad_placements';
$wpdb->query("DELETE FROM $tbl WHERE campaign LIKE 'adstest%' OR unit LIKE 'https://example.invalid/%' OR unit IN ('ca-pub-HIGH','ca-pub-LOW','ca-pub-ROME','ca-pub-ENDED','ca-pub-TABLE0001','ca-pub-BLOCK0001')");
$rowsBefore=array_map('intval',$wpdb->get_col("SELECT id FROM $tbl")?:[]);
$clearMemo=function(){ $GLOBALS['bd_ad_memo']=[]; $GLOBALS['bd_ad_boundary_done']=null; };
$saveA=function(array $in) use($adminId): array { $r=bd_ad_placement_save($adminId,$in); if(($r['ok']??false)&&empty($r['house'])) bd_ad_placement_approve((int)$r['id'],$adminId); return $r; };

// --- slot registry ---
$reg=bd_ad_slot_registry();
adcheck('registry-slots', count($reg)===5 && isset($reg['story_after_article']));
adcheck('registry-sizes', bd_ad_slot_sizes('front_top')===['728x90','320x50'] && bd_ad_slot_sizes('front_rail')===['160x600','300x600','300x250']);
adcheck('registry-block-name', ($reg['story_after_article']['block']??'')==='core/paragraph');
adcheck('registry-position-text', str_contains((string)($reg['story_after_article']['position']??''),'first paragraph'));

// --- the table ---
$cols=$wpdb->get_col("SHOW COLUMNS FROM $tbl");
$want=['id','edition','language','slot','size','campaign','network','unit','house','active','weight','approval','approved_by','approved_at','start_at','end_at','created_at'];
$missing=array_values(array_diff($want,array_map('strval',$cols)));
adcheck('table-columns', $missing===[], implode(',',$missing));
$indexes=$wpdb->get_results("SHOW INDEX FROM $tbl",ARRAY_A)?:[];
$keys=array_unique(array_column($indexes,'Key_name'));
adcheck('table-indexes', in_array('pick',$keys,true)&&in_array('window_end',$keys,true), implode(',',$keys));

// --- option slots keep working (the old surface) ---
$r=bd_ad_slot_save($adminId,['name'=>'front_top','size'=>'728x90','network'=>'adsense','ad_unit'=>'ca-pub-123456789012YYYY','edition'=>'rome','language'=>'it','active'=>1]);
adcheck('slot-save-ok', ($r['ok']??false)===true);
$clearMemo();
$html=bd_ad_slot_html('front_top',['edition'=>'rome','language'=>'it']);
adcheck('slot-render-escapes', str_contains($html,'data-size="728x90"')&&str_contains($html,'ca-pub-123456789012YYYY'));
adcheck('slot-edition-gate', bd_ad_slot_html('front_top',['edition'=>'brussels','language'=>'it'])==='');
adcheck('slot-inactive-renders-nothing', bd_ad_slot_html('front_rail',['edition'=>'rome','language'=>'it'])==='');
bd_ad_slot_save($adminId,['name'=>'front_bottom','size'=>'320x50','network'=>'adsense','ad_unit'=>'ca-pub-XXXX/YYYY','active'=>0]);
$clearMemo();
adcheck('slot-off-is-empty', bd_ad_slot_html('front_bottom',['edition'=>'rome','language'=>'it'])==='');
adcheck('slot-bad-size', (bd_ad_slot_save($adminId,['name'=>'front_grid','size'=>'9999x9999','network'=>'adsense','ad_unit'=>'u','active'=>1])['error']??'')==='bad_size');
adcheck('slot-size-per-slot', (bd_ad_slot_save($adminId,['name'=>'front_top','size'=>'300x600','network'=>'adsense','ad_unit'=>'u','active'=>1])['error']??'')==='bad_size');
bd_ad_slot_save($adminId,['name'=>'front_rail','size'=>'300x250','network'=>'house','ad_unit'=>'house://x','active'=>1]);
$clearMemo();
$house=bd_ad_slot_html('front_rail',[]);
adcheck('slot-house-safe', str_contains($house,'bd-house-ad')&&!str_contains($house,'<script'));
bd_ad_slot_save($adminId,['name'=>'front_grid','size'=>'300x250','network'=>'adsense','ad_unit'=>'"onmouseover="alert(1)','active'=>1]);
$clearMemo();
$xss=bd_ad_slot_html('front_grid',[]);
adcheck('slot-xss-escaped', str_contains($xss,'&quot;') && !str_contains($xss,'onmouseover="alert'), substr($xss,0,160));
$all=bd_ad_slots(); unset($all['front_top']);
update_option('bd_ad_slots',$all,false);
$clearMemo();
adcheck('slot-removed-empty', bd_ad_slot_html('front_top',[])==='');
adcheck('render-ad-alias', bd_render_ad('front_top',['edition'=>'brussels','language'=>'it'])==='');
update_option('bd_ad_slots',[],false);

// --- placements in the table ---
$clearMemo();
adcheck('empty-slot-empty', bd_ad_placement_for('front_bottom',[])===null && bd_ad_slot_html('front_bottom',[])==='');
$bad=bd_ad_placement_save($adminId,['slot'=>'nope','size'=>'728x90','network'=>'adsense','unit'=>'u','active'=>1]);
adcheck('placement-bad-slot', ($bad['error']??'')==='bad_slot');
$bad=bd_ad_placement_save($adminId,['slot'=>'front_bottom','size'=>'300x600','network'=>'adsense','unit'=>'u','active'=>1]);
adcheck('placement-size-per-slot', ($bad['error']??'')==='bad_size');
$bad=bd_ad_placement_save($adminId,['slot'=>'front_bottom','size'=>'728x90','network'=>'adsense','unit'=>'','active'=>1]);
adcheck('placement-needs-unit', ($bad['error']??'')==='no_unit');
$bad=bd_ad_placement_save($adminId,['slot'=>'front_bottom','size'=>'728x90','network'=>'house','house'=>1,'unit'=>'javascript:alert(1)','active'=>1]);
adcheck('placement-house-url-shape', ($bad['error']??'')==='bad_house_url');

$on=$saveA(['slot'=>'front_bottom','size'=>'728x90','network'=>'adsense','unit'=>'ca-pub-TABLE0001','campaign'=>'adstest-bottom','active'=>1,'weight'=>1]);
$clearMemo();
$phtml=bd_ad_slot_html('front_bottom',[]);
adcheck('placement-renders', ($on['ok']??false)===true && str_contains($phtml,'ca-pub-TABLE0001') && str_contains($phtml,'data-size="728x90"'), substr($phtml,0,120));
adcheck('placement-renders-once-markup', substr_count($phtml,'class="bd-ad"')===1);
$off=bd_ad_placement_save($adminId,['id'=>(int)$on['id'],'slot'=>'front_bottom','size'=>'728x90','network'=>'adsense','unit'=>'ca-pub-TABLE0001','campaign'=>'adstest-bottom','active'=>0,'weight'=>1]);
$clearMemo();
adcheck('placement-inactive-empty', ($off['ok']??false)===true && bd_ad_slot_html('front_bottom',[])==='');

// Third-party approval: a new creative is pending and renders nothing; an operator approves it; rejection hides it.
$pending=bd_ad_placement_save($adminId,['slot'=>'front_bottom','size'=>'728x90','network'=>'adsense','unit'=>'ca-pub-PENDING','campaign'=>'adstest-pending','active'=>1,'weight'=>50]);
$clearMemo();
adcheck('approval-starts-pending', ($pending['ok']??false)===true && ($pending['approval']??'')==='pending' && !str_contains(bd_ad_slot_html('front_bottom',[]),'ca-pub-PENDING'));
$appr=bd_ad_placement_approve((int)$pending['id'],$adminId);
$clearMemo();
adcheck('approval-operator-approves', ($appr['ok']??false)===true && str_contains(bd_ad_slot_html('front_bottom',[]),'ca-pub-PENDING'));
$rej=bd_ad_placement_reject((int)$pending['id'],$adminId);
$clearMemo();
adcheck('approval-reject-hides', ($rej['ok']??false)===true && !str_contains(bd_ad_slot_html('front_bottom',[]),'ca-pub-PENDING'));
adcheck('approval-rejected-cannot-approve', (bd_ad_placement_approve((int)$pending['id'],$adminId)['error']??'')==='rejected_cannot_approve');

// house placement: link with rel="sponsored"
$hh=bd_ad_placement_save($adminId,['slot'=>'front_grid','size'=>'300x250','network'=>'house','house'=>1,'unit'=>'https://example.invalid/offer','campaign'=>'adstest-spring','active'=>1]);
$clearMemo();
$hhtml=bd_ad_slot_html('front_grid',[]);
adcheck('placement-house-marked', ($hh['ok']??false)===true && str_contains($hhtml,'rel="sponsored') && str_contains($hhtml,'https://example.invalid/offer') && str_contains($hhtml,'adstest-spring'), substr($hhtml,0,160));
adcheck('placement-house-no-script', !str_contains($hhtml,'<script'));

// window: a row that ended yesterday never renders
$past=$saveA(['slot'=>'front_grid','size'=>'300x250','network'=>'adsense','unit'=>'ca-pub-ENDED','active'=>1,'weight'=>99,'start_at'=>'2020-01-01 00:00:00','end_at'=>'2020-01-02 00:00:00']);
$clearMemo();
$whtml=bd_ad_slot_html('front_grid',[]);
adcheck('placement-window-ended', ($past['ok']??false)===true && !str_contains($whtml,'ca-pub-ENDED') && str_contains($whtml,'adstest-spring'));
adcheck('placement-bad-window', (bd_ad_placement_save($adminId,['slot'=>'front_grid','size'=>'300x250','network'=>'adsense','unit'=>'u','active'=>1,'start_at'=>'2026-05-01 00:00:00','end_at'=>'2026-04-01 00:00:00'])['error']??'')==='bad_window');

// weight: the higher weight wins
$low=$saveA(['slot'=>'front_top','size'=>'728x90','network'=>'adsense','unit'=>'ca-pub-LOW','active'=>1,'weight'=>1]);
$high=$saveA(['slot'=>'front_top','size'=>'728x90','network'=>'adsense','unit'=>'ca-pub-HIGH','active'=>1,'weight'=>50]);
$clearMemo();
$top=bd_ad_slot_html('front_top',[]);
adcheck('placement-weight-order', str_contains($top,'ca-pub-HIGH') && !str_contains($top,'ca-pub-LOW'), substr($top,0,120));

// desk and language gate on a placement row
$romeOnly=$saveA(['slot'=>'front_bottom','size'=>'728x90','network'=>'adsense','unit'=>'ca-pub-ROME','campaign'=>'adstest-rome','edition'=>'rome','language'=>'it','active'=>1]);
$clearMemo();
adcheck('placement-desk-gate', bd_ad_placement_for('front_bottom',['edition'=>'rome','language'=>'it'])!==null && bd_ad_placement_for('front_bottom',['edition'=>'brussels','language'=>'it'])===null);

// --- the block boundary: after the first paragraph of one story, once ---
$story=(int)wp_insert_post(['post_type'=>'bd_story','post_status'=>'publish','post_title'=>'Ads block test '.time(),'post_content'=>'<p>One</p><p>Two</p>']);
update_post_meta($story,'bd_edition','rome'); update_post_meta($story,'bd_language','it');
$bp=$saveA(['slot'=>'story_after_article','size'=>'300x250','network'=>'adsense','unit'=>'ca-pub-BLOCK0001','campaign'=>'adstest-block','active'=>1]);
$render=function($content,array $b){ return apply_filters('render_block',$content,$b,new WP_Block($b)); };
$block=['blockName'=>'core/paragraph','attrs'=>[],'innerBlocks'=>[],'innerHTML'=>'<p>One</p>'];
$clearMemo();
$GLOBALS['wp_query']->is_single=true; $GLOBALS['wp_query']->is_singular=true; $GLOBALS['wp_query']->queried_object=get_post($story); $GLOBALS['wp_query']->queried_object_id=$story;
$GLOBALS['bd_ad_boundary_done']=null;
$first=$render('<p>One</p>',$block);
$second=$render('<p>Two</p>',$block);
adcheck('block-insert-after-paragraph', str_contains($first,'<p>One</p>') && str_contains($first,'ca-pub-BLOCK0001') && str_starts_with($first,'<p>One</p>'), substr($first,0,160));
adcheck('block-insert-once-per-page', !str_contains($second,'ca-pub-BLOCK0001'));
$GLOBALS['bd_ad_boundary_done']=null;
$heading=$render('<h2>Head</h2>',['blockName'=>'core/heading','attrs'=>[],'innerBlocks'=>[]]);
adcheck('block-insert-not-on-other-blocks', $heading==='<h2>Head</h2>');
// home page: no queried story object, no insert
$GLOBALS['bd_ad_boundary_done']=null;
$savedQ=$GLOBALS['wp_query']->queried_object; $savedT=$GLOBALS['wp_query']->queried_object_id;
$GLOBALS['wp_query']->is_single=false; $GLOBALS['wp_query']->is_singular=false; $GLOBALS['wp_query']->queried_object=null; $GLOBALS['wp_query']->queried_object_id=0;
$home=$render('<p>Home</p>',$block);
adcheck('block-insert-not-on-home', $home==='<p>Home</p>');
// a draft story never carries an ad (the workflow guard reverts publish->draft, so make it a draft)
$draftStory=(int)wp_insert_post(['post_type'=>'bd_story','post_status'=>'draft','post_title'=>'Ads draft test '.time(),'post_content'=>'<p>One</p>']);
update_post_meta($draftStory,'bd_edition','rome'); update_post_meta($draftStory,'bd_language','it');
$GLOBALS['wp_query']->queried_object=get_post($draftStory); $GLOBALS['wp_query']->queried_object_id=$draftStory;
$GLOBALS['bd_ad_boundary_done']=null;
$draft=$render('<p>One</p>',$block);
adcheck('block-insert-not-on-draft', $draft==='<p>One</p>' && get_post_status($draftStory)==='draft');
if($draftStory>0) wp_delete_post($draftStory,true);
$GLOBALS['wp_query']->queried_object=$savedQ; $GLOBALS['wp_query']->queried_object_id=$savedT;

// --- ads.txt ---
delete_option('bd_ads_txt_lines');
adcheck('ads-txt-empty-null', bd_ads_txt_body()==='');
update_option('bd_ads_txt_lines',"# comment\n\n google.com, pub-0000000000000000, DIRECT, f08c47fec0942fa0 \n<b>bad.example, 1, DIRECT</b>\n",false);
$body=bd_ads_txt_body();
$lines=array_values(array_filter(explode("\n",trim($body))));
adcheck('ads-txt-body', str_contains($body,'google.com, pub-0000000000000000, DIRECT, f08c47fec0942fa0') && !str_contains($body,'<b>') && !str_contains($body,'# comment'), $body);
adcheck('ads-txt-line-count', count($lines)===2, (string)count($lines));
delete_option('bd_ads_txt_lines');
adcheck('ads-txt-empty-404-again', bd_ads_txt_body()==='');

// Service proposal: Hermes proposes a third-party creative, which waits for an operator.
if(function_exists('bd_seed')) bd_seed();
$hermes=get_user_by('login','hermes.service');
if($hermes && function_exists('bd_guard_set_service_scopes')){
    bd_guard_set_service_scopes((int)$hermes->ID,['stories:read','ads:propose'],$adminId);
}
if($hermes){
    // The proposal needs the ads:propose scope. Set it as an operator would, restore after.
    $prevScopes=get_user_meta((int)$hermes->ID,'bd_service_scopes',true);
    if(function_exists('bd_guard_set_service_scopes')) bd_guard_set_service_scopes((int)$hermes->ID,['stories:read','ads:propose'],$adminId);
    $prop=bd_ad_placement_propose((int)$hermes->ID,['slot'=>'front_grid','size'=>'300x250','unit'=>'ca-pub-HERMES','campaign'=>'adstest-hermes','active'=>1,'weight'=>80]);
    $clearMemo();
    adcheck('approval-service-proposal-pending', ($prop['ok']??false)===true && ($prop['approval']??'')==='pending' && !str_contains(bd_ad_slot_html('front_grid',[]),'ca-pub-HERMES'));
    wp_set_current_user((int)$hermes->ID);
    adcheck('approval-service-cannot-approve', (bd_ad_placement_approve((int)$prop['id'],(int)$hermes->ID)['error']??'')==='denied');
    wp_set_current_user($adminId);
    bd_ad_placement_approve((int)$prop['id'],$adminId); $clearMemo();
    adcheck('approval-service-proposal-approved', str_contains(bd_ad_slot_html('front_grid',[]),'ca-pub-HERMES'));
    if(function_exists('bd_guard_set_service_scopes')){ if(is_array($prevScopes)) bd_guard_set_service_scopes((int)$hermes->ID,$prevScopes,$adminId); else delete_user_meta((int)$hermes->ID,'bd_service_scopes'); }
} else { adcheck('approval-service-proposal-pending', false, 'hermes.service missing'); }

// --- permission checks ---
wp_set_current_user(0);
$denied=bd_ad_placement_save(0,['slot'=>'front_bottom','size'=>'728x90','network'=>'adsense','unit'=>'u','active'=>1]);
adcheck('placement-needs-capability', ($denied['error']??'')==='denied');
adcheck('placement-delete-needs-capability', (bd_ad_placement_delete((int)$on['id'])['error']??'')==='denied');
wp_set_current_user($adminId);
adcheck('placement-delete-admin', (bd_ad_placement_delete((int)$on['id'])['ok']??false)===true);


// --- HG-102: approve-placement / reject-placement commands ---
$cmdPend=bd_ad_placement_propose($adminId,['slot'=>'front_grid','size'=>'300x250','unit'=>'ca-pub-CMDAPPROVE','campaign'=>'adstest-cmd-approve','active'=>1,'weight'=>60]);
$cmdPendId=(int)($cmdPend['id']??0);
$cmdPendRej=bd_ad_placement_propose($adminId,['slot'=>'front_grid','size'=>'300x250','unit'=>'ca-pub-CMDREJECT','campaign'=>'adstest-cmd-reject','active'=>1,'weight'=>50]);
$cmdPendRejId=(int)($cmdPendRej['id']??0);
$cmdDry=bd_automation_run_ai_command('approve-placement',$adminId,['id'=>$cmdPendId,'dry_run'=>true]);
$rowAfterDry=$wpdb->get_row($wpdb->prepare("SELECT approval FROM {$wpdb->prefix}bd_ad_placements WHERE id=%d",$cmdPendId),ARRAY_A);
adcheck('placement-approve-command-dry-run', !is_wp_error($cmdDry) && ($cmdDry['dry_run']??false)===true && ($rowAfterDry['approval']??'')==='pending', is_wp_error($cmdDry)?$cmdDry->get_error_code():json_encode($rowAfterDry));
$cmdApprove=bd_automation_run_ai_command('approve-placement',$adminId,['id'=>$cmdPendId]);
$cmdReject=bd_automation_run_ai_command('reject-placement',$adminId,['id'=>$cmdPendRejId]);
$rowApprove=$wpdb->get_row($wpdb->prepare("SELECT approval FROM {$wpdb->prefix}bd_ad_placements WHERE id=%d",$cmdPendId),ARRAY_A);
$rowReject=$wpdb->get_row($wpdb->prepare("SELECT approval FROM {$wpdb->prefix}bd_ad_placements WHERE id=%d",$cmdPendRejId),ARRAY_A);
adcheck('placement-approve-command', !is_wp_error($cmdApprove) && ($cmdApprove['approval']??'')==='approved' && ($rowApprove['approval']??'')==='approved', is_wp_error($cmdApprove)?$cmdApprove->get_error_code():json_encode($rowApprove));
adcheck('placement-reject-command', !is_wp_error($cmdReject) && ($cmdReject['approval']??'')==='rejected' && ($rowReject['approval']??'')==='rejected', is_wp_error($cmdReject)?$cmdReject->get_error_code():json_encode($rowReject));
$auditApprove=(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}bd_audit WHERE target=%s AND outcome='ok'",'command:approve-placement'));
$auditReject=(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}bd_audit WHERE target=%s AND outcome='ok'",'command:reject-placement'));
adcheck('placement-commands-audited', $auditApprove>0 && $auditReject>0, 'approve '.$auditApprove.' reject '.$auditReject);

// --- cleanup: remove only the rows this suite made ---
$wpdb->query("DELETE FROM $tbl WHERE campaign LIKE 'adstest%'");
foreach(array_diff(array_map('intval',$wpdb->get_col("SELECT id FROM $tbl")?:[]),$rowsBefore) as $madeId){ $wpdb->delete($tbl,['id'=>(int)$madeId]); }
delete_option('bd_ad_slots'); delete_option('bd_ads_txt_lines');
if($story>0) wp_delete_post($story,true);
$left=array_diff(array_map('intval',$wpdb->get_col("SELECT id FROM $tbl")?:[]),$rowsBefore);
adcheck('cleanup-no-rows', $left===[], implode(',',$left));

echo "\n".$GLOBALS['ad_ok']." passed, ".$GLOBALS['ad_fail']." failed\n";
