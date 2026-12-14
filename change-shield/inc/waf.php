<?php
/**
 * Optional auto-prepend firewall: install, uninstall and the flat-file
 * blocklist that the early loader reads.
 *
 * @package ChangeShield
 */

declare( strict_types = 1 );

namespace ChangeShield;

defined( 'ABSPATH' ) || exit;

/**
 * Path of the early loader when copied to the site root.
 */
function waf_loader_path(): string {
	return trailingslashit( ABSPATH ) . 'change-shield-waf.php';
}

/**
 * Path of the flat file that holds the blocked addresses.
 */
function waf_blocklist_path(): string {
	return trailingslashit( WP_CONTENT_DIR ) . 'change-shield-blocks.txt';
}

/**
 * Path of the .user.ini file.
 */
function waf_user_ini_path(): string {
	return trailingslashit( ABSPATH ) . '.user.ini';
}

/**
 * Write the flat file of blocked addresses from the database.
 */
function waf_export_blocklist(): void {
	$rows = list_blocks();
	$lines = array();

	foreach ( $rows as $row ) {
		$ip = trim( (string) $row->ip );

		if ( '' !== $ip ) {
			$lines[] = $ip;
		}
	}

	$path = waf_blocklist_path();
	$content = implode( "\n", $lines );

	if ( '' !== $content ) {
		$content .= "\n";
	}

	file_put_contents( $path, $content, LOCK_EX ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
}

/**
 * Install the auto-prepend firewall.
 *
 * @return array{ok: bool, message: string}
 */
function waf_install(): array {
	$source = CHANGE_SHIELD_DIR . '/change-shield-waf.php';
	$target = waf_loader_path();

	if ( ! file_exists( $source ) ) {
		return array( 'ok' => false, 'message' => desk_t( 'A betöltő fájl hiányzik.', 'The loader file is missing.' ) );
	}

	if ( false === copy( $source, $target ) ) {
		return array( 'ok' => false, 'message' => desk_t( 'A betöltő fájl nem másolható.', 'The loader file could not be copied.' ) );
	}

	// Write .user.ini
	$ini = "auto_prepend_file = \"" . $target . "\"\n";
	file_put_contents( waf_user_ini_path(), $ini, LOCK_EX ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents

	// Write .htaccess block (Apache / mod_php)
	$htaccess = trailingslashit( ABSPATH ) . '.htaccess';
	$marker = '# BEGIN Change Shield WAF';

	if ( file_exists( $htaccess ) ) {
		$current = (string) file_get_contents( $htaccess );

		if ( false === strpos( $current, $marker ) ) {
			$block = "\n" . $marker . "\n"
				. "<IfModule mod_php.c>\n"
				. "  php_value auto_prepend_file \"" . $target . "\"\n"
				. "</IfModule>\n"
				. "# END Change Shield WAF\n";

			file_put_contents( $htaccess, $current . $block, LOCK_EX ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		}
	}

	waf_export_blocklist();

	update_option( 'change_shield_waf', '1', false );
	audit_log( 'waf_installed', get_current_user_id(), client_ip(), $target );

	return array( 'ok' => true, 'message' => desk_t( 'A korai tűzfal bekapcsolva.', 'The early firewall is on.' ) );
}

/**
 * Uninstall the auto-prepend firewall.
 *
 * @return array{ok: bool, message: string}
 */
function waf_uninstall(): array {
	$target = waf_loader_path();
	$ini = waf_user_ini_path();

	if ( file_exists( $target ) ) {
		@unlink( $target );
	}

	if ( file_exists( $ini ) ) {
		@unlink( $ini );
	}

	$htaccess = trailingslashit( ABSPATH ) . '.htaccess';

	if ( file_exists( $htaccess ) ) {
		$current = (string) file_get_contents( $htaccess );
		$start = strpos( $current, '# BEGIN Change Shield WAF' );
		$end = strpos( $current, '# END Change Shield WAF' );

		if ( false !== $start && false !== $end ) {
			$end = strpos( $current, "\n", $end );

			if ( false === $end ) {
				$end = strlen( $current );
			} else {
				$end++;
			}

			$current = substr( $current, 0, $start ) . substr( $current, $end );
			file_put_contents( $htaccess, $current, LOCK_EX ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		}
	}

	delete_option( 'change_shield_waf' );
	audit_log( 'waf_uninstalled', get_current_user_id(), client_ip(), '' );

	return array( 'ok' => true, 'message' => desk_t( 'A korai tűzfal kikapcsolva.', 'The early firewall is off.' ) );
}

/**
 * Is the auto-prepend firewall installed?
 */
function waf_installed(): bool {
	return '1' === (string) get_option( 'change_shield_waf', '0' );
}

// Keep the flat file in sync when blocks change.
add_action( 'change_shield_block_changed', __NAMESPACE__ . '\\waf_export_blocklist' );

// Also export on block add/remove by hooking the audit or directly: hook into
// the functions via a wrapper is not possible, so export on admin_init when
// the blocks screen was used. Instead, hook block_ip/unblock via a filter-like
// approach: re-export on every admin page load of the blocking screen.
add_action(
	'admin_init',
	static function (): void {
		if ( waf_installed() && isset( $_GET['page'] ) && 'change-shield-blocking' === $_GET['page'] ) {
			waf_export_blocklist();
		}
	}
);