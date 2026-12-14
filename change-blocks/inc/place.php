<?php
/**
 * The four places of a tape: inside the page, along the top, or at a side.
 *
 * One option holds the state. One tape to a place: a second tape in the same
 * place replaces the first. The top bar hangs on wp_body_open; a theme that
 * does not call that hook gets a fixed bar in the footer. The rails hang on
 * wp_footer, stop under 900px, and keep a page margin of 260px, so they never
 * cover the text.
 *
 * @package ChangeBlocks
 */

declare( strict_types = 1 );

namespace ChangeBlocks;

defined( 'ABSPATH' ) || exit;

const PLACE_OPTION = 'change_blocks_place';
const PLACES       = array( 'inside', 'top', 'side-left', 'side-right', 'off' );
const TAPES        = array( 'market-ticker', 'news-ticker' );

add_action( 'wp_body_open', __NAMESPACE__ . '\\place_top_bar' );
add_action( 'wp_footer', __NAMESPACE__ . '\\place_footer' );
add_filter( 'body_class', __NAMESPACE__ . '\\place_body_class' );

/**
 * One speed, kept inside the words of its tape. The price tape counts seconds;
 * the news tape knows three speeds by name.
 *
 * @param string $tape  market-ticker or news-ticker.
 * @param mixed  $value The value from an option, a command or the screen.
 */
function place_speed( string $tape, $value ): string {
	$word = strtolower( trim( (string) $value ) );

	if ( 'news-ticker' === $tape ) {
		return in_array( $word, array( 'slow', 'normal', 'fast' ), true ) ? $word : 'normal';
	}

	$seconds = (int) $word;

	if ( $seconds < 15 || $seconds > 120 ) {
		return '45';
	}

	return (string) $seconds;
}

/**
 * The words the news tape knows, for the screen and the command hint.
 *
 * @return array<int, string>
 */
function place_speeds_word(): array {
	return array( 'slow', 'normal', 'fast' );
}

/**
 * The state of the places: one entry for each place that holds a tape.
 *
 * @return array<string, array<string, mixed>>
 */
function place_state(): array {
	$saved = get_option( PLACE_OPTION, array() );
	$state = array();

	if ( ! is_array( $saved ) ) {
		return $state;
	}

	foreach ( $saved as $place => $entry ) {
		$place = (string) $place;

		if ( ! in_array( $place, PLACES, true ) || 'off' === $place || 'inside' === $place || ! is_array( $entry ) ) {
			continue;
		}

		$tape = (string) ( $entry['tape'] ?? '' );

		if ( ! in_array( $tape, TAPES, true ) ) {
			continue;
		}

		$state[ $place ] = array(
			'tape'  => $tape,
			'kind'  => market_kind( (string) ( $entry['kind'] ?? 'all' ) ),
			'label' => sanitize_text_field( (string) ( $entry['label'] ?? '' ) ),
			'speed' => place_speed( $tape, $entry['speed'] ?? '' ),
			'look'  => resolve_look( (string) ( $entry['look'] ?? 'default' ) ),
		);
	}

	return $state;
}

/**
 * The tape in one place, or an empty array.
 *
 * @param string $place top, side-left or side-right.
 * @return array<string, mixed>
 */
function place_tape( string $place ): array {
	$state = place_state();

	return $state[ $place ] ?? array();
}

/**
 * Does this page carry a place outside the text?
 */
function place_is_set(): bool {
	return array() !== place_state();
}

/**
 * The words of the five places, in the language of the desk.
 *
 * @return array<string, string>
 */
function place_words(): array {
	return array(
		'inside'     => desk_t( 'A cikkben', 'In the page' ),
		'top'        => desk_t( 'Felül, a fejléc alatt', 'Along the top' ),
		'side-left'  => desk_t( 'Bal oldali sáv', 'Left rail' ),
		'side-right' => desk_t( 'Jobb oldali sáv', 'Right rail' ),
		'off'        => desk_t( 'Nincs', 'Off' ),
	);
}

/**
 * Put a tape in a place, or take it off. A second call with the same place
 * writes nothing.
 *
 * @param string $name  market-ticker or news-ticker.
 * @param string $where inside, top, side-left, side-right or off.
 */
