<?php
// Membership wall (PLAN-003). Plugins own rendering; no theme rule.
defined('ABSPATH') || exit;

// Wall copy by access level.
function bd_wall_copy(string $access = 'anonymous'): string {
    if ($access === 'anonymous') return (string) get_option('bd_wall_copy', 'Subscribe to read the full story.');
    if ($access === 'free' || $access === 'expired') return (string) get_option('bd_wall_copy_free', 'Subscribe to read the full story.');
    return '';
}

// Whether a story is gated for the given access level.
function bd_wall_gated(int $post_id, string $access): bool {
    if ($access === 'staff' || $access === 'paid') return false;
    return (bool) get_post_meta($post_id, 'bd_gated', true) || true; // default gated for non-paid
}

// Shortcode: [bd_wall] renders the wall prompt for anonymous readers.
add_shortcode('bd_wall', function ($atts) {
    $a = bd_reader_access(get_current_user_id());
    $uid = (int) get_current_user_id();
    if ($uid > 0 && ($a['access'] ?? '') === 'paid' && function_exists('bd_email_verified') && !bd_email_verified($uid)) {
        $a = ['access' => 'free', 'plan' => (string) ($a['plan'] ?? 'free')];
    }
    $copy = bd_wall_copy((string) $a['access']);
    if ($copy === '') return '';
    return '<p class="bd-wall" data-bd-wall="1">' . esc_html($copy) . '</p>';
});

// Admin option defaults.
add_action('init', function () {
    if (get_option('bd_wall_copy') === false) add_option('bd_wall_copy', 'Subscribe to read the full story.');
    if (get_option('bd_wall_copy_free') === false) add_option('bd_wall_copy_free', 'Subscribe to read the full story.');
});
