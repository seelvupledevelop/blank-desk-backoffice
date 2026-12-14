<?php
/**
 * Plugin Name:       Change Blocks
 * Description:       The front page of the paper as widgets: a grid of stories, a row of compact cards, one line per story, a section head, a ticker, a carousel, the price tape at the top or at a side. Three looks. It works with any theme, and a theme changes nothing. Backend only.
 * Version:           0.7.0
 * Requires at least: 6.6
 * Requires PHP:      8.0
 * Author:            change
 * License:           MIT
 * License URI:       https://opensource.org/licenses/MIT
 * Text Domain:       change-blocks
 *
 * @package ChangeBlocks
 */

declare( strict_types = 1 );

namespace ChangeBlocks;

defined( 'ABSPATH' ) || exit;

define( 'CHANGE_BLOCKS_VERSION', '0.7.0' );
define( 'CHANGE_BLOCKS_DIR', __DIR__ );
define( 'CHANGE_BLOCKS_URL', plugin_dir_url( __FILE__ ) );

require_once CHANGE_BLOCKS_DIR . '/inc/helpers.php';
require_once CHANGE_BLOCKS_DIR . '/inc/looks.php';
require_once CHANGE_BLOCKS_DIR . '/inc/query.php';
require_once CHANGE_BLOCKS_DIR . '/inc/render.php';
require_once CHANGE_BLOCKS_DIR . '/inc/blocks.php';
require_once CHANGE_BLOCKS_DIR . '/inc/market.php';
require_once CHANGE_BLOCKS_DIR . '/inc/place.php';
require_once CHANGE_BLOCKS_DIR . '/inc/api.php';
require_once CHANGE_BLOCKS_DIR . '/inc/command.php';
require_once CHANGE_BLOCKS_DIR . '/inc/rest.php';
require_once CHANGE_BLOCKS_DIR . '/inc/cli.php';
require_once CHANGE_BLOCKS_DIR . '/inc/screen.php';
require_once CHANGE_BLOCKS_DIR . '/inc/setup.php';

/*
 * The readable URL lives in the rules of WordPress. One flush at activation
 * makes /change-block/catalog work without a second visit to the settings.
 */
register_activation_hook(
	__FILE__,
	static function (): void {
		\ChangeBlocks\readable_rules();
		flush_rewrite_rules();
	}
);
