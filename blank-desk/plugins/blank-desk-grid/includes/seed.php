<?php
/**
 * Seed for the instance: sample stories, a front grid ("front") and a front
 * page that prints the grid with the bdg/grid block.
 *
 * Idempotent: a second run makes nothing new and changes no saved grid.
 * Called from the instance install seed through function_exists().
 *
 * @package BlankDesk\Grid
 */

declare( strict_types = 1 );

namespace BlankDesk\Grid;

defined( 'ABSPATH' ) || exit;

/**
 * Sample categories for the seed stories. Returns section slug to term id.
 *
 * @return array<string, int>
 */
function bdg_seed_sample_categories(): array {
	$sections = array(
		'world'    => 'World',
		'business' => 'Business',
		'culture'  => 'Culture',
		'sport'    => 'Sport',
	);
	$out      = array();
	foreach ( $sections as $slug => $name ) {
		$term = term_exists( $slug, 'category' );
		if ( is_array( $term ) ) {
			$out[ $slug ] = (int) $term['term_id'];
			continue;
		}
		if ( is_numeric( $term ) ) {
			$out[ $slug ] = (int) $term;
			continue;
		}
		$made         = wp_insert_term( $name, 'category', array( 'slug' => $slug ) );
		$out[ $slug ] = is_wp_error( $made ) ? 0 : (int) $made['term_id'];
	}

	return $out;
}

/**
 * Sample stories for the seed grid. Returns published post IDs in order.
 *
 * @return array<int, int>
 */
function bdg_seed_sample_posts(): array {
	$cats    = bdg_seed_sample_categories();
	$samples = array(
		array(
			'slug'    => 'grid-sample-tram-line',
			'title'   => 'City council approves new tram line',
			'section' => 'world',
			'excerpt' => 'The new line links the station to the river. Work starts next spring.',
		),
		array(
			'slug'    => 'grid-sample-markets-steady',
			'title'   => 'Markets steady as inflation slows',
			'section' => 'business',
			'excerpt' => 'Prices rose less than last month and traders expect a quiet week.',
		),
		array(
			'slug'    => 'grid-sample-gallery-opens',
			'title'   => 'New gallery opens with local artists',
			'section' => 'culture',
			'excerpt' => 'The first show has thirty works from painters and makers in the region.',
		),
		array(
			'slug'    => 'grid-sample-bridge-repairs',
			'title'   => 'Harbour bridge repairs finish early',
			'section' => 'world',
			'excerpt' => 'The bridge opens again to buses and cars this weekend.',
		),
		array(
			'slug'    => 'grid-sample-league-opener',
			'title'   => 'Home team wins league opener',
			'section' => 'sport',
			'excerpt' => 'Two late goals gave the home side the first points of the season.',
		),
		array(
			'slug'    => 'grid-sample-tech-jobs',
			'title'   => 'Tech firms add jobs in the region',
			'section' => 'business',
			'excerpt' => 'Three companies plan to hire more than two hundred people this year.',
		),
		array(
			'slug'    => 'grid-sample-festival-crowds',
			'title'   => 'Festival draws record crowds',
			'section' => 'culture',
			'excerpt' => 'Organisers counted more visits than in any earlier year.',
		),
	);
	$ids     = array();
	foreach ( $samples as $s ) {
		$found = get_page_by_path( $s['slug'], OBJECT, 'post' );
		if ( $found instanceof \WP_Post && 'trash' !== $found->post_status ) {
			$ids[] = (int) $found->ID;
			continue;
		}
		$id = wp_insert_post(
			array(
				'post_type'     => 'post',
				'post_status'   => 'publish',
				'post_title'    => $s['title'],
				'post_name'     => $s['slug'],
				'post_content'  => $s['excerpt'],
				'post_excerpt'  => $s['excerpt'],
				'post_category' => ! empty( $cats[ $s['section'] ] ) ? array( $cats[ $s['section'] ] ) : array(),
			)
		);
		if ( is_int( $id ) && $id > 0 ) {
			update_post_meta( $id, '_bdg_seed', 1 );
			$ids[] = $id;
		}
	}

	return $ids;
}

/**
 * The seed layout of the front grid. All 24 cells are used.
 *
 * @param array<int, int> $post_ids Sample post IDs.
 * @return array{elements:array<int,array<string,mixed>>}
 */
