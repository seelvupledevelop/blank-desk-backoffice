<?php
/**
 * Plugin Name: Blank Desk Series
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

/**
 * Save (create or update) one series term and its cover/order fields.
 */
add_action( 'plugins_loaded', static function (): void {
	if ( ! function_exists( 'bd_hermes_register_command' ) ) {
		return;
	}
	\bd_hermes_register_command( 'save-series', array(
		'description' => 'Create or update one series term (name, slug, cover, order).',
		'ability' => 'series:write', 'kind' => 'write', 'maps_to' => 'series',
		'schema' => array(
			'type' => 'object',
			'properties' => array(
				'term_id' => array( 'type' => 'integer', 'minimum' => 1 ),
				'name' => array( 'type' => 'string' ),
				'slug' => array( 'type' => 'string' ),
				'cover' => array( 'type' => 'string' ),
				'order' => array( 'type' => 'integer' ),
				'dry_run' => array( 'type' => 'boolean' ),
			),
		),
		'handler' => static function ( array $args, int $uid ) {
			if ( ! taxonomy_exists( \ChangeSeries\TAX ) ) {
				return new \WP_Error( 'bd_series_taxonomy', 'Series taxonomy is not registered', array( 'status' => 501 ) );
			}
			$termId = (int) ( $args['term_id'] ?? 0 );
			$name = sanitize_text_field( (string) ( $args['name'] ?? '' ) );
			$slug = sanitize_title( (string) ( $args['slug'] ?? '' ) );
			if ( $termId > 0 ) {
				$term = get_term( $termId, \ChangeSeries\TAX );
				if ( ! $term instanceof \WP_Term ) {
					return new \WP_Error( 'bd_series_not_found', 'Series not found', array( 'status' => 404 ) );
				}
				$update = array();
				if ( '' !== $name ) $update['name'] = $name;
				if ( '' !== $slug ) $update['slug'] = $slug;
				if ( array() !== $update ) {
					$res = wp_update_term( $termId, \ChangeSeries\TAX, $update );
					if ( is_wp_error( $res ) ) {
						return new \WP_Error( 'bd_series_save', $res->get_error_message(), array( 'status' => 400 ) );
					}
				}
			} else {
				if ( '' === $name ) {
					return new \WP_Error( 'bd_series_name', 'name is required', array( 'status' => 400 ) );
				}
				$res = wp_insert_term( $name, \ChangeSeries\TAX, '' !== $slug ? array( 'slug' => $slug ) : array() );
				if ( is_wp_error( $res ) ) {
					return new \WP_Error( 'bd_series_save', $res->get_error_message(), array( 'status' => 400 ) );
				}
				$termId = (int) ( $res['term_id'] ?? 0 );
			}
			if ( array_key_exists( 'cover', $args ) ) {
				update_term_meta( $termId, \ChangeSeries\META_COVER, esc_url_raw( (string) $args['cover'] ) );
			}
			if ( array_key_exists( 'order', $args ) ) {
				update_term_meta( $termId, \ChangeSeries\META_ORDER, (int) $args['order'] );
			}
			$term = get_term( $termId, \ChangeSeries\TAX );
			$fields = \ChangeSeries\term_fields( $termId );
			return array(
				'ok' => true,
				'term_id' => $termId,
				'name' => $term instanceof \WP_Term ? (string) $term->name : '',
				'slug' => $term instanceof \WP_Term ? (string) $term->slug : '',
				'cover' => (string) $fields['cover'],
				'order' => (int) $fields['order'],
			);
		},
	) );
}, 20 );
