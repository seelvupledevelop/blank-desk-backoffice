<?php
/**
 * One editor for a newsletter: subject, list, and a body with text and images (BD-707).
 *
 * A person and Hermes AI use the same editor and the same save path (bd_nl_save()). Nothing is sent from this
 * screen: a save writes a draft. Morning mail is queued only when the operator turned it on.
 */
defined('ABSPATH')||exit;

add_action('admin_menu',function(): void {
    add_submenu_page('bd','Newsletter','Newsletter campaigns','manage_options','bd-newsletter','bd_nl_admin');
},12);

add_action('admin_post_bd_nl_save',function(): void {
    if(!current_user_can('manage_options')) wp_die(esc_html('You are not allowed to save a newsletter.'));
    check_admin_referer('bd_nl_save');
    $r=bd_nl_save([
        'id'=>(int)($_POST['id']??0),
        'list_key'=>(string)($_POST['list_key']??''),
        'subject'=>(string)($_POST['subject']??''),
        'body'=>(string)($_POST['body']??''),
    ]);
    $arg=$r['ok']?'saved':'error';
    wp_safe_redirect(add_query_arg(['page'=>'bd-newsletter','bd_nl'=>$arg,'id'=>(int)($r['id']??0)],admin_url('admin.php')));
    exit;
});

add_action('admin_post_bd_nl_morning_settings',function(): void {
    if(!current_user_can('manage_options')) wp_die(esc_html('You are not allowed to change Morning mail.'));
    check_admin_referer('bd_nl_morning_settings');
    update_option('bd_nl_morning_enabled',empty($_POST['enabled'])?0:1,false);
    $lists=array_values(array_intersect(bd_nl_list_keys(),array_map('sanitize_key',(array)($_POST['lists']??[]))));
    update_option('bd_nl_morning_lists',$lists,false);
    wp_safe_redirect(add_query_arg(['page'=>'bd-newsletter','bd_nl'=>'morning'],admin_url('admin.php')));
    exit;
});

add_action('admin_post_bd_nl_morning_now',function(): void {
    if(!current_user_can('manage_options')) wp_die(esc_html('You are not allowed to queue Morning mail.'));
    check_admin_referer('bd_nl_morning_now');
    $list=sanitize_key((string)($_POST['list_key']??''));
    $r=bd_nl_morning_queue($list);
    set_transient('bd_nl_last_morning_'.get_current_user_id(),$r,300);
    wp_safe_redirect(add_query_arg(['page'=>'bd-newsletter','bd_nl'=>!empty($r['queued'])?'queued':'error'],admin_url('admin.php')));
    exit;
});

