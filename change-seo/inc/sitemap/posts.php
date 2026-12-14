<?php
/**
 * The stories, the pages and the terms of the sitemaps: which lists exist,
 * which one is on, and the entries of one page of a list.
 *
 * A story leaves the sitemap in four cases: the search engines may not see it,
 * the editor kept it out, the page belongs to a reader, or the story has a
 * password.
 *
 * @package ChangeSeo
 */

declare( strict_types = 1 );

namespace ChangeSeo;

defined( 'ABSPATH' ) || exit;

/** The number of addresses on one page of a sitemap, when nothing is set. */
const SITEMAP_SIZE = 1000;

/** The largest number of addresses WordPress allows on one page. */
const SITEMAP_SIZE_MAX = 2000;

/** The smallest number, so a mistake in the settings cannot make a thousand files. */
const SITEMAP_SIZE_MIN = 50;

/**
 * The number of addresses on one page of a sitemap.
 */
function sitemap_page_size(): int {
	$size = (int) setting( 'sitemap_page_size' );

	if ( $size < SITEMAP_SIZE_MIN ) {
		$size = SITEMAP_SIZE;
	}

	return max( SITEMAP_SIZE_MIN, min( SITEMAP_SIZE_MAX, $size ) );
}

/**
 * The post types that can have a sitemap: the public ones, without the media
 * store, because an image shows through the page that holds it.
 *
 * @return array<int, string>
 */
function sitemap_post_types(): array {
	$out   = array();
	$types = get_post_types( array( 'public' => true ), 'objects' );

	foreach ( $types as $name => $type ) {
		if ( 'attachment' === $name ) {
			continue;
		}

		/* A public type may answer false on publicly_queryable and still have a
		   page: a site can set it. The public mark is the one that counts here. */
		if ( empty( $type->public ) ) {
			continue;
		}

		$out[] = (string) $name;
	}

	/**
	 * The post types of the sitemap.
	 *
	 * @param array<int, string> $out The names.
	 */
	$out = (array) apply_filters( 'change_seo_sitemap_post_types', $out );

	return array_values( array_filter( array_map( 'strval', $out ), 'post_type_exists' ) );
}

/**
 * The taxonomies that can have a sitemap. The format of a post is not one:
 * it makes a copy of a list, not a page of its own.
 *
 * @return array<int, string>
 */
function sitemap_taxonomies(): array {
	$out = array();

	foreach ( get_taxonomies( array( 'public' => true ), 'objects' ) as $name => $taxonomy ) {
		if ( 'post_format' === $name ) {
			continue;
		}

		$out[] = (string) $name;
	}

	/**
	 * The taxonomies of the sitemap.
	 *
	 * @param array<int, string> $out The names.
	 */
	$out = (array) apply_filters( 'change_seo_sitemap_taxonomies', $out );

	return array_values( array_filter( array_map( 'strval', $out ), 'taxonomy_exists' ) );
}

/**
 * The settings as they are stored, without the defaults.
 *
 * @return array<string, mixed>
 */
function stored_settings(): array {
	$stored = get_option( 'change_seo', array() );

	return is_array( $stored ) ? $stored : array();
}

/**
 * Is a switch of a list on? A list nobody set yet is on.
 *
 * @param string $key  The key of the setting.
 * @param string $name The name of the list.
 */
function list_switch( string $key, string $name ): bool {
	$stored = stored_settings();

	if ( ! array_key_exists( $key, $stored ) ) {
		return true;
	}

	$list = is_array( $stored[ $key ] ) ? $stored[ $key ] : array();

	return in_array( $name, array_map( 'strval', $list ), true );
}

/**
 * Is the sitemap of a post type on?
 *
 * @param string $type The post type.
 */
function type_enabled( string $type ): bool {
	return list_switch( 'sitemap_types', $type );
}

/**
 * Is the sitemap of a taxonomy on?
 *
 * @param string $taxonomy The taxonomy.
 */
function taxonomy_enabled( string $taxonomy ): bool {
	return list_switch( 'sitemap_taxes', $taxonomy );
}

/**
 * The name a post type shows on the screen.
 *
 * @param string $type The post type.
 */
function type_label( string $type ): string {
	/* The two types of WordPress core carry the words of the desk, so the
	   screen reads the same on a site that has no language pack. */
	$ours = array(
		'post'       => desk_t( 'Cikkek', 'Articles' ),
		'page'       => desk_t( 'Oldalak', 'Pages' ),
		'attachment' => desk_t( 'Képek', 'Pictures' ),
	);

	if ( isset( $ours[ $type ] ) ) {
		return $ours[ $type ];
	}

	$object = get_post_type_object( $type );

	if ( $object instanceof \WP_Post_Type && isset( $object->labels->name ) ) {
		return (string) $object->labels->name;
	}

	return $type;
}

/**
 * The name a taxonomy shows on the screen.
 *
 * @param string $taxonomy The taxonomy.
 */
