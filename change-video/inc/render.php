<?php
/**
 * The card a reader sees, and the files it needs.
 *
 * @package ChangeVideo
 */

declare( strict_types = 1 );

namespace ChangeVideo;

defined( 'ABSPATH' ) || exit;

add_action( 'wp_enqueue_scripts', __NAMESPACE__ . '\\assets' );

/**
 * The style and the script of the card. The file is small, so every page
 * carries it: a theme may print a card in a place this plugin cannot see.
 */
function assets(): void {
	if ( is_admin() || is_feed() ) {
		return;
	}

	wp_enqueue_style( 'change-video', CHANGE_VIDEO_URL . 'assets/video.css', array(), CHANGE_VIDEO_VERSION );

	wp_enqueue_script(
		'change-video',
		CHANGE_VIDEO_URL . 'assets/video.js',
		array(),
		CHANGE_VIDEO_VERSION,
		array(
			'in_footer' => true,
			'strategy'  => 'defer',
		)
	);

	wp_localize_script(
		'change-video',
		'changeVideoWords',
		array(
			'close' => desk_t( 'Bezárás', 'Close' ),
			'play'  => desk_t( 'A film lejátszása', 'Play the video' ),
		)
	);
}

/**
 * A film as a card that opens a popup. The link is a real link, so a reader
 * with no JavaScript still reaches the film.
 *
 * @param string               $url  The link of the film.
 * @param array<string, mixed> $args title, thumb, alt, text, class, size, autoplay.
 */
function card_html( string $url, array $args = array() ): string {
	$args = wp_parse_args(
		$args,
		array(
			'title'    => '',
			'thumb'    => '',
			'alt'      => '',
			'text'     => '',
			'class'    => '',
			'size'     => 'large',
			'autoplay' => true,
		)
	);

	$found = video_id( $url );

	if ( '' === $found[1] ) {
		return '';
	}

	$embed   = embed_url( $url, (bool) $args['autoplay'] );
	$title   = trim( wp_strip_all_tags( (string) $args['title'] ) );
	$text    = trim( wp_strip_all_tags( (string) $args['text'] ) );
	$thumb    = '' === (string) $args['thumb'] ? thumb_url( $url, (string) $args['size'] ) : esc_url_raw( (string) $args['thumb'] );
	$fallback = '' === (string) $args['thumb'] && 'youtube' === $found[0] ? thumb_url( $url, 'medium' ) : '';
	$caption  = '' !== $thumb ? ( '' !== $title ? $title : $text ) : ( '' !== $text ? $text : $title );

	if ( $fallback === $thumb ) {
		$fallback = '';
	}
	$alt     = trim( wp_strip_all_tags( (string) $args['alt'] ) );

	/* The words under the picture are already the name of the link, so the
	 * picture stays silent; a site can give its own alt. */

	$classes = array( 'change-video' );

	if ( '' === $thumb ) {
		$classes[] = 'change-video--text';
	}

	$extra = preg_split( '/\s+/', trim( (string) $args['class'] ) );

	foreach ( (array) $extra as $one ) {
		if ( '' !== $one ) {
			$classes[] = sanitize_html_class( $one );
		}
	}

	$html = '<figure class="' . esc_attr( implode( ' ', $classes ) ) . '">';

	$html .= '<a class="change-video__open" href="' . esc_url( page_url( $url ) ) . '"'
		. ' data-change-video-src="' . esc_url( $embed ) . '"'
		. ' data-change-video-title="' . esc_attr( '' !== $caption ? $caption : desk_t( 'A film lejátszása', 'Play the video' ) ) . '"';

	if ( '' === $caption ) {
		$html .= ' aria-label="' . esc_attr( desk_t( 'A film lejátszása', 'Play the video' ) ) . '"';
	}

	$html .= '>';

	if ( '' !== $thumb ) {
		$html .= '<span class="change-video__frame">'
			. '<img class="change-video__img" src="' . esc_url( $thumb ) . '" alt="' . esc_attr( $alt ) . '"'
			. ' width="1280" height="720" loading="lazy" decoding="async"'
			. ( '' !== $fallback ? ' data-change-video-fallback="' . esc_url( $fallback ) . '"' : '' ) . '>'
			. '<span class="change-video__play" aria-hidden="true"></span>'
			. '</span>';
	} else {
		$html .= '<span class="change-video__play" aria-hidden="true"></span>';
	}

	if ( '' !== $caption ) {
		$html .= '<span class="change-video__text">' . esc_html( $caption ) . '</span>';
	}

	$html .= '</a></figure>';

	return $html;
}

