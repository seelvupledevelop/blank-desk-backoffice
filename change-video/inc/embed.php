<?php
/**
 * The player address and the picture of a film.
 *
 * @package ChangeVideo
 */

declare( strict_types = 1 );

namespace ChangeVideo;

defined( 'ABSPATH' ) || exit;

/**
 * The address of the player of a film.
 *
 * YouTube is asked on youtube-nocookie.com, so the reader gets no YouTube
 * cookie before the film starts. Vimeo is asked with dnt=1 for the same
 * reason. A bad link gives an empty string.
 *
 * @param string $url      The link.
 * @param bool   $autoplay Start the film at once.
 */
function embed_url( string $url, bool $autoplay = false ): string {
	$found = video_id( $url );

	if ( '' === $found[1] ) {
		return '';
	}

	if ( 'youtube' === $found[0] ) {
		$args = array(
			'rel'         => '0',
			'playsinline' => '1',
		);

		if ( $autoplay ) {
			$args['autoplay'] = '1';
		}

		$out = add_query_arg( $args, 'https://www.youtube-nocookie.com/embed/' . rawurlencode( $found[1] ) );
	} else {
		$args = array( 'dnt' => '1' );

		if ( $autoplay ) {
			$args['autoplay'] = '1';
		}

		$out = add_query_arg( $args, 'https://player.vimeo.com/video/' . rawurlencode( $found[1] ) );
	}

	/**
	 * Change the player address of a film.
	 *
	 * @param string $out      The address.
	 * @param string $url      The link the reader gave.
	 * @param bool   $autoplay Start the film at once.
	 */
	return (string) apply_filters( 'change_video_embed_url', $out, $url, $autoplay );
}

/**
 * Does YouTube keep the large picture of a film? Not every film has one: an
 * old film, or a small one, gives a page that does not exist. The answer is
 * kept for a month, so a page asks once for each film. A site that cannot
 * reach the internet says so with the filter and gets the small picture.
 *
 * @param string $id The id of the film.
 */
function large_picture_exists( string $id ): bool {
	/**
	 * Ask YouTube for the large picture? False keeps the small picture, which
	 * every film has.
	 *
	 * @param bool   $ask The switch.
	 * @param string $id  The id of the film.
	 */
	if ( ! apply_filters( 'change_video_large_check', true, $id ) ) {
		return false;
	}

	$key = 'change_video_large_' . md5( $id );
	$seen = get_transient( $key );

	if ( 'yes' === $seen ) {
		return true;
	}

	if ( 'no' === $seen ) {
		return false;
	}

	$answer = wp_remote_head(
		'https://i.ytimg.com/vi/' . rawurlencode( $id ) . '/maxresdefault.jpg',
		array(
			'timeout'     => 2,
			'redirection' => 0,
		)
	);

	$code = is_wp_error( $answer ) ? 0 : (int) wp_remote_retrieve_response_code( $answer );
	$yes  = 200 === $code;

	set_transient( $key, $yes ? 'yes' : 'no', $yes ? MONTH_IN_SECONDS : WEEK_IN_SECONDS );

	return $yes;
}

/**
 * The picture of a film. YouTube keeps one for every film; Vimeo keeps it
 * behind its own API, so a Vimeo film gets no picture and the card prints a
 * text link instead. A site can give its own picture with the thumb argument.
 *
 * The large picture is used when the film has one; a film without it gives
 * the medium picture, which is never missing.
 *
 * @param string $url  The link.
 * @param string $size large, medium, small or short.
 */
function thumb_url( string $url, string $size = 'large' ): string {
	$found = video_id( $url );

	if ( 'youtube' !== $found[0] ) {
		return '';
	}

	if ( 'large' === $size && ! large_picture_exists( $found[1] ) ) {
		$size = 'medium';
	}

	$names = array(
		'large'  => 'maxresdefault',
		'medium' => 'hqdefault',
		'small'  => 'mqdefault',
		'short'  => 'default',
	);

	$name = $names[ $size ] ?? $names['large'];

	return 'https://i.ytimg.com/vi/' . rawurlencode( $found[1] ) . '/' . $name . '.jpg';
}
