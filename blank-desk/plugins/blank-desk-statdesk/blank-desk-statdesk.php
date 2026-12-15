<?php
/**
 * Plugin Name: Blank Desk StatDesk
 * Description: Global statistics and heatmap. Country-level visitor map, per-day table, edition dropdown, most used edition and language, most read article, and an hour-by-day heatmap. Counts only after statistics consent (blank-desk-consent gate). No IP, no user agent, no cookie id is stored. Country comes from a server-side lookup at view time.
 * Version: 1.0.0
 * Requires at least: 6.5
 * Requires PHP: 8.2
 * Author: Eclectic Edition
 * License: GPL-2.0-or-later
 * Text Domain: blank-desk-statdesk
 */
declare(strict_types=1);
defined('ABSPATH')||exit;

define('BD_STATDESK_VERSION','1.0.0');
define('BD_STATDESK_FILE',__FILE__);

require_once __DIR__.'/includes/geo.php';
require_once __DIR__.'/includes/gate.php';
require_once __DIR__.'/includes/rest.php';
require_once __DIR__.'/includes/admin.php';
require_once __DIR__.'/includes/analytics.php';
require_once __DIR__.'/includes/ltv.php';

add_action('plugins_loaded','bd_statdesk_install',7);
register_activation_hook(__FILE__,'bd_statdesk_install');
