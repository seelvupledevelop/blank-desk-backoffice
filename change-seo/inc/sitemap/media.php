<?php
/**
 * The pictures of a story, for the image tags of the sitemap.
 *
 * A search engine finds a picture through the page that holds it. The entry of
 * the page names its pictures: the featured picture, the picture the desk
 * keeps, the picture of the share card, and the pictures in the text.
 *
 * @package ChangeSeo
 */

declare( strict_types = 1 );

namespace ChangeSeo;

defined( 'ABSPATH' ) || exit;

/** The most pictures one address may name. */
const SITEMAP_IMAGES_MAX = 20;

/**
 * One picture entry, or an empty array when the address is not a picture.
 *
 * @param string $url     The address of the picture.
 * @param string $title   A short name.
 * @param string $caption The caption.
 * @return array{loc: string, title: string, caption: string}
 */
function image_entry( string $url, string $title = '', string $caption = '' ): array {
	$url = trim( $url );

	if ( '' === $url || 0 === stripos( $url, 'data:' ) ) {
		return array();
	}

	$url = image_url( $url );

	if ( ! wp_http_validate_url( $url ) ) {
		return array();
	}

	return array(
		'loc'     => $url,
		'title'   => trim( wp_strip_all_tags( $title ) ),
		'caption' => trim( wp_strip_all_tags( $caption ) ),
	);
}

/**
 * The pictures of a story.
 *
 * @param int $post_id Story.
 * @return array<int, array{loc: string, title: string, caption: string}>
 */
function images_for( int $post_id ): array {
	$found = array();

	$keep = static function ( array $entry ) use ( &$found ): void {
		if ( array() === $entry ) {
			return;
		}

		foreach ( $found as $one ) {
			if ( $one['loc'] === $entry['loc'] ) {
				return;
			}
		}

		if ( count( $found ) < SITEMAP_IMAGES_MAX ) {
			$found[] = $entry;
		}
	};

	/* 1. The featured picture of WordPress. */
	$thumb = (int) get_post_thumbnail_id( $post_id );

	if ( $thumb > 0 ) {
		$url = wp_get_attachment_image_url( $thumb, 'full' );

		if ( is_string( $url ) && '' !== $url ) {
			$keep(
				image_entry(
					$url,
					(string) get_the_title( $thumb ),
					(string) wp_get_attachment_caption( $thumb )
				)
			);
		}
	}

	/* 2. The picture of the desk. */
	$raw = (string) get_post_meta( $post_id, '_change_image', true );

	if ( '' !== $raw ) {
		$data = json_decode( $raw, true );
		$url  = is_array( $data ) ? trim( (string) ( $data['url'] ?? '' ) ) : '';

		if ( '' !== $url ) {
			$keep( image_entry( $url, image_alt( $post_id ), (string) ( $data['caption'] ?? '' ) ) );
		}
	}

	/* 3. The picture of the share card. */
	$share = (string) get_post_meta( $post_id, META_OG_IMAGE, true );

	if ( '' !== $share ) {
		$keep( image_entry( $share, image_alt( $post_id ) ) );
	}

	/* 4. The pictures in the text. */
	$post = get_post( $post_id );

	$tags = array();

	if ( $post instanceof \WP_Post && 0 < preg_match_all( '#<img\s[^>]*>#i', (string) $post->post_content, $tags ) ) {
		foreach ( (array) ( $tags[0] ?? array() ) as $tag ) {
			$url = '';

			if ( preg_match( '#\bsrc\s*=\s*(["\'])(.*?)\1#i', (string) $tag, $found_src ) ) {
				$url = trim( $found_src[2] );
			} elseif ( preg_match( '#\bsrcset\s*=\s*(["\'])(.*?)\1#i', (string) $tag, $found_src ) ) {
				$first = explode( ',', (string) $found_src[2] );
				$parts = preg_split( '#\s+#', trim( (string) $first[0] ) );
				$url   = is_array( $parts ) ? (string) $parts[0] : '';
			}

			$alt = '';

			if ( preg_match( '#\balt\s*=\s*(["\'])(.*?)\1#i', (string) $tag, $found_alt ) ) {
				$alt = trim( $found_alt[2] );
			}

			$keep( image_entry( $url, $alt ) );
		}
	}

	return $found;
}
