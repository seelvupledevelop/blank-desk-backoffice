<?php
/**
 * Live checks: membership wall (PLAN-003).
 * Run inside the stack (the repo tests folder is mounted at /bd-tests):
 *   wp eval-file /bd-tests/live-wall.php --allow-root
 * The copy per access level, the gate rule, the shortcode, and escaped output.
 */
if (!defined('ABSPATH')) { require_once dirname(__DIR__, 3) . '/wp-load.php'; }

global $wpdb;
$GLOBALS['w_ok'] = 0;
$GLOBALS['w_fail'] = 0;
function wcheck(string $name, bool $pass, string $detail = ''): void {
    if ($pass) { $GLOBALS['w_ok']++; echo "PASS $name\n"; }
    else { $GLOBALS['w_fail']++; echo "FAIL $name $detail\n"; }
}

wcheck('wall-functions-present', function_exists('bd_wall_copy') && function_exists('bd_wall_gated'));

$story = (int) $wpdb->get_var("SELECT ID FROM {$wpdb->posts} WHERE post_type='bd_story' ORDER BY ID ASC LIMIT 1");
wcheck('wall-has-a-story', $story > 0, 'story=' . $story);

// Copy: everyone below paid sees a prompt, paid and staff see none.
wcheck('wall-copy-anonymous', bd_wall_copy('anonymous') !== '');
wcheck('wall-copy-free', bd_wall_copy('free') !== '');
wcheck('wall-copy-expired', bd_wall_copy('expired') !== '');
wcheck('wall-copy-paid-empty', bd_wall_copy('paid') === '');
wcheck('wall-copy-staff-empty', bd_wall_copy('staff') === '');

// Gate: only paid and staff get through.
wcheck('wall-gated-anonymous', bd_wall_gated($story, 'anonymous') === true);
wcheck('wall-gated-free', bd_wall_gated($story, 'free') === true);
wcheck('wall-gated-paid', bd_wall_gated($story, 'paid') === false);
wcheck('wall-gated-staff', bd_wall_gated($story, 'staff') === false);

// Shortcode: one paragraph for an anonymous reader, nothing for a paid one.
$oldCopy = get_option('bd_wall_copy');
$marker = 'Wall probe ' . time();
update_option('bd_wall_copy', $marker, false);
wp_set_current_user(0);
$anon = do_shortcode('[bd_wall]');
wcheck('wall-shortcode-anonymous', str_contains($anon, 'data-bd-wall="1"') && str_contains($anon, $marker), $anon);

$paid = (int) wp_insert_user(['user_login' => 'wall.probe.' . time(), 'user_email' => 'wall.' . time() . '@example.invalid', 'user_pass' => wp_generate_password(24, true, true), 'role' => 'subscriber']);
update_user_meta($paid, 'bd_plan', 'digital');
update_user_meta($paid, 'bd_subscription_status', 'active');
wp_set_current_user($paid);
$paidHtml = do_shortcode('[bd_wall]');
wcheck('wall-shortcode-paid-empty', $paidHtml === '', $paidHtml);

// Escaped: a copy with a tag must not print as markup.
update_option('bd_wall_copy', '<script>alert(1)</script>', false);
wp_set_current_user(0);
$esc = do_shortcode('[bd_wall]');
wcheck('wall-shortcode-escaped', str_contains($esc, '&lt;script&gt;') && !str_contains($esc, '<script>'), $esc);

// Restore what the site had.
if ($oldCopy === false) delete_option('bd_wall_copy'); else update_option('bd_wall_copy', $oldCopy, false);
wp_set_current_user(0);
if ($paid > 0) wp_delete_user($paid);

echo "\n" . $GLOBALS['w_ok'] . ' passed, ' . $GLOBALS['w_fail'] . " failed\n";
if ($GLOBALS['w_fail'] > 0) exit(1);
