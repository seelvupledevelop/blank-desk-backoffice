<?php
/**
 * The plain calls of the market plugin. A theme calls these names, so the
 * theme needs no knowledge of the namespace of the plugin.
 *
 * Every call stands behind function_exists() and returns a string, or an
 * empty string when the part has nothing to show. A theme prints the answer.
 *
 * @package ChangeMarket
 */

declare( strict_types = 1 );

defined( 'ABSPATH' ) || exit;

if ( ! function_exists( 'change_market_ticker' ) ) {
	/**
	 * The price ticker of the desk.
	 *
	 * @param array<string, mixed> $args kind, label, move, speed.
	 */
	function change_market_ticker( array $args = array() ): string {
		return \ChangeMarket\ticker_html( $args );
	}
}

if ( ! function_exists( 'change_market_quotes' ) ) {
	/**
	 * Quote cards or a screener table.
	 *
	 * @param string               $symbols Comma separated symbols.
	 * @param array<string, mixed> $args    kind, layout, label.
	 */
	function change_market_quotes( string $symbols = '', array $args = array() ): string {
		if ( '' === trim( $symbols ) ) {
			$symbols = (string) \ChangeMarket\settings()['stocks'];
		}

		return \ChangeMarket\quotes_html( $symbols, $args );
	}
}

if ( ! function_exists( 'change_market_coins' ) ) {
	/**
	 * The list of the top coins.
	 *
	 * @param int                  $limit How many coins.
	 * @param array<string, mixed> $args  label.
	 */
	function change_market_coins( int $limit = 10, array $args = array() ): string {
		$args['limit'] = $limit;

		return \ChangeMarket\coins_html( $args );
	}
}

if ( ! function_exists( 'change_market_convert' ) ) {
	/**
	 * The currency converter.
	 *
	 * @param array<string, mixed> $args amount, from, to.
	 */
	function change_market_convert( array $args = array() ): string {
		return \ChangeMarket\convert_html( $args );
	}
}

if ( ! function_exists( 'change_market_chart' ) ) {
	/**
	 * The chart of one symbol.
	 *
	 * @param string               $symbol Such as NASDAQ:AAPL.
	 * @param array<string, mixed> $args   height, interval.
	 */
	function change_market_chart( string $symbol = 'NASDAQ:AAPL', array $args = array() ): string {
		return \ChangeMarket\chart_html( $symbol, $args );
	}
}

if ( ! function_exists( 'change_market_screener' ) ) {
	/**
	 * The screener of a market.
	 *
	 * @param array<string, mixed> $args market, height.
	 */
	function change_market_screener( array $args = array() ): string {
		return \ChangeMarket\screener_html( $args );
	}
}

if ( ! function_exists( 'change_market_heatmap' ) ) {
	/**
	 * The heatmap of the shares or the coins.
	 *
	 * @param array<string, mixed> $args market, height.
	 */
	function change_market_heatmap( array $args = array() ): string {
		return \ChangeMarket\heatmap_html( $args );
	}
}

if ( ! function_exists( 'change_market_calendar' ) ) {
	/**
	 * The economic calendar.
	 *
	 * @param array<string, mixed> $args height, countries.
	 */
	function change_market_calendar( array $args = array() ): string {
		return \ChangeMarket\calendar_html( $args );
	}
}

if ( ! function_exists( 'change_market_news' ) ) {
	/**
	 * The market news of TradingView.
	 *
	 * @param array<string, mixed> $args height.
	 */
	function change_market_news( array $args = array() ): string {
		return \ChangeMarket\market_news_html( $args );
	}
}

if ( ! function_exists( 'change_market_news_ticker' ) ) {
	/**
	 * The newest stories of the paper in a moving line.
	 *
	 * @param array<string, mixed> $args limit, section, label, move, speed.
	 */
	function change_market_news_ticker( array $args = array() ): string {
		return \ChangeMarket\paper_ticker_html( $args );
	}
}

if ( ! function_exists( 'change_market_quote' ) ) {
	/**
	 * The numbers of one share, for a theme that builds its own card.
	 *
	 * @param string $symbol The symbol.
	 * @return array<string, mixed> symbol, name, price, change, percent, currency.
	 */
	function change_market_quote( string $symbol = 'AAPL' ): array {
		$rows = \ChangeMarket\stock_quotes( \ChangeMarket\stock_symbols( $symbol ) );

		return array() === $rows ? array() : (array) $rows[0];
	}
}
