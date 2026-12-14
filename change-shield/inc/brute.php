<?php
/**
 * Brute-force protection: count the failed logins and lock the door.
 *
 * @package ChangeShield
 */

declare( strict_types = 1 );

namespace ChangeShield;

defined( 'ABSPATH' ) || exit;

/**
 * Record a failed login.
 *
 * @param string $username The name tried.
 */
function brute_fail( string $username ): void {
	$set = shield_option();

	if ( '1' !== $set['brute_enabled'] ) {
		return;
	}

	global $wpdb;

	$ip = client_ip();
	$table = $wpdb->prefix . TABLE_LOGINS;

	$wpdb->insert(
		$table,
		array(
			'ip'       => $ip,
			'username' => sanitize_user( $username ),
			'status'   => 'fail',
			'created'  => current_time( 'mysql' ),
		),
		array( '%s', '%s', '%s', '%s' )
	);

	audit_log( 'login_fail', 0, $ip, $username );

	// Lockout check.
	$window = (int) $set['brute_window'];
	$limit  = (int) $set['brute_attempts'];
	$since  = gmdate( 'Y-m-d H:i:s', time() - $window );

	$count = (int) $wpdb->get_var( $wpdb->prepare(
		"SELECT COUNT(*) FROM {$table} WHERE ip = %s AND status = 'fail' AND created > %s",
		$ip,
		$since
	) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared

	if ( $count >= $limit ) {
		block_ip( $ip, 'brute-force', false, (int) $set['brute_lockout'] );
		audit_log( 'brute_lockout', 0, $ip, $username );

		if ( '1' === $set['alert_on_login'] ) {
			alerts_send( 'brute', $ip . ' locked after ' . $count . ' failed logins' );
		}
	}
}

/**
 * Record a successful login.
 *
 * @param string $username The name.
 */
function brute_success( string $username ): void {
	global $wpdb;

	$ip = client_ip();
	$table = $wpdb->prefix . TABLE_LOGINS;

	$wpdb->insert(
		$table,
		array(
			'ip'       => $ip,
			'username' => sanitize_user( $username ),
			'status'   => 'success',
			'created'  => current_time( 'mysql' ),
		),
		array( '%s', '%s', '%s', '%s' )
	);

	audit_log( 'login_success', get_current_user_id(), $ip, $username );

	// Clear failed attempts for this IP.
	$wpdb->delete( $table, array( 'ip' => $ip, 'status' => 'fail' ), array( '%s', '%s' ) );
}

/**
 * Is the address or the name locked out?
 *
 * @param string $username The name.
 */
function brute_locked( string $username = '' ): bool {
	$ip = client_ip();

	if ( is_blocked( $ip ) ) {
		return true;
	}

	return false;
}

/**
 * Hook the failed login.
 *
 * @param string $username The name.
 */
function on_login_failed( string $username ): void {
	brute_fail( $username );
}
add_action( 'wp_login_failed', __NAMESPACE__ . '\\on_login_failed' );

/**
 * Hook the successful login.
 *
 * @param string   $user_login The name.
 * @param \WP_User $user      The user.
 */
function on_login_success( string $user_login, \WP_User $user ): void {
	brute_success( $user_login );

	if ( '1' === shield_option()['alert_on_login'] ) {
		$ip = client_ip();

		if ( user_can( $user, 'manage_options' ) ) {
			alerts_send( 'admin_login', $user_login . ' from ' . $ip );
		}
	}
}
add_action( 'wp_login', __NAMESPACE__ . '\\on_login_success', 10, 2 );

/**
 * Block the login when the address is locked.
 *
 * @param \WP_User|\WP_Error|null $user     The user.
 * @param string                 $username  The name.
 * @param string                 $password The password.
 * @return \WP_User|\WP_Error|null
 */
function filter_authenticate( $user, string $username, string $password ) {
	if ( '' === $username ) {
		return $user;
	}

	if ( brute_locked( $username ) ) {
		return new \WP_Error( 'shield_locked', desk_t( 'A bejelentkezés zárolva van. Próbáld újra később.', 'Login is locked. Try again later.' ) );
	}

	return $user;
}
add_filter( 'authenticate', __NAMESPACE__ . '\\filter_authenticate', 30, 3 );

/**
 * Disable XML-RPC when asked.
 *
 * @param bool $enabled Whether it is on.
 * @return bool
 */
function filter_xmlrpc( bool $enabled ): bool {
	if ( 'block' === shield_option()['xmlrpc'] ) {
		return false;
	}

	return $enabled;
}
add_filter( 'xmlrpc_enabled', __NAMESPACE__ . '\\filter_xmlrpc' );