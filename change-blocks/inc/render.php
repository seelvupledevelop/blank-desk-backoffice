<?php
/**
 * The one renderer. A block, a shortcode and a command all end here, so the
 * canvas, the preview and the live page cannot differ.
 *
 * Every string goes out through esc_html(), esc_attr() or esc_url().
 *
 * @package ChangeBlocks
 */

declare( strict_types = 1 );

namespace ChangeBlocks;

defined( 'ABSPATH' ) || exit;

/**
 * One card of a grid or a row: picture, kicker, title, excerpt, time.
 *
 * @param \WP_Post             $post       A story.
 * @param array<string, mixed> $attributes The settings.
 * @param int                  $index      The place in the row.
 */
function card( \WP_Post $post, array $attributes, int $index = 0 ): string {
	$title = trim( (string) get_the_title( $post ) );

	if ( '' === $title ) {
		$title = desk_t( '(nincs cím)', '(no title)' );
	}

	$parts = array();

	if ( ! empty( $attributes['picture'] ) && has_post_thumbnail( $post ) ) {
		$image = get_the_post_thumbnail(
			$post,
			'medium_large',
			array(
				'class'    => 'latest-card__img',
				'loading'  => 'lazy',
				'decoding' => 'async',
			)
		);

		if ( '' !== $image ) {
			$parts[] = '<span class="latest-card__pic">' . $image . '</span>';
		}
	}

	if ( ! empty( $attributes['kicker'] ) ) {
		$parts[] = '<span class="latest-card__kicker">' . esc_html( kicker( $post ) ) . '</span>';
	}

	$parts[] = '<b class="latest-card__title">' . esc_html( $title ) . '</b>';

	if ( ! empty( $attributes['excerpt'] ) ) {
		$excerpt = short_text( (string) get_the_excerpt( $post ) );

		if ( '' !== $excerpt ) {
			$parts[] = '<span class="latest-card__excerpt">' . esc_html( $excerpt ) . '</span>';
		}
	}

	if ( ! empty( $attributes['time'] ) ) {
		$parts[] = '<span class="latest-card__meta">' . esc_html( when( $post ) ) . '</span>';
	}

	return '<a class="latest-card" style="--i:' . (int) $index . '" href="' . esc_url( (string) get_permalink( $post ) ) . '">' . implode( '', $parts ) . '</a>';
}

/**
 * The article grid.
 *
 * @param array<string, mixed> $attributes The settings of the block.
 */
function render_grid( array $attributes = array() ): string {
	$attributes = with_defaults( 'change/blocks-grid', $attributes );
	$stories    = posts( $attributes );
	$columns    = (int) $attributes['columns'];
	$columns    = in_array( $columns, array( 2, 3, 4 ), true ) ? $columns : 4;

	$classes = array( 'latest__grid', 'latest__grid--' . $columns );

	if ( ! empty( $attributes['feature'] ) ) {
		$classes[] = 'latest__grid--feature';
	}

	$html = open( $attributes, array( 'cb--ground' ) );

	if ( array() === $stories ) {
		return $html . empty_state() . '</div>';
	}

	$html .= '<div class="' . esc_attr( implode( ' ', $classes ) ) . '">';

	foreach ( $stories as $index => $story ) {
		$html .= card( $story, $attributes, (int) $index );
	}

	return $html . '</div></div>';
}

/**
 * A row of compact cards: kicker, title, time. No picture and no excerpt by
 * default. The row scrolls on a narrow screen and becomes a list on a phone.
 *
 * @param array<string, mixed> $attributes The settings of the block.
 */
function render_cards( array $attributes = array() ): string {
	$attributes = with_defaults( 'change/blocks-cards', $attributes );
	$stories    = posts( $attributes );
	$html       = open( $attributes, array( 'cb--ground' ) );

	if ( array() === $stories ) {
		return $html . empty_state() . '</div>';
	}

	$html .= '<div class="ex-row">';

	foreach ( $stories as $index => $story ) {
		$html .= card( $story, $attributes, (int) $index );
	}

	return $html . '</div></div>';
}

