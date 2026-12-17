<?php
/**
 * The worksheet: the page as cells and elements for Hermes AI, and the plan
 * that applies a list of operations to a copy of the grid.
 *
 * @package BlankDesk\Grid
 */

declare( strict_types = 1 );

namespace BlankDesk\Grid;

defined( 'ABSPATH' ) || exit;

/**
 * Add a position name to one clean element.
 *
 * @param array<string, mixed> $el Clean element.
 * @return array<string, mixed>
 */
function bdg_element_view( array $el ): array {
	$pos = bdg_cell_parse( $el['cell'] );
	$el['position'] = array(
		'cell'    => $el['cell'],
		'col'     => $pos['col'],
		'row'     => $pos['row'],
		'label'   => $pos['label'],
		'cols'    => (int) $el['span']['cols'],
		'rows'    => (int) $el['span']['rows'],
		'covers'  => bdg_cells_of( $el ),
	);

	return $el;
}

/**
 * The cells as a map: cell name to element, or null.
 *
 * @param array<int, array<string, mixed>> $elements Clean elements.
 * @return array<string, array<string, mixed>|null>
 */
function bdg_worksheet_cells( array $elements ): array {
	$cells = array_fill_keys( bdg_cell_names(), null );
	foreach ( $elements as $el ) {
		foreach ( bdg_cells_of( $el ) as $cell ) {
			$pos           = bdg_cell_parse( $el['cell'] );
			$cells[ $cell ] = array(
				'id'   => $el['id'],
				'type' => $el['type'],
				'lead' => $el['cell'] === $cell,
				'row'  => $pos['row'],
			);
		}
	}

	return $cells;
}

/**
 * Recent published stories an element can pin.
 *
 * @param int $limit Max stories.
 * @return array<int, array<string, mixed>>
 */
function bdg_story_catalog( int $limit = 30 ): array {
	$posts = get_posts(
		array(
			'post_type'      => 'post',
			'post_status'    => 'publish',
			'posts_per_page' => max( 1, min( 100, $limit ) ),
			'orderby'        => 'date',
			'order'          => 'DESC',
			'no_found_rows'  => true,
		)
	);
	$out = array();
	foreach ( $posts as $post ) {
		$cats    = get_the_category( $post->ID );
		$section = ! empty( $cats ) ? (string) $cats[0]->slug : '';
		$out[]   = array(
			'id'        => (int) $post->ID,
			'title'     => get_the_title( $post ),
			'date'      => get_post_time( 'c', true, $post ),
			'link'      => get_permalink( $post ),
			'section'   => $section,
			'has_image' => has_post_thumbnail( $post ),
		);
	}

	return $out;
}

/**
 * Sections (categories) the AI can use as a story or list filter.
 *
 * @return array<int, array<string, mixed>>
 */
function bdg_section_catalog(): array {
	$terms = get_categories( array( 'hide_empty' => false, 'orderby' => 'name', 'order' => 'ASC' ) );
	$out   = array();
	foreach ( (array) $terms as $term ) {
		$out[] = array(
			'slug'  => (string) $term->slug,
			'name'  => (string) $term->name,
			'count' => (int) $term->count,
		);
	}

	return $out;
}

/**
 * Ad places for the worksheet: the default slot name of every cell, whether a
 * cell is free, and whether the lead-cell rule blocks an ad there.
 *
 * @param array<int, array<string, mixed>> $elements Clean elements.
 * @return array<string, array<string, mixed>>
 */
function bdg_ad_cells( array $elements ): array {
	$cells  = bdg_worksheet_cells( $elements );
	$noLead = (bool) get_option( 'bdg_ad_no_lead', 0 );
	$out    = array();
	foreach ( bdg_cell_names() as $cell ) {
		$lead        = in_array( $cell, array( 'A1', 'A2', 'A3', 'A4' ), true );
		$out[ $cell ] = array(
			'slot'    => 'front_grid_' . strtolower( $cell ),
			'free'    => null === $cells[ $cell ],
			'lead'    => $lead,
			'blocked' => $lead && $noLead,
		);
	}

	return $out;
}

/**
 * A short readable summary of a layout, for the audit log and the answer.
 *
 * @param array<string, mixed> $layout Clean layout.
 */
