<?php
/**
 * The parts of the reader side: the series box, the next and previous part,
 * the parts of one series and the list of every series.
 *
 * @package ChangeSeries
 */

declare( strict_types = 1 );

namespace ChangeSeries;

defined( 'ABSPATH' ) || exit;

/**
 * The line of a story in its series: Part 3 of 8 in the series Name.
 *
 * @param array<string, mixed> $fields The fields of the series.
 */
function line_html( array $fields ): string {
	if ( empty( $fields['has'] ) || (int) $fields['part'] <= 0 ) {
		return '';
	}

	$line = phrase(
		'part_of',
		(int) $fields['part'],
		(int) $fields['count'],
		'<a href="' . esc_url( (string) $fields['url'] ) . '">' . esc_html( (string) $fields['name'] ) . '</a>'
	);

	return '<p class="change-series__line">' . $line . '</p>';
}

/**
 * The parts of a series as a list. The story of the page is not a link.
 *
 * @param array<string, mixed> $fields The fields of the series.
 * @param int                  $limit  How many parts.
 * @param int                  $current The story of the page.
 */
function list_of_parts( array $fields, int $limit = 50, int $current = 0 ): string {
	$rows = parts( (int) $fields['id'], $limit );

	if ( array() === $rows ) {
		return '';
	}

	$html = '<ol class="change-series__list">';

	foreach ( $rows as $row ) {
		$is_now = (int) $row['id'] === $current;

		$html .= '<li class="change-series__item' . ( $is_now ? ' is-current' : '' ) . '"' . ( $is_now ? ' aria-current="page"' : '' ) . '>';
		$html .= '<span class="change-series__num">' . esc_html( (string) $row['part'] ) . '</span> ';

		if ( $is_now ) {
			$html .= '<span class="change-series__name">' . esc_html( (string) $row['title'] ) . '</span>';
		} else {
			$html .= '<a class="change-series__name" href="' . esc_url( (string) $row['url'] ) . '">' . esc_html( (string) $row['title'] ) . '</a>';
		}

		$html .= '</li>';
	}

	return $html . '</ol>';
}

/**
 * The next and the previous part of a series.
 *
 * @param array<string, mixed> $fields The fields of the series.
 */
function nav_html( array $fields ): string {
	$prev = isset( $fields['prev'] ) && is_array( $fields['prev'] ) ? $fields['prev'] : array();
	$next = isset( $fields['next'] ) && is_array( $fields['next'] ) ? $fields['next'] : array();

	$left  = ! empty( $prev['id'] )
		? '<a class="change-series-nav__prev" href="' . esc_url( (string) $prev['url'] ) . '" rel="prev">'
			. '<span class="change-series-nav__word">' . esc_html( phrase( 'prev' ) ) . '</span>'
			. '<span class="change-series-nav__title">' . esc_html( (string) $prev['title'] ) . '</span></a>'
		: '<span class="change-series-nav__prev is-empty"></span>';

	$right = ! empty( $next['id'] )
		? '<a class="change-series-nav__next" href="' . esc_url( (string) $next['url'] ) . '" rel="next">'
			. '<span class="change-series-nav__word">' . esc_html( phrase( 'next' ) ) . '</span>'
			. '<span class="change-series-nav__title">' . esc_html( (string) $next['title'] ) . '</span></a>'
		: '<span class="change-series-nav__next is-empty"></span>';

	if ( empty( $prev['id'] ) && empty( $next['id'] ) ) {
		return '';
	}

	return '<nav class="change-series-nav" aria-label="' . esc_attr( phrase( 'parts_nav' ) ) . '">' . $left . $right . '</nav>';
}

/**
 * The box of a story in its series.
 *
 * @param \WP_Post|null        $post Story. Empty, the story of the page.
 * @param array<string, mixed> $args The arguments.
 */
