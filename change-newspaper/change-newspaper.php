<?php
/**
 * Plugin Name:       Change Newspaper
 * Description:       Migration-friendly data layer for the 36 city editions: editions, languages, article storage in a fast custom table, plain text with embedded code, export and import. Reads and writes only through change_* calls.
 * Version:           0.3.0
 * Requires at least: 6.6
 * Requires PHP:      8.0
 * Author:            change
 * License:           MIT
 * License URI:       https://opensource.org/licenses/MIT
 * Text Domain:       change-newspaper
 *
 * @package ChangeNewspaper
 */

declare( strict_types = 1 );

namespace ChangeNewspaper;

defined( 'ABSPATH' ) || exit;

define( 'CHANGE_NEWSPAPER_VERSION', '0.3.0' );
define( 'CHANGE_NEWSPAPER_DIR', __DIR__ );
define( 'CHANGE_NEWSPAPER_URL', plugin_dir_url( __FILE__ ) );

require_once CHANGE_NEWSPAPER_DIR . '/inc/schema.php';
require_once CHANGE_NEWSPAPER_DIR . '/inc/editions.php';
require_once CHANGE_NEWSPAPER_DIR . '/inc/articles.php';
require_once CHANGE_NEWSPAPER_DIR . '/inc/migration.php';
require_once CHANGE_NEWSPAPER_DIR . '/inc/api.php';
require_once CHANGE_NEWSPAPER_DIR . '/inc/admin.php';
require_once CHANGE_NEWSPAPER_DIR . '/inc/rewrite.php';

add_action( 'init', __NAMESPACE__ . '\\Rewrite\\register_rules' );
add_filter( 'query_vars', __NAMESPACE__ . '\\Rewrite\\query_vars' );
add_filter( 'template_include', __NAMESPACE__ . '\\Rewrite\\template_include' );
add_action( 'init', __NAMESPACE__ . '\\Rewrite\\maybe_flush', 99 );

register_activation_hook( __FILE__, __NAMESPACE__ . '\\activate' );
register_deactivation_hook( __FILE__, __NAMESPACE__ . '\\deactivate' );

function activate(): void {
    Schema\install_or_upgrade();
    Editions\seed_default_editions();
    \flush_rewrite_rules( false );
    update_option( 'change_newspaper_rewrite_version', Rewrite\REWRITE_VERSION );
}

function deactivate(): void {
    // Keep data on deactivation; only drop tables on uninstall.
}
