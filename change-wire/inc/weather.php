<?php
/**
 * The temperature of the strip.
 *
 * The value comes from open-meteo.com, which needs no key, and is kept for
 * thirty minutes. A failed call is kept for five minutes, so a page view does
 * not wait on the service twice.
 *
 * @package ChangeWire
 */

declare( strict_types = 1 );

namespace ChangeWire;

defined( 'ABSPATH' ) || exit;

/**
 * The temperature of the city in Celsius, or null when the service cannot be
 * reached.
 *
 * @param float $latitude  Latitude of the city.
 * @param float $longitude Longitude of the city.
 */
function temperature( float $latitude = 47.4979, float $longitude = 19.0402 ): ?float {
	$key    = 'change_weather_' . md5( $latitude . ',' . $longitude );
	$cached = get_transient( $key );

	if ( is_array( $cached ) ) {
		return isset( $cached['c'] ) && is_numeric( $cached['c'] ) ? (float) $cached['c'] : null;
	}

	$answer = wp_remote_get(
		'https://api.open-meteo.com/v1/forecast?latitude=' . rawurlencode( (string) $latitude )
			. '&longitude=' . rawurlencode( (string) $longitude )
			. '&current=temperature_2m&timezone=' . rawurlencode( (string) wp_timezone_string() ),
		array( 'timeout' => 5 )
	);

	$value = null;

	if ( ! is_wp_error( $answer ) && 200 === (int) wp_remote_retrieve_response_code( $answer ) ) {
		$data = json_decode( (string) wp_remote_retrieve_body( $answer ), true );

		if ( isset( $data['current']['temperature_2m'] ) && is_numeric( $data['current']['temperature_2m'] ) ) {
			$value = (float) $data['current']['temperature_2m'];
		}
	}

	set_transient( $key, array( 'c' => $value ), null === $value ? 300 : 1800 );

	return $value;
}

/**
 * A temperature as the paper prints it: 6 °C and −3 °C, with the real minus
 * sign.
 *
 * @param float $value Celsius.
 */
function temperature_text( float $value ): string {
	$whole = (int) round( $value );

	return ( $whole < 0 ? '−' . abs( $whole ) : (string) $whole ) . ' °C';
}
