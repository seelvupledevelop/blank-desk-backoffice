<?php
/**
 * Plugin Name: Blank Desk Breaking Popup
 * Description: Bottom-right breaking news popup with an editor approval queue, per-desk rules, history, Hermes/MCP commands and events. Works alone with a story ID.
 * Version: 1.0.0
 * Requires at least: 6.5
 * Requires PHP: 8.2
 * Author: Eclectic Edition
 * License: GPL-2.0-or-later
 * Text Domain: blank-desk-breaking-popup
 */
declare(strict_types=1);
defined('ABSPATH')||exit;

define('BD_POPUP_VERSION','1.0.0');
define('BD_POPUP_FILE',__FILE__);
define('BD_POPUP_DIR',plugin_dir_path(__FILE__));
define('BD_POPUP_URL',plugin_dir_url(__FILE__));

require_once __DIR__.'/src/Model.php';
require_once __DIR__.'/includes/store.php';
require_once __DIR__.'/includes/front.php';
require_once __DIR__.'/includes/rest.php';
require_once __DIR__.'/includes/admin.php';
require_once __DIR__.'/includes/commands.php';

add_action('plugins_loaded','bd_popup_install',7);
register_activation_hook(__FILE__,'bd_popup_install');
