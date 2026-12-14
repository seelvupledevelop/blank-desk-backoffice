<?php
/**
 * The checklist of a story before it goes to the review queue.
 *
 * @package ChangeSeo
 */

declare( strict_types = 1 );

namespace ChangeSeo;

defined( 'ABSPATH' ) || exit;

/**
 * The ten checks of a story.
 *
 * @param \WP_Post $post Story.
 * @return array<int, array{label: string, ok: bool}>
 */
function checks( \WP_Post $post ): array {
	$keyword = trim( (string) get_post_meta( $post->ID, META_KEYWORD, true ) );
	$title   = search_title( $post->ID );
	$desc    = description_for_post( $post->ID );
	/* The story editor hands the text over with its html escaped. */
	$content = html_entity_decode( (string) $post->post_content, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
	$plain   = trim( wp_strip_all_tags( strip_shortcodes( $content ) ) );
	$words   = '' === $plain ? 0 : count( (array) preg_split( '/\s+/u', $plain ) );
	$has_sub = 1 === preg_match( '/<h[2-3][\s>]/i', $content );
	$alt     = image_alt( $post->ID );
	$links   = internal_links( $content );
	$first   = first_text( $content );

	$said = static function ( string $text ) use ( $keyword ): bool {
		return '' !== $keyword && false !== mb_stripos( $text, $keyword );
	};

	return array(
		array(
			'label' => desk_t( 'Van fókusz kulcsszó', 'A focus keyword is set' ),
			'ok'    => '' !== $keyword,
		),
		array(
			'label' => desk_t( 'A kulcsszó a címben', 'The keyword is in the title' ),
			'ok'    => $said( $title ),
		),
		array(
			'label' => desk_t( 'A kulcsszó az első bekezdésben', 'The keyword is in the first paragraph' ),
			'ok'    => '' !== $keyword && $said( $first ),
		),
		array(
			'label' => desk_t( 'Van leírás', 'A description is set' ),
			'ok'    => '' !== $desc,
		),
		array(
			'label' => desk_t( 'A leírás 70 és 160 betű között', 'The description is 70 to 160 characters' ),
			'ok'    => mb_strlen( $desc ) >= 70 && mb_strlen( $desc ) <= 160,
		),
		array(
			'label' => desk_t( 'A cím legfeljebb 60 betű', 'The title is 60 characters at most' ),
			'ok'    => '' !== $title && mb_strlen( $title ) <= 60,
		),
		array(
			'label' => desk_t( 'Van alcím a szövegben', 'The text has a subheading' ),
			'ok'    => $has_sub,
		),
		array(
			'label' => desk_t( 'A képnek van alt szövege', 'The picture has alt text' ),
			'ok'    => '' !== $alt,
		),
		array(
			'label' => desk_t( 'Van belső hivatkozás', 'The text links inside the site' ),
			'ok'    => $links > 0,
		),
		array(
			'label' => desk_t( 'A szöveg 300 szónál hosszabb', 'The text is longer than 300 words' ),
			'ok'    => $words > 300,
		),
	);
}

/**
 * The score of a story, from 0 to 10.
 *
 * @param \WP_Post $post Story.
 */
function score( \WP_Post $post ): int {
	$score = 0;

	foreach ( checks( $post ) as $one ) {
		if ( $one['ok'] ) {
			$score++;
		}
	}

	return $score;
}

/**
 * The checklist, as the story editor shows it.
 *
 * @param \WP_Post $post Story.
 */
function panel( \WP_Post $post ): string {
	$items = checks( $post );
	$score = score( $post );
	$out   = '<div class="change-seo-score">';

	$out .= '<p class="change-seo-score__line">'
		. esc_html( desk_t( 'Kereső pontszám', 'Search score' ) )
		. ': <strong class="' . ( $score >= 8 ? 'change-ok' : ( $score >= 5 ? 'change-warn' : 'change-bad' ) ) . '">'
		. $score . '/10</strong></p>';

	$out .= '<ul class="change-seo-checks">';

	foreach ( $items as $one ) {
		$out .= '<li class="' . ( $one['ok'] ? 'is-ok' : 'is-bad' ) . '">'
			. '<span class="' . ( $one['ok'] ? 'change-ok' : 'change-bad' ) . '" aria-hidden="true">'
			. ( $one['ok'] ? '✓' : '×' ) . '</span> '
			. esc_html( $one['label'] ) . '</li>';
	}

	$out .= '</ul></div>';

	return $out;
}
