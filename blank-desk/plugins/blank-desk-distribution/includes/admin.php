<?php
/**
 * Distribution admin: pending social approvals and edition newsletter subscribers.
 */
defined('ABSPATH')||exit;

add_action('admin_menu',function(): void {
    if(!function_exists('add_submenu_page')) return;
    if(function_exists('bd_admin_page')) add_submenu_page('bd','Distribution','Distribution','edit_posts','bd-distribution','bd_admin_distribution');
    else add_menu_page('Distribution','Distribution','edit_posts','bd-distribution','bd_admin_distribution','dashicons-share',36);
},21);

add_action('admin_post_bd_social_decide',function(){
    check_admin_referer('bd_social_decide');
    if(!current_user_can('manage_options')) wp_die('Denied',403);
    $id=(int)($_POST['job']??0); $decision=(string)($_POST['decision']??'');
    $r=$decision==='approve'?bd_social_approve($id,get_current_user_id()):bd_social_reject($id,get_current_user_id());
    $q=['page'=>'bd-distribution','bd_msg'=>isset($r['error'])?'error':'saved'];
    if(isset($r['error'])) $q['bd_reason']=$r['error'];
    wp_safe_redirect(add_query_arg($q,admin_url('admin.php'))); exit;
});

function bd_admin_distribution(): void {
    if(!current_user_can('edit_posts')) return;
    echo '<div class="wrap"><h1>Distribution</h1>';
    $msg=isset($_GET['bd_msg'])?sanitize_key((string)$_GET['bd_msg']):'';
    if($msg==='saved') echo '<div class="notice notice-success"><p>Saved.</p></div>';
    if($msg==='error') echo '<div class="notice notice-error"><p>Action refused: '.esc_html(sanitize_key((string)($_GET['bd_reason']??''))).'</p></div>';
    echo '<h2>Social posts waiting for approval</h2><p class="description">A queued social post uses the final WordPress URL. It goes to the worker only after an operator approves it.</p>';
    $rows=bd_social_jobs('pending_approval');
    if(!$rows) echo '<p>No posts are waiting.</p>';
    else {
        echo '<table class="widefat striped"><thead><tr><th>Story</th><th>Provider</th><th>Final URL</th><th>Created</th><th>Decision</th></tr></thead><tbody>';
        foreach($rows as $r){
            $p=json_decode((string)$r['payload'],true)?:[];
            echo '<tr><td>'.esc_html((string)($p['story_id']??'')).'</td><td>'.esc_html((string)($p['provider']??'')).'</td><td><code>'.esc_html((string)$r['target']).'</code></td><td>'.esc_html((string)$r['created_at']).'</td><td>';
            echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="bd_social_decide"><input type="hidden" name="job" value="'.esc_attr((string)$r['id']).'">';
            wp_nonce_field('bd_social_decide');
            echo '<button class="button button-primary" name="decision" value="approve">Approve</button> <button class="button" name="decision" value="reject">Reject</button></form></td></tr>';
        }
        echo '</tbody></table>';
    }
    $subs=get_option('bd_newsletter_subscribers',[]); if(!is_array($subs)) $subs=[];
    echo '<h2>Edition newsletter subscribers</h2><p>'.esc_html((string)count($subs)).' stored subscriber(s). Signup needs explicit consent and never sends inside the request.</p>';
    echo '<p>Shortcode: <code>[bd_newsletter_signup edition="rome" language="it"]</code></p></div>';
}
