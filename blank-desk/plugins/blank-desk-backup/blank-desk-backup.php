<?php
/**
 * Plugin Name: Blank Desk Backup
 * Description: Full backup and restore for a Blank Desk WordPress site. Backs up database, media, plugins, theme and config with a checksummed manifest. Scheduled backups with retention. Restore lists missing plugins and never installs them. Works alongside UpdraftPlus.
 * Version: 1.0.0
 * Requires at least: 6.5
 * Requires PHP: 8.2
 * Author: Eclectic Edition
 * License: GPL-2.0-or-later
 * Text Domain: blank-desk-backup
 */
declare(strict_types=1);
defined('ABSPATH')||exit;

define('BD_BACKUP_VERSION','1.0.0');
define('BD_BACKUP_TABLE','bd_backups');

require_once __DIR__.'/includes/backup.php';
require_once __DIR__.'/includes/admin.php';
require_once __DIR__.'/includes/cli.php';

add_action('plugins_loaded','bd_backup_install',6);
register_activation_hook(__FILE__,'bd_backup_install');
register_activation_hook(__FILE__,'bd_backup_schedule_register');
register_deactivation_hook(__FILE__,'bd_backup_schedule_unregister');
