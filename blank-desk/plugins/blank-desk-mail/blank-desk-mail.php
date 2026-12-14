<?php
/**
 * Plugin Name: Blank Desk Mail
 * Description: Transactional email delivery. Verification, password reset and account mail go through one stream with its own From address, its own log and its own queue. Newsletter mail stays with the newsletter plugin and uses the newsletter stream. Recommended delivery engine: FluentSMTP (free logs and failover). Works without it through WordPress wp_mail and PHPMailer SMTP settings.
 * Version: 1.0.0
 * Requires at least: 6.5
 * Requires PHP: 8.2
 * Author: Eclectic Edition
 * License: GPL-2.0-or-later
 * Text Domain: blank-desk-mail
 */
declare(strict_types=1);
defined('ABSPATH')||exit;

define('BD_MAIL_VERSION','1.0.0');

require_once __DIR__.'/includes/config.php';
require_once __DIR__.'/includes/log.php';
require_once __DIR__.'/includes/send.php';
require_once __DIR__.'/includes/admin.php';

add_action('plugins_loaded','bd_mail_install',6);
register_activation_hook(__FILE__,'bd_mail_install');
