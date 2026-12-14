<?php
/**
 * Plugin Name:       Change Market
 * Description:       The markets of the paper: a moving or still price ticker, quote cards, a screener table, the coins list, a currency converter, a chart, a heatmap, the economic calendar, the market news and a news ticker of the paper, with one shortcode each and plain calls for any theme. Works with any theme.
 * Version:           0.4.0
 * Requires at least: 6.6
 * Requires PHP:      8.0
 * Author:            change
 * License:           MIT
 * License URI:       https://opensource.org/licenses/MIT
 * Text Domain:       change-market
 *
 * @package ChangeMarket
 */

declare( strict_types = 1 );

namespace ChangeMarket;

defined( 'ABSPATH' ) || exit;

define( 'CHANGE_MARKET_VERSION', '0.4.0' );
define( 'CHANGE_MARKET_DIR', __DIR__ );
define( 'CHANGE_MARKET_URL', plugin_dir_url( __FILE__ ) );

require_once CHANGE_MARKET_DIR . '/inc/helpers.php';
require_once CHANGE_MARKET_DIR . '/inc/data.php';
require_once CHANGE_MARKET_DIR . '/inc/render.php';
require_once CHANGE_MARKET_DIR . '/inc/embed.php';
require_once CHANGE_MARKET_DIR . '/inc/shortcode.php';
require_once CHANGE_MARKET_DIR . '/inc/api.php';

if ( is_admin() ) {
	require_once CHANGE_MARKET_DIR . '/inc/settings.php';
}
