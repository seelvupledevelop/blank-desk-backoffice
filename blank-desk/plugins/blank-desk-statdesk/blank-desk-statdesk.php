<?php
/**
 * Plugin Name: Blank Desk StatDesk
 * Description: Global statistics and heatmap. Country-level visitor map, per-day table, edition dropdown, most used edition and language, most read article, and an hour-by-day heatmap. Counts only after statistics consent (blank-desk-consent gate). No IP, no user agent, no cookie id is stored. Country comes from a server-side lookup at view time.
 * Version: 1.0.0
 * Requires at least: 6.5
 * Requires PHP: 8.2
 * Author: Eclectic Edition
 * License: GPL-2.0-or-later
 * Text Domain: blank-desk-statdesk
 */
declare(strict_types=1);
defined('ABSPATH')||exit;

define('BD_STATDESK_VERSION','1.0.0');
define('BD_STATDESK_FILE',__FILE__);

require_once __DIR__.'/includes/geo.php';
require_once __DIR__.'/includes/gate.php';
require_once __DIR__.'/includes/rest.php';
require_once __DIR__.'/includes/admin.php';
require_once __DIR__.'/includes/analytics.php';
require_once __DIR__.'/includes/ltv.php';

add_action('plugins_loaded','bd_statdesk_install',7);
register_activation_hook(__FILE__,'bd_statdesk_install');

// Hermes / MCP command to refresh the StatDesk summary cache.
add_action('plugins_loaded', function (): void {
    if (!function_exists('bd_hermes_register_command')) return;
    bd_hermes_register_command('statdesk-refresh', [
        'description' => 'Recompute the StatDesk totals for the last 30 days and save the summary cache.',
        'ability' => 'stats:write', 'kind' => 'write', 'maps_to' => 'stats',
        'schema' => ['type' => 'object', 'properties' => [
            'days' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 365],
            'dry_run' => ['type' => 'boolean'],
        ]],
        'handler' => function (array $args, int $uid): array {
            bd_statdesk_install();
            $days = max(1, min(365, (int)($args['days'] ?? 30)));
            $to = current_time('Y-m-d');
            $from = gmdate('Y-m-d', strtotime($to . ' 00:00:00 UTC') - ($days - 1) * 86400);
            $totals = bd_statdesk_totals($from, $to);
            $cache = [
                'from' => $from, 'to' => $to, 'total' => (int)$totals['total'],
                'countries' => count((array)$totals['countries']),
                'desks' => count((array)$totals['desks']),
                'languages' => count((array)$totals['languages']),
                'generated_at' => current_time('mysql'),
            ];
            update_option('bd_statdesk_cache', $cache, false);
            return ['ok' => true, 'refreshed' => $cache];
        },
    ]);
}, 20);
