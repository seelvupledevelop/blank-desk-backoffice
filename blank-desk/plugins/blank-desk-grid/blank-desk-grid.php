<?php
/**
 * Plugin Name: Blank Desk Grid Elements
 * Description:       A newspaper page as a grid of elements: four columns (1-4) and six rows (A-F), the same names on desktop, tablet and mobile. Hermes AI reads the page as a worksheet and rearranges it: pins articles, creates carousels, moves and resizes widgets.
 * Version:           0.3.0
 * Requires at least: 6.6
 * Requires PHP:      8.0
 * Author:            Blank Desk
 * License:           MIT
 * License URI:       https://opensource.org/licenses/MIT
 * Text Domain:       blank-desk-grid
 *
 * @package BlankDesk\Grid
 */

declare( strict_types = 1 );

namespace BlankDesk\Grid;

defined( 'ABSPATH' ) || exit;

define( 'BDG_VERSION', '0.3.0' );
define( 'BDG_DIR', __DIR__ );
define( 'BDG_URL', plugin_dir_url( __FILE__ ) );

require_once BDG_DIR . '/includes/helpers.php';
require_once BDG_DIR . '/includes/store.php';
require_once BDG_DIR . '/includes/worksheet.php';
require_once BDG_DIR . '/includes/render.php';
require_once BDG_DIR . '/includes/rest.php';
require_once BDG_DIR . '/includes/hermes.php';
require_once BDG_DIR . '/includes/admin.php';
require_once BDG_DIR . '/includes/block.php';
require_once BDG_DIR . '/includes/seed.php';
require_once BDG_DIR . '/includes/webhook.php';

register_activation_hook(
	__FILE__,
	static function (): void {
		bdg_install();
	}
);

add_action(
	'plugins_loaded',
	static function (): void {
		if ( get_option( 'bdg_version' ) !== BDG_VERSION ) {
			bdg_install();
		}
	}
);
