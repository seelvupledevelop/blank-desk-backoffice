<?php
/**
 * Breaking Popup admin screens: Popup > Queue, Rules, History.
 * Uses the Blank Desk admin shell when it is active and plain WordPress
 * markup on any other theme or setup.
 */
declare(strict_types=1);
defined('ABSPATH')||exit;

use EclecticEdition\BlankDesk\BreakingPopup\Model;

add_action('admin_menu', 'bd_popup_admin_menu', 23);
add_action('admin_enqueue_scripts', 'bd_popup_admin_assets');
add_action('admin_notices', 'bd_popup_admin_notices');
add_action('admin_post_bd_popup_decision', 'bd_popup_handle_decision');
add_action('admin_post_bd_popup_cancel', 'bd_popup_handle_cancel');
add_action('admin_post_bd_popup_save_settings', 'bd_popup_handle_save_settings');

function bd_popup_admin_menu(): void {
    add_menu_page('Popup', 'Popup', 'edit_posts', 'bd-popup', 'bd_popup_admin_queue', 'dashicons-megaphone', 57);
    add_submenu_page('bd-popup', 'Queue', 'Queue', 'edit_posts', 'bd-popup', 'bd_popup_admin_queue');
    add_submenu_page('bd-popup', 'Rules', 'Rules', 'bd_manage_popup', 'bd-popup-rules', 'bd_popup_admin_rules');
    add_submenu_page('bd-popup', 'History', 'History', 'edit_posts', 'bd-popup-history', 'bd_popup_admin_history');
}

function bd_popup_admin_assets(string $hook): void {
    if (!str_contains($hook, 'bd-popup')) return;
    $css = BD_POPUP_DIR . 'assets/admin.css';
    $ver = is_file($css) ? (string)filemtime($css) : BD_POPUP_VERSION;
    wp_enqueue_style('bd-bp-admin', BD_POPUP_URL . 'assets/admin.css', [], $ver);
    if (str_contains($hook, 'bd-popup-rules')) {
        wp_enqueue_style('bd-bp-popup', BD_POPUP_URL . 'assets/popup.css', [], BD_POPUP_VERSION);
    }
}

function bd_popup_admin_notices(): void {
    if (!is_user_logged_in()) return;
    $screen = function_exists('get_current_screen') ? get_current_screen() : null;
    if ($screen && !str_contains((string)$screen->id, 'bd-popup')) return;
    $uid = get_current_user_id();
    $errorKey = 'bd_popup_admin_error_' . $uid;
    $error = get_transient($errorKey);
    if (is_string($error) && $error !== '') {
        delete_transient($errorKey);
        echo '<div class="notice notice-error is-dismissible"><p>' . esc_html($error) . '</p></div>';
    }
    $msg = isset($_GET['bd_popup_msg']) && is_string($_GET['bd_popup_msg']) ? sanitize_key(wp_unslash($_GET['bd_popup_msg'])) : '';
    $map = [
        'saved' => 'Popup rules saved.',
        'approved' => 'Popup request approved.',
        'rejected' => 'Popup request rejected.',
        'cancelled' => 'Popup request cancelled.',
    ];
    if ($msg !== '' && isset($map[$msg])) {
        echo '<div class="notice notice-success is-dismissible"><p>' . esc_html($map[$msg]) . '</p></div>';
    }
}

function bd_popup_admin_error(string $message): void {
    set_transient('bd_popup_admin_error_' . get_current_user_id(), $message, 120);
}

function bd_popup_admin_redirect(string $page, array $args = []): void {
    $url = add_query_arg(array_merge(['page' => $page], $args), admin_url('admin.php'));
    wp_safe_redirect($url);
    exit;
}

function bd_popup_admin_open(string $title, string $lede = ''): void {
    if (function_exists('bd_ui_page_open') && function_exists('bd_ui_header')) {
        bd_ui_page_open();
        bd_ui_header($title, $lede);
    } else {
        echo '<div class="wrap bd-bp-admin"><h1>' . esc_html($title) . '</h1>';
        if ($lede !== '') echo '<p class="bd-bp-lede">' . esc_html($lede) . '</p>';
    }
}

