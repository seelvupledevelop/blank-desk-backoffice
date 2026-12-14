<?php
/**
 * The audit log: security-sensitive events.
 *
 * @package ChangeShield
 */

declare( strict_types = 1 );

namespace ChangeShield;

defined( 'ABSPATH' ) || exit;

/**
 * Write one line to the audit log.
 *
 * @param string $event  The event.
 * @param int    $user_id The user.
 * @param string $ip     The address.
 * @param string $detail  Detail.
 */
function audit_log( string $event, int $user_id = 0, string $ip = '', string $detail = '' ): void {
	$set = shield_option();

	if ( '1' !== $set['audit_enabled'] ) {
		return;
	}

	global $wpdb;

	$table = $wpdb->prefix . TABLE_AUDIT;

	$wpdb->insert(
		$table,
		array(
			'event'   => sanitize_key( $event ),
			'user_id' => $user_id,
			'ip'      => $ip,
			'detail'  => $detail,
			'created' => current_time( 'mysql' ),
		),
		array( '%s', '%d', '%s', '%s', '%s' )
	);
}

/**
 * Recent audit lines.
 *
 * @param int $limit How many.
 * @return array<int, object>
 */
function audit_recent( int $limit = 100 ): array {
	global $wpdb;

	$table = $wpdb->prefix . TABLE_AUDIT;

	return (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} ORDER BY id DESC LIMIT %d", $limit ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
}

/**
 * Clean old audit lines.
 */
function audit_purge(): void {
	global $wpdb;

	$set = shield_option();
	$days = max( 1, (int) $set['audit_retention'] );
	$before = gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS );
	$table = $wpdb->prefix . TABLE_AUDIT;

	$wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE created < %s", $before ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
}

/**
 * Schedule.
 */
function audit_schedule(): void {
	if ( ! wp_next_scheduled( 'shield_audit_cron' ) ) {
		wp_schedule_event( time() + 3600, 'daily', 'shield_audit_cron' );
	}
}

/**
 * Unschedule.
 */
function audit_unschedule(): void {
	wp_clear_scheduled_hook( 'shield_audit_cron' );
}

/**
 * Cron callback.
 */
function audit_cron(): void {
	audit_purge();
}
add_action( 'shield_audit_cron', __NAMESPACE__ . '\\audit_cron' );

// Hook common security events.
add_action( 'wp_login', static function ( string $login, \WP_User $user ): void {
	audit_log( 'login', (int) $user->ID, client_ip(), $login );
}, 10, 2 );

add_action( 'wp_logout', static function (): void {
	audit_log( 'logout', get_current_user_id(), client_ip(), '' );
} );

add_action( 'activated_plugin', static function ( string $plugin ): void {
	audit_log( 'plugin_activated', get_current_user_id(), client_ip(), $plugin );
} );

add_action( 'deactivated_plugin', static function ( string $plugin ): void {
	audit_log( 'plugin_deactivated', get_current_user_id(), client_ip(), $plugin );
} );

add_action( 'switch_theme', static function ( string $name ): void {
	audit_log( 'theme_switched', get_current_user_id(), client_ip(), $name );
} );

add_action( 'user_register', static function ( int $user_id ): void {
	audit_log( 'user_created', $user_id, client_ip(), '' );
} );

add_action( 'delete_user', static function ( int $user_id ): void {
	audit_log( 'user_deleted', $user_id, client_ip(), '' );
} );