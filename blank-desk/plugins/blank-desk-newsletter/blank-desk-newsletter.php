<?php
/**
 * Plugin Name: Blank Desk Newsletter
 * Description: Three lists (Rome Italian, Rome English, Global), one editor for text and images, campaign facts, and Morning mail. Consent stays in the readers plugin: one home per fact.
 * Version: 1.0.0
 * Requires at least: 6.5
 * Requires PHP: 8.2
 * Author: Eclectic Edition
 * License: GPL-2.0-or-later
 * Text Domain: blank-desk-newsletter
 */
defined('ABSPATH')||exit;

define('BD_NEWSLETTER_VERSION','1.0.0');

require_once __DIR__.'/includes/lists.php';
require_once __DIR__.'/includes/campaigns.php';
require_once __DIR__.'/includes/editor.php';
require_once __DIR__.'/includes/ab.php';
require_once __DIR__.'/includes/rss.php';
require_once __DIR__.'/includes/rfc8058.php';
require_once __DIR__.'/includes/archive.php';
require_once __DIR__.'/includes/author-newsletters.php';

add_action('plugins_loaded','bd_nl_install',6);
register_activation_hook(__FILE__,'bd_nl_install');
