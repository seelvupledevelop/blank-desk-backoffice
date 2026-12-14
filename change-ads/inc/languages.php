<?php
/**
 * The languages and the editions of the paper.
 *
 * An island may run in one language only, in one edition only, in both, or in
 * all. The desk keeps the two lists, so a paper with many editions sets them
 * once and every advert picks from them.
 *
 * The reader's language and edition come from the theme or from a plugin
 * (Polylang, WPML, change-wire), and any of the two may be replaced with a
 * filter.
 *
 * @package ChangeAds
 */

declare( strict_types = 1 );

namespace ChangeAds;

defined( 'ABSPATH' ) || exit;

/**
 * The languages of the desk, code => label.
 *
 *
 * The desk may set the list on the Advertising screen, or a filter may add
 * one. Empty, the list follows the editions of change-wire and the language
 * of the paper.
 *
 * @return array<string, string>
 */
function language_list(): array {
	$saved = ads_option()['languages'];
	$list  = array();

	foreach ( $saved as $code => $label ) {
		$code = sanitize_key( (string) $code );

		if ( '' !== $code ) {
			$list[ $code ] = '' !== (string) $label ? (string) $label : $code;
		}
	}

	if ( array() === $list ) {
		$list = array(
			'en' => desk_t( 'Angol', 'English' ),
			'hu' => desk_t( 'Magyar', 'Hungarian' ),
		);

		foreach ( edition_list_desk() as $slug => $label ) {
			$list[ sanitize_key( (string) $slug ) ] = $label;
		}
	}

	return (array) apply_filters( 'change_ads_languages', $list );
}

/**
 * The editions of the desk, slug => label.
 *
 * Empty, the list is the one of change-wire, when that plugin is on.
 *
 * @return array<string, string>
 */
function edition_list_desk(): array {
	$saved = ads_option()['editions'];
	$list  = array();

	foreach ( $saved as $slug => $label ) {
		$slug = sanitize_key( (string) $slug );

		if ( '' !== $slug ) {
			$list[ $slug ] = '' !== (string) $label ? (string) $label : $slug;
		}
	}

	if ( array() === $list && function_exists( 'ChangeWire\\edition_list' ) ) {
		foreach ( \ChangeWire\edition_list() as $slug => $edition ) {
			$list[ sanitize_key( (string) $slug ) ] = (string) ( $edition['label'] ?? $slug );
		}
	}

	return (array) apply_filters( 'change_ads_editions', $list );
}

/**
 * The path of the page, cut into pieces.
 *
 * @return array<int, string>
 */
function path_pieces(): array {
	$uri  = isset( $_SERVER['REQUEST_URI'] ) ? (string) wp_unslash( $_SERVER['REQUEST_URI'] ) : '/';
	$path = (string) wp_parse_url( $uri, PHP_URL_PATH );
	$path = trim( $path, '/' );

	return '' === $path ? array() : array_values( array_filter( explode( '/', $path ) ) );
}

/**
 * The edition of this view.
 *
 * The cookie of change-wire first, then the address, then the path, and a
 * filter on top, so a theme with its own edition switch can speak.
 */