function box_html( ?\WP_Post $post = null, array $args = array() ): string {
	$post = $post instanceof \WP_Post ? $post : get_post();

	if ( ! $post instanceof \WP_Post ) {
		return '';
	}

	$fields = fields( $post );

	if ( empty( $fields['has'] ) || (int) $fields['part'] <= 0 ) {
		return '';
	}

	$args = array(
		'design'    => design_of( (string) ( $args['design'] ?? 'plain' ) ),
		'show_list' => (bool) ( $args['show_list'] ?? true ),
		'show_nav'  => (bool) ( $args['show_nav'] ?? true ),
		'limit'     => max( 1, min( 100, (int) ( $args['limit'] ?? 50 ) ) ),
	);

	assets();

	$html = '<aside class="change-series change-series--' . esc_attr( (string) $args['design'] ) . '"' . lang_attrs() . '>';
	$html .= line_html( $fields );

	if ( $args['show_list'] ) {
		$html .= list_of_parts( $fields, (int) $args['limit'], (int) $post->ID );
	}

	if ( $args['show_nav'] ) {
		$html .= nav_html( $fields );
	}

	return $html . '</aside>';
}

/**
 * The parts of one series as a section.
 *
 * @param array<string, mixed> $args The arguments.
 */
function posts_html( array $args = array() ): string {
	$series = (string) ( $args['series'] ?? '' );
	$limit  = max( 1, min( 100, (int) ( $args['limit'] ?? 20 ) ) );
	$design = design_of( (string) ( $args['design'] ?? 'plain' ) );
	$title  = (string) ( $args['title'] ?? '' );

	$term = '' !== $series && is_numeric( $series )
		? get_term( (int) $series, TAX )
		: get_term_by( 'slug', $series, TAX );

	if ( ! $term instanceof \WP_Term ) {
		return '';
	}

	$rows = parts( (int) $term->term_id, $limit );

	if ( array() === $rows ) {
		return '';
	}

	assets();

	$link  = get_term_link( $term );
	$total = (int) $rows[0]['count'];

	$html = '<section class="change-series change-series--' . esc_attr( $design ) . '"' . lang_attrs() . '>';

	if ( '' !== $title ) {
		$html .= '<h2 class="change-series__title">' . esc_html( $title ) . '</h2>';
	}

	$html .= '<p class="change-series__line"><a href="' . esc_url( is_string( $link ) ? $link : '' ) . '">' . esc_html( (string) $term->name ) . '</a> · '
		. esc_html( parts_text( $total ) ) . '</p>';

	$html .= list_of_parts( array( 'id' => (int) $term->term_id ), $limit, is_singular( 'post' ) ? get_queried_object_id() : 0 );

	return $html . '</section>';
}

/**
 * The list of every series of the desk.
 *
 * @param array<string, mixed> $args The arguments.
 */
function index_html( array $args = array() ): string {
	$limit  = max( 1, min( 100, (int) ( $args['limit'] ?? 12 ) ) );
	$design = design_of( (string) ( $args['design'] ?? 'plain' ) );
	$title  = (string) ( $args['title'] ?? '' );
	$rows   = series_list( $limit );

	assets();

	$html = '<section class="change-series-index change-series-index--' . esc_attr( $design ) . '"' . lang_attrs() . '>';

	if ( '' !== $title ) {
		$html .= '<h2 class="change-series-index__title">' . esc_html( $title ) . '</h2>';
	}

	if ( array() === $rows ) {
		return $html . '<p class="change-series-index__empty">' . esc_html( phrase( 'no_series' ) ) . '</p></section>';
	}

	$html .= '<div class="change-series-index__grid">';

	foreach ( $rows as $row ) {
		$html .= '<article class="change-series-card">';

		if ( '' !== (string) $row['cover'] ) {
			$html .= '<a class="change-series-card__cover" href="' . esc_url( (string) $row['url'] ) . '">'
				. '<img src="' . esc_url( (string) $row['cover'] ) . '" alt="" loading="lazy" decoding="async"></a>';
		}

		$html .= '<div class="change-series-card__body">';
		$html .= '<h3 class="change-series-card__name"><a href="' . esc_url( (string) $row['url'] ) . '">' . esc_html( (string) $row['name'] ) . '</a></h3>';
		$html .= '<p class="change-series-card__count">'
			. esc_html( parts_text( (int) $row['count'] ) )
			. '</p>';

		if ( '' !== (string) $row['description'] ) {
			$html .= '<p class="change-series-card__lead">' . esc_html( wp_trim_words( (string) $row['description'], 24, '…' ) ) . '</p>';
		}

		$html .= '<p class="change-series-card__go"><a href="' . esc_url( (string) $row['url'] ) . '">'
			. esc_html( phrase( 'read' ) ) . '</a></p>';
		$html .= '</div></article>';
	}

	return $html . '</div></section>';
}
