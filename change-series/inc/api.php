<?php
/**
 * The plain calls of the series.
 *
 * Print with echo; the _html call gives a string. Every call stands behind
 * function_exists(), so a theme that calls it works when this plugin is off.
 *
 * @package ChangeSeries
 */

declare( strict_types = 1 );

namespace ChangeSeries;

defined( 'ABSPATH' ) || exit;

if ( ! function_exists( 'change_series_fields' ) ) {
	/**
	 * The series of a story: its name, its address, the place of the story and
	 * the next and previous part.
	 *
	 * @param \WP_Post|null $post Story. Empty, the story of the page.
	 * @return array<string, mixed>
	 */
	function change_series_fields( $post = null ): array {
		return \ChangeSeries\fields( $post instanceof \WP_Post ? $post : null );
	}
}

if ( ! function_exists( 'change_series_box_html' ) ) {
	/**
	 * The box of the series, as a string.
	 *
	 * @param \WP_Post|null        $post Story. Empty, the story of the page.
	 * @param array<string, mixed> $args design, show_list, show_nav, limit.
	 */
	function change_series_box_html( $post = null, array $args = array() ): string {
		return \ChangeSeries\box_html( $post instanceof \WP_Post ? $post : null, $args );
	}
}

if ( ! function_exists( 'change_series_box' ) ) {
	/**
	 * Print the box of the series: the line, the parts and the next part.
	 *
	 * @param \WP_Post|null        $post Story. Empty, the story of the page.
	 * @param array<string, mixed> $args design, show_list, show_nav, limit.
	 */
	function change_series_box( $post = null, array $args = array() ): void {
		echo change_series_box_html( $post, $args ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in the renderer.
	}
}

if ( ! function_exists( 'change_series_nav' ) ) {
	/**
	 * Print the next and the previous part of the series.
	 *
	 * @param \WP_Post|null $post Story. Empty, the story of the page.
	 */
	function change_series_nav( $post = null ): void {
		echo \ChangeSeries\nav_html( \ChangeSeries\fields( $post instanceof \WP_Post ? $post : null ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in the renderer.
	}
}

if ( ! function_exists( 'change_series_posts' ) ) {
	/**
	 * Print the parts of one series.
	 *
	 * @param string               $series The slug or the id of the series.
	 * @param array<string, mixed> $args   limit, title, design.
	 */
	function change_series_posts( string $series, array $args = array() ): void {
		echo \ChangeSeries\posts_html( array_merge( $args, array( 'series' => $series ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in the renderer.
	}
}

if ( ! function_exists( 'change_series_list' ) ) {
	/**
	 * Print every series of the desk.
	 *
	 * @param array<string, mixed> $args limit, title, design.
	 */
	function change_series_list( array $args = array() ): void {
		echo \ChangeSeries\index_html( $args ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in the renderer.
	}
}