function bdg_seed_front_layout( array $post_ids ): array {
	$p = static function ( int $i ) use ( $post_ids ): int {
		return (int) ( $post_ids[ $i ] ?? 0 );
	};
	$story = static function ( string $cell, int $index, array $span ): array {
		return array(
			'type'     => 'story',
			'cell'     => $cell,
			'span'     => array( 'cols' => $span[0], 'rows' => $span[1] ),
			'title'    => '',
			'settings' => array(
				'post_id'      => $index,
				'show_image'   => true,
				'show_excerpt' => true,
				'show_time'    => true,
			),
		);
	};

	$elements = array(
		$story( 'A1', $p( 0 ), array( 2, 1 ) ),
		array(
			'type'     => 'carousel',
			'cell'     => 'A3',
			'span'     => array( 'cols' => 2, 'rows' => 1 ),
			'title'    => 'Top stories',
			'settings' => array( 'source' => 'latest', 'count' => 5 ),
		),
		array(
			'type'     => 'list',
			'cell'     => 'B1',
			'span'     => array( 'cols' => 1, 'rows' => 2 ),
			'title'    => 'Latest',
			'settings' => array( 'source' => 'latest', 'count' => 5, 'numbered' => true ),
		),
		array(
			'type'     => 'heading',
			'cell'     => 'B2',
			'span'     => array( 'cols' => 1, 'rows' => 1 ),
			'title'    => '',
			'settings' => array( 'text' => 'World', 'url' => '/category/world/' ),
		),
		array(
			'type'     => 'heading',
			'cell'     => 'B3',
			'span'     => array( 'cols' => 1, 'rows' => 1 ),
			'title'    => '',
			'settings' => array( 'text' => 'Business', 'url' => '/category/business/' ),
		),
		array(
			'type'     => 'ad',
			'cell'     => 'B4',
			'span'     => array( 'cols' => 1, 'rows' => 1 ),
			'title'    => '',
			'settings' => array( 'slot' => 'front_grid_b4' ),
		),
		$story( 'C2', $p( 1 ), array( 1, 1 ) ),
		$story( 'C3', $p( 2 ), array( 1, 1 ) ),
		$story( 'C4', $p( 3 ), array( 1, 1 ) ),
		array(
			'type'     => 'heading',
			'cell'     => 'D1',
			'span'     => array( 'cols' => 2, 'rows' => 1 ),
			'title'    => '',
			'settings' => array( 'text' => 'More news', 'url' => '' ),
		),
		array(
			'type'     => 'carousel',
			'cell'     => 'D3',
			'span'     => array( 'cols' => 2, 'rows' => 1 ),
			'title'    => 'More stories',
			'settings' => array( 'source' => 'latest', 'count' => 4 ),
		),
		$story( 'E1', $p( 4 ), array( 1, 1 ) ),
		array(
			'type'     => 'list',
			'cell'     => 'E2',
			'span'     => array( 'cols' => 1, 'rows' => 2 ),
			'title'    => 'Most read',
			'settings' => array( 'source' => 'latest', 'count' => 4, 'numbered' => true ),
		),
		$story( 'E3', $p( 5 ), array( 1, 1 ) ),
		array(
			'type'     => 'ad',
			'cell'     => 'E4',
			'span'     => array( 'cols' => 1, 'rows' => 1 ),
			'title'    => '',
			'settings' => array( 'slot' => 'front_grid_e4' ),
		),
		array(
			'type'     => 'heading',
			'cell'     => 'F1',
			'span'     => array( 'cols' => 1, 'rows' => 1 ),
			'title'    => '',
			'settings' => array( 'text' => 'Opinion', 'url' => '' ),
		),
		$story( 'F3', $p( 6 ), array( 2, 1 ) ),
	);

	// Drop a story element when the sample post is missing.
	$elements = array_values(
		array_filter(
			$elements,
			static function ( array $el ): bool {
				return 'story' !== $el['type'] || (int) $el['settings']['post_id'] > 0;
			}
		)
	);

	return array( 'elements' => $elements );
}

/**
 * Make the front page that prints the grid, and set it as the static front page
 * when no front page is set. Returns the page ID.
 */
function bdg_seed_front_page(): int {
	$page    = get_page_by_path( 'front-page', OBJECT, 'page' );
	$page_id = $page instanceof \WP_Post && 'trash' !== $page->post_status ? (int) $page->ID : 0;
	if ( $page_id < 1 ) {
		$page_id = (int) wp_insert_post(
			array(
				'post_type'    => 'page',
				'post_status'  => 'publish',
				'post_title'   => 'Front page',
				'post_name'    => 'front-page',
				'post_content' => '<!-- wp:bdg/grid {"key":"front"} /-->',
			)
		);
	} elseif ( ! has_block( 'bdg/grid', $page_id ) ) {
		$content = (string) get_post_field( 'post_content', $page_id );
		wp_update_post(
			array(
				'ID'           => $page_id,
				'post_content' => trim( $content . "\n<!-- wp:bdg/grid {\"key\":\"front\"} /-->" ),
			)
		);
	}
	if ( $page_id > 0 ) {
		$current      = (int) get_option( 'page_on_front', 0 );
		$current_post = $current > 0 ? get_post( $current ) : null;
		if ( 'page' !== get_option( 'show_on_front' ) || ! $current_post instanceof \WP_Post || 'publish' !== $current_post->post_status ) {
			update_option( 'show_on_front', 'page' );
			update_option( 'page_on_front', $page_id );
		}
	}

	return $page_id;
}

/**
 * Seed the front grid and its front page. Safe to run again.
 *
 * @return array<string, mixed>
 */
function bdg_seed_front(): array {
	$out  = array( 'ok' => true, 'created' => false, 'page' => 0, 'posts' => 0, 'version' => 0 );
	$grid = bdg_get_grid( 'front' );
	if ( null === $grid ) {
		$ids          = bdg_seed_sample_posts();
		$out['posts'] = count( $ids );
		$page_id      = bdg_seed_front_page();
		$made         = bdg_create_grid( 'front', 'Front page', 'front', $page_id, 0 );
		if ( empty( $made['ok'] ) ) {
			return array_merge(
				$out,
				array( 'ok' => false, 'error' => (string) ( $made['error'] ?? 'create_failed' ) )
			);
		}
		$saved = bdg_save_grid( 'front', bdg_seed_front_layout( $ids ), 0, 'seed front grid' );
		if ( empty( $saved['ok'] ) ) {
			return array_merge(
				$out,
				array( 'ok' => false, 'error' => 'layout: ' . implode( '; ', (array) ( $saved['errors'] ?? array() ) ) )
			);
		}
		$out['created'] = true;
		$out['page']    = $page_id;
		$out['version'] = (int) ( $saved['version'] ?? 0 );

		return $out;
	}

	$out['version'] = (int) $grid['version'];
	$out['page']    = (int) get_option( 'page_on_front', 0 );
	$current_post   = $out['page'] > 0 ? get_post( $out['page'] ) : null;
	if ( 'page' !== get_option( 'show_on_front' ) || ! $current_post instanceof \WP_Post || 'publish' !== $current_post->post_status ) {
		$out['page'] = bdg_seed_front_page();
	}

	return $out;
}
