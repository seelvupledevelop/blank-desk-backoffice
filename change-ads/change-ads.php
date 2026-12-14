<?php
/**
 * Plugin Name:       Change Ads
 * Description:       Advertising of the paper: the own adverts of the desk as islands with a video, a moving background, a picture or a text, a place, the pages they run on, the days, the numbers, plus Google AdSense or Google Ad Manager, a test box without an account, ads.txt and one call a theme makes. Works with any theme.
 * Version:           0.4.0
 * Requires at least: 6.6
 * Requires PHP:      8.0
 * Author:            change
 * License:           MIT
 * License URI:       https://opensource.org/licenses/MIT
 * Text Domain:       change-ads
 *
 * @package ChangeAds
 */

declare( strict_types = 1 );

namespace ChangeAds;

defined( 'ABSPATH' ) || exit;

define( 'CHANGE_ADS_VERSION', '0.4.0' );
define( 'CHANGE_ADS_DIR', __DIR__ );
define( 'CHANGE_ADS_URL', plugin_dir_url( __FILE__ ) );

require_once CHANGE_ADS_DIR . '/inc/helpers.php';
require_once CHANGE_ADS_DIR . '/inc/languages.php';
require_once CHANGE_ADS_DIR . '/inc/islands.php';
require_once CHANGE_ADS_DIR . '/inc/adverts.php';
require_once CHANGE_ADS_DIR . '/inc/settings.php';
require_once CHANGE_ADS_DIR . '/inc/front.php';
require_once CHANGE_ADS_DIR . '/inc/api.php';
require_once CHANGE_ADS_DIR . '/inc/api-rest.php';
require_once CHANGE_ADS_DIR . '/inc/cli.php';

/**
 * The menu line of the advertising settings, under the stories.
 */
function ads_menu(): void {
	add_submenu_page(
		'edit.php',
		desk_t( 'Hirdetés', 'Advertising' ),
		desk_t( 'Hirdetés', 'Advertising' ),
		'manage_options',
		'change-ads',
		__NAMESPACE__ . '\\screen_settings'
	);
}
add_action( 'admin_menu', __NAMESPACE__ . '\\ads_menu', 12 );
