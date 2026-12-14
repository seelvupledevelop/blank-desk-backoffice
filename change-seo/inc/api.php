<?php
/**
 * The plain calls of the search plugin.
 *
 * A theme that prints its own head reads the fields with change_seo_fields(),
 * or prints the tags of the page with change_seo_head(). A theme that calls
 * wp_head() needs no call: the plugin adds the tags itself.
 *
 * @package ChangeSeo
 */

declare( strict_types = 1 );

defined( 'ABSPATH' ) || exit;

if ( ! function_exists( 'change_seo_fields' ) ) {
	/**
	 * The search fields of a story, a page or the page of the screen.
	 *
	 * @param \WP_Post|int|null $post Story or page. Empty, the page of the screen.
	 * @return array{title: string, title_tag: string, description: string, keyword: string, canonical: string, image: string, schema: string, noindex: bool, paid: bool}
	 */
	function change_seo_fields( $post = null ): array {
		if ( $post instanceof \WP_Post ) {
			$id = (int) $post->ID;
		} elseif ( is_numeric( $post ) && (int) $post > 0 ) {
			$id = (int) $post;
		} else {
			$id = is_singular() ? (int) get_queried_object_id() : 0;
		}

		if ( $id < 1 ) {
			$title = \ChangeSeo\page_title();

			return array(
				'title'       => $title,
				'title_tag'   => $title,
				'description' => \ChangeSeo\page_description(),
				'keyword'     => '',
				'canonical'   => \ChangeSeo\canonical_url(),
				'image'       => \ChangeSeo\page_image(),
				'schema'      => '',
				'noindex'     => \ChangeSeo\is_noindex(),
				'paid'        => false,
			);
		}

		$schema = (string) get_post_meta( $id, \ChangeSeo\META_SCHEMA, true );
		$schema = in_array( $schema, \ChangeSeo\SCHEMAS, true )
			? $schema
			: ( 'page' === (string) get_post_type( $id ) ? 'WebPage' : 'NewsArticle' );

		$canonical = trim( (string) get_post_meta( $id, \ChangeSeo\META_CANONICAL, true ) );

		if ( '' === $canonical ) {
			$link      = wp_get_canonical_url( $id );
			$canonical = is_string( $link ) ? $link : '';
		}

		$image = \ChangeSeo\image_for( $id );

		if ( '' === $image ) {
			$image = trim( (string) \ChangeSeo\setting( 'default_image' ) );
		}

		return array(
			'title'       => \ChangeSeo\search_title( $id ),
			'title_tag'   => \ChangeSeo\title_for_post( $id ),
			'description' => \ChangeSeo\description_for_post( $id ),
			'keyword'     => (string) get_post_meta( $id, \ChangeSeo\META_KEYWORD, true ),
			'canonical'   => $canonical,
			'image'       => $image,
			'schema'      => $schema,
			'noindex'     => '1' === (string) get_post_meta( $id, \ChangeSeo\META_NOINDEX, true ),
			'paid'        => \ChangeSeo\is_paid_story( $id ),
		);
	}
}

if ( ! function_exists( 'change_seo_head' ) ) {
	/**
	 * The tags of the page of the screen, as a string: the description, the
	 * canonical link, the robots line, the share card and the schema.
	 *
	 * A theme that prints its own head puts this string before </head>. The
	 * string starts with the mark of the plugin, so the plugin adds no second
	 * set of tags to the page.
	 *
	 * @param bool $with_robots Print the robots line.
	 * @param bool $with_social Print the Open Graph and Twitter tags.
	 */
	function change_seo_head( bool $with_robots = true, bool $with_social = true ): string {
		return \ChangeSeo\HEAD_MARK . "\n" . \ChangeSeo\head_tags( $with_robots, $with_social );
	}
}

if ( ! function_exists( 'change_seo_sitemap_url' ) ) {
	/**
	 * The address of the sitemap index.
	 */
	function change_seo_sitemap_url(): string {
		return home_url( '/wp-sitemap.xml' );
	}
}

if ( ! function_exists( 'change_seo_news_sitemap_url' ) ) {
	/**
	 * The address of the news sitemap.
	 */
	function change_seo_news_sitemap_url(): string {
		return home_url( '/news-sitemap.xml' );
	}
}

if ( ! function_exists( 'change_seo_indexnow_state' ) ) {
	/**
	 * The state of IndexNow: on, the key, the key file and the last answer.
	 *
	 * @return array{on: bool, key: string, url: string, last: array<string, mixed>|null}
	 */
	function change_seo_indexnow_state(): array {
		return \ChangeSeo\indexnow_state();
	}
}
