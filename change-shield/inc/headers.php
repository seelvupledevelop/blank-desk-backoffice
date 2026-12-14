<?php
/**
 * Security headers: CSP, HSTS, X-Frame-Options, X-Content-Type-Options,
 * Referrer-Policy, Permissions-Policy.
 *
 * @package ChangeShield
 */

declare( strict_types = 1 );

namespace ChangeShield;

defined( 'ABSPATH' ) || exit;

/**
 * Send the security headers on every request.
 */
function headers_send(): void {
	if ( headers_sent() ) {
		return;
	}

	$set = shield_option();

	if ( ( $set['headers_enabled'] ?? '0' ) !== '1' ) {
		return;
	}

	// X-Content-Type-Options.
	if ( ( $set['headers_xcto'] ?? '0' ) === '1' ) {
		header( 'X-Content-Type-Options: nosniff' );
	}

	// X-Frame-Options.
	$xfo = (string) ( $set['headers_xfo'] ?? '' );
	if ( '' !== $xfo ) {
		header( 'X-Frame-Options: ' . $xfo );
	}

	// Referrer-Policy.
	$ref = (string) ( $set['headers_referrer'] ?? '' );
	if ( '' !== $ref ) {
		header( 'Referrer-Policy: ' . $ref );
	}

	// Permissions-Policy.
	$perm = (string) ( $set['headers_permissions'] ?? '' );
	if ( '' !== $perm ) {
		header( 'Permissions-Policy: ' . $perm );
	}

	// Content-Security-Policy.
	if ( ( $set['headers_csp_on'] ?? '0' ) === '1' ) {
		$csp = (string) ( $set['headers_csp'] ?? '' );
		if ( '' !== $csp ) {
			header( 'Content-Security-Policy: ' . $csp );
		}
	}

	// HSTS (only over HTTPS).
	if ( ( $set['headers_hsts'] ?? '0' ) === '1' && is_ssl() ) {
		$maxage = (int) ( $set['headers_hsts_maxage'] ?? 31536000 );
		$parts  = array( 'max-age=' . $maxage );
		if ( ( $set['headers_hsts_subdomains'] ?? '0' ) === '1' ) {
			$parts[] = 'includeSubDomains';
		}
		if ( ( $set['headers_hsts_preload'] ?? '0' ) === '1' ) {
			$parts[] = 'preload';
		}
		header( 'Strict-Transport-Security: ' . implode( '; ', $parts ) );
	}
}
add_action( 'send_headers', __NAMESPACE__ . '\\headers_send' );

/**
 * Save the header settings.
 *
 * @param array<string, mixed> $raw What came from the screen.
 */
function headers_save( array $raw ): void {
	$old = shield_option();

	$xfo = isset( $raw['headers_xfo'] ) ? sanitize_text_field( (string) $raw['headers_xfo'] ) : $old['headers_xfo'];
	$ref = isset( $raw['headers_referrer'] ) ? sanitize_text_field( (string) $raw['headers_referrer'] ) : $old['headers_referrer'];
	$perm = isset( $raw['headers_permissions'] ) ? sanitize_text_field( (string) $raw['headers_permissions'] ) : $old['headers_permissions'];
	$csp = isset( $raw['headers_csp'] ) ? sanitize_text_field( (string) $raw['headers_csp'] ) : $old['headers_csp'];

	$merged = array_merge( $old, array(
		'headers_enabled'        => array_key_exists( 'headers_enabled', $raw ) ? ( ! empty( $raw['headers_enabled'] ) ? '1' : '0' ) : $old['headers_enabled'],
		'headers_xcto'           => array_key_exists( 'headers_xcto', $raw ) ? ( ! empty( $raw['headers_xcto'] ) ? '1' : '0' ) : $old['headers_xcto'],
		'headers_xfo'            => in_array( $xfo, array( '', 'DENY', 'SAMEORIGIN' ), true ) ? $xfo : $old['headers_xfo'],
		'headers_referrer'       => $ref,
		'headers_permissions'    => $perm,
		'headers_csp_on'         => array_key_exists( 'headers_csp_on', $raw ) ? ( ! empty( $raw['headers_csp_on'] ) ? '1' : '0' ) : $old['headers_csp_on'],
		'headers_csp'            => $csp,
		'headers_hsts'           => array_key_exists( 'headers_hsts', $raw ) ? ( ! empty( $raw['headers_hsts'] ) ? '1' : '0' ) : $old['headers_hsts'],
		'headers_hsts_maxage'    => max( 0, (int) ( $raw['headers_hsts_maxage'] ?? $old['headers_hsts_maxage'] ) ),
		'headers_hsts_subdomains' => array_key_exists( 'headers_hsts_subdomains', $raw ) ? ( ! empty( $raw['headers_hsts_subdomains'] ) ? '1' : '0' ) : $old['headers_hsts_subdomains'],
		'headers_hsts_preload'   => array_key_exists( 'headers_hsts_preload', $raw ) ? ( ! empty( $raw['headers_hsts_preload'] ) ? '1' : '0' ) : $old['headers_hsts_preload'],
	) );

	update_option( OPTION, $merged, false );
}