function bd_nl_admin(): void {
    if(!current_user_can('manage_options')) wp_die(esc_html('You are not allowed to see the newsletter editor.'));
    $id=(int)($_GET['id']??0);
    $c=$id>0?bd_nl_campaign($id):null;
    $lists=bd_nl_list_choices();
    $counts=bd_nl_counts();
    bd_ui_page_open();
    bd_ui_header('Newsletter campaigns','Three lists. Consent and the subscriber row stay in the readers plugin; this screen writes a draft only. No mail is sent by a save, and automatic post-to-email is off.');
    if(isset($_GET['bd_nl'])){
        $msg=(string)($_GET['bd_nl']??'');
        $ok=in_array($msg,['saved','morning','queued'],true);
        $text=match($msg){'saved'=>'Draft saved.','morning'=>'Morning mail settings saved.','queued'=>'Morning mail queued.','default'=>'The draft was not saved: check the list and the subject.'};
        bd_ui_notice($text,$ok?'ok':'bad');
    }
    echo '<div class="bd-ui-form-section"><h2>'.esc_html('Lists').'</h2><div class="bd-ui-stat-grid">';
    foreach($lists as $k=>$label) echo '<div class="bd-ui-stat-card"><span class="bd-ui-stat-label">'.esc_html($label).'</span><span class="bd-ui-stat-value">'.esc_html((string)($counts[$k]??0)).'</span><span class="description">'.esc_html('confirmed subscribers').'</span></div>';
    echo '</div></div>';
    $prefKey=bd_ui_pref_edition()==='global'?'global':bd_ui_pref_edition().'-'.bd_ui_pref_language();
    $defKey=isset($lists[$prefKey])?$prefKey:'global';
    echo '<div class="bd-ui-form-section"><h2>'.esc_html($c?'Edit draft #'.(int)$c['id']:'New draft').'</h2>';
    echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'">';
    echo '<input type="hidden" name="action" value="bd_nl_save">';
    echo '<input type="hidden" name="id" value="'.esc_attr((string)($c['id']??0)).'">';
    wp_nonce_field('bd_nl_save');
    echo '<p><label>'.esc_html('List').'<br><select name="list_key">';
    foreach($lists as $k=>$label) echo '<option value="'.esc_attr($k).'"'.selected((string)($c['list_key']??$defKey),$k,false).'>'.esc_html($label).'</option>';
    echo '</select></label></p>';
    echo '<p><label>'.esc_html('Subject').'<br><input type="text" class="regular-text" name="subject" value="'.esc_attr((string)($c['subject']??'')).'" maxlength="191"></label></p>';
    echo '<p><strong>'.esc_html('Body').'</strong></p>';
    wp_editor((string)($c['body']??''),'bd_nl_body',['textarea_name'=>'body','media_buttons'=>true,'textarea_rows'=>12,'teeny'=>false]);
    submit_button($c?'Save draft':'Create draft', 'primary', 'submit', false);
    echo '</form></div>';
    echo '<div class="bd-ui-form-section"><h2>'.esc_html('Morning mail').'</h2>';
    echo '<p>'.esc_html('Automatic Morning mail sends one mail per list each morning on real cron. Off by default. Hermes can draft and queue a list, and cannot send while this is off.').'</p>';
    $enabled=(bool)get_option('bd_nl_morning_enabled',0);
    $onLists=bd_nl_morning_lists();
    echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'">';
    echo '<input type="hidden" name="action" value="bd_nl_morning_settings">';
    wp_nonce_field('bd_nl_morning_settings');
    echo '<p><label><input type="checkbox" name="enabled" value="1"'.checked($enabled,true,false).'> '.esc_html('Send Morning mail automatically each day').'</label></p>';
    echo '<p>'.esc_html('Lists:').' ';
    foreach($lists as $k=>$label) echo '<label style="margin-right:12px"><input type="checkbox" name="lists[]" value="'.esc_attr($k).'"'.checked(in_array($k,$onLists,true),true,false).'> '.esc_html($label).'</label>';
    echo '</p>';
    submit_button('Save Morning mail settings','secondary','submit',false);
    echo '</form>';
    bd_ui_table_open('bd-ui-table-compact');
    echo '<thead><tr>';
    foreach(['List','Status','Last morning run (UTC date)'] as $h) echo '<th>'.esc_html($h).'</th>';
    echo '</tr></thead><tbody>';
    foreach($lists as $k=>$label){
        echo '<tr><td>'.esc_html($label).'</td><td>'.bd_ui_badge(in_array($k,$onLists,true)?'on':'off').'</td><td>'.esc_html((string)get_option('bd_nl_morning_last_'.$k,'')).'</td></tr>';
    }
    echo '</tbody>';
    bd_ui_table_close();
    if($enabled){
        echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'" style="margin-top:8px">';
        echo '<input type="hidden" name="action" value="bd_nl_morning_now">';
        wp_nonce_field('bd_nl_morning_now');
        echo '<select name="list_key">';
        foreach($lists as $k=>$label) echo '<option value="'.esc_attr($k).'"'.selected($defKey,$k,false).'>'.esc_html($label).'</option>';
        echo '</select> ';
        submit_button('Queue Morning mail now','secondary','submit',false);
        echo '</form>';
    }
    $last=get_transient('bd_nl_last_morning_'.get_current_user_id());
    if(is_array($last)) echo '<p class="bd-ui-notice bd-ui-notice-ok"><code>'.esc_html(wp_json_encode($last)).'</code></p>';
    echo '</div>';
    $rows=bd_nl_campaigns(20);
    echo '<h2>'.esc_html('Recent campaigns').'</h2>';
    if($rows===[]){ echo bd_ui_empty('No campaigns yet.'); bd_ui_page_close(); return; }
    bd_ui_table_open();
    echo '<thead><tr>';
    foreach(['#','List','Subject','Status','Created (UTC)','Queued (UTC)'] as $h) echo '<th>'.esc_html($h).'</th>';
    echo '</tr></thead><tbody>';
    foreach($rows as $r){
        echo '<tr><td><a href="'.esc_url(add_query_arg(['page'=>'bd-newsletter','id'=>(int)$r['id']],admin_url('admin.php'))).'">'.esc_html((string)$r['id']).'</a></td>';
        echo '<td>'.esc_html((string)($lists[(string)$r['list_key']]??$r['list_key'])).'</td>';
        echo '<td>'.esc_html((string)$r['subject']).'</td><td>'.bd_ui_badge((string)$r['status']).'</td>';
        echo '<td>'.esc_html((string)$r['created_at']).'</td><td>'.esc_html((string)($r['queued_at']??'')).'</td></tr>';
    }
    echo '</tbody>';
    bd_ui_table_close();
    bd_ui_page_close();
}
