<?php
/**
 * Front-end render: one grid, each element by its type.
 *
 * Shortcode: [bd_grid key="front"]
 * PHP:       echo bdg_render_grid( 'front' );
 *
 * If the ad plugin is active, an ad element asks it for the HTML by slot name.
 * If a site widget plugin is active, a widget element fires bdg_widget_<name>.
 *
 * @package BlankDesk\Grid
 */

declare( strict_types = 1 );

namespace BlankDesk\Grid;

defined( 'ABSPATH' ) || exit;

add_shortcode( 'bd_grid', __NAMESPACE__ . '\\bdg_shortcode' );

/**
 * The shortcode [bd_grid key="front"].
 *
 * @param array<string, mixed> $atts Shortcode attributes.
 */
function bdg_shortcode( $atts ): string {
	$atts = is_array( $atts ) ? $atts : array();
	$key  = bdg_clean_key( $atts['key'] ?? '' );
	if ( '' === $key ) {
		return '';
	}
	$args = array();
	foreach ( array( 'edition', 'language' ) as $name ) {
		if ( isset( $atts[ $name ] ) ) {
			$args[ $name ] = sanitize_key( (string) $atts[ $name ] );
		}
	}

	return bdg_render_grid( $key, $args );
}

/**
 * Enqueue the stylesheet and the small carousel script once.
 */
function bdg_enqueue(): void {
	if ( wp_style_is( 'bdg-grid', 'enqueued' ) ) {
		return;
	}
	wp_enqueue_style( 'bdg-grid', BDG_URL . 'assets/grid.css', array(), BDG_VERSION );
	wp_enqueue_script( 'bdg-grid', BDG_URL . 'assets/grid.js', array(), BDG_VERSION, true );
}

/**
 * Render one grid.
 *
 * @param string               $key  Grid key.
 * @param array<string, mixed> $args Context (edition, language).
 */
function bdg_render_grid( string $key, array $args = array() ): string {
	$grid = bdg_get_grid( bdg_clean_key( $key ) );
	if ( null === $grid ) {
		return '';
	}
	$elements = $grid['layout']['elements'];
	if ( empty( $elements ) ) {
		return '';
	}
	bdg_enqueue();

	// Markup order is cell order (row, then column) so mobile reads top to bottom.
	usort(
		$elements,
		static function ( array $a, array $b ): int {
			$ca = bdg_cell_parse( $a['cell'] );
			$cb = bdg_cell_parse( $b['cell'] );
			return array( $ca['row'], $ca['col'] ) <=> array( $cb['row'], $cb['col'] );
		}
	);

	$style = bdg_style();
	$class = 'bdg-grid' . ( 'default' !== $style ? ' bdg-style-' . $style : '' );
	$args['grid_key'] = $grid['grid_key'];
	$html = '<div class="' . esc_attr( $class ) . '" data-grid="' . esc_attr( $grid['grid_key'] ) . '" data-version="' . esc_attr( (string) $grid['version'] ) . '">';
	foreach ( $elements as $el ) {
		$html .= bdg_render_element( $el, $args );
	}
	$html .= '</div>';

	return $html;
}

/**
 * Render one element.
 *
 * @param array<string, mixed> $el   Clean element.
 * @param array<string, mixed> $args Context.
 */
function bdg_render_element( array $el, array $args = array() ): string {
	$pos   = bdg_cell_parse( $el['cell'] );
	$inner = bdg_render_body( $el, $args );
	if ( '' === $inner ) {
		return '';
	}
	$style = sprintf(
		'--bdg-col:%d;--bdg-row:%d;--bdg-colspan:%d;--bdg-rowspan:%d',
		$pos['col'],
		$pos['row'],
		(int) $el['span']['cols'],
		(int) $el['span']['rows']
	);
	$title = '' !== $el['title'] ? '<header class="bdg-el__head"><h2 class="bdg-el__title">' . esc_html( $el['title'] ) . '</h2></header>' : '';
	$extra = 'story' === $el['type'] ? ' bdg-el--size-' . sanitize_key( (string) ( $el['settings']['size'] ?? 'medium' ) ) : '';

	return '<section class="bdg-el bdg-el--' . esc_attr( $el['type'] ) . esc_attr( $extra ) . '" data-id="' . esc_attr( $el['id'] ) . '" data-cell="' . esc_attr( $el['cell'] ) . '" style="' . esc_attr( $style ) . '">' . $title . $inner . '</section>';
}

