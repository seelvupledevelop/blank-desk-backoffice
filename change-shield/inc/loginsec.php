<?php
/**
 * Login security: two-factor authentication, CAPTCHA, breached-password
 * check and strong passwords.
 *
 * @package ChangeShield
 */

declare( strict_types = 1 );

namespace ChangeShield;

defined( 'ABSPATH' ) || exit;

/**
 * Base32 decode, for the TOTP secret.
 *
 * @param string $secret Base32.
 * @return string
 */
function base32_decode( string $secret ): string {
	$map = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
	$secret = strtoupper( preg_replace( '/[^A-Z2-7]/', '', $secret ) );
	$bits = '';

	foreach ( str_split( $secret ) as $char ) {
		$pos = strpos( $map, $char );

		if ( false === $pos ) {
			continue;
		}

		$bits .= str_pad( decbin( $pos ), 5, '0', STR_PAD_LEFT );
	}

	$out = '';

	for ( $i = 0; $i + 8 <= strlen( $bits ); $i += 8 ) {
		$out .= chr( bindec( substr( $bits, $i, 8 ) ) );
	}

	return $out;
}

/**
 * Make a new TOTP secret.
 */
function totp_secret(): string {
	$chars = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
	$out = '';

	for ( $i = 0; $i < 32; $i++ ) {
		$out .= $chars[ random_int( 0, 31 ) ];
	}

	return $out;
}

/**
 * The TOTP code for one moment.
 *
 * @param string $secret Base32 secret.
 * @param int    $time   Unix time.
 */
function totp_code( string $secret, int $time = 0 ): string {
	if ( 0 === $time ) {
		$time = time();
	}

	$counter = (int) floor( $time / 30 );
	$key = base32_decode( $secret );
	$bin = pack( 'N*', 0 ) . pack( 'N*', $counter );
	$hash = hash_hmac( 'sha1', $bin, $key, true );
	$offset = ord( $hash[19] ) & 0x0F;
	$code = ( ( ord( $hash[ $offset ] ) & 0x7F ) << 24 )
		| ( ( ord( $hash[ $offset + 1 ] ) & 0xFF ) << 16 )
		| ( ( ord( $hash[ $offset + 2 ] ) & 0xFF ) << 8 )
		| ( ord( $hash[ $offset + 3 ] ) & 0xFF );

	return str_pad( (string) ( $code % 1000000 ), 6, '0', STR_PAD_LEFT );
}

/**
 * Check a TOTP code.
 *
 * @param string $secret Base32 secret.
 * @param string $code   The code typed.
 */
function totp_verify( string $secret, string $code ): bool {
	$code = preg_replace( '/\s+/', '', $code );

	for ( $i = -1; $i <= 1; $i++ ) {
		if ( hash_equals( totp_code( $secret, time() + $i * 30 ), $code ) ) {
			return true;
		}
	}

	return false;
}

/**
 * Store the 2FA secret of a user.
 *
 * @param int    $user_id User id.
 * @param string $secret  Secret.
 */
function totp_store( int $user_id, string $secret ): void {
	update_user_meta( $user_id, 'shield_2fa_secret', $secret );
	update_user_meta( $user_id, 'shield_2fa_on', '1' );
}

/**
 * Remove the 2FA of a user.
 *
 * @param int $user_id User id.
 */
function totp_remove( int $user_id ): void {
	delete_user_meta( $user_id, 'shield_2fa_secret' );
	delete_user_meta( $user_id, 'shield_2fa_on' );
}

/**
 * Does the user have 2FA on?
 *
 * @param int $user_id User id.
 */
function totp_enabled( int $user_id ): bool {
	return '1' === (string) get_user_meta( $user_id, 'shield_2fa_on', true );
}

/**
 * The secret of a user.
 *
 * @param int $user_id User id.
 */
function totp_get_secret( int $user_id ): string {
	return (string) get_user_meta( $user_id, 'shield_2fa_secret', true );
}

/**
 * Add a 2FA field to the login form.
 */
function login_form_2fa(): void {
	if ( '1' !== shield_option()['login_2fa'] ) {
		return;
	}

	echo '<p><label for="shield_2fa_code">' . esc_html( desk_t( '2FA kód', '2FA code' ) ) . '<br>'
		. '<input type="text" name="shield_2fa_code" id="shield_2fa_code" class="input" value="" size="20" autocomplete="one-time-code"></label></p>';
}
add_action( 'login_form', __NAMESPACE__ . '\\login_form_2fa' );

/**
 * Check the 2FA code on login.
 *
 * @param \WP_User|\WP_Error|null $user     The user.
 * @param string                 $username  The name.
 * @param string                 $password The password.
 * @return \WP_User|\WP_Error|null
 */
