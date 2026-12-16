<?php
/**
 * Plugin Name: Blank Desk Anti-Spam
 * Description: Automatic comment and contact form spam protection. A local self-learning classifier, spam quarantine, blocklists and zero-configuration setup. No API key and no cloud service.
 * Version: 1.0.0
 * Requires at least: 6.5
 * Requires PHP: 8.2
 * Author: Eclectic Edition
 * License: GPL-2.0-or-later
 * Text Domain: blank-desk-antispam
 */
declare(strict_types=1);
defined('ABSPATH')||exit;

define('BD_SPAM_VERSION','1.0.0');
define('BD_SPAM_SEED_VERSION',1);
define('BD_SPAM_FILE',__FILE__);
define('BD_SPAM_DIR',plugin_dir_path(__FILE__));

require_once __DIR__.'/includes/schema.php';
require_once __DIR__.'/includes/rules.php';
require_once __DIR__.'/includes/model.php';
require_once __DIR__.'/includes/classifier.php';
require_once __DIR__.'/includes/engine.php';
require_once __DIR__.'/includes/integrations.php';
require_once __DIR__.'/includes/rest.php';
require_once __DIR__.'/includes/admin.php';

register_activation_hook(__FILE__,'bd_spam_install');
add_action('plugins_loaded','bd_spam_maybe_upgrade',5);
add_action('plugins_loaded','bd_spam_register_integrations',10);
if(defined('WP_CLI')&&WP_CLI) require_once __DIR__.'/includes/cli.php';
