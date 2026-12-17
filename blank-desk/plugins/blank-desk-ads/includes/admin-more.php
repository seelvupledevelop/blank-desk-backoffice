<?php
/**
 * Blank Desk Ads admin: desk/language filter, orders, billing, statistics and
 * settings sections. Orders and creative uploads are reviewed here.
 */
declare(strict_types=1);
defined('ABSPATH')||exit;

/** Desk and language dropdown filter for the bd-ads screen. */
function bd_ad_admin_filter_form(string $desk='',string $lang=''): void {
    $desks=bd_ad_desks();
    echo '<form method="get" action="'.esc_url(admin_url('admin.php')).'" class="bd-ad-filter">';
    echo '<input type="hidden" name="page" value="bd-ads">';
    echo '<label for="bd-ad-filter-desk">Desk</label> <select id="bd-ad-filter-desk" name="bd_desk"><option value="">All desks</option>';
    foreach($desks as $code=>$label) echo '<option value="'.esc_attr($code).'"'.selected($desk,$code,false).'>'.esc_html($label).' (' .esc_html($code).')</option>';
    echo '</select> ';
    $langs=bd_ad_languages($desk!==''?$desk:'all');
    echo '<label for="bd-ad-filter-lang">Language</label> <select id="bd-ad-filter-lang" name="bd_lang"><option value="">All languages</option>';
    foreach($langs as $code=>$label) echo '<option value="'.esc_attr($code).'"'.selected($lang,$code,false).'>'.esc_html($label).'</option>';
    echo '</select> <button class="button">Filter</button> ';
    if($desk!==''||$lang!=='') echo '<a class="button" href="'.esc_url(admin_url('admin.php?page=bd-ads')).'">Clear</a>';
    echo '</form>';
}

/** Collect one order form post into an order input array. */
function bd_ad_order_input_from_post(array $post): array {
    return [
        'advertiser'=>(string)($post['advertiser']??''),'email'=>(string)($post['email']??''),'company'=>(string)($post['company']??''),
        'legal_name'=>(string)($post['legal_name']??''),'country'=>(string)($post['country']??''),'tax_id'=>(string)($post['tax_id']??''),
        'edition'=>(string)($post['edition']??''),'language'=>(string)($post['language']??''),'slot'=>(string)($post['slot']??''),
        'size'=>(string)($post['size']??''),'start_at'=>(string)($post['start_at']??''),'end_at'=>(string)($post['end_at']??''),
        'link'=>(string)($post['link']??''),'message'=>(string)($post['message']??''),
        'amount'=>isset($post['amount'])&&$post['amount']!==''?(int)$post['amount']:null,
    ];
}
function bd_ad_order_input_valid(array $in): array {
    if(array_key_exists('amount',$in)&&$in['amount']===null) unset($in['amount']);
    return $in;
}

// --- Public request form (business page) ---
function bd_ad_handle_order_submit(): void {
    if(!isset($_POST['_wpnonce'])||!wp_verify_nonce(sanitize_text_field(wp_unslash((string)$_POST['_wpnonce'])),'bd_ad_order_submit')) wp_die('Bad request',400);
    $back=bd_ad_business_url();
    if(trim((string)($_POST['website']??''))!==''){ wp_safe_redirect($back.'#advertise'); exit; }
    $ip=isset($_SERVER['REMOTE_ADDR'])?(string)$_SERVER['REMOTE_ADDR']:'';
    $key='bd_ad_form_'.md5($ip);
    $count=(int)get_transient($key);
    if($count>=8){ wp_safe_redirect(add_query_arg('bd_order_error','rate_limit',$back).'#advertise'); exit; }
    set_transient($key,$count+1,10*60);
    if(empty($_POST['terms'])){ wp_safe_redirect(add_query_arg('bd_order_error','no_terms',$back).'#advertise'); exit; }
    $in=bd_ad_order_input_valid(bd_ad_order_input_from_post(wp_unslash($_POST)));
    $r=bd_ad_order_create($in,0);
    if(isset($r['error'])){ wp_safe_redirect(add_query_arg('bd_order_error',(string)$r['error'],$back).'#advertise'); exit; }
    $settings=bd_ad_settings();
    $mailTo=(string)($settings['contact_email']??get_option('admin_email'));
    if(is_email($mailTo)){
        bd_ad_send_mail($mailTo,'New ad order: '.(string)($in['advertiser']??''),
            "A new ad order arrived.\n\nOrder: ".$r['token']."\nAdvertiser: ".($in['advertiser']??'')."\nEmail: ".($in['email']??'')."\nSlot: ".($in['slot']??'').' '.($in['size']??'')."\nDesk: ".($in['edition']??'').' / '.($in['language']??'')."\nReview it in ".admin_url('admin.php?page=bd-ads#bd-orders'));
    }
    if((int)$r['amount']>0&&bd_ad_stripe_ready()){
        $co=bd_ad_order_create_checkout((int)$r['id'],0);
        if(!empty($co['url'])){ wp_redirect(esc_url_raw((string)$co['url'])); exit; }
    }
    wp_safe_redirect(add_query_arg('bd_order',(string)$r['token'],$back).'#advertise'); exit;
}
add_action('admin_post_bd_ad_order_submit','bd_ad_handle_order_submit');
add_action('admin_post_nopriv_bd_ad_order_submit','bd_ad_handle_order_submit');