/**
 * One line per story, for the headline list and for the tape.
 *
 * @param array<int, \WP_Post> $stories The stories.
 * @param bool                 $time    Show the time since publish.
 */
function headline_items( array $stories, bool $time ): string {
	$html = '';

	foreach ( $stories as $story ) {
		$title = trim( (string) get_the_title( $story ) );

		if ( '' === $title ) {
			$title = desk_t( '(nincs cím)', '(no title)' );
		}

		$html .= '<li><a href="' . esc_url( (string) get_permalink( $story ) ) . '">' . esc_html( $title ) . '</a>';

		if ( $time ) {
			$html .= '<span class="when">' . esc_html( when( $story ) ) . '</span>';
		}

		$html .= '</li>';
	}

	return $html;
}

/**
 * One still line per story, with a time on the right.
 *
 * @param array<string, mixed> $attributes The settings of the block.
 */
function render_headlines( array $attributes = array() ): string {
	$attributes = with_defaults( 'change/blocks-headlines', $attributes );
	$stories    = posts( $attributes );
	$html       = open( $attributes );

	if ( array() === $stories ) {
		return $html . empty_state() . '</div>';
	}

	return $html . '<ul class="headline-list">' . headline_items( $stories, ! empty( $attributes['time'] ) ) . '</ul></div>';
}

/**
 * The rolling line of headlines. Two copies of the list move as one, so the
 * loop has no jump. The second copy is hidden from a screen reader.
 *
 * The tape runs with a CSS animation, so it moves on a page with no script.
 * The script only stops it while it is off screen.
 *
 * @param array<string, mixed> $attributes The settings of the block.
 */
function render_ticker( array $attributes = array() ): string {
	$attributes = with_defaults( 'change/blocks-ticker', $attributes );
	$stories    = posts( $attributes );
	$speed      = speed_word( (string) $attributes['speed'] );
	$html       = open( $attributes, array( 'cb--ground' ) );

	if ( array() === $stories ) {
		return $html . empty_state() . '</div>';
	}

	$items = headline_items( $stories, ! empty( $attributes['time'] ) );

	$html .= '<div class="headline-ticker" data-ticker data-speed="' . esc_attr( $speed ) . '" style="--cb-tape:' . (int) tape_seconds( $speed ) . 's">';
	$html .= '<div class="headline-ticker__track">';
	$html .= '<ul class="headline-list">' . $items . '</ul>';
	$html .= '<ul class="headline-list headline-ticker__clone" aria-hidden="true">' . $items . '</ul>';

	return $html . '</div></div></div>';
}

/**
 * One block, four carousel modes: arrows, side, auto and plain.
 *
 * @param array<string, mixed> $attributes The settings of the block.
 */
function render_carousel( array $attributes = array() ): string {
	$attributes = with_defaults( 'change/blocks-carousel', $attributes );
	$stories    = posts( $attributes );
	$mode       = (string) $attributes['mode'];
	$mode       = in_array( $mode, array( 'arrows', 'side', 'auto', 'plain' ), true ) ? $mode : 'arrows';
	$speed      = speed_word( (string) $attributes['speed'] );
	$html       = open( $attributes, array( 'cb--ground' ) );

	if ( array() === $stories ) {
		return $html . empty_state() . '</div>';
	}

	// A carousel card always shows its kicker and its time.
	$attributes['kicker'] = true;
	$attributes['time']   = true;

	$classes = array( 'latest-carousel' );

	if ( 'side' === $mode ) {
		$classes[] = 'latest-carousel--side';
	}

	if ( 'auto' === $mode ) {
		$classes[] = 'latest-carousel--auto';
	}

	$html .= '<div class="' . esc_attr( implode( ' ', $classes ) ) . '" data-carousel data-carousel-mode="' . esc_attr( $mode ) . '" data-speed="' . esc_attr( $speed ) . '" data-step="' . (int) step_interval( $speed ) . '">';

	if ( 'arrows' === $mode || 'side' === $mode ) {
		$html .= carousel_nav();
	}

	$html .= '<div class="latest-carousel__track" tabindex="0" role="region" aria-label="' . esc_attr( desk_t( 'Cikkek', 'Stories' ) ) . '">';

	foreach ( $stories as $index => $story ) {
		$html .= card( $story, $attributes, (int) $index );
	}

	return $html . '</div></div></div>';
}

