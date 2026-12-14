<?php
/**
 * Blocking helpers: WHOIS, network block.
 *
 * @package ChangeShield
 */

declare( strict_types = 1 );

namespace ChangeShield;

defined( 'ABSPATH' ) || exit;

/**
 * A WHOIS line for an address.
 *
 * @param string $ip An address.
 * @return string
 */
function whois( string $ip ): string {
	$res = wp_remote_get( 'https://ipapi.co/' . rawurlencode( $ip ) . '/json/', array( 'timeout' => 5 ) );

	if ( is_wp_error( $res ) ) {
		return '';
	}

	$body = json_decode( (string) wp_remote_retrieve_body( $res ), true );

	if ( ! is_array( $body ) ) {
		return '';
	}

	$lines = array();

	foreach ( array( 'ip', 'city', 'region', 'country_name', 'org', 'asn' ) as $k ) {
		if ( isset( $body[ $k ] ) ) {
			$lines[] = $k . ': ' . (string) $body[ $k ];
		}
	}

	return implode( "\n", $lines );
}