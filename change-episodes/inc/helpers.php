<?php
/**
 * The helpers of the episodes plugin: the words, the type, the fields and the
 * episodes of the desk.
 *
 * @package ChangeEpisodes
 */

declare( strict_types = 1 );

namespace ChangeEpisodes;

defined( 'ABSPATH' ) || exit;

const TYPE = 'podcast';

const META_SERIES = '_pod_series';
const META_TIME   = '_pod_duration';
const META_AUDIO  = '_pod_audio';
const META_LINK   = '_pod_link';
const META_COVER  = '_pod_cover_behind';

/**
 * Is this paper printed with English words?
 */
function is_english(): bool {
	$language = sanitize_key( (string) get_option( 'change_readers_language', '' ) );

	if ( '' !== $language ) {
		return 'hu' !== $language;
	}

	return 0 !== strpos( (string) get_locale(), 'hu' );
}

/**
 * A word of the desk.
 *
 * @param string $hu Hungarian word.
 * @param string $en English word.
 */
function desk_t( string $hu, string $en ): string {
	return is_english() ? $en : $hu;
}

/**
 * Does another part of the site own the episode type already? A paper theme
 * that carries its own episodes says so with the same type name; the plugin
 * then steps back and adds only the list and the feed.
 */
function theme_owns(): bool {
	return (bool) get_option( 'change_episodes_theme_owns', false );
}

/**
 * The id of a YouTube or Vimeo film in a link.
 *
 * @param string $url The link.
 *
 * @return array{0: string, 1: string} Platform and id, or empty strings.
 */
function video_id( string $url ): array {
	if ( preg_match( '#(?:youtube\.com/(?:watch\?v=|embed/|shorts/)|youtu\.be/)([A-Za-z0-9_-]{6,20})#', $url, $m ) ) {
		return array( 'youtube', $m[1] );
	}

	if ( preg_match( '#vimeo\.com/(?:video/)?(\d{5,12})#', $url, $m ) ) {
		return array( 'vimeo', $m[1] );
	}

	return array( '', '' );
}

/**
 * The newest episodes.
 *
 * @param int    $limit  How many.
 * @param string $series One series, or an empty string for all.
 *
 * @return array<int, array<string, mixed>>
 */
function episodes( int $limit = 4, string $series = '' ): array {
	$args = array(
		'post_type'      => TYPE,
		'post_status'    => 'publish',
		'posts_per_page' => max( 1, $limit ),
		'no_found_rows'  => true,
	);

	if ( '' !== $series ) {
		$args['meta_query'] = array(
			array(
				'key'   => META_SERIES,
				'value' => $series,
			),
		);
	}

	$query = new \WP_Query( $args );
	$out   = array();

	foreach ( $query->posts as $post ) {
		if ( ! $post instanceof \WP_Post ) {
			continue;
		}

		$audio = (string) get_post_meta( $post->ID, META_AUDIO, true );
		$link  = (string) get_post_meta( $post->ID, META_LINK, true );
		$video = video_id( $link );
		$time  = (string) get_post_meta( $post->ID, META_TIME, true );
		$show  = (string) get_post_meta( $post->ID, META_SERIES, true );
		$cover = (string) get_the_post_thumbnail_url( $post->ID, 'medium_large' );

		$meta = array_filter( array( $time, $show ) );

		if ( '' === (string) $cover ) {
			$cover = (string) get_the_post_thumbnail_url( $post->ID, 'medium' );
		}

		$out[] = array(
			'id'       => (int) $post->ID,
			'title'    => (string) get_the_title( $post->ID ),
			'lead'     => trim( (string) get_the_excerpt( $post ) ),
			'url'      => (string) get_permalink( $post ),
			'meta'     => implode( ' · ', $meta ),
			'time'     => $time,
			'audio'    => $audio,
			'link'     => $link,
			'platform' => $video[0],
			'video'    => $video[1],
			'cover'    => $cover,
		);
	}

	return $out;
}
