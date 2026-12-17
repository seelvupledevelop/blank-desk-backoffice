<?php
/**
 * Ads admin: slots (option bd_ad_slots), placements (table bd_ad_placements)
 * and the ads.txt lines (option bd_ads_txt_lines).
 * A slot renders nothing unless it is active AND has a network and an ad
 * unit. No placeholder is ever presented as a live ad. All output is
 * escaped; sizes come from the slot registry.
 */
declare(strict_types=1);
defined('ABSPATH')||exit;

const BD_AD_SLOT_NAMES=['front_top','front_grid','front_rail','front_bottom','story_after_article'];
const BD_AD_SIZES=['320x50','300x250','728x90','336x280','160x600','300x600'];
const BD_AD_NETWORKS=['adsense','house','creative'];

/** All slots, normalized. */
function bd_ad_slots(): array {
    $raw=get_option('bd_ad_slots',[]);
    if(!is_array($raw)) return [];
    $out=[];
    foreach($raw as $s){
        if(!is_array($s)) continue;
        $out[(string)($s['name']??'')]=$s;
    }
    return $out;
}
/** Save one slot. Manage the front page permission or site admins. */
function bd_ad_slot_save(int $uid,array $slot): array {
    if(!current_user_can('manage_options')) return ['error'=>'denied'];
    $name=(string)($slot['name']??'');
    if(!in_array($name,BD_AD_SLOT_NAMES,true)) return ['error'=>'bad_name'];
    if(isset($slot['remove'])){ $all=bd_ad_slots(); unset($all[$name]); update_option('bd_ad_slots',$all,false); return ['ok'=>true]; }
    $size=(string)($slot['size']??'');
    if(!in_array($size,bd_ad_slot_sizes($name),true)) return ['error'=>'bad_size'];
    $network=(string)($slot['network']??'adsense');
    if(!in_array($network,BD_AD_NETWORKS,true)) return ['error'=>'bad_network'];
    $unit=trim((string)($slot['ad_unit']??''));
    if($unit!==''&&strlen($unit)>128) return ['error'=>'bad_unit'];
    $edition=(string)($slot['edition']??''); $language=(string)($slot['language']??'');
    if($edition!==''&&function_exists('bd_editions_opt')){
        $eds=bd_editions_opt(); $found=false;
        foreach($eds as $e){ if(($e['code']??'')===$edition){ $found=true; break; } }
        if(!$found) return ['error'=>'no_desk'];
    }
    $all=bd_ad_slots();
    $all[$name]=['name'=>$name,'edition'=>$edition,'language'=>$language,'placement'=>$name,'size'=>$size,
        'active'=>!empty($slot['active']),'network'=>$network,'ad_unit'=>$unit];
    update_option('bd_ad_slots',$all,false);
    bd_audit($uid,"adslot:$name",'save','ok');
    return ['ok'=>true];
}
/**
 * Safe markup for one slot. A stored placement row wins; the option slot is
 * the fallback. Returns '' when the slot must not render.
 */
function bd_ad_slot_html(string $name,array $ctx=[]): string {
    // Ad consent gate: no ad markup, script or count without the Ads category.
    if(function_exists('bd_consent_allows') && !bd_consent_allows('ads')) return '';
    $row=function_exists('bd_ad_placement_for')?bd_ad_placement_for($name,$ctx):null;
    if(is_array($row)) return bd_ad_placement_html($row,$ctx);
    $all=bd_ad_slots();
    $s=$all[$name]??null;
    if(!$s||empty($s['active'])) return '';
    if(($s['network']??'')===''||($s['ad_unit']??'')==='') return '';
    $size=(string)($s['size']??'');
    if(!in_array($size,BD_AD_SIZES,true)) return '';
    if(($s['edition']??'')!==''&&($ctx['edition']??'')!==''&&($s['edition']!==($ctx['edition']??''))) return '';
    if(($s['language']??'')!==''&&($ctx['language']??'')!==''&&($s['language']!==($ctx['language']??''))) return '';
    if(($s['network']??'')==='house'){
        return '<div class="bd-ad" data-placement="'.esc_attr($name).'"><a class="bd-house-ad" href="'.esc_url(home_url('/')).'" rel="sponsored noopener" data-ad-slot="'.esc_attr($name).'">House advertisement</a></div>';
    }
    return '<div class="bd-ad" data-placement="'.esc_attr($name).'" data-size="'.esc_attr($size).'">'
        .'<ins class="adsbygoogle" style="display:block" data-ad-client="'.esc_attr((string)$s['ad_unit']).'" data-ad-slot="'.esc_attr($name).'" data-ad-format="fixed" data-ad-size="'.esc_attr($size).'"></ins></div>';
}