function check_2fa( $user, string $username, string $password ) {
	if ( ! $user instanceof \WP_User ) {
		return $user;
	}

	if ( '1' !== shield_option()['login_2fa'] ) {
		return $user;
	}

	if ( ! totp_enabled( (int) $user->ID ) ) {
		return $user;
	}

	$code = isset( $_POST['shield_2fa_code'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['shield_2fa_code'] ) ) : '';

	if ( '' === $code || ! totp_verify( totp_get_secret( (int) $user->ID ), $code ) ) {
		return new \WP_Error( 'shield_2fa', desk_t( 'A 2FA kód nem jó.', 'The 2FA code is wrong.' ) );
	}

	return $user;
}
add_filter( 'authenticate', __NAMESPACE__ . '\\check_2fa', 40, 3 );

/**
 * Verify the CAPTCHA on login.
 *
 * @param \WP_User|\WP_Error|null $user     The user.
 * @param string                 $username  The name.
 * @param string                 $password The password.
 * @return \WP_User|\WP_Error|null
 */
function check_captcha( $user, string $username, string $password ) {
	$set = shield_option();

	if ( '1' !== $set['login_captcha'] ) {
		return $user;
	}

	if ( '' === $set['captcha_secret'] ) {
		return $user;
	}

	$token = isset( $_POST['g-recaptcha-response'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['g-recaptcha-response'] ) ) : '';

	if ( '' === $token ) {
		return new \WP_Error( 'shield_captcha', desk_t( 'A CAPTCHA hiányzik.', 'The CAPTCHA is missing.' ) );
	}

	$res = wp_remote_post( 'https://www.google.com/recaptcha/api/siteverify', array(
		'body' => array(
			'secret'   => $set['captcha_secret'],
			'response' => $token,
			'remoteip' => client_ip(),
		),
	) );

	if ( is_wp_error( $res ) ) {
		return $user;
	}

	$body = json_decode( (string) wp_remote_retrieve_body( $res ), true );

	if ( ! is_array( $body ) || empty( $body['success'] ) ) {
		return new \WP_Error( 'shield_captcha', desk_t( 'A CAPTCHA nem jó.', 'The CAPTCHA is wrong.' ) );
	}

	return $user;
}
add_filter( 'authenticate', __NAMESPACE__ . '\\check_captcha', 35, 3 );

/**
 * Add the CAPTCHA script to the login form.
 */
function login_form_captcha(): void {
	$set = shield_option();

	if ( '1' !== $set['login_captcha'] || '' === $set['captcha_site'] ) {
		return;
	}

	echo '<div class="g-recaptcha" data-sitekey="' . esc_attr( $set['captcha_site'] ) . '"></div>'
		. '<script src="https://www.google.com/recaptcha/api.js" async defer></script>';
}
add_action( 'login_form', __NAMESPACE__ . '\\login_form_captcha' );

/**
 * Check a password against the HIBP breached list (k-anonymity).
 *
 * @param string $password The password.
 * @return bool True if breached.
 */
function password_breached( string $password ): bool {
	$sha = strtoupper( sha1( $password ) );
	$prefix = substr( $sha, 0, 5 );
	$suffix = substr( $sha, 5 );

	$res = wp_remote_get( 'https://api.pwnedpasswords.com/range/' . $prefix, array( 'timeout' => 5 ) );

	if ( is_wp_error( $res ) ) {
		return false;
	}

	$body = (string) wp_remote_retrieve_body( $res );

	foreach ( explode( "\n", $body ) as $line ) {
		$parts = explode( ':', $line );

		if ( isset( $parts[0] ) && strtoupper( trim( $parts[0] ) ) === $suffix ) {
			return true;
		}
	}

	return false;
}

/**
 * Enforce strong passwords and block breached ones.
 *
 * @param \WP_Error $errors   The errors.
 * @param bool      $update   Update.
 * @param \WP_User  $user     The user.
 */
function enforce_password( \WP_Error $errors, bool $update, \WP_User $user ): void {
	$set = shield_option();

	if ( '1' !== $set['login_strong'] && '1' !== $set['login_breach'] ) {
		return;
	}

	$pass = isset( $_POST['pass1'] ) ? (string) wp_unslash( $_POST['pass1'] ) : '';

	if ( '' === $pass ) {
		return;
	}

	if ( '1' === $set['login_strong'] ) {
		if ( strlen( $pass ) < 12 ) {
			$errors->add( 'shield_weak', desk_t( 'A jelszó legyen legalább 12 betű.', 'The password must be at least 12 characters.' ) );
		}

		if ( ! preg_match( '/[A-Z]/', $pass ) || ! preg_match( '/[a-z]/', $pass ) || ! preg_match( '/[0-9]/', $pass ) ) {
			$errors->add( 'shield_weak', desk_t( 'A jelszó nagy, kis betűt és számot is tartalmazzon.', 'The password must contain upper, lower and a number.' ) );
		}
	}

	if ( '1' === $set['login_breach'] && password_breached( $pass ) ) {
		$errors->add( 'shield_breached', desk_t( 'Ez a jelszó szerepel egy ismert szivárgásban. Válassz másikat.', 'This password appears in a known breach. Choose another.' ) );
	}
}
add_action( 'user_profile_update_errors', __NAMESPACE__ . '\\enforce_password', 10, 3 );