function taxonomy_label( string $taxonomy ): string {
	$ours = array(
		'category' => desk_t( 'Kategóriák', 'Categories' ),
		'post_tag' => desk_t( 'Címkék', 'Tags' ),
	);

	if ( isset( $ours[ $taxonomy ] ) ) {
		return $ours[ $taxonomy ];
	}

	$object = get_taxonomy( $taxonomy );

	if ( $object instanceof \WP_Taxonomy && isset( $object->labels->name ) ) {
		return (string) $object->labels->name;
	}

	return $taxonomy;
}

/**
 * The pages that belong to a reader: the account page and the saved stories.
 * They stay out of the sitemap while the desk keeps them out of the search.
 *
 * @return array<int>
 */
function reader_ids(): array {
	if ( 1 !== (int) setting( 'noindex_reader' ) ) {
		return array();
	}

	$ids     = array();
	$account = (int) get_option( 'change_readers_account_page', 0 );

	if ( $account > 0 ) {
		$ids[] = $account;
	}

	$pages = get_posts(
		array(
			'post_type'              => 'page',
			'post_status'            => 'publish',
			'numberposts'            => -1,
			'fields'                 => 'ids',
			'no_found_rows'          => true,
			'update_post_term_cache' => false,
			'update_post_meta_cache' => false,
		)
	);

	foreach ( $pages as $id ) {
		$content = (string) get_post_field( 'post_content', (int) $id );

		if ( false !== strpos( $content, '[change_readers_account' ) || false !== strpos( $content, '[change_readers_saved' ) ) {
			$ids[] = (int) $id;
		}
	}

	return array_values( array_unique( $ids ) );
}

/**
 * The query that keeps the noindex stories and the stories an editor kept out
 * of a list.
 *
 * @return array<string, mixed>
 */
function excluded_meta_query(): array {
	return array(
		'relation' => 'AND',
		array(
			'relation' => 'OR',
			array(
				'key'     => META_NOINDEX,
				'compare' => 'NOT EXISTS',
			),
			array(
				'key'     => META_NOINDEX,
				'compare' => '!=',
				'value'   => '1',
			),
		),
		array(
			'relation' => 'OR',
			array(
				'key'     => META_SITEMAP,
				'compare' => 'NOT EXISTS',
			),
			array(
				'key'     => META_SITEMAP,
				'compare' => '!=',
				'value'   => '1',
			),
		),
	);
}

/**
 * Does a story stay out of the sitemap?
 *
 * @param int $post_id Story.
 */
function is_excluded( int $post_id ): bool {
	if ( '1' === (string) get_post_meta( $post_id, META_NOINDEX, true ) ) {
		return true;
	}

	if ( '1' === (string) get_post_meta( $post_id, META_SITEMAP, true ) ) {
		return true;
	}

	$post = get_post( $post_id );

	if ( $post instanceof \WP_Post && '' !== (string) $post->post_password ) {
		return true;
	}

	return in_array( $post_id, reader_ids(), true );
}

/**
 * A moment as the sitemap writes it.
 *
 * @param string $gmt The moment in the database, in GMT.
 */
function sitemap_date( string $gmt ): string {
	$gmt = trim( $gmt );

	if ( '' === $gmt || 0 === strpos( $gmt, '0000' ) ) {
		return '';
	}

	$time = strtotime( $gmt . ' UTC' );

	return false === $time ? '' : gmdate( 'c', $time );
}

/**
 * The priority of a list. Google reads none of it; the field is here because
 * the other sitemap tools have it, and a search engine that reads the old
 * protocol still sees a sane order.
 *
 * @param string $type The post type.
 */
function priority_for( string $type ): string {
	$stored = stored_settings();
	$map    = is_array( $stored['sitemap_priority'] ?? null ) ? $stored['sitemap_priority'] : array();

	if ( isset( $map[ $type ] ) ) {
		$value = (string) $map[ $type ];
		$value = number_format( (float) $value, 1, '.', '' );

		if ( (float) $value >= 0.0 && (float) $value <= 1.0 ) {
			return $value;
		}
	}

	return 'post' === $type ? '0.8' : '0.5';
}

/**
 * The change frequency of a list.
 *
 * @param string $type The post type.
 */
/**
 * The words of the change frequency on the screen. The value stays the word of
 * the protocol, so a search engine reads it; only the label is translated.
 *
 * @return array<string, string>
 */
function changefreq_words(): array {
	return array(
		'always'  => desk_t( 'mindig', 'always' ),
		'hourly'  => desk_t( 'óránként', 'hourly' ),
		'daily'   => desk_t( 'naponta', 'daily' ),
		'weekly'  => desk_t( 'hetente', 'weekly' ),
		'monthly' => desk_t( 'havonta', 'monthly' ),
		'yearly'  => desk_t( 'évente', 'yearly' ),
		'never'   => desk_t( 'soha', 'never' ),
	);
}

/**
 * The change frequency of one type.
 *
 * @param string $type The post type.
 */
function changefreq_for( string $type ): string {
	$allowed = array( 'always', 'hourly', 'daily', 'weekly', 'monthly', 'yearly', 'never' );
	$stored  = stored_settings();
	$map     = is_array( $stored['sitemap_changefreq'] ?? null ) ? $stored['sitemap_changefreq'] : array();

	if ( isset( $map[ $type ] ) && in_array( (string) $map[ $type ], $allowed, true ) ) {
		return (string) $map[ $type ];
	}

	return 'post' === $type ? 'daily' : 'weekly';
}

