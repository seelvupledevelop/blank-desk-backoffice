<?php
/**
 * The page of one series, on any theme.
 *
 * A theme that carries its own taxonomy-change_series.php keeps it. Another
 * theme gets the page of this plugin, so the address of a series always shows
 * the parts in reading order.
 *
 * @package ChangeSeries
 */

declare( strict_types = 1 );

namespace ChangeSeries;

defined( 'ABSPATH' ) || exit;

/**
 * The template of a series page.
 *
 * @param string $template The template of WordPress.
 */
function series_template( string $template ): string {
	if ( ! is_tax( TAX ) ) {
		return $template;
	}

	$own = locate_template( array( 'taxonomy-' . TAX . '.php' ) );

	if ( '' !== (string) $own ) {
		return $template;
	}

	return CHANGE_SERIES_DIR . '/templates/series.php';
}
add_filter( 'template_include', __NAMESPACE__ . '\\series_template', 20 );
