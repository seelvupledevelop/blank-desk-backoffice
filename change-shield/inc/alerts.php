<?php
/**
 * Alerts: send an e-mail on critical events.
 *
 * @package ChangeShield
 */

declare( strict_types = 1 );

namespace ChangeShield;

defined( 'ABSPATH' ) || exit;

/**
 * Send an alert e-mail.
 *
 * @param string $type   block|brute|admin_login|scan.
 * @param string $detail Detail.
 */
function alerts_send( string $type, string $detail ): void {
	$set = shield_option();

	if ( '1' !== $set['alerts_critical'] ) {
		return;
	}

	$to = $set['alerts_email'];

	if ( '' === $to || ! is_email( $to ) ) {
		return;
	}

	$subject = '[' . get_bloginfo( 'name' ) . '] ' . desk_t( 'Pajzs riasztás', 'Shield alert' ) . ': ' . $type;
	$body = desk_t( 'Esemény', 'Event' ) . ': ' . $type . "\n"
		. desk_t( 'Részlet', 'Detail' ) . ': ' . $detail . "\n"
		. desk_t( 'Idő', 'Time' ) . ': ' . current_time( 'mysql' ) . "\n"
		. desk_t( 'Oldal', 'Site' ) . ': ' . home_url() . "\n";

	wp_mail( $to, $subject, $body );
}