/**
 * The query of one page of a post type.
 *
 * @param string $type The post type.
 * @param int    $page The page.
 * @return array<string, mixed>
 */
function type_query_args( string $type, int $page ): array {
	$args = array(
		'post_type'              => $type,
		'post_status'            => 'publish',
		'posts_per_page'         => sitemap_page_size(),
		'paged'                  => max( 1, $page ),
		'orderby'                => array(
			'date' => 'DESC',
			'ID'   => 'DESC',
		),
		'ignore_sticky_posts'    => true,
		'no_found_rows'          => false,
		'has_password'           => false,
		'update_post_term_cache' => false,
		'meta_query'             => excluded_meta_query(), // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
	);

	$skip = reader_ids();

	if ( array() !== $skip ) {
		$args['post__not_in'] = $skip; // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_post__not_in
	}

	return $args;
}

/**
 * How many addresses one post type holds.
 *
 * @param string $type The post type.
 */
function type_total( string $type ): int {
	$args                    = type_query_args( $type, 1 );
	$args['posts_per_page']  = 1;
	$args['fields']          = 'ids';
	$args['no_found_rows']   = false;

	$query = new \WP_Query( $args );

	return (int) $query->found_posts;
}

/**
 * The moment a post type last changed.
 *
 * @param string $type The post type.
 */
function type_lastmod( string $type ): string {
	$posts = get_posts(
		array(
			'post_type'              => $type,
			'post_status'            => 'publish',
			'numberposts'            => 1,
			'orderby'                => 'modified',
			'order'                  => 'DESC',
			'fields'                 => 'ids',
			'no_found_rows'          => true,
			'update_post_term_cache' => false,
			'update_post_meta_cache' => false,
			'has_password'           => false,
		)
	);

	if ( array() === $posts ) {
		return '';
	}

	return sitemap_date( (string) get_post_modified_time( 'Y-m-d H:i:s', true, (int) $posts[0] ) );
}

/**
 * One entry of the sitemap, from a story.
 *
 * @param \WP_Post $post Story.
 * @return array<string, mixed>
 */
function entry_for_post( \WP_Post $post ): array {
	$id      = (int) $post->ID;
	$lastmod = sitemap_date( (string) $post->post_modified_gmt );

	if ( '' === $lastmod ) {
		$lastmod = sitemap_date( (string) $post->post_date_gmt );
	}

	return array(
		'loc'        => (string) get_permalink( $id ),
		'lastmod'    => $lastmod,
		'changefreq' => changefreq_for( (string) $post->post_type ),
		'priority'   => priority_for( (string) $post->post_type ),
		'images'     => 1 === (int) setting( 'sitemap_images' ) ? images_for( $id ) : array(),
	);
}

/**
 * The entries of one page of a post type.
 *
 * @param string $type The post type.
 * @param int    $page The page.
 * @return array{total: int, entries: array<int, array<string, mixed>>}
 */
function type_entries( string $type, int $page ): array {
	$query = new \WP_Query( type_query_args( $type, $page ) );
	$out   = array();

	foreach ( $query->posts as $post ) {
		if ( ! $post instanceof \WP_Post ) {
			continue;
		}

		$out[] = entry_for_post( $post );
	}

	return array(
		'total'   => (int) $query->found_posts,
		'entries' => $out,
	);
}

/**
 * How many terms one taxonomy holds.
 *
 * @param string $taxonomy The taxonomy.
 */
function term_total( string $taxonomy ): int {
	$count = wp_count_terms(
		array(
			'taxonomy'   => $taxonomy,
			'hide_empty' => true,
		)
	);

	return is_wp_error( $count ) ? 0 : (int) $count;
}

/**
 * The entries of one page of a taxonomy.
 *
 * @param string $taxonomy The taxonomy.
 * @param int    $page     The page.
 * @return array{total: int, entries: array<int, array<string, mixed>>}
 */
function term_entries( string $taxonomy, int $page ): array {
	$size  = sitemap_page_size();
	$terms = get_terms(
		array(
			'taxonomy'   => $taxonomy,
			'hide_empty' => true,
			'number'     => $size,
			'offset'     => ( max( 1, $page ) - 1 ) * $size,
			'orderby'    => 'name',
			'order'      => 'ASC',
		)
	);

	if ( is_wp_error( $terms ) ) {
		return array(
			'total'   => 0,
			'entries' => array(),
		);
	}

	$out = array();

	foreach ( $terms as $term ) {
		if ( '1' === (string) get_term_meta( (int) $term->term_id, META_NOINDEX, true ) ) {
			continue;
		}

		$link = get_term_link( $term );

		if ( is_wp_error( $link ) ) {
			continue;
		}

		$out[] = array(
			'loc'        => (string) $link,
			'lastmod'    => '',
			'changefreq' => 'weekly',
			'priority'   => '0.4',
			'images'     => array(),
		);
	}

	return array(
		'total'   => term_total( $taxonomy ),
		'entries' => $out,
	);
}
