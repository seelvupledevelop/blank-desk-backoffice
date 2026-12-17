<?php
/**
 * Plugin Name: Blank Desk Story Importance
 * Description: Stores one importance record per story: tier, score, category score, overall score, scope, reasons, evidence, popup flag and homepage weight. Gives editors a story edit box and Hermes/MCP commands.
 * Version: 1.1.0
 * Requires at least: 6.5
 * Requires PHP: 8.2
 * Author: Eclectic Edition
 * License: GPL-2.0-or-later
 * Text Domain: blank-desk-story-importance
 */
declare(strict_types=1);
defined('ABSPATH')||exit;

define('BD_IMPORTANCE_VERSION','1.1.0');
define('BD_IMPORTANCE_FILE',__FILE__);
define('BD_IMPORTANCE_DIR',plugin_dir_path(__FILE__));
define('BD_IMPORTANCE_URL',plugin_dir_url(__FILE__));

require_once __DIR__.'/src/Model.php';
require_once __DIR__.'/src/ScoreEngine.php';
require_once __DIR__.'/src/SlotEngine.php';
require_once __DIR__.'/includes/store.php';
require_once __DIR__.'/includes/scoring.php';
require_once __DIR__.'/includes/slots.php';
require_once __DIR__.'/includes/admin.php';
require_once __DIR__.'/includes/pins.php';
require_once __DIR__.'/includes/commands.php';

add_action('plugins_loaded','bd_importance_install',7);
add_action('plugins_loaded','bd_pin_install',8);
register_activation_hook(__FILE__,'bd_importance_install');
