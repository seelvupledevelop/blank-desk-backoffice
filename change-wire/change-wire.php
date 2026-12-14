<?php
/**
 * Plugin Name:       Change Wire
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
require_once CHANGE_WIRE_DIR . '/inc/strip.php';
require_once CHANGE_WIRE_DIR . '/inc/api.php';
