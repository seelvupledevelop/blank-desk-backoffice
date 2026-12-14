<?php
/**
 * The small helpers of the advertising plugin: the words, the option and the
 * places of the page.
 *
 * @package ChangeAds
 */

declare( strict_types = 1 );

namespace ChangeAds;

defined( 'ABSPATH' ) || exit;

/** The option that holds every setting of the plugin. */
const OPTION = 'change_ads';

/**
 * Is this paper printed with English words?
 */
function is_english(): bool {
	$language = sanitize_key( (string) get_option( 'change_readers_language', '' ) );

	if ( '' !== $language ) {
		return 'hu' !== $language;
	}

	return 0 !== strpos( (string) get_locale(), 'hu' );
}

/**
 * A word of the desk: Hungarian on the Hungarian paper, English on the others.
 *
 * @param string $hu Hungarian word.
 * @param string $en English word.
 */
function desk_t( string $hu, string $en ): string {
	return is_english() ? $en : $hu;
}

/**
 * The places of a page where an advert can run.
 *
 * @return array<string, string>
 */
function places(): array {
	return array(
		'header'         => desk_t( 'A lap teteje, a fejléc alatt', 'Top of the page, under the header' ),
		'article_top'    => desk_t( 'Cikk, az első bekezdés előtt', 'Story, before the first paragraph' ),
		'article_middle' => desk_t( 'Cikk, a második bekezdés után', 'Story, after the second paragraph' ),
		'article_bottom' => desk_t( 'Cikk, a szöveg alatt', 'Story, under the text' ),
		'footer'         => desk_t( 'Lap alja, a lábléc fölött', 'Foot of the page, above the footer' ),
		'skin'           => desk_t( 'Teljes oldal, a tartalom mögött', 'Whole page, behind the content' ),
	);
}

/**
 * One place, or an empty string when it does not exist.
 *
 * @param string $place A place.
 */
function place_ok( string $place ): string {
	$all = places();

	return isset( $all[ $place ] ) ? $place : '';
}

/**
 * The stored settings, with the defaults in place.
 *
 * @return array{network: string, adsense_client: string, gpt_network: string, test: string, hide_readers: string, ads_txt: string, slots: array<string, string>, islands: string, island_auto: string, island_exclude: string, motion_speed: string, languages: array<string, string>, editions: array<string, string>}
 */
function ads_option(): array {
	$saved = get_option( OPTION, array() );
	$saved = is_array( $saved ) ? $saved : array();

	$slots = array();

	foreach ( array_keys( places() ) as $place ) {
		$slots[ $place ] = isset( $saved['slots'][ $place ] ) ? sanitize_text_field( (string) $saved['slots'][ $place ] ) : '';
	}

	$network = isset( $saved['network'] ) ? sanitize_key( (string) $saved['network'] ) : 'none';

	if ( ! in_array( $network, array( 'none', 'adsense', 'admanager' ), true ) ) {
		$network = 'none';
	}

	return array(
		'network'        => $network,
		'adsense_client' => isset( $saved['adsense_client'] ) ? sanitize_text_field( (string) $saved['adsense_client'] ) : '',
		'gpt_network'    => isset( $saved['gpt_network'] ) ? preg_replace( '/[^0-9]/', '', (string) $saved['gpt_network'] ) : '',
		'test'           => isset( $saved['test'] ) && '1' === (string) $saved['test'] ? '1' : '0',
		'hide_readers'   => isset( $saved['hide_readers'] ) && '1' === (string) $saved['hide_readers'] ? '1' : '0',
		'ads_txt'        => isset( $saved['ads_txt'] ) ? (string) $saved['ads_txt'] : '',
		'slots'          => $slots,
		'islands'        => isset( $saved['islands'] ) && '0' === (string) $saved['islands'] ? '0' : '1',
		'island_auto'    => isset( $saved['island_auto'] ) && '0' === (string) $saved['island_auto'] ? '0' : '1',
		'island_exclude' => isset( $saved['island_exclude'] ) ? sanitize_text_field( (string) $saved['island_exclude'] ) : '/account,/subscribe',
		'motion_speed'   => isset( $saved['motion_speed'] ) ? (string) max( 4, min( 60, (int) $saved['motion_speed'] ) ) : '18',
		'languages'      => isset( $saved['languages'] ) && is_array( $saved['languages'] ) ? $saved['languages'] : array(),
		'editions'       => isset( $saved['editions'] ) && is_array( $saved['editions'] ) ? $saved['editions'] : array(),
	);
}

/**
 * The publisher id of AdSense, or an empty string when it is not right.
 */
function adsense_client(): string {
	$setting = ads_option();

	if ( ! preg_match( '/^ca-pub-\d{10,20}$/', $setting['adsense_client'] ) ) {
		return '';
	}

	return $setting['adsense_client'];
}

/**
 * Is the plugin ready to show an advert?
 */
function ads_ready(): bool {
	$setting = ads_option();

	if ( '1' === $setting['test'] ) {
		return true;
	}

	if ( 'adsense' === $setting['network'] ) {
		return '' !== adsense_client();
	}

	if ( 'admanager' === $setting['network'] ) {
		return '' !== $setting['gpt_network'];
	}

	return false;
}

/**
 * Should this reader see adverts? A subscriber of the paper does not, when the
 * desk asks for that and the readers plugin is on.
 *
 * @param string $place The place.
 */
function show_place( string $place ): bool {
	$setting = ads_option();

	if ( ! ads_ready() ) {
		return false;
	}

	if ( '1' === $setting['hide_readers'] && function_exists( 'ChangeReaders\\paywall_is_subscriber' ) && \ChangeReaders\paywall_is_subscriber() ) {
		return false;
	}

	return (bool) apply_filters( 'change_ads_show', true, $place );
}
