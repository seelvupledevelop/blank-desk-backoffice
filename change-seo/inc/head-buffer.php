<?php
/**
 * The head of a theme that calls no head hook.
 *
 * The designed themes print their own page from top to bottom and never call
 * wp_head(), so no plugin can add a tag. This file holds the page in an output
 * buffer and puts the tags of the plugin before </head>. The theme keeps its
 * look; only the tags are new.
 *
 * The work sits in the callback of the buffer, not in a shutdown function:
 * WordPress closes the buffers itself at shutdown (wp_ob_end_flush_all), and
 * the callback runs at that moment.
 *
 * @package ChangeSeo
 */

declare( strict_types = 1 );

namespace ChangeSeo;

defined( 'ABSPATH' ) || exit;

/** The mark that says the tags are already on the page. */
const HEAD_MARK = '<!-- change seo -->';

/**
 * Start the buffer on a page of the site.
 */
function head_start(): void {
	if ( is_admin() || wp_doing_ajax() || is_feed() || is_robots() || is_trackback() ) {
		return;
	}

	if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
		return;
	}

	if ( owner() ) {
		return;
	}

	ob_start( __NAMESPACE__ . '\\filter_page' );
}
add_action( 'template_redirect', __NAMESPACE__ . '\\head_start', 0 );

/**
 * The page, with the tags of the plugin in its head.
 *
 * @param string $page The page of the theme.
 */
function filter_page( string $page ): string {
	if ( '' === $page || did_action( 'wp_head' ) > 0 ) {
		return $page;
	}

	$cut = strpos( $page, '</head>' );

	if ( false === $cut || false !== strpos( substr( $page, 0, $cut ), HEAD_MARK ) ) {
		return $page;
	}

	$head = substr( $page, 0, $cut );
	$rest = substr( $page, $cut );

	/* The theme's own tagline line goes: the plugin writes one description. */
	if ( '' !== trim( page_description() ) ) {
		$head = (string) preg_replace( '#<meta\s+name=(["\'])description\1[^>]*>\s*#i', '', $head );
	}

	$title = page_title();

	if ( '' !== $title ) {
		$head = (string) preg_replace_callback(
			'#<title>.*?</title>#s',
			static function () use ( $title ): string {
				return '<title>' . esc_html( $title ) . '</title>';
			},
			$head,
			1
		);
	}

	/* The share card of the theme goes too: one card, from the values above. */
	$social = (bool) apply_filters( 'change_seo_social_tags', true );

	if ( $social ) {
		$head = (string) preg_replace(
			'#\s*<meta\s+(?:property|name)=(["\'])(?:og|twitter|article):[^"\']*\1[^>]*>#i',
			'',
			$head
		);
	}

	$tags = head_tags( true, $social );

	return $head . HEAD_MARK . "\n" . $tags . $rest;
}