/**
 * The body HTML of one element.
 *
 * @param array<string, mixed> $el   Clean element.
 * @param array<string, mixed> $args Context.
 */
function bdg_render_body( array $el, array $args ): string {
	switch ( $el['type'] ) {
		case 'story':
			return bdg_render_story( $el, $args );
		case 'carousel':
			return bdg_render_carousel( $el, $args );
		case 'list':
			return bdg_render_list( $el, $args );
		case 'ad':
			return bdg_render_ad( $el, $args );
		case 'heading':
			return bdg_render_heading( $el );
		case 'html':
			return '<div class="bdg-html">' . wp_kses_post( (string) $el['settings']['html'] ) . '</div>';
		case 'widget':
			return bdg_render_widget( $el, $args );
	}

	return '';
}

/**
 * The posts of a carousel or list element.
 *
 * @param array<string, mixed> $el Clean element.
 * @return array<int, \WP_Post>
 */
function bdg_posts_for( array $el, array $args = array() ): array {
	$s     = $el['settings'];
	$count = max( 1, min( 10, (int) ( $s['count'] ?? 5 ) ) );
	if ( ! empty( $s['ids'] ) && empty( $s['latest_only'] ) && ( 'ids' === ( $s['source'] ?? 'ids' ) || empty( $s['source'] ) ) ) {
		$posts = get_posts(
			array(
				'post_type'      => 'post',
				'post_status'    => 'publish',
				'post__in'       => array_map( 'absint', $s['ids'] ),
				'orderby'        => 'post__in',
				'posts_per_page' => count( $s['ids'] ),
				'no_found_rows'  => true,
			)
		);
	} else {
		$query = array(
			'post_type'      => 'post',
			'post_status'    => 'publish',
			'posts_per_page' => $count,
			'orderby'        => 'date',
			'order'          => 'DESC',
			'no_found_rows'  => true,
		);
		if ( ! empty( $s['section'] ) ) {
			$query['category_name'] = (string) $s['section'];
		}
		$posts = get_posts( $query );
	}

	return is_array( $posts ) ? $posts : array();
}

/**
 * One article card.
 *
 * @param \WP_Post             $post A published story.
 * @param array<string, mixed> $s    Element settings.
 */
function bdg_card( \WP_Post $post, array $s ): string {
	$image = ! empty( $s['show_image'] ) && has_post_thumbnail( $post );
	$cats  = get_the_category( $post->ID );
	$kick  = ( ! array_key_exists( 'kicker', $s ) || ! empty( $s['kicker'] ) ) && ! empty( $cats ) ? (string) $cats[0]->name : '';
	$html  = '<article class="bdg-card">';
	if ( $image ) {
		$html .= '<a class="bdg-card__media" href="' . esc_url( get_permalink( $post ) ) . '">' . get_the_post_thumbnail( $post, 'medium_large', array( 'class' => 'bdg-card__img', 'loading' => 'lazy' ) ) . '</a>';
	}
	if ( '' !== $kick ) {
		$html .= '<span class="bdg-card__kicker">' . esc_html( $kick ) . '</span>';
	}
	$html .= '<h3 class="bdg-card__title"><a href="' . esc_url( get_permalink( $post ) ) . '">' . esc_html( get_the_title( $post ) ) . '</a></h3>';
	if ( ! empty( $s['show_time'] ) ) {
		$html .= '<time class="bdg-card__time" datetime="' . esc_attr( (string) get_post_time( 'c', true, $post ) ) . '">' . esc_html( get_the_date( '', $post ) ) . '</time>';
	}
	if ( ! empty( $s['show_excerpt'] ) ) {
		$html .= '<p class="bdg-card__excerpt">' . esc_html( wp_trim_words( get_the_excerpt( $post ), 24 ) ) . '</p>';
	}
	$html .= '</article>';

	return $html;
}

