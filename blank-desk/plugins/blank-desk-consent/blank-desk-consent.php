<?php
/**
 * Plugin Name: Blank Desk Consent
 * Description: Cookie and consent management. Functional, statistics, ads and third-party media categories with script gating, so ad and media scripts load only after consent. A banner alone is not the product: scripts stay out until the choice is saved.
 * Version: 1.0.0
 * Requires at least: 6.5
 * Requires PHP: 8.2
 * Author: Eclectic Edition
 * License: GPL-2.0-or-later
 * Text Domain: blank-desk-consent
 */
declare(strict_types=1);
defined('ABSPATH')||exit;

define('BD_CONSENT_VERSION','1.0.0');

require_once __DIR__.'/includes/choice.php';
require_once __DIR__.'/includes/banner.php';
require_once __DIR__.'/includes/gate.php';
require_once __DIR__.'/includes/admin.php';

add_action('plugins_loaded','bd_consent_install',6);
register_activation_hook(__FILE__,'bd_consent_install');
