<?php
/**
 * Small shared functions: the language of the desk, the time of a story, the
 * wrapper of a block, and safe names.
 *
 * @package ChangeBlocks
 */

declare( strict_types = 1 );

namespace ChangeBlocks;

defined( 'ABSPATH' ) || exit;

/**
 * True when the theme layout lockdown blocks block writes from AI and command
 * doors (HTTP, signed hook, Hermes). The human admin screen keeps working.
 */
function blocks_layout_locked(): bool {
	return (bool) apply_filters( 'change_blocks_layout_locked', (bool) get_option( 'eclectic_layout_locked', false ) );
}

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
 * A safe short id, as a command uses it.
 *
 * @param string $value A name from a block setting.
 */
function safe_id( string $value ): string {
	return substr( (string) preg_replace( '/[^A-Za-z0-9_-]/', '', $value ), 0, 32 );
}

/**
 * The time since publish, in short form: 22 min, 2 h, 3 d, 4 Mar.
 *
 * @param \WP_Post $post A story.
 */
function when( \WP_Post $post ): string {
	$stamp = (int) get_post_time( 'U', true, $post );
	$diff  = max( 0, time() - $stamp );

	if ( $diff < 60 ) {
		return desk_t( 'most', 'now' );
	}

	if ( $diff < 3600 ) {
		/* translators: %d: minutes since publish. */
		return sprintf( desk_t( '%d perc', '%d min' ), (int) floor( $diff / 60 ) );
	}

	if ( $diff < 86400 ) {
		/* translators: %d: hours since publish. */
		return sprintf( desk_t( '%d ó', '%d h' ), (int) floor( $diff / 3600 ) );
	}

	if ( $diff < 604800 ) {
		/* translators: %d: days since publish. */
		return sprintf( desk_t( '%d nap', '%d d' ), (int) floor( $diff / 86400 ) );
	}

	return (string) date_i18n( 'j M', $stamp );
}

/**
 * The small label above a title: the first category of the story.
 *
 * @param \WP_Post $post A story.
 */
function kicker( \WP_Post $post ): string {
	$terms = get_the_category( $post->ID );

	if ( is_array( $terms ) && array() !== $terms && isset( $terms[0] ) ) {
		return (string) $terms[0]->name;
	}

	return desk_t( 'Legfrissebb', 'Latest' );
}

/**
 * Open the wrapper of a block. Every block prints one wrapper, and the wrapper
 * holds the look. The look never reaches the page outside this element.
 *
 * @param array<string, mixed> $attributes The settings of the block.
 * @param array<int, string>   $extra      More class names.
 */
function open( array $attributes, array $extra = array() ): string {
	$look    = resolve_look( (string) ( $attributes['look'] ?? 'default' ) );
	$classes = array_merge( array( 'cb', 'cb--' . $look ), $extra );

	/* The fade switch. The block waits for the script, which adds cb-js to the
	   page. With no script the block is simply there, so nothing is lost. */
	if ( ! empty( $attributes['fade'] ) ) {
		$classes[] = 'cb--fade';
	}

	$html  = '<div class="' . esc_attr( implode( ' ', $classes ) ) . '" data-look="' . esc_attr( $look ) . '"';
	$cb_id = safe_id( (string) ( $attributes['cbId'] ?? '' ) );

	if ( '' !== $cb_id ) {
		$html .= ' data-cb-id="' . esc_attr( $cb_id ) . '"';
	}

	if ( ! empty( $attributes['fade'] ) ) {
		$html .= ' data-cb-fade="1"';
	}

	return $html . '>';
}

/**
 * The plain line that a block prints when it has no story.
 */
function empty_state(): string {
	return '<p class="cb__empty">' . esc_html( desk_t( 'Még nincs cikk.', 'No stories yet.' ) ) . '</p>';
}

/**
 * How long one loop of the tape takes, in seconds.
 *
 * @param string $speed slow, normal or fast.
 */
function tape_seconds( string $speed ): int {
	$map = array(
		'slow'   => 26,
		'normal' => 16,
		'fast'   => 10,
	);

	return $map[ $speed ] ?? 16;
}

/**
 * How often the timed carousel steps, in milliseconds.
 *
 * @param string $speed slow, normal or fast.
 */
function step_interval( string $speed ): int {
	$map = array(
		'slow'   => 6000,
		'normal' => 4200,
		'fast'   => 2800,
	);

	return $map[ $speed ] ?? 4200;
}

/**
 * One speed word, kept inside the three known words.
 *
 * @param string $speed The word from a setting.
 */
function speed_word( string $speed ): string {
	return in_array( $speed, array( 'slow', 'normal', 'fast' ), true ) ? $speed : 'normal';
}

/**
 * Cut a text to a short first line.
 *
 * @param string $text  The text of the story.
 * @param int    $words How many words.
 */
function short_text( string $text, int $words = 18 ): string {
	$text = trim( wp_strip_all_tags( $text ) );

	if ( '' === $text ) {
		return '';
	}

	return (string) wp_trim_words( $text, $words, '…' );
}
