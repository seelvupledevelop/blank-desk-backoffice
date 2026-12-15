<?php
/** Admin screen and REST read for the login log (BD-702). Read only. */
defined('ABSPATH')||exit;

add_action('admin_menu',function(): void {
    add_submenu_page('bd','Logins','Logins','manage_options','bd-logins','bd_users_admin');
},11);

function bd_users_admin(): void {
    if(!current_user_can('manage_options')) wp_die(esc_html('You are not allowed to see the login log.'));
    $rows=bd_users_recent(100);
    $c=bd_users_counts(7);
    echo '<div class="wrap"><h1>'.esc_html('Logins and password resets').'</h1>';
    echo '<p>'.esc_html('Attempts, successes, failures and password resets, newest first. The login name is stored as a hash.').'</p>';
    echo '<p><strong>'.esc_html('Last 7 days').':</strong> '.esc_html(sprintf('ok %d, failed %d, resets %d, logout %d',$c['ok'],$c['fail'],$c['reset'],$c['logout'])).'</p>';
    echo '<table class="widefat striped"><thead><tr>';
    foreach(['When (UTC)','Result','Who','Reason','IP'] as $h) echo '<th>'.esc_html($h).'</th>';
    echo '</tr></thead><tbody>';
    if($rows===[]) echo '<tr><td colspan="5">'.esc_html('No auth events yet.').'</td></tr>';
    foreach($rows as $r){
        $uid=(int)($r['user_id']??0);
        $who=$uid>0?((string)get_the_author_meta('user_login',$uid)?:'user #'.$uid):'unknown name';
        echo '<tr><td>'.esc_html((string)($r['created_at']??'')).'</td><td>'.esc_html((string)($r['result']??'')).'</td><td>'.esc_html($who).'</td><td>'.esc_html((string)($r['reason']??'')).'</td><td>'.esc_html((string)($r['ip']??'')).'</td></tr>';
    }
    echo '</tbody></table></div>';
}

add_action('rest_api_init',function(): void {
    register_rest_route('blank-desk/v1','/logins',[
        'methods'=>'GET',
        'permission_callback'=>fn(): bool => current_user_can('manage_options'),
        'callback'=>function(\WP_REST_Request $req): \WP_REST_Response {
            $limit=min(200,max(1,(int)($req->get_param('limit')?:50)));
            return new \WP_REST_Response(['rows'=>bd_users_recent($limit),'counts'=>bd_users_counts(7)],200);
        },
    ]);
});

/** The privacy tool reads this log too: one row per auth event that names this person. */
add_filter('wp_privacy_personal_data_exporters',function(array $exporters): array {
    $exporters['bd-users']=['exporter_friendly_name'=>'Blank Desk Logins','callback'=>'bd_users_export'];
    return $exporters;
});
function bd_users_export(string $email,int $page=1): array {
    $u=get_user_by('email',$email);
    if(!$u) return ['data'=>[],'done'=>true];
    global $wpdb;
    $rows=$wpdb->get_results($wpdb->prepare('SELECT result,reason,created_at FROM '.bd_users_table().' WHERE user_id=%d ORDER BY id DESC LIMIT 200',(int)$u->ID),ARRAY_A)?:[];
    $items=[]; foreach($rows as $r) $items[]=['name'=>'Auth events','item'=>['Result'=>$r['result'],'Reason'=>$r['reason'],'When (UTC)'=>$r['created_at']]];
    return ['data'=>$items,'done'=>true];
}

/** Privacy erase: anonymise this reader's login rows. */
add_filter('wp_privacy_personal_data_erasers',function(array $erasers): array {
    $erasers['bd-users']=['eraser_friendly_name'=>'Blank Desk Logins','callback'=>'bd_users_erase'];
    return $erasers;
});
function bd_users_erase(string $email,array $item=[]): array {
    $u=get_user_by('email',$email);
    if(!$u) return ['items_removed'=>false,'messages'=>[],'done'=>true];
    global $wpdb;
    $n=(int)$wpdb->query($wpdb->prepare('UPDATE '.bd_users_table().' SET user_id=0, ip="" WHERE user_id=%d',(int)$u->ID));
    return ['items_removed'=>$n>0,'messages'=>$n>0?['Login rows anonymised.']:['No login rows.'],'done'=>true];
}
