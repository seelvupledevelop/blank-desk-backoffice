<?php
/**
 * The shortcode a writer drops in a story.
 *
 *   [change_video url="https://youtu.be/ID" title="The film"]
 *   [change_video]https://vimeo.com/81527238[/change_video]
 *   [change_video url="https://youtu.be/ID" inline="1"]   in the page
 *   [change_video url="https://youtu.be/ID" inline="1" poster="1"]
 *
 * @package ChangeVideo
 */

declare( strict_types = 1 );

namespace ChangeVideo;

defined( 'ABSPATH' ) || exit;

add_shortcode( 'change_video', __NAMESPACE__ . '\\shortcode' );

/**
 * One film, as a card that opens a popup.
 *
 * @param array<string, mixed>|string $atts    The attributes.
 * @param string|null                 $content The address between the tags.
 */
function shortcode( $atts = array(), $content = null ): string {
	$atts = shortcode_atts(
		array(
			'url'      => '',
			'title'    => '',
			'thumb'    => '',
			'alt'      => '',
			'text'     => '',
			'class'    => '',
			'size'     => 'large',
			'inline'   => '0',
			'poster'   => '0',
			'autoplay' => '',
		),
		is_array( $atts ) ? $atts : array(),
		'change_video'
	);

	$url = trim( (string) $atts['url'] );

	if ( '' === $url && is_string( $content ) ) {
		$url = trim( wp_strip_all_tags( $content ) );
	}

	if ( '' === $url ) {
		return '';
	}

	$inline = (bool) filter_var( $atts['inline'], FILTER_VALIDATE_BOOLEAN );

	/* A popup starts the film at once; a player inside the page waits, unless
	 * the writer says otherwise. */
	$autoplay = '' === (string) $atts['autoplay'] ? ! $inline : (bool) filter_var( $atts['autoplay'], FILTER_VALIDATE_BOOLEAN );

	$args = array(
		'title'    => (string) $atts['title'],
		'thumb'    => (string) $atts['thumb'],
		'alt'      => (string) $atts['alt'],
		'text'     => (string) $atts['text'],
		'class'    => (string) $atts['class'],
		'size'     => (string) $atts['size'],
		'poster'   => (bool) filter_var( $atts['poster'], FILTER_VALIDATE_BOOLEAN ),
		'autoplay' => $autoplay,
	);

	return $inline ? player_html( $url, $args ) : card_html( $url, $args );
}