function bd_popup_admin_close(): void {
    if (function_exists('bd_ui_page_close')) bd_ui_page_close();
    else echo '</div>';
}

function bd_popup_admin_user_name(int $uid): string {
    if ($uid < 1) return '—';
    $user = get_userdata($uid);
    if (!$user) return '#' . $uid;
    return (string)$user->display_name !== '' ? (string)$user->display_name : (string)$user->user_login;
}

function bd_popup_admin_story_cell(array $row): string {
    $id = (int)$row['story_id'];
    $title = (string)$row['title'] !== '' ? (string)$row['title'] : '#' . $id;
    $edit = get_edit_post_link($id, 'raw');
    $h = $edit ? '<a href="' . esc_url($edit) . '">' . esc_html($title) . '</a>' : esc_html($title);
    $h .= '<br><span class="description">#' . esc_html((string)$id) . ' · ' . esc_html((string)$row['desk']) . ' · ' . esc_html((string)$row['language']) . ' · ' . esc_html((string)$row['tier_label']) . '</span>';
    return $h;
}

// ---------------------------------------------------------------------------
// Admin-post handlers
// ---------------------------------------------------------------------------

function bd_popup_handle_decision(): void {
    $uid = get_current_user_id();
    if (!bd_popup_can_approve($uid)) wp_die(esc_html__('Not allowed.', 'blank-desk-breaking-popup'), '', ['response' => 403]);
    check_admin_referer('bd_popup_decision', 'bd_popup_nonce');
    $popupId = isset($_POST['popup_id']) ? absint($_POST['popup_id']) : 0;
    $decision = isset($_POST['bd_popup_decision']) ? sanitize_key(wp_unslash((string)$_POST['bd_popup_decision'])) : '';
    $expires = isset($_POST['bd_popup_expires_at']) ? sanitize_text_field(wp_unslash((string)$_POST['bd_popup_expires_at'])) : '';
    $note = isset($_POST['bd_popup_note']) ? sanitize_textarea_field(wp_unslash((string)$_POST['bd_popup_note'])) : '';
    if ($popupId < 1 || !in_array($decision, ['approve', 'reject'], true)) {
        bd_popup_admin_error('Choose a popup request and an action.');
        bd_popup_admin_redirect('bd-popup');
    }
    $out = $decision === 'approve'
        ? bd_popup_approve($popupId, $uid, $expires, $note)
        : bd_popup_reject($popupId, $uid, $note);
    if (is_wp_error($out)) {
        bd_popup_admin_error($out->get_error_message());
        bd_popup_admin_redirect('bd-popup');
    }
    bd_popup_admin_redirect('bd-popup', ['bd_popup_msg' => $decision === 'approve' ? 'approved' : 'rejected']);
}

function bd_popup_handle_cancel(): void {
    $uid = get_current_user_id();
    if (!bd_popup_can_approve($uid)) wp_die(esc_html__('Not allowed.', 'blank-desk-breaking-popup'), '', ['response' => 403]);
    check_admin_referer('bd_popup_cancel', 'bd_popup_nonce');
    $popupId = isset($_POST['popup_id']) ? absint($_POST['popup_id']) : 0;
    $target = isset($_POST['bd_popup_return']) && sanitize_key(wp_unslash((string)$_POST['bd_popup_return'])) === 'history' ? 'bd-popup-history' : 'bd-popup';
    $out = bd_popup_cancel($popupId, $uid, 'Cancelled in admin');
    if (is_wp_error($out)) {
        bd_popup_admin_error($out->get_error_message());
        bd_popup_admin_redirect($target);
    }
    bd_popup_admin_redirect($target, ['bd_popup_msg' => 'cancelled']);
}

