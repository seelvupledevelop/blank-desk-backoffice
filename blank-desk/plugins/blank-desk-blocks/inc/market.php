<?php
/**
 * The bridge to change-market: the price tape and the quote cards as blocks,
 * in the three looks of the desk.
 *
 * change-market keeps the prices and its own four designs. This file holds one
 * table that turns a look into a design, so one switch colours the page and
 * the prices with it.
 *
 * With change-market off, both blocks keep their place in the page and print
 * one plain line. No error reaches the reader.
 *
 * @package ChangeBlocks
 */

declare( strict_types = 1 );

namespace ChangeBlocks;

defined( 'ABSPATH' ) || exit;

const MARKET_KINDS  = array( 'stocks', 'crypto', 'fx', 'all' );
const MARKET_LAYOUT = array( 'cards', 'table' );

/**
 * Is the plugin that keeps the prices on the desk?
 */
function market_active(): bool {
	return function_exists( 'change_market_ticker' ) && function_exists( 'change_market_quotes' );
}

/**
 * The design of change-market for one look of the desk.
 *
 * @param string $look traditional, light, dark or default.
 */
function market_design( string $look ): string {
	$map = array(
		'traditional' => 'paper',
		'light'       => 'panel',
		'dark'        => 'dark',
		'plain'       => 'plain',
	);

	$look = resolve_look( $look );

	return $map[ $look ] ?? 'plain';
}

/**
 * The plain line of a page whose market plugin is off.
 */
function market_note(): string {
	return '<p class="cb__empty">' . esc_html( desk_t( 'A change-market nincs bekapcsolva.', 'change-market is not active.' ) ) . '</p>';
}

/**
 * One kind, kept inside the four known kinds.
 *
 * @param string $kind The word from a setting.
 */
function market_kind( string $kind ): string {
	$kind = sanitize_key( $kind );

	return in_array( $kind, MARKET_KINDS, true ) ? $kind : 'all';
}

/**
 * One layout, kept inside the two known layouts.
 *
 * @param string $layout The word from a setting.
 */
function market_layout( string $layout ): string {
	$layout = sanitize_key( $layout );

	return in_array( $layout, MARKET_LAYOUT, true ) ? $layout : 'cards';
}

/**
 * The settings of one tape, as change-market reads them.
 *
 * @param array<string, mixed> $args kind, label, move, speed, look.
 * @return array<string, mixed>
 */
function market_tape_args( array $args ): array {
	$look  = (string) ( $args['look'] ?? 'default' );
	$label = trim( (string) ( $args['label'] ?? '' ) );

	return array(
		'kind'   => market_kind( (string) ( $args['kind'] ?? 'all' ) ),
		'label'  => '' === $label ? desk_t( 'Piac', 'Markets' ) : $label,
		'move'   => ! empty( $args['move'] ),
		'speed'  => max( 15, min( 120, (int) ( $args['speed'] ?? 45 ) ) ),
		'design' => market_design( $look ),
	);
}

/**
 * The HTML of the price tape, from change-market, or the plain note.
 *
 * @param array<string, mixed> $args kind, label, move, speed, look.
 */
function market_tape( array $args ): string {
	if ( ! market_active() ) {
		return market_note();
	}

	return (string) change_market_ticker( market_tape_args( $args ) );
}

/**
 * The HTML of the quote cards or the screener line, from change-market.
 *
 * @param string               $symbols Comma separated symbols.
 * @param array<string, mixed> $args    kind, layout, look.
 */
function market_quotes( string $symbols, array $args ): string {
	if ( ! market_active() ) {
		return market_note();
	}

	$look = (string) ( $args['look'] ?? 'default' );

	return (string) change_market_quotes(
		$symbols,
		array(
			'kind'   => 'crypto' === market_kind( (string) ( $args['kind'] ?? 'stocks' ) ) ? 'crypto' : 'stocks',
			'layout' => market_layout( (string) ( $args['layout'] ?? 'cards' ) ),
			'label'  => '',
			'design' => market_design( $look ),
		)
	);
}

/**
 * A list of symbols, cleaned: letters, numbers, dash, dot, comma and caret.
 *
 * @param string $symbols The list from a setting.
 */
function market_symbols( string $symbols ): string {
	return trim( (string) preg_replace( '/[^A-Za-z0-9.,^\- ]/', '', $symbols ) );
}

/**
 * The block of the price tape.
 *
 * @param array<string, mixed> $attributes The settings of the block.
 */
function render_market_ticker( array $attributes = array() ): string {
	$attributes = with_defaults( 'change/blocks-market-ticker', $attributes );
	$html       = open( $attributes, array( 'cb--ground' ) );

	if ( ! market_active() ) {
		return $html . market_note() . '</div>';
	}

	return $html . '<div class="cb-market">' . market_tape( $attributes ) . '</div></div>';
}

/**
 * The block of the quote cards or the screener line.
 *
 * @param array<string, mixed> $attributes The settings of the block.
 */
function render_market_quotes( array $attributes = array() ): string {
	$attributes = with_defaults( 'change/blocks-market-quotes', $attributes );
	$html       = open( $attributes, array( 'cb--ground' ) );

	if ( ! market_active() ) {
		return $html . market_note() . '</div>';
	}

	$symbols = market_symbols( (string) $attributes['symbols'] );

	return $html . '<div class="cb-market">' . market_quotes( $symbols, $attributes ) . '</div></div>';
}
