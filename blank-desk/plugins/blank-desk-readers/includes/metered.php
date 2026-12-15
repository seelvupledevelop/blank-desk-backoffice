<?php
/** Metered paywall: 6-10 free stories per reader per month, then the wall. */
declare(strict_types=1);
defined('ABSPATH') || exit;

function bd_metered_allowance(): int {
    $v = (int) get_option('bd_metered_allowance', 8);
    if ($v < 6) $v = 6;
    if ($v > 10) $v = 10;
    return $v;
}

function bd_metered_month(): string {
    return gmdate('Y-m');
}

function bd_metered_reads(int $uid): array {
    if ($uid <= 0) return [];
    $m = (string) get_user_meta($uid, 'bd_metered_month', true);
    if ($m !== bd_metered_month()) return [];
    $v = get_user_meta($uid, 'bd_metered_reads', true);
    if (!is_array($v)) return [];
    $out = [];
    foreach ($v as $id) { $id = (int) $id; if ($id > 0 && !in_array($id, $out, true)) $out[] = $id; }
    return $out;
}

function bd_metered_reset_if_new_month(int $uid): void {
    if ($uid <= 0) return;
    $m = (string) get_user_meta($uid, 'bd_metered_month', true);
    if ($m !== bd_metered_month()) {
        delete_user_meta($uid, 'bd_metered_reads');
        update_user_meta($uid, 'bd_metered_month', bd_metered_month());
    }
}

function bd_metered_can_read(int $uid, int $storyId): bool {
    if ($uid <= 0) return true; // anonymous and crawlers get the free reads
    if (bd_is_paid($uid)) return true;
    $access = bd_reader_access($uid);
    if (($access['access'] ?? '') === 'staff') return true;
    bd_metered_reset_if_new_month($uid);
    $reads = bd_metered_reads($uid);
    if (in_array($storyId, $reads, true)) return true;
    return count($reads) < bd_metered_allowance();
}

function bd_metered_record(int $uid, int $storyId): void {
    if ($uid <= 0 || $storyId <= 0) return;
    if (bd_is_paid($uid)) return;
    $access = bd_reader_access($uid);
    if (($access['access'] ?? '') === 'staff') return;
    bd_metered_reset_if_new_month($uid);
    $reads = bd_metered_reads($uid);
    if (in_array($storyId, $reads, true)) return;
    if (count($reads) >= bd_metered_allowance()) return;
    $reads[] = $storyId;
    update_user_meta($uid, 'bd_metered_reads', $reads);
    update_user_meta($uid, 'bd_metered_month', bd_metered_month());
}

function bd_metered_status(int $storyId): bool {
    return (string) get_post_meta($storyId, 'bd_paywall_status', true) === 'metered';
}

// Admin save handler for the allowance.
add_action('admin_post_bd_metered_save', function (): void {
    if (!current_user_can('manage_options')) wp_die('Denied', 403);
    check_admin_referer('bd_metered_save');
    $v = (int) ($_POST['bd_metered_allowance'] ?? 8);
    if ($v < 6) $v = 6;
    if ($v > 10) $v = 10;
    update_option('bd_metered_allowance', $v);
    wp_safe_redirect(admin_url('admin.php?page=bd-readers&bd_msg=metered_saved'));
    exit;
});

// Default option.
add_action('init', function (): void {
    if (get_option('bd_metered_allowance') === false) add_option('bd_metered_allowance', 8);
    if (get_option('bd_wall_copy_metered') === false) add_option('bd_wall_copy_metered', 'You have used your free reads this month. Subscribe to keep reading.');
});