<?php
/**
 * The RSS sitemap: the newest addresses in a feed.
 *
 * A reader and a search engine both read it. It is smaller than the XML
 * sitemap, so a small site sends it to a tool that asks for a feed.
 *
 * @package ChangeSeo
 */

declare( strict_types = 1 );

namespace ChangeSeo;

defined( 'ABSPATH' ) || exit;

/** The most items the feed holds. */
const RSS_MAX = 100;

/**
 * How many items the feed holds.
 */
function rss_count(): int {
	$args = array(
		'post_type'      => sitemap_post_types(),
		'post_status'    => 'publish',
		'posts_per_page' => RSS_MAX,
		'fields'         => 'ids',
		'no_found_rows'  => false,
		'has_password'   => false,
	);

	$skip = reader_ids();

	if ( array() !== $skip ) {
		$args['post__not_in'] = $skip; // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_post__not_in
	}

	$query = new \WP_Query( $args );

	return min( RSS_MAX, (int) $query->found_posts );
}

/**
 * The feed of the newest addresses.
 */
function rss_sitemap(): string {
	$args = array(
		'post_type'              => sitemap_post_types(),
		'post_status'            => 'publish',
		'posts_per_page'         => RSS_MAX,
		'orderby'                => array(
			'date' => 'DESC',
			'ID'   => 'DESC',
		),
		'ignore_sticky_posts'    => true,
		'no_found_rows'          => true,
		'has_password'           => false,
		'update_post_term_cache' => false,
		'meta_query'             => excluded_meta_query(), // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
	);

	$skip = reader_ids();

	if ( array() !== $skip ) {
		$args['post__not_in'] = $skip; // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_post__not_in
	}

	$query = new \WP_Query( $args );

	$out  = '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
	$out .= '<rss version="2.0">' . "\n";
	$out .= "\t" . '<channel>' . "\n";
	$out .= "\t\t" . '<title>' . esc_xml( paper_name( paper() ) ) . '</title>' . "\n";
	$out .= "\t\t" . '<link>' . esc_xml( home_url( '/' ) ) . '</link>' . "\n";
	$out .= "\t\t" . '<description>' . esc_xml( (string) get_bloginfo( 'description' ) ) . '</description>' . "\n";
	$out .= "\t\t" . '<language>' . esc_xml( str_replace( '_', '-', (string) get_locale() ) ) . '</language>' . "\n";

	foreach ( $query->posts as $post ) {
		if ( ! $post instanceof \WP_Post ) {
			continue;
		}

		$date = sitemap_date( (string) $post->post_date_gmt );
		$link = (string) get_permalink( (int) $post->ID );

		$out .= "\t\t" . '<item>' . "\n";
		$out .= "\t\t\t" . '<title>' . esc_xml( search_title( (int) $post->ID ) ) . '</title>' . "\n";
		$out .= "\t\t\t" . '<link>' . esc_xml( $link ) . '</link>' . "\n";
		$out .= "\t\t\t" . '<guid isPermaLink="true">' . esc_xml( $link ) . '</guid>' . "\n";

		if ( '' !== $date ) {
			$out .= "\t\t\t" . '<pubDate>' . esc_xml( (string) mysql2date( 'D, d M Y H:i:s +0000', $date, false ) ) . '</pubDate>' . "\n";
		}

		$out .= "\t\t" . '</item>' . "\n";
	}

	$out .= "\t" . '</channel>' . "\n";
	$out .= '</rss>' . "\n";

	return $out;
}
