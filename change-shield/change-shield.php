<?php
/**
 * Plugin Name:       Change Shield
 * Description:       Security of the desk: an endpoint web application firewall, brute-force and login protection, two-factor authentication, rate limiting, IP and country blocking, malware and file-integrity scanning, a vulnerability check, live traffic, an audit log and alerts. Works with any theme. No account and no outside service is needed for the parts the desk prints itself.
 * Version:           0.1.0
 * Requires at least: 6.6
 * Requires PHP:      8.0
 * Author:            change
 * License:           MIT
 * License URI:       https://opensource.org/licenses/MIT
 * Text Domain:       change-shield
 *
 * @package ChangeShield
 */

declare( strict_types = 1 );

namespace ChangeShield;

defined( 'ABSPATH' ) || exit;

define( 'CHANGE_SHIELD_VERSION', '0.1.2' );
define( 'CHANGE_SHIELD_DIR', __DIR__ );
define( 'CHANGE_SHIELD_URL', plugin_dir_url( __FILE__ ) );

require_once CHANGE_SHIELD_DIR . '/inc/helpers.php';
require_once CHANGE_SHIELD_DIR . '/inc/tables.php';
require_once CHANGE_SHIELD_DIR . '/inc/firewall.php';
require_once CHANGE_SHIELD_DIR . '/inc/waf.php';
require_once CHANGE_SHIELD_DIR . '/inc/brute.php';
require_once CHANGE_SHIELD_DIR . '/inc/loginsec.php';
require_once CHANGE_SHIELD_DIR . '/inc/ratelimit.php';
require_once CHANGE_SHIELD_DIR . '/inc/blocking.php';
require_once CHANGE_SHIELD_DIR . '/inc/scanner.php';
require_once CHANGE_SHIELD_DIR . '/inc/vuln.php';
require_once CHANGE_SHIELD_DIR . '/inc/traffic.php';
require_once CHANGE_SHIELD_DIR . '/inc/audit.php';
require_once CHANGE_SHIELD_DIR . '/inc/alerts.php';
require_once CHANGE_SHIELD_DIR . '/inc/headers.php';
require_once CHANGE_SHIELD_DIR . '/inc/hardening.php';
require_once CHANGE_SHIELD_DIR . '/inc/settings.php';
require_once CHANGE_SHIELD_DIR . '/inc/api.php';

register_activation_hook( __FILE__, __NAMESPACE__ . '\\activate' );
register_deactivation_hook( __FILE__, __NAMESPACE__ . '\\deactivate' );

/**
 * Make sure the tables match the current version (also on upgrade).
 */
add_action(
	'plugins_loaded',
	static function (): void {
		if ( get_option( 'change_shield_db_version' ) === CHANGE_SHIELD_VERSION ) {
			return;
		}

		tables_install();
		update_option( 'change_shield_db_version', CHANGE_SHIELD_VERSION, false );
	},
	0
);

/**
 * Set up the tables and the scheduled work on activation.
 */
function activate(): void {
	tables_install();
	scanner_schedule();
	audit_schedule();
	traffic_schedule();
}

/**
 * Stop the scheduled work on deactivation.
 */
function deactivate(): void {
	scanner_unschedule();
	audit_unschedule();
	traffic_unschedule();
}

/**
 * The menu line of the shield, under the stories of the desk.
 */
function menu(): void {
	add_menu_page(
		desk_t( 'Pajzs', 'Shield' ),
		desk_t( 'Pajzs', 'Shield' ),
		'manage_options',
		'change-shield',
		__NAMESPACE__ . '\\screen_dashboard',
		'dashicons-shield',
		58
	);

	$subs = array(
		array( desk_t( 'Tűzfal', 'Firewall' ), 'change-shield-firewall', __NAMESPACE__ . '\\screen_firewall' ),
		array( desk_t( 'Bejelentkezés', 'Login security' ), 'change-shield-login', __NAMESPACE__ . '\\screen_login' ),
		array( desk_t( 'Blokkolás', 'Blocking' ), 'change-shield-blocking', __NAMESPACE__ . '\\screen_blocking' ),
		array( desk_t( 'Vizsgálat', 'Scanner' ), 'change-shield-scanner', __NAMESPACE__ . '\\screen_scanner' ),
		array( desk_t( 'Forgalom', 'Live traffic' ), 'change-shield-traffic', __NAMESPACE__ . '\\screen_traffic' ),
		array( desk_t( 'Napló', 'Audit log' ), 'change-shield-audit', __NAMESPACE__ . '\\screen_audit' ),
		array( desk_t( 'Beállítások', 'Settings' ), 'change-shield-settings', __NAMESPACE__ . '\\screen_settings' ),
		array( desk_t( 'Fejlécek', 'Headers' ), 'change-shield-headers', __NAMESPACE__ . '\\screen_headers' ),
		array( desk_t( 'Megerősítés', 'Hardening' ), 'change-shield-hardening', __NAMESPACE__ . '\\screen_hardening' ),
	);

	foreach ( $subs as $sub ) {
		add_submenu_page(
			'change-shield',
			(string) $sub[0],
			(string) $sub[0],
			'manage_options',
			(string) $sub[1],
			(string) $sub[2]
		);
	}
}
add_action( 'admin_menu', __NAMESPACE__ . '\\menu' );