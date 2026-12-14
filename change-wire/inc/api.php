<?php
/**
 * The plain calls of the wire.
 *
 * @package ChangeWire
 */

declare( strict_types = 1 );

defined( 'ABSPATH' ) || exit;

if ( ! function_exists( 'change_wire_line' ) ) {
	/**
	 * One part of the strip, for a theme's own template: date, name_day, issue,
	 * weather or rates. It returns words, so the theme puts them in its own
	 * markup.
	 *
	 * @param string $part The part.
	 */
	function change_wire_line( string $part = 'date' ): string {
		return \ChangeWire\part( $part );
	}
}

if ( ! function_exists( 'change_wire_strip' ) ) {
	/**
	 * The whole strip, as a string.
	 */
	function change_wire_strip(): string {
		return \ChangeWire\strip_html();
	}
}

if ( ! function_exists( 'change_wire_edition' ) ) {
	/**
	 * The edition of this view: paris, dubai or budapest. A theme colours the
	 * page by the body class `is-edition-<slug>`, or by this name.
	 */
	function change_wire_edition(): string {
		return \ChangeWire\edition_current();
	}
}

if ( ! function_exists( 'change_wire_editions' ) ) {
	/**
	 * The switch of the editions, as a string.
	 */
	function change_wire_editions(): string {
		return \ChangeWire\switch_html();
	}
}