/**
 * The two arrows of a carousel. They are real buttons with a label.
 */
function carousel_nav(): string {
	return '<div class="latest-carousel__nav">'
		. '<button class="latest-carousel__btn" type="button" data-carousel-prev aria-label="' . esc_attr( desk_t( 'Előző cikkek', 'Previous stories' ) ) . '">‹</button>'
		. '<button class="latest-carousel__btn" type="button" data-carousel-next aria-label="' . esc_attr( desk_t( 'Következő cikkek', 'Next stories' ) ) . '">›</button>'
		. '</div>';
}

/**
 * The narrow rail of urgent stories: a flag, a title and a time.
 *
 * @param array<string, mixed> $attributes The settings of the block.
 */
function render_headliner( array $attributes = array() ): string {
	$attributes = with_defaults( 'change/blocks-headliner', $attributes );
	$stories    = posts( $attributes );
	$label      = trim( (string) $attributes['label'] );
	$html       = open( $attributes );

	if ( array() === $stories ) {
		return $html . empty_state() . '</div>';
	}

	if ( '' === $label ) {
		$label = desk_t( 'Friss', 'Latest' );
	}

	$html .= '<div class="latest-headliner">';

	foreach ( $stories as $index => $story ) {
		$title = trim( (string) get_the_title( $story ) );

		if ( '' === $title ) {
			$title = desk_t( '(nincs cím)', '(no title)' );
		}

		$html .= '<a class="headliner" style="--i:' . (int) $index . '" href="' . esc_url( (string) get_permalink( $story ) ) . '">';
		$html .= '<span class="headliner__flag">' . esc_html( $label ) . '</span>';
		$html .= '<b class="headliner__title">' . esc_html( $title ) . '</b>';
		$html .= '<span class="headliner__time">' . esc_html( when( $story ) ) . '</span>';
		$html .= '</a>';
	}

	return $html . '</div></div>';
}

/**
 * A heading and one link, as on the edition fronts.
 *
 * @param array<string, mixed> $attributes The settings of the block.
 */
function render_section_head( array $attributes = array() ): string {
	$attributes = with_defaults( 'change/blocks-section-head', $attributes );
	$title      = trim( (string) $attributes['title'] );
	$link_text  = trim( (string) $attributes['linkText'] );
	$link_url   = trim( (string) $attributes['linkUrl'] );

	if ( '' === $title ) {
		$title = desk_t( 'Legfrissebb', 'Latest' );
	}

	$link = '';

	if ( '' !== $link_url && '' !== $link_text ) {
		$link = ' <a href="' . esc_url( $link_url ) . '">' . esc_html( $link_text ) . '</a>';
	}

	return open( $attributes ) . '<div class="sec__head"><h2>' . esc_html( $title ) . '</h2>' . $link . '</div></div>';
}

/**
 * A pull quote. The shine is a decoration over the words, never on the whole
 * block, so the words stay readable when the light is gone. The cream surface
 * carries its own ink and gold, so the quote reads the same in all three looks.
 *
 * @param array<string, mixed> $attributes The settings of the block.
 */
function render_quote( array $attributes = array() ): string {
	$attributes = with_defaults( 'change/blocks-quote', $attributes );
	$text       = trim( (string) $attributes['text'] );
	$cite       = trim( (string) $attributes['cite'] );
	$effect     = (string) $attributes['effect'];

	if ( '' === $text ) {
		$text = desk_t( 'Ide jön az idézet.', 'The quote goes here.' );
	}

	$shapes = array( 'shine', 'gradient', 'both', 'off' );

	if ( ! in_array( $effect, $shapes, true ) ) {
		$effect = 'both';
	}

	$html = '<blockquote class="article__quote"><span class="article__quote__text" data-shine>' . esc_html( $text ) . '</span></blockquote>';

	if ( '' !== $cite ) {
		$html .= '<cite class="cb-quote__cite">' . esc_html( $cite ) . '</cite>';
	}

	return open( $attributes, array( 'cb--quote' ) ) . '<div class="ex-quote-surface fx-' . esc_attr( $effect ) . '">' . $html . '</div></div>';
}

