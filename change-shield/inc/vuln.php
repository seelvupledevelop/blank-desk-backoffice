<?php
/**
 * Vulnerability check: consults the WPVulnerability database (free, no key)
 * for known vulnerabilities in the installed plugins and themes, and also
 * flags outdated, abandoned and removed ones.
 *
 * @package ChangeShield
 */

declare( strict_types = 1 );

namespace ChangeShield;

defined( 'ABSPATH' ) || exit;

/** Map WPVuln operator words to PHP version_compare operators. */
function vuln_op_map( ?string $op ): string {
	$map = array(
		'lt' => '<',
		'le' => '<=',
		'gt' => '>',
		'ge' => '>=',
		'eq' => '==',
		'ne' => '!=',
	);

	if ( null === $op || '' === $op ) {
		return '>=';
	}

	return $map[ strtolower( $op ) ] ?? '>=';
}

/**
 * Is the installed version inside the affected range of one vulnerability?
 *
 * @param string $installed The installed version.
 * @param array  $vuln      One vulnerability entry.
 */
function vuln_affected( string $installed, array $vuln ): bool {
	$op = isset( $vuln['operator'] ) && is_array( $vuln['operator'] ) ? $vuln['operator'] : array();

	$min = isset( $op['min_version'] ) && is_string( $op['min_version'] ) && '' !== $op['min_version'] ? $op['min_version'] : null;
	$max = isset( $op['max_version'] ) && is_string( $op['max_version'] ) && '' !== $op['max_version'] ? $op['max_version'] : null;

	// Lower bound.
	if ( null !== $min ) {
		$min_op = vuln_op_map( isset( $op['min_operator'] ) && is_string( $op['min_operator'] ) ? $op['min_operator'] : null );

		if ( ! version_compare( $installed, $min, $min_op ) ) {
			return false;
		}
	}

	// Upper bound.
	if ( null !== $max ) {
		$max_op = vuln_op_map( isset( $op['max_operator'] ) && is_string( $op['max_operator'] ) ? $op['max_operator'] : null );

		if ( ! version_compare( $installed, $max, $max_op ) ) {
			return false;
		}
	}

	// No bounds at all: affects every version.
	if ( null === $min && null === $max ) {
		return true;
	}

	return true;
}

/**
 * Query the WPVulnerability database for one plugin slug.
 *
 * @param string $slug The plugin slug.
 * @return array{vulnerabilities: array<int, array>, closed: bool, latest: string}
 */
function vuln_query_plugin( string $slug ): array {
	$out = array(
		'vulnerabilities' => array(),
		'closed' => false,
		'latest' => '',
	);

	$url = 'https://www.wpvulnerability.net/plugin/' . rawurlencode( $slug ) . '/';
	$res = wp_remote_get( $url, array( 'timeout' => 8 ) );

	if ( is_wp_error( $res ) ) {
		return $out;
	}

	$code = (int) wp_remote_retrieve_response_code( $res );

	if ( 200 !== $code ) {
		return $out;
	}

	$body = json_decode( (string) wp_remote_retrieve_body( $res ), true );

	if ( ! is_array( $body ) || (int) ( $body['error'] ?? 1 ) !== 0 ) {
		return $out;
	}

	$data = isset( $body['data'] ) && is_array( $body['data'] ) ? $body['data'] : array();

	$out['closed'] = ! empty( $data['closed'] );
	$out['latest'] = isset( $data['latest'] ) ? (string) $data['latest'] : '';

	if ( isset( $data['vulnerability'] ) && is_array( $data['vulnerability'] ) ) {
		$out['vulnerabilities'] = $data['vulnerability'];
	}

	return $out;
}

/**
 * Query the WPVulnerability database for one theme slug.
 *
 * @param string $slug The theme slug.
 * @return array{vulnerabilities: array<int, array>, closed: bool, latest: string}
 */
function vuln_query_theme( string $slug ): array {
	$out = array(
		'vulnerabilities' => array(),
		'closed' => false,
		'latest' => '',
	);

	$url = 'https://www.wpvulnerability.net/theme/' . rawurlencode( $slug ) . '/';
	$res = wp_remote_get( $url, array( 'timeout' => 8 ) );

	if ( is_wp_error( $res ) ) {
		return $out;
	}

	if ( 200 !== (int) wp_remote_retrieve_response_code( $res ) ) {
		return $out;
	}

	$body = json_decode( (string) wp_remote_retrieve_body( $res ), true );

	if ( ! is_array( $body ) || (int) ( $body['error'] ?? 1 ) !== 0 ) {
		return $out;
	}

	$data = isset( $body['data'] ) && is_array( $body['data'] ) ? $body['data'] : array();

	$out['closed'] = ! empty( $data['closed'] );
	$out['latest'] = isset( $data['latest'] ) ? (string) $data['latest'] : '';

	if ( isset( $data['vulnerability'] ) && is_array( $data['vulnerability'] ) ) {
		$out['vulnerabilities'] = $data['vulnerability'];
	}

	return $out;
}

