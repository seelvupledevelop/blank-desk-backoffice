<?php
/**
 * Grid geometry, element types and clean values.
 *
 * The grid is always four columns (1-4) and six rows (A-F). A cell name is the
 * row letter then the column number: A1, A2 ... F4. The cell names are the same
 * on desktop, tablet and mobile. Only the CSS changes the screen layout.
 *
 * @package BlankDesk\Grid
 */

declare( strict_types = 1 );

namespace BlankDesk\Grid;

defined( 'ABSPATH' ) || exit;

/**
 * True when the theme layout lockdown blocks grid writes from AI, REST and
 * webhook doors. The human Grid Elements admin screen keeps working.
 */
function bdg_layout_locked(): bool {
	return (bool) apply_filters( 'bdg_layout_locked', (bool) get_option( 'eclectic_layout_locked', false ) );
}

/**
 * The standard refusal while lockdown mode is on.
 */
function bdg_layout_locked_error(): \WP_Error {
	return new \WP_Error(
		'bdg_layout_locked',
		'Layout lockdown is on: AI, REST and webhook grid changes are blocked. Unlock the layout in the Eclectic Theme Editor.',
		array( 'status' => 423 )
	);
}

const BDG_COLS = 4;
const BDG_ROWS = array( 'A', 'B', 'C', 'D', 'E', 'F' );
const BDG_MAX_ELEMENTS = 24;
const BDG_MAX_STORIES = 20;

/**
 * The look of the grid. A style adds a class on .bdg-grid; CSS does the rest.
 *
 * @return string default, sharp, soft or contrast.
 */
function bdg_style(): string {
	$style = sanitize_key( (string) get_option( 'bdg_theme_style', 'default' ) );

	return in_array( $style, array( 'default', 'sharp', 'soft', 'contrast' ), true ) ? $style : 'default';
}

/**
 * The row names.
 *
 * @return array<int, string>
 */
function bdg_rows(): array {
	return BDG_ROWS;
}

/**
 * The size of the grid.
 *
 * @return array<string, mixed>
 */
function bdg_shape(): array {
	return array(
		'cols'  => BDG_COLS,
		'rows'  => BDG_ROWS,
		'cells' => BDG_COLS * count( BDG_ROWS ),
	);
}

/**
 * A clean grid key: lower case letters, numbers, dash and underscore.
 *
 * @param mixed $raw A grid key.
 */
function bdg_clean_key( $raw ): string {
	$key = strtolower( (string) $raw );
	$key = (string) preg_replace( '/[^a-z0-9_-]/', '', $key );

	return substr( $key, 0, 64 );
}

/**
 * Read a cell name like A1 into column and row numbers. Null when it is bad.
 *
 * @param mixed $cell A cell name.
 * @return array{col:int,row:int,label:string}|null
 */
function bdg_cell_parse( $cell ): ?array {
	$cell = strtoupper( trim( (string) $cell ) );
	if ( ! preg_match( '/^([A-F])([1-4])$/', $cell, $m ) ) {
		return null;
	}

	$row = array_search( $m[1], BDG_ROWS, true );

	return array(
		'col'   => (int) $m[2],
		'row'   => (int) $row + 1,
		'label' => $m[1] . $m[2],
	);
}

/**
 * The cell name from a column and a row number.
 */
function bdg_cell_label( int $col, int $row ): string {
	$row = max( 1, min( count( BDG_ROWS ), $row ) );
	$col = max( 1, min( BDG_COLS, $col ) );

	return BDG_ROWS[ $row - 1 ] . $col;
}

/**
 * Every cell name, row by row.
 *
 * @return array<int, string>
 */
function bdg_cell_names(): array {
	$names = array();
	foreach ( BDG_ROWS as $letter ) {
		for ( $col = 1; $col <= BDG_COLS; $col++ ) {
			$names[] = $letter . $col;
		}
	}

	return $names;
}

/**
 * The element types and the settings each one accepts.
 *
 * @return array<string, array<string, mixed>>
 */
