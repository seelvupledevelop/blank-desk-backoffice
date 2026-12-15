<?php
/** Admin screen and REST read for the activity log (BD-701). Read only: nobody edits a log row. */
defined('ABSPATH')||exit;

add_action('admin_menu',function(): void {
    add_submenu_page('bd','Activity log','Activity log','manage_options','bd-activity','bd_activity_admin');
},11);

function bd_activity_admin(): void {
    if(!current_user_can('manage_options')) { wp_die(esc_html('You are not allowed to see the activity log.')); }
    $rows=bd_activity_recent(100);
    $totals=bd_activity_totals(7);
    echo '<div class="wrap"><h1>'.esc_html('Activity log').'</h1>';
    echo '<p>'.esc_html('What people clicked and did, newest first. Operational audit events stay in the audit trail; logins stay in Logins.').'</p>';
    echo '<p><strong>'.esc_html('Last 7 days').':</strong> ';
    $bits=[];
    foreach($totals as $event=>$n) $bits[]=esc_html($event).' '.esc_html((string)$n);
    echo $bits===[]?esc_html('no events'):implode(', ',$bits);
    echo '</p><table class="widefat striped"><thead><tr>';
    foreach(['When (UTC)','Who','Action','Target','Desk','Description'] as $h) echo '<th>'.esc_html($h).'</th>';
    echo '</tr></thead><tbody>';
    if($rows===[]) echo '<tr><td colspan="6">'.esc_html('No activity recorded yet.').'</td></tr>';
    foreach($rows as $r){
        $who=(int)($r['user_id']??0);
        $name=$who>0?((string)get_the_author_meta('user_login',$who)?:'user #'.$who):'system';
        echo '<tr>';
        echo '<td>'.esc_html((string)($r['created_at']??'')).'</td>';
        echo '<td>'.esc_html($name).'</td>';
        echo '<td>'.esc_html((string)($r['event']??'')).'</td>';
        echo '<td>'.esc_html((string)($r['target']??'')).'</td>';
        echo '<td>'.esc_html((string)($r['desk']??'')).'</td>';
        echo '<td>'.esc_html((string)($r['description']??'')).'</td>';
        echo '</tr>';
    }
    echo '</tbody></table></div>';
}

add_action('rest_api_init',function(): void {
    register_rest_route('blank-desk/v1','/activity',[
        'methods'=>'GET',
        'permission_callback'=>fn(): bool => current_user_can('manage_options'),
        'callback'=>function(\WP_REST_Request $req): \WP_REST_Response {
            $limit=min(200,max(1,(int)($req->get_param('limit')?:50)));
            return new \WP_REST_Response(['rows'=>bd_activity_recent($limit),'totals'=>bd_activity_totals(7)],200);
        },
    ]);
});

/** Privacy: a reader downloads only their own activity rows. Erase anonymises them. */
add_filter('wp_privacy_personal_data_exporters',function(array $exporters): array {
    $exporters['bd-activity']=['exporter_friendly_name'=>'Blank Desk Activity','callback'=>'bd_activity_export'];
    return $exporters;
});
function bd_activity_export(string $email,int $page=1): array {
    $u=get_user_by('email',$email);
    if(!$u) return ['data'=>[],'done'=>true];
    global $wpdb;
    $rows=$wpdb->get_results($wpdb->prepare('SELECT event,target,description,created_at FROM '.bd_activity_table().' WHERE user_id=%d ORDER BY id DESC LIMIT 200',(int)$u->ID),ARRAY_A)?:[];
    $items=[]; foreach($rows as $r) $items[]=['name'=>'Activity','item'=>['Action'=>$r['event'],'Target'=>$r['target'],'Description'=>$r['description'],'When (UTC)'=>$r['created_at']]];
    return ['data'=>$items,'done'=>true];
}
add_filter('wp_privacy_personal_data_erasers',function(array $erasers): array {
    $erasers['bd-activity']=['eraser_friendly_name'=>'Blank Desk Activity','callback'=>'bd_activity_erase'];
    return $erasers;
});
function bd_activity_erase(string $email,array $item=[]): array {
    $u=get_user_by('email',$email);
    if(!$u) return ['items_removed'=>false,'messages'=>[],'done'=>true];
    global $wpdb;
    $n=(int)$wpdb->query($wpdb->prepare('UPDATE '.bd_activity_table().' SET user_id=0, ip="" WHERE user_id=%d',(int)$u->ID));
    return ['items_removed'=>$n>0,'messages'=>$n>0?['Activity rows anonymised.']:['No activity rows.'],'done'=>true];
}
