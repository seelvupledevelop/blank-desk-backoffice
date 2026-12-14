<?php
/**
 * The exchange rates of the strip.
 *
 * The rates are read from the European Central Bank through frankfurter.dev,
 * which needs no key, and kept for fifteen minutes in a transient. A failed
 * call is kept for five minutes too, so a page view never waits twice.
 *
 * @package ChangeWire
 */

declare( strict_types = 1 );

namespace ChangeWire;

defined( 'ABSPATH' ) || exit;

/**
 * Forint per euro and forint per dollar, or nothing when the service cannot be
 * reached.
 *
 * @return array<string, float|int>
 */
function rates(): array {
	$cached = get_transient( 'change_rates' );

	if ( is_array( $cached ) ) {
		return $cached;
	}

	$rates  = array();
	$answer = wp_remote_get(
		'https://api.frankfurter.dev/v1/latest?base=EUR&symbols=HUF,USD',
		array(
			'timeout' => 5,
			'headers' => array( 'Accept' => 'application/json' ),
		)
	);

	if ( ! is_wp_error( $answer ) && 200 === (int) wp_remote_retrieve_response_code( $answer ) ) {
		$data = json_decode( (string) wp_remote_retrieve_body( $answer ), true );
		$huf  = (float) ( $data['rates']['HUF'] ?? 0 );
		$usd  = (float) ( $data['rates']['USD'] ?? 0 );

		if ( $huf > 0 ) {
			$rates['EUR'] = $huf;

			if ( $usd > 0 ) {
				$rates['USD'] = $huf / $usd;
			}

			$rates['at'] = time();
		}
	}

	set_transient( 'change_rates', $rates, array() === $rates ? 300 : 900 );

	return $rates;
}

/**
 * A number as the paper prints it: 368,57 and 142 715.
 *
 * @param float $value    Number.
 * @param int   $decimals Digits after the comma.
 */
function hu_number( float $value, int $decimals = 2 ): string {
	return number_format( $value, $decimals, ',', ' ' );
}
