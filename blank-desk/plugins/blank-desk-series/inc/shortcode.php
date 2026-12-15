<?php
/**
 * The shortcodes a writer drops in a story or a page.
 *
 *   [change_series_box]                     the box of the series of the story
 *   [change_series_box design="paper"]      the same, in a printed look
 *   [change_series_nav]                     the next and previous part
 *   [change_series_posts series="the-name"] the parts of one series
 *   [change_series_list limit="12"]         every series of the desk
 *
 * @package ChangeSeries
 */

declare( strict_types = 1 );

namespace ChangeSeries;

defined( 'ABSPATH' ) || exit;

add_shortcode( 'change_series_box', __NAMESPACE__ . '\\shortcode' );
add_shortcode( 'change_series_nav', __NAMESPACE__ . '\\shortcode' );
add_shortcode( 'change_series_posts', __NAMESPACE__ . '\\shortcode' );
add_shortcode( 'change_series_list', __NAMESPACE__ . '\\shortcode' );

/**
 * Run one shortcode.
 *
 * @param array<string, mixed>|string $atts The attributes.
 * @param string|null                 $content The text between the tags.
 * @param string                      $tag  The shortcode.
 */
function shortcode( $atts = array(), $content = null, string $tag = '' ): string {
	$atts = is_array( $atts ) ? array_change_key_case( $atts, CASE_LOWER ) : array();

	switch ( $tag ) {
		case 'change_series_box':
			$atts = shortcode_atts(
				array(
					'design'    => (string) settings()['design'],
					'show_list' => '1',
					'show_nav'  => '1',
					'limit'     => '50',
				),
				$atts,
				'change_series_box'
			);

			$GLOBALS['change_series_box_shown'] = true;

			return box_html(
				get_post(),
				array(
					'design'    => (string) $atts['design'],
					'show_list' => flag( $atts['show_list'] ),
					'show_nav'  => flag( $atts['show_nav'] ),
					'limit'     => (int) $atts['limit'],
				)
			);

		case 'change_series_nav':
			return nav_html( fields( get_post() ) );

		case 'change_series_posts':
			$atts = shortcode_atts(
				array(
					'series' => '',
					'limit'  => '20',
					'title'  => '',
					'design' => (string) settings()['design'],
				),
				$atts,
				'change_series_posts'
			);

			return posts_html(
				array(
					'series' => (string) $atts['series'],
					'limit'  => (int) $atts['limit'],
					'title'  => (string) $atts['title'],
					'design' => (string) $atts['design'],
				)
			);

		case 'change_series_list':
			$atts = shortcode_atts(
				array(
					'limit'  => '12',
					'title'  => '',
					'design' => (string) settings()['design'],
				),
				$atts,
				'change_series_list'
			);

			return index_html(
				array(
					'limit'  => (int) $atts['limit'],
					'title'  => (string) $atts['title'],
					'design' => (string) $atts['design'],
				)
			);
	}

	return '';
}
