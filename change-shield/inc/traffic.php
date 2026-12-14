<?php
/**
 * Live traffic: log the requests and show them.
 *
 * @package ChangeShield
 */

declare( strict_types = 1 );

namespace ChangeShield;

defined( 'ABSPATH' ) || exit;

/**
 * Is this visitor a bot?
 *
 * @param string $ua User agent.
 */
function is_bot( string $ua ): bool {
	return (bool) preg_match( '/bot|crawl|spider|slurp|mediapartners/i', $ua );
}

/**
 * Log one request.
 */
function traffic_log(): void {
	$set = shield_option();

	if ( '1' !== $set['traffic_enabled'] ) {
		return;
	}

	if ( is_admin() ) {
		return;
	}

	global $wpdb;

	$ip = client_ip();
	$uri = isset( $_SERVER['REQUEST_URI'] ) ? (string) wp_unslash( $_SERVER['REQUEST_URI'] ) : '';
	$method = isset( $_SERVER['REQUEST_METHOD'] ) ? (string) wp_unslash( $_SERVER['REQUEST_METHOD'] ) : 'GET';
	$ua = isset( $_SERVER['HTTP_USER_AGENT'] ) ? (string) wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) : '';
	$status = 200;

	$wpdb->insert(
		$wpdb->prefix . TABLE_TRAFFIC,
		array(
			'ip'         => $ip,
			'method'     => $method,
			'uri'        => substr( $uri, 0, 500 ),
			'status'     => $status,
			'user_agent' => substr( $ua, 0, 255 ),
			'user_id'    => get_current_user_id(),
			'is_bot'     => is_bot( $ua ) ? 1 : 0,
			'created'    => current_time( 'mysql' ),
		),
		array( '%s', '%s', '%s', '%d', '%s', '%d', '%d', '%s' )
	);
}
add_action( 'template_redirect', __NAMESPACE__ . '\\traffic_log', 99 );

/**
 * Clean old traffic rows.
 */
function traffic_purge(): void {
	global $wpdb;

	$set = shield_option();
	$days = max( 1, (int) $set['traffic_retention'] );
	$before = gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS );
	$table = $wpdb->prefix . TABLE_TRAFFIC;

	$wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE created < %s", $before ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
}

/**
 * Schedule.
 */
function traffic_schedule(): void {
	if ( ! wp_next_scheduled( 'shield_traffic_cron' ) ) {
		wp_schedule_event( time() + 3600, 'daily', 'shield_traffic_cron' );
	}
}

/**
 * Unschedule.
 */
function traffic_unschedule(): void {
	wp_clear_scheduled_hook( 'shield_traffic_cron' );
}

/**
 * Cron callback.
 */
function traffic_cron(): void {
	traffic_purge();

	if ( function_exists( __NAMESPACE__ . '\\ratelimit_purge' ) ) {
		ratelimit_purge();
	}
}
add_action( 'shield_traffic_cron', __NAMESPACE__ . '\\traffic_cron' );

/**
 * Recent traffic rows.
 *
 * @param int $limit How many.
 * @return array<int, object>
 */
function traffic_recent( int $limit = 100 ): array {
	global $wpdb;

	$table = $wpdb->prefix . TABLE_TRAFFIC;

	return (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} ORDER BY id DESC LIMIT %d", $limit ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
}