function bdg_layout_summary( $layout ): string {
	$elements = is_array( $layout ) && isset( $layout['elements'] ) && is_array( $layout['elements'] ) ? $layout['elements'] : array();
	$parts    = array();
	foreach ( $elements as $el ) {
		$parts[] = (string) ( $el['cell'] ?? '?' ) . ':' . (string) ( $el['type'] ?? '?' );
	}

	return count( $elements ) . ' elements; ' . implode( ', ', $parts );
}

/**
 * The worksheet of one grid: the page the AI reads before it plans.
 *
 * @param string $key Grid key.
 * @return array<string, mixed>
 */
function bdg_worksheet( string $key ): array {
	$grid = bdg_get_grid( bdg_clean_key( $key ) );
	if ( null === $grid ) {
		return array( 'ok' => false, 'error' => 'not_found' );
	}
	$elements = $grid['layout']['elements'];
	$views    = array_map( __NAMESPACE__ . '\\bdg_element_view', $elements );
	$pins     = array();
	foreach ( $elements as $el ) {
		if ( 'story' === $el['type'] && (int) ( $el['settings']['post_id'] ?? 0 ) > 0 ) {
			$pins[] = (int) $el['settings']['post_id'];
		}
	}
	$stories = bdg_story_catalog( 30 );
	foreach ( $stories as $i => $row ) {
		$stories[ $i ]['pinned'] = in_array( (int) $row['id'], $pins, true );
	}

	return array(
		'ok'               => true,
		'grid'             => array(
			'key'        => $grid['grid_key'],
			'title'      => $grid['title'],
			'surface'    => $grid['surface'],
			'ref_id'     => $grid['ref_id'],
			'version'    => $grid['version'],
			'updated_at' => $grid['updated_at'],
		),
		'shape'            => bdg_shape(),
		'style'            => bdg_style(),
		'locked'           => bdg_layout_locked(),
		'cell_names'       => bdg_cell_names(),
		'cells'            => bdg_worksheet_cells( $elements ),
		'elements'         => $views,
		'element_types'    => bdg_type_specs_public(),
		'sections'         => bdg_section_catalog(),
		'stories'          => $stories,
		'pinned_story_ids' => array_values( array_unique( $pins ) ),
		'ad_cells'         => bdg_ad_cells( $elements ),
		'operations'       => array(
			'pin'            => 'Pin one published article, or a rotating lead by section: {op:"pin", post_id OR source:"section", section, cell, span?, title?, size?, kicker?, replace?}',
			'carousel'       => 'Carousel of articles: {op:"carousel", cell, span?, ids[] or source:"latest|section", section?, count?, autoplay?, loop?, slide_width?, title?, replace?}',
			'list'           => 'Article list: {op:"list", cell, span?, ids[] or source:"latest|section", section?, count?, numbered?, latest_only?, title?, replace?}',
			'widget'         => 'Other element: {op:"widget", kind:"ad|heading|html|widget", cell, span?, title?, settings:{...}, replace?}',
			'move'           => 'Move an element: {op:"move", id, cell, span?}',
			'resize'         => 'Resize an element: {op:"resize", id, span:{cols,rows}}',
			'remove'         => 'Remove an element: {op:"remove", id}',
			'clear'          => 'Clear the grid: {op:"clear"}',
			'replace_layout' => 'Replace the whole grid: {op:"replace_layout", layout:{elements:[...]}}',
		),
		'layout'           => $grid['layout'],
	);
}

/**
 * A post is a published article. Returns an error text or null.
 *
 * @param mixed $post_id Raw post ID.
 */
function bdg_check_story( $post_id ): ?string {
	$post_id = absint( $post_id );
	if ( $post_id < 1 ) {
		return 'post_id is required';
	}
	$post = get_post( $post_id );
	if ( ! $post instanceof \WP_Post || 'post' !== $post->post_type ) {
		return 'story ' . $post_id . ' does not exist';
	}
	if ( 'publish' !== $post->post_status ) {
		return 'story ' . $post_id . ' is not published';
	}

	return null;
}

/**
 * A new unique element id for one type.
 *
 * @param array<int, array<string, mixed>> $elements Current elements.
 * @param string                           $type     Element type.
 */
