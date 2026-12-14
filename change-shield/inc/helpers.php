<?php
/**
 * The small helpers of the shield: the words, the option and the tables.
 *
 * @package ChangeShield
 */

declare( strict_types = 1 );

namespace ChangeShield;

defined( 'ABSPATH' ) || exit;

/** The option that holds every setting of the plugin. */
const OPTION = 'change_shield';

/** The tables, without the site prefix. */
const TABLE_BLOCKS   = 'change_shield_blocks';
const TABLE_LOGINS   = 'change_shield_logins';
const TABLE_TRAFFIC  = 'change_shield_traffic';
const TABLE_AUDIT    = 'change_shield_audit';
const TABLE_SCANS    = 'change_shield_scans';
const TABLE_RATELIMIT = 'change_shield_ratelimit';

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
 * The stored settings, with the defaults in place.
 *
 * @return array<string, mixed>
 */
function shield_option(): array {
	$saved = get_option( OPTION, array() );
	$saved = is_array( $saved ) ? $saved : array();

	$defaults = array(
		'firewall_mode'     => 'learning',   // learning | enabled | disabled
		'firewall_storage'  => 'file',        // file | mysqli
		'brute_enabled'     => '1',
		'brute_attempts'    => '5',
		'brute_window'      => '300',
		'brute_lockout'     => '1800',
		'ratelimit_enabled' => '1',
		'ratelimit_global'  => '120',
		'ratelimit_human'   => '60',
		'ratelimit_crawler' => '30',
		'ratelimit_404'     => '20',
		'login_2fa'         => '0',
		'login_captcha'     => '0',
		'captcha_site'      => '',
		'captcha_secret'    => '',
		'login_breach'      => '1',
		'login_strong'      => '1',
		'xmlrpc'            => 'block',
		'country_block'     => '0',
		'country_list'      => array(),
		'country_mode'      => 'block', // block | login
		'audit_enabled'     => '1',
		'audit_retention'   => '30',
		'traffic_enabled'   => '1',
		'traffic_retention' => '7',
		'alerts_email'      => (string) get_option( 'admin_email' ),
		'alerts_critical'   => '1',
		'scan_schedule'     => 'daily',
		'alert_on_login'    => '1',
		'alert_on_block'    => '1',
		'headers_enabled'   => '1',
		'headers_xcto'      => '1',
		'headers_xfo'       => 'SAMEORIGIN',
		'headers_referrer'  => 'strict-origin-when-cross-origin',
		'headers_permissions' => 'geolocation=(), microphone=(), camera=(), payment=()',
		'headers_csp_on'    => '1',
		'headers_csp'       => "default-src 'self'; script-src 'self' 'unsafe-inline' 'unsafe-eval'; style-src 'self' 'unsafe-inline'; img-src 'self' data: https:; font-src 'self' data:; connect-src 'self'; frame-ancestors 'self';",
		'headers_hsts'      => '1',
		'headers_hsts_maxage' => '31536000',
		'headers_hsts_subdomains' => '1',
		'headers_hsts_preload' => '0',
		'hardening_file_editor'  => '1',
		'hardening_hide_version' => '1',
		'hardening_user_enum'    => '1',
		'hardening_php_uploads'  => '1',
	);

	$out = array_merge( $defaults, $saved );

	// Sanitise a few keys.
	$out['firewall_mode']    = in_array( $out['firewall_mode'], array( 'learning', 'enabled', 'disabled' ), true ) ? $out['firewall_mode'] : 'learning';
	$out['firewall_storage'] = in_array( $out['firewall_storage'], array( 'file', 'mysqli' ), true ) ? $out['firewall_storage'] : 'file';
	$out['xmlrpc']           = in_array( $out['xmlrpc'], array( 'allow', 'block' ), true ) ? $out['xmlrpc'] : 'block';
	$out['country_mode']     = in_array( $out['country_mode'], array( 'block', 'login' ), true ) ? $out['country_mode'] : 'block';
	$out['country_list']     = is_array( $out['country_list'] ) ? $out['country_list'] : array();
	$out['alerts_email']     = sanitize_email( (string) $out['alerts_email'] );

	return $out;
}

