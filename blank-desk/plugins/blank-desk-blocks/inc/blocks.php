<?php
/**
 * The block table: the name, the settings and the renderer of every block.
 * The editor script reads the same list; a test compares the two.
 *
 * @package ChangeBlocks
 */

declare( strict_types = 1 );

namespace ChangeBlocks;

defined( 'ABSPATH' ) || exit;

const OFF_OPTION = 'change_blocks_off';

/**
 * The blocks that the desk switched off on the Articles screen. A block that
 * is off leaves the block list and prints nothing, from any door.
 *
 * @return array<int, string>
 */
function off_blocks(): array {
	$list = get_option( OFF_OPTION, array() );

	return is_array( $list ) ? array_values( array_map( 'strval', $list ) ) : array();
}

/**
 * Is this block switched off?
 *
 * @param string $name The block name.
 */
function block_is_off( string $name ): bool {
	return in_array( $name, off_blocks(), true );
}

/**
 * The settings every story block shares.
 *
 * @return array<string, array<string, mixed>>
 */
function story_settings(): array {
	return array(
		'count'  => array(
			'type'    => 'number',
			'default' => 6,
		),
		'offset' => array(
			'type'    => 'number',
			'default' => 0,
		),
		'source' => array(
			'type'    => 'string',
			'default' => 'newest',
		),
		'order'  => array(
			'type'    => 'string',
			'default' => 'newest',
		),
	);
}

/**
 * Every block of the plugin.
 *
 * @return array<string, array<string, mixed>>
 */