add_action('admin_menu',function(){ add_submenu_page('bd','Ads','Ads','edit_posts','bd-ads','bd_admin_ads'); });

add_action('admin_post_bd_ad_save',function(){
    check_admin_referer('bd_ad_save');
    if(!current_user_can('manage_options')) wp_die('Denied',403);
    $r=bd_ad_slot_save(get_current_user_id(),[
        'name'=>(string)($_POST['name']??''),'size'=>(string)($_POST['size']??''),'network'=>(string)($_POST['network']??''),
        'ad_unit'=>(string)($_POST['ad_unit']??''),'edition'=>(string)($_POST['edition']??''),'language'=>(string)($_POST['language']??''),
        'active'=>isset($_POST['active']),'remove'=>isset($_POST['remove']),
    ]);
    if(isset($r['error'])){ wp_safe_redirect(add_query_arg(['page'=>'bd-ads','bd_msg'=>'error','bd_reason'=>$r['error']],admin_url('admin.php'))); exit; }
    wp_safe_redirect(add_query_arg(['page'=>'bd-ads','bd_msg'=>'saved'],admin_url('admin.php'))); exit;
});

add_action('admin_post_bd_ad_placement_save',function(){
    check_admin_referer('bd_ad_placement_save');
    if(!current_user_can('manage_options')) wp_die('Denied',403);
    $uid=get_current_user_id();
    $in=[
        'id'=>(int)($_POST['id']??0),'slot'=>(string)($_POST['slot']??''),'size'=>(string)($_POST['size']??''),
        'edition'=>(string)($_POST['edition']??''),'language'=>(string)($_POST['language']??''),
        'campaign'=>(string)($_POST['campaign']??''),'network'=>(string)($_POST['network']??''),
        'unit'=>(string)($_POST['unit']??''),'house'=>isset($_POST['house']),'active'=>isset($_POST['active']),
        'click_url'=>(string)($_POST['click_url']??''),'creative_kind'=>(string)($_POST['creative_kind']??''),
        'float_enabled'=>isset($_POST['float_enabled']),'float_seconds'=>(int)($_POST['float_seconds']??10),
        'weight'=>(int)($_POST['weight']??0),'start_at'=>(string)($_POST['start_at']??''),'end_at'=>(string)($_POST['end_at']??''),
    ];
    // Validate and store an uploaded creative before the placement row is saved.
    $pre=null;
    if(!empty($_FILES['creative']['name'])&&isset($_FILES['creative']['tmp_name'])){
        $slot=(string)($in['slot']??''); $reg=bd_ad_slot_registry();
        if(isset($reg[$slot])){
            $size=trim((string)($in['size']??'')); if($size==='') $size=(string)($reg[$slot]['sizes'][0]??'');
            $chk=bd_ad_validate_creative_file((string)$_FILES['creative']['tmp_name'],$slot,$size);
            if(empty($chk['ok'])){ wp_safe_redirect(add_query_arg(['page'=>'bd-ads','bd_msg'=>'error','bd_reason'=>'creative_'.(string)($chk['error']??'bad_type')],admin_url('admin.php'))); exit; }
            $st=bd_ad_store_creative_file((string)$_FILES['creative']['tmp_name'],$chk,$slot);
            if(isset($st['error'])){ wp_safe_redirect(add_query_arg(['page'=>'bd-ads','bd_msg'=>'error','bd_reason'=>'creative_'.(string)$st['error']],admin_url('admin.php'))); exit; }
            $in['creative_url']=(string)$st['file_url']; $in['creative_kind']=(string)$chk['kind']; $in['creative_mime']=(string)$chk['mime'];
            $in['creative_width']=(int)$chk['width']; $in['creative_height']=(int)$chk['height']; $in['creative_bytes']=(int)$chk['bytes'];
            if(($in['network']??'')==='house') $in['network']='creative';
            $pre=['check'=>$chk,'url'=>(string)$st['file_url']];
        }
    }
    $r=bd_ad_placement_save($uid,$in);
    if(isset($r['error'])){ wp_safe_redirect(add_query_arg(['page'=>'bd-ads','bd_msg'=>'error','bd_reason'=>$r['error']],admin_url('admin.php'))); exit; }
    $pid=(int)($r['id']??0);
    if($pid>0&&is_array($pre)){
        bd_ad_creative_log(0,$pid,$pre['check'],$pre['url'],$uid);
        bd_ad_verify_placement($pid,$uid);
    }
    wp_safe_redirect(add_query_arg(['page'=>'bd-ads','bd_msg'=>'saved'],admin_url('admin.php'))); exit;
});

