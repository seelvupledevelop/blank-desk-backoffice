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

function bd_nl_admin(): void {
    if(!current_user_can('manage_options')) wp_die(esc_html('You are not allowed to see the newsletter editor.'));
    $id=(int)($_GET['id']??0);
    $c=$id>0?bd_nl_campaign($id):null;
    $lists=bd_nl_list_choices();
    $counts=bd_nl_counts();
    echo '<div class="wrap"><h1>'.esc_html('Newsletter campaigns').'</h1>';
    echo '<p>'.esc_html('Three lists. Consent and the subscriber row stay in the readers plugin; this screen writes a draft only. No mail is sent by a save, and automatic post-to-email is off.').'</p>';
    if(isset($_GET['bd_nl'])){
        echo '<div class="notice '.(($_GET['bd_nl']??'')==='saved'?'notice-success':'notice-error').' is-dismissible"><p>'.esc_html((($_GET['bd_nl']??'')==='saved')?'Draft saved.':'The draft was not saved: check the list and the subject.').'</p></div>';
    }
    echo '<h2>'.esc_html('Lists').'</h2><ul>';
    foreach($lists as $k=>$label) echo '<li>'.esc_html($label).' — '.esc_html((string)($counts[$k]??0)).' '.esc_html('confirmed subscribers').'</li>';
    echo '</ul>';
    echo '<h2>'.esc_html($c?'Edit draft #'.(int)$c['id']:'New draft').'</h2>';
    echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'">';
    echo '<input type="hidden" name="action" value="bd_nl_save">';
    echo '<input type="hidden" name="id" value="'.esc_attr((string)($c['id']??0)).'">';
    wp_nonce_field('bd_nl_save');
    echo '<p><label>'.esc_html('List').'<br><select name="list_key">';
    foreach($lists as $k=>$label) echo '<option value="'.esc_attr($k).'"'.selected((string)($c['list_key']??'global'),$k,false).'>'.esc_html($label).'</option>';
    echo '</select></label></p>';
    echo '<p><label>'.esc_html('Subject').'<br><input type="text" class="regular-text" name="subject" value="'.esc_attr((string)($c['subject']??'')).'" maxlength="191"></label></p>';
    echo '<p><strong>'.esc_html('Body').'</strong></p>';
    wp_editor((string)($c['body']??''),'bd_nl_body',['textarea_name'=>'body','media_buttons'=>true,'textarea_rows'=>12,'teeny'=>false]);
    submit_button($c?'Save draft':'Create draft', 'primary', 'submit', false);
    echo '</form>';
    $rows=bd_nl_campaigns(20);
    echo '<h2>'.esc_html('Recent campaigns').'</h2><table class="widefat striped"><thead><tr>';
    foreach(['#','List','Subject','Status','Created (UTC)','Queued (UTC)'] as $h) echo '<th>'.esc_html($h).'</th>';
    echo '</tr></thead><tbody>';
    if($rows===[]) echo '<tr><td colspan="6">'.esc_html('No campaigns yet.').'</td></tr>';
    foreach($rows as $r){
        echo '<tr><td><a href="'.esc_url(add_query_arg(['page'=>'bd-newsletter','id'=>(int)$r['id']],admin_url('admin.php'))).'">'.esc_html((string)$r['id']).'</a></td>';
        echo '<td>'.esc_html((string)($lists[(string)$r['list_key']]??$r['list_key'])).'</td>';
        echo '<td>'.esc_html((string)$r['subject']).'</td><td>'.esc_html((string)$r['status']).'</td>';
        echo '<td>'.esc_html((string)$r['created_at']).'</td><td>'.esc_html((string)($r['queued_at']??'')).'</td></tr>';
    }
    echo '</tbody></table></div>';
}
