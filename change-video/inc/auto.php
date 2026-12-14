<?php
/**
 * A film link alone in a paragraph becomes the card. Off by default, so no
 * story changes on its own and the wordpress embed keeps working as before.
 *
 *   add_filter( 'change_video_auto', '__return_true' );
 *
 * @package ChangeVideo
 */

declare( strict_types = 1 );

namespace ChangeVideo;

defined( 'ABSPATH' ) || exit;

add_filter( 'the_content', __NAMESPACE__ . '\\auto', 9 );

/**
 * Turn a paragraph that holds one film link into the card.
 *
 * @param string $html The content.
 */
function auto( string $html ): string {
	if ( '' === $html || is_admin() || is_feed() ) {
		return $html;
	}

	/**
	 * Is a film link alone in a paragraph printed as the card?
	 *
	 * @param bool $on The switch.
	 */
	if ( ! apply_filters( 'change_video_auto', false ) ) {
		return $html;
	}

	$out = preg_replace_callback(
		'#^[ \t]*(https?://\S+)[ \t]*$#m',
		static function ( array $m ): string {
			$card = card_html( $m[1] );

			return '' === $card ? $m[0] : $card;
		},
		$html
	);

	return is_string( $out ) ? $out : $html;
}
