<?php
/**
 * Market helpers: safe symbols, labels, and saved settings.
 *
 * @package ChangeMarket
 */

declare( strict_types = 1 );

namespace ChangeMarket;

defined( 'ABSPATH' ) || exit;

const OPTION = 'change_market_settings';

/**
 * Is this paper printed with English words?
 */
function is_english(): bool {
	$language = sanitize_key( (string) get_option( 'change_editorial_language', '' ) );

	if ( '' === $language ) {
		$language = sanitize_key( (string) get_option( 'change_readers_language', '' ) );
	}

	if ( '' !== $language ) {
		return 'hu' !== $language;
	}

	return 0 !== strpos( (string) get_locale(), 'hu' );
}

/**
 * One word of the desk.
 *
 * @param string $hu Hungarian word.
 * @param string $en English word.
 */
function desk_t( string $hu, string $en ): string {
	return is_english() ? $en : $hu;
}

/**
 * The default market settings.
 *
 * @return array<string, mixed>
 */
function defaults(): array {
	return array(
		'stocks'   => 'AAPL,MSFT,NVDA,AMZN,GOOGL,META,TSLA',
		'coins'    => 'BTC,ETH,SOL,BNB,XRP',
		'currency' => 'EUR',
		'speed'    => '45',
		'theme'    => 'light',
		'source'   => 'none',
		'key'      => '',
	);
}

/**
 * Read the settings without replacing missing values.
 *
 * @return array<string, mixed>
 */
function settings(): array {
	$saved = get_option( OPTION, array() );
	$saved = is_array( $saved ) ? $saved : array();

	return wp_parse_args( $saved, defaults() );
}

/**
 * Clean a list of stock symbols.
 *
 * @return string[]
 */
function stock_symbols( string $input ): array {
	$items = preg_split( '/[\s,;]+/', strtoupper( $input ) ) ?: array();
	$clean = array();

	foreach ( $items as $item ) {
		$item = preg_replace( '/[^A-Z0-9.\-^=]/', '', $item );
		if ( '' !== $item && strlen( $item ) <= 15 ) {
			$clean[] = $item;
		}
	}

	return array_values( array_unique( array_slice( $clean, 0, 20 ) ) );
}

/**
 * A formatted price, without locale-dependent number parsing.
 */
function price_text( float $amount, int $decimals = 2 ): string {
	return number_format_i18n( $amount, max( 0, min( 8, $decimals ) ) );
}
