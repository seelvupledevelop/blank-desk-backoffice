<?php
/**
 * Plugin Name: Blank Desk AI Desk
 * Description: WordPress side of Hermes AI workers: role registry, skill registry, task queue, human approval flow, policy check, append-only audit log and signed Hermes bridge.
 * Version: 1.0.0
 * Requires at least: 6.5
 * Requires PHP: 8.2
 * Author: Eclectic Edition
 * License: GPL-2.0-or-later
 * Text Domain: blank-desk-ai-desk
 */
declare(strict_types=1);
defined('ABSPATH')||exit;

define('BD_AI_DESK_VERSION','1.0.0');
define('BD_AI_DESK_FILE',__FILE__);
define('BD_AI_DESK_DIR',plugin_dir_path(__FILE__));
define('BD_AI_DESK_URL',plugin_dir_url(__FILE__));

require_once __DIR__.'/src/Policy.php';
require_once __DIR__.'/includes/store.php';
require_once __DIR__.'/includes/audit.php';
require_once __DIR__.'/includes/policy.php';
require_once __DIR__.'/includes/jobs.php';
require_once __DIR__.'/includes/bridge.php';
require_once __DIR__.'/includes/commands.php';
require_once __DIR__.'/includes/admin.php';

add_action('plugins_loaded','bd_ai_install',7);
register_activation_hook(__FILE__,'bd_ai_install');