/**
 * A pinned story.
 *
 * @param array<string, mixed> $el   Clean element.
 * @param array<string, mixed> $args Context.
 */
function bdg_render_story( array $el, array $args ): string {
	$s    = $el['settings'];
	$post = null;
	if ( 'section' === ( $s['source'] ?? '' ) && '' !== (string) ( $s['section'] ?? '' ) ) {
		$found = get_posts(
			array(
				'post_type'      => 'post',
				'post_status'    => 'publish',
				'posts_per_page' => 1,
				'category_name'  => (string) $s['section'],
				'no_found_rows'  => true,
			)
		);
		$post  = $found[0] ?? null;
	} else {
		$post = get_post( absint( $s['post_id'] ?? 0 ) );
	}
	if ( ! $post instanceof \WP_Post || 'publish' !== $post->post_status ) {
		return '';
	}

	return '<div class="bdg-story">' . bdg_card( $post, array(
		'show_image'   => $s['show_image'] ?? true,
		'show_excerpt' => $s['show_excerpt'] ?? true,
		'show_time'    => $s['show_time'] ?? true,
		'kicker'       => $s['kicker'] ?? true,
	) ) . '</div>';
}

/**
 * A carousel of stories.
 *
 * @param array<string, mixed> $el   Clean element.
 * @param array<string, mixed> $args Context.
 */
function bdg_render_carousel( array $el, array $args ): string {
	$posts = bdg_posts_for( $el, $args );
	if ( empty( $posts ) ) {
		return '';
	}
	$auto  = ! empty( $el['settings']['autoplay'] ) ? '1' : '0';
	$loop  = ! empty( $el['settings']['loop'] ) ? '1' : '0';
	$width = (int) ( $el['settings']['slide_width'] ?? 0 );
	$style = $width > 0 ? ' style="--bdg-slide:' . $width . '%"' : '';
	$html  = '<div class="bdg-carousel" data-autoplay="' . esc_attr( $auto ) . '" data-loop="' . esc_attr( $loop ) . '"' . $style . '>';
	$html .= '<button type="button" class="bdg-carousel__btn bdg-carousel__btn--prev" aria-label="' . esc_attr__( 'Previous stories', 'blank-desk-grid' ) . '">&#8249;</button>';
	$html .= '<div class="bdg-carousel__track" tabindex="0">';
	foreach ( $posts as $post ) {
		$html .= '<div class="bdg-carousel__slide">' . bdg_card( $post, array(
			'show_image'   => true,
			'show_excerpt' => false,
			'show_time'    => true,
		) ) . '</div>';
	}
	$html .= '</div>';
	$html .= '<button type="button" class="bdg-carousel__btn bdg-carousel__btn--next" aria-label="' . esc_attr__( 'Next stories', 'blank-desk-grid' ) . '">&#8250;</button>';
	$html .= '<div class="bdg-carousel__dots" aria-hidden="true"></div>';
	$html .= '</div>';

	return $html;
}

/**
 * A list of stories, one line each.
 *
 * @param array<string, mixed> $el   Clean element.
 * @param array<string, mixed> $args Context.
 */
function bdg_render_list( array $el, array $args ): string {
	$posts = bdg_posts_for( $el, $args );
	if ( empty( $posts ) ) {
		return '';
	}
	$tag  = ! empty( $el['settings']['numbered'] ) ? 'ol' : 'ul';
	$html = '<' . $tag . ' class="bdg-list">';
	foreach ( $posts as $post ) {
		$html .= '<li class="bdg-list__item"><a href="' . esc_url( get_permalink( $post ) ) . '">' . esc_html( get_the_title( $post ) ) . '</a></li>';
	}
	$html .= '</' . $tag . '>';

	return $html;
}

/**
 * An ad place. Uses the ad plugin when it is active, else a marked placeholder.
 *
 * @param array<string, mixed> $el   Clean element.
 * @param array<string, mixed> $args Context.
 */
