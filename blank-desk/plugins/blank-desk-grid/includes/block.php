<?php
/**
 * Block editor: the bdg/grid block. A dynamic block that prints one grid.
 *
 * The block has one attribute: key (the grid key). The editor shows a select
 * of grids and the matching shortcode [bd_grid key="..."], so an editor can
 * also paste that shortcode in a Shortcode block.
 *
 * @package BlankDesk\Grid
 */

declare( strict_types = 1 );

namespace BlankDesk\Grid;

defined( 'ABSPATH' ) || exit;

add_action( 'init', __NAMESPACE__ . '\\bdg_register_block' );
add_filter( 'theme_page_templates', __NAMESPACE__ . '\\bdg_page_templates' );
add_filter( 'template_include', __NAMESPACE__ . '\\bdg_page_template_include' );

/**
 * Offer a full-width grid page template in every theme, with no theme code.
 *
 * @param mixed $templates Page templates.
 * @return array<string, string>
 */
function bdg_page_templates( $templates ): array {
	$templates = is_array( $templates ) ? $templates : array();
	$templates['bdg-page-grid'] = __( 'Grid page (Blank Desk)', 'blank-desk-grid' );

	return $templates;
}

/**
 * Use the plugin page template when the page selects it.
 *
 * @param mixed $template Template path.
 * @return mixed
 */
function bdg_page_template_include( $template ) {
	if ( is_page() && 'bdg-page-grid' === get_page_template_slug( get_queried_object_id() ) ) {
		$file = BDG_DIR . '/templates/page-grid.php';
		if ( is_readable( $file ) ) {
			return $file;
		}
	}

	return $template;
}

/**
 * Register the bdg/grid block and its editor script.
 */
function bdg_register_block(): void {
	$deps = array( 'wp-blocks', 'wp-element', 'wp-components', 'wp-block-editor', 'wp-server-side-render' );
	wp_register_script( 'bdg-grid-editor', BDG_URL . 'blocks/grid/editor.js', $deps, BDG_VERSION, true );

	$grids = array();
	if ( false !== get_option( 'bdg_version', false ) ) {
		foreach ( bdg_list_grids() as $row ) {
			$grids[] = array(
				'key'   => (string) $row['grid_key'],
				'title' => '' !== (string) $row['title'] ? (string) $row['title'] : (string) $row['grid_key'],
			);
		}
	}
	wp_localize_script( 'bdg-grid-editor', 'bdgGrids', $grids );

	register_block_type(
		'bdg/grid',
		array(
			'api_version'     => 3,
			'title'           => __( 'Grid Elements', 'blank-desk-grid' ),
			'description'     => __( 'Show one grid of elements: columns 1-4 and rows A-F.', 'blank-desk-grid' ),
			'category'        => 'widgets',
			'icon'            => 'grid-view',
			'supports'        => array(
				'align' => array( 'wide', 'full' ),
				'html'  => false,
			),
			'attributes'      => array(
				'key' => array(
					'type'    => 'string',
					'default' => 'front',
				),
			),
			'editor_script'   => 'bdg-grid-editor',
			'render_callback' => __NAMESPACE__ . '\\bdg_block_render',
		)
	);
}

/**
 * Render the block on the front end.
 *
 * @param array<string, mixed> $attributes Block attributes.
 */
function bdg_block_render( $attributes ): string {
	$key = bdg_clean_key( is_array( $attributes ) ? ( $attributes['key'] ?? '' ) : '' );
	if ( '' === $key ) {
		return '';
	}

	return bdg_render_grid( $key );
}
