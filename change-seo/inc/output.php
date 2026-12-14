<?php
/**
 * The tags of a page: title, description, canonical link, robots, the share
 * card and the schema. The plugin prints them through the head hook, or the
 * buffer of head-buffer.php puts them before </head> on a theme that calls no
 * head hook.
 *
 * @package ChangeSeo
 */

declare( strict_types = 1 );

namespace ChangeSeo;

defined( 'ABSPATH' ) || exit;

/**
 * A page of the theme that is not a WordPress page, such as /subscribe/.
 */
function virtual_view(): string {
	return sanitize_key( (string) get_query_var( 'change_view' ) );
}

/**
 * The title of the page as it is now.
 */
function page_title(): string {
	$paper = paper_name( paper() );

	/* The theme writes the title of its own page; the plugin leaves it. */
	if ( '' !== virtual_view() ) {
		return '';
	}

	if ( is_404() ) {
		return desk_t( 'Az oldal nem található', 'Page not found' ) . ' — ' . $paper;
	}

	if ( is_search() ) {
		return pattern( desk_t( 'Keresés: ', 'Search: ' ) . (string) get_search_query() );
	}

	if ( is_front_page() ) {
		return $paper;
	}

	if ( is_singular() ) {
		return title_for_post( (int) get_queried_object_id() );
	}

	if ( is_category() || is_tag() || is_tax() ) {
		$term = get_queried_object();

		if ( $term instanceof \WP_Term ) {
			return pattern( wp_strip_all_tags( (string) $term->name ) );
		}
	}

	if ( is_author() ) {
		$author = get_queried_object();

		if ( $author instanceof \WP_User ) {
			return pattern( (string) $author->display_name );
		}
	}

	if ( is_date() ) {
		return pattern( wp_strip_all_tags( (string) get_the_archive_title() ) );
	}

	return pattern( wp_strip_all_tags( (string) get_the_archive_title() ) );
}

/**
 * The description of the page as it is now.
 */
function page_description(): string {
	if ( is_singular() ) {
		$own = description_for_post( (int) get_queried_object_id() );

		if ( '' !== $own ) {
			return $own;
		}
	}

	if ( is_category() || is_tag() || is_tax() ) {
		$term = get_queried_object();

		if ( $term instanceof \WP_Term ) {
			$own = trim( wp_strip_all_tags( (string) $term->description ) );

			if ( '' !== $own ) {
				return $own;
			}
		}
	}

	$default = trim( (string) setting( 'default_desc' ) );

	if ( '' !== $default ) {
		return $default;
	}

	$tagline = trim( (string) get_bloginfo( 'description' ) );

	if ( '' !== $tagline ) {
		return $tagline;
	}

	/* The front page keeps one description, even when the site has no tagline. */
	if ( is_front_page() || is_home() ) {
		return paper_name( paper() );
	}

	return '';
}

/**
 * The address the page points at.
 */
function canonical_url(): string {
	global $wp;

	if ( '' !== virtual_view() ) {
		$request = trim( (string) $wp->request, '/' );

		return '' !== $request ? home_url( '/' . $request . '/' ) : home_url( '/' );
	}

	if ( is_singular() ) {
		$id  = (int) get_queried_object_id();
		$own = trim( (string) get_post_meta( $id, META_CANONICAL, true ) );

		if ( '' !== $own ) {
			return $own;
		}

		$url = wp_get_canonical_url( $id );

		if ( is_string( $url ) && '' !== $url ) {
			return $url;
		}

		$link = get_permalink( $id );

		return is_string( $link ) ? $link : home_url( '/' );
	}

	if ( is_front_page() ) {
		return home_url( '/' );
	}

	if ( is_category() || is_tag() || is_tax() ) {
		$term = get_queried_object();
		$link = $term instanceof \WP_Term ? get_term_link( $term ) : '';

		if ( is_string( $link ) && '' !== $link ) {
			return (int) get_query_var( 'paged' ) > 1 ? (string) get_pagenum_link( (int) get_query_var( 'paged' ) ) : $link;
		}
	}

	if ( is_author() ) {
		$author = get_queried_object();

		if ( $author instanceof \WP_User ) {
			return get_author_posts_url( (int) $author->ID );
		}
	}

	if ( is_search() ) {
		return (string) get_search_link( (string) get_search_query() );
	}

	if ( is_home() ) {
		$page = (int) get_option( 'page_for_posts', 0 );

		if ( $page > 0 ) {
			$link = get_permalink( $page );

			return is_string( $link ) ? $link : home_url( '/' );
		}
	}

	$request = trim( (string) $wp->request, '/' );

	return '' !== $request ? home_url( '/' . $request . '/' ) : home_url( '/' );
}

/**
 * The picture of the page for the share card.
 */
function page_image(): string {
	if ( is_singular() ) {
		$own = image_for( (int) get_queried_object_id() );

		if ( '' !== $own ) {
			return $own;
		}
	}

	return trim( (string) setting( 'default_image' ) );
}