add_action('admin_post_bd_ad_placement_verify',function(){
    check_admin_referer('bd_ad_placement_verify');
    if(!current_user_can('manage_options')) wp_die('Denied',403);
    $r=bd_ad_verify_placement((int)($_POST['id']??0),get_current_user_id());
    if(isset($r['error'])){ wp_safe_redirect(add_query_arg(['page'=>'bd-ads','bd_msg'=>'error','bd_reason'=>$r['error']],admin_url('admin.php'))); exit; }
    wp_safe_redirect(add_query_arg(['page'=>'bd-ads','bd_msg'=>'verified','bd_check'=>(string)($r['status']??'')],admin_url('admin.php'))); exit;
});

add_action('admin_post_bd_ad_placement_approve',function(){
    check_admin_referer('bd_ad_placement_approve');
    if(!current_user_can('manage_options')) wp_die('Denied',403);
    $r=bd_ad_placement_approve((int)($_POST['id']??0),get_current_user_id(),(string)($_POST['note']??''));
    if(isset($r['error'])){ wp_safe_redirect(add_query_arg(['page'=>'bd-ads','bd_msg'=>'error','bd_reason'=>$r['error'],'bd_check'=>(string)($r['check']['status']??'')],admin_url('admin.php'))); exit; }
    wp_safe_redirect(add_query_arg(['page'=>'bd-ads','bd_msg'=>'approved'],admin_url('admin.php'))); exit;
});
add_action('admin_post_bd_ad_placement_reject',function(){
    check_admin_referer('bd_ad_placement_reject');
    if(!current_user_can('manage_options')) wp_die('Denied',403);
    $r=bd_ad_placement_reject((int)($_POST['id']??0),get_current_user_id(),(string)($_POST['note']??''));
    if(isset($r['error'])){ wp_safe_redirect(add_query_arg(['page'=>'bd-ads','bd_msg'=>'error','bd_reason'=>$r['error']],admin_url('admin.php'))); exit; }
    wp_safe_redirect(add_query_arg(['page'=>'bd-ads','bd_msg'=>'rejected'],admin_url('admin.php'))); exit;
});

add_action('admin_post_bd_ad_approver_add',function(){
    check_admin_referer('bd_ad_approver_add');
    if(!current_user_can('manage_options')) wp_die('Denied',403);
    $r=bd_ad_approver_add(get_current_user_id(),(string)($_POST['login']??''));
    if(isset($r['error'])){ wp_safe_redirect(add_query_arg(['page'=>'bd-ads','bd_msg'=>'error','bd_reason'=>$r['error']],admin_url('admin.php'))); exit; }
    wp_safe_redirect(add_query_arg(['page'=>'bd-ads','bd_msg'=>'approver_added'],admin_url('admin.php'))); exit;
});
add_action('admin_post_bd_ad_approver_remove',function(){
    check_admin_referer('bd_ad_approver_remove');
    if(!current_user_can('manage_options')) wp_die('Denied',403);
    $r=bd_ad_approver_remove(get_current_user_id(),(int)($_POST['id']??0));
    if(isset($r['error'])){ wp_safe_redirect(add_query_arg(['page'=>'bd-ads','bd_msg'=>'error','bd_reason'=>$r['error']],admin_url('admin.php'))); exit; }
    wp_safe_redirect(add_query_arg(['page'=>'bd-ads','bd_msg'=>'approver_removed'],admin_url('admin.php'))); exit;
});

add_action('admin_post_bd_ad_placement_delete',function(){
    check_admin_referer('bd_ad_placement_delete');
    if(!current_user_can('manage_options')) wp_die('Denied',403);
    $r=bd_ad_placement_delete((int)($_POST['id']??0));
    if(isset($r['error'])){ wp_safe_redirect(add_query_arg(['page'=>'bd-ads','bd_msg'=>'error','bd_reason'=>$r['error']],admin_url('admin.php'))); exit; }
    wp_safe_redirect(add_query_arg(['page'=>'bd-ads','bd_msg'=>'saved'],admin_url('admin.php'))); exit;
});

