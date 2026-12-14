<?php
/**
 * The news sitemap: the stories of the last two days, as Google News reads
 * them.
 *
 * Google keeps two rules: a news sitemap holds the articles of the last two
 * days only, and a file holds at most one thousand of them. This file follows
 * both rules, and the window can be shorter in the settings.
 *
 * @package ChangeSeo
 */

declare( strict_types = 1 );

namespace ChangeSeo;

defined( 'ABSPATH' ) || exit;

/** The most news entries one file may hold. */
const NEWS_MAX = 1000;

/** The window of the news sitemap, when nothing is set. */
const NEWS_HOURS = 48;

/**
 * Is the news sitemap on?
 */
function news_on(): bool {
	return 1 === (int) setting( 'sitemap_news' );
}

/**
 * How many hours back the news sitemap looks. Google says two days; a shorter
 * window is allowed, a longer one is not.
 */
function news_hours(): int {
	$hours = (int) setting( 'sitemap_news_hours' );

	if ( $hours < 1 ) {
		$hours = NEWS_HOURS;
	}

	return max( 1, min( NEWS_HOURS, $hours ) );
}

/**
 * The post types that carry news. A page carries none.
 *
 * @return array<int, string>
 */
function news_types(): array {
	$stored = stored_settings();
	$types  = array_key_exists( 'sitemap_news_types', $stored ) ? (array) $stored['sitemap_news_types'] : array( 'post' );

	$types = array_values( array_filter( array_map( 'strval', $types ), 'post_type_exists' ) );

	return array() === $types ? array( 'post' ) : $types;
}

/**
 * The name of the publication, as the news sitemap writes it.
 */
function news_name(): string {
	$name = trim( (string) setting( 'news_name' ) );

	if ( '' !== $name ) {
		return $name;
	}

	$publisher = trim( (string) setting( 'publisher_name' ) );

	return '' !== $publisher ? $publisher : paper_name( paper() );
}

/**
 * The language of the publication: two letters, as Google News reads it.
 */
function news_language(): string {
	$language = trim( (string) setting( 'news_language' ) );

	if ( '' !== $language ) {
		return strtolower( substr( $language, 0, 2 ) );
	}

	$locale = str_replace( '-', '_', (string) get_locale() );

	return strtolower( substr( $locale, 0, 2 ) );
}

/**
 * The entries of the news sitemap.
 *
 * @return array{total: int, entries: array<int, array<string, mixed>>}
 */
function news_entries(): array {
	$args = array(
		'post_type'              => news_types(),
		'post_status'            => 'publish',
		'posts_per_page'         => NEWS_MAX,
		'paged'                  => 1,
		'orderby'                => array(
			'date' => 'DESC',
			'ID'   => 'DESC',
		),
		'ignore_sticky_posts'    => true,
		'no_found_rows'          => true,
		'has_password'           => false,
		'update_post_term_cache' => false,
		'date_query'             => array(
			array(
				'column'    => 'post_date_gmt',
				'after'     => gmdate( 'Y-m-d H:i:s', time() - news_hours() * HOUR_IN_SECONDS ),
				'inclusive' => true,
			),
		),
		'meta_query'             => excluded_meta_query(), // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
	);

	$skip = reader_ids();

	if ( array() !== $skip ) {
		$args['post__not_in'] = $skip; // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_post__not_in
	}

	$query  = new \WP_Query( $args );
	$out    = array();
	$name   = news_name();
	$lang   = news_language();

	foreach ( $query->posts as $post ) {
		if ( ! $post instanceof \WP_Post ) {
			continue;
		}

		$id    = (int) $post->ID;
		$title = search_title( $id );
		$terms = get_the_terms( $id, 'post_tag' );
		$words = array();

		if ( is_array( $terms ) ) {
			foreach ( array_slice( $terms, 0, 10 ) as $term ) {
				$words[] = (string) $term->name;
			}
		}

		$entry = entry_for_post( $post );

		$entry['news'] = array(
			'name'    => $name,
			'language' => $lang,
			'date'    => sitemap_date( (string) $post->post_date_gmt ),
			'title'   => $title,
			'keywords' => implode( ', ', $words ),
		);

		$out[] = $entry;
	}

	return array(
		'total'   => count( $out ),
		'entries' => $out,
	);
}
