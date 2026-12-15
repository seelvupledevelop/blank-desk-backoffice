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
const BD_AD_NETWORKS=['adsense','house'];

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
    $r=bd_ad_placement_save(get_current_user_id(),[
        'id'=>(int)($_POST['id']??0),'slot'=>(string)($_POST['slot']??''),'size'=>(string)($_POST['size']??''),
        'edition'=>(string)($_POST['edition']??''),'language'=>(string)($_POST['language']??''),
        'campaign'=>(string)($_POST['campaign']??''),'network'=>(string)($_POST['network']??''),
        'unit'=>(string)($_POST['unit']??''),'house'=>isset($_POST['house']),'active'=>isset($_POST['active']),
        'weight'=>(int)($_POST['weight']??0),'start_at'=>(string)($_POST['start_at']??''),'end_at'=>(string)($_POST['end_at']??''),
    ]);
    if(isset($r['error'])){ wp_safe_redirect(add_query_arg(['page'=>'bd-ads','bd_msg'=>'error','bd_reason'=>$r['error']],admin_url('admin.php'))); exit; }
    wp_safe_redirect(add_query_arg(['page'=>'bd-ads','bd_msg'=>'saved'],admin_url('admin.php'))); exit;
});

add_action('admin_post_bd_ad_placement_approve',function(){
    check_admin_referer('bd_ad_placement_approve');
    if(!current_user_can('manage_options')) wp_die('Denied',403);
    $r=bd_ad_placement_approve((int)($_POST['id']??0),get_current_user_id());
    if(isset($r['error'])){ wp_safe_redirect(add_query_arg(['page'=>'bd-ads','bd_msg'=>'error','bd_reason'=>$r['error']],admin_url('admin.php'))); exit; }
    wp_safe_redirect(add_query_arg(['page'=>'bd-ads','bd_msg'=>'approved'],admin_url('admin.php'))); exit;
});
add_action('admin_post_bd_ad_placement_reject',function(){
    check_admin_referer('bd_ad_placement_reject');
    if(!current_user_can('manage_options')) wp_die('Denied',403);
    $r=bd_ad_placement_reject((int)($_POST['id']??0),get_current_user_id());
    if(isset($r['error'])){ wp_safe_redirect(add_query_arg(['page'=>'bd-ads','bd_msg'=>'error','bd_reason'=>$r['error']],admin_url('admin.php'))); exit; }
    wp_safe_redirect(add_query_arg(['page'=>'bd-ads','bd_msg'=>'rejected'],admin_url('admin.php'))); exit;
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

function bd_admin_ads(): void {
    if(!current_user_can('edit_posts')) return;
    $canWrite=current_user_can('manage_options');
    $slots=bd_ad_slots();
    bd_ui_page_open();
    bd_ui_header('Ads','Slots, placements and ads.txt. The global edition and language selector is used for new placements by default.');
    $msg=isset($_GET['bd_msg'])?sanitize_key((string)$_GET['bd_msg']):'';
    if($msg==='saved') bd_ui_notice('Saved.','ok');
    if($msg==='error') bd_ui_notice('Action refused: '.sanitize_key((string)($_GET['bd_reason']??'')),'bad');
    if(in_array($msg,['approved','rejected'],true)) bd_ui_notice(ucfirst($msg).'.','ok');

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

    echo '<h2>Placements</h2>';
    echo '<p class="description">One row per ad in a slot. Highest weight shows first. A start or end date hides the row outside its window. A house ad renders a link with <code>rel="sponsored"</code>.</p>';
    $rows=bd_ad_placements_all();
    if($rows===[]) echo bd_ui_empty('No placements yet. Add the first placement below.');
    else {
        bd_ui_table_open();
        echo '<thead><tr><th>Slot</th><th>Desk</th><th>Language</th><th>Size</th><th>Network</th><th>Campaign / unit</th><th>Weight</th><th>Window</th><th>State</th><th>Action</th></tr></thead><tbody>';
        foreach($rows as $r){
            $start=(string)($r['start_at']??''); $end=(string)($r['end_at']??'');
            $window=($start!==''?esc_html($start):'—').' &rarr; '.($end!==''?esc_html($end):'no end');
            $approval=(string)($r['approval']??'pending');
            echo '<tr><td>'.esc_html((string)$r['slot']).'</td><td>'.esc_html((string)$r['edition']).'</td><td>'.esc_html((string)$r['language']).'</td><td>'.esc_html((string)$r['size']).'</td><td>'.esc_html((string)$r['network']).(!empty($r['house'])?' (house)':'').'</td><td>'.esc_html((string)$r['campaign']).'<br><code>'.esc_html((string)$r['unit']).'</code></td><td>'.esc_html((string)$r['weight']).'</td><td>'.$window.'</td><td>'.bd_ui_badge(!empty($r['active'])?'active':'off').' '.bd_ui_badge($approval).'</td><td><div class="bd-ui-row-actions">';
            if($approval!=='approved'&&$canWrite){ echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="bd_ad_placement_approve"><input type="hidden" name="id" value="'.esc_attr((string)$r['id']).'">'; wp_nonce_field('bd_ad_placement_approve'); echo '<button class="button button-primary">Approve</button></form>'; }
            if($approval!=='rejected'&&$canWrite){ echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="bd_ad_placement_reject"><input type="hidden" name="id" value="'.esc_attr((string)$r['id']).'">'; wp_nonce_field('bd_ad_placement_reject'); echo '<button class="button">Reject</button></form>'; }
            echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="bd_ad_placement_delete"><input type="hidden" name="id" value="'.esc_attr((string)$r['id']).'">';
            wp_nonce_field('bd_ad_placement_delete');
            echo '<button class="button button-link-delete"'.($canWrite?'':' disabled').'>Remove</button></form></div></td></tr>';
        }
        echo '</tbody>';
        bd_ui_table_close();
    }
    if($canWrite){
        echo '<div class="bd-ui-form-section"><h3>Add a placement</h3>';
        echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="bd_ad_placement_save">';
        wp_nonce_field('bd_ad_placement_save');
        echo '<table class="form-table">';
        echo '<tr><th><label for="bd-p-slot">Slot</label></th><td><select id="bd-p-slot" name="slot">';
        foreach(bd_ad_slot_registry() as $key=>$info) echo '<option value="'.esc_attr($key).'">'.esc_html((string)$info['label']).' ('.esc_html(implode(', ',(array)$info['sizes'])).')</option>';
        echo '</select></td></tr>';
        echo '<tr><th><label for="bd-p-size">Size</label></th><td><input id="bd-p-size" type="text" name="size" placeholder="728x90 (empty = first size of the slot)"></td></tr>';
        echo '<tr><th><label for="bd-p-desk">Desk</label></th><td><input id="bd-p-desk" type="text" name="edition" value="'.esc_attr(bd_ui_pref_edition()).'" placeholder="(any desk)"></td></tr>';
        echo '<tr><th><label for="bd-p-lang">Language</label></th><td><input id="bd-p-lang" type="text" name="language" value="'.esc_attr(bd_ui_pref_language()).'" placeholder="(any language)"></td></tr>';
        echo '<tr><th><label for="bd-p-campaign">Campaign</label></th><td><input id="bd-p-campaign" type="text" name="campaign" placeholder="Spring sale"></td></tr>';
        echo '<tr><th><label for="bd-p-network">Network</label></th><td><select id="bd-p-network" name="network"><option value="adsense">adsense</option><option value="house">house</option></select></td></tr>';
        echo '<tr><th><label for="bd-p-unit">Ad unit or house URL</label></th><td><input id="bd-p-unit" type="text" name="unit" placeholder="ca-pub-XXXX or https://example.com/offer"></td></tr>';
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
    bd_ui_page_close();
}

/** Render an ad for a placement slot (BD-503). Alias of bd_ad_slot_html. */
function bd_render_ad(string $slot, array $ctx=[]): string { return bd_ad_slot_html($slot, $ctx); }
