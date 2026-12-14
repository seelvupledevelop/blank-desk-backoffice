<?php
/**
 * The scanner: file integrity and malware signatures.
 *
 * @package ChangeShield
 */

declare( strict_types = 1 );

namespace ChangeShield;

defined( 'ABSPATH' ) || exit;

/** Malware signatures: a name and a pattern. */
function malware_signatures(): array {
	return array(
		array( 'name' => 'base64-eval', 'pattern' => '/eval\s*\(\s*base64_decode/i' ),
		array( 'name' => 'gzinflate-eval', 'pattern' => '/eval\s*\(\s*gzinflate/i' ),
		array( 'name' => 'assert-post', 'pattern' => '/assert\s*\(\s*\$_(POST|GET|REQUEST)/i' ),
		array( 'name' => 'shell-exec', 'pattern' => '/shell_exec\s*\(|passthru\s*\(|proc_open\s*\(/i' ),
		array( 'name' => 'web-shell', 'pattern' => '/c99shell|r57shell|FilesMan|WSO\s*\d/i' ),
		array( 'name' => 'preg-replace-e', 'pattern' => '/preg_replace\s*\(\s*[\'"].*\/e[\'"]/i' ),
		array( 'name' => 'long-obfuscation', 'pattern' => '/[A-Za-z0-9+\/=]{200,}/' ),
	);
}

/**
 * Clear old scan results.
 */
function scan_clear(): void {
	global $wpdb;

	$table = $wpdb->prefix . TABLE_SCANS;
	$wpdb->query( "TRUNCATE TABLE {$table}" ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
}

/**
 * Add a scan result.
 *
 * @param string $type     file|core|plugin|theme.
 * @param string $path     The file.
 * @param string $issue    What is wrong.
 * @param string $severity high|medium|low.
 */
function scan_add( string $type, string $path, string $issue, string $severity ): void {
	global $wpdb;

	$table = $wpdb->prefix . TABLE_SCANS;

	$wpdb->insert(
		$table,
		array(
			'type'     => $type,
			'path'     => $path,
			'issue'    => $issue,
			'severity' => $severity,
			'status'   => 'open',
			'created'  => current_time( 'mysql' ),
		),
		array( '%s', '%s', '%s', '%s', '%s', '%s' )
	);
}

/**
 * Scan a single file for malware signatures.
 *
 * @param string $file The file.
 */
function scan_file( string $file ): void {
	if ( ! is_readable( $file ) ) {
		return;
	}

	$size = (int) filesize( $file );

	if ( $size > 5 * 1024 * 1024 ) {
		return;
	}

	$content = (string) file_get_contents( $file );

	foreach ( malware_signatures() as $sig ) {
		if ( preg_match( $sig['pattern'], $content ) ) {
			scan_add( 'file', $file, $sig['name'], 'high' );
		}
	}
}

/**
 * Scan a directory recursively.
 *
 * @param string $dir The directory.
 */
function scan_dir( string $dir ): void {
	if ( ! is_dir( $dir ) ) {
		return;
	}

	$iterator = new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( $dir, \FilesystemIterator::SKIP_DOTS ) );

	foreach ( $iterator as $file ) {
		if ( $file->isFile() && preg_match( '/\.(php|inc|phtml|js)$/i', $file->getFilename() ) ) {
			scan_file( $file->getPathname() );
		}
	}
}

/**
 * Verify WordPress core files against the repository checksums.
 */
function scan_core(): void {
	if ( ! function_exists( 'get_core_checksums' ) ) {
		require_once ABSPATH . 'wp-admin/includes/update.php';
	}

	$checksums = get_core_checksums( get_bloginfo( 'version' ), 'en_US' );

	if ( ! is_array( $checksums ) || empty( $checksums['wp-includes'] ) ) {
		return;
	}

	foreach ( $checksums as $rel_dir => $files ) {
		if ( ! is_array( $files ) ) {
			continue;
		}

		foreach ( $files as $file => $md5 ) {
			$path = ABSPATH . ltrim( $rel_dir . '/' . $file, '/' );

			if ( ! file_exists( $path ) ) {
				scan_add( 'core', $path, 'missing-core-file', 'high' );
				continue;
			}

			if ( md5_file( $path ) !== $md5 ) {
				scan_add( 'core', $path, 'modified-core-file', 'high' );
			}
		}
	}
}

/**
 * Run a full scan.
 */
function scan_run(): void {
	scan_clear();
	scan_core();
	scan_dir( WP_CONTENT_DIR . '/plugins' );
	scan_dir( WP_CONTENT_DIR . '/themes' );
	scan_dir( WP_CONTENT_DIR . '/uploads' );

	if ( function_exists( __NAMESPACE__ . '\\vuln_scan' ) ) {
		vuln_scan();
	}

	audit_log( 'scan_run', get_current_user_id(), client_ip(), 'full' );
}

/**
 * Schedule the scan.
 */
function scanner_schedule(): void {
	if ( ! wp_next_scheduled( 'shield_scan_cron' ) ) {
		wp_schedule_event( time() + 3600, 'daily', 'shield_scan_cron' );
	}
}

/**
 * Remove the schedule.
 */
function scanner_unschedule(): void {
	wp_clear_scheduled_hook( 'shield_scan_cron' );
}

/**
 * The cron callback.
 */
function scan_cron(): void {
	scan_run();
}
add_action( 'shield_scan_cron', __NAMESPACE__ . '\\scan_cron' );