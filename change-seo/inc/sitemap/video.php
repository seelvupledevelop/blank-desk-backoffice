<?php
/**
 * The video sitemap: the stories that hold a film.
 *
 * The film is the one inc/video.php finds: the shortcode of the video plugin,
 * or a bare film link in the text. A story with no film stays out, and a film
 * with no picture or no player stays out too, because Google needs both.
 *
 * @package ChangeSeo
 */

declare( strict_types = 1 );

namespace ChangeSeo;

defined( 'ABSPATH' ) || exit;

/** The most stories one look of the video sitemap reads. */
const SITEMAP_VIDEO_MAX = 2000;

/** The longest film Google News takes, in seconds. */
const VIDEO_SECONDS_MAX = 28800;

/**
 * The stories that may hold a film: the names of their post types.
 *
 * @return array<int, string>
 */
function sitemap_video_types(): array {
	$types = array();

	foreach ( sitemap_post_types() as $type ) {
		if ( type_enabled( $type ) ) {
			$types[] = $type;
		}
	}

	return $types;
}

/**
 * The stories whose text may hold a film. The text of a story is the only
 * place a film link lives, so the look reads the text with a pattern.
 *
 * @return array<int>
 */
function sitemap_video_ids(): array {
	static $ids = null;

	if ( is_array( $ids ) ) {
		return $ids;
	}

	$ids   = array();
	$types = sitemap_video_types();

	if ( array() === $types ) {
		return $ids;
	}

	global $wpdb;

	$marks = implode( ', ', array_fill( 0, count( $types ), '%s' ) );
	$like  = array(
		'%' . $wpdb->esc_like( 'change_video' ) . '%',
		'%' . $wpdb->esc_like( 'youtube' ) . '%',
		'%' . $wpdb->esc_like( 'vimeo' ) . '%',
	);

	$sql = "SELECT p.ID FROM {$wpdb->posts} p
		LEFT JOIN {$wpdb->postmeta} m1 ON ( m1.post_id = p.ID AND m1.meta_key = %s )
		LEFT JOIN {$wpdb->postmeta} m2 ON ( m2.post_id = p.ID AND m2.meta_key = %s )
		WHERE p.post_type IN ( {$marks} )
			AND p.post_status = 'publish'
			AND p.post_password = ''
			AND ( p.post_content LIKE %s OR p.post_content LIKE %s OR p.post_content LIKE %s )
			AND ( m1.meta_value IS NULL OR m1.meta_value <> '1' )
			AND ( m2.meta_value IS NULL OR m2.meta_value <> '1' )
		ORDER BY p.post_modified_gmt DESC, p.ID DESC
		LIMIT %d";

	$args = array_merge( array( META_NOINDEX, META_SITEMAP ), $types, $like, array( SITEMAP_VIDEO_MAX ) );

	// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- the query is prepared below.
	$found = $wpdb->get_col( $wpdb->prepare( $sql, $args ) );
	$ids   = array_map( 'intval', is_array( $found ) ? $found : array() );

	return $ids;
}

/**
 * A length as seconds. The writer may give seconds, a clock (10:34) or an
 * ISO 8601 length (PT10M34S). Zero means the length is not known.
 *
 * @param string $raw The length as written.
 */
function seconds_of( string $raw ): int {
	$raw = trim( $raw );

	if ( '' === $raw ) {
		return 0;
	}

	$seconds = 0;

	if ( preg_match( '#^P(?:T(?:([0-9]+)H)?(?:([0-9]+)M)?(?:([0-9]+)S)?)$#i', $raw, $part ) ) {
		$seconds = (int) ( $part[1] ?? 0 ) * 3600 + (int) ( $part[2] ?? 0 ) * 60 + (int) ( $part[3] ?? 0 );
	} elseif ( preg_match( '#^[0-9]+(?::[0-9]{1,2}){1,2}$#', $raw ) ) {
		$parts   = array_reverse( array_map( 'intval', explode( ':', $raw ) ) );
		$seconds = (int) $parts[0] + (int) ( $parts[1] ?? 0 ) * 60 + (int) ( $parts[2] ?? 0 ) * 3600;
	} else {
		$seconds = (int) $raw;
	}

	if ( $seconds < 1 || $seconds > VIDEO_SECONDS_MAX ) {
		return 0;
	}

	return $seconds;
}

