<?php
/**
 * The plain calls of the video plugin. A theme calls these names, so the
 * theme needs no knowledge of the namespace of the plugin.
 *
 * @package ChangeVideo
 */

declare( strict_types = 1 );

defined( 'ABSPATH' ) || exit;

if ( ! function_exists( 'change_video_platform' ) ) {
	/**
	 * The platform of a film in a link: youtube, vimeo, or an empty string.
	 *
	 * @param string $url The link.
	 */
	function change_video_platform( string $url ): string {
		return \ChangeVideo\platform( $url );
	}
}

if ( ! function_exists( 'change_video_thumb' ) ) {
	/**
	 * The picture of a film. A YouTube film gives its own; a Vimeo film gives
	 * an empty string, and the card prints a text link instead.
	 *
	 * @param string $url  The link.
	 * @param string $size large, medium, small or short.
	 */
	function change_video_thumb( string $url, string $size = 'large' ): string {
		return \ChangeVideo\thumb_url( $url, $size );
	}
}

if ( ! function_exists( 'change_video_embed_url' ) ) {
	/**
	 * The address of the player of a film, for a theme that builds its own
	 * frame. The address keeps the reader out of the YouTube cookie until the
	 * film starts.
	 *
	 * @param string $url      The link.
	 * @param bool   $autoplay Start the film at once.
	 */
	function change_video_embed_url( string $url, bool $autoplay = false ): string {
		return \ChangeVideo\embed_url( $url, $autoplay );
	}
}

if ( ! function_exists( 'change_video_player' ) ) {
	/**
	 * A film inside the page, for a theme's own template: the player sits in
	 * the text, like a picture. With poster, the picture comes first and the
	 * film starts in the same place when the reader clicks it.
	 *
	 * @param string               $url  The link of the film.
	 * @param array<string, mixed> $args title, thumb, alt, text, poster, class,
	 *                                   size, autoplay.
	 */
	function change_video_player( $url, array $args = array() ): string {
		return \ChangeVideo\player_html( (string) $url, $args );
	}
}

if ( ! function_exists( 'change_video_popup' ) ) {
	/**
	 * A film as a card that opens a popup, for a theme's own template.
	 *
	 * @param string               $url  The link of the film.
	 * @param array<string, mixed> $args title, thumb, alt, text, class, size, autoplay.
	 */
	function change_video_popup( $url, array $args = array() ): string {
		return \ChangeVideo\card_html( (string) $url, $args );
	}
}