function bd_popup_handle_save_settings(): void {
    if (!bd_popup_can_manage()) wp_die(esc_html__('Not allowed.', 'blank-desk-breaking-popup'), '', ['response' => 403]);
    check_admin_referer('bd_popup_save_settings', 'bd_popup_nonce');
    $desk = isset($_POST['desk']) ? sanitize_key(wp_unslash((string)$_POST['desk'])) : '';
    $input = [
        'enabled' => !empty($_POST['enabled']),
        'min_tier' => sanitize_key(wp_unslash((string)($_POST['min_tier'] ?? 'breaking'))),
        'cooldown_minutes' => sanitize_text_field(wp_unslash((string)($_POST['cooldown_minutes'] ?? '15'))),
        'quiet_start' => sanitize_text_field(wp_unslash((string)($_POST['quiet_start'] ?? ''))),
        'quiet_end' => sanitize_text_field(wp_unslash((string)($_POST['quiet_end'] ?? ''))),
        'expiry_minutes' => sanitize_text_field(wp_unslash((string)($_POST['expiry_minutes'] ?? '240'))),
        'max_per_session' => sanitize_text_field(wp_unslash((string)($_POST['max_per_session'] ?? '3'))),
        'auto_approve_level_a_breaking' => !empty($_POST['auto_approve_level_a_breaking']),
    ];
    $out = bd_popup_save_settings($desk, $input, get_current_user_id(), 'admin');
    $ret = ['page' => 'bd-popup-rules'];
    if ($desk !== '') $ret['desk'] = $desk;
    if (is_wp_error($out)) {
        bd_popup_admin_error($out->get_error_message());
        bd_popup_admin_redirect('bd-popup-rules', $desk !== '' ? ['desk' => $desk] : []);
    }
    bd_popup_admin_redirect('bd-popup-rules', array_merge($desk !== '' ? ['desk' => $desk] : [], ['bd_popup_msg' => 'saved']));
}

// ---------------------------------------------------------------------------
// Queue screen
// ---------------------------------------------------------------------------

function bd_popup_admin_queue(): void {
    if (!current_user_can('edit_posts')) wp_die(esc_html__('Not allowed.', 'blank-desk-breaking-popup'), '', ['response' => 403]);
    $canApprove = bd_popup_can_approve();
    $counts = bd_popup_counts();
    $pending = bd_popup_list(['pending_only' => true, 'limit' => 100]);
    $approved = bd_popup_list(['state' => 'approved', 'limit' => 100]);
    bd_popup_admin_open('Popup Queue', 'Approve or reject popup requests. An approved popup shows on the desk page and its articles until its expiry time.');

    echo '<div class="bd-bp-cards">';
    foreach ([
        'pending' => 'Pending',
        'approved' => 'Approved',
        'rejected' => 'Rejected',
        'cancelled' => 'Cancelled',
        'expired' => 'Expired',
    ] as $key => $label) {
        echo '<div class="bd-bp-card"><span class="bd-bp-card-label">' . esc_html($label) . '</span><span class="bd-bp-card-value">' . esc_html((string)(int)($counts[$key] ?? 0)) . '</span></div>';
    }
    echo '</div>';

    echo '<h2>Pending requests</h2>';
    if ($pending === []) {
        echo '<p>No popup requests are waiting for approval.</p>';
    } else {
        echo '<table class="widefat striped bd-bp-table"><thead><tr><th>Story</th><th>Requested</th><th>Note</th><th>Decision</th></tr></thead><tbody>';
        foreach ($pending as $row) {
            echo '<tr>';
            echo '<td>' . bd_popup_admin_story_cell($row) . '</td>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in helper.
            $reqBy = bd_popup_admin_user_name((int)$row['requested_by']);
            echo '<td>' . esc_html($reqBy) . '<br><span class="description">' . esc_html((string)$row['created_at']) . ' UTC · ' . esc_html((string)$row['requested_source']) . '</span></td>';
            echo '<td>' . ((string)$row['requested_note'] !== '' ? esc_html((string)$row['requested_note']) : '—') . '</td>';
            echo '<td>';
            if ($canApprove) {
                $defaultExpiry = gmdate('Y-m-d\TH:i', time() + ((int)bd_popup_settings((string)$row['desk'])['expiry_minutes'] * 60));
                echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '" class="bd-bp-decision-form">';
                echo '<input type="hidden" name="action" value="bd_popup_decision">';
                echo '<input type="hidden" name="popup_id" value="' . esc_attr((string)(int)$row['id']) . '">';
                wp_nonce_field('bd_popup_decision', 'bd_popup_nonce');
                echo '<p><label>Expiry (UTC)<br><input type="datetime-local" name="bd_popup_expires_at" value="' . esc_attr($defaultExpiry) . '"></label></p>';
                echo '<p><label>Note<br><input type="text" name="bd_popup_note" class="regular-text" maxlength="200"></label></p>';
                echo '<p><button type="submit" name="bd_popup_decision" value="approve" class="button button-primary">Approve</button> ';
                echo '<button type="submit" name="bd_popup_decision" value="reject" class="button">Reject</button></p>';
                echo '</form>';
            } else {
                echo '<span class="description">Waiting for an editor.</span>';
            }
            echo '</td></tr>';
        }
        echo '</tbody></table>';
    }

    echo '<h2>Approved and live</h2>';
    if ($approved === []) {
        echo '<p>No approved popups are live right now.</p>';
    } else {
        echo '<table class="widefat striped bd-bp-table"><thead><tr><th>Story</th><th>Reviewed</th><th>Expiry (UTC)</th><th>Reader activity</th><th>Action</th></tr></thead><tbody>';
        foreach ($approved as $row) {
            echo '<tr>';
            echo '<td>' . bd_popup_admin_story_cell($row) . '</td>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in helper.
            echo '<td>' . esc_html(bd_popup_admin_user_name((int)$row['reviewed_by'])) . '<br><span class="description">' . esc_html((string)($row['reviewed_at'] ?? '—')) . ' UTC</span></td>';
            echo '<td>' . esc_html((string)($row['expires_at'] ?? '—')) . '</td>';
            echo '<td>' . ((string)($row['shown_at'] ?? '') !== '' ? esc_html((string)$row['shown_at']) . ' UTC shown' : 'Not shown yet') . ((string)($row['dismissed_at'] ?? '') !== '' ? '<br>' . esc_html((string)$row['dismissed_at']) . ' UTC dismissed' : '') . '</td>';
            echo '<td>';
            if ($canApprove) {
                echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
                echo '<input type="hidden" name="action" value="bd_popup_cancel">';
                echo '<input type="hidden" name="popup_id" value="' . esc_attr((string)(int)$row['id']) . '">';
                echo '<input type="hidden" name="bd_popup_return" value="queue">';
                wp_nonce_field('bd_popup_cancel', 'bd_popup_nonce');
                echo '<button type="submit" class="button">Cancel</button></form>';
            }
            echo '</td></tr>';
        }
        echo '</tbody></table>';
    }
    bd_popup_admin_close();
}

