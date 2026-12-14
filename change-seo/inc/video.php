<?php
/**
 * The film of a story, as a schema entry.
 *
 * The video plugin puts a film in a story with its shortcode, or a writer
 * drops a bare film link in the text. This file looks for that film, and
 * writes a VideoObject, so a search engine can show the film with the story.
 *
 * The video plugin is not needed: the film link is read from the text of the
 * story. When the video plugin is on, its own parser and its player address
 * are used.
 *
 * @package ChangeSeo
 */

declare( strict_types = 1 );

namespace ChangeSeo;

defined( 'ABSPATH' ) || exit;

/**
 * The platform and the id of a film link: youtube, vimeo, or empty strings.
 *
 * @param string $url The link.
 *
 * @return array{0: string, 1: string}
 */
function film_parts( string $url ): array {
	$url = trim( $url );

	if ( '' === $url ) {
		return array( '', '' );
	}

	/* The video plugin reads every form of a link; use it when it is on. */
	if ( function_exists( '\\ChangeVideo\\video_id' ) ) {
		return \ChangeVideo\video_id( $url );
	}

	if ( preg_match( '~(?:youtube(?:-nocookie)?\.com/(?:embed/|shorts/|live/)|youtu\.be/)([A-Za-z0-9_-]{6,20})~i', $url, $m ) ) {
		return array( 'youtube', $m[1] );
	}

	if ( preg_match( '~youtube(?:-nocookie)?\.com/watch\?(?:[^\s"\'<>]*&)?v=([A-Za-z0-9_-]{6,20})~i', $url, $m ) ) {
		return array( 'youtube', $m[1] );
	}

	if ( preg_match( '~vimeo\.com/(?:video/|channels/[^/]+/)?(\d{5,12})~i', $url, $m ) ) {
		return array( 'vimeo', $m[1] );
	}

	return array( '', '' );
}

/**
 * The film of a story: the link and the title the writer gave it.
 *
 * The film is the shortcode of the video plugin, then a bare film link in the
 * text. The first film of the story is the one a search engine shows.
 *
 * @param int $post_id Story.
 *
 * @return array{url: string, title: string}
 */
function film_find( int $post_id ): array {
	static $seen = array();

	if ( isset( $seen[ $post_id ] ) ) {
		return $seen[ $post_id ];
	}

	$none = array(
		'url'   => '',
		'title' => '',
	);

	$post = get_post( $post_id );

	if ( ! $post instanceof \WP_Post ) {
		$seen[ $post_id ] = $none;

		return $none;
	}

	$content = (string) $post->post_content;
	$url     = '';
	$title   = '';

	if ( preg_match( '#\[change_video\b([^\]]*)\]#i', $content, $atts ) ) {
		if ( preg_match( '#\burl\s*=\s*(["\'])(.*?)\1#i', $atts[1], $found ) ) {
			$url = trim( $found[2] );
		} elseif ( preg_match( '#\[change_video\b[^\]]*\]\s*([^\s\[\]]+)\s*\[/change_video\]#is', $content, $found ) ) {
			$url = trim( $found[1] );
		}

		if ( preg_match( '#\btitle\s*=\s*(["\'])(.*?)\1#i', $atts[1], $found ) ) {
			$title = trim( $found[2] );
		}
	}

	if ( '' === $url && preg_match( '#https?://[^\s"\'<>]*(?:youtu\.be/|youtube(?:-nocookie)?\.com/|vimeo\.com/)[^\s"\'<>]*#i', $content, $found ) ) {
		$url = trim( $found[0] );
	}

	/**
	 * The film of a story.
	 *
	 * @param string $url     The link.
	 * @param int    $post_id Story.
	 */
	$url = trim( (string) apply_filters( 'change_seo_video_link', $url, $post_id ) );

	$parts = film_parts( $url );
	$found = array(
		'url'   => '' !== $parts[1] ? $url : '',
		'title' => '' !== $parts[1] ? $title : '',
	);

	$seen[ $post_id ] = $found;

	return $found;
}

/**
 * The address of the player of a film.
 *
 * @param string $url The link.
 */
