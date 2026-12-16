<?php
/**
 * Uninstall Blank Desk Ad & Tracker Notice. The plugin stores no settings,
 * but remove the option key in case a future version adds one.
 */
declare(strict_types=1);
defined('ABSPATH')||exit;
if(!defined('WP_UNINSTALL_PLUGIN')) exit;

delete_option('bd_atn_settings');
