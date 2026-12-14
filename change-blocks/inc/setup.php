<?php
/**
 * The hooks of the plugin: the blocks, the editor script, the stylesheet and
 * the fonts.
 *
 * The stylesheet loads only on a page that holds a block. The fonts load only
 * on such a page too, and never when the desk keeps them alone.
 *
 * @package ChangeBlocks
 */

declare( strict_types = 1 );

namespace ChangeBlocks;

defined( 'ABSPATH' ) || exit;

add_action( 'init', __NAMESPACE__ . '\\register_blocks' );
add_action( 'enqueue_block_editor_assets', __NAMESPACE__ . '\\editor_assets' );
add_action( 'enqueue_block_assets', __NAMESPACE__ . '\\editor_canvas_styles' );
add_action( 'wp_enqueue_scripts', __NAMESPACE__ . '\\front_assets' );

/**
 * Does the page in front of the reader hold a block of this plugin?
 */
function page_has_block(): bool {
	$post = get_post();

	if ( ! $post instanceof \WP_Post || '' === (string) $post->post_content ) {
		return false;
	}

	foreach ( array_keys( block_specs() ) as $name ) {
		if ( has_block( $name, $post ) ) {
			return true;
		}
	}

	// A shortcode asks for the same stylesheet as a block.
	foreach ( array_keys( shortcode_specs() ) as $tag ) {
		if ( has_shortcode( (string) $post->post_content, $tag ) ) {
			return true;
		}
	}

	return false;
}

/**
 * Does the page hold a block that moves? Only such a page needs the script.
 */
function page_has_moving_block(): bool {
	$post = get_post();

	if ( ! $post instanceof \WP_Post || '' === (string) $post->post_content ) {
		return false;
	}

	$moving = array( 'change/blocks-ticker', 'change/blocks-carousel', 'change/blocks-quote', 'change/blocks-text', 'change/blocks-ad' );

	foreach ( $moving as $name ) {
		if ( has_block( $name, $post ) ) {
			return true;
		}
	}

	foreach ( array( 'change_tape', 'change_ticker', 'change_carousel', 'change_quote', 'change_text', 'change_ad' ) as $tag ) {
		if ( has_shortcode( (string) $post->post_content, $tag ) ) {
			return true;
		}
	}

	// A tape in a place moves too.
	return place_is_set();
}

/**
 * The script of the editor, the stylesheet and the fonts.
 */
function editor_assets(): void {
	wp_enqueue_script(
		'change-blocks-editor',
		CHANGE_BLOCKS_URL . 'assets/editor.js',
		array( 'wp-blocks', 'wp-element', 'wp-components', 'wp-block-editor', 'wp-server-side-render', 'wp-i18n' ),
		CHANGE_BLOCKS_VERSION,
		true
	);

	wp_set_script_translations( 'change-blocks-editor', 'change-blocks', CHANGE_BLOCKS_DIR . '/languages' );

	styles();
	fonts();
}

/**
 * The stylesheet inside the canvas of the editor.
 */
function editor_canvas_styles(): void {
	if ( ! is_admin() ) {
		return;
	}

	styles();
	fonts();
}

/**
 * The stylesheet and the fonts on the front end, for a page with a block.
 */
function front_assets(): void {
	if ( ! page_has_block() && ! place_is_set() ) {
		return;
	}

	styles();
	fonts();

	if ( ! page_has_moving_block() ) {
		return;
	}

	wp_enqueue_script(
		'change-blocks-widgets',
		CHANGE_BLOCKS_URL . 'assets/widgets.js',
		array(),
		CHANGE_BLOCKS_VERSION,
		true
	);
}