function place_set( string $name, string $where ): bool {
	$name  = sanitize_key( $name );
	$where = sanitize_key( $where );

	if ( ! in_array( $name, TAPES, true ) || ! in_array( $where, PLACES, true ) ) {
		return false;
	}

	$before = place_state();
	$after  = array();

	foreach ( $before as $place => $entry ) {
		if ( (string) $entry['tape'] !== $name ) {
			$after[ $place ] = $entry;
		}
	}

	if ( 'off' !== $where && 'inside' !== $where ) {
		$after[ $where ] = array(
			'tape'  => $name,
			'kind'  => 'all',
			'label' => '',
			'speed' => place_speed( $name, '' ),
			'look'  => default_look(),
		);
	}

	if ( $after === $before ) {
		return false;
	}

	update_option( PLACE_OPTION, $after );

	return true;
}

/**
 * The HTML of one tape, from its place entry.
 *
 * @param array<string, mixed> $entry The tape, its kind, label, speed and look.
 */
function place_html( array $entry ): string {
	$tape = (string) ( $entry['tape'] ?? '' );

	if ( 'market-ticker' === $tape ) {
		return market_tape(
			array(
				'kind'  => (string) ( $entry['kind'] ?? 'all' ),
				'label' => (string) ( $entry['label'] ?? '' ),
				'move'  => true,
				'speed' => (int) ( $entry['speed'] ?? 45 ),
				'look'  => (string) ( $entry['look'] ?? 'default' ),
			)
		);
	}

	if ( 'news-ticker' === $tape ) {
		return dispatch(
			'change/blocks-ticker',
			array(
				'look'  => (string) ( $entry['look'] ?? 'default' ),
				'speed' => place_speed( 'news-ticker', $entry['speed'] ?? '' ),
			)
		);
	}

	return '';
}

/**
 * The top bar, on the hook of the body.
 */
function place_top_bar(): void {
	$GLOBALS['change_blocks_body_open'] = true;

	place_print_top( false );
}

/**
 * The top bar, and the two rails, at the footer.
 */
function place_footer(): void {
	if ( is_admin() || is_feed() ) {
		return;
	}

	if ( empty( $GLOBALS['change_blocks_body_open'] ) ) {
		// The theme does not call wp_body_open, so the bar sits at the top of
		// the screen, and the page keeps its own margin.
		place_print_top( true );
	}

	foreach ( array( 'side-left', 'side-right' ) as $side ) {
		$entry = place_tape( $side );

		if ( array() === $entry ) {
			continue;
		}

		echo '<aside class="cb-rail cb-rail--' . esc_attr( $side ) . '" data-cb-place="' . esc_attr( $side ) . '" aria-label="' . esc_attr( desk_t( 'Piaci adatok', 'Market data' ) ) . '">';
		echo '<div class="cb-rail__inner">' . place_html( $entry ) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- The tape escapes its own words.
		echo '</aside>';
	}
}

/**
 * The bar along the top of the page.
 *
 * @param bool $fixed Is the bar fixed, because the theme gave no body hook?
 */
function place_print_top( bool $fixed ): void {
	if ( is_admin() || is_feed() ) {
		return;
	}

	$entry = place_tape( 'top' );

	if ( array() === $entry ) {
		return;
	}

	$class = 'cb-topbar' . ( $fixed ? ' cb-topbar--fixed' : '' );

	echo '<div class="' . esc_attr( $class ) . '" data-cb-place="top" role="region" aria-label="' . esc_attr( desk_t( 'Piaci adatok', 'Market data' ) ) . '">';
	echo '<div class="cb-topbar__inner">' . place_html( $entry ) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- The tape escapes its own words.
	echo '</div>';
}

/**
 * A class on the body for each rail, so the page keeps its margin.
 *
 * @param array<int, string> $classes The classes of the body.
 * @return array<int, string>
 */
function place_body_class( array $classes ): array {
	foreach ( array( 'side-left', 'side-right' ) as $side ) {
		if ( array() !== place_tape( $side ) ) {
			$classes[] = 'cb-has-' . $side;
		}
	}

	if ( array() !== place_tape( 'top' ) ) {
		$classes[] = 'cb-has-topbar';
	}

	return $classes;
}

/**
 * The stylesheet of the places, on a page that has one.
 */
function place_assets(): void {
	if ( ! place_is_set() || is_admin() || is_feed() ) {
		return;
	}

	wp_enqueue_style(
		'change-blocks-place',
		CHANGE_BLOCKS_URL . 'assets/place.css',
		array(),
		CHANGE_BLOCKS_VERSION
	);
}

add_action( 'wp_enqueue_scripts', __NAMESPACE__ . '\\place_assets', 20 );