/**
 * A line of large text: plain, in the gold gradient, or with the ink shine.
 *
 * @param array<string, mixed> $attributes The settings of the block.
 */
function render_text( array $attributes = array() ): string {
	$attributes = with_defaults( 'change/blocks-text', $attributes );
	$text       = trim( (string) $attributes['text'] );
	$effect     = (string) $attributes['effect'];

	if ( '' === $text ) {
		$text = desk_t( 'A szöveg helye.', 'The text goes here.' );
	}

	$html = match ( $effect ) {
		'gradient' => '<p class="ex-gradient">' . esc_html( $text ) . '</p>',
		'shine'    => '<p class="cb-text__title" data-shine>' . esc_html( $text ) . '</p>',
		default    => '<p class="cb-text__body">' . esc_html( $text ) . '</p>',
	};

	return open( $attributes, array( 'cb--text' ) ) . '<div class="cb-text">' . $html . '</div></div>';
}

/**
 * An ad plate. A change-ads place fills it when that plugin is active and the
 * place has a creative. With no place, or no creative, the house plate shows,
 * and the word Advertisement is always on the block.
 *
 * @param array<string, mixed> $attributes The settings of the block.
 */
function render_ad( array $attributes = array() ): string {
	$attributes = with_defaults( 'change/blocks-ad', $attributes );
	$place      = (string) preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $attributes['place'] ) );
	$label      = trim( (string) $attributes['label'] );
	$brand      = trim( (string) $attributes['brand'] );
	$title      = trim( (string) $attributes['title'] );
	$body       = trim( (string) $attributes['body'] );
	$cta        = trim( (string) $attributes['cta'] );
	$mark       = trim( (string) $attributes['mark'] );

	if ( '' === $label ) {
		$label = desk_t( 'Hirdetés', 'Advertisement' );
	}

	$slot = '';

	if ( '' !== $place && shortcode_exists( 'change_advert' ) ) {
		$slot = trim( (string) do_shortcode( '[change_advert place="' . esc_attr( $place ) . '"]' ) );
	}

	if ( '' !== $slot ) {
		return open( $attributes, array( 'cb--ad' ) )
			. '<div class="cb-ad cb-ad--slot"><span class="cb-ad__label">' . esc_html( $label ) . '</span>'
			. '<div class="cb-ad__slot">' . $slot . '</div></div></div>';
	}

	$site = trim( (string) get_bloginfo( 'name' ) );

	if ( '' === $site ) {
		$site = (string) wp_parse_url( home_url(), PHP_URL_HOST );
	}

	if ( '' === $mark ) {
		$mark = mb_strtoupper( mb_substr( $site, 0, 1 ) );
	}

	$copy = '';

	if ( '' !== $brand ) {
		$copy .= '<span class="ex-ad-brand">' . esc_html( $brand ) . '</span>';
	}

	if ( '' !== $title ) {
		$copy .= '<b>' . esc_html( $title ) . '</b>';
	}

	if ( '' !== $body ) {
		$copy .= '<span class="ex-ad-body">' . esc_html( $body ) . '</span>';
	}

	if ( '' !== $cta ) {
		$copy .= '<span class="ex-ad-cta">' . esc_html( $cta ) . '</span>';
	}

	$plate = '<div class="ex-ad-media"><span class="change-advert__plate">'
		. '<span class="change-advert__plate-frame"></span>'
		. '<span class="change-advert__plate-mark">' . esc_html( $mark ) . '</span>'
		. '<span class="change-advert__plate-sign"><span>' . esc_html( $site ) . '</span><span>' . esc_html( (string) gmdate( 'Y' ) ) . '</span></span>'
		. '</span><span class="cb-ad__label">' . esc_html( $label ) . '</span></div>';

	return open( $attributes, array( 'cb--ad' ) )
		. '<div class="ex-ad' . ( '' === $copy ? ' ex-ad--plate' : '' ) . '">' . $plate
		. ( '' === $copy ? '' : '<div class="ex-ad-copy">' . $copy . '</div>' )
		. '</div></div>';
}
