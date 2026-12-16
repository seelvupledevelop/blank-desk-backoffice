<?php
/**
 * Uninstall: drop the grid tables and the plugin options.
 *
 * @package BlankDesk\Grid
 */

declare( strict_types = 1 );

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

global $wpdb;
$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}bdg_revisions" );
$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}bdg_grids" );
foreach ( array( 'bdg_version', 'bdg_theme_style', 'bdg_ad_no_lead', 'bdg_ad_exclude_paths', 'bdg_webhook_secret', 'bdg_webhook_seen', 'bdg_webhook_user' ) as $bdg_option ) {
	delete_option( $bdg_option );
}
