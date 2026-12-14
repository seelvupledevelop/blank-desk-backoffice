<?php
/**
 * Plugin Name:       Change Editorial
 * Description:       The editorial desk of the paper: roles, the approval rule, the review queue, the review marks, the issue line, the starter content, the front page plan, the sections, the team and the log. Works with any theme.
 * Version:           0.4.5
 * Requires at least: 6.6
 * Requires PHP:      8.0
 * Author:            change
 * License:           MIT
 * License URI:       https://opensource.org/licenses/MIT
 * Text Domain:       change-editorial
 *
 * @package ChangeEditorial
 */

declare( strict_types = 1 );

namespace ChangeEditorial;

defined( 'ABSPATH' ) || exit;

define( 'CHANGE_EDITORIAL_VERSION', '0.4.5' );
define( 'CHANGE_EDITORIAL_DIR', __DIR__ );
define( 'CHANGE_EDITORIAL_URL', plugin_dir_url( __FILE__ ) );

require_once CHANGE_EDITORIAL_DIR . '/inc/helpers.php';
require_once CHANGE_EDITORIAL_DIR . '/inc/languages.php';
require_once CHANGE_EDITORIAL_DIR . '/inc/starter-words.php';
require_once CHANGE_EDITORIAL_DIR . '/inc/roles.php';
require_once CHANGE_EDITORIAL_DIR . '/inc/approval.php';
require_once CHANGE_EDITORIAL_DIR . '/inc/review.php';
require_once CHANGE_EDITORIAL_DIR . '/inc/sections.php';
require_once CHANGE_EDITORIAL_DIR . '/inc/marks.php';
require_once CHANGE_EDITORIAL_DIR . '/inc/starter.php';
require_once CHANGE_EDITORIAL_DIR . '/inc/desk.php';
require_once CHANGE_EDITORIAL_DIR . '/inc/settings.php';
require_once CHANGE_EDITORIAL_DIR . '/inc/api.php';

/**
 * The roles and the rights, once, when the plugin turns on.
 */
function activate(): void {
	install_roles();
}
register_activation_hook( __FILE__, __NAMESPACE__ . '\\activate' );