function bdg_new_id( array $elements, string $type ): string {
	$used = array_column( $elements, 'id' );
	$type = sanitize_key( $type );
	$n    = 1;
	do {
		$id = $type . '-' . $n;
		$n++;
	} while ( in_array( $id, $used, true ) );

	return $id;
}

/**
 * Apply one operation to the element list. Returns an error text or null.
 *
 * @param array<int, array<string, mixed>> $elements Elements, by reference.
 * @param mixed                            $op       Operation.
 */
function bdg_apply_op( array &$elements, $op ): ?string {
	if ( ! is_array( $op ) ) {
		return 'operation must be an object';
	}
	$name = sanitize_key( (string) ( $op['op'] ?? '' ) );
	$map  = array(
		'add_pin'        => 'pin',
		'add_carousel'   => 'carousel',
		'add_list'       => 'list',
		'add_widget'     => 'widget',
		'add_heading'    => 'heading',
		'add_html'       => 'html',
		'add_ad'         => 'ad',
		'add_story'      => 'pin',
		'add_article'    => 'pin',
	);
	if ( isset( $map[ $name ] ) ) {
		$name = $map[ $name ];
	}

	if ( 'clear' === $name ) {
		$elements = array();

		return null;
	}

	if ( 'replace_layout' === $name ) {
		$checked = bdg_validate_layout( $op['layout'] ?? array() );
		if ( ! $checked['ok'] ) {
			return implode( '; ', $checked['errors'] );
		}
		$elements = $checked['layout']['elements'];

		return null;
	}

	if ( 'remove' === $name || 'move' === $name || 'resize' === $name ) {
		$id   = sanitize_key( (string) ( $op['id'] ?? '' ) );
		$find = null;
		foreach ( $elements as $i => $el ) {
			if ( $el['id'] === $id ) {
				$find = $i;
				break;
			}
		}
		if ( null === $find ) {
			return 'element not found: ' . $id;
		}
		if ( 'remove' === $name ) {
			array_splice( $elements, $find, 1 );

			return null;
		}
		if ( 'resize' === $name ) {
			$specs = bdg_type_specs();
			$elements[ $find ]['span'] = bdg_clean_span( $op['span'] ?? null, $specs[ $elements[ $find ]['type'] ]['span'] );

			return null;
		}
		// move.
		$pos = bdg_cell_parse( $op['cell'] ?? '' );
		if ( null === $pos ) {
			return 'bad cell: ' . (string) ( $op['cell'] ?? '' ) . ' (use A1 to F4)';
		}
		if ( isset( $op['span'] ) ) {
			$specs                     = bdg_type_specs();
			$elements[ $find ]['span'] = bdg_clean_span( $op['span'], $specs[ $elements[ $find ]['type'] ]['span'] );
		}
		$elements[ $find ]['cell'] = $pos['label'];

		return null;
	}

	// Creation operations.
	$specs = bdg_type_specs();
	if ( in_array( $name, array( 'heading', 'html', 'ad' ), true ) ) {
		$kind     = $name;
		$settings = is_array( $op['settings'] ?? null ) ? $op['settings'] : array();
		if ( 'heading' === $kind && isset( $op['text'] ) ) {
			$settings['text'] = (string) $op['text'];
		}
		if ( 'html' === $kind && isset( $op['html'] ) ) {
			$settings['html'] = (string) $op['html'];
		}
		if ( 'ad' === $kind && isset( $op['slot'] ) ) {
			$settings['slot'] = (string) $op['slot'];
		}
		$raw = array(
			'type'     => $kind,
			'cell'     => $op['cell'] ?? '',
			'span'     => $op['span'] ?? null,
			'title'    => $op['title'] ?? '',
			'settings' => $settings,
		);
		$name = 'widget';
		$op['_raw'] = $raw;
	}

	if ( ! in_array( $name, array( 'pin', 'carousel', 'list', 'widget' ), true ) ) {
		return 'unknown operation: ' . $name;
	}

	if ( 'pin' === $name ) {
		$quote = 'section' === sanitize_key( (string) ( $op['source'] ?? '' ) );
		if ( $quote ) {
			$section = sanitize_title( (string) ( $op['section'] ?? '' ) );
			if ( '' === $section ) {
				return 'pin by section needs a section slug';
			}
		} else {
			$err = bdg_check_story( $op['post_id'] ?? 0 );
			if ( null !== $err ) {
				return $err;
			}
		}
		$raw = array(
			'type'     => 'story',
			'cell'     => $op['cell'] ?? '',
			'span'     => $op['span'] ?? null,
			'title'    => $op['title'] ?? '',
			'settings' => array(
				'post_id'      => $quote ? 0 : absint( $op['post_id'] ),
				'source'       => $quote ? 'section' : 'ids',
				'section'      => $quote ? sanitize_title( (string) $op['section'] ) : '',
				'size'         => $op['size'] ?? 'medium',
				'kicker'       => $op['kicker'] ?? true,
				'show_image'   => $op['show_image'] ?? true,
				'show_excerpt' => $op['show_excerpt'] ?? true,
				'show_time'    => $op['show_time'] ?? true,
			),
		);
	}

	if ( 'carousel' === $name || 'list' === $name ) {
		$ids = array_values( array_filter( array_map( 'absint', is_array( $op['ids'] ?? null ) ? $op['ids'] : array() ) ) );
		foreach ( $ids as $pid ) {
			$err = bdg_check_story( $pid );
			if ( null !== $err ) {
				return $err;
			}
		}
		$settings = array(
			'ids'     => $ids,
			'source'  => $op['source'] ?? ( ! empty( $ids ) ? 'ids' : 'latest' ),
			'section' => $op['section'] ?? '',
			'count'   => $op['count'] ?? 5,
		);
		if ( 'carousel' === $name ) {
			$settings['autoplay']    = $op['autoplay'] ?? false;
			$settings['loop']        = $op['loop'] ?? true;
			$settings['slide_width'] = $op['slide_width'] ?? 0;
		} else {
			$settings['numbered']    = $op['numbered'] ?? true;
			$settings['latest_only'] = $op['latest_only'] ?? false;
		}
		$raw = array(
			'type'     => $name,
			'cell'     => $op['cell'] ?? '',
			'span'     => $op['span'] ?? null,
			'title'    => $op['title'] ?? '',
			'settings' => $settings,
		);
	}

	if ( 'widget' === $name && ! isset( $op['_raw'] ) ) {
		$kind = sanitize_key( (string) ( $op['kind'] ?? '' ) );
		if ( ! in_array( $kind, array( 'ad', 'heading', 'html', 'widget' ), true ) ) {
			return 'widget kind must be ad, heading, html or widget';
		}
		$raw = array(
			'type'     => $kind,
			'cell'     => $op['cell'] ?? '',
			'span'     => $op['span'] ?? null,
			'title'    => $op['title'] ?? '',
			'settings' => is_array( $op['settings'] ?? null ) ? $op['settings'] : array(),
		);
	} elseif ( 'widget' === $name ) {
		$raw = $op['_raw'];
	}

	// Check the new element on its own first.
	$one = null;
	$err = bdg_normalize_element( $raw, array(), $one );
	if ( null !== $err ) {
		return $err;
	}
	$one['id'] = bdg_new_id( $elements, $one['type'] );

	// Cells already used.
	$taken = bdg_overlaps(
		array_merge(
			$elements,
			array( $one )
		)
	);
	if ( ! empty( $taken ) ) {
		if ( empty( $op['replace'] ) ) {
			$first = $taken[0];
			return 'cell ' . $first[2] . ' is taken by ' . $first[0] . ' (add replace:true to replace it)';
		}
		$mine   = bdg_cells_of( $one );
		$remove = array();
		foreach ( $elements as $el ) {
			foreach ( bdg_cells_of( $el ) as $cell ) {
				if ( in_array( $cell, $mine, true ) ) {
					$remove[ $el['id'] ] = true;
					break;
				}
			}
		}
		foreach ( $elements as $i => $el ) {
			if ( isset( $remove[ $el['id'] ] ) ) {
				unset( $elements[ $i ] );
			}
		}
		$elements = array_values( $elements );
		$one['id'] = bdg_new_id( $elements, $one['type'] );
	}

	$elements[] = $one;

	return null;
}

