<?php
/**
 * The helpers of the wire: the words, the paper and the dates.
 *
 * The paper and its language come from the desk settings, so the wire says the
 * same thing on every theme. With the desk off, the site language decides.
 *
 * @package ChangeWire
 */

declare( strict_types = 1 );

namespace ChangeWire;

defined( 'ABSPATH' ) || exit;

/**
 * Is this paper printed with English words?
 */
function is_english(): bool {
	$language = sanitize_key( (string) get_option( 'change_editorial_language', '' ) );

	if ( '' !== $language ) {
		return 'hu' !== $language;
	}

	return 0 !== strpos( (string) get_locale(), 'hu' );
}

/**
 * A word of the wire.
 *
 * @param string $hu Hungarian word.
 * @param string $en English word.
 */
function desk_t( string $hu, string $en ): string {
	return is_english() ? $en : $hu;
}

/**
 * The slug of the paper this desk serves.
 */
function paper(): string {
	$fixed = sanitize_key( (string) get_option( 'change_editorial_paper', '' ) );

	if ( '' === $fixed && function_exists( 'get_theme_file_path' ) ) {
		$file = get_theme_file_path( 'paper.txt' );

		if ( is_readable( $file ) ) {
			$fixed = sanitize_key( trim( (string) file_get_contents( $file ) ) );
		}
	}

	return '' !== $fixed ? $fixed : 'paper';
}

/**
 * The date of the visit as the paper prints it.
 */
function date_text(): string {
	$now = new \DateTimeImmutable( 'now', wp_timezone() );

	return is_english() ? english_date( $now ) : hu_date( $now );
}