add_action('admin_post_bd_ads_txt_save',function(){
    check_admin_referer('bd_ads_txt_save');
    if(!current_user_can('manage_options')) wp_die('Denied',403);
    update_option('bd_ads_txt_lines',sanitize_textarea_field((string)($_POST['lines']??'')),false);
    if(function_exists('bd_audit')) bd_audit(get_current_user_id(),'ads.txt','save','ok');
    wp_safe_redirect(add_query_arg(['page'=>'bd-ads','bd_msg'=>'saved'],admin_url('admin.php'))); exit;
});

/** Check column: stored checklist, last check time and a Verify button. */
function bd_ad_admin_check_cell(array $r,bool $canWrite): string {
    $result=bd_ad_check_result($r);
    $status=(string)($r['check_status']??'pending');
    $state=$status==='pass'?'ok':($status==='warn'?'warn':($status==='fail'?'bad':''));
    $out=bd_ui_badge($status,$state);
    if($result&&!empty($result['checks'])&&is_array($result['checks'])){
        $out.='<details><summary>'.count($result['checks']).' checks</summary><ul style="margin:4px 0 0;padding-left:16px;font-size:12px">';
        foreach($result['checks'] as $c){
            $ok=!empty($c['ok']); $lvl=(string)($c['level']??'');
            $out.='<li><strong>'.($ok?'ok':($lvl==='warn'?'warn':'fail')).'</strong> '.esc_html((string)($c['label']??'')).': '.esc_html((string)($c['detail']??'')).'</li>';
        }
        $out.='</ul></details>';
    } elseif($status==='pending'){
        $out.='<div class="description">Not checked yet</div>';
    }
    $at=(string)($r['checked_at']??'');
    if($at!=='') $out.='<div class="description">'.esc_html($at).'</div>';
    if($canWrite){
        $out.='<form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="bd_ad_placement_verify"><input type="hidden" name="id" value="'.esc_attr((string)$r['id']).'">';
        wp_nonce_field('bd_ad_placement_verify');
        $out.='<button class="button button-small">Verify</button></form>';
    }
    return $out;
}