function block_specs(): array {
	$specs = array(
		'change/blocks-grid'         => array(
			'title'      => __( 'Article grid', 'change-blocks' ),
			'icon'       => 'grid-view',
			'render'     => __NAMESPACE__ . '\\render_grid',
			'attributes' => array_merge(
				array(
					'look' => array(
						'type'    => 'string',
						'default' => 'default',
					),
				),
				story_settings(),
				array(
					'kicker'  => array(
						'type'    => 'boolean',
						'default' => true,
					),
					'time'    => array(
						'type'    => 'boolean',
						'default' => true,
					),
					'excerpt' => array(
						'type'    => 'boolean',
						'default' => true,
					),
					'picture' => array(
						'type'    => 'boolean',
						'default' => true,
					),
					'columns' => array(
						'type'    => 'number',
						'default' => 4,
					),
					'feature' => array(
						'type'    => 'boolean',
						'default' => false,
					),
					'cbId'    => array(
						'type'    => 'string',
						'default' => '',
					),
				)
			),
		),
		'change/blocks-headlines'    => array(
			'title'      => __( 'Headlines, one line each', 'change-blocks' ),
			'icon'       => 'editor-ul',
			'render'     => __NAMESPACE__ . '\\render_headlines',
			'attributes' => array_merge(
				array(
					'look' => array(
						'type'    => 'string',
						'default' => 'default',
					),
				),
				story_settings(),
				array(
					'time' => array(
						'type'    => 'boolean',
						'default' => true,
					),
					'cbId' => array(
						'type'    => 'string',
						'default' => '',
					),
				)
			),
		),
		'change/blocks-cards'        => array(
			'title'      => __( 'Compact cards, one row', 'change-blocks' ),
			'icon'       => 'columns',
			'render'     => __NAMESPACE__ . '\\render_cards',
			'attributes' => array_merge(
				array(
					'look' => array(
						'type'    => 'string',
						'default' => 'default',
					),
				),
				story_settings(),
				array(
					'count'   => array(
						'type'    => 'number',
						'default' => 3,
					),
					'kicker'  => array(
						'type'    => 'boolean',
						'default' => true,
					),
					'time'    => array(
						'type'    => 'boolean',
						'default' => true,
					),
					'excerpt' => array(
						'type'    => 'boolean',
						'default' => false,
					),
					'picture' => array(
						'type'    => 'boolean',
						'default' => false,
					),
					'cbId'    => array(
						'type'    => 'string',
						'default' => '',
					),
				)
			),
		),
		'change/blocks-ticker'       => array(
			'title'      => __( 'Ticker, one rolling line', 'change-blocks' ),
			'icon'       => 'controls-repeat',
			'render'     => __NAMESPACE__ . '\\render_ticker',
			'attributes' => array_merge(
				array(
					'look' => array(
						'type'    => 'string',
						'default' => 'default',
					),
				),
				story_settings(),
				array(
					'time'  => array(
						'type'    => 'boolean',
						'default' => true,
					),
					'speed' => array(
						'type'    => 'string',
						'default' => 'normal',
					),
					'cbId'  => array(
						'type'    => 'string',
						'default' => '',
					),
				)
			),
		),
		'change/blocks-carousel'     => array(
			'title'      => __( 'Carousel', 'change-blocks' ),
			'icon'       => 'images-alt2',
			'render'     => __NAMESPACE__ . '\\render_carousel',
			'attributes' => array_merge(
				array(
					'look' => array(
						'type'    => 'string',
						'default' => 'default',
					),
					'mode' => array(
						'type'    => 'string',
						'default' => 'arrows',
					),
				),
				story_settings(),
				array(
					'excerpt' => array(
						'type'    => 'boolean',
						'default' => true,
					),
					'picture' => array(
						'type'    => 'boolean',
						'default' => true,
					),
					'speed'   => array(
						'type'    => 'string',
						'default' => 'normal',
					),
					'cbId'    => array(
						'type'    => 'string',
						'default' => '',
					),
				)
			),
		),
		'change/blocks-headliner'    => array(
			'title'      => __( 'Headliner with a flag', 'change-blocks' ),
			'icon'       => 'flag',
			'render'     => __NAMESPACE__ . '\\render_headliner',
			'attributes' => array_merge(
				array(
					'look' => array(
						'type'    => 'string',
						'default' => 'default',
					),
				),
				story_settings(),
				array(
					'label' => array(
						'type'    => 'string',
						'default' => '',
					),
					'cbId'  => array(
						'type'    => 'string',
						'default' => '',
					),
				)
			),
		),
		'change/blocks-market-ticker' => array(
			'title'      => __( 'Market ticker, the price tape', 'change-blocks' ),
			'icon'       => 'chart-line',
			'render'     => __NAMESPACE__ . '\\render_market_ticker',
			'attributes' => array(
				'look'  => array(
					'type'    => 'string',
					'default' => 'default',
				),
				'kind'  => array(
					'type'    => 'string',
					'default' => 'all',
				),
				'label' => array(
					'type'    => 'string',
					'default' => '',
				),
				'move'  => array(
					'type'    => 'boolean',
					'default' => true,
				),
				'speed' => array(
					'type'    => 'number',
					'default' => 45,
				),
				'cbId'  => array(
					'type'    => 'string',
					'default' => '',
				),
			),
		),
		'change/blocks-market-quotes' => array(
			'title'      => __( 'Market quotes, cards or a line', 'change-blocks' ),
			'icon'       => 'chart-bar',
			'render'     => __NAMESPACE__ . '\\render_market_quotes',
			'attributes' => array(
				'look'    => array(
					'type'    => 'string',
					'default' => 'default',
				),
				'symbols' => array(
					'type'    => 'string',
					'default' => '',
				),
				'kind'    => array(
					'type'    => 'string',
					'default' => 'stocks',
				),
				'layout'  => array(
					'type'    => 'string',
					'default' => 'cards',
				),
				'cbId'    => array(
					'type'    => 'string',
					'default' => '',
				),
			),
		),
		'change/blocks-section-head' => array(
			'title'      => __( 'Section head', 'change-blocks' ),
			'icon'       => 'heading',
			'render'     => __NAMESPACE__ . '\\render_section_head',
			'attributes' => array(
				'look'     => array(
					'type'    => 'string',
					'default' => 'default',
				),
				'title'    => array(
					'type'    => 'string',
					'default' => '',
				),
				'linkText' => array(
					'type'    => 'string',
					'default' => '',
				),
				'linkUrl'  => array(
					'type'    => 'string',
					'default' => '',
				),
				'cbId'     => array(
					'type'    => 'string',
					'default' => '',
				),
			),
		),
		'change/blocks-quote'        => array(
			'title'      => __( 'Pull quote', 'change-blocks' ),
			'icon'       => 'format-quote',
			'render'     => __NAMESPACE__ . '\\render_quote',
			'attributes' => array(
				'look'   => array(
					'type'    => 'string',
					'default' => 'default',
				),
				'text'   => array(
					'type'    => 'string',
					'default' => '',
				),
				'cite'   => array(
					'type'    => 'string',
					'default' => '',
				),
				'effect' => array(
					'type'    => 'string',
					'default' => 'both',
				),
				'fade'   => array(
					'type'    => 'boolean',
					'default' => true,
				),
				'cbId'   => array(
					'type'    => 'string',
					'default' => '',
				),
			),
		),
		'change/blocks-text'         => array(
			'title'      => __( 'Text with gold', 'change-blocks' ),
			'icon'       => 'editor-textcolor',
			'render'     => __NAMESPACE__ . '\\render_text',
			'attributes' => array(
				'look'   => array(
					'type'    => 'string',
					'default' => 'default',
				),
				'text'   => array(
					'type'    => 'string',
					'default' => '',
				),
				'effect' => array(
					'type'    => 'string',
					'default' => 'gradient',
				),
				'fade'   => array(
					'type'    => 'boolean',
					'default' => true,
				),
				'cbId'   => array(
					'type'    => 'string',
					'default' => '',
				),
			),
		),
		'change/blocks-ad'           => array(
			'title'      => __( 'Ad plate', 'change-blocks' ),
			'icon'       => 'megaphone',
			'render'     => __NAMESPACE__ . '\\render_ad',
			'attributes' => array(
				'look'   => array(
					'type'    => 'string',
					'default' => 'default',
				),
				'place'  => array(
					'type'    => 'string',
					'default' => 'front',
				),
				'label'  => array(
					'type'    => 'string',
					'default' => '',
				),
				'brand'  => array(
					'type'    => 'string',
					'default' => '',
				),
				'title'  => array(
					'type'    => 'string',
					'default' => '',
				),
				'body'   => array(
					'type'    => 'string',
					'default' => '',
				),
				'cta'    => array(
					'type'    => 'string',
					'default' => '',
				),
				'mark'   => array(
					'type'    => 'string',
					'default' => '',
				),
				'fade'   => array(
					'type'    => 'boolean',
					'default' => true,
				),
				'cbId'   => array(
					'type'    => 'string',
					'default' => '',
				),
			),
		),
	);

	/**
	 * The list of the blocks, before they register. A site may drop one here.
	 *
	 * @param array<string, array<string, mixed>> $specs The blocks.
	 */
	return (array) apply_filters( 'change_blocks_blocks', $specs );
}

