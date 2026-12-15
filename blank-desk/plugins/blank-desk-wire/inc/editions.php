<?php
/**
 * The editions of the paper.
 *
 * The reader picks one edition. The site keeps the choice in one cookie for a
 * year, and the page carries a class for it, so a theme colours the page its
 * own way. The stories stay the same.
 *
 * The cookie and the default are the ones the paper used before, so a reader
 * keeps the edition they picked.
 *
 * @package ChangeWire
 */

declare( strict_types = 1 );

namespace ChangeWire;

defined( 'ABSPATH' ) || exit;

/** The cookie of the choice. */
const EDITION_COOKIE = 'edition';

/** The edition of a reader with no choice yet. */
const EDITION_DEFAULT = 'paris';

/**
 * The editions of the paper.
 *
 * @return array<string, array{label: string, line: string}>
 */
function edition_list(): array {
	$list = array(
		'dubai'    => array(
			'label' => 'Dubai',
			'line'  => 'The Gulf, Asia and the wider world',
		),
		'paris'    => array(
			'label' => 'Paris',
			'line'  => 'Europe, culture and public life',
		),
		'budapest' => array(
			'label' => 'Budapest',
			'line'  => 'Hungary and the region',
		),
	);

	return (array) apply_filters( 'change_wire_editions', $list );
}

/**
 * The edition the reader chose, or nothing when the browser has no cookie yet.
 */
function edition_remembered(): string {
	$value = isset( $_COOKIE[ EDITION_COOKIE ] )
		? sanitize_key( wp_unslash( (string) $_COOKIE[ EDITION_COOKIE ] ) )
		: '';

	return isset( edition_list()[ $value ] ) ? $value : '';
}

/**
 * The edition of this view: the reader's choice, or the default edition.
 */
function edition_current(): string {
	$chosen = edition_remembered();

	if ( '' !== $chosen ) {
		return $chosen;
	}

	return isset( edition_list()[ EDITION_DEFAULT ] ) ? EDITION_DEFAULT : (string) array_key_first( edition_list() );
}

/**
 * The label of the current edition.
 */
function edition_label(): string {
	$current = edition_current();
	$all     = edition_list();

	return (string) ( $all[ $current ]['label'] ?? '' );
}

/**
 * A link that sets one edition. The click sets the cookie and returns the
 * reader to the same page, so the address keeps no edition parameter.
 *
 * @param string $slug Edition slug.
 */
function edition_link( string $slug ): string {
	return add_query_arg( 'edition', $slug );
}

/**
 * The choice from the address, when the reader clicks an edition.
 * One cookie, one year, path /, SameSite Lax.
 */
function edition_choose(): void {
	if ( is_admin() || ! isset( $_GET['edition'] ) ) {
		return;
	}

	$pick = sanitize_key( wp_unslash( (string) $_GET['edition'] ) );

	if ( ! isset( edition_list()[ $pick ] ) ) {
		return;
	}

	if ( ! headers_sent() ) {
		setcookie(
			EDITION_COOKIE,
			$pick,
			array(
				'expires'  => time() + YEAR_IN_SECONDS,
				'path'     => '/',
				'secure'   => is_ssl(),
				'httponly' => false,
				'samesite' => 'Lax',
			)
		);
	}

	wp_safe_redirect( remove_query_arg( 'edition' ) );
	exit;
}
add_action( 'template_redirect', __NAMESPACE__ . '\\edition_choose', 1 );

/**
 * The class of the edition on the page.
 *
 * @param array<int, string> $classes The classes of the body.
 *
 * @return array<int, string>
 */
function body_class( array $classes ): array {
	$classes[] = 'change-edition';
	$classes[] = 'is-edition-' . edition_current();

	return $classes;
}
add_filter( 'body_class', __NAMESPACE__ . '\\body_class' );

/**
 * The switch of the editions: each edition, the current one marked.
 */
function switch_html(): string {
	$current = edition_current();
	$items   = '';

	foreach ( edition_list() as $slug => $edition ) {
		$on = (string) $slug === $current;

		$items .= '<li class="change-editions__item' . ( $on ? ' is-current' : '' ) . '">'
			. '<a href="' . esc_url( edition_link( (string) $slug ) ) . '" data-edition="' . esc_attr( (string) $slug ) . '"'
			. ( $on ? ' aria-current="true"' : '' ) . '>'
			. esc_html( (string) $edition['label'] ) . '</a></li>';
	}

	assets();

	return '<nav class="change-editions" aria-label="' . esc_attr( desk_t( 'Kiadás', 'Edition' ) ) . '">'
		. '<span class="change-editions__label">' . esc_html( desk_t( 'Kiadás', 'Edition' ) ) . '</span>'
		. '<ul>' . $items . '</ul></nav>';
}

/**
 * [change_editions]
 */
function editions_shortcode(): string {
	return switch_html();
}
add_shortcode( 'change_editions', __NAMESPACE__ . '\\editions_shortcode' );

/**
 * The switch for a theme's own template.
 */
function the_switch(): void {
	echo switch_html(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built and escaped above.
}
