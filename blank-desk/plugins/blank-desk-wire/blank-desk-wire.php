<?php
/**
 * Plugin Name: Blank Desk Wire
 * Description:       The wire of the paper: the strip line (date, name day, issue, weather, exchange rates) and the editions, with one call for any theme. Works with any theme and runs no design of its own.
 * Version:           0.1.0
 * Requires at least: 6.6
 * Requires PHP:      8.0
 * Author:            change
 * License:           MIT
 * License URI:       https://opensource.org/licenses/MIT
 * Text Domain:       change-wire
 *
 * @package ChangeWire
 */

declare( strict_types = 1 );

namespace ChangeWire;

defined( 'ABSPATH' ) || exit;

define( 'CHANGE_WIRE_VERSION', '0.1.0' );
define( 'CHANGE_WIRE_DIR', __DIR__ );
define( 'CHANGE_WIRE_URL', plugin_dir_url( __FILE__ ) );

require_once CHANGE_WIRE_DIR . '/inc/helpers.php';
require_once CHANGE_WIRE_DIR . '/inc/name-days.php';
require_once CHANGE_WIRE_DIR . '/inc/rates.php';
require_once CHANGE_WIRE_DIR . '/inc/weather.php';
require_once CHANGE_WIRE_DIR . '/inc/editions.php';
require_once CHANGE_WIRE_DIR . '/inc/time.php';
require_once CHANGE_WIRE_DIR . '/inc/strip.php';
require_once CHANGE_WIRE_DIR . '/inc/api.php';

/**
 * Refresh: drop cached rates and weather answers and stamp the refresh time.
 */
add_action( 'plugins_loaded', static function (): void {
	if ( ! function_exists( 'bd_hermes_register_command' ) ) {
		return;
	}
	\bd_hermes_register_command( 'wire-refresh', array(
		'description' => 'Refresh wire data caches: clears exchange rate and weather transients and records the refresh time.',
		'ability' => 'wire:write', 'kind' => 'write', 'maps_to' => 'wire',
		'schema' => array( 'type' => 'object', 'properties' => array( 'dry_run' => array( 'type' => 'boolean' ) ) ),
		'handler' => static function ( array $args, int $uid ): array {
			global $wpdb;
			$cleared = delete_transient( 'change_rates' ) ? 1 : 0;
			$like = $wpdb->esc_like( '_transient_change_weather_' ) . '%';
			$names = $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s", $like ) ) ?: array();
			foreach ( $names as $name ) {
				$key = substr( (string) $name, strlen( '_transient_' ) );
				if ( delete_transient( $key ) ) $cleared++;
			}
			$at = time();
			update_option( 'change_wire_last_refresh', $at, false );
			return array( 'ok' => true, 'cleared' => $cleared, 'refreshed_at' => gmdate( 'c', $at ) );
		},
	) );
}, 20 );
