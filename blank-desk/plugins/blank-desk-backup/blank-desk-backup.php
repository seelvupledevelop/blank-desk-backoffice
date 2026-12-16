<?php
/**
 * Plugin Name: Blank Desk Backup
 * Description: Full backup and restore for a Blank Desk WordPress site. Backs up database, media, plugins, theme and config with a checksummed manifest. Scheduled backups with retention. Restore lists missing plugins and never installs them. Works alongside UpdraftPlus.
 * Version: 1.0.0
 * Requires at least: 6.5
 * Requires PHP: 8.2
 * Author: Eclectic Edition
 * License: GPL-2.0-or-later
 * Text Domain: blank-desk-backup
 */
declare(strict_types=1);
defined('ABSPATH')||exit;

define('BD_BACKUP_VERSION','1.0.0');
define('BD_BACKUP_TABLE','bd_backups');

require_once __DIR__.'/includes/backup.php';
require_once __DIR__.'/includes/admin.php';
require_once __DIR__.'/includes/cli.php';

add_action('plugins_loaded','bd_backup_install',6);
register_activation_hook(__FILE__,'bd_backup_install');
register_activation_hook(__FILE__,'bd_backup_schedule_register');
register_deactivation_hook(__FILE__,'bd_backup_schedule_unregister');

// Hermes / MCP command to trigger a backup. Safe mode: pass confirm=true.
add_action('plugins_loaded', function (): void {
    if (!function_exists('bd_hermes_register_command')) return;
    bd_hermes_register_command('trigger-backup', [
        'description' => 'Create one site backup now. Safe mode: pass confirm=true. Supports dry_run=true.',
        'ability' => 'backup:write', 'kind' => 'destructive', 'maps_to' => 'backups',
        'schema' => ['type' => 'object', 'properties' => [
            'kind' => ['type' => 'string', 'enum' => ['manual', 'daily', 'weekly']],
            'confirm' => ['type' => 'boolean'],
            'dry_run' => ['type' => 'boolean'],
        ]],
        'handler' => function (array $args, int $uid): array|WP_Error {
            $kind = (string)($args['kind'] ?? 'manual');
            if (!in_array($kind, ['manual', 'daily', 'weekly'], true)) $kind = 'manual';
            $out = bd_backup_create($kind);
            if (isset($out['error'])) return new WP_Error('bd_backup_' . $out['error'], (string)$out['error'], ['status' => $out['error'] === 'denied' ? 403 : 500]);
            return $out;
        },
    ]);
}, 20);