// --- Public payment notice form: T/T reference or Stripe session note + proof ---
function bd_ad_handle_payment_notice(): void {
    if(!isset($_POST['_wpnonce'])||!wp_verify_nonce(sanitize_text_field(wp_unslash((string)$_POST['_wpnonce'])),'bd_ad_order_payment_notice')) wp_die('Bad request',400);
    $token=sanitize_text_field(wp_unslash((string)($_POST['token']??'')));
    $back=bd_ad_business_url();
    if(trim((string)($_POST['website']??''))!==''){ wp_safe_redirect($back); exit; }
    $method=sanitize_key(wp_unslash((string)($_POST['payment_method']??'bank')));
    $ref=sanitize_text_field(wp_unslash((string)($_POST['payment_reference']??'')));
    $file=$_FILES['payment_proof']??null;
    $r=bd_ad_order_payment_notice($token,$method,$ref,is_array($file)?$file:null);
    if(isset($r['error'])){ wp_safe_redirect(add_query_arg(['bd_order'=>$token,'bd_order_error'=>(string)$r['error']],$back).'#advertise'); exit; }
    wp_safe_redirect(add_query_arg(['bd_order'=>$token,'bd_notice'=>'1'],$back).'#advertise'); exit;
}
add_action('admin_post_bd_ad_order_payment_notice','bd_ad_handle_payment_notice');
add_action('admin_post_nopriv_bd_ad_order_payment_notice','bd_ad_handle_payment_notice');

// --- Admin order actions ---
add_action('admin_post_bd_ad_order_action',function(){
    check_admin_referer('bd_ad_order_action');
    if(!current_user_can('manage_options')) wp_die('Denied',403);
    $uid=get_current_user_id(); $id=(int)($_POST['id']??0); $op=sanitize_key((string)($_POST['op']??''));
    $r=['error'=>'bad_op'];
    if($op==='checkout') $r=bd_ad_order_create_checkout($id,$uid);
    elseif($op==='verify_payment') $r=bd_ad_order_verify_payment($id,$uid);
    elseif($op==='mark_paid') $r=bd_ad_order_mark_paid($id,$uid,(string)($_POST['note']??''),'manual',(string)($_POST['reference']??''));
    elseif($op==='billing') $r=bd_ad_order_billing($id,$uid);
    elseif($op==='schedule'){
        $r=bd_ad_schedule_check(!empty($_POST['apply']),$uid);
        wp_safe_redirect(add_query_arg(['page'=>'bd-ads','bd_msg'=>'schedule_checked'],admin_url('admin.php')).'#bd-orders'); exit;
    }
    elseif($op==='place') $r=bd_ad_order_place($id,$uid);
    elseif($op==='reply') $r=bd_ad_order_reply($id,$uid,(string)($_POST['subject']??''),(string)($_POST['message']??''));
    elseif($op==='upload'){
        $file=$_FILES['creative']??null;
        $r=is_array($file)?bd_ad_attach_creative_to_order($id,$file,$uid):['error'=>'no_file'];
        if(!isset($r['error'])){
            global $wpdb; $o=bd_ad_order_get($id);
            if($o&&($o['payment_state']??'')==='paid'&&in_array((string)$o['status'],['paid','needs_info'],true)){
                $wpdb->update("{$wpdb->prefix}bd_ad_orders",['status'=>'ready','updated_at'=>current_time('mysql')],['id'=>$id]);
            }
        }
    }
    if(isset($r['error'])){
        wp_safe_redirect(add_query_arg(['page'=>'bd-ads','bd_msg'=>'error','bd_reason'=>(string)$r['error'],'bd_order'=>$id],admin_url('admin.php')).'#bd-orders'); exit;
    }
    wp_safe_redirect(add_query_arg(['page'=>'bd-ads','bd_msg'=>'order_'.($op==='verify_payment'?'verified':$op),'bd_order'=>$id],admin_url('admin.php')).'#bd-orders'); exit;
});

