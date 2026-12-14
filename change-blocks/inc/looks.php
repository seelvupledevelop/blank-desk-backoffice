<?php
/**
 * The three looks. One set of token names, three sets of values. The tokens
 * sit on the wrapper of a block, never on :root, so no look can touch the
 * theme or another plugin.
 *
 * @package ChangeBlocks
 */

declare( strict_types = 1 );

namespace ChangeBlocks;

defined( 'ABSPATH' ) || exit;

const LOOK_OPTION  = 'change_blocks_look';
const FONTS_OPTION = 'change_blocks_local_fonts';
const FONT_URL     = 'https://fonts.googleapis.com/css2?family=Playfair+Display:wght@400;500;600;700&family=Source+Serif+4:ital,opsz,wght@0,8..60,400;0,8..60,600;1,8..60,400&family=Open+Sans:wght@400;600;700&family=JetBrains+Mono:wght@400;600&display=swap';

/**
 * The three looks by their desk names.
 *
 * @return array<string, string>
 */
function looks(): array {
	return array(
		'traditional' => __( 'Traditional', 'change-blocks' ),
		'light'       => __( 'Light', 'change-blocks' ),
		'dark'        => __( 'Dark', 'change-blocks' ),
	);
}

/**
 * The names of the sample pages, and other easy words, for one look.
 *
 * @return array<string, string>
 */
function look_aliases(): array {
	return array(
		'bw'         => 'traditional',
		'newsprint'  => 'traditional',
		'paper'      => 'light',
		'white'      => 'light',
		'gradient'   => 'dark',
		'grad'       => 'dark',
		'theme-grad' => 'dark',
		'theme'      => 'default',
		'default'    => 'default',
	);
}

/**
 * The default look of the desk. This one function finds it, so a loop is
 * impossible.
 */
function default_look(): string {
	$value   = strtolower( trim( (string) get_option( LOOK_OPTION, 'traditional' ) ) );
	$aliases = look_aliases();
	$value   = $aliases[ $value ] ?? $value;

	return array_key_exists( $value, looks() ) ? $value : 'traditional';
}

/**
 * One look, from any word an editor, a shortcode or a command may write. The
 * answer is always one of the three looks: the word default becomes the saved
 * default of the desk.
 *
 * @param string $value The word.
 */
function resolve_look( string $value ): string {
	$value   = strtolower( trim( $value ) );
	$aliases = look_aliases();
	$value   = $aliases[ $value ] ?? $value;

	return array_key_exists( $value, looks() ) ? $value : default_look();
}

/**
 * Does this desk keep the fonts on its own server?
 */
function local_fonts(): bool {
	return (bool) get_option( FONTS_OPTION, 0 );
}

/**
 * The stylesheet of the three looks and the widgets.
 */
function styles(): void {
	wp_enqueue_style(
		'change-blocks-looks',
		CHANGE_BLOCKS_URL . 'assets/looks.css',
		array(),
		CHANGE_BLOCKS_VERSION
	);
}

/**
 * The four families, from Google, unless the desk keeps them alone.
 */
function fonts(): void {
	if ( local_fonts() ) {
		return;
	}

	wp_enqueue_style( 'change-blocks-fonts', FONT_URL, array(), null );
}
