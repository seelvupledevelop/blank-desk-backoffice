<?php
/**
 * Plugin Name: Blank Desk Newsdesk
 * Description: Multi-desk local-news pipeline: MariaDB job queue with atomic claims, stage workers (collect, rewrite, publish), fixture and RSS sources, a configurable AI provider with a deterministic local stub, daily quota with shortfall log, per-desk publish locks and WP-CLI entry points.
 * Version: 0.1.0
 * Requires at least: 6.5
 * Requires PHP: 8.2
 * Author: Eclectic Edition
 * License: GPL-2.0-or-later
 * Text Domain: blank-desk-newsdesk
 */
declare(strict_types=1);
defined('ABSPATH')||exit;

define('BD_NEWS_VERSION','0.1.0');
define('BD_NEWS_DB_VERSION','2');
define('BD_NEWS_QUOTA',20);

require_once __DIR__.'/includes/schema.php';
require_once __DIR__.'/includes/queue.php';
require_once __DIR__.'/includes/locks.php';
require_once __DIR__.'/includes/sources.php';
require_once __DIR__.'/includes/ai.php';
require_once __DIR__.'/includes/pipeline.php';
require_once __DIR__.'/includes/intake.php';
require_once __DIR__.'/includes/admin.php';
require_once __DIR__.'/includes/cli.php';
require_once __DIR__.'/includes/liveblog.php';
require_once __DIR__.'/includes/breaking.php';

add_action('plugins_loaded','bd_news_install',7);
register_activation_hook(__FILE__,'bd_news_install');

// Hermes / MCP command to trigger one desk for one day.
add_action('plugins_loaded', function (): void {
    if (!function_exists('bd_hermes_register_command')) return;
    bd_hermes_register_command('run-newsdesk', [
        'description' => 'Trigger one local news desk for one day: queue the collect job, run workers and return the summary.',
        'ability' => 'newsdesk:write', 'kind' => 'write', 'maps_to' => 'newsdesk',
        'schema' => ['type' => 'object', 'required' => ['desk'], 'properties' => [
            'desk' => ['type' => 'string'],
            'day' => ['type' => 'string', 'description' => 'YYYY-MM-DD. Empty means today UTC.'],
            'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 50],
            'concurrency' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 12],
            'dry_run' => ['type' => 'boolean'],
        ]],
        'handler' => function (array $args, int $uid): array|WP_Error {
            $desk = sanitize_key((string)($args['desk'] ?? ''));
            if ($desk === '' || bd_news_desk_config($desk) === null) return new WP_Error('bd_newsdesk_desk', 'Unknown desk', ['status' => 400]);
            $day = trim((string)($args['day'] ?? ''));
            if ($day === '') $day = gmdate('Y-m-d');
            if (!bd_news_valid_day($day)) return new WP_Error('bd_newsdesk_day', 'day must be YYYY-MM-DD', ['status' => 400]);
            $res = bd_news_run_desk([
                'desk' => $desk, 'day' => $day,
                'limit' => max(1, min(50, (int)($args['limit'] ?? 5))),
                'concurrency' => max(1, min(12, (int)($args['concurrency'] ?? 3))),
                'lease' => 30, 'backoff' => 0, 'timeout' => 60,
            ]);
            return ['ok' => true, 'result' => $res];
        },
    ]);
}, 20);
