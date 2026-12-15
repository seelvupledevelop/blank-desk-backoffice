<?php
/**
 * Mail screen: settings, stream status, test send, and the two logs.
 * Transactional and newsletter are shown apart, with their own From address.
 */
declare(strict_types=1);
defined('ABSPATH')||exit;

add_action('admin_menu',function(){
    // UI phase 1: Mail and its delivery log are submenus of Blank Desk. The slugs and capabilities do not change.
    add_submenu_page('bd','Mail','Mail','manage_options','bd-mail','bd_mail_admin_page');
    add_submenu_page('bd','Delivery log','Delivery log','manage_options','bd-mail-log','bd_mail_log_page');
},20);

function bd_mail_admin_page(): void {
    if(!current_user_can('manage_options')){ wp_die('Not allowed.'); }
    if(isset($_POST['bd_mail_save'])&&check_admin_referer('bd_mail_settings')){
        bd_mail_save_settings(array_map('wp_unslash',(array)$_POST));
        echo '<div class="notice notice-success"><p>Settings saved.</p></div>';
    }
    if(isset($_POST['bd_mail_test'])&&check_admin_referer('bd_mail_test')){
        $r=bd_mail_local_test_send();
        echo '<div class="notice '.($r['ok']?'notice-success':'notice-error').'"><p>'.esc_html($r['ok']?'Test mail sent to the catcher.':'Test mail refused. '.$r['error']).'</p></div>';
    }
    $c=bd_mail_settings();
    $fluent=bd_mail_fluent_active()?'active':'not installed — the Mail screen recommends FluentSMTP (free)';
    echo '<div class="wrap"><h1>Blank Desk Mail</h1>';
    echo '<p>Transactional mail (verification, password reset, account) uses the transactional address. Newsletter mail (campaign, morning) uses the newsletter address. The two streams never share a From address.</p>';
    echo '<p>FluentSMTP: <b>'.esc_html($fluent).'</b></p>';
    echo '<form method="post"><table class="form-table"><tbody>';
    $field=function(string $key,string $label,string $type='text',string $help='') use ($c){
        $v=$key==='pass'?'':(string)($c[$key]??'');
        echo '<tr><th scope="row"><label for="bd_'.$key.'">'.esc_html($label).'</label></th><td>';
        if($type==='select'){
            echo '<select id="bd_'.$key.'" name="'.$key.'">';
            foreach(['none','tls','ssl'] as $o) echo '<option value="'.$o.'"'.selected($c['encryption']??'',$o,false).'>'.$o.'</option>';
            echo '</select>';
        } else {
            echo '<input type="'.$type.'" id="bd_'.$key.'" name="'.$key.'" class="regular-text" value="'.esc_attr($v).'">';
        }
        if($help) echo '<p class="description">'.esc_html($help).'</p>';
        echo '</td></tr>';
    };
    $field('host','SMTP host','text','Local catcher name in dev: mail');
    $field('port','SMTP port');
    $field('encryption','Encryption','select');
    $field('user','SMTP user');
    $field('pass','SMTP password','password','Leave empty to keep the saved one. Production puts the password in wp-config.php.');
    $field('from_transactional','Transactional From address');
    $field('from_name_transactional','Transactional From name');
    $field('from_newsletter','Newsletter From address');
    $field('from_name_newsletter','Newsletter From name');
    echo '<tr><th scope="row"><label for="bd_transport">Transport</label></th><td><select id="bd_transport" name="transport">'
        .'<option value="wp"'.selected($c['transport']??'','wp',false).'>real delivery route</option>'
        .'<option value="fake"'.selected($c['transport']??'','fake',false).'>fake (local box only)</option></select></td></tr>';
    wp_nonce_field('bd_mail_settings');
    submit_button('Save settings');
    echo '</tbody></table></form>';
    echo '<form method="post">'.wp_nonce_field('bd_mail_test').'<p><input type="submit" name="bd_mail_test" class="button button-secondary" value="Send test mail (catcher only)"></p></form>';
    echo '<p><a href="'.esc_url(admin_url('admin.php?page=bd-mail-log')).'">Open the delivery log</a></p>';
    echo '</div>';
}

function bd_mail_log_page(): void {
    if(!current_user_can('manage_options')){ wp_die('Not allowed.'); }
    $stream=isset($_GET['stream'])&&is_string($_GET['stream'])&&bd_mail_stream_valid($_GET['stream'])?$_GET['stream']:'transactional';
    $counts=bd_mail_log_counts();
    echo '<div class="wrap"><h1>Delivery log</h1>';
    echo '<p>Transactional: '.(int)$counts['transactional']['sent'].' sent, '.(int)$counts['transactional']['failed'].' failed. '
        .'Newsletter: '.(int)$counts['newsletter']['sent'].' sent, '.(int)$counts['newsletter']['failed'].' failed.</p>';
    echo '<p><a href="'.esc_url(admin_url('admin.php?page=bd-mail-log&stream=transactional')).'">Transactional</a> | '
        .'<a href="'.esc_url(admin_url('admin.php?page=bd-mail-log&stream=newsletter')).'">Newsletter</a></p>';
    echo '<table class="widefat striped"><thead><tr><th>ID</th><th>Kind</th><th>To</th><th>Subject</th><th>Status</th><th>Error</th><th>When</th></tr></thead><tbody>';
    foreach(bd_mail_log_recent($stream) as $r){
        echo '<tr><td>'.esc_html((string)$r['id']).'</td><td>'.esc_html((string)$r['kind']).'</td><td>'.esc_html((string)$r['to_address']).'</td><td>'.esc_html((string)$r['subject']).'</td><td>'.esc_html((string)$r['status']).'</td><td>'.esc_html((string)$r['error']).'</td><td>'.esc_html((string)$r['created_at']).'</td></tr>';
    }
    echo '</tbody></table><p>90-day retention. No mail body is stored.</p></div>';
}
