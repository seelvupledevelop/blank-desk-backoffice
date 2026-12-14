<?php
/**
 * The small helpers of the desk that do not depend on a theme.
 *
 * The paper name, its language and the standing pages come from the plugin
 * settings. A theme that ships the same functions wins, so the designed paper
 * keeps its own words.
 *
 * @package ChangeEditorial
 */

declare( strict_types = 1 );

namespace ChangeEditorial;

defined( 'ABSPATH' ) || exit;

/* The post types of the paper, when the theme that makes them is not there. */
const AD_TYPE      = 'change_ad';
const PODCAST_TYPE = 'podcast';

/* Story meta: the lead of the story. */
const LEAD_META = '_change_lead';

/* Story meta: the number of reads. */
const READS_META = '_change_reads';

/**
 * The slug of the paper this desk serves.
 */
function paper(): string {
	$fixed = sanitize_key( (string) get_option( 'change_editorial_paper', '' ) );

	if ( '' === $fixed && function_exists( 'get_theme_file_path' ) ) {
		$file = get_theme_file_path( 'paper.txt' );

		if ( is_readable( $file ) ) {
			$fixed = sanitize_key( trim( (string) file_get_contents( $file ) ) );
		}
	}

	return '' !== $fixed ? $fixed : 'paper';
}

/**
 * The paper's name as the paper prints it.
 *
 * @param string $paper Paper slug.
 */
function paper_name( string $paper ): string {
	$name = trim( (string) get_option( 'change_editorial_paper_name', '' ) );

	return '' !== $name ? $name : ucfirst( $paper );
}

/**
 * Is this paper printed with English words?
 *
 * @param string $paper Paper slug.
 */
function is_english( string $paper ): bool {
	/* Hungarian takes the Hungarian words. Every other language takes the
	   English words, because the small words of the screen exist in two
	   languages. The issue line has its own words in every language. */
	return 'hu' !== paper_language();
}

/**
 * A file of this plugin, as a url.
 *
 * @param string $path Path under assets/.
 */
function asset( string $path ): string {
	return CHANGE_EDITORIAL_URL . 'assets/' . ltrim( $path, '/' );
}

/**
 * The picture of a story: the url, the alt text, the credit and the caption.
 *
 * @param \WP_Post $post Story.
 * @return array{url: string, alt: string, credit: string, caption: string}
 */
function image_of( \WP_Post $post ): array {
	$raw   = (string) get_post_meta( $post->ID, '_change_image', true );
	$image = '' === $raw ? array() : json_decode( $raw, true );
	$image = is_array( $image ) ? $image : array();

	$url     = trim( (string) ( $image['url'] ?? get_post_meta( $post->ID, '_change_image_url', true ) ) );
	$alt     = trim( (string) ( $image['alt'] ?? get_post_meta( $post->ID, '_change_image_alt', true ) ) );
	$credit  = trim( (string) ( $image['credit'] ?? get_post_meta( $post->ID, '_change_image_credit', true ) ) );
	$caption = trim( (string) ( $image['caption'] ?? get_post_meta( $post->ID, '_change_image_caption', true ) ) );

	if ( '' !== $url && 0 !== strpos( $url, 'http' ) && 0 !== strpos( $url, '//' ) ) {
		$url = 0 === strpos( $url, '/wp-content/' ) || 0 === strpos( $url, '/wp-includes/' )
			? home_url( $url )
			: home_url( '/' . ltrim( $url, '/' ) );
	}

	if ( '' === $url ) {
		$thumb = get_the_post_thumbnail_url( $post, 'large' );
		$url   = is_string( $thumb ) ? $thumb : '';
	}

	return array(
		'url'     => $url,
		'alt'     => $alt,
		'credit'  => $credit,
		'caption' => $caption,
	);
}

/**
 * The first topic of a story. The default category is not a topic.
 *
 * @param \WP_Post $post Story.
 */
function first_topic( \WP_Post $post ): ?\WP_Term {
	$terms = get_the_category( $post->ID );

	if ( ! is_array( $terms ) ) {
		return null;
	}

	foreach ( $terms as $term ) {
		if ( 'uncategorized' !== $term->slug ) {
			return $term;
		}
	}

	return null;
}

/**
 * The standing pages of the site. A theme that knows its own pages wins.
 *
 * @return array<string, array{title: string, template: string, line: string}>
 */
