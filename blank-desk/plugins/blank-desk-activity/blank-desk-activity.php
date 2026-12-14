<?php
/**
 * Plugin Name: Blank Desk Activity
 * Description: One activity log for what people click and do: writers, editors, media, front page and future plugins. It does not replace the audit trail and does not store the same event twice.
 * Version: 1.0.0
 * Requires at least: 6.5
 * Requires PHP: 8.2
 * Author: Eclectic Edition
 * License: GPL-2.0-or-later
 * Text Domain: blank-desk-activity
 */
defined('ABSPATH')||exit;

define('BD_ACTIVITY_VERSION','1.0.0');

require_once __DIR__.'/includes/logger.php';
require_once __DIR__.'/includes/hooks.php';
require_once __DIR__.'/includes/register.php';

/** The table exists from the first load, so a hook can never write into nothing. */
add_action('plugins_loaded','bd_activity_install',6);
register_activation_hook(__FILE__,'bd_activity_install');
