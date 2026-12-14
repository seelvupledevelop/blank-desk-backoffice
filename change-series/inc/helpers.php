<?php
/**
 * The small helpers of the series.
 *
 * @package ChangeSeries
 */

declare( strict_types = 1 );

namespace ChangeSeries;

defined( 'ABSPATH' ) || exit;

const SETTINGS = 'change_series_settings';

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
 * The default settings of the box.
 *
 * @return array<string, string>
 */
function defaults(): array {
	return array(
		'box'    => 'after',
		'design' => 'plain',
	);
}

/**
 * Read the settings without replacing missing values.
 *
 * @return array<string, string>
 */
function settings(): array {
	$saved = get_option( SETTINGS, array() );
	$saved = is_array( $saved ) ? $saved : array();

	return array_map( 'strval', wp_parse_args( $saved, defaults() ) );
}

/**
 * A design name of the parts.
 *
 * @param string $design The asked design.
 */
function design_of( string $design ): string {
	return in_array( $design, array( 'plain', 'panel', 'paper', 'dark' ), true ) ? $design : 'plain';
}

/**
 * The designs, key => name.
 *
 * @return array<string, string>
 */
function designs(): array {
	return array(
		'plain' => desk_t( 'Egyszerű', 'Plain' ),
		'panel' => desk_t( 'Doboz', 'Panel' ),
		'paper' => desk_t( 'Papír', 'Paper' ),
		'dark'  => desk_t( 'Sötét', 'Dark' ),
	);
}

/**
 * A file of this plugin, as a url.
 *
 * @param string $path Path under assets/.
 */
function asset( string $path ): string {
	return CHANGE_SERIES_URL . 'assets/' . ltrim( $path, '/' );
}

/**
 * The style of the parts, once on the page.
 */
function assets(): void {
	static $done = false;

	if ( $done ) {
		return;
	}

	$done = true;

	wp_enqueue_style( 'change-series', asset( 'series.css' ), array(), CHANGE_SERIES_VERSION );
}

/**
 * A switch from the settings: 1, true, yes, on.
 *
 * @param mixed $value The value.
 */
function flag( $value ): bool {
	return (bool) filter_var( (string) $value, FILTER_VALIDATE_BOOLEAN );
}

/**
 * The date of a story in the words of the site.
 *
 * @param int $post_id Story.
 */
function date_text( int $post_id ): string {
	return (string) get_the_date( (string) get_option( 'date_format' ), $post_id );
}
