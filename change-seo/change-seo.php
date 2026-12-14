<?php
/**
 * Plugin Name:       Change SEO
 * Description:       On-site search optimisation for the paper: titles, descriptions, canonical links, robots, schema, a site audit and a full sitemap suite (index, per type, news, video, images, own addresses, feed, IndexNow). It prints its tags through the head hook, or before </head> on a theme that calls no head hook.
 * Version:           0.3.0
 * Requires at least: 6.6
 * Requires PHP:      8.0
 * Author:            change
 * License:           MIT
 * License URI:       https://opensource.org/licenses/MIT
 * Text Domain:       change-seo
 *
 * @package ChangeSeo
 */

declare( strict_types = 1 );

namespace ChangeSeo;

defined( 'ABSPATH' ) || exit;

define( 'CHANGE_SEO_VERSION', '0.3.0' );
define( 'CHANGE_SEO_DIR', __DIR__ );
define( 'CHANGE_SEO_URL', plugin_dir_url( __FILE__ ) );

require_once CHANGE_SEO_DIR . '/inc/helpers.php';
require_once CHANGE_SEO_DIR . '/inc/output.php';
require_once CHANGE_SEO_DIR . '/inc/video.php';
require_once CHANGE_SEO_DIR . '/inc/head-buffer.php';
require_once CHANGE_SEO_DIR . '/inc/score.php';
require_once CHANGE_SEO_DIR . '/inc/auto.php';
require_once CHANGE_SEO_DIR . '/inc/fields.php';
require_once CHANGE_SEO_DIR . '/inc/audit.php';
require_once CHANGE_SEO_DIR . '/inc/settings.php';
require_once CHANGE_SEO_DIR . '/inc/sitemap/engine.php';
require_once CHANGE_SEO_DIR . '/inc/api.php';

/**
 * The settings and the mark, once, when the plugin turns on.
 */
function activate(): void {
	if ( false === get_option( 'change_seo', false ) ) {
		add_option( 'change_seo', defaults(), '', false );
	}

	update_option( 'change_seo_active', 1, false );
}
register_activation_hook( __FILE__, __NAMESPACE__ . '\\activate' );

/**
 * The mark is gone when someone turns the plugin off.
 */
function deactivate(): void {
	delete_option( 'change_seo_active' );
}
register_deactivation_hook( __FILE__, __NAMESPACE__ . '\\deactivate' );