/**
 * Save the settings.
 *
 * @param array<string, mixed> $raw What came from the screen.
 */
function shield_save( array $raw ): void {
	$old = shield_option();

	$country = isset( $raw['country_list'] ) && is_array( $raw['country_list'] ) ? $raw['country_list'] : $old['country_list'];
	$country = array_values( array_filter( array_map( 'sanitize_text_field', $country ) ) );

	update_option(
		OPTION,
		array(
			'firewall_mode'     => isset( $raw['firewall_mode'] ) && in_array( $raw['firewall_mode'], array( 'learning', 'enabled', 'disabled' ), true ) ? sanitize_key( (string) $raw['firewall_mode'] ) : $old['firewall_mode'],
			'firewall_storage'  => isset( $raw['firewall_storage'] ) && in_array( $raw['firewall_storage'], array( 'file', 'mysqli' ), true ) ? sanitize_key( (string) $raw['firewall_storage'] ) : $old['firewall_storage'],
			'brute_enabled'     => array_key_exists( 'brute_enabled', $raw ) ? ( ! empty( $raw['brute_enabled'] ) ? '1' : '0' ) : $old['brute_enabled'],
			'brute_attempts'    => max( 1, (int) ( $raw['brute_attempts'] ?? $old['brute_attempts'] ) ),
			'brute_window'      => max( 60, (int) ( $raw['brute_window'] ?? $old['brute_window'] ) ),
			'brute_lockout'     => max( 60, (int) ( $raw['brute_lockout'] ?? $old['brute_lockout'] ) ),
			'ratelimit_enabled' => array_key_exists( 'ratelimit_enabled', $raw ) ? ( ! empty( $raw['ratelimit_enabled'] ) ? '1' : '0' ) : $old['ratelimit_enabled'],
			'ratelimit_global'  => max( 1, (int) ( $raw['ratelimit_global'] ?? $old['ratelimit_global'] ) ),
			'ratelimit_human'   => max( 1, (int) ( $raw['ratelimit_human'] ?? $old['ratelimit_human'] ) ),
			'ratelimit_crawler' => max( 1, (int) ( $raw['ratelimit_crawler'] ?? $old['ratelimit_crawler'] ) ),
			'ratelimit_404'     => max( 1, (int) ( $raw['ratelimit_404'] ?? $old['ratelimit_404'] ) ),
			'login_2fa'         => array_key_exists( 'login_2fa', $raw ) ? ( ! empty( $raw['login_2fa'] ) ? '1' : '0' ) : $old['login_2fa'],
			'login_captcha'     => array_key_exists( 'login_captcha', $raw ) ? ( ! empty( $raw['login_captcha'] ) ? '1' : '0' ) : $old['login_captcha'],
			'captcha_site'      => sanitize_text_field( (string) ( $raw['captcha_site'] ?? $old['captcha_site'] ) ),
			'captcha_secret'    => sanitize_text_field( (string) ( $raw['captcha_secret'] ?? $old['captcha_secret'] ) ),
			'login_breach'      => array_key_exists( 'login_breach', $raw ) ? ( ! empty( $raw['login_breach'] ) ? '1' : '0' ) : $old['login_breach'],
			'login_strong'      => array_key_exists( 'login_strong', $raw ) ? ( ! empty( $raw['login_strong'] ) ? '1' : '0' ) : $old['login_strong'],
			'xmlrpc'            => isset( $raw['xmlrpc'] ) && in_array( $raw['xmlrpc'], array( 'allow', 'block' ), true ) ? sanitize_key( (string) $raw['xmlrpc'] ) : $old['xmlrpc'],
			'country_block'     => array_key_exists( 'country_block', $raw ) ? ( ! empty( $raw['country_block'] ) ? '1' : '0' ) : $old['country_block'],
			'country_list'      => $country,
			'country_mode'      => isset( $raw['country_mode'] ) && in_array( $raw['country_mode'], array( 'block', 'login' ), true ) ? sanitize_key( (string) $raw['country_mode'] ) : $old['country_mode'],
			'audit_enabled'     => array_key_exists( 'audit_enabled', $raw ) ? ( ! empty( $raw['audit_enabled'] ) ? '1' : '0' ) : $old['audit_enabled'],
			'audit_retention'   => max( 1, (int) ( $raw['audit_retention'] ?? $old['audit_retention'] ) ),
			'traffic_enabled'   => array_key_exists( 'traffic_enabled', $raw ) ? ( ! empty( $raw['traffic_enabled'] ) ? '1' : '0' ) : $old['traffic_enabled'],
			'traffic_retention' => max( 1, (int) ( $raw['traffic_retention'] ?? $old['traffic_retention'] ) ),
			'alerts_email'      => sanitize_email( (string) ( $raw['alerts_email'] ?? $old['alerts_email'] ) ),
			'alerts_critical'   => array_key_exists( 'alerts_critical', $raw ) ? ( ! empty( $raw['alerts_critical'] ) ? '1' : '0' ) : $old['alerts_critical'],
			'scan_schedule'     => in_array( (string) ( $raw['scan_schedule'] ?? '' ), array( 'daily', 'weekly', 'manual' ), true ) ? sanitize_key( (string) $raw['scan_schedule'] ) : $old['scan_schedule'],
			'alert_on_login'    => array_key_exists( 'alert_on_login', $raw ) ? ( ! empty( $raw['alert_on_login'] ) ? '1' : '0' ) : $old['alert_on_login'],
			'alert_on_block'    => array_key_exists( 'alert_on_block', $raw ) ? ( ! empty( $raw['alert_on_block'] ) ? '1' : '0' ) : $old['alert_on_block'],
		),
		false
	);
}