function bd_admin_ads(): void {
    if(!current_user_can('edit_posts')) return;
    $canWrite=current_user_can('manage_options');
    $me=get_current_user_id();
    $canApprove=bd_ad_can_approve($me);
    $filterDesk=isset($_GET['bd_desk'])?sanitize_key(wp_unslash((string)$_GET['bd_desk'])):'';
    if($filterDesk!==''&&!bd_ad_desk_ok($filterDesk)) $filterDesk='';
    $filterLang=isset($_GET['bd_lang'])?sanitize_text_field(wp_unslash((string)$_GET['bd_lang'])):'';
    if(!bd_ad_language_ok($filterLang)) $filterLang='';
    $slots=bd_ad_slots();
    bd_ui_page_open();
    bd_ui_header('Ads','Slots, placements and ads.txt. The global edition and language selector is used for new placements by default.');
    $msg=isset($_GET['bd_msg'])?sanitize_key((string)$_GET['bd_msg']):'';
    $reason=isset($_GET['bd_reason'])?sanitize_key((string)$_GET['bd_reason']):'';
    if($msg==='saved') bd_ui_notice('Saved.','ok');
    if($msg==='error'){
        $why=['not_approver'=>'Only a listed human approver can approve or reject ads.','own_placement'=>'You cannot approve an ad that you created or proposed. A second approver must decide.','check_failed'=>'Automated checks failed. Fix the problems and verify again before approval.','already_approved'=>'This placement is already approved.','already_rejected'=>'This placement is already rejected.','rejected_cannot_approve'=>'A rejected placement cannot be approved. Create a new placement instead.','not_admin'=>'The user is not a site administrator.','no_user'=>'No user found with that login or email.','note_required'=>'A reason is required.','no_creative'=>'A creative order needs an uploaded file or the WebGL gradient card.','no_click_url'=>'A creative order needs a click link.','bad_click_url'=>'The click link must start with http or https.','creative_no_file'=>'No file was received.','creative_no_finfo'=>'The server cannot inspect the file type.','creative_empty_file'=>'The file is empty.','creative_bad_type'=>'The file type is not allowed. Use PNG, JPG, GIF, WebP, MP4 or WebM.','creative_too_big'=>'The file is too big. Images up to 2 MB, videos up to 8 MB.','creative_bad_image'=>'The image cannot be read.','creative_bad_dimensions'=>'The image pixel size does not match the slot size.','creative_copy_failed'=>'The file could not be saved.','not_found'=>'The order was not found.','bad_op'=>'Unknown action.','bad_email'=>'The email address is not valid.','no_advertiser'=>'The advertiser name is required.','bad_slot'=>'The slot is not known.','bad_size'=>'The size does not fit the slot.','no_desk'=>'The desk is not in the desk list.','bad_language'=>'The language code is not valid.','bad_window'=>'The end date is before the start date.','bad_link'=>'The link must start with http or https.','already_paid'=>'The order is already paid.','no_amount'=>'The order has no price. Set a slot price or enter an amount.','stripe_not_configured'=>'Stripe is not configured. Set the Stripe key and mode.','stripe_failed'=>'Stripe refused to create the payment link.','stripe_unreachable'=>'Stripe could not be reached.','no_session'=>'This order has no Stripe payment link yet.','not_paid'=>'Stripe says this order is not paid yet.','amount_mismatch'=>'The Stripe payment is less than the order price.','no_creative'=>'Upload a creative file or choose the WebGL gradient before placing.','no_link'=>'The order has no valid destination link.','already_placed'=>'This order already has a placement.','empty_message'=>'Write a message to the advertiser.','mail_failed'=>'The reply email could not be sent.','check_failed'=>'Automated checks failed.'];
        bd_ui_notice('Action refused: '.($why[$reason]??$reason),'bad');
        if($reason==='check_failed'&&isset($_GET['bd_check'])) bd_ui_notice('The stored check result shows failed checks. Open the Checks column for the list.','info');
    }
    if($msg==='verified'){
        $cs=sanitize_key((string)($_GET['bd_check']??''));
        bd_ui_notice($cs==='pass'?'Checks passed.':($cs==='warn'?'Checks passed with warnings. Open the Checks column for the details.':($cs==='fail'?'Checks failed. Open the Checks column for the list.':'Checked.')),$cs==='fail'?'bad':($cs==='warn'?'warn':'ok'));
    }
    if(in_array($msg,['approved','rejected'],true)) bd_ui_notice(ucfirst($msg).'.','ok');
    if($msg==='approver_added') bd_ui_notice('Approver added.','ok');
    if($msg==='approver_removed') bd_ui_notice('Approver removed.','ok');
    if($msg==='settings_saved') bd_ui_notice('Settings saved.','ok');
    if(str_starts_with($msg,'order_')){
        $labels=['order_created'=>'Order created.','order_checkout'=>'Payment link ready.','order_verified'=>'Payment checked with Stripe.','order_mark_paid'=>'Order marked paid.','order_place'=>'Pending placement created. It still needs a human approver.','order_reply'=>'Reply sent.','order_upload'=>'Creative file checked and saved.'];
        $oid=isset($_GET['bd_order'])?(int)$_GET['bd_order']:0;
        $line=$labels[$msg]??'Order updated.';
        if($oid>0&&function_exists('bd_ad_order_get')){ $oo=bd_ad_order_get($oid); if($oo&&(string)($oo['checkout_url']??'')!==''&&$msg==='order_checkout') $line.=' Payment link: '.(string)$oo['checkout_url']; if($oo&&$msg==='order_upload') $line.=' Creative: '.(string)($oo['creative_url']??'WebGL gradient'); }
        bd_ui_notice($line,'ok');
    }

    echo '<div class="bd-ui-form-section" id="bd-approvers"><h2>Human approvers</h2>';
    echo '<p class="description">Third-party ads need a human approval before they go live. Automated checks must pass first. An approver cannot approve an ad that they created or proposed. When no approver is listed, any site administrator can approve. Only site administrators can be approvers.</p>';
    $approverIds=bd_ad_approver_ids();
    if($approverIds===[]) echo '<p>'.bd_ui_badge('open to all administrators','warn').'</p>';
    else {
        bd_ui_table_open();
        echo '<thead><tr><th>Approver</th><th>Login</th><th>Action</th></tr></thead><tbody>';
        foreach($approverIds as $aid){
            $au=get_userdata($aid);
            if(!$au) continue;
            echo '<tr><td>'.esc_html((string)$au->display_name).'</td><td><code>'.esc_html((string)$au->user_login).'</code></td><td>';
            if($canWrite){ echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="bd_ad_approver_remove"><input type="hidden" name="id" value="'.esc_attr((string)$aid).'">'; wp_nonce_field('bd_ad_approver_remove'); echo '<button class="button">Remove</button></form>'; }
            echo '</td></tr>';
        }
        echo '</tbody>'; bd_ui_table_close();
    }
    if($canWrite){
        echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'" style="margin-top:8px"><input type="hidden" name="action" value="bd_ad_approver_add">';
        wp_nonce_field('bd_ad_approver_add');
        echo '<label for="bd-ad-approver-login">Add an approver</label> <input id="bd-ad-approver-login" type="text" name="login" placeholder="login or email"> <button class="button">Add approver</button></form>';
    }
    echo '</div>';

    echo '<h2>Slots</h2>';
    foreach(BD_AD_SLOT_NAMES as $name){
        $s=$slots[$name]??['size'=>(string)(bd_ad_slot_sizes($name)[0]??'728x90'),'network'=>'adsense','ad_unit'=>'','active'=>false,'edition'=>'','language'=>''];
        echo '<div class="bd-ui-form-section"><h3>'.esc_html(bd_ad_slot_label($name)).' <code>'.esc_html($name).'</code></h3>';
        echo '<p class="description">'.esc_html((string)(bd_ad_slot_registry()[$name]['position']??'')).'. Sizes: '.esc_html(implode(', ',bd_ad_slot_sizes($name))).'.</p>';
        echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="bd_ad_save"><input type="hidden" name="name" value="'.esc_attr($name).'">';
        wp_nonce_field('bd_ad_save');
        echo '<table class="form-table"><tr><th>Size</th><td><select name="size">';
        foreach(bd_ad_slot_sizes($name) as $z) echo '<option value="'.esc_attr($z).'"'.selected($s['size']??'',$z,false).'>'.esc_attr($z).'</option>';
        echo '</select></td></tr><tr><th>Network</th><td><select name="network">';
        foreach(BD_AD_NETWORKS as $n) echo '<option value="'.esc_attr($n).'"'.selected($s['network']??'',$n,false).'>'.esc_attr($n).'</option>';
        echo '</select></td></tr><tr><th>Ad unit</th><td><input type="text" name="ad_unit" value="'.esc_attr((string)($s['ad_unit']??'')).'" placeholder="ca-pub-XXXX or house link"></td></tr>';
        echo '<tr><th>Desk</th><td><input type="text" name="edition" value="'.esc_attr((string)($s['edition']??'')).'" placeholder="(any)"></td></tr>';
        echo '<tr><th>Language</th><td><input type="text" name="language" value="'.esc_attr((string)($s['language']??'')).'" placeholder="(any)"></td></tr>';
        echo '<tr><th>Active</th><td><label><input type="checkbox" name="active" value="1"'.checked(!empty($s['active']),true,false).'> Show this slot</label></td></tr></table>';
        echo '<div class="bd-ui-row-actions"><button class="button button-primary">Save slot</button><label><input type="checkbox" name="remove" value="1"> Remove</label></div></form></div>';
    }
    echo '<p class="description">A slot renders only when it is active and has a network and unit. Inactive or empty slots render nothing. Sizes come from the slot registry. Output is escaped.</p>';

    echo '<div class="bd-ui-form-section" id="bd-approvers-panel"><h2>Approvers and checks</h2><p class="description">Pick a desk and a language to see only their placements. Third-party ads need a human approver. Checks must pass first. An approver cannot approve an ad they created or proposed.</p>';
    bd_ad_admin_filter_form($filterDesk,$filterLang);
    echo '<p class="description"><a href="#bd-approvers">Manage human approvers</a></p></div>';
    echo '<h2>Placements</h2>';
    echo '<p class="description">One row per ad in a slot. Highest weight shows first. A start or end date hides the row outside its window. A house ad renders a link with <code>rel="sponsored"</code>. Automated checks run on every save. Failed checks block approval. Every approval and rejection is written to the audit log and the decision list.</p>'; if(!$canApprove&&$canWrite) echo '<p class="description">You are not on the approver list. You can verify ads but you cannot approve or reject them.</p>';
    $rows=bd_ad_placements_all(100,$filterDesk,$filterLang);
    if($rows===[]) echo bd_ui_empty('No placements yet. Add the first placement below.');
    else {
        bd_ui_table_open();
        echo '<thead><tr><th>Slot</th><th>Desk</th><th>Language</th><th>Size</th><th>Network</th><th>Campaign / unit</th><th>Weight</th><th>Window</th><th>Checks</th><th>State</th><th>Action</th></tr></thead><tbody>';
        foreach($rows as $r){
            $start=(string)($r['start_at']??''); $end=(string)($r['end_at']??'');
            $window=($start!==''?esc_html($start):'—').' &rarr; '.($end!==''?esc_html($end):'no end');
            $approval=(string)($r['approval']??'pending');
            $creator=(int)($r['created_by']??0);
            $creatorName='—'; if($creator>0){ $cu=get_userdata($creator); $creatorName=$cu?(string)$cu->display_name:('user '.$creator); }
            $reviewNote=trim((string)($r['review_note']??''));
            $isOwn=$creator>0&&$creator===$me;
            echo '<tr><td>'.esc_html((string)$r['slot']).'</td><td>'.esc_html((string)$r['edition']).'</td><td>'.esc_html((string)$r['language']).'</td><td>'.esc_html((string)$r['size']).'</td><td>'.esc_html((string)$r['network']).(!empty($r['house'])?' (house)':'').'</td><td>'.esc_html((string)$r['campaign']).'<br><code>'.esc_html((string)$r['unit']).'</code></td><td>'.esc_html((string)$r['weight']).'</td><td>'.$window.'</td><td>'.bd_ad_admin_check_cell($r,$canWrite).'</td><td>'.bd_ui_badge(!empty($r['active'])?'active':'off').' '.bd_ui_badge($approval).'<div class="description">Created by '.esc_html($creatorName).'</div>'.($reviewNote!==''?'<div class="description">Note: '.esc_html($reviewNote).'</div>':'').'</td><td><div class="bd-ui-row-actions">';
            if($approval==='pending'){
                if($canApprove&&!$isOwn){ echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="bd_ad_placement_approve"><input type="hidden" name="id" value="'.esc_attr((string)$r['id']).'"><input type="text" name="note" placeholder="Approval note (optional)" aria-label="Approval note">'; wp_nonce_field('bd_ad_placement_approve'); echo '<button class="button button-primary">Approve</button></form>'; }
                elseif($canApprove&&$isOwn){ echo '<span class="description">Own placement: a second approver must decide. </span>'; }
                elseif($canWrite){ echo '<span class="description">Approver only. </span>'; }
                if($canApprove){ echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="bd_ad_placement_reject"><input type="hidden" name="id" value="'.esc_attr((string)$r['id']).'"><input type="text" name="note" placeholder="Reject reason" aria-label="Reject reason">'; wp_nonce_field('bd_ad_placement_reject'); echo '<button class="button">Reject</button></form>'; }
            } elseif($approval==='approved'&&$canApprove&&empty($r['house'])){
                echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="bd_ad_placement_reject"><input type="hidden" name="id" value="'.esc_attr((string)$r['id']).'"><input type="text" name="note" placeholder="Reject reason" aria-label="Reject reason">'; wp_nonce_field('bd_ad_placement_reject'); echo '<button class="button">Take down</button></form>';
            }
            echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="bd_ad_placement_delete"><input type="hidden" name="id" value="'.esc_attr((string)$r['id']).'">';
            wp_nonce_field('bd_ad_placement_delete');
            echo '<button class="button button-link-delete"'.($canWrite?'':' disabled').'>Remove</button></form></div></td></tr>';
        }
        echo '</tbody>';
        bd_ui_table_close();
    }
    if($canWrite){
        echo '<div class="bd-ui-form-section"><h3>Add a placement</h3>';
        echo '<form method="post" enctype="multipart/form-data" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="bd_ad_placement_save">';
        wp_nonce_field('bd_ad_placement_save');
        echo '<table class="form-table">';
        echo '<tr><th><label for="bd-p-slot">Slot</label></th><td><select id="bd-p-slot" name="slot">';
        foreach(bd_ad_slot_registry() as $key=>$info) echo '<option value="'.esc_attr($key).'">'.esc_html((string)$info['label']).' ('.esc_html(implode(', ',(array)$info['sizes'])).')</option>';
        echo '</select></td></tr>';
        echo '<tr><th><label for="bd-p-size">Size</label></th><td><input id="bd-p-size" type="text" name="size" placeholder="728x90 (empty = first size of the slot)"></td></tr>';
        echo '<tr><th><label for="bd-p-desk">Desk</label></th><td><select id="bd-p-desk" name="edition"><option value="">(any desk)</option>';
        $prefEd=bd_ui_pref_edition(); if($prefEd==='global') $prefEd='';
        foreach(bd_ad_desks() as $dcode=>$dlabel) echo '<option value="'.esc_attr($dcode).'"'.selected($prefEd,$dcode,false).'>'.esc_html($dlabel).' ('.esc_html($dcode).')</option>';
        echo '</select></td></tr>';
        echo '<tr><th><label for="bd-p-lang">Language</label></th><td><select id="bd-p-lang" name="language"><option value="">(any language)</option>';
        $prefLang=bd_ui_pref_language();
        foreach(bd_ad_languages('all') as $lcode=>$llabel) echo '<option value="'.esc_attr($lcode).'"'.selected($prefLang,$lcode,false).'>'.esc_html($llabel).'</option>';
        echo '</select></td></tr>';
        echo '<tr><th><label for="bd-p-campaign">Campaign</label></th><td><input id="bd-p-campaign" type="text" name="campaign" placeholder="Spring sale"></td></tr>';
        echo '<tr><th><label for="bd-p-network">Type</label></th><td><select id="bd-p-network" name="network"><option value="adsense">adsense (Google unit)</option><option value="house">house (first-party link)</option><option value="creative">creative (uploaded file or gradient card)</option></select></td></tr>';
        echo '<tr><th><label for="bd-p-unit">Ad unit or house URL</label></th><td><input id="bd-p-unit" type="text" name="unit" placeholder="ca-pub-XXXX or https://example.com/offer"></td></tr>';
        echo '<tr><th><label for="bd-p-click">Click link</label></th><td><input id="bd-p-click" type="url" name="click_url" placeholder="https://example.com/offer"><br><span class="description">Used by creative ads and the float window. Clicks go through the first-party route so they are counted.</span></td></tr>';
        echo '<tr><th><label for="bd-p-kind">Creative kind</label></th><td><select id="bd-p-kind" name="creative_kind"><option value="">Auto from file</option><option value="webgl">WebGL gradient card (no file)</option></select><br><input type="file" name="creative" accept="image/png,image/jpeg,image/gif,image/webp,video/mp4,video/webm"><br><span class="description">PNG, JPG, GIF, WebP up to 2 MB with the exact slot pixel size; MP4 or WebM up to 8 MB. Third-party ads stay pending.</span></td></tr>';
        echo '<tr><th>Float window</th><td><label><input type="checkbox" name="float_enabled" value="1"> Show this placement in the floating starter window</label> <label>Watch seconds <input type="number" name="float_seconds" min="3" max="60" value="'.esc_attr((string)(bd_ad_settings()['float_seconds']??10)).'" size="4"></label></td></tr>';
        echo '<tr><th>House ad</th><td><label><input type="checkbox" name="house" value="1"> Mark as a house ad (adds rel="sponsored")</label></td></tr>';
        echo '<tr><th><label for="bd-p-weight">Weight</label></th><td><input id="bd-p-weight" type="number" name="weight" value="0" min="-1000" max="1000"></td></tr>';
        echo '<tr><th><label for="bd-p-start">Start</label></th><td><input id="bd-p-start" type="datetime-local" name="start_at"></td></tr>';
        echo '<tr><th><label for="bd-p-end">End</label></th><td><input id="bd-p-end" type="datetime-local" name="end_at"></td></tr>';
        echo '<tr><th>Active</th><td><label><input type="checkbox" name="active" value="1"> Show this placement</label></td></tr>';
        echo '</table><p><button class="button button-primary">Add placement</button></p></form></div>';
    } else {
        echo '<p class="description">Placement editing needs the site administrator right.</p>';
    }

    echo '<div class="bd-ui-form-section"><h2>ads.txt</h2>';
    $body=bd_ads_txt_body();
    echo '<p class="description">Served at <code>'.esc_url(home_url('/ads.txt')).'</code> as text/plain. One record per line. Empty means the route answers 404. Never put a secret here: the file is public.</p>';
    echo '<p>State: '.(function_exists('bd_ads_txt_body')?($body===''?bd_ui_badge('404','warn').' (no lines)':bd_ui_badge('200').' '.esc_html((string)count(explode("\n",trim($body)))).' line(s)'):'unknown').'</p>';
    echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="bd_ads_txt_save">';
    wp_nonce_field('bd_ads_txt_save');
    echo '<p><label for="bd-ads-txt-lines">Lines</label><br><textarea id="bd-ads-txt-lines" name="lines" rows="8" cols="70" class="large-text code"'.($canWrite?'':' readonly').'>'.esc_textarea((string)get_option('bd_ads_txt_lines','')).'</textarea></p>';
    if($canWrite) echo '<p><button class="button button-primary">Save ads.txt</button></p>';
    echo '</form></div>';
    if(function_exists('bd_ad_admin_more_sections')) bd_ad_admin_more_sections($canWrite,$canApprove);
    bd_ui_page_close();
}

/** Render an ad for a placement slot (BD-503). Alias of bd_ad_slot_html. */
function bd_render_ad(string $slot, array $ctx=[]): string { return bd_ad_slot_html($slot, $ctx); }
