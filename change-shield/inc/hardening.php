<?php
/**
 * Hardening toggles: disable file editor, hide WP version, block user
 * enumeration, block PHP execution in uploads.
 *
 * @package ChangeShield
 */

declare( strict_types = 1 );

namespace ChangeShield;

defined( 'ABSPATH' ) || exit;

/**
 * Apply the hardening rules that depend on settings.
 */
function hardening_apply(): void {
	$set = shield_option();

	// Disable the file editor by removing the relevant capabilities.
	if ( ( $set['hardening_file_editor'] ?? '0' ) === '1' ) {
		add_filter(
			'user_has_cap',
			static function ( array $caps ): array {
				unset( $caps['edit_themes'], $caps['edit_plugins'], $caps['edit_files'] );
				return $caps;
			},
			10,
			1
		);
	}

	// Hide the WordPress version.
	if ( ( $set['hardening_hide_version'] ?? '0' ) === '1' ) {
		remove_action( 'wp_head', 'wp_generator' );
		add_filter( 'the_generator', '__return_empty_string' );
		add_filter(
			'script_loader_src',
			static function ( string $src ): string {
				return remove_query_arg( 'ver', $src );
			}
		);
		add_filter(
			'style_loader_src',
			static function ( string $src ): string {
				return remove_query_arg( 'ver', $src );
			}
		);
	}

	// Block user enumeration.
	if ( ( $set['hardening_user_enum'] ?? '0' ) === '1' ) {
		// Block ?author=N on the front end for non-privileged visitors.
		add_action(
			'template_redirect',
			static function (): void {
				if ( is_admin() ) {
					return;
				}
				if ( isset( $_GET['author'] ) && ! current_user_can( 'list_users' ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
					wp_safe_redirect( home_url( '/' ), 301 );
					exit;
				}
			},
			1
		);

		// Remove the users REST endpoints for non-privileged visitors.
		add_filter(
			'rest_endpoints',
			static function ( array $endpoints ): array {
				if ( is_user_logged_in() && current_user_can( 'list_users' ) ) {
					return $endpoints;
				}
				foreach ( array_keys( $endpoints ) as $route ) {
					if ( 0 === strpos( $route, '/wp/v2/users' ) ) {
						unset( $endpoints[ $route ] );
					}
				}
				return $endpoints;
			}
		);
	}

	// Block PHP execution in uploads (runtime guard).
	if ( ( $set['hardening_php_uploads'] ?? '0' ) === '1' ) {
		add_action(
			'init',
			static function (): void {
				$uri = isset( $_SERVER['REQUEST_URI'] ) ? (string) wp_unslash( $_SERVER['REQUEST_URI'] ) : '';
				$upload = wp_upload_dir();
				$base   = isset( $upload['baseurl'] ) ? (string) $upload['baseurl'] : '';
				$path   = parse_url( $uri, PHP_URL_PATH );
				$path   = is_string( $path ) ? $path : '';

				if ( '' !== $base && false !== strpos( $uri, '/uploads/' ) && preg_match( '/\.php(\?|$)/i', $path ) ) {
					status_header( 403 );
					exit;
				}
			},
			1
		);

		// Write an .htaccess file in the uploads folder.
		hardening_uploads_htaccess( true );
	} else {
		hardening_uploads_htaccess( false );
	}
}
add_action( 'plugins_loaded', __NAMESPACE__ . '\\hardening_apply', 20 );

/**
 * Write or remove the uploads .htaccess guard.
 */
function hardening_uploads_htaccess( bool $on ): void {
	$upload = wp_upload_dir();
	$dir    = isset( $upload['basedir'] ) ? (string) $upload['basedir'] : '';

	if ( '' === $dir || ! is_dir( $dir ) ) {
		return;
	}

	$file = $dir . '/.htaccess';

	if ( $on ) {
		$content = "<FilesMatch \"\\.php$\">\n  Require all denied\n</FilesMatch>\n";
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		@file_put_contents( $file, $content, LOCK_EX );
	} else {
		if ( file_exists( $file ) ) {
			$existing = (string) @file_get_contents( $file );
			if ( false !== strpos( $existing, 'Require all denied' ) ) {
				@unlink( $file );
			}
		}
	}
}

/**
 * Save the hardening settings.
 *
 * @param array<string, mixed> $raw What came from the screen.
 */
function hardening_save( array $raw ): void {
	$old = shield_option();

	$merged = array_merge( $old, array(
		'hardening_file_editor'  => array_key_exists( 'hardening_file_editor', $raw ) ? ( ! empty( $raw['hardening_file_editor'] ) ? '1' : '0' ) : $old['hardening_file_editor'],
		'hardening_hide_version' => array_key_exists( 'hardening_hide_version', $raw ) ? ( ! empty( $raw['hardening_hide_version'] ) ? '1' : '0' ) : $old['hardening_hide_version'],
		'hardening_user_enum'    => array_key_exists( 'hardening_user_enum', $raw ) ? ( ! empty( $raw['hardening_user_enum'] ) ? '1' : '0' ) : $old['hardening_user_enum'],
		'hardening_php_uploads'  => array_key_exists( 'hardening_php_uploads', $raw ) ? ( ! empty( $raw['hardening_php_uploads'] ) ? '1' : '0' ) : $old['hardening_php_uploads'],
	) );

	update_option( OPTION, $merged, false );

	// Re-apply immediately.
	hardening_apply();
}

/**
 * Hardening screen.
 */
function screen_hardening(): void {
	$set = shield_option();

	if ( isset( $_POST['shield_hardening_save'] ) && check_admin_referer( 'shield_hardening_save' ) ) {
		hardening_save( $_POST );
		$set = shield_option();
		echo '<div class="notice notice-success"><p>' . esc_html( desk_t( 'Mentve.', 'Saved.' ) ) . '</p></div>';
	}

	echo '<div class="wrap"><h1>' . esc_html( desk_t( 'Megerősítés', 'Hardening' ) ) . '</h1>';
	echo '<form method="post">';
	wp_nonce_field( 'shield_hardening_save' );

	echo '<table class="form-table" role="presentation">';

	echo '<tr><th>' . esc_html( desk_t( 'Fájlszerkesztő kikapcsolása', 'Disable file editor' ) ) . '</th><td><label><input type="checkbox" name="hardening_file_editor" value="1"' . checked( $set['hardening_file_editor'], '1', false ) . '> ' . esc_html( desk_t( 'Be', 'On' ) ) . '</label></td></tr>';

	echo '<tr><th>' . esc_html( desk_t( 'WP verzió elrejtése', 'Hide WP version' ) ) . '</th><td><label><input type="checkbox" name="hardening_hide_version" value="1"' . checked( $set['hardening_hide_version'], '1', false ) . '> ' . esc_html( desk_t( 'Be', 'On' ) ) . '</label></td></tr>';

	echo '<tr><th>' . esc_html( desk_t( 'Felhasználó-felderítés blokkolása', 'Block user enumeration' ) ) . '</th><td><label><input type="checkbox" name="hardening_user_enum" value="1"' . checked( $set['hardening_user_enum'], '1', false ) . '> ' . esc_html( desk_t( 'Be', 'On' ) ) . '</label></td></tr>';

	echo '<tr><th>' . esc_html( desk_t( 'PHP futtatás blokkolása a feltöltésekben', 'Block PHP execution in uploads' ) ) . '</th><td><label><input type="checkbox" name="hardening_php_uploads" value="1"' . checked( $set['hardening_php_uploads'], '1', false ) . '> ' . esc_html( desk_t( 'Be', 'On' ) ) . '</label></td></tr>';

	echo '</table>';

	echo '<p><button type="submit" name="shield_hardening_save" value="1" class="button button-primary">' . esc_html( desk_t( 'Mentés', 'Save' ) ) . '</button></p>';
	echo '</form></div>';
}