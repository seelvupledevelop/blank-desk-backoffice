<?php
/**
 * The plain calls of the advertising plugin.
 *
 * @package ChangeAds
 */

declare( strict_types = 1 );

defined( 'ABSPATH' ) || exit;

if ( ! function_exists( 'change_ad_place' ) ) {
	/**
	 * Print one place of the page. The island of the desk comes first, then
	 * the network unit. A theme calls this in its own template.
	 *
	 * @param string $place header, front, section, article, article_top,
	 *                      article_middle, article_bottom, footer or skin.
	 */
	function change_ad_place( string $place = 'footer' ): void {
		$html = change_ad_place_html( $place );

		echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built and escaped in the plugin.

		do_action( 'change_ad_place', $place, $html );
	}
}

if ( ! function_exists( 'change_ad_place_html' ) ) {
	/**
	 * The same place, as a string, for a theme that builds its page first.
	 *
	 * @param string $place The place.
	 */
	function change_ad_place_html( string $place = 'footer' ): string {
		return \ChangeAds\place_html( $place );
	}
}

if ( ! function_exists( 'change_ad_island' ) ) {
	/**
	 * Print the island of one place. The same as change_ad_place, without the
	 * network fallback, so a theme marks a place that must hold an island only.
	 *
	 * @param string $place The place.
	 */
	function change_ad_island( string $place = 'header' ): void {
		echo change_ad_island_html( $place ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built and escaped in the plugin.
	}
}

if ( ! function_exists( 'change_ad_island_html' ) ) {
	/**
	 * The island of one place, as a string.
	 *
	 * @param string $place The place.
	 */
	function change_ad_island_html( string $place = 'header' ): string {
		return \ChangeAds\island_html( $place );
	}
}

if ( ! function_exists( 'change_ad_island_choice' ) ) {
	/**
	 * The island choice of a story, a page or a section: auto, none or an id.
	 *
	 * @param int    $id   The id.
	 * @param string $kind post or term.
	 */
	function change_ad_island_choice( int $id, string $kind = 'post' ): string {
		return \ChangeAds\island_choice_of( $id, $kind );
	}
}