/**
 * Check the installed plugins against the WordPress.org directory and the
 * WPVulnerability database.
 *
 * @return array<int, array{name: string, issue: string, severity: string}>
 */
function vuln_plugins(): array {
	$out = array();

	if ( ! function_exists( 'get_plugins' ) ) {
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
	}

	$plugins = get_plugins();

	foreach ( $plugins as $file => $data ) {
		$slug = dirname( $file );

		if ( '.' === $slug ) {
			continue;
		}

		$current = (string) ( $data['Version'] ?? '' );

		// WordPress.org directory check (removed / outdated / abandoned).
		$res = wp_remote_get( 'https://api.wordpress.org/plugins/info/1.2/?action=plugin_information&request[slug]=' . rawurlencode( $slug ), array( 'timeout' => 5 ) );

		if ( ! is_wp_error( $res ) ) {
			$body = json_decode( (string) wp_remote_retrieve_body( $res ), true );

			if ( is_array( $body ) ) {
				if ( isset( $body['error'] ) ) {
					$out[] = array( 'name' => $slug, 'issue' => 'removed-from-directory', 'severity' => 'high' );
				} else {
					$latest = (string) ( $body['version'] ?? '' );

					if ( '' !== $latest && '' !== $current && version_compare( $current, $latest, '<' ) ) {
						$out[] = array( 'name' => $slug, 'issue' => 'outdated: ' . $current . ' -> ' . $latest, 'severity' => 'medium' );
					}

					$updated = (string) ( $body['last_updated'] ?? '' );

					if ( '' !== $updated ) {
						$ts = strtotime( $updated );

						if ( false !== $ts && $ts < strtotime( '-2 years' ) ) {
							$out[] = array( 'name' => $slug, 'issue' => 'abandoned', 'severity' => 'medium' );
						}
					}
				}
			}
		}

		// WPVulnerability database check.
		$vuln = vuln_query_plugin( $slug );

		if ( $vuln['closed'] ) {
			$out[] = array( 'name' => $slug, 'issue' => 'closed in wordpress.org directory', 'severity' => 'high' );
		}

		foreach ( $vuln['vulnerabilities'] as $v ) {
			if ( ! is_array( $v ) ) {
				continue;
			}

			if ( ! vuln_affected( $current, $v ) ) {
				continue;
			}

			$title = isset( $v['name'] ) ? (string) $v['name'] : 'vulnerability';
			$cves = array();

			if ( isset( $v['source'] ) && is_array( $v['source'] ) ) {
				foreach ( $v['source'] as $s ) {
					if ( is_array( $s ) && isset( $s['id'] ) ) {
						$cves[] = (string) $s['id'];
					}
				}
			}

			$issue = $title;

			if ( ! empty( $cves ) ) {
				$issue .= ' (' . implode( ', ', array_slice( $cves, 0, 3 ) ) . ')';
			}

			$out[] = array( 'name' => $slug, 'issue' => $issue, 'severity' => 'high' );
		}
	}

	return $out;
}

/**
 * Check the installed themes against the WPVulnerability database.
 *
 * @return array<int, array{name: string, issue: string, severity: string}>
 */
function vuln_themes(): array {
	$out = array();

	$themes = wp_get_themes();

	foreach ( $themes as $slug => $theme ) {
		$current = (string) $theme->get( 'Version' );
		$vuln = vuln_query_theme( $slug );

		if ( $vuln['closed'] ) {
			$out[] = array( 'name' => $slug, 'issue' => 'closed in wordpress.org directory', 'severity' => 'high' );
		}

		foreach ( $vuln['vulnerabilities'] as $v ) {
			if ( ! is_array( $v ) ) {
				continue;
			}

			if ( ! vuln_affected( $current, $v ) ) {
				continue;
			}

			$title = isset( $v['name'] ) ? (string) $v['name'] : 'vulnerability';
			$cves = array();

			if ( isset( $v['source'] ) && is_array( $v['source'] ) ) {
				foreach ( $v['source'] as $s ) {
					if ( is_array( $s ) && isset( $s['id'] ) ) {
						$cves[] = (string) $s['id'];
					}
				}
			}

			$issue = $title;

			if ( ! empty( $cves ) ) {
				$issue .= ' (' . implode( ', ', array_slice( $cves, 0, 3 ) ) . ')';
			}

			$out[] = array( 'name' => $slug, 'issue' => $issue, 'severity' => 'high' );
		}
	}

	return $out;
}

/**
 * Run the vulnerability check and store the findings in the scans table.
 *
 * @return array<int, array{name: string, issue: string, severity: string}>
 */
function vuln_scan(): array {
	$all = array_merge( vuln_plugins(), vuln_themes() );

	// Clear previous vulnerability rows.
	global $wpdb;

	$table = $wpdb->prefix . TABLE_SCANS;
	$wpdb->delete( $table, array( 'type' => 'vuln' ), array( '%s' ) );

	foreach ( $all as $row ) {
		scan_add( 'vuln', (string) $row['name'], (string) $row['issue'], (string) $row['severity'] );
	}

	return $all;
}