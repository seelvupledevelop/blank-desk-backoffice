<?php
/**
 * The helpers of the video plugin: the words and the reading of a film link.
 *
 * @package ChangeVideo
 */

declare( strict_types = 1 );

namespace ChangeVideo;

defined( 'ABSPATH' ) || exit;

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
 * The platform and the id of a film in a link. The link may be a watch page,
 * a short link, a shorts page, an embed address or a Vimeo page.
 *
 * @param string $url The link.
 *
 * @return array{0: string, 1: string} Platform and id, or empty strings.
 */
function video_id( string $url ): array {
	$url = trim( $url );

	if ( '' === $url ) {
		return array( '', '' );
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
 * The platform of a film in a link: youtube, vimeo, or an empty string.
 *
 * @param string $url The link.
 */
function platform( string $url ): string {
	$found = video_id( $url );

	return $found[0];
}

/**
 * The page of a film, for a reader with no JavaScript.
 *
 * @param string $url The link.
 */
function page_url( string $url ): string {
	$found = video_id( $url );

	if ( 'youtube' === $found[0] ) {
		return 'https://www.youtube.com/watch?v=' . rawurlencode( $found[1] );
	}

	if ( 'vimeo' === $found[0] ) {
		return 'https://vimeo.com/' . rawurlencode( $found[1] );
	}

	return $url;
}
