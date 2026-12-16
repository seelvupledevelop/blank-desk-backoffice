<?php
/**
 * Plugin Name: Blank Desk JobDesk
 * Description: Traceable background jobs for scheduled publishing, bulk operations, notifications and provider work. Action Scheduler is the queue runner when installed; otherwise the real cron drains the queue. Blank Desk owns authorization, duplicate prevention, retries and the per-item outcome.
 * Version: 1.0.0
 * Requires at least: 6.5
 * Requires PHP: 8.2
 * Author: Eclectic Edition
 * License: GPL-2.0-or-later
 * Text Domain: blank-desk-scheduler
 */
declare(strict_types=1);
defined('ABSPATH')||exit;

define('BD_SCHED_VERSION','1.0.0');
define('BD_SCHED_FILE',__FILE__);

require_once __DIR__.'/includes/queue.php';
require_once __DIR__.'/includes/rest.php';
require_once __DIR__.'/includes/admin.php';

add_action('plugins_loaded','bd_sched_install',7);
register_activation_hook(__FILE__,'bd_sched_install');

// Hermes / MCP commands for job retry and cancel.
add_action('plugins_loaded', function (): void {
    if (!function_exists('bd_hermes_register_command')) return;
    bd_hermes_register_command('cancel-job', [
        'description' => 'Cancel one queued, running or failed background job item.',
        'ability' => 'jobs:write', 'kind' => 'write', 'maps_to' => 'jobs',
        'schema' => ['type' => 'object', 'required' => ['id'], 'properties' => [
            'id' => ['type' => 'integer', 'minimum' => 1],
            'dry_run' => ['type' => 'boolean'],
        ]],
        'handler' => function (array $args, int $uid): array|WP_Error {
            $out = bd_sched_cancel((int)($args['id'] ?? 0));
            if (isset($out['error'])) return new WP_Error('bd_sched_' . $out['error'], (string)$out['error'], ['status' => $out['error'] === 'not_found' ? 404 : 400]);
            return $out;
        },
    ]);
    bd_hermes_register_command('retry-job', [
        'description' => 'Retry one failed, refused or cancelled background job item.',
        'ability' => 'jobs:write', 'kind' => 'write', 'maps_to' => 'jobs',
        'schema' => ['type' => 'object', 'required' => ['id'], 'properties' => [
            'id' => ['type' => 'integer', 'minimum' => 1],
            'dry_run' => ['type' => 'boolean'],
        ]],
        'handler' => function (array $args, int $uid): array|WP_Error {
            $out = bd_sched_retry((int)($args['id'] ?? 0));
            if (isset($out['error'])) return new WP_Error('bd_sched_' . $out['error'], (string)$out['error'], ['status' => $out['error'] === 'not_found' ? 404 : 400]);
            return $out;
        },
    ]);
}, 20);