function bdg_type_specs(): array {
	return array(
		'story'    => array(
			'label'    => __( 'Pinned article', 'blank-desk-grid' ),
			'span'     => array( 2, 1 ),
			'settings' => array(
				'post_id'      => 'int',
				'source'       => 'source',
				'section'      => 'section',
				'size'         => 'size',
				'kicker'       => 'bool',
				'show_image'   => 'bool',
				'show_excerpt' => 'bool',
				'show_time'    => 'bool',
			),
		),
		'carousel' => array(
			'label'    => __( 'Carousel of articles', 'blank-desk-grid' ),
			'span'     => array( 4, 1 ),
			'settings' => array(
				'ids'         => 'int_list',
				'source'      => 'source',
				'section'     => 'section',
				'count'       => 'int',
				'autoplay'    => 'bool',
				'loop'        => 'bool',
				'slide_width' => 'int',
			),
		),
		'list'     => array(
			'label'    => __( 'Article list', 'blank-desk-grid' ),
			'span'     => array( 1, 2 ),
			'settings' => array(
				'ids'         => 'int_list',
				'source'      => 'source',
				'section'     => 'section',
				'count'       => 'int',
				'numbered'    => 'bool',
				'latest_only' => 'bool',
			),
		),
		'ad'       => array(
			'label'    => __( 'Ad place', 'blank-desk-grid' ),
			'span'     => array( 1, 1 ),
			'settings' => array(
				'slot' => 'key',
			),
		),
		'heading'  => array(
			'label'    => __( 'Section heading', 'blank-desk-grid' ),
			'span'     => array( 1, 1 ),
			'settings' => array(
				'text' => 'text',
				'url'  => 'url',
			),
		),
		'html'     => array(
			'label'    => __( 'HTML widget', 'blank-desk-grid' ),
			'span'     => array( 1, 1 ),
			'settings' => array(
				'html' => 'html',
			),
		),
		'widget'   => array(
			'label'    => __( 'Site widget', 'blank-desk-grid' ),
			'span'     => array( 1, 1 ),
			'settings' => array(
				'name' => 'key',
				'args' => 'string_list',
			),
		),
	);
}

/**
 * The type names.
 *
 * @return array<int, string>
 */
function bdg_types(): array {
	return array_keys( bdg_type_specs() );
}

/**
 * A public view of the type specs for the worksheet and the admin screen.
 *
 * @return array<string, array<string, mixed>>
 */
function bdg_type_specs_public(): array {
	$out = array();
	foreach ( bdg_type_specs() as $type => $spec ) {
		$out[ $type ] = array(
			'label'           => $spec['label'],
			'default_span'    => array( 'cols' => $spec['span'][0], 'rows' => $spec['span'][1] ),
			'settings_schema' => $spec['settings'],
		);
	}

	return $out;
}

/**
 * Clean one span: the number of columns and rows the element covers.
 *
 * @param mixed $raw     Span as a list [cols, rows] or an object {cols, rows}.
 * @param array $default Default [cols, rows].
 * @return array{cols:int,rows:int}
 */
function bdg_clean_span( $raw, array $default ): array {
	$cols = $default[0];
	$rows = $default[1];
	if ( is_array( $raw ) ) {
		if ( isset( $raw['cols'] ) || isset( $raw['rows'] ) ) {
			$cols = (int) ( $raw['cols'] ?? $cols );
			$rows = (int) ( $raw['rows'] ?? $rows );
		} else {
			$cols = (int) ( $raw[0] ?? $cols );
			$rows = (int) ( $raw[1] ?? $rows );
		}
	} elseif ( is_string( $raw ) && preg_match( '/^(\d+)\s*[x,]\s*(\d+)$/i', $raw, $m ) ) {
		$cols = (int) $m[1];
		$rows = (int) $m[2];
	}

	return array(
		'cols' => max( 1, min( BDG_COLS, $cols ) ),
		'rows' => max( 1, min( count( BDG_ROWS ), $rows ) ),
	);
}

/**
 * Clean the settings of one element type.
 *
 * @param string $type     The element type.
 * @param mixed  $settings Raw settings.
 * @return array<string, mixed>
 */
