<?php
/**
 * Plugin Name: Blank Desk Presentations
 * Description: Front-page plans, leads, carousel order, grids, quote styles, drop caps, image placement and animation presets. Stores structured settings; the theme renders them.
 * Version: 1.0.0
 * Requires at least: 6.5
 * Requires PHP: 8.2
 * Author: Eclectic Edition
 * Text Domain: blank-desk-presentations
 */
declare(strict_types=1);
defined('ABSPATH')||exit;

define('BD_PRES_VERSION','1.0.0');
require_once __DIR__.'/includes/store.php';
require_once __DIR__.'/includes/rest.php';
require_once __DIR__.'/includes/admin.php';

// Same as the scheduler: create or repair the table on every load, so a site that already has the
// plugin active (row missing, or option lost) heals itself instead of failing tables-check.
add_action('plugins_loaded','bd_pres_install',7);
register_activation_hook(__FILE__,function(){ bd_pres_install(); });

// Hermes / MCP command to save presentation settings.
add_action('plugins_loaded', function (): void {
    if (!function_exists('bd_hermes_register_command')) return;
    bd_hermes_register_command('save-presentation', [
        'description' => 'Save presentation settings for one edition and language.',
        'ability' => 'presentations:write', 'kind' => 'write', 'maps_to' => 'presentations',
        'schema' => ['type' => 'object', 'required' => ['edition', 'language', 'settings'], 'properties' => [
            'edition' => ['type' => 'string'],
            'language' => ['type' => 'string'],
            'settings' => ['type' => 'object'],
            'dry_run' => ['type' => 'boolean'],
        ]],
        'handler' => function (array $args, int $uid): array|WP_Error {
            $out = bd_pres_save((string)($args['edition'] ?? ''), (string)($args['language'] ?? ''), (array)($args['settings'] ?? []), $uid);
            if (isset($out['error'])) return new WP_Error('bd_pres_' . $out['error'], (string)$out['error'], ['status' => 400]);
            return ['ok' => true, 'presentation' => $out];
        },
    ]);
}, 20);