/**
 * Headers screen.
 */
function screen_headers(): void {
	$set = shield_option();

	if ( isset( $_POST['shield_headers_save'] ) && check_admin_referer( 'shield_headers_save' ) ) {
		headers_save( $_POST );
		$set = shield_option();
		echo '<div class="notice notice-success"><p>' . esc_html( desk_t( 'Mentve.', 'Saved.' ) ) . '</p></div>';
	}

	echo '<div class="wrap"><h1>' . esc_html( desk_t( 'Fejlécek', 'Security headers' ) ) . '</h1>';
	echo '<form method="post">';
	wp_nonce_field( 'shield_headers_save' );

	echo '<table class="form-table" role="presentation">';

	echo '<tr><th>' . esc_html( desk_t( 'Be', 'On' ) ) . '</th><td><label><input type="checkbox" name="headers_enabled" value="1"' . checked( $set['headers_enabled'], '1', false ) . '> ' . esc_html( desk_t( 'Fejlécek küldése', 'Send headers' ) ) . '</label></td></tr>';

	echo '<tr><th>X-Content-Type-Options</th><td><label><input type="checkbox" name="headers_xcto" value="1"' . checked( $set['headers_xcto'], '1', false ) . '> nosniff</label></td></tr>';

	echo '<tr><th>X-Frame-Options</th><td>';
	echo '<select name="headers_xfo">';
	foreach ( array( '', 'DENY', 'SAMEORIGIN' ) as $m ) {
		echo '<option value="' . esc_attr( $m ) . '"' . selected( $set['headers_xfo'], $m, false ) . '>' . ( '' === $m ? esc_html( desk_t( 'Ki', 'Off' ) ) : esc_html( $m ) ) . '</option>';
	}
	echo '</select></td></tr>';

	echo '<tr><th>Referrer-Policy</th><td><input class="regular-text" name="headers_referrer" value="' . esc_attr( (string) $set['headers_referrer'] ) . '"></td></tr>';

	echo '<tr><th>Permissions-Policy</th><td><input class="regular-text" name="headers_permissions" value="' . esc_attr( (string) $set['headers_permissions'] ) . '"></td></tr>';

	echo '<tr><th>Content-Security-Policy</th><td>';
	echo '<label><input type="checkbox" name="headers_csp_on" value="1"' . checked( $set['headers_csp_on'], '1', false ) . '> ' . esc_html( desk_t( 'Be', 'On' ) ) . '</label><br>';
	echo '<textarea name="headers_csp" rows="4" cols="60" class="large-text">' . esc_textarea( (string) $set['headers_csp'] ) . '</textarea>';
	echo '</td></tr>';

	echo '<tr><th>Strict-Transport-Security (HSTS)</th><td>';
	echo '<label><input type="checkbox" name="headers_hsts" value="1"' . checked( $set['headers_hsts'], '1', false ) . '> ' . esc_html( desk_t( 'Be (csak HTTPS)', 'On (HTTPS only)' ) ) . '</label><br>';
	echo '<label>' . esc_html( desk_t( 'Max kor (mp)', 'Max age (s)' ) ) . ' <input type="number" name="headers_hsts_maxage" value="' . esc_attr( (string) $set['headers_hsts_maxage'] ) . '" class="small-text"></label><br>';
	echo '<label><input type="checkbox" name="headers_hsts_subdomains" value="1"' . checked( $set['headers_hsts_subdomains'], '1', false ) . '> includeSubDomains</label><br>';
	echo '<label><input type="checkbox" name="headers_hsts_preload" value="1"' . checked( $set['headers_hsts_preload'], '1', false ) . '> preload</label>';
	echo '</td></tr>';

	echo '</table>';

	echo '<p><button type="submit" name="shield_headers_save" value="1" class="button button-primary">' . esc_html( desk_t( 'Mentés', 'Save' ) ) . '</button></p>';
	echo '</form></div>';
}