add_action('admin_post_bd_ad_order_create',function(){
    check_admin_referer('bd_ad_order_create');
    if(!current_user_can('manage_options')) wp_die('Denied',403);
    $in=bd_ad_order_input_valid(bd_ad_order_input_from_post(wp_unslash($_POST)));
    $r=bd_ad_order_create($in,get_current_user_id());
    if(isset($r['error'])){ wp_safe_redirect(add_query_arg(['page'=>'bd-ads','bd_msg'=>'error','bd_reason'=>(string)$r['error']],admin_url('admin.php')).'#bd-orders'); exit; }
    wp_safe_redirect(add_query_arg(['page'=>'bd-ads','bd_msg'=>'order_created','bd_order'=>(int)$r['id']],admin_url('admin.php')).'#bd-orders'); exit;
});

add_action('admin_post_bd_ad_settings_save',function(){
    check_admin_referer('bd_ad_settings_save');
    if(!current_user_can('manage_options')) wp_die('Denied',403);
    $r=bd_ad_settings_save(get_current_user_id(),wp_unslash($_POST));
    if(isset($r['error'])){ wp_safe_redirect(add_query_arg(['page'=>'bd-ads','bd_msg'=>'error','bd_reason'=>(string)$r['error']],admin_url('admin.php')).'#bd-settings'); exit; }
    wp_safe_redirect(add_query_arg(['page'=>'bd-ads','bd_msg'=>'settings_saved'],admin_url('admin.php')).'#bd-settings'); exit;
});

add_action('admin_post_bd_ad_stats_export',function(){
    check_admin_referer('bd_ad_stats_export');
    if(!current_user_can('manage_options')) wp_die('Denied',403);
    $args=['days'=>(int)($_POST['days']??30),'edition'=>(string)($_POST['edition']??''),'language'=>(string)($_POST['language']??''),'slot'=>(string)($_POST['slot']??'')];
    $csv=bd_ad_stats_csv(bd_ad_stats_query($args));
    nocache_headers();
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="ad-stats-'.current_time('Ymd').'.csv"');
    echo $csv; exit;
});

