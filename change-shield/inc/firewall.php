<?php
/**
 * The endpoint web application firewall.
 *
 * Reads every request that reaches WordPress, checks it against a set of
 * rules, and blocks or logs it. Runs in learning mode until the desk turns
 * it on.
 *
 * @package ChangeShield
 */

declare( strict_types = 1 );

namespace ChangeShield;

defined( 'ABSPATH' ) || exit;

/**
 * The rules of the firewall: a list of regular expressions and a name.
 *
 * @return array<int, array{name: string, pattern: string}>
 */
function firewall_rules(): array {
	return array(
		array( 'name' => 'sql-injection', 'pattern' => '/(\bunion\b.*\bselect\b|\bselect\b.*\bfrom\b.*\bwhere\b|sleep\s*\(\s*\d|benchmark\s*\(|information_schema|xp_cmdshell|load_file\s*\()/i' ),
		array( 'name' => 'xss', 'pattern' => '/<script\b|javascript:|on(load|error|click|mouseover)\s*=|<iframe\b|<svg\b.*onload/i' ),
		array( 'name' => 'lfi', 'pattern' => '/\.\.\/|\.\.\\\\|%2e%2e%2f|\/etc\/passwd|\/proc\/self|php:\/\/(input|filter|expect)/i' ),
		array( 'name' => 'rfi', 'pattern' => '/(https?|ftp):\/\/[^\s]*\.(php|txt|jpg)/i' ),
		array( 'name' => 'command-injection', 'pattern' => '/[;&|`]\s*(cat|ls|id|whoami|wget|curl|bash|sh|nc|python|perl)\b/i' ),
		array( 'name' => 'path-traversal', 'pattern' => '/%00|%0a|%0d|\.%00/' ),
		array( 'name' => 'xml-attack', 'pattern' => '/<!ENTITY|<!DOCTYPE.*ENTITY/i' ),
	);
}

/**
 * Collect the parts of the request that a rule may read.
 *
 * @return string
 */
function firewall_payload(): string {
	$parts = array();

	if ( isset( $_SERVER['REQUEST_URI'] ) ) {
		$parts[] = (string) wp_unslash( $_SERVER['REQUEST_URI'] );
	}

	if ( isset( $_SERVER['QUERY_STRING'] ) ) {
		$parts[] = (string) wp_unslash( $_SERVER['QUERY_STRING'] );
	}

	if ( isset( $_SERVER['HTTP_USER_AGENT'] ) ) {
		$parts[] = (string) wp_unslash( $_SERVER['HTTP_USER_AGENT'] );
	}

	if ( isset( $_SERVER['HTTP_REFERER'] ) ) {
		$parts[] = (string) wp_unslash( $_SERVER['HTTP_REFERER'] );
	}

	$globals = array( $_GET, $_POST, $_COOKIE );

	foreach ( $globals as $arr ) {
		if ( is_array( $arr ) ) {
			$parts[] = wp_json_encode( $arr );
		}
	}

	return implode( "\n", $parts );
}

/**
 * Run the firewall on the current request.
 */
function firewall_run(): void {
	$ip = client_ip();

	if ( '' === $ip ) {
		return;
	}

	// Blocked IP check first.
	if ( is_blocked( $ip ) ) {
		firewall_block( $ip, 'ip-blocklist' );
	}

	$set = shield_option();
	$mode = $set['firewall_mode'];

	if ( 'disabled' === $mode ) {
		return;
	}

	// Country blocking.
	if ( '1' === $set['country_block'] && ! empty( $set['country_list'] ) ) {
		$country = country_of( $ip );

		if ( '' !== $country && in_array( $country, $set['country_list'], true ) ) {
			if ( 'login' === $set['country_mode'] && ! is_login_request() ) {
				// allow
			} else {
				firewall_block( $ip, 'country-block', $country );
			}
		}
	}

	// Rate limiting.
	ratelimit_check( $ip );

	$payload = firewall_payload();
	$matched = '';

	foreach ( firewall_rules() as $rule ) {
		if ( preg_match( $rule['pattern'], $payload ) ) {
			$matched = $rule['name'];
			break;
		}
	}

	if ( '' === $matched ) {
		return;
	}

	if ( 'learning' === $mode ) {
		audit_log( 'firewall_learning', 0, $ip, 'rule=' . $matched );
		return;
	}

	// enabled
	firewall_block( $ip, 'firewall:' . $matched );
}

/**
 * Block the current request.
 *
 * @param string $ip     The address.
 * @param string $reason Why.
 * @param string $extra  Extra detail.
 */