/**
 * The length of the film of a story, in seconds. The desk does not read the
 * film itself: the writer gives the length in the shortcode (duration="10:34"
 * or duration="PT10M34S"), or the desk stores it in the field
 * _change_video_duration. Zero means the length is not known, and the entry
 * then leaves the length out.
 *
 * @param int    $post_id Story.
 * @param string $url     The film link.
 */
function film_seconds( int $post_id, string $url = '' ): int {
	$raw = trim( (string) get_post_meta( $post_id, '_change_video_duration', true ) );

	if ( '' === $raw ) {
		$post = get_post( $post_id );

		if ( $post instanceof \WP_Post && preg_match( '#\[change_video\b([^\]]*)\]#i', (string) $post->post_content, $atts ) && preg_match( '#\bduration\s*=\s*(["\'])(.*?)\1#i', $atts[1], $found ) ) {
			$raw = trim( $found[2] );
		}
	}

	/**
	 * The length of the film of a story, in seconds.
	 *
	 * @param string $raw     The length as found, or an empty string.
	 * @param int    $post_id Story.
	 * @param string $url     The film link.
	 */
	$raw = (string) apply_filters( 'change_seo_video_seconds', $raw, $post_id, $url );

	return seconds_of( $raw );
}

/**
 * One entry of the video sitemap, or an empty array when the story has no
 * film a search engine can use.
 *
 * @param int $post_id Story.
 * @return array<string, mixed>
 */
function video_entry( int $post_id ): array {
	$film = film_find( $post_id );

	if ( '' === $film['url'] ) {
		return array();
	}

	$player = film_embed( $film['url'] );

	if ( '' === $player ) {
		return array();
	}

	$post = get_post( $post_id );

	if ( ! $post instanceof \WP_Post ) {
		return array();
	}

	$picture = film_thumb( $film['url'] );

	if ( '' === $picture ) {
		$picture = image_for( $post_id );
	}

	if ( '' === $picture || ! wp_http_validate_url( $picture ) ) {
		return array();
	}

	$name = trim( $film['title'] );

	if ( '' === $name ) {
		$name = search_title( $post_id );
	}

	$desc = description_for_post( $post_id );

	if ( '' === $desc ) {
		$desc = $name;
	}

	$entry = entry_for_post( $post );

	$entry['video'] = array(
		'thumbnail'  => $picture,
		'title'      => $name,
		'desc'       => wp_trim_words( $desc, 60, '…' ),
		'player'     => $player,
		'page'       => (string) get_permalink( $post_id ),
		'seconds'    => film_seconds( $post_id, $film['url'] ),
		'published'  => sitemap_date( (string) $post->post_date_gmt ),
	);

	return $entry;
}

/**
 * Every entry of the video sitemap.
 *
 * @return array<int, array<string, mixed>>
 */
function video_all_entries(): array {
	$out = array();

	foreach ( sitemap_video_ids() as $id ) {
		$entry = video_entry( (int) $id );

		if ( array() !== $entry ) {
			$out[] = $entry;
		}
	}

	return $out;
}

/**
 * One page of the video sitemap.
 *
 * @param int $page The page.
 * @return array{total: int, entries: array<int, array<string, mixed>>}
 */
function video_entries( int $page ): array {
	$all  = video_all_entries();
	$size = sitemap_page_size();
	$page = max( 1, $page );

	return array(
		'total'   => count( $all ),
		'entries' => array_slice( $all, ( $page - 1 ) * $size, $size ),
	);
}
