<?php
/**
 * Rate limiting: atomic counter per address, with a 60-second window.
 *
 * The counter lives in a dedicated table and is updated with
 * INSERT ... ON DUPLICATE KEY UPDATE, so concurrent requests cannot
 * lose an increment. The window resets itself when it expires.
 *
 * @package ChangeShield
 */

declare( strict_types = 1 );

namespace ChangeShield;

defined( 'ABSPATH' ) || exit;

/** The length of one rate-limit window, in seconds. */
const RATE_WINDOW = 60;

/**
 * Read and increment the counter for one address, atomically.
 *
 * @param string $ip The address.
 * @return array{count: int, count_404: int, window_start: int}
 */
function ratelimit_bump( string $ip ): array {
	global $wpdb;

	$table = $wpdb->prefix . TABLE_RATELIMIT;
	$now = time();
	$window = (int) ( floor( $now / RATE_WINDOW ) * RATE_WINDOW );

	// Atomic upsert: insert a new row, or update the existing one.
	// If the stored window has expired, reset the counts to 1.
	$wpdb->query( $wpdb->prepare(
		"INSERT INTO {$table} (ip, window_start, count, count_404)
		 VALUES (%s, %d, 1, 0)
		 ON DUPLICATE KEY UPDATE
		   count = IF(window_start < %d, 1, count + 1),
		   count_404 = IF(window_start < %d, 0, count_404),
		   window_start = IF(window_start < %d, %d, window_start)",
		$ip,
		$window,
		$window,
		$window,
		$window,
		$window
	) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared

	$row = $wpdb->get_row( $wpdb->prepare(
		"SELECT count, count_404, window_start FROM {$table} WHERE ip = %s",
		$ip
	) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared

	return array(
		'count'         => $row ? (int) $row->count : 1,
		'count_404'     => $row ? (int) $row->count_404 : 0,
		'window_start'  => $row ? (int) $row->window_start : $window,
	);
}

/**
 * Add one to the 404 counter for the current window.
 *
 * @param string $ip The address.
 */
function ratelimit_bump_404( string $ip ): void {
	global $wpdb;

	$table = $wpdb->prefix . TABLE_RATELIMIT;
	$now = time();
	$window = (int) ( floor( $now / RATE_WINDOW ) * RATE_WINDOW );

	$wpdb->query( $wpdb->prepare(
		"INSERT INTO {$table} (ip, window_start, count, count_404)
		 VALUES (%s, %d, 0, 1)
		 ON DUPLICATE KEY UPDATE
		   count_404 = IF(window_start < %d, 1, count_404 + 1),
		   count = IF(window_start < %d, 0, count),
		   window_start = IF(window_start < %d, %d, window_start)",
		$ip,
		$window,
		$window,
		$window,
		$window,
		$window
	) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
}

/**
 * Check the rate of the current address and act.
 *
 * @param string $ip The address.
 */
function ratelimit_check( string $ip ): void {
	$set = shield_option();

	if ( '1' !== $set['ratelimit_enabled'] ) {
		return;
	}

	$data = ratelimit_bump( $ip );

	$limit = (int) $set['ratelimit_human'];

	if ( $data['count'] > $limit ) {
		status_header( 503 );
		header( 'Retry-After: ' . RATE_WINDOW );
		echo '<!DOCTYPE html><html><head><title>503</title></head><body><h1>Temporarily limited</h1></body></html>';
		exit;
	}

	if ( $data['count_404'] > (int) $set['ratelimit_404'] ) {
		block_ip( $ip, '404-flood', false, 3600 );
		firewall_block( $ip, '404-flood' );
	}
}

/**
 * Count a 404 for the current address.
 */
function ratelimit_handle_404(): void {
	$set = shield_option();

	if ( '1' !== $set['ratelimit_enabled'] ) {
		return;
	}

	if ( ! is_404() ) {
		return;
	}

	$ip = client_ip();

	if ( '' === $ip ) {
		return;
	}

	ratelimit_bump_404( $ip );

	global $wpdb;
	$table = $wpdb->prefix . TABLE_RATELIMIT;
	$row = $wpdb->get_row( $wpdb->prepare( "SELECT count_404 FROM {$table} WHERE ip = %s", $ip ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
	$count_404 = $row ? (int) $row->count_404 : 0;

	if ( $count_404 > (int) $set['ratelimit_404'] ) {
		block_ip( $ip, '404-flood', false, 3600 );
		firewall_block( $ip, '404-flood' );
	}
}
add_action( 'template_redirect', __NAMESPACE__ . '\\ratelimit_handle_404', 99 );

/**
 * Clean old rate-limit rows.
 */
function ratelimit_purge(): void {
	global $wpdb;

	$table = $wpdb->prefix . TABLE_RATELIMIT;
	$cut = time() - 3600;

	$wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE window_start < %d", $cut ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
}