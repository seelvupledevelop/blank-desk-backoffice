<?php
/**
 * Plugin Name: Blank Desk Presentations
 * Description: Front-page plans, leads, carousel order, grids, quote styles, drop caps, image placement and animation presets. Stores structured settings; the theme renders them.
 * Version: 1.0.0
 * Requires at least: 6.5
 * Requires PHP: 8.2
 * Author: Eclectic Edition
 * Text Domain: blank-desk-presentations
 */
declare(strict_types=1);
defined('ABSPATH')||exit;

define('BD_PRES_VERSION','1.0.0');
require_once __DIR__.'/includes/store.php';
require_once __DIR__.'/includes/rest.php';
require_once __DIR__.'/includes/admin.php';

// Same as the scheduler: create or repair the table on every load, so a site that already has the
// plugin active (row missing, or option lost) heals itself instead of failing tables-check.
add_action('plugins_loaded','bd_pres_install',7);
register_activation_hook(__FILE__,function(){ bd_pres_install(); });