function current_edition(): string {
	$edition = '';

	if ( function_exists( 'ChangeWire\\edition_current' ) ) {
		$edition = sanitize_key( (string) \ChangeWire\edition_current() );
	}

	/* The switch of an edition keeps one cookie, in change-wire and in a theme. */
	if ( '' === $edition && isset( $_COOKIE['edition'] ) ) {
		$edition = sanitize_key( wp_unslash( (string) $_COOKIE['edition'] ) );
	}

	if ( '' === $edition && isset( $_GET['edition'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a public choice.
		$edition = sanitize_key( (string) wp_unslash( $_GET['edition'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	}

	if ( '' === $edition ) {
		$pieces = path_pieces();

		if ( isset( $pieces[0] ) && isset( edition_list_desk()[ $pieces[0] ] ) ) {
			$edition = (string) $pieces[0];
		}
	}

	return sanitize_key( (string) apply_filters( 'change_ads_edition', $edition ) );
}

/**
 * The language of this view.
 *
 * A multilingual plugin first, then the address and the path, then the
 * language of the paper, then the site locale. A filter on top.
 */
function current_language(): string {
	$language = '';

	if ( function_exists( 'pll_current_language' ) ) {
		$language = (string) pll_current_language( 'slug' );
	}

	if ( '' === $language && defined( 'ICL_LANGUAGE_CODE' ) ) {
		$language = (string) ICL_LANGUAGE_CODE;
	}

	if ( '' === $language && isset( $_GET['lang'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a public choice.
		$language = sanitize_text_field( (string) wp_unslash( $_GET['lang'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	}

	if ( '' === $language ) {
		$list   = language_list();
		$pieces = path_pieces();

		foreach ( $pieces as $piece ) {
			$piece = (string) $piece;

			if ( isset( $list[ $piece ] ) ) {
				$language = $piece;
				break;
			}

			if ( preg_match( '/^[a-z]{2}(-[A-Za-z]{2})?$/', $piece ) ) {
				$language = $piece;
				break;
			}
		}
	}

	if ( '' === $language ) {
		$language = (string) get_option( 'change_readers_language', '' );

		if ( '' === $language ) {
			$language = (string) get_option( 'change_editorial_language', '' );
		}
	}

	if ( '' === $language ) {
		$language = (string) get_locale();
	}

	/* en_US and en-US are the same language. */
	$language = str_replace( '_', '-', $language );

	return (string) apply_filters( 'change_ads_language', $language );
}

/**
 * The pieces of a stored list, small letters.
 *
 * @param string $value A comma or space separated list.
 *
 * @return array<int, string>
 */
function code_pieces( string $value ): array {
	$list = array();

	foreach ( preg_split( '/[\s,]+/', strtolower( $value ) ) ?: array() as $piece ) {
		$piece = trim( $piece );

		if ( '' !== $piece ) {
			$list[] = $piece;
		}
	}

	return array_values( array_unique( $list ) );
}

/**
 * Does a code of the view stand in the stored list? "de" fits "de-DE" too.
 *
 * @param array<int, string> $wanted The stored list.
 * @param string             $current The code of the view.
 */
function code_fits( array $wanted, string $current ): bool {
	$current = strtolower( $current );

	if ( '' === $current ) {
		return false;
	}

	if ( in_array( $current, $wanted, true ) ) {
		return true;
	}

	$short = explode( '-', $current )[0];

	return in_array( $short, $wanted, true );
}

/**
 * Does the language rule of an advert fit this view?
 *
 * @param \WP_Post $ad Advert.
 */
function language_ok( \WP_Post $ad ): bool {
	$wanted = code_pieces( (string) get_post_meta( $ad->ID, META_AD_LANGS, true ) );

	if ( array() === $wanted ) {
		return true;
	}

	return code_fits( $wanted, (string) current_language() );
}

/**
 * Does the edition rule of an advert fit this view?
 *
 * @param \WP_Post $ad Advert.
 */
function edition_ok( \WP_Post $ad ): bool {
	$wanted = code_pieces( (string) get_post_meta( $ad->ID, META_AD_EDITIONS, true ) );

	if ( array() === $wanted ) {
		return true;
	}

	$current = strtolower( (string) current_edition() );

	return '' !== $current && in_array( $current, $wanted, true );
}

/**
 * A list of pairs from a text: one line, "code | Label". A bare code keeps
 * the code as its label.
 *
 * @param string $text The lines of the desk.
 *
 * @return array<string, string>
 */
function parse_pairs( string $text ): array {
	$list = array();

	foreach ( preg_split( '/\r\n|\r|\n/', $text ) ?: array() as $line ) {
		$line = trim( $line );

		if ( '' === $line ) {
			continue;
		}

		$parts = preg_split( '/\s*[|=]\s*/', $line, 2 ) ?: array( $line );
		$code  = sanitize_key( (string) $parts[0] );

		if ( '' === $code ) {
			continue;
		}

		$list[ $code ] = isset( $parts[1] ) && '' !== trim( (string) $parts[1] ) ? sanitize_text_field( (string) $parts[1] ) : $code;
	}

	return $list;
}

/**
 * The same pairs, as the text of the screen.
 *
 * @param array<string, string> $list The list.
 */
function pairs_text( array $list ): string {
	$lines = array();

	foreach ( $list as $code => $label ) {
		$lines[] = (string) $code . ' | ' . (string) $label;
	}

	return implode( "\n", $lines );
}

/**
 * A list of codes as the desk keeps it.
 *
 * @param array<int, string> $codes The codes.
 */
function code_list( array $codes ): string {
	$out = array();

	foreach ( $codes as $code ) {
		$code = sanitize_key( (string) $code );

		if ( '' !== $code ) {
			$out[] = $code;
		}
	}

	return implode( ',', array_values( array_unique( $out ) ) );
}