function firewall_block( string $ip, string $reason, string $extra = '' ): void {
	audit_log( 'firewall_block', 0, $ip, $reason . ( '' !== $extra ? ' ' . $extra : '' ) );

	if ( '1' === shield_option()['alert_on_block'] ) {
		alerts_send( 'block', $ip . ' ' . $reason );
	}

	// Temporary block for repeat offenders is handled by brute force; here just deny.
	status_header( 403 );
	header( 'Content-Type: text/html; charset=utf-8' );
	echo '<!DOCTYPE html><html><head><title>403</title></head><body><h1>Forbidden</h1><p>Your request was blocked.</p></body></html>';
	exit;
}

/**
 * Is this request a login request?
 */
function is_login_request(): bool {
	$uri = isset( $_SERVER['REQUEST_URI'] ) ? (string) wp_unslash( $_SERVER['REQUEST_URI'] ) : '';

	return false !== strpos( $uri, 'wp-login.php' ) || false !== strpos( $uri, 'wp-admin' );
}

/**
 * Country of an address. Uses a free, keyless lookup with a short cache.
 *
 * @param string $ip An address.
 */
function country_of( string $ip ): string {
	$cache = get_transient( 'shield_country_' . md5( $ip ) );

	if ( is_string( $cache ) ) {
		return $cache;
	}

	$url = 'http://ip-api.com/json/' . rawurlencode( $ip ) . '?fields=countryCode';
	$res = wp_remote_get( $url, array( 'timeout' => 3 ) );

	if ( is_wp_error( $res ) ) {
		return '';
	}

	$body = json_decode( (string) wp_remote_retrieve_body( $res ), true );

	if ( is_array( $body ) && isset( $body['countryCode'] ) ) {
		$code = sanitize_text_field( (string) $body['countryCode'] );
		set_transient( 'shield_country_' . md5( $ip ), $code, DAY_IN_SECONDS );

		return $code;
	}

	return '';
}

/**
 * Is the address blocked?
 *
 * @param string $ip An address.
 */
function is_blocked( string $ip ): bool {
	global $wpdb;

	$table = $wpdb->prefix . TABLE_BLOCKS;
	$now   = current_time( 'mysql' );

	$rows = $wpdb->get_results( $wpdb->prepare(
		"SELECT ip, reason FROM {$table} WHERE (expires = '0000-00-00 00:00:00' OR expires > %s)",
		$now
	) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared

	foreach ( (array) $rows as $row ) {
		if ( ip_in_range( $ip, (string) $row->ip ) ) {
			return true;
		}
	}

	// Manual list from settings is stored in the same table; nothing extra.

	return false;
}

/**
 * Block an address, permanently or for a while.
 *
 * @param string $ip         An address or range.
 * @param string $reason     Why.
 * @param bool   $permanent  For good.
 * @param int    $seconds    How long.
 */
function block_ip( string $ip, string $reason, bool $permanent = false, int $seconds = 0 ): void {
	global $wpdb;

	$table = $wpdb->prefix . TABLE_BLOCKS;
	$expires = '0000-00-00 00:00:00';

	if ( ! $permanent && $seconds > 0 ) {
		$expires = gmdate( 'Y-m-d H:i:s', time() + $seconds );
	}

	$wpdb->insert(
		$table,
		array(
			'ip'        => $ip,
			'reason'    => $reason,
			'permanent' => $permanent ? 1 : 0,
			'created'   => current_time( 'mysql' ),
			'expires'   => $expires,
		),
		array( '%s', '%s', '%d', '%s', '%s' )
	);

	audit_log( 'block_add', get_current_user_id(), client_ip(), $ip . ' ' . $reason );

	if ( function_exists( __NAMESPACE__ . '\\waf_export_blocklist' ) ) {
		waf_export_blocklist();
	}
}

/**
 * Remove a block.
 *
 * @param int $id Row id.
 */
function unblock_ip( int $id ): void {
	global $wpdb;

	$table = $wpdb->prefix . TABLE_BLOCKS;
	$wpdb->delete( $table, array( 'id' => $id ), array( '%d' ) );
	audit_log( 'block_remove', get_current_user_id(), client_ip(), (string) $id );

	if ( function_exists( __NAMESPACE__ . '\\waf_export_blocklist' ) ) {
		waf_export_blocklist();
	}
}

/**
 * List the blocked addresses.
 *
 * @return array<int, object>
 */
function list_blocks(): array {
	global $wpdb;

	$table = $wpdb->prefix . TABLE_BLOCKS;

	return (array) $wpdb->get_results( "SELECT * FROM {$table} ORDER BY id DESC LIMIT 200" ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
}

// Run early.
add_action( 'plugins_loaded', __NAMESPACE__ . '\\firewall_run', 1 );