// ---------------------------------------------------------------------------
// Rules screen
// ---------------------------------------------------------------------------

function bd_popup_admin_rules(): void {
    if (!bd_popup_can_manage()) wp_die(esc_html__('Not allowed.', 'blank-desk-breaking-popup'), '', ['response' => 403]);
    $desks = bd_popup_desks();
    $desk = isset($_GET['desk']) && is_string($_GET['desk']) ? sanitize_key(wp_unslash($_GET['desk'])) : '';
    if ($desk !== '' && !isset($desks[$desk])) $desks[$desk] = Model::deskLabel($desk, []);
    $store = bd_popup_settings_store();
    $settings = bd_popup_settings($desk);
    $hasOverride = $desk !== '' && isset($store['desks'][$desk]);
    bd_popup_admin_open('Popup Rules', 'Per-desk popup rules. Global defaults apply to desks without their own rules.');
    echo '<form method="get" class="bd-bp-filter"><input type="hidden" name="page" value="bd-popup-rules">';
    echo '<label for="bd-bp-desk">Desk</label> <select id="bd-bp-desk" name="desk">';
    echo '<option value="">Global defaults</option>';
    foreach ($desks as $code => $label) {
        echo '<option value="' . esc_attr((string)$code) . '"' . selected($desk, (string)$code, false) . '>' . esc_html((string)$label . ' (' . (string)$code . ')') . '</option>';
    }
    echo '</select> <button type="submit" class="button">Show rules</button></form>';
    if ($desk !== '') {
        echo '<p class="description">' . esc_html($hasOverride ? 'This desk has its own rules.' : 'This desk uses the global defaults until you save its own rules.') . '</p>';
    }
    echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '" class="bd-bp-rules-form">';
    echo '<input type="hidden" name="action" value="bd_popup_save_settings">';
    echo '<input type="hidden" name="desk" value="' . esc_attr($desk) . '">';
    wp_nonce_field('bd_popup_save_settings', 'bd_popup_nonce');
    echo '<table class="form-table" role="presentation"><tbody>';
    echo '<tr><th scope="row">Popup</th><td><label><input type="checkbox" name="enabled" value="1"' . checked(!empty($settings['enabled']), true, false) . '> Show popups on this desk</label></td></tr>';
    echo '<tr><th scope="row"><label for="bd-bp-min-tier">Minimum tier</label></th><td><select id="bd-bp-min-tier" name="min_tier">';
    foreach (Model::tiers() as $key => $label) {
        echo '<option value="' . esc_attr($key) . '"' . selected((string)$settings['min_tier'], $key, false) . '>' . esc_html($label) . '</option>';
    }
    echo '</select><p class="description">A story below this importance tier cannot request a popup. Without Story Importance, a request uses its given tier or breaking.</p></td></tr>';
    echo '<tr><th scope="row"><label for="bd-bp-cooldown">Cooldown (minutes)</label></th><td><input id="bd-bp-cooldown" type="number" min="0" max="1440" name="cooldown_minutes" value="' . esc_attr((string)(int)$settings['cooldown_minutes']) . '"><p class="description">Minimum time between popups on one device for this desk.</p></td></tr>';
    echo '<tr><th scope="row"><label for="bd-bp-quiet-start">Quiet hours</label></th><td><input id="bd-bp-quiet-start" type="text" name="quiet_start" placeholder="23:00" value="' . esc_attr((string)$settings['quiet_start']) . '"> to <input type="text" name="quiet_end" placeholder="07:00" aria-label="Quiet hours end" value="' . esc_attr((string)$settings['quiet_end']) . '"><p class="description">Site time, 24-hour HH:MM. Leave both empty to turn quiet hours off.</p></td></tr>';
    echo '<tr><th scope="row"><label for="bd-bp-expiry">Expiry (minutes)</label></th><td><input id="bd-bp-expiry" type="number" min="1" max="43200" name="expiry_minutes" value="' . esc_attr((string)(int)$settings['expiry_minutes']) . '"><p class="description">Default time from approval until the popup expires. An editor can set another expiry for each request.</p></td></tr>';
    echo '<tr><th scope="row"><label for="bd-bp-max-session">Max popups per session</label></th><td><input id="bd-bp-max-session" type="number" min="1" max="50" name="max_per_session" value="' . esc_attr((string)(int)$settings['max_per_session']) . '"></td></tr>';
    echo '<tr><th scope="row">Level A auto-approval</th><td><label><input type="checkbox" name="auto_approve_level_a_breaking" value="1"' . checked(!empty($settings['auto_approve_level_a_breaking']), true, false) . '> Show level A requests at once when the tier is breaking</label><p class="description">Off by default. All other requests wait in the editor queue.</p></td></tr>';
    echo '</tbody></table>';
    submit_button('Save rules');
    echo '</form>';

    echo '<h2>Preview</h2>';
    $previewStory = 0;
    $q = get_posts([
        'post_type' => ['bd_story', 'post'],
        'post_status' => 'publish',
        'posts_per_page' => 1,
        'orderby' => 'date',
        'order' => 'DESC',
        'fields' => 'ids',
        'meta_query' => $desk !== '' ? [['key' => 'bd_edition', 'value' => $desk]] : [],
    ]);
    if ($q !== []) $previewStory = (int)$q[0];
    if ($previewStory > 0) {
        $preview = bd_popup_preview_payload($previewStory, $desk !== '' ? ['desk' => $desk] : []);
        if (!is_wp_error($preview)) {
            echo '<p class="description">Preview uses the active theme colours and fonts on the front end. This sample is static.</p>';
            echo '<div class="bd-bp-preview-wrap">' . $preview['html'] . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in bd_popup_preview_payload().
        }
    } else {
        echo '<p>No published story is available for a preview.</p>';
    }
    bd_popup_admin_close();
}

