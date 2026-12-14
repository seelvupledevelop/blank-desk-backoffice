<?php
/**
 * The addresses an editor adds by hand: a page of another system, a file, a
 * landing page the desk does not hold.
 *
 * The box on the screen takes one address a line. A line may name a date:
 *
 *   https://example.com/page
 *   https://example.com/page | 2026-12-01
 *   https://example.com/page, 2026-12-01
 *
 * @package ChangeSeo
 */

declare( strict_types = 1 );

namespace ChangeSeo;

defined( 'ABSPATH' ) || exit;

/** The most addresses the box may hold. */
const CUSTOM_MAX = 1000;

/**
 * The lines of the box, as addresses.
 *
 * @return array<int, array{loc: string, date: string}>
 */
function custom_lines(): array {
	$text  = (string) setting( 'sitemap_custom' );
	$out   = array();
	$lines = preg_split( '/\R/', $text );

	if ( ! is_array( $lines ) ) {
		return $out;
	}

	foreach ( $lines as $line ) {
		$line = trim( (string) $line );

		if ( '' === $line ) {
			continue;
		}

		$parts = array_map( 'trim', explode( '|', $line ) );

		/* An editor may write a comma before the date, as in the address bar
		   of a paper. Read that too. */
		if ( ! isset( $parts[1] ) && preg_match( '/^(.*?)\s*,\s*(\d{4}-\d{2}-\d{2}.*)$/', $line, $found ) ) {
			$parts = array( trim( $found[1] ), trim( $found[2] ) );
		}

		$url  = (string) ( $parts[0] ?? '' );
		$date = (string) ( $parts[1] ?? '' );

		if ( preg_match( '/\s/', $url ) || ! wp_http_validate_url( $url ) ) {
			continue;
		}

		$moment = '' !== $date ? strtotime( $date ) : false;

		$out[] = array(
			'loc'  => $url,
			'date' => false !== $moment ? gmdate( 'c', $moment ) : '',
		);

		if ( count( $out ) >= CUSTOM_MAX ) {
			break;
		}
	}

	return $out;
}

/**
 * One page of the addresses of the box.
 *
 * @param int $page The page.
 * @return array{total: int, entries: array<int, array<string, mixed>>}
 */
function custom_entries( int $page = 1 ): array {
	$lines = custom_lines();
	$size  = sitemap_page_size();
	$page  = max( 1, $page );
	$out   = array();

	foreach ( array_slice( $lines, ( $page - 1 ) * $size, $size ) as $line ) {
		$out[] = array(
			'loc'        => $line['loc'],
			'lastmod'    => $line['date'],
			'changefreq' => 'monthly',
			'priority'   => '0.4',
			'images'     => array(),
		);
	}

	return array(
		'total'   => count( $lines ),
		'entries' => $out,
	);
}
