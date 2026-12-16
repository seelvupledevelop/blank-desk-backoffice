<?php
/**
 * Storage: one table for grids and one table for saved versions.
 *
 * @package BlankDesk\Grid
 */

declare( strict_types = 1 );

namespace BlankDesk\Grid;

defined( 'ABSPATH' ) || exit;

/**
 * A table name of this plugin.
 *
 * @param string $name grids or revisions.
 */
function bdg_table( string $name ): string {
	global $wpdb;

	return $wpdb->prefix . 'bdg_' . $name;
}

/**
 * The schema of the two tables.
 *
 * @return array<int, string>
 */
function bdg_schema_sql(): array {
	global $wpdb;
	$charset = $wpdb->get_charset_collate();
	$grids   = bdg_table( 'grids' );
	$revs    = bdg_table( 'revisions' );

	return array(
		"CREATE TABLE {$grids} (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 grid_key VARCHAR(64) NOT NULL,
 title VARCHAR(190) NOT NULL DEFAULT '',
 surface VARCHAR(20) NOT NULL DEFAULT 'page',
 ref_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
 layout LONGTEXT NULL,
 version INT UNSIGNED NOT NULL DEFAULT 1,
 updated_by BIGINT UNSIGNED NOT NULL DEFAULT 0,
 created_at DATETIME NOT NULL,
 updated_at DATETIME NOT NULL,
 PRIMARY KEY  (id),
 UNIQUE KEY grid_key (grid_key),
 KEY surface_ref (surface,ref_id)
) {$charset};",
		"CREATE TABLE {$revs} (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 grid_id BIGINT UNSIGNED NOT NULL,
 version INT UNSIGNED NOT NULL,
 layout LONGTEXT NULL,
 note VARCHAR(255) NOT NULL DEFAULT '',
 user_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
 created_at DATETIME NOT NULL,
 PRIMARY KEY  (id),
 KEY grid_version (grid_id,version)
) {$charset};",
	);
}

/**
 * Make or repair the tables. Safe to call again.
 */
function bdg_install(): void {
	require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	foreach ( bdg_schema_sql() as $sql ) {
		dbDelta( $sql );
	}
	update_option( 'bdg_version', BDG_VERSION, false );
}

/**
 * Decode a stored layout into a clean layout.
 *
 * @param mixed $json Stored JSON or an array.
 * @return array{elements:array<int,array<string,mixed>>}
 */
function bdg_decode_layout( $json ): array {
	if ( is_string( $json ) && '' !== $json ) {
		$data = json_decode( $json, true );
	} else {
		$data = $json;
	}
	$checked = bdg_validate_layout( $data );

	return $checked['layout'];
}

/**
 * One grid row, with a decoded layout. Null when missing.
 *
 * @param string $key Grid key.
 * @return array<string, mixed>|null
 */
function bdg_get_grid( string $key ): ?array {
	global $wpdb;
	$table = bdg_table( 'grids' );
	$row   = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE grid_key = %s", $key ), ARRAY_A );
	if ( ! is_array( $row ) ) {
		return null;
	}
	$row['id']       = (int) $row['id'];
	$row['ref_id']   = (int) $row['ref_id'];
	$row['version']  = (int) $row['version'];
	$row['updated_by'] = (int) $row['updated_by'];
	$row['layout']   = bdg_decode_layout( $row['layout'] );

	return $row;
}

/**
 * Every grid, newest first, without the full layout.
 *
 * @return array<int, array<string, mixed>>
 */
function bdg_list_grids(): array {
	global $wpdb;
	$table = bdg_table( 'grids' );
	$rows  = $wpdb->get_results( "SELECT id,grid_key,title,surface,ref_id,version,updated_by,created_at,updated_at FROM {$table} ORDER BY updated_at DESC, id DESC", ARRAY_A );
	$out   = array();
	foreach ( (array) $rows as $row ) {
		$row['id']         = (int) $row['id'];
		$row['ref_id']     = (int) $row['ref_id'];
		$row['version']    = (int) $row['version'];
		$row['updated_by'] = (int) $row['updated_by'];
		$out[]             = $row;
	}

	return $out;
}

/**
 * Make a new grid with an empty layout.
 *
 * @param string $key     Grid key.
 * @param string $title   Title.
 * @param string $surface page, front, section or archive.
 * @param int    $ref_id  Optional page ID.
 * @param int    $user_id User that made it.
 * @return array<string, mixed>
 */
