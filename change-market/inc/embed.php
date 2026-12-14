<?php
/**
 * The embeds: the chart, the screener, the heatmap, the economic calendar and
 * the market news come from TradingView, which needs no key. The news ticker
 * of the paper comes from the stories of the desk.
 *
 * @package ChangeMarket
 */

declare( strict_types = 1 );

namespace ChangeMarket;

defined( 'ABSPATH' ) || exit;

/**
 * The language of an embed.
 */
function widget_locale(): string {
	return is_english() ? 'en' : 'hu_HU';
}

/**
 * The theme of an embed.
 */
function widget_theme(): string {
	return 'dark' === (string) settings()['theme'] ? 'dark' : 'light';
}

/**
 * One embed: a script of TradingView and the JSON it reads. The JSON is a
 * child of the script tag, as the widget asks.
 *
 * @param string               $widget The name of the widget file.
 * @param array<string, mixed> $config The settings of the widget.
 * @param string               $class  One more class for the frame.
 */
function embed_html( string $widget, array $config = array(), string $class = '' ): string {
	$json = wp_json_encode( $config, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
	$json = is_string( $json ) ? $json : '{}';
	$src  = 'https://s3.tradingview.com/external-embedding/embed-widget-' . sanitize_key( $widget ) . '.js';

	return '<div class="change-market change-embed change-embed--' . esc_attr( $class ) . '">'
		. '<div class="tradingview-widget-container">'
		. '<div class="tradingview-widget-container__widget"></div>'
		. '<script type="text/javascript" src="' . esc_url( $src ) . '" async>' . $json . '</script>' // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON, tags and ampersands escaped.
		. '</div></div>';
}

/**
 * The chart of one symbol.
 *
 * @param array<string, mixed> $args height, interval.
 */
function chart_html( string $symbol, array $args = array() ): string {
	$symbol = (string) preg_replace( '/[^A-Za-z0-9:._\-\^=]/', '', $symbol );

	if ( '' === $symbol ) {
		return '';
	}

	$args = wp_parse_args(
		$args,
		array(
			'height'   => 420,
			'interval' => 'D',
		)
	);
	$interval = in_array( (string) $args['interval'], array( '1', '5', '15', '30', '60', '240', 'D', 'W', 'M' ), true ) ? (string) $args['interval'] : 'D';

	$config = array(
		'symbol'              => $symbol,
		'interval'            => $interval,
		'timezone'            => 'Etc/UTC',
		'theme'               => widget_theme(),
		'style'               => '1',
		'locale'              => widget_locale(),
		'allow_symbol_change' => true,
		'hide_side_toolbar'   => false,
		'withdateranges'      => true,
		'width'               => '100%',
		'height'              => max( 240, min( 800, (int) $args['height'] ) ),
	);

	return embed_html( 'advanced-chart', (array) apply_filters( 'change_market_chart_config', $config, $symbol ), 'chart' );
}

/**
 * The screener of a market.
 *
 * @param array<string, mixed> $args market, height.
 */
function screener_html( array $args = array() ): string {
	$args = wp_parse_args(
		$args,
		array(
			'market' => 'stocks',
			'height' => 490,
		)
	);

	$map    = array(
		'stocks' => 'america',
		'crypto' => 'crypto',
		'forex'  => 'forex',
	);
	$market = $map[ (string) $args['market'] ] ?? 'america';

	$config = array(
		'width'         => '100%',
		'height'        => max( 300, min( 800, (int) $args['height'] ) ),
		'defaultColumn' => 'overview',
		'defaultScreen' => 'general',
		'market'        => $market,
		'showToolbar'   => true,
		'colorTheme'    => widget_theme(),
		'locale'        => widget_locale(),
	);

	return embed_html( 'screener', (array) apply_filters( 'change_market_screener_config', $config, $market ), 'screener' );
}

/**
 * The heatmap of the shares or the coins.
 *
 * @param array<string, mixed> $args market, height.
 */
function heatmap_html( array $args = array() ): string {
	$args = wp_parse_args(
		$args,
		array(
			'market' => 'stocks',
			'height' => 500,
		)
	);

	$crypto = 'crypto' === $args['market'];
	$config = array(
		'dataSource'       => $crypto ? 'Crypto' : 'SPX500',
		'blockSize'        => $crypto ? 'market_cap_calc' : 'market_cap_basic',
		'blockColor'       => 'change',
		'locale'           => widget_locale(),
		'symbolUrl'        => '',
		'colorTheme'       => widget_theme(),
		'hasTopBar'        => true,
		'isDataSetEnabled' => true,
		'isZoomEnabled'    => true,
		'hasSymbolTooltip' => true,
		'width'            => '100%',
		'height'           => max( 300, min( 800, (int) $args['height'] ) ),
	);

	return embed_html(
		$crypto ? 'crypto-coins-heatmap' : 'stock-heatmap',
		(array) apply_filters( 'change_market_heatmap_config', $config, $crypto ),
		'heatmap'
	);
}

/**
 * The economic calendar.
 *
 * @param array<string, mixed> $args height, countries.
 */
function calendar_html( array $args = array() ): string {
	$args      = wp_parse_args(
		$args,
		array(
			'height'    => 500,
			'countries' => 'us,eu,gb,jp,cn,de,hu',
		)
	);
	$countries = (string) preg_replace( '/[^a-z,]/', '', strtolower( (string) $args['countries'] ) );

	$config = array(
		'colorTheme'       => widget_theme(),
		'isTransparent'    => false,
		'width'            => '100%',
		'height'           => max( 300, min( 800, (int) $args['height'] ) ),
		'locale'           => widget_locale(),
		'importanceFilter' => '-1,0,1',
		'countryFilter'    => '' !== $countries ? $countries : 'us,eu,gb,jp,cn,hu',
	);

	return embed_html( 'events', (array) apply_filters( 'change_market_calendar_config', $config ), 'calendar' );
}

/**
 * The market news of TradingView.
 *
 * @param array<string, mixed> $args height.
 */
function market_news_html( array $args = array() ): string {
	$args   = wp_parse_args( $args, array( 'height' => 500 ) );
	$config = array(
		'feedMode'      => 'all_symbols',
		'isTransparent' => false,
		'displayMode'   => 'regular',
		'width'         => '100%',
		'height'        => max( 300, min( 800, (int) $args['height'] ) ),
		'colorTheme'    => widget_theme(),
		'locale'        => widget_locale(),
	);

	return embed_html( 'timeline', (array) apply_filters( 'change_market_news_config', $config ), 'news' );
}

/**
 * The news ticker of the paper: the newest stories, in a moving line.
 *
 * @param array<string, mixed> $args limit, section, label, move, speed.
 */
function paper_ticker_html( array $args = array() ): string {
	$args = wp_parse_args(
		$args,
		array(
			'limit'   => 8,
			'section' => '',
			'label'   => desk_t( 'Friss', 'Latest' ),
			'move'    => true,
			'speed'   => 60,
			'design'  => 'plain',
		)
	);

	$design = design_of( (string) $args['design'] );

	$query = array(
		'posts_per_page'      => max( 1, min( 20, (int) $args['limit'] ) ),
		'post_status'         => 'publish',
		'ignore_sticky_posts' => true,
		'no_found_rows'       => true,
	);

	if ( '' !== (string) $args['section'] ) {
		$query['category_name'] = sanitize_title( (string) $args['section'] );
	}

	$stories = get_posts( $query );

	if ( array() === $stories ) {
		return '';
	}

	$items = '';
	foreach ( $stories as $story ) {
		$items .= '<a class="change-ticker__item change-ticker__item--news" href="' . esc_url( (string) get_permalink( $story ) ) . '">'
			. '<time class="change-ticker__time" datetime="' . esc_attr( (string) get_the_date( 'c', $story ) ) . '">' . esc_html( (string) get_the_date( 'H:i', $story ) ) . '</time>'
			. '<span class="change-ticker__headline">' . esc_html( (string) get_the_title( $story ) ) . '</span>'
			. '</a>';
	}

	$move  = (bool) $args['move'];
	$speed = max( 20, min( 180, (int) $args['speed'] ) );
	$label = '' !== (string) $args['label']
		? '<span class="change-market__label">' . esc_html( (string) $args['label'] ) . '</span>'
		: '';

	return '<div class="change-market change-market--' . esc_attr( $design ) . ' change-ticker change-ticker--paper' . esc_attr( $move ? ' change-ticker--moving' : ' change-ticker--still' ) . '">'
		. $label
		. '<div class="change-ticker__window"><div class="change-ticker__track" style="--change-market-speed:' . esc_attr( (string) $speed ) . 's">'
		. '<span class="change-ticker__group">' . $items . '</span>'
		. ( $move ? '<span class="change-ticker__group" aria-hidden="true">' . $items . '</span>' : '' )
		. '</div></div></div>';
}
