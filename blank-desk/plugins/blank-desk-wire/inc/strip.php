<?php
/**
 * The strip line: the date, the name day, the issue, the weather and the rates.
 *
 * Each part is a small piece of words. A theme prints the parts its design has
 * a place for, or the whole strip with one call. An empty part prints nothing,
 * so a design never shows an empty frame.
 *
 * @package ChangeWire
 */

declare( strict_types = 1 );

namespace ChangeWire;

defined( 'ABSPATH' ) || exit;

/**
 * One part of the strip.
 *
 * @param string $part date, name_day, issue, weather or rates.
 */
function part( string $part ): string {
	switch ( $part ) {
		case 'date':
			return '<b>' . esc_html( date_text() ) . '</b>';

		case 'name_day':
			$now   = new \DateTimeImmutable( 'now', wp_timezone() );
			$names = name_day( (int) $now->format( 'n' ), (int) $now->format( 'j' ) );

			if ( '' === $names ) {
				return '';
			}

			return esc_html( ( is_english() ? 'Name day: ' : 'Névnap: ' ) . $names );

		case 'time':
			return time_html();

		case 'issue':
			$line = function_exists( '\ChangeEditorial\issue_line_text' ) ? \ChangeEditorial\issue_line_text() : '';

			return '' !== $line ? esc_html( $line ) : '';

		case 'weather':
			$celsius = temperature();

			if ( null === $celsius ) {
				return '';
			}

			$city = (string) apply_filters( 'change_wire_city', 'Budapest' );

			return esc_html( $city . ', ' . temperature_text( $celsius ) );

		case 'rates':
			$rates = rates();
			$out   = '';
			$stamp = ( is_english() ? 'Updated: ' : 'Frissítve: ' ) . wp_date( 'H:i', (int) ( $rates['at'] ?? time() ) );
			$when  = isset( $rates['at'] ) ? ' title="' . esc_attr( $stamp ) . '"' : '';

			if ( isset( $rates['EUR'] ) ) {
				$out .= '<span' . $when . '>EUR ' . esc_html( hu_number( (float) $rates['EUR'] ) ) . '</span>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above, the title is an attribute.
			}

			if ( isset( $rates['USD'] ) ) {
				$out .= ( '' !== $out ? ' · ' : '' ) . '<span' . $when . '>USD ' . esc_html( hu_number( (float) $rates['USD'] ) ) . '</span>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above.
			}

			return $out;
	}

	return '';
}

/**
 * The whole strip, ready for a page: only the parts that have words.
 */
function strip_html(): string {
	$items = '';

	foreach ( array( 'date', 'name_day', 'time', 'issue', 'weather', 'rates' ) as $key ) {
		$one = part( $key );

		if ( '' === $one ) {
			continue;
		}

		$items .= '<span class="change-strip__item change-strip__item--' . esc_attr( $key ) . '">' . $one . '</span>';
	}

	if ( '' === $items ) {
		return '';
	}

	assets();

	return '<div class="change-strip">' . $items . '</div>';
}

/**
 * The styles of the strip, once on the page.
 */
function assets(): void {
	static $done = false;

	if ( $done ) {
		return;
	}

	$done = true;

	wp_enqueue_style( 'change-wire', CHANGE_WIRE_URL . 'assets/wire.css', array(), CHANGE_WIRE_VERSION );
	wp_enqueue_script( 'change-wire-time', CHANGE_WIRE_URL . 'assets/wire-time.js', array(), CHANGE_WIRE_VERSION, true );
}

/**
 * [change_wire part="rates"] — one part.
 * [change_wire_strip] — the whole strip.
 *
 * @param array<string, string>|string $atts The attributes.
 */
function shortcode( $atts ): string {
	$atts = shortcode_atts(
		array( 'part' => 'strip' ),
		is_array( $atts ) ? $atts : array(),
		'change_wire'
	);

	$part = sanitize_key( (string) $atts['part'] );

	if ( 'strip' === $part ) {
		return strip_html();
	}

	assets();

	$one = part( $part );

	return '' !== $one ? '<span class="change-strip__item change-strip__item--' . esc_attr( $part ) . '">' . $one . '</span>' : '';
}
add_shortcode( 'change_wire', __NAMESPACE__ . '\\shortcode' );
add_shortcode( 'change_wire_strip', __NAMESPACE__ . '\\strip_shortcode' );

/**
 * The strip shortcode.
 */
function strip_shortcode(): string {
	return strip_html();
}

/**
 * The strip in the head of the site, for a theme that asks for it.
 */
function strip_band(): void {
	echo strip_html(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built and escaped above.
}
add_action( 'change_wire_band', __NAMESPACE__ . '\\strip_band' );
