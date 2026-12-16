<?php
/**
 * The desk clock of the strip: the live local time of the active city desk.
 *
 * Each edition has its own IANA timezone. A theme can change the timezone and
 * the city label with the filters change_wire_timezone and change_wire_time_city.
 *
 * @package ChangeWire
 */

declare( strict_types = 1 );

namespace ChangeWire;

defined( 'ABSPATH' ) || exit;

/** Default timezone of each wire edition. */
function time_edition_zones(): array {
	return array(
		'dubai'    => 'Asia/Dubai',
		'paris'    => 'Europe/Paris',
		'budapest' => 'Europe/Budapest',
	);
}

/**
 * The timezone of the current desk.
 */
function desk_timezone(): \DateTimeZone {
	$zones = time_edition_zones();
	$slug  = edition_current();
	$name  = (string) ( $zones[ $slug ] ?? wp_timezone_string() );
	$name  = (string) apply_filters( 'change_wire_timezone', $name );

	try {
		return new \DateTimeZone( $name );
	} catch ( \Throwable $e ) {
		return wp_timezone();
	}
}

/**
 * The label of the current desk (city or country desk).
 */
function desk_time_city(): string {
	$label = edition_label();

	if ( '' === $label ) {
		$label = (string) apply_filters( 'change_wire_city', 'Budapest' );
	}

	return (string) apply_filters( 'change_wire_time_city', $label );
}

/** Compact UTC offset label, e.g. UTC+1, UTC-5, UTC+5:30, UTC. */
function desk_time_zone_label( \DateTimeImmutable $now ): string {
	$offset = $now->format( 'P' );
	if ( '+00:00' === $offset ) {
		return 'UTC';
	}
	$sign = substr( $offset, 0, 1 );
	$hm   = explode( ':', substr( $offset, 1 ) );
	$h    = ltrim( $hm[0], '0' );
	if ( '' === $h ) {
		$h = '0';
	}
	return 'UTC' . $sign . $h . ( '00' === $hm[1] ? '' : ':' . $hm[1] );
}

/**
 * The clock element: city desk name, live time and timezone.
 */
function time_html(): string {
	$tz   = desk_timezone();
	$now  = new \DateTimeImmutable( 'now', $tz );
	$city = desk_time_city();
	$tz_name = $tz->getName();

	return '<time class="change-strip__time" data-change-wire-time data-tz="' . esc_attr( $tz_name )
		. '" data-city="' . esc_attr( $city )
		. '" datetime="' . esc_attr( $now->format( 'c' ) )
		. '" title="' . esc_attr( $city . ' time · ' . $tz_name ) . '">'
		. '<span class="change-strip__time-city">' . esc_html( $city ) . '</span> '
		. '<b class="change-strip__time-clock">' . esc_html( $now->format( 'H:i:s' ) ) . '</b> '
		. '<span class="change-strip__time-zone">' . esc_html( desk_time_zone_label( $now ) ) . '</span></time>';
}
