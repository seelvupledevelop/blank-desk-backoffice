<?php
/**
 * Plain calls a theme or a plugin can use.
 *
 * @package ChangeShield
 */

declare( strict_types = 1 );

namespace ChangeShield;

defined( 'ABSPATH' ) || exit;

/**
 * Is the current address blocked?
 */
function change_shield_is_blocked(): bool {
	return is_blocked( client_ip() );
}

/**
 * The country of the current address.
 */
function change_shield_country(): string {
	return country_of( client_ip() );
}

/**
 * Run a scan now and return the number of issues.
 */
function change_shield_scan(): int {
	scan_run();

	global $wpdb;
	$table = $wpdb->prefix . TABLE_SCANS;

	return (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table} WHERE status = 'open'" ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
}