// ---------------------------------------------------------------------------
// History screen
// ---------------------------------------------------------------------------

function bd_popup_admin_history(): void {
    if (!current_user_can('edit_posts')) wp_die(esc_html__('Not allowed.', 'blank-desk-breaking-popup'), '', ['response' => 403]);
    $state = isset($_GET['state']) && is_string($_GET['state']) ? sanitize_key(wp_unslash($_GET['state'])) : '';
    if ($state !== '' && !Model::validState($state)) $state = '';
    $desk = isset($_GET['desk']) && is_string($_GET['desk']) ? sanitize_key(wp_unslash($_GET['desk'])) : '';
    $args = ['history_only' => true, 'limit' => 100];
    if ($state !== '') $args['state'] = $state;
    if ($desk !== '') $args['desk'] = $desk;
    $rows = bd_popup_list($args);
    $canApprove = bd_popup_can_approve();
    bd_popup_admin_open('Popup History', 'Every request that has been approved, rejected, cancelled or expired.');
    echo '<form method="get" class="bd-bp-filter"><input type="hidden" name="page" value="bd-popup-history">';
    echo '<label for="bd-bp-history-state">State</label> <select id="bd-bp-history-state" name="state"><option value="">All processed</option>';
    foreach (Model::states() as $key => $label) {
        if ($key === 'pending') continue;
        echo '<option value="' . esc_attr($key) . '"' . selected($state, $key, false) . '>' . esc_html($label) . '</option>';
    }
    echo '</select> <label for="bd-bp-history-desk">Desk</label> <input id="bd-bp-history-desk" type="text" name="desk" value="' . esc_attr($desk) . '" placeholder="rome">';
    echo ' <button type="submit" class="button">Filter</button></form>';
    if ($rows === []) {
        echo '<p>No popup history yet.</p>';
    } else {
        echo '<table class="widefat striped bd-bp-table"><thead><tr><th>Story</th><th>State</th><th>Requested</th><th>Reviewed</th><th>Expiry (UTC)</th><th>Reader activity</th><th>Action</th></tr></thead><tbody>';
        foreach ($rows as $row) {
            echo '<tr>';
            echo '<td>' . bd_popup_admin_story_cell($row) . '</td>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in helper.
            echo '<td><span class="bd-bp-badge bd-bp-badge--' . esc_attr((string)$row['state']) . '">' . esc_html((string)$row['state_label']) . '</span></td>';
            echo '<td>' . esc_html(bd_popup_admin_user_name((int)$row['requested_by'])) . '<br><span class="description">' . esc_html((string)$row['created_at']) . ' UTC · ' . esc_html((string)$row['requested_source']) . '</span></td>';
            echo '<td>' . ((int)$row['reviewed_by'] > 0 ? esc_html(bd_popup_admin_user_name((int)$row['reviewed_by'])) . '<br><span class="description">' . esc_html((string)($row['reviewed_at'] ?? '—')) . ' UTC</span>' : '—');
            if ((string)$row['review_note'] !== '') echo '<br><span class="description">' . esc_html((string)$row['review_note']) . '</span>';
            echo '</td>';
            echo '<td>' . esc_html((string)($row['expires_at'] ?? '—')) . '</td>';
            echo '<td>' . ((string)($row['shown_at'] ?? '') !== '' ? esc_html((string)$row['shown_at']) . ' UTC shown' : '—');
            if ((string)($row['dismissed_at'] ?? '') !== '') echo '<br>' . esc_html((string)$row['dismissed_at']) . ' UTC dismissed';
            echo '</td>';
            echo '<td>';
            if ($canApprove && (string)$row['state'] === 'approved') {
                echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
                echo '<input type="hidden" name="action" value="bd_popup_cancel">';
                echo '<input type="hidden" name="popup_id" value="' . esc_attr((string)(int)$row['id']) . '">';
                echo '<input type="hidden" name="bd_popup_return" value="history">';
                wp_nonce_field('bd_popup_cancel', 'bd_popup_nonce');
                echo '<button type="submit" class="button">Cancel</button></form>';
            } else {
                echo '—';
            }
            echo '</td></tr>';
        }
        echo '</tbody></table>';
    }
    bd_popup_admin_close();
}
