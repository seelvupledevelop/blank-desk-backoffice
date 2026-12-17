<?php
/**
 * Plugin Name: Blank Desk Blocks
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

/**
 * Save block look, off-block list and tape place in one command.
 */
add_action( 'plugins_loaded', static function (): void {
	if ( ! function_exists( 'bd_hermes_register_command' ) ) {
		return;
	}
	\bd_hermes_register_command( 'save-blocks-settings', array(
		'description' => 'Save block settings: the look, the list of switched-off blocks, or one tape place.',
		'ability' => 'blocks:write', 'kind' => 'write', 'maps_to' => 'blocks',
		'schema' => array(
			'type' => 'object',
			'properties' => array(
				'look' => array( 'type' => 'string' ),
				'off' => array( 'type' => 'array', 'items' => array( 'type' => 'string' ) ),
				'place' => array(
					'type' => 'object',
					'properties' => array(
						'tape' => array( 'type' => 'string', 'enum' => array( 'market-ticker', 'news-ticker' ) ),
						'where' => array( 'type' => 'string', 'enum' => array( 'inside', 'top', 'side-left', 'side-right', 'off' ) ),
					),
				),
				'dry_run' => array( 'type' => 'boolean' ),
			),
		),
		'handler' => static function ( array $args, int $uid ) {
			if ( \ChangeBlocks\blocks_layout_locked() ) {
				return new \WP_Error( 'bd_blocks_layout_locked', 'Layout lockdown is on: AI cannot change the block layout settings. Unlock the layout in the Eclectic Theme Editor.', array( 'status' => 423 ) );
			}
			$out = array( 'ok' => true );
			if ( array_key_exists( 'look', $args ) ) {
				$look = strtolower( trim( (string) $args['look'] ) );
				$valid = array_keys( \ChangeBlocks\looks() );
				if ( ! in_array( $look, $valid, true ) && ! array_key_exists( $look, \ChangeBlocks\look_aliases() ) ) {
					return new \WP_Error( 'bd_blocks_look', 'Unknown look', array( 'status' => 400 ) );
				}
				$resolved = \ChangeBlocks\resolve_look( $look );
				update_option( \ChangeBlocks\LOOK_OPTION, $resolved );
				$out['look'] = $resolved;
			}
			if ( array_key_exists( 'off', $args ) ) {
				$known = array_keys( \ChangeBlocks\block_specs() );
				$off = array_values( array_unique( array_filter( array_map( 'strval', (array) $args['off'] ), static function ( string $n ) use ( $known ): bool {
					return in_array( $n, $known, true ) || in_array( 'change/blocks-' . $n, $known, true );
				} ) ) );
				if ( count( $off ) !== count( array_unique( array_map( 'strval', (array) $args['off'] ) ) ) ) {
					return new \WP_Error( 'bd_blocks_off', 'Unknown block in off list', array( 'status' => 400 ) );
				}
				$off = array_values( array_map( static function ( string $n ): string {
					return str_starts_with( $n, 'change/' ) ? $n : 'change/blocks-' . $n;
				}, $off ) );
				update_option( \ChangeBlocks\OFF_OPTION, $off );
				$out['off'] = $off;
			}
			if ( array_key_exists( 'place', $args ) && is_array( $args['place'] ) ) {
				$tape = (string) ( $args['place']['tape'] ?? '' );
				$where = (string) ( $args['place']['where'] ?? '' );
				if ( ! in_array( $tape, \ChangeBlocks\TAPES, true ) || ! in_array( $where, \ChangeBlocks\PLACES, true ) ) {
					return new \WP_Error( 'bd_blocks_place', 'Bad tape or place', array( 'status' => 400 ) );
				}
				\ChangeBlocks\place_set( $tape, $where );
				$out['place'] = \ChangeBlocks\place_state();
			}
			if ( array() === array_diff( array_keys( $args ), array( 'dry_run' ) ) ) {
				return new \WP_Error( 'bd_blocks_empty', 'Provide look, off or place', array( 'status' => 400 ) );
			}
			return $out;
		},
	) );
}, 20 );