/**
 * A film inside the page. The player sits in the text of the story, like a
 * picture. With poster, the picture comes first and the film starts in the
 * same place when the reader clicks it.
 *
 * @param string               $url  The link of the film.
 * @param array<string, mixed> $args title, thumb, alt, text, poster, class,
 *                                   size, autoplay.
 */
function player_html( string $url, array $args = array() ): string {
	$args = wp_parse_args(
		$args,
		array(
			'title'    => '',
			'thumb'    => '',
			'alt'      => '',
			'text'     => '',
			'poster'   => false,
			'class'    => '',
			'size'     => 'large',
			'autoplay' => false,
		)
	);

	$found = video_id( $url );

	if ( '' === $found[1] ) {
		return '';
	}

	$title = trim( wp_strip_all_tags( (string) $args['title'] ) );
	$text  = trim( wp_strip_all_tags( (string) $args['text'] ) );

	if ( '' === $title ) {
		$title = '' !== $text ? $text : desk_t( 'A film', 'A film' );
	}

	$classes = array( 'change-video-inline' );

	$extra = preg_split( '/\s+/', trim( (string) $args['class'] ) );

	foreach ( (array) $extra as $one ) {
		if ( '' !== $one ) {
			$classes[] = sanitize_html_class( $one );
		}
	}

	$thumb    = '' === (string) $args['thumb'] ? thumb_url( $url, (string) $args['size'] ) : esc_url_raw( (string) $args['thumb'] );
	$fallback = '' === (string) $args['thumb'] && 'youtube' === $found[0] ? thumb_url( $url, 'medium' ) : '';

	if ( $fallback === $thumb ) {
		$fallback = '';
	}

	$html = '<figure class="' . esc_attr( implode( ' ', $classes ) ) . '">'
		. '<div class="change-video-inline__player">';

	if ( (bool) $args['poster'] && '' !== $thumb ) {
		$html .= '<a class="change-video-inline__open" href="' . esc_url( page_url( $url ) ) . '"'
			. ' data-change-video-inline-src="' . esc_url( embed_url( $url, true ) ) . '"'
			. ' data-change-video-inline-title="' . esc_attr( $title ) . '"'
			. ' aria-label="' . esc_attr( $title ) . '">'
			. '<img class="change-video__img" src="' . esc_url( $thumb ) . '" alt="' . esc_attr( trim( wp_strip_all_tags( (string) $args['alt'] ) ) ) . '"'
			. ' width="1280" height="720" loading="lazy" decoding="async"'
			. ( '' !== $fallback ? ' data-change-video-fallback="' . esc_url( $fallback ) . '"' : '' ) . '>'
			. '<span class="change-video__play" aria-hidden="true"></span>'
			. '</a>';
	} else {
		$html .= '<iframe class="change-video-inline__frame" src="' . esc_url( embed_url( $url, (bool) $args['autoplay'] ) ) . '"'
			. ' title="' . esc_attr( $title ) . '"'
			. ' loading="lazy"'
			. ' allow="autoplay; fullscreen; picture-in-picture; encrypted-media"'
			. ' allowfullscreen'
			. ' referrerpolicy="strict-origin-when-cross-origin"></iframe>';
	}

	$html .= '</div>';

	if ( '' !== $text && '' !== (string) $args['text'] ) {
		$html .= '<figcaption class="change-video-inline__text">' . esc_html( $text ) . '</figcaption>';
	}

	$html .= '</figure>';

	return $html;
}
