<?php
/**
 * The story query. One place asks the database, so every block, shortcode and
 * command sees the same stories.
 *
 * Published stories only. A draft, a private story, a story in the bin and a
 * password-protected story never appear. A sticky story does not jump the
 * queue.
 *
 * @package ChangeBlocks
 */

declare( strict_types = 1 );

namespace ChangeBlocks;

defined( 'ABSPATH' ) || exit;

const MAX_COUNT = 24;

/**
 * The stories of one block.
 *
 * @param array<string, mixed> $args count, offset, source, order.
 * @return array<int, \WP_Post>
 */
function posts( array $args = array() ): array {
	$args = wp_parse_args(
		$args,
		array(
			'count'  => 6,
			'offset' => 0,
			'source' => 'newest',
			'order'  => 'newest',
		)
	);

	$count  = (int) $args['count'];
	$count  = max( 1, min( MAX_COUNT, $count ) );
	$offset = max( 0, (int) $args['offset'] );
	$order  = 'oldest' === strtolower( (string) $args['order'] ) ? 'ASC' : 'DESC';

	$query_args = array(
		'post_type'           => 'post',
		'post_status'         => 'publish',
		'posts_per_page'      => $count,
		'offset'              => $offset,
		'ignore_sticky_posts' => true,
		'no_found_rows'       => true,
		'has_password'        => false,
		'orderby'             => 'date',
		'order'               => $order,
	);

	$source = sanitize_title( (string) $args['source'] );

	if ( '' !== $source && 'newest' !== $source && 'latest' !== $source ) {
		$term = source_term( $source );

		if ( null === $term ) {
			// The block asks for a name that does not exist. A short empty line
			// is better than the newest stories by accident.
			return array();
		}

		$query_args['tax_query'] = array(
			array(
				'taxonomy' => $term->taxonomy,
				'field'    => 'term_id',
				'terms'    => array( (int) $term->term_id ),
			),
		);
	}

	/**
	 * The query of a block, before it runs. A site may add a category or a
	 * date range here.
	 *
	 * @param array<string, mixed> $query_args The query.
	 * @param array<string, mixed> $args       The settings of the block.
	 */
	$query_args = (array) apply_filters( 'change_blocks_query_args', $query_args, $args );

	$query = new \WP_Query( $query_args );

	return is_array( $query->posts ) ? $query->posts : array();
}

/**
 * The category or the tag a block asks for.
 *
 * @param string $source A category slug or a tag slug.
 */
function source_term( string $source ): ?\WP_Term {
	foreach ( array( 'category', 'post_tag' ) as $taxonomy ) {
		$term = get_term_by( 'slug', $source, $taxonomy );

		if ( $term instanceof \WP_Term ) {
			return $term;
		}
	}

	return null;
}