function bdg_clean_settings( string $type, $settings ): array {
	$specs = bdg_type_specs();
	if ( ! isset( $specs[ $type ] ) ) {
		return array();
	}
	$raw = is_array( $settings ) ? $settings : array();
	$out = array();
	foreach ( $specs[ $type ]['settings'] as $key => $kind ) {
		$value = $raw[ $key ] ?? null;
		switch ( $kind ) {
			case 'int':
				$out[ $key ] = absint( $value );
				break;
			case 'bool':
				$out[ $key ] = (bool) $value;
				break;
			case 'int_list':
				$list = is_array( $value ) ? $value : array();
				$list = array_values( array_unique( array_filter( array_map( 'absint', $list ) ) ) );
				$out[ $key ] = array_slice( $list, 0, BDG_MAX_STORIES );
				break;
			case 'string_list':
				$list = is_array( $value ) ? $value : array();
				$clean = array();
				foreach ( $list as $k => $v ) {
					if ( is_scalar( $v ) ) {
						$clean[ sanitize_key( (string) $k ) ] = sanitize_text_field( (string) $v );
					}
				}
				$out[ $key ] = $clean;
				break;
			case 'source':
				$word = strtolower( sanitize_key( (string) $value ) );
				$out[ $key ] = in_array( $word, array( 'ids', 'latest', 'section' ), true ) ? $word : '';
				break;
			case 'size':
				$word = strtolower( sanitize_key( (string) $value ) );
				$out[ $key ] = in_array( $word, array( 'small', 'medium', 'large' ), true ) ? $word : 'medium';
				break;
			case 'section':
				$out[ $key ] = sanitize_title( (string) $value );
				break;
			case 'key':
				$out[ $key ] = sanitize_key( (string) $value );
				break;
			case 'url':
				$out[ $key ] = esc_url_raw( (string) $value );
				break;
			case 'html':
				$out[ $key ] = wp_kses_post( (string) $value );
				break;
			case 'text':
			default:
				$out[ $key ] = sanitize_text_field( (string) $value );
				break;
		}
	}

	// Defaults per type.
	if ( 'story' === $type ) {
		$out['show_image']   = array_key_exists( 'show_image', $raw ) ? (bool) $raw['show_image'] : true;
		$out['show_excerpt'] = array_key_exists( 'show_excerpt', $raw ) ? (bool) $raw['show_excerpt'] : true;
		$out['show_time']    = array_key_exists( 'show_time', $raw ) ? (bool) $raw['show_time'] : true;
		$out['kicker']       = array_key_exists( 'kicker', $raw ) ? (bool) $raw['kicker'] : true;
		if ( '' === $out['source'] ) {
			$out['source'] = 'ids';
		}
	}
	if ( 'carousel' === $type || 'list' === $type ) {
		if ( '' === $out['source'] ) {
			$out['source'] = ! empty( $out['ids'] ) ? 'ids' : 'latest';
		}
		if ( 'section' === $out['source'] && '' === $out['section'] ) {
			$out['source'] = 'latest';
		}
		$default_count = 'carousel' === $type ? 5 : 5;
		$out['count']  = max( 1, min( 10, (int) ( $raw['count'] ?? $default_count ) ) );
	}
	if ( 'list' === $type ) {
		$out['numbered']    = array_key_exists( 'numbered', $raw ) ? (bool) $raw['numbered'] : true;
		$out['latest_only'] = (bool) ( $raw['latest_only'] ?? false );
	}
	if ( 'carousel' === $type ) {
		$out['autoplay']    = (bool) ( $raw['autoplay'] ?? false );
		$out['loop']        = array_key_exists( 'loop', $raw ) ? (bool) $raw['loop'] : true;
		$width              = (int) ( $raw['slide_width'] ?? 0 );
		$out['slide_width'] = ( $width >= 20 && $width <= 100 ) ? $width : 0;
	}

	return $out;
}

/**
 * Normalize one element. Returns an error text, or null and the clean element in $clean.
 *
 * @param mixed        $raw  Raw element.
 * @param array<string> $used Ids already in use.
 * @param array|null   $clean Clean element, by reference.
 */