/**
 * The address of the reader.
 */
function client_ip(): string {
	$keys = array( 'HTTP_CF_CONNECTING_IP', 'HTTP_X_FORWARDED_FOR', 'HTTP_X_REAL_IP', 'REMOTE_ADDR' );

	foreach ( $keys as $key ) {
		if ( ! empty( $_SERVER[ $key ] ) ) {
			$raw = (string) wp_unslash( $_SERVER[ $key ] );
			$ip  = trim( explode( ',', $raw )[0] );

			if ( filter_var( $ip, FILTER_VALIDATE_IP ) ) {
				return $ip;
			}
		}
	}

	return '';
}

/**
 * Is the address in one of the blocked ranges?
 *
 * @param string $ip An address.
 */
function ip_in_range( string $ip, string $range ): bool {
	if ( false === strpos( $range, '/' ) ) {
		return $ip === $range;
	}

	list( $subnet, $bits ) = explode( '/', $range );
	$bits = (int) $bits;

	if ( filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 ) && filter_var( $subnet, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 ) ) {
		$ip_long     = ip2long( $ip );
		$subnet_long = ip2long( $subnet );
		$mask        = ( -1 << ( 32 - $bits ) ) & 0xFFFFFFFF;

		return ( $ip_long & $mask ) === ( $subnet_long & $mask );
	}

	if ( filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6 ) && filter_var( $subnet, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6 ) ) {
		$ip_bin     = inet_pton( $ip );
		$subnet_bin = inet_pton( $subnet );

		if ( false === $ip_bin || false === $subnet_bin ) {
			return false;
		}

		$bytes = (int) floor( $bits / 8 );
		$rem   = $bits % 8;

		for ( $i = 0; $i < $bytes; $i++ ) {
			if ( $ip_bin[ $i ] !== $subnet_bin[ $i ] ) {
				return false;
			}
		}

		if ( $rem > 0 && $bytes < 16 ) {
			$mask = 0xFF << ( 8 - $rem );

			if ( ( ord( $ip_bin[ $bytes ] ) & $mask ) !== ( ord( $subnet_bin[ $bytes ] ) & $mask ) ) {
				return false;
			}
		}

		return true;
	}

	return false;
}