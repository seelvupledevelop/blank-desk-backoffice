<?php
/**
 * Plugin Name: Blank Desk Users
 * Description: One log for login and auth events: attempt, success, failure, logout and password reset. Minimal data, no passwords, no plain text address.
 * Version: 1.0.0
 * Requires at least: 6.5
 * Requires PHP: 8.2
 * Author: Eclectic Edition
 * License: GPL-2.0-or-later
 * Text Domain: blank-desk-users
 */
defined('ABSPATH')||exit;

define('BD_USERS_VERSION','1.0.0');

require_once __DIR__.'/includes/login-log.php';
require_once __DIR__.'/includes/register.php';

add_action('plugins_loaded','bd_users_install',6);
register_activation_hook(__FILE__,'bd_users_install');