function paper_pages(): array {
	if ( function_exists( '\ChangePaper\paper_pages' ) ) {
		return (array) \ChangePaper\paper_pages();
	}

	$pages = array(
		'about'   => array( 'title' => 'About', 'template' => '', 'line' => 'The publisher and the desk of the paper appear here.' ),
		'contact' => array( 'title' => 'Contact', 'template' => '', 'line' => 'The address of the desk appears here.' ),
		'privacy' => array( 'title' => 'Privacy', 'template' => '', 'line' => 'The privacy notice of the paper appears here.' ),
		'terms'   => array( 'title' => 'Terms of use', 'template' => '', 'line' => 'The terms of use of the paper appear here.' ),
	);

	foreach ( starter_pages() as $slug => $title ) {
		if ( isset( $pages[ $slug ] ) ) {
			continue;
		}

		$pages[ $slug ] = array(
			'title'    => $title,
			'template' => '',
			'line'     => '',
		);
	}

	return $pages;
}

/**
 * The day of the visit, in the time of the site.
 */
function paper_today(): \DateTimeImmutable {
	return new \DateTimeImmutable( 'now', wp_timezone() );
}

/**
 * A small roman number, for the year of the paper.
 *
 * @param int $number Number.
 */
function roman( int $number ): string {
	$map = array(
		'M'  => 1000,
		'CM' => 900,
		'D'  => 500,
		'CD' => 400,
		'C'  => 100,
		'XC' => 90,
		'L'  => 50,
		'XL' => 40,
		'X'  => 10,
		'IX' => 9,
		'V'  => 5,
		'IV' => 4,
		'I'  => 1,
	);

	$out = '';

	foreach ( $map as $sign => $value ) {
		while ( $number >= $value ) {
			$out   .= $sign;
			$number -= $value;
		}
	}

	return '' !== $out ? $out : 'I';
}

/**
 * The year of the paper as the strip prints it: a Roman number.
 *
 * An empty setting counts the years from 1998.
 */
function desk_volume(): string {
	$set = trim( (string) get_option( 'change_paper_volume', '' ) );

	if ( '' !== $set ) {
		return $set;
	}

	$start = 1998;
	$year  = (int) paper_today()->format( 'Y' );

	return roman( max( 1, $year - $start + 1 ) );
}

/**
 * The number of the issue as the strip prints it.
 *
 * An empty setting counts the day of the year.
 */
function desk_issue(): string {
	$set = trim( (string) get_option( 'change_paper_issue', '' ) );

	return '' !== $set ? $set : (string) ( (int) paper_today()->format( 'z' ) + 1 );
}

/**
 * The issue line: Volume I · No. 1, in the words of the desk language.
 */
function issue_line_text(): string {
	return paper_issue_line();
}

/**
 * Does the page exist?
 *
 * @param string $slug Page slug.
 */
function page_exists( string $slug ): bool {
	return get_page_by_path( $slug ) instanceof \WP_Post;
}

/**
 * Make every missing standing page.
 */
function create_missing_pages(): int {
	$made = 0;

	foreach ( paper_pages() as $slug => $page ) {
		$found = get_page_by_path( $slug );

		if ( $found instanceof \WP_Post ) {
			continue;
		}

		$id = wp_insert_post(
			array(
				'post_title'   => (string) $page['title'],
				'post_name'    => $slug,
				'post_type'    => 'page',
				'post_status'  => 'publish',
				'post_content' => (string) $page['line'],
			),
			true
		);

		if ( is_wp_error( $id ) ) {
			continue;
		}

		if ( '' !== (string) $page['template'] ) {
			update_post_meta( (int) $id, '_wp_page_template', (string) $page['template'] );
		}

		$made++;
	}

	if ( $made > 0 ) {
		log_add( 'pages', 0, (string) $made );
	}

	return $made;
}

/**
 * The number of times a story was opened.
 *
 * @param \WP_Post $post Story.
 */
function read_count( \WP_Post $post ): int {
	return (int) get_post_meta( (int) $post->ID, READS_META, true );
}

/**
 * Raise the read counter of the story of the page by one.
 *
 * A preview, a feed, a search and a story that is not public do not count.
 */
function count_read(): void {
	if ( is_admin() || is_preview() || is_feed() || is_404() || is_search() ) {
		return;
	}

	if ( ! is_singular( 'post' ) ) {
		return;
	}

	$post = get_post();

	if ( ! $post instanceof \WP_Post || ! is_post_publicly_viewable( $post ) ) {
		return;
	}

	update_post_meta( (int) $post->ID, READS_META, read_count( $post ) + 1 );
}
add_action( 'template_redirect', __NAMESPACE__ . '\\count_read' );