function bdg_render_ad( array $el, array $args ): string {
	$slot = sanitize_key( (string) ( $el['settings']['slot'] ?? '' ) );
	if ( '' === $slot ) {
		$slot = 'front_grid_' . sanitize_key( strtolower( (string) $el['cell'] ) );
	}
	if ( '' === $slot ) {
		return '';
	}
	$cell = strtoupper( (string) $el['cell'] );
	if ( in_array( $cell, array( 'A1', 'A2', 'A3', 'A4' ), true ) && get_option( 'bdg_ad_no_lead', 0 ) ) {
		return '<div class="bdg-ad bdg-ad--blocked" data-slot="' . esc_attr( $slot ) . '"><span>' . esc_html__( 'Ad place closed in lead cells', 'blank-desk-grid' ) . '</span></div>';
	}
	$path = isset( $_SERVER['REQUEST_URI'] ) ? (string) wp_parse_url( (string) wp_unslash( $_SERVER['REQUEST_URI'] ), PHP_URL_PATH ) : '';
	$list = (string) get_option( 'bdg_ad_exclude_paths', '/account/,/checkout/' );
	foreach ( array_filter( array_map( 'trim', explode( ',', $list ) ) ) as $part ) {
		if ( '' !== $part && false !== strpos( $path, $part ) ) {
			return '';
		}
	}
	if ( function_exists( 'bd_ad_slot_html' ) ) {
		$ctx = array();
		if ( ! empty( $args['edition'] ) ) {
			$ctx['edition'] = (string) $args['edition'];
		}
		if ( ! empty( $args['language'] ) ) {
			$ctx['language'] = (string) $args['language'];
		}
		$ctx['cell'] = $cell;
		$ctx['grid'] = (string) ( $args['grid_key'] ?? '' );
		$ctx['slot'] = $slot;
		$ctx        = (array) apply_filters( 'bdg_ad_context', $ctx, $el, $args );
		$html       = (string) bd_ad_slot_html( $slot, $ctx );
		if ( '' !== $html ) {
			return '<div class="bdg-ad bdg-ad--slot" data-slot="' . esc_attr( $slot ) . '">' . $html . '</div>';
		}
	}

	return '<div class="bdg-ad bdg-ad--placeholder" data-slot="' . esc_attr( $slot ) . '"><span>' . esc_html__( 'Ad place', 'blank-desk-grid' ) . ': ' . esc_html( $slot ) . '</span></div>';
}

/**
 * A heading.
 *
 * @param array<string, mixed> $el Clean element.
 */
function bdg_render_heading( array $el ): string {
	$text = (string) ( $el['settings']['text'] ?? '' );
	if ( '' === $text ) {
		return '';
	}
	$url = (string) ( $el['settings']['url'] ?? '' );
	$in  = '' !== $url ? '<a href="' . esc_url( $url ) . '">' . esc_html( $text ) . '</a>' : esc_html( $text );

	return '<h2 class="bdg-heading">' . $in . '</h2>';
}

/**
 * A site widget: fires bdg_widget_<name> and captures its output.
 *
 * @param array<string, mixed> $el   Clean element.
 * @param array<string, mixed> $args Context.
 */
function bdg_render_widget( array $el, array $args ): string {
	$name = (string) ( $el['settings']['name'] ?? '' );
	if ( '' === $name ) {
		return '';
	}
	$hook = 'bdg_widget_' . $name;
	if ( ! has_action( $hook ) ) {
		return '<div class="bdg-widget bdg-widget--placeholder" data-widget="' . esc_attr( $name ) . '"><span>' . esc_html__( 'Widget', 'blank-desk-grid' ) . ': ' . esc_html( $name ) . '</span></div>';
	}
	ob_start();
	do_action( $hook, is_array( $el['settings']['args'] ?? null ) ? $el['settings']['args'] : array(), $el, $args );

	return '<div class="bdg-widget" data-widget="' . esc_attr( $name ) . '">' . (string) ob_get_clean() . '</div>';
}
