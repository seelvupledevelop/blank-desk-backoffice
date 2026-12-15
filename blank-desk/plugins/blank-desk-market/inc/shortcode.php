<?php
/**
 * The shortcodes a writer drops in a story or a page.
 *
 *   [change_ticker]                          the moving tape of the desk
 *   [change_ticker kind="crypto" move="0"]   a still line of the coins
 *   [change_quotes symbols="AAPL,MSFT"]      cards
 *   [change_quotes symbols="AAPL,MSFT" layout="table"]
 *   [change_coins limit="10"]                the top coins
 *   [change_convert amount="100" from="EUR" to="USD"]
 *   [change_chart symbol="NASDAQ:AAPL"]      a chart
 *   [change_screener market="stocks"]        a screener
 *   [change_heatmap market="crypto"]         a heatmap
 *   [change_calendar]                        the economic calendar
 *   [change_market_news]                     the market news
 *   [change_news_ticker limit="6"]           the newest stories of the paper
 *
 * @package ChangeMarket
 */

declare( strict_types = 1 );

namespace ChangeMarket;

defined( 'ABSPATH' ) || exit;

add_shortcode( 'change_ticker', __NAMESPACE__ . '\\shortcode' );
add_shortcode( 'change_quotes', __NAMESPACE__ . '\\shortcode' );
add_shortcode( 'change_coins', __NAMESPACE__ . '\\shortcode' );
add_shortcode( 'change_convert', __NAMESPACE__ . '\\shortcode' );
add_shortcode( 'change_chart', __NAMESPACE__ . '\\shortcode' );
add_shortcode( 'change_screener', __NAMESPACE__ . '\\shortcode' );
add_shortcode( 'change_heatmap', __NAMESPACE__ . '\\shortcode' );
add_shortcode( 'change_calendar', __NAMESPACE__ . '\\shortcode' );
add_shortcode( 'change_market_news', __NAMESPACE__ . '\\shortcode' );
add_shortcode( 'change_news_ticker', __NAMESPACE__ . '\\shortcode' );

/**
 * Is a switch on? Accepts 1, true, yes, on and an empty attribute.
 *
 * @param mixed $value   The attribute.
 * @param bool  $default The answer when the writer says nothing.
 */
function flag( $value, bool $default = true ): bool {
	if ( null === $value || '' === $value ) {
		return $default;
	}

	return (bool) filter_var( (string) $value, FILTER_VALIDATE_BOOLEAN );
}

/**
 * Run one shortcode.
 *
 * @param array<string, mixed>|string $atts    The attributes.
 * @param string|null                 $content The text between the tags.
 * @param string                      $tag     The shortcode.
 */
function shortcode( $atts = array(), $content = null, string $tag = '' ): string {
	$atts = is_array( $atts ) ? $atts : array();
	$atts = array_change_key_case( $atts, CASE_LOWER );

	switch ( $tag ) {
		case 'change_ticker':
			$atts = shortcode_atts(
				array(
					'kind'   => 'all',
					'label'  => desk_t( 'Piac', 'Markets' ),
					'move'   => '1',
					'speed'  => (string) settings()['speed'],
					'design' => 'plain',
				),
				$atts,
				'change_ticker'
			);

			return ticker_html(
				array(
					'kind'   => (string) $atts['kind'],
					'label'  => (string) $atts['label'],
					'move'   => flag( $atts['move'] ),
					'speed'  => (int) $atts['speed'],
					'design' => (string) $atts['design'],
				)
			);

		case 'change_quotes':
			$atts = shortcode_atts(
				array(
					'symbols' => '',
					'kind'    => 'stocks',
					'layout'  => 'cards',
					'label'   => '',
					'design'  => 'plain',
				),
				$atts,
				'change_quotes'
			);
			$fallback = 'crypto' === $atts['kind'] ? (string) settings()['coins'] : (string) settings()['stocks'];
			$list     = '' !== trim( (string) $atts['symbols'] ) ? (string) $atts['symbols'] : $fallback;

			return quotes_html(
				$list,
				array(
					'kind'   => (string) $atts['kind'],
					'layout' => (string) $atts['layout'],
					'label'  => (string) $atts['label'],
					'design' => (string) $atts['design'],
				)
			);

		case 'change_coins':
			$atts = shortcode_atts(
				array(
					'limit'  => '10',
					'label'  => '',
					'design' => 'plain',
				),
				$atts,
				'change_coins'
			);

			return coins_html(
				array(
					'limit'  => (int) $atts['limit'],
					'label'  => (string) $atts['label'],
					'design' => (string) $atts['design'],
				)
			);

		case 'change_convert':
			$atts = shortcode_atts(
				array(
					'amount' => '100',
					'from'   => (string) settings()['currency'],
					'to'     => 'USD',
					'design' => 'plain',
				),
				$atts,
				'change_convert'
			);

			return convert_html(
				array(
					'amount' => (float) str_replace( ',', '.', (string) $atts['amount'] ),
					'from'   => (string) $atts['from'],
					'to'     => (string) $atts['to'],
					'design' => (string) $atts['design'],
				)
			);

		case 'change_chart':
			$atts = shortcode_atts(
				array(
					'symbol'   => 'NASDAQ:AAPL',
					'height'   => '420',
					'interval' => 'D',
				),
				$atts,
				'change_chart'
			);

			return chart_html(
				(string) $atts['symbol'],
				array(
					'height'   => (int) $atts['height'],
					'interval' => (string) $atts['interval'],
				)
			);

		case 'change_screener':
			$atts = shortcode_atts(
				array(
					'market' => 'stocks',
					'height' => '490',
				),
				$atts,
				'change_screener'
			);

			return screener_html(
				array(
					'market' => (string) $atts['market'],
					'height' => (int) $atts['height'],
				)
			);

		case 'change_heatmap':
			$atts = shortcode_atts(
				array(
					'market' => 'stocks',
					'height' => '500',
				),
				$atts,
				'change_heatmap'
			);

			return heatmap_html(
				array(
					'market' => (string) $atts['market'],
					'height' => (int) $atts['height'],
				)
			);

		case 'change_calendar':
			$atts = shortcode_atts(
				array(
					'height'    => '500',
					'countries' => 'us,eu,gb,jp,cn,hu',
				),
				$atts,
				'change_calendar'
			);

			return calendar_html(
				array(
					'height'    => (int) $atts['height'],
					'countries' => (string) $atts['countries'],
				)
			);

		case 'change_market_news':
			$atts = shortcode_atts( array( 'height' => '500' ), $atts, 'change_market_news' );

			return market_news_html( array( 'height' => (int) $atts['height'] ) );

		case 'change_news_ticker':
			$atts = shortcode_atts(
				array(
					'limit'   => '8',
					'section' => '',
					'label'   => desk_t( 'Friss', 'Latest' ),
					'move'    => '1',
					'speed'   => '60',
					'design'  => 'plain',
				),
				$atts,
				'change_news_ticker'
			);

			return paper_ticker_html(
				array(
					'limit'   => (int) $atts['limit'],
					'section' => (string) $atts['section'],
					'label'   => (string) $atts['label'],
					'move'    => flag( $atts['move'] ),
					'speed'   => (int) $atts['speed'],
					'design'  => (string) $atts['design'],
				)
			);
	}

	return '';
}