/**
 * Plan a list of operations. Writes nothing. Returns the new layout for review.
 *
 * @param string $key        Grid key.
 * @param mixed  $operations List of operations.
 * @param string $note       Short note.
 * @return array<string, mixed>
 */
function bdg_plan( string $key, $operations, string $note = '' ): array {
	$key  = bdg_clean_key( $key );
	$grid = bdg_get_grid( $key );
	if ( null === $grid ) {
		return array( 'ok' => false, 'error' => 'not_found' );
	}
	if ( ! is_array( $operations ) ) {
		return array( 'ok' => false, 'error' => 'bad_operations', 'errors' => array( 'operations must be a list' ) );
	}
	$elements = $grid['layout']['elements'];
	$errors   = array();
	$applied  = array();
	foreach ( $operations as $i => $op ) {
		$err = bdg_apply_op( $elements, $op );
		if ( null !== $err ) {
			$errors[] = 'operation ' . ( $i + 1 ) . ': ' . $err;
			continue;
		}
		$applied[] = is_array( $op ) ? array_merge( $op, array( '_index' => $i + 1 ) ) : $op;
	}
	$checked = bdg_validate_layout( array( 'elements' => $elements ) );
	if ( ! $checked['ok'] ) {
		$errors = array_merge( $errors, $checked['errors'] );
	}
	if ( ! empty( $errors ) ) {
		return array(
			'ok'     => false,
			'error'  => 'plan_invalid',
			'errors' => $errors,
		);
	}

	return array(
		'ok'     => true,
		'grid'   => array( 'key' => $grid['grid_key'], 'base_version' => $grid['version'] ),
		'note'   => sanitize_text_field( $note ),
		'layout' => $checked['layout'],
		'count'  => count( $checked['layout']['elements'] ),
		'cells'  => bdg_worksheet_cells( $checked['layout']['elements'] ),
	);
}