/**
 * Does this page stay out of the index?
 */
function is_noindex(): bool {
	if ( is_search() || is_404() ) {
		return true;
	}

	if ( is_singular() && '1' === (string) get_post_meta( (int) get_queried_object_id(), META_NOINDEX, true ) ) {
		return true;
	}

	if ( reader_page() && 1 === (int) setting( 'noindex_reader' ) ) {
		return true;
	}

	return paid_return();
}

/**
 * The robots line of the page.
 */
function robots_line(): string {
	if ( is_noindex() ) {
		return 'noindex, follow, max-image-preview:large';
	}

	return 'index, follow, max-image-preview:large';
}

/**
 * The share card of the page.
 *
 * @param bool $with_social Print the Open Graph and Twitter tags.
 */
function social_tags( bool $with_social ): string {
	if ( ! $with_social || ! (bool) apply_filters( 'change_seo_social_tags', true ) ) {
		return '';
	}

	$title = page_title();
	$desc  = page_description();
	$url   = canonical_url();
	$image = page_image();
	$type  = is_singular( 'post' ) ? 'article' : 'website';
	$out   = '';

	$out .= '<meta property="og:site_name" content="' . esc_attr( paper_name( paper() ) ) . '">' . "\n";
	$out .= '<meta property="og:type" content="' . esc_attr( $type ) . '">' . "\n";
	$out .= '<meta property="og:title" content="' . esc_attr( $title ) . '">' . "\n";

	if ( '' !== $desc ) {
		$out .= '<meta property="og:description" content="' . esc_attr( $desc ) . '">' . "\n";
	}

	$out .= '<meta property="og:url" content="' . esc_url( $url ) . '">' . "\n";
	$out .= '<meta property="og:locale" content="' . esc_attr( str_replace( '-', '_', (string) get_locale() ) ) . '">' . "\n";

	if ( '' !== $image ) {
		$out .= '<meta property="og:image" content="' . esc_url( $image ) . '">' . "\n";
		$out .= '<meta name="twitter:image" content="' . esc_url( $image ) . '">' . "\n";
	}

	$out .= '<meta name="twitter:card" content="' . ( '' !== $image ? 'summary_large_image' : 'summary' ) . '">' . "\n";
	$out .= '<meta name="twitter:title" content="' . esc_attr( $title ) . '">' . "\n";

	if ( '' !== $desc ) {
		$out .= '<meta name="twitter:description" content="' . esc_attr( $desc ) . '">' . "\n";
	}

	if ( is_singular( 'post' ) ) {
		$post = get_queried_object();

		if ( $post instanceof \WP_Post ) {
			$out .= '<meta property="article:published_time" content="' . esc_attr( (string) get_post_time( 'c', true, $post ) ) . '">' . "\n";
			$out .= '<meta property="article:modified_time" content="' . esc_attr( (string) get_post_modified_time( 'c', true, $post ) ) . '">' . "\n";

			/* The writer: the name for a reader, the address for a network. */
			$author_id   = (int) $post->post_author;
			$author_name = trim( (string) get_the_author_meta( 'display_name', $author_id ) );

			if ( '' !== $author_name ) {
				$out .= '<meta name="author" content="' . esc_attr( $author_name ) . '">' . "\n";
				$out .= '<meta property="article:author" content="' . esc_url( (string) get_author_posts_url( $author_id ) ) . '">' . "\n";
			}

			$terms = get_the_category( $post->ID );

			if ( is_array( $terms ) && array() !== $terms ) {
				$out .= '<meta property="article:section" content="' . esc_attr( (string) $terms[0]->name ) . '">' . "\n";
			}
		}
	}

	return $out;
}

/**
 * The schema of a story or a page.
 *
 * @return array<string, mixed>
 */