/** Orders, statistics and settings sections on bd-ads. */
function bd_ad_admin_more_sections(bool $canWrite,bool $canApprove): void {
    global $wpdb;
    $settings=bd_ad_settings();
    $desks=bd_ad_desks();
    $langs=bd_ad_languages('all');
    $reg=bd_ad_slot_registry();
    $orderId=isset($_GET['bd_order'])?(int)$_GET['bd_order']:0;

    echo '<h2 id="bd-orders">Orders, billing and payments</h2>';
    echo '<p class="description">Each order is separate from the placement. Payment is verified with Stripe or recorded by an administrator. A paid order with a checked creative can become a pending placement. A human approver still approves it.</p>';
    echo '<p>Stripe: '.(bd_ad_stripe_ready()?'<span class="bd-ui-badge bd-ui-badge-ok">ready</span>':'<span class="bd-ui-badge bd-ui-badge-warn">not configured</span>').' <span class="description">Set BD_STRIPE_SECRET_KEY and BD_STRIPE_MODE, or the Readers Stripe settings, to create payment links and verify payments.</span></p>';
    $orders=bd_ad_orders_all(100);
    if($orders===[]) echo bd_ui_empty('No orders yet. The public form and Hermes ad-order-create make orders here.');
    else {
        bd_ui_table_open();
        echo '<thead><tr><th>Order</th><th>Advertiser</th><th>Placement</th><th>Window</th><th>Price</th><th>Payment</th><th>Status</th><th>Creative</th><th>Action</th></tr></thead><tbody>';
        foreach($orders as $o){
            $oid=(int)$o['id']; $paid=($o['payment_state']??'unpaid')==='paid';
            $missing=bd_ad_order_missing($o);
            $window=(string)($o['start_at']??'')!==''?esc_html((string)$o['start_at']):'—';
            $window.=' &rarr; '.((string)($o['end_at']??'')!==''?esc_html((string)$o['end_at']):'—');
            $price=esc_html(number_format_i18n(((int)$o['amount'])/100,2).' '.strtoupper((string)$o['currency']));
            echo '<tr id="bd-order-'.$oid.'"><td><b>#'.$oid.'</b><br><code>'.esc_html((string)$o['token']).'</code></td>';
            $legal=trim((string)($o['legal_name']??''));
            echo '<td>'.esc_html((string)$o['advertiser']).'<br><a href="mailto:'.esc_attr((string)$o['email']).'">'.esc_html((string)$o['email']).'</a>'.((string)$o['company']!==''?'<br><small>'.esc_html((string)$o['company']).'</small>':'').($legal!==''?'<br><small>Legal: '.esc_html($legal).'</small>':'').((string)($o['country']??'')!==''?'<br><small>'.esc_html((string)$o['country']).((string)($o['tax_id']??'')!==''?' · Tax ID '.esc_html((string)$o['tax_id']):'').'</small>':'').'</td>';
            echo '<td>'.esc_html((string)$o['slot']).' '.esc_html((string)$o['size']).'<br><small>'.esc_html((string)$o['edition']!==''?(string)$o['edition']:'any desk').' / '.esc_html((string)$o['language']!==''?(string)$o['language']:'any language').'</small>'.((int)$o['placement_id']>0?'<br><small>Placement #'.(int)$o['placement_id'].'</small>':'').'</td>';
            echo '<td>'.$window.'</td><td>'.$price.'</td>';
            $pm=(string)($o['payment_method']??''); $pref=(string)($o['payment_reference']??'');
            echo '<td>'.bd_ui_badge($paid?'paid':'unpaid',$paid?'ok':'warn').($paid&&(string)($o['paid_at']??'')!==''?'<br><small>'.esc_html((string)$o['paid_at']).'</small>':'').($pm!==''?'<br><small>'.esc_html($pm).($pref!==''?' · '.esc_html($pref):'').'</small>':'').((string)($o['checkout_url']??'')!==''?'<br><a href="'.esc_url((string)$o['checkout_url']).'" target="_blank" rel="noopener">Payment link</a>':'').((string)($o['payment_proof_url']??'')!==''?'<br><a href="'.esc_url((string)$o['payment_proof_url']).'" target="_blank" rel="noopener">Payment proof</a>':'').((string)($o['invoice_no']??'')!==''?'<br><small>Invoice '.esc_html((string)$o['invoice_no']).' · tax '.esc_html(number_format_i18n(((int)($o['tax_amount']??0))/100,2)).'</small>':'').'</td>';
            echo '<td>'.bd_ui_badge((string)$o['status']).($missing!==[]?'<br><small>Missing: '.esc_html(implode(', ',$missing)).'</small>':'').'</td>';
            $kind=(string)($o['creative_kind']??''); $curl=(string)($o['creative_url']??'');
            if($curl!=='') echo '<td><a href="'.esc_url($curl).'" target="_blank" rel="noopener">'.esc_html($kind!==''?$kind:'file').'</a><br><small>'.esc_html((int)$o['creative_width'].'x'.(int)$o['creative_height'].' · '.size_format((int)$o['creative_bytes'])).'</small></td>';
            elseif($kind==='webgl') echo '<td>WebGL gradient</td>';
            else echo '<td><small>No file yet</small></td>';
            echo '<td><div class="bd-ui-row-actions">';
            if($canWrite){
                echo '<details><summary>Manage</summary>';
                if(!$paid&&(int)$o['amount']>0&&bd_ad_stripe_ready()){
                    echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="bd_ad_order_action"><input type="hidden" name="op" value="checkout"><input type="hidden" name="id" value="'.$oid.'">'; wp_nonce_field('bd_ad_order_action'); echo '<button class="button button-small">Create Stripe link</button></form>';
                }
                if(!$paid&&(string)($o['stripe_session_id']??'')!==''){
                    echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="bd_ad_order_action"><input type="hidden" name="op" value="verify_payment"><input type="hidden" name="id" value="'.$oid.'">'; wp_nonce_field('bd_ad_order_action'); echo '<button class="button button-small">Verify payment in Stripe</button></form>';
                }
                if(!$paid){
                    echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="bd_ad_order_action"><input type="hidden" name="op" value="mark_paid"><input type="hidden" name="id" value="'.$oid.'"><input type="text" name="reference" placeholder="Bank reference" aria-label="Payment reference">'; wp_nonce_field('bd_ad_order_action'); echo '<button class="button button-small">Mark paid</button></form>';
                }
                if($paid){
                    echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="bd_ad_order_action"><input type="hidden" name="op" value="billing"><input type="hidden" name="id" value="'.$oid.'">'; wp_nonce_field('bd_ad_order_action'); echo '<button class="button button-small">'.((string)($o['invoice_no']??'')!==''?'Rebuild invoice':'Build invoice and tax').'</button></form>';
                }
                echo '<form method="post" enctype="multipart/form-data" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="bd_ad_order_action"><input type="hidden" name="op" value="upload"><input type="hidden" name="id" value="'.$oid.'"><input type="file" name="creative" accept="image/png,image/jpeg,image/gif,image/webp,video/mp4,video/webm">'; wp_nonce_field('bd_ad_order_action'); echo '<button class="button button-small">Upload creative</button></form>';
                if($paid&&($curl!==''||$kind==='webgl')&&(int)$o['placement_id']<1){
                    echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="bd_ad_order_action"><input type="hidden" name="op" value="place"><input type="hidden" name="id" value="'.$oid.'">'; wp_nonce_field('bd_ad_order_action'); echo '<button class="button button-small">Create pending placement</button></form>';
                }
                echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="bd_ad_order_action"><input type="hidden" name="op" value="reply"><input type="hidden" name="id" value="'.$oid.'"><input type="hidden" name="subject" value="Your ad order #'.$oid.'"><textarea name="message" rows="2" placeholder="Reply to advertiser" aria-label="Reply message"></textarea>'; wp_nonce_field('bd_ad_order_action'); echo '<button class="button button-small">Send reply</button></form>';
                echo '</details>';
            }
            echo '</div></td></tr>';
        }
        echo '</tbody>'; bd_ui_table_close();
    }
    if($canWrite){
        echo '<details class="bd-ui-form-section"><summary><strong>Add an order by hand</strong></summary>';
        echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="bd_ad_order_create">'; wp_nonce_field('bd_ad_order_create');
        echo '<table class="form-table"><tr><th>Advertiser</th><td><input type="text" name="advertiser" required> <input type="email" name="email" placeholder="email" required> <input type="text" name="company" placeholder="company"></td></tr>';
        echo '<tr><th>Desk and language</th><td><select name="edition"><option value="">Any desk</option>';
        foreach($desks as $code=>$label) echo '<option value="'.esc_attr($code).'">'.esc_html($label).'</option>';
        echo '</select> <select name="language"><option value="">Any language</option>';
        foreach($langs as $code=>$label) echo '<option value="'.esc_attr($code).'">'.esc_html($label).'</option>';
        echo '</select></td></tr>';
        echo '<tr><th>Slot</th><td><select name="slot">';
        foreach($reg as $key=>$info) echo '<option value="'.esc_attr($key).'">'.esc_html((string)$info['label']).'</option>';
        echo '</select> <input type="text" name="size" placeholder="size (empty = first size)"></td></tr>';
        echo '<tr><th>Window</th><td><input type="datetime-local" name="start_at"> to <input type="datetime-local" name="end_at"></td></tr>';
        echo '<tr><th>Link</th><td><input type="url" name="link" placeholder="https://example.com/offer"></td></tr>';
        echo '<tr><th>Amount in cents</th><td><input type="number" name="amount" min="0" placeholder="empty = slot price"><span class="description"> Empty uses the slot price in Settings.</span></td></tr></table>';
        echo '<p><button class="button button-primary">Create order</button></p></form></details>';
    }

    // --- Statistics ---
    echo '<h2 id="bd-stats">Statistics</h2>';
    $days=isset($_GET['bd_days'])?max(1,min(365,(int)$_GET['bd_days'])):30;
    $stats=bd_ad_stats_query(['days'=>$days]);
    $t=$stats['totals'];
    echo '<p>Last '.$days.' days ('.$stats['from'].' to '.$stats['to'].'): <b>'.(int)$t['impressions'].'</b> impressions, <b>'.(int)$t['views'].'</b> views, <b>'.(int)$t['clicks'].'</b> clicks, <b>'.(int)$t['closes'].'</b> closes, CTR <b>'.esc_html((string)$t['ctr']).'%</b>. No IP and no user agent are stored.</p>';
    echo '<form method="get" action="'.esc_url(admin_url('admin.php')).'"><input type="hidden" name="page" value="bd-ads"><label for="bd-stats-days">Days</label> <select id="bd-stats-days" name="bd_days">';
    foreach([7,30,90,365] as $d) echo '<option value="'.$d.'"'.selected($days,$d,false).'>'.$d.'</option>';
    echo '</select> <button class="button">Show</button></form>';
    if($canWrite){
        echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'" style="margin:6px 0"><input type="hidden" name="action" value="bd_ad_stats_export"><input type="hidden" name="days" value="'.$days.'">'; wp_nonce_field('bd_ad_stats_export'); echo '<button class="button">Export CSV</button></form>';
    }
    if($stats['rows']===[]) echo bd_ui_empty('No ad events recorded yet.');
    else {
        bd_ui_table_open();
        echo '<thead><tr><th>Day</th><th>Desk</th><th>Language</th><th>Slot</th><th>Campaign</th><th>Impressions</th><th>Views</th><th>Clicks</th><th>Closes</th><th>CTR %</th></tr></thead><tbody>';
        foreach($stats['rows'] as $r){
            echo '<tr><td>'.esc_html((string)$r['day']).'</td><td>'.esc_html((string)$r['edition']).'</td><td>'.esc_html((string)$r['language']).'</td><td>'.esc_html((string)$r['slot']).'</td><td>'.esc_html((string)$r['campaign']).'</td><td>'.(int)$r['impressions'].'</td><td>'.(int)$r['views'].'</td><td>'.(int)$r['clicks'].'</td><td>'.(int)$r['closes'].'</td><td>'.esc_html((string)$r['ctr']).'</td></tr>';
        }
        echo '</tbody>'; bd_ui_table_close();
    }

    // --- Settings ---
    echo '<h2 id="bd-settings">Ad page, billing and settings</h2>';
    echo '<p class="description">These texts appear on the business page in the theme: the Advertise section, the Investors section, billing, tax and policy.</p>';
    echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="bd_ad_settings_save">'; wp_nonce_field('bd_ad_settings_save');
    echo '<table class="form-table">';
    echo '<tr><th><label for="bd-set-contact">Ad orders email</label></th><td><input id="bd-set-contact" type="email" name="contact_email" value="'.esc_attr((string)$settings['contact_email']).'" class="regular-text"></td></tr>';
    echo '<tr><th><label for="bd-set-investors">Investor email</label></th><td><input id="bd-set-investors" type="email" name="investor_email" value="'.esc_attr((string)$settings['investor_email']).'" class="regular-text"></td></tr>';
    echo '<tr><th><label for="bd-set-currency">Currency</label></th><td><input id="bd-set-currency" type="text" name="currency" value="'.esc_attr((string)$settings['currency']).'" maxlength="3" size="4"> <span class="description">Three-letter code, for example eur or usd.</span></td></tr>';
    echo '<tr><th>Price per slot</th><td><table>';
    foreach($reg as $key=>$info){
        $p=(int)($settings['prices'][$key]??0);
        echo '<tr><td><label for="bd-price-'.$key.'">'.esc_html((string)$info['label']).' ('.esc_html($key).')</label></td><td><input id="bd-price-'.$key.'" type="number" min="0" step="1" name="prices['.esc_attr($key).']" value="'.esc_attr((string)$p).'" size="6"> <span class="description">per booking, 0 = quote on request</span></td></tr>';
    }
    echo '</table></td></tr>';
    echo '<tr><th><label for="bd-set-float">Float watch seconds</label></th><td><input id="bd-set-float" type="number" name="float_seconds" min="3" max="60" value="'.esc_attr((string)($settings['float_seconds']??10)).'"> <span class="description">Default countdown for the floating starter window.</span></td></tr>';
    echo '<tr><th><label for="bd-set-taxrate">Tax rate %</label></th><td><input id="bd-set-taxrate" type="number" name="tax_rate" min="0" max="100" step="0.01" value="'.esc_attr((string)($settings['tax_rate']??0)).'"> <span class="description">Added to the order net amount on the invoice and billing record.</span></td></tr>';
    echo '<tr><th><label for="bd-set-prefix">Invoice prefix</label></th><td><input id="bd-set-prefix" type="text" name="invoice_prefix" maxlength="12" value="'.esc_attr((string)($settings['invoice_prefix']??'EE')).'"></td></tr>';
    echo '<tr><th><label for="bd-set-legal">Legal company name</label></th><td><input id="bd-set-legal" type="text" name="legal_company_name" class="regular-text" value="'.esc_attr((string)($settings['legal_company_name']??'')).'"></td></tr>';
    echo '<tr><th><label for="bd-set-address">Legal address</label></th><td><textarea id="bd-set-address" name="legal_address" rows="2" class="large-text">'.esc_textarea((string)($settings['legal_address']??'')).'</textarea></td></tr>';
    echo '<tr><th><label for="bd-set-bank">Bank transfer (T/T) details</label></th><td><textarea id="bd-set-bank" name="bank_details" rows="4" class="large-text">'.esc_textarea((string)($settings['bank_details']??'')).'</textarea><span class="description">Shown to advertisers for bank transfer. Hermes uses it in the payment email template.</span></td></tr>';
    echo '<tr><th><label for="bd-set-letter">Investor welcome letter</label></th><td><textarea id="bd-set-letter" name="investor_letter" rows="6" class="large-text">'.esc_textarea((string)($settings['investor_letter']??'')).'</textarea></td></tr>';
    echo '<tr><th><label for="bd-set-paylink">Payment link</label></th><td><input id="bd-set-paylink" type="url" name="payment_link" value="'.esc_attr((string)$settings['payment_link']).'" class="large-text" placeholder="https://buy.stripe.com/..."></td></tr>';
    foreach(['payment_instructions'=>'Payment instructions','billing_note'=>'Billing note','tax_note'=>'Tax note','policy_text'=>'Policy box (bad ads)','advertise_intro'=>'Advertise intro','advertise_steps'=>'How to advertise, step by step','investors_intro'=>'Investors intro','investors_steps'=>'How to invest, step by step'] as $key=>$label){
        echo '<tr><th><label for="bd-set-'.$key.'">'.esc_html($label).'</label></th><td><textarea id="bd-set-'.$key.'" name="'.esc_attr($key).'" rows="'.(str_ends_with($key,'_steps')?'6':'3').'" class="large-text">'.esc_textarea((string)$settings[$key]).'</textarea></td></tr>';
    }
    echo '</table>';
    if($canWrite) echo '<p><button class="button button-primary">Save settings</button></p>';
    echo '</form>';
}