function film_embed( string $url ): string {
	if ( function_exists( 'change_video_embed_url' ) ) {
		return trim( (string) change_video_embed_url( $url ) );
	}

	$parts = film_parts( $url );

	if ( 'youtube' === $parts[0] ) {
		return 'https://www.youtube-nocookie.com/embed/' . rawurlencode( $parts[1] ) . '?rel=0&playsinline=1';
	}

	if ( 'vimeo' === $parts[0] ) {
		return 'https://player.vimeo.com/video/' . rawurlencode( $parts[1] ) . '?dnt=1';
	}

	return '';
}

/**
 * The page of a film at its platform.
 *
 * @param string $url The link.
 */
function film_page( string $url ): string {
	if ( function_exists( '\\ChangeVideo\\page_url' ) ) {
		return trim( (string) \ChangeVideo\page_url( $url ) );
	}

	$parts = film_parts( $url );

	if ( 'youtube' === $parts[0] ) {
		return 'https://www.youtube.com/watch?v=' . rawurlencode( $parts[1] );
	}

	if ( 'vimeo' === $parts[0] ) {
		return 'https://vimeo.com/' . rawurlencode( $parts[1] );
	}

	return $url;
}

/**
 * The picture of a film. YouTube keeps one for every film; a Vimeo film has
 * none, and the story picture stands in for it.
 *
 * @param string $url The link.
 */
function film_thumb( string $url ): string {
	if ( function_exists( 'change_video_thumb' ) ) {
		$own = trim( (string) change_video_thumb( $url, 'medium' ) );

		if ( '' !== $own ) {
			return $own;
		}
	} else {
		$parts = film_parts( $url );

		if ( 'youtube' === $parts[0] ) {
			return 'https://i.ytimg.com/vi/' . rawurlencode( $parts[1] ) . '/hqdefault.jpg';
		}
	}

	return '';
}

/**
 * The film entry of the page, or an empty array when the page has no film.
 *
 * The entry holds what a search engine needs to show the film: the name, the
 * description, the picture, the moment it went up, the player and the page.
 *
 * @return array<string, mixed>
 */
function video_data(): array {
	if ( ! is_singular() || is_noindex() ) {
		return array();
	}

	$post = get_queried_object();

	if ( ! $post instanceof \WP_Post ) {
		return array();
	}

	$film = film_find( (int) $post->ID );

	if ( '' === $film['url'] ) {
		return array();
	}

	$name = trim( $film['title'] );

	if ( '' === $name ) {
		$name = search_title( (int) $post->ID );
	}

	$desc  = page_description();
	$image = film_thumb( $film['url'] );

	if ( '' === $image ) {
		$image = page_image();
	}

	$publisher = trim( (string) setting( 'publisher_name' ) );
	$publisher = '' !== $publisher ? $publisher : paper_name( paper() );

	$data = array(
		'@context'         => 'https://schema.org',
		'@type'            => 'VideoObject',
		'name'             => $name,
		'uploadDate'       => (string) get_post_time( 'c', true, $post ),
		'url'              => film_page( $film['url'] ),
		'embedUrl'         => film_embed( $film['url'] ),
		'mainEntityOfPage' => array(
			'@type' => 'WebPage',
			'@id'   => canonical_url(),
		),
		'publisher'        => array(
			'@type' => 'Organization',
			'name'  => $publisher,
		),
	);

	if ( '' !== $desc ) {
		$data['description'] = $desc;
	}

	if ( '' !== $image ) {
		$data['thumbnailUrl'] = array( $image );
	}

	/**
	 * The film entry of a page.
	 *
	 * @param array<string, mixed> $data The entry.
	 * @param int                  $post_id Story.
	 */
	$data = (array) apply_filters( 'change_seo_video_data', $data, (int) $post->ID );

	return array() === $data ? array() : $data;
}

/**
 * The film entry as a script tag.
 */
function video_tag(): string {
	if ( ! (bool) apply_filters( 'change_seo_video_schema', true ) ) {
		return '';
	}

	$data = video_data();

	if ( array() === $data ) {
		return '';
	}

	$json = wp_json_encode( $data );

	return is_string( $json ) ? '<script type="application/ld+json">' . $json . '</script>' . "\n" : '';
}