function schema_data(): array {
	if ( ! is_singular() ) {
		if ( ! is_front_page() && ! is_home() ) {
			return array();
		}

		$data = array(
			'@context' => 'https://schema.org',
			'@type'    => 'WebSite',
			'name'     => paper_name( paper() ),
			'url'      => home_url( '/' ),
		);

		$desc = page_description();

		if ( '' !== $desc ) {
			$data['description'] = $desc;
		}

		$publisher = trim( (string) setting( 'publisher_name' ) );
		$publisher = '' !== $publisher ? $publisher : paper_name( paper() );
		$logo      = trim( (string) setting( 'publisher_logo' ) );

		$data['publisher'] = array(
			'@type' => 'Organization',
			'name'  => $publisher,
		);

		if ( '' !== $logo ) {
			$data['publisher']['logo'] = array(
				'@type' => 'ImageObject',
				'url'   => $logo,
			);
		}

		return $data;
	}

	$post = get_queried_object();

	if ( ! $post instanceof \WP_Post ) {
		return array();
	}

	$type  = (string) get_post_meta( $post->ID, META_SCHEMA, true );
	$type  = in_array( $type, SCHEMAS, true ) ? $type : ( 'page' === $post->post_type ? 'WebPage' : 'NewsArticle' );
	$url   = canonical_url();
	$title = search_title( $post->ID );
	$desc  = page_description();
	$image = page_image();
	$author = trim( (string) get_the_author_meta( 'display_name', (int) $post->post_author ) );
	$author = '' !== $author ? $author : paper_name( paper() );

	$data  = array(
		'@context'        => 'https://schema.org',
		'@type'           => $type,
		'name'            => $title,
		'headline'        => $title,
		'url'             => $url,
		'mainEntityOfPage' => array(
			'@type' => 'WebPage',
			'@id'   => $url,
		),
		'datePublished'   => (string) get_post_time( 'c', true, $post ),
		'dateModified'    => (string) get_post_modified_time( 'c', true, $post ),
		'author'          => array(
			'@type' => 'Person',
			'name'  => $author,
		),
	);

	if ( '' !== $desc ) {
		$data['description'] = $desc;
	}

	if ( '' !== $image ) {
		$data['image'] = array(
			'@type' => 'ImageObject',
			'url'   => $image,
		);
	}

	$publisher = trim( (string) setting( 'publisher_name' ) );
	$publisher = '' !== $publisher ? $publisher : paper_name( paper() );
	$logo      = trim( (string) setting( 'publisher_logo' ) );

	$data['publisher'] = array(
		'@type' => 'Organization',
		'name'  => $publisher,
	);

	if ( '' !== $logo ) {
		$data['publisher']['logo'] = array(
			'@type' => 'ImageObject',
			'url'   => $logo,
		);
	}

	/*
	 * A paid story: the free mark, and the part that sits behind the wall. The
	 * selector is the one the readers plugin prints.
	 */
	if ( is_paid_story( (int) $post->ID ) ) {
		$data['isAccessibleForFree'] = false;
		$data['hasPart']             = array(
			'@type'               => 'WebPageElement',
			'isAccessibleForFree' => false,
			'cssSelector'         => PAID_SELECTOR,
		);
	}

	if ( 'post' === $post->post_type ) {
		$terms = get_the_category( $post->ID );

		if ( is_array( $terms ) && array() !== $terms ) {
			$data['articleSection'] = (string) $terms[0]->name;
		}
	}

	return $data;
}

/**
 * The schema as a script tag.
 */
function schema_tag(): string {
	$data = schema_data();

	if ( array() === $data ) {
		return '';
	}

	$json = wp_json_encode( $data );

	return is_string( $json ) ? '<script type="application/ld+json">' . $json . '</script>' . "\n" : '';
}

/**
 * Every tag of the head.
 *
 * @param bool $with_robots Print the robots line.
 * @param bool $with_social Print the share card.
 */
function head_tags( bool $with_robots = true, bool $with_social = true ): string {
	$out  = '';
	$desc = page_description();

	if ( '' !== $desc ) {
		$out .= '<meta name="description" content="' . esc_attr( $desc ) . '">' . "\n";
	}

	$out .= '<link rel="canonical" href="' . esc_url( canonical_url() ) . '">' . "\n";

	if ( $with_robots ) {
		$out .= '<meta name="robots" content="' . esc_attr( robots_line() ) . '">' . "\n";
	}

	$out .= social_tags( $with_social );
	$out .= schema_tag();
	$out .= video_tag();

	return $out;
}

/**
 * The tags on a theme that calls the head hook.
 */
function print_head(): void {
	if ( owner() ) {
		return;
	}

	echo '<!-- change seo -->' . "\n" . head_tags( false ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the tags are escaped above.
}
add_action( 'wp_head', __NAMESPACE__ . '\\print_head', 20 );

/**
 * The title tag on a theme that calls the head hook.
 *
 * @param string $title The title of WordPress.
 */
function filter_title( string $title ): string {
	if ( owner() || is_admin() || is_feed() || is_robots() ) {
		return $title;
	}

	$own = page_title();

	return '' !== $own ? $own : $title;
}
add_filter( 'pre_get_document_title', __NAMESPACE__ . '\\filter_title', 20 );

/**
 * The robots line on a theme that calls the head hook.
 *
 * @param array<string, mixed> $robots The directives of WordPress.
 * @return array<string, mixed>
 */
function filter_robots( array $robots ): array {
	if ( owner() ) {
		return $robots;
	}

	if ( is_noindex() ) {
		$robots['noindex'] = true;
		$robots['follow']  = true;
	} else {
		$robots['max-image-preview'] = 'large';
	}

	return $robots;
}
add_filter( 'wp_robots', __NAMESPACE__ . '\\filter_robots' );

/**
 * The canonical link of WordPress steps back: this plugin writes its own.
 */
function take_canonical(): void {
	if ( ! owner() ) {
		remove_action( 'wp_head', 'rel_canonical' );
	}
}
add_action( 'wp_head', __NAMESPACE__ . '\\take_canonical', 1 );
