<?php
/**
 * Settings screen: Settings -> Blank Desk MCP.
 * Shows the endpoint, creates a key once, lists keys, revokes a key.
 */
declare(strict_types=1);
defined('ABSPATH')||exit;

add_action('admin_menu',function(): void {
    add_options_page('Blank Desk MCP','Blank Desk MCP','manage_options','bd-mcp','bd_mcp_admin_page');
});

add_action('admin_post_bd_mcp_create',function(): void {
    if(!current_user_can('manage_options')) wp_die(esc_html('Not allowed.'));
    check_admin_referer('bd_mcp_create');
    $name=sanitize_text_field(wp_unslash((string)($_POST['name']??'')));
    $scope=bd_mcp_scope_norm((string)($_POST['scope']??'read'));
    if($scope==='') $scope='read';
    $rate=(int)($_POST['rate_limit']??120);
    $out=bd_mcp_key_create($name,get_current_user_id(),$scope,$rate);
    set_transient('bd_mcp_newkey_'.get_current_user_id(),is_wp_error($out)?['error'=>$out->get_error_message()]:$out,300);
    wp_safe_redirect(add_query_arg(['page'=>'bd-mcp'],admin_url('options-general.php')));
    exit;
});

add_action('admin_post_bd_mcp_revoke',function(): void {
    if(!current_user_can('manage_options')) wp_die(esc_html('Not allowed.'));
    check_admin_referer('bd_mcp_revoke');
    $id=(int)($_POST['id']??0);
    if($id>0) bd_mcp_key_revoke($id);
    wp_safe_redirect(add_query_arg(['page'=>'bd-mcp','bd_msg'=>'revoked'],admin_url('options-general.php')));
    exit;
});

function bd_mcp_admin_page(): void {
    if(!current_user_can('manage_options')) return;
    $uid=get_current_user_id();
    $new=get_transient('bd_mcp_newkey_'.$uid);
    delete_transient('bd_mcp_newkey_'.$uid);
    $msg=isset($_GET['bd_msg'])?sanitize_key(wp_unslash((string)$_GET['bd_msg'])):'';

    echo '<div class="wrap"><h1>'.esc_html('Blank Desk MCP').'</h1>';
    echo '<p>'.esc_html('One MCP endpoint for AI agents (Claude, ChatGPT, Cursor, Codex). Every tool call uses the same permission check and audit row as REST and the admin screen.').'</p>';
    echo '<p><strong>'.esc_html('Endpoint:').'</strong> <code>'.esc_html(rest_url('blank-desk/v1/mcp')).'</code></p>';
    echo '<p><strong>'.esc_html('Auth header:').'</strong> <code>Authorization: Bearer &lt;key&gt;</code></p>';
    echo '<p>'.esc_html('Read key: read tools only. Write key: read, plan and write tools. Admin key: all tools, plus plugin on/off.').'</p>';

    if(is_array($new)){
        if(isset($new['error'])){
            echo '<div class="notice notice-error"><p>'.esc_html((string)$new['error']).'</p></div>';
        } else {
            echo '<div class="notice notice-success"><p><strong>'.esc_html('New key (shown once):').'</strong><br><code>'.esc_html((string)$new['key']).'</code></p></div>';
        }
    }
    if($msg==='revoked') echo '<div class="notice notice-success"><p>'.esc_html('Key revoked.').'</p></div>';

    echo '<h2>'.esc_html('Create a key').'</h2>';
    echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="bd_mcp_create">';
    wp_nonce_field('bd_mcp_create');
    echo '<table class="form-table"><tbody>';
    echo '<tr><th><label for="bd-mcp-name">'.esc_html('Name').'</label></th><td><input id="bd-mcp-name" type="text" name="name" class="regular-text" value="Claude"></td></tr>';
    echo '<tr><th><label for="bd-mcp-scope">'.esc_html('Scope').'</label></th><td><select id="bd-mcp-scope" name="scope"><option value="read">read</option><option value="write">write</option><option value="admin">admin</option></select></td></tr>';
    echo '<tr><th><label for="bd-mcp-rate">'.esc_html('Rate limit (per minute)').'</label></th><td><input id="bd-mcp-rate" type="number" name="rate_limit" min="1" max="6000" value="120"></td></tr>';
    echo '</tbody></table>';
    submit_button('Create key');
    echo '</form>';

    echo '<h2>'.esc_html('Keys').'</h2>';
    $rows=bd_mcp_key_list();
    if($rows===[]){
        echo '<p>'.esc_html('No keys yet.').'</p>';
    } else {
        echo '<table class="widefat striped"><thead><tr><th>ID</th><th>Name</th><th>User</th><th>Scope</th><th>Rate</th><th>Active</th><th>Created</th><th>Last used</th><th></th></tr></thead><tbody>';
        foreach($rows as $row){
            $id=(int)$row['id'];
            $user=get_userdata((int)$row['user_id']);
            $active=((int)$row['enabled']===1&&empty($row['revoked_at']))?'yes':'no';
            echo '<tr>';
            echo '<td>'.esc_html((string)$id).'</td>';
            echo '<td>'.esc_html((string)$row['name']).'</td>';
            echo '<td>'.esc_html($user?$user->user_login:('user '.(int)$row['user_id'])).'</td>';
            echo '<td>'.esc_html((string)$row['scope']).'</td>';
            echo '<td>'.esc_html((string)$row['rate_limit']).'</td>';
            echo '<td>'.esc_html($active).'</td>';
            echo '<td>'.esc_html((string)$row['created_at']).'</td>';
            echo '<td>'.esc_html((string)($row['last_used_at']??'')).'</td>';
            echo '<td>';
            if($active==='yes'){
                echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'">';
                echo '<input type="hidden" name="action" value="bd_mcp_revoke"><input type="hidden" name="id" value="'.esc_attr((string)$id).'">';
                wp_nonce_field('bd_mcp_revoke');
                echo '<button type="submit" class="button">'.esc_html('Revoke').'</button></form>';
            }
            echo '</td></tr>';
        }
        echo '</tbody></table>';
    }

    echo '<h2>'.esc_html('Connect').'</h2>';
    echo '<p>'.esc_html('Terminal clients use the endpoint with the bearer header. Claude Code example:').'</p>';
    echo '<pre>claude mcp add --transport http blank-desk '.esc_html(rest_url('blank-desk/v1/mcp')).' --header "Authorization: Bearer &lt;key&gt;"</pre>';
    echo '</div>';
}