/**
 * Build a plan from a short brief: top story, section focus, story count and
 * ad cells. Uses the story catalog and writes nothing.
 *
 * @param string $key   Grid key.
 * @param mixed  $brief Brief fields (top_story, section, story_count, ad_cells, note).
 * @return array<string, mixed>
 */
function bdg_autoplan( string $key, $brief = array() ): array {
	$key  = bdg_clean_key( $key );
	$grid = bdg_get_grid( $key );
	if ( null === $grid ) {
		return array( 'ok' => false, 'error' => 'not_found' );
	}
	$b       = is_array( $brief ) ? $brief : array();
	$section = sanitize_title( (string) ( $b['section'] ?? '' ) );
	$count   = max( 2, min( 10, (int) ( $b['story_count'] ?? 5 ) ) );
	$ads     = max( 0, min( 4, (int) ( $b['ad_cells'] ?? 2 ) ) );
	$query   = array(
		'post_type'      => 'post',
		'post_status'    => 'publish',
		'posts_per_page' => $count,
		'orderby'        => 'date',
		'order'          => 'DESC',
		'no_found_rows'  => true,
	);
	if ( '' !== $section ) {
		$query['category_name'] = $section;
	}
	$posts = get_posts( $query );
	$ids   = array_map( static fn( $p ): int => (int) $p->ID, (array) $posts );
	$top   = absint( $b['top_story'] ?? 0 );
	if ( $top > 0 ) {
		$err = bdg_check_story( $top );
		if ( null !== $err ) {
			return array( 'ok' => false, 'error' => 'bad_top_story', 'errors' => array( $err ) );
		}
		$ids = array_values( array_unique( array_merge( array( $top ), $ids ) ) );
	}
	if ( empty( $ids ) ) {
		return array( 'ok' => false, 'error' => 'no_stories', 'errors' => array( 'no published story for this brief' ) );
	}
	$source = '' !== $section ? 'section' : 'latest';
	$label  = '' !== $section ? ucwords( str_replace( '-', ' ', $section ) ) : 'Top stories';
	$ops    = array(
		array( 'op' => 'pin', 'post_id' => $ids[0], 'cell' => 'A1', 'span' => array( 'cols' => 2, 'rows' => 1 ), 'size' => 'large', 'replace' => true ),
		array( 'op' => 'carousel', 'cell' => 'A3', 'span' => array( 'cols' => 2, 'rows' => 1 ), 'source' => $source, 'section' => $section, 'count' => $count, 'title' => 'Top stories', 'replace' => true ),
		array( 'op' => 'list', 'cell' => 'B1', 'span' => array( 'cols' => 1, 'rows' => 2 ), 'source' => $source, 'section' => $section, 'count' => $count, 'title' => 'Latest', 'replace' => true ),
		array( 'op' => 'widget', 'kind' => 'heading', 'cell' => 'B2', 'settings' => array( 'text' => $label ), 'replace' => true ),
		array( 'op' => 'widget', 'kind' => 'heading', 'cell' => 'D1', 'span' => array( 'cols' => 2, 'rows' => 1 ), 'settings' => array( 'text' => 'More news' ), 'replace' => true ),
	);
	if ( $ads >= 1 ) {
		$ops[] = array( 'op' => 'widget', 'kind' => 'ad', 'cell' => 'B4', 'settings' => array( 'slot' => 'front_grid_b4' ), 'replace' => true );
	}
	if ( isset( $ids[1] ) ) {
		$ops[] = array( 'op' => 'pin', 'post_id' => $ids[1], 'cell' => 'C2', 'span' => array( 'cols' => 1, 'rows' => 1 ), 'replace' => true );
	}
	if ( isset( $ids[2] ) ) {
		$ops[] = array( 'op' => 'pin', 'post_id' => $ids[2], 'cell' => 'C3', 'span' => array( 'cols' => 1, 'rows' => 1 ), 'replace' => true );
	}
	if ( isset( $ids[3] ) ) {
		$ops[] = array( 'op' => 'pin', 'post_id' => $ids[3], 'cell' => 'C4', 'span' => array( 'cols' => 1, 'rows' => 1 ), 'replace' => true );
	}
	if ( $ads >= 2 ) {
		$ops[] = array( 'op' => 'widget', 'kind' => 'ad', 'cell' => 'E4', 'settings' => array( 'slot' => 'front_grid_e4' ), 'replace' => true );
	}
	if ( 0 === $ads ) {
		foreach ( $grid['layout']['elements'] as $existing ) {
			if ( 'ad' === $existing['type'] ) {
				array_unshift( $ops, array( 'op' => 'remove', 'id' => $existing['id'] ) );
			}
		}
	}
	$plan = bdg_plan( $key, $ops, (string) ( $b['note'] ?? 'autoplan' ) );
	if ( empty( $plan['ok'] ) ) {
		return $plan;
	}
	$plan['brief']   = array( 'section' => $section, 'top_story' => $top, 'story_count' => $count, 'ad_cells' => $ads );
	$plan['summary'] = bdg_layout_summary( $plan['layout'] );

	return $plan;
}

