<?php
/**
 * Change Shield — early firewall loader.
 *
 * This file is meant to be loaded before WordPress, through PHP's
 * auto_prepend_file setting (see .user.ini / .htaccess). It inspects the
 * raw request and blocks malicious traffic before WordPress and any plugin
 * runs. It does not need WordPress or the database.
 *
 * @package ChangeShield
 */

// Guard: never run twice.
if ( defined( 'CHANGE_SHIELD_WAF_LOADED' ) ) {
	return;
}
define( 'CHANGE_SHIELD_WAF_LOADED', true );

/**
 * The client address, without WordPress.
 */
function shield_waf_ip(): string {
	$keys = array( 'HTTP_CF_CONNECTING_IP', 'HTTP_X_FORWARDED_FOR', 'HTTP_X_REAL_IP', 'REMOTE_ADDR' );

	foreach ( $keys as $key ) {
		if ( ! empty( $_SERVER[ $key ] ) ) {
			$raw = (string) $_SERVER[ $key ];
			$ip  = trim( explode( ',', $raw )[0] );

			if ( filter_var( $ip, FILTER_VALIDATE_IP ) ) {
				return $ip;
			}
		}
	}

	return '';
}

/**
 * Send a 403 and stop.
 *
 * @param string $reason Why.
 */
function shield_waf_block( string $reason ): void {
	if ( ! headers_sent() ) {
		http_response_code( 403 );
		header( 'Content-Type: text/html; charset=utf-8' );
	}

	echo '<!DOCTYPE html><html><head><title>403</title></head><body><h1>Forbidden</h1><p>Your request was blocked.</p></body></html>';
	exit;
}

/**
 * Is an address in a range?
 *
 * @param string $ip    An address.
 * @param string $range An address or a CIDR range.
 */
function shield_waf_in_range( string $ip, string $range ): bool {
	$range = trim( $range );

	if ( '' === $range ) {
		return false;
	}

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

	return false;
}

// --- IP blocklist from the flat file maintained by the plugin ---
$waf_ip = shield_waf_ip();
$blocklist_file = ( isset( $_SERVER['DOCUMENT_ROOT'] ) ? rtrim( (string) $_SERVER['DOCUMENT_ROOT'], '/' ) : '' ) . '/wp-content/change-shield-blocks.txt';

if ( '' !== $waf_ip && is_readable( $blocklist_file ) ) {
	$lines = file( $blocklist_file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES );

	if ( is_array( $lines ) ) {
		foreach ( $lines as $line ) {
			$line = trim( $line );

			if ( '' === $line || '#' === $line[0] ) {
				continue;
			}

			if ( shield_waf_in_range( $waf_ip, $line ) ) {
				shield_waf_block( 'ip-blocklist' );
			}
		}
	}
}

// --- Pattern rules on the raw request ---
$parts = array();

if ( isset( $_SERVER['REQUEST_URI'] ) ) {
	$parts[] = (string) $_SERVER['REQUEST_URI'];
}

if ( isset( $_SERVER['QUERY_STRING'] ) ) {
	$parts[] = (string) $_SERVER['QUERY_STRING'];
}

if ( isset( $_SERVER['HTTP_USER_AGENT'] ) ) {
	$parts[] = (string) $_SERVER['HTTP_USER_AGENT'];
}

if ( isset( $_SERVER['HTTP_REFERER'] ) ) {
	$parts[] = (string) $_SERVER['HTTP_REFERER'];
}

$globals = array( $_GET, $_POST, $_COOKIE );

foreach ( $globals as $arr ) {
	if ( is_array( $arr ) ) {
		$encoded = json_encode( $arr );

		if ( is_string( $encoded ) ) {
			$parts[] = $encoded;
		}
	}
}

$payload = implode( "\n", $parts );

$rules = array(
	'/(\bunion\b.*\bselect\b|\bselect\b.*\bfrom\b.*\bwhere\b|sleep\s*\(\s*\d|benchmark\s*\(|information_schema|xp_cmdshell|load_file\s*\()/i',
	'/<script\b|javascript:|on(load|error|click|mouseover)\s*=|<iframe\b|<svg\b.*onload/i',
	'/\.\.\/|\.\.\\\\|%2e%2e%2f|\/etc\/passwd|\/proc\/self|php:\/\/(input|filter|expect)/i',
	'/[;&|`]\s*(cat|ls|id|whoami|wget|curl|bash|sh|nc|python|perl)\b/i',
	'/<!ENTITY|<!DOCTYPE.*ENTITY/i',
);

foreach ( $rules as $pattern ) {
	if ( preg_match( $pattern, $payload ) ) {
		shield_waf_block( 'waf-rule' );
	}
}