function bdg_normalize_element( $raw, array $used = array(), ?array &$clean = null ): ?string {
	$specs = bdg_type_specs();
	if ( ! is_array( $raw ) ) {
		return 'element must be an object';
	}
	$type = sanitize_key( (string) ( $raw['type'] ?? '' ) );
	if ( ! isset( $specs[ $type ] ) ) {
		return 'unknown element type: ' . $type;
	}
	$pos = bdg_cell_parse( $raw['cell'] ?? '' );
	if ( null === $pos ) {
		return 'bad cell: ' . (string) ( $raw['cell'] ?? '' ) . ' (use A1 to F4)';
	}
	$span = bdg_clean_span( $raw['span'] ?? null, $specs[ $type ]['span'] );
	if ( $pos['col'] + $span['cols'] - 1 > BDG_COLS ) {
		return 'element leaves the grid to the right from ' . $pos['label'];
	}
	if ( $pos['row'] + $span['rows'] - 1 > count( BDG_ROWS ) ) {
		return 'element leaves the grid at the bottom from ' . $pos['label'];
	}
	$id = sanitize_key( (string) ( $raw['id'] ?? '' ) );
	if ( '' === $id ) {
		$n = 1;
		do {
			$id = $type . '-' . $n;
			$n++;
		} while ( in_array( $id, $used, true ) );
	}
	if ( in_array( $id, $used, true ) ) {
		return 'duplicate element id: ' . $id;
	}
	$settings = bdg_clean_settings( $type, $raw['settings'] ?? array() );
	if ( 'story' === $type && $settings['post_id'] < 1 && ! ( 'section' === ( $settings['source'] ?? '' ) && '' !== ( $settings['section'] ?? '' ) ) ) {
		return 'story element ' . $id . ' needs settings.post_id or source section with settings.section';
	}
	if ( 'heading' === $type && '' === $settings['text'] ) {
		return 'heading element ' . $id . ' needs settings.text';
	}

	$clean = array(
		'id'       => $id,
		'type'     => $type,
		'cell'     => $pos['label'],
		'span'     => $span,
		'title'    => sanitize_text_field( (string) ( $raw['title'] ?? '' ) ),
		'settings' => $settings,
	);

	return null;
}

/**
 * The set of cell names an element covers.
 *
 * @param array<string, mixed> $element A clean element.
 * @return array<int, string>
 */
function bdg_cells_of( array $element ): array {
	$pos  = bdg_cell_parse( $element['cell'] );
	$cols = (int) $element['span']['cols'];
	$rows = (int) $element['span']['rows'];
	$out  = array();
	for ( $r = 0; $r < $rows; $r++ ) {
		for ( $c = 0; $c < $cols; $c++ ) {
			$out[] = bdg_cell_label( $pos['col'] + $c, $pos['row'] + $r );
		}
	}

	return $out;
}

/**
 * Check a danger: two elements on one cell. Returns the pairs.
 *
 * @param array<int, array<string, mixed>> $elements Clean elements.
 * @return array<int, array{0:string,1:string,2:string}>
 */
function bdg_overlaps( array $elements ): array {
	$seen = array();
	$out  = array();
	foreach ( $elements as $el ) {
		foreach ( bdg_cells_of( $el ) as $cell ) {
			if ( isset( $seen[ $cell ] ) ) {
				$out[] = array( $seen[ $cell ], $el['id'], $cell );
			} else {
				$seen[ $cell ] = $el['id'];
			}
		}
	}

	return $out;
}

/**
 * Validate and clean a full layout.
 *
 * @param mixed $layout Layout as {elements: [...]} or a bare list.
 * @return array{ok:bool,errors:array<int,string>,layout:array{elements:array<int,array<string,mixed>>}}
 */
function bdg_validate_layout( $layout ): array {
	$elements = array();
	if ( is_array( $layout ) && isset( $layout['elements'] ) && is_array( $layout['elements'] ) ) {
		$elements = array_values( $layout['elements'] );
	} elseif ( is_array( $layout ) && array_is_list( $layout ) ) {
		$elements = $layout;
	}
	$errors = array();
	$clean  = array();
	$used   = array();
	if ( count( $elements ) > BDG_MAX_ELEMENTS ) {
		$errors[] = 'too many elements: the maximum is ' . BDG_MAX_ELEMENTS;
		$elements = array_slice( $elements, 0, BDG_MAX_ELEMENTS );
	}
	foreach ( $elements as $i => $raw ) {
		$one = null;
		$err = bdg_normalize_element( $raw, $used, $one );
		if ( null !== $err ) {
			$errors[] = 'element ' . ( $i + 1 ) . ': ' . $err;
			continue;
		}
		$used[]  = $one['id'];
		$clean[] = $one;
	}
	foreach ( bdg_overlaps( $clean ) as $pair ) {
		$errors[] = 'overlap at ' . $pair[2] . ': ' . $pair[0] . ' and ' . $pair[1];
	}

	return array(
		'ok'     => empty( $errors ),
		'errors' => $errors,
		'layout' => array( 'elements' => $clean ),
	);
}
