<?php
/**
 * Plugin Name: Blank Desk Ad & Tracker Notice
 * Description: Checks if the Advert block and the statistics tracker are enabled on this site, and warns readers with a floating notice that matches the site theme.
 * Version: 1.2.0
 * Requires at least: 6.5
 * Requires PHP: 8.2
 * Author: Eclectic Edition
 * License: GPL-2.0-or-later
 * Text Domain: blank-desk-ad-tracker-notice
 */
declare(strict_types=1);
defined('ABSPATH')||exit;

define('BD_ATN_VERSION','1.2.0');
define('BD_ATN_FILE',__FILE__);
define('BD_ATN_DIR',plugin_dir_path(__FILE__));
define('BD_ATN_URL',plugin_dir_url(__FILE__));

require_once __DIR__.'/includes/detect.php';
require_once __DIR__.'/includes/notice.php';
require_once __DIR__.'/includes/admin.php';
