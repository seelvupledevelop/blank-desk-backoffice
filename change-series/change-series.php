<?php
/**
 * Plugin Name:       Change Series
 * Description:       Issues and series of the paper: a series for a story, its place in the series, the series box and the next and previous part, the list of series, the series page, a widget, the order of the parts and the whole-series publish. Works with any theme.
 * Version:           0.1.0
 * Requires at least: 6.6
 * Requires PHP:      8.0
 * Author:            change
 * License:           MIT
 * License URI:       https://opensource.org/licenses/MIT
 * Text Domain:       change-series
 *
 * @package ChangeSeries
 */

declare( strict_types = 1 );

namespace ChangeSeries;

defined( 'ABSPATH' ) || exit;

define( 'CHANGE_SERIES_VERSION', '0.1.0' );
define( 'CHANGE_SERIES_DIR', __DIR__ );
define( 'CHANGE_SERIES_URL', plugin_dir_url( __FILE__ ) );

require_once CHANGE_SERIES_DIR . '/inc/helpers.php';
require_once CHANGE_SERIES_DIR . '/inc/words.php';
require_once CHANGE_SERIES_DIR . '/inc/series.php';
require_once CHANGE_SERIES_DIR . '/inc/render.php';
require_once CHANGE_SERIES_DIR . '/inc/box.php';
require_once CHANGE_SERIES_DIR . '/inc/archive.php';
require_once CHANGE_SERIES_DIR . '/inc/shortcode.php';
require_once CHANGE_SERIES_DIR . '/inc/widget.php';
require_once CHANGE_SERIES_DIR . '/inc/api.php';

if ( is_admin() ) {
	require_once CHANGE_SERIES_DIR . '/inc/screen.php';
}

/**
 * The series address, once, when the plugin turns on.
 */
function activate(): void {
	register_taxonomy_series();

	if ( ! get_option( 'change_series_route' ) ) {
		add_option( 'change_series_route', CHANGE_SERIES_VERSION, '', false );
	}

	flush_rewrite_rules();
}
register_activation_hook( __FILE__, __NAMESPACE__ . '\\activate' );

/**
 * A new version may bring a new address. The flush runs once for each version.
 */
function maybe_flush(): void {
	if ( get_option( 'change_series_route' ) === CHANGE_SERIES_VERSION ) {
		return;
	}

	update_option( 'change_series_route', CHANGE_SERIES_VERSION, false );
	flush_rewrite_rules();
}
add_action( 'init', __NAMESPACE__ . '\\maybe_flush', 30 );