/**
 * The settings of one block, with the saved values on top of the defaults.
 *
 * @param string               $name       The block name.
 * @param array<string, mixed> $attributes The saved values.
 * @return array<string, mixed>
 */
function with_defaults( string $name, array $attributes ): array {
	$specs = block_specs();

	if ( ! isset( $specs[ $name ] ) ) {
		return $attributes;
	}

	$values = array();

	foreach ( $specs[ $name ]['attributes'] as $key => $setting ) {
		$values[ $key ] = $setting['default'];
	}

	return array_merge( $values, $attributes );
}

/**
 * Build the HTML of one block. A shortcode and a command call this too.
 *
 * @param string               $name       The block name.
 * @param array<string, mixed> $attributes The settings.
 */
function dispatch( string $name, array $attributes = array() ): string {
	$specs = block_specs();

	if ( ! isset( $specs[ $name ] ) || block_is_off( $name ) ) {
		return '';
	}

	$renderer = $specs[ $name ]['render'];

	if ( ! is_callable( $renderer ) ) {
		return '';
	}

	$html = (string) call_user_func( $renderer, with_defaults( $name, $attributes ) );

	/**
	 * The HTML of one widget, before it returns.
	 *
	 * @param string               $html  The HTML.
	 * @param string               $name  The block name.
	 * @param array<string, mixed> $attributes The settings.
	 */
	return (string) apply_filters( 'change_blocks_markup', $html, $name, $attributes );
}

/**
 * Put the blocks in the list of the editor.
 */
function register_blocks(): void {
	foreach ( block_specs() as $name => $spec ) {
		if ( block_is_off( $name ) ) {
			continue;
		}

		register_block_type(
			$name,
			array(
				'api_version'     => 3,
				'title'           => $spec['title'],
				'category'        => 'widgets',
				'icon'            => $spec['icon'],
				'attributes'      => $spec['attributes'],
				'supports'        => array(
					'html'            => false,
					'multiple'        => true,
					'customClassName' => false,
					'align'           => array( 'wide', 'full' ),
				),
				'render_callback' => static function ( array $attributes = array() ) use ( $name ): string {
					return dispatch( $name, $attributes );
				},
			)
		);
	}
}
