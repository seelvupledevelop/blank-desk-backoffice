<?php
/**
 * Plugin Name: Blank Desk Market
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

/**
 * Refresh: drop cached market answers and stamp the refresh time.
 */
add_action( 'plugins_loaded', static function (): void {
	if ( ! function_exists( 'bd_hermes_register_command' ) ) {
		return;
	}
	\bd_hermes_register_command( 'market-refresh', array(
		'description' => 'Refresh market data caches: clears stock, coin, currency and calendar transients and records the refresh time.',
		'ability' => 'market:write', 'kind' => 'write', 'maps_to' => 'market',
		'schema' => array( 'type' => 'object', 'properties' => array( 'dry_run' => array( 'type' => 'boolean' ) ) ),
		'handler' => static function ( array $args, int $uid ): array {
			global $wpdb;
			$like = $wpdb->esc_like( '_transient_change_market_' ) . '%';
			$names = $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s", $like ) ) ?: array();
			$cleared = 0;
			foreach ( $names as $name ) {
				$key = substr( (string) $name, strlen( '_transient_' ) );
				if ( delete_transient( $key ) ) $cleared++;
			}
			$at = time();
			update_option( 'change_market_last_refresh', $at, false );
			$s = \ChangeMarket\settings();
			return array( 'ok' => true, 'cleared' => $cleared, 'refreshed_at' => gmdate( 'c', $at ), 'source' => (string) ( $s['source'] ?? 'none' ) );
		},
	) );
}, 20 );
