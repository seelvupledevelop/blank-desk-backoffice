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