function bdg_create_grid( string $key, string $title = '', string $surface = 'page', int $ref_id = 0, int $user_id = 0 ): array {
	global $wpdb;
	$key = bdg_clean_key( $key );
	if ( '' === $key ) {
		return array( 'ok' => false, 'error' => 'bad_key' );
	}
	if ( null !== bdg_get_grid( $key ) ) {
		return array( 'ok' => false, 'error' => 'exists' );
	}
	$surface = sanitize_key( $surface );
	if ( ! in_array( $surface, array( 'page', 'front', 'section', 'archive' ), true ) ) {
		$surface = 'page';
	}
	$now  = gmdate( 'Y-m-d H:i:s' );
	$data = array(
		'grid_key'   => $key,
		'title'      => sanitize_text_field( $title ),
		'surface'    => $surface,
		'ref_id'     => max( 0, $ref_id ),
		'layout'     => wp_json_encode( array( 'elements' => array() ) ),
		'version'    => 1,
		'updated_by' => max( 0, $user_id ),
		'created_at' => $now,
		'updated_at' => $now,
	);
	$ok = $wpdb->insert( bdg_table( 'grids' ), $data );
	if ( false === $ok ) {
		return array( 'ok' => false, 'error' => 'db_insert_failed' );
	}

	return array( 'ok' => true, 'grid' => bdg_get_grid( $key ) );
}

/**
 * Save one layout: check it, add a revision, bump the version.
 *
 * @param string $key     Grid key.
 * @param mixed  $layout  Layout.
 * @param int    $user_id User that saved it.
 * @param string $note    Short note.
 * @return array<string, mixed>
 */
function bdg_save_grid( string $key, $layout, int $user_id = 0, string $note = '' ): array {
	global $wpdb;
	$grid = bdg_get_grid( $key );
	if ( null === $grid ) {
		return array( 'ok' => false, 'error' => 'not_found' );
	}
	$checked = bdg_validate_layout( $layout );
	if ( ! $checked['ok'] ) {
		return array( 'ok' => false, 'error' => 'invalid_layout', 'errors' => $checked['errors'] );
	}
	$version = $grid['version'] + 1;
	$now     = gmdate( 'Y-m-d H:i:s' );
	$json    = wp_json_encode( $checked['layout'] );
	$wpdb->update(
		bdg_table( 'grids' ),
		array(
			'layout'     => $json,
			'version'    => $version,
			'updated_by' => max( 0, $user_id ),
			'updated_at' => $now,
		),
		array( 'id' => $grid['id'] ),
		array( '%s', '%d', '%d', '%s' ),
		array( '%d' )
	);
	$wpdb->insert(
		bdg_table( 'revisions' ),
		array(
			'grid_id'    => $grid['id'],
			'version'    => $version,
			'layout'     => $json,
			'note'       => sanitize_text_field( $note ),
			'user_id'    => max( 0, $user_id ),
			'created_at' => $now,
		),
		array( '%d', '%d', '%s', '%s', '%d', '%s' )
	);

	$clean_key = bdg_clean_key( $key );
	if ( function_exists( 'bd_audit' ) ) {
		bd_audit( max( 0, $user_id ), 'grid:' . $clean_key, 'save:v' . $version, 'ok' );
	}
	if ( function_exists( 'bd_activity_record' ) ) {
		bd_activity_record(
			array(
				'event'       => 'grid_saved',
				'user_id'     => max( 0, $user_id ),
				'target'      => $clean_key,
				'description' => 'version ' . $version . ( '' !== $note ? ': ' . $note : '' ),
			)
		);
	}
	if ( function_exists( 'bd_event_emit' ) ) {
		bd_event_emit(
			'grid.updated',
			array(
				'grid'     => $clean_key,
				'version'  => $version,
				'elements' => count( $checked['layout']['elements'] ),
			)
		);
	}

	return array(
		'ok'      => true,
		'grid'    => bdg_get_grid( $key ),
		'version' => $version,
	);
}

/**
 * Saved versions of one grid, newest first.
 *
 * @param int $grid_id Grid ID.
 * @param int $limit   Max rows.
 * @return array<int, array<string, mixed>>
 */
function bdg_grid_revisions( int $grid_id, int $limit = 20 ): array {
	global $wpdb;
	$table = bdg_table( 'revisions' );
	$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT id,grid_id,version,note,user_id,created_at FROM {$table} WHERE grid_id = %d ORDER BY version DESC LIMIT %d", $grid_id, max( 1, $limit ) ), ARRAY_A );

	return is_array( $rows ) ? $rows : array();
}

/**
 * Remove one grid and its versions. Used by tests and uninstall.
 */
function bdg_delete_grid( string $key ): bool {
	global $wpdb;
	$grid = bdg_get_grid( $key );
	if ( null === $grid ) {
		return false;
	}
	$wpdb->delete( bdg_table( 'revisions' ), array( 'grid_id' => $grid['id'] ), array( '%d' ) );
	$wpdb->delete( bdg_table( 'grids' ), array( 'id' => $grid['id'] ), array( '%d' ) );

	return true;
}