/**
 * Restore one saved version as a new version. One call, fully audited.
 *
 * @param string $key     Grid key.
 * @param int    $version Saved version to restore.
 * @param int    $user_id User that restored it.
 * @param string $note    Note.
 * @return array<string, mixed>
 */
function bdg_restore_version( string $key, int $version, int $user_id = 0, string $note = '' ): array {
	global $wpdb;
	$grid = bdg_get_grid( bdg_clean_key( $key ) );
	if ( null === $grid ) {
		return array( 'ok' => false, 'error' => 'not_found' );
	}
	if ( $version < 1 ) {
		return array( 'ok' => false, 'error' => 'bad_version' );
	}
	$table = bdg_table( 'revisions' );
	$row   = $wpdb->get_row( $wpdb->prepare( "SELECT layout FROM {$table} WHERE grid_id = %d AND version = %d LIMIT 1", $grid['id'], $version ), ARRAY_A );
	if ( ! is_array( $row ) ) {
		return array( 'ok' => false, 'error' => 'version_not_found' );
	}
	$saved = bdg_save_grid( $grid['grid_key'], bdg_decode_layout( $row['layout'] ), $user_id, '' !== $note ? $note : 'restore v' . $version );
	if ( empty( $saved['ok'] ) ) {
		return $saved;
	}
	$saved['restored_version'] = $version;

	return $saved;
}
