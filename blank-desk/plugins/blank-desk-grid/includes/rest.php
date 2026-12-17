<?php
/**
 * REST routes under blank-desk/v1.
 *
 * GET  /grids                          list grids
 * POST /grids                          create a grid
 * GET  /grids/{key}                    worksheet of one grid
 * GET  /grids/{key}/revisions          saved versions
 * POST /grids/{key}/plan               plan operations (writes nothing)
 * POST /grids/{key}/apply              plan and save (or save a full layout)
 *
 * A read never writes. Every write needs edit_posts (or manage_options).
 *
 * @package BlankDesk\Grid
 */

declare( strict_types = 1 );

namespace BlankDesk\Grid;

defined( 'ABSPATH' ) || exit;

add_action( 'rest_api_init', __NAMESPACE__ . '\\bdg_rest_routes' );

/**
 * Permission for reads: an editor or an admin.
 */
function bdg_rest_can_read(): bool {
	return current_user_can( 'edit_posts' ) || current_user_can( 'manage_options' );
}

/**
 * Permission for writes: an editor or an admin.
 */
function bdg_rest_can_write(): bool {
	return current_user_can( 'edit_posts' ) || current_user_can( 'manage_options' );
}

/**
 * Register the routes.
 */
function bdg_rest_routes(): void {
	$ns = 'blank-desk/v1';

	register_rest_route(
		$ns,
		'/grids',
		array(
			array(
				'methods'             => 'GET',
				'permission_callback' => __NAMESPACE__ . '\\bdg_rest_can_read',
				'callback'            => __NAMESPACE__ . '\\bdg_rest_list',
			),
			array(
				'methods'             => 'POST',
				'permission_callback' => __NAMESPACE__ . '\\bdg_rest_can_write',
				'callback'            => __NAMESPACE__ . '\\bdg_rest_create',
			),
		)
	);

	register_rest_route(
		$ns,
		'/grids/(?P<key>[a-z0-9_-]{1,64})',
		array(
			array(
				'methods'             => 'GET',
				'permission_callback' => __NAMESPACE__ . '\\bdg_rest_can_read',
				'callback'            => __NAMESPACE__ . '\\bdg_rest_worksheet',
			),
		)
	);

	register_rest_route(
		$ns,
		'/grids/(?P<key>[a-z0-9_-]{1,64})/revisions',
		array(
			array(
				'methods'             => 'GET',
				'permission_callback' => __NAMESPACE__ . '\\bdg_rest_can_read',
				'callback'            => __NAMESPACE__ . '\\bdg_rest_revisions',
			),
		)
	);

	register_rest_route(
		$ns,
		'/grids/(?P<key>[a-z0-9_-]{1,64})/plan',
		array(
			array(
				'methods'             => 'POST',
				'permission_callback' => __NAMESPACE__ . '\\bdg_rest_can_write',
				'callback'            => __NAMESPACE__ . '\\bdg_rest_plan',
			),
		)
	);

	register_rest_route(
		$ns,
		'/grids/(?P<key>[a-z0-9_-]{1,64})/apply',
		array(
			array(
				'methods'             => 'POST',
				'permission_callback' => __NAMESPACE__ . '\\bdg_rest_can_write',
				'callback'            => __NAMESPACE__ . '\\bdg_rest_apply',
			),
		)
	);

	register_rest_route(
		$ns,
		'/grids/(?P<key>[a-z0-9_-]{1,64})/autoplan',
		array(
			array(
				'methods'             => 'POST',
				'permission_callback' => __NAMESPACE__ . '\\bdg_rest_can_write',
				'callback'            => __NAMESPACE__ . '\\bdg_rest_autoplan',
			),
		)
	);

	register_rest_route(
		$ns,
		'/grids/(?P<key>[a-z0-9_-]{1,64})/restore',
		array(
			array(
				'methods'             => 'POST',
				'permission_callback' => __NAMESPACE__ . '\\bdg_rest_can_write',
				'callback'            => __NAMESPACE__ . '\\bdg_rest_restore',
			),
		)
	);
}

/**
 * GET /grids.
 */
function bdg_rest_list( \WP_REST_Request $request ): array {
	return array( 'ok' => true, 'grids' => bdg_list_grids() );
}

/**
 * POST /grids.
 *
 * @param \WP_REST_Request $request Request.
 */
function bdg_rest_create( \WP_REST_Request $request ) {
	if ( bdg_layout_locked() ) {
		return bdg_layout_locked_error();
	}
	$key = (string) $request->get_param( 'key' );
	$res = bdg_create_grid(
		$key,
		(string) ( $request->get_param( 'title' ) ?? '' ),
		(string) ( $request->get_param( 'surface' ) ?? 'page' ),
		absint( $request->get_param( 'ref_id' ) ?? 0 ),
		get_current_user_id()
	);
	if ( empty( $res['ok'] ) ) {
		$status = 'exists' === ( $res['error'] ?? '' ) ? 409 : 400;
		return new \WP_Error( 'bdg_' . ( $res['error'] ?? 'bad_request' ), (string) ( $res['error'] ?? 'bad_request' ), array( 'status' => $status ) );
	}

	return $res;
}

/**
 * GET /grids/{key}.
 *
 * @param \WP_REST_Request $request Request.
 */
function bdg_rest_worksheet( \WP_REST_Request $request ) {
	$res = bdg_worksheet( (string) $request['key'] );
	if ( empty( $res['ok'] ) ) {
		return new \WP_Error( 'bdg_not_found', 'grid not found', array( 'status' => 404 ) );
	}

	return $res;
}

/**
 * GET /grids/{key}/revisions.
 *
 * @param \WP_REST_Request $request Request.
 */
function bdg_rest_revisions( \WP_REST_Request $request ) {
	$grid = bdg_get_grid( bdg_clean_key( (string) $request['key'] ) );
	if ( null === $grid ) {
		return new \WP_Error( 'bdg_not_found', 'grid not found', array( 'status' => 404 ) );
	}

	return array( 'ok' => true, 'revisions' => bdg_grid_revisions( $grid['id'], 20 ) );
}

/**
 * Read the operations list from the request body. JSON text is accepted too.
 *
 * @param \WP_REST_Request $request Request.
 * @return mixed
 */
function bdg_request_operations( \WP_REST_Request $request ) {
	$ops = $request->get_param( 'operations' );
	if ( is_string( $ops ) && '' !== $ops ) {
		$decoded = json_decode( $ops, true );
		if ( is_array( $decoded ) ) {
			$ops = $decoded;
		}
	}

	return $ops;
}

/**
 * POST /grids/{key}/plan.
 *
 * @param \WP_REST_Request $request Request.
 */
function bdg_rest_plan( \WP_REST_Request $request ) {
	$res = bdg_plan(
		(string) $request['key'],
		bdg_request_operations( $request ) ?? array(),
		(string) ( $request->get_param( 'note' ) ?? '' )
	);
	if ( empty( $res['ok'] ) ) {
		$status = 'not_found' === ( $res['error'] ?? '' ) ? 404 : 400;
		return new \WP_Error( 'bdg_' . ( $res['error'] ?? 'bad_request' ), implode( '; ', (array) ( $res['errors'] ?? array( $res['error'] ?? 'bad_request' ) ) ), array( 'status' => $status, 'errors' => $res['errors'] ?? array() ) );
	}

	return $res;
}

/**
 * POST /grids/{key}/apply. Takes a full layout or a list of operations.
 *
 * @param \WP_REST_Request $request Request.
 */
function bdg_rest_apply( \WP_REST_Request $request ) {
	$key   = bdg_clean_key( (string) $request['key'] );
	$note  = (string) ( $request->get_param( 'note' ) ?? '' );
	$draft = (string) ( $request->get_param( 'draft' ) ?? '' );
	if ( '1' === $draft || true === $request->get_param( 'draft' ) ) {
		// Dry run: plan only, write nothing.
		return bdg_rest_plan( $request );
	}
	if ( bdg_layout_locked() ) {
		return bdg_layout_locked_error();
	}
	if ( '' === $note ) {
		return new \WP_Error( 'bdg_note_required', 'a note is required to apply a grid change', array( 'status' => 400 ) );
	}
	$layout = $request->get_param( 'layout' );
	if ( null === $layout || '' === $layout ) {
		$ops = bdg_request_operations( $request ) ?? array();
		$res = bdg_plan( $key, $ops, $note );
		if ( empty( $res['ok'] ) ) {
			$status = 'not_found' === ( $res['error'] ?? '' ) ? 404 : 400;
			return new \WP_Error( 'bdg_' . ( $res['error'] ?? 'bad_request' ), implode( '; ', (array) ( $res['errors'] ?? array( 'bad request' ) ) ), array( 'status' => $status, 'errors' => $res['errors'] ?? array() ) );
		}
		$layout = $res['layout'];
	} elseif ( is_string( $layout ) ) {
		$decoded = json_decode( $layout, true );
		$layout  = is_array( $decoded ) ? $decoded : array();
	}
	$saved = bdg_save_grid( $key, $layout, get_current_user_id(), $note );
	if ( empty( $saved['ok'] ) ) {
		$status = 'not_found' === ( $saved['error'] ?? '' ) ? 404 : 400;
		return new \WP_Error( 'bdg_' . ( $saved['error'] ?? 'bad_request' ), implode( '; ', (array) ( $saved['errors'] ?? array( $saved['error'] ?? 'bad request' ) ) ), array( 'status' => $status, 'errors' => $saved['errors'] ?? array() ) );
	}

	return array(
		'ok'      => true,
		'version' => $saved['version'],
		'note'    => $note,
		'summary' => bdg_layout_summary( $saved['grid']['layout'] ),
		'changed' => bdg_worksheet_cells( $saved['grid']['layout']['elements'] ),
		'grid'    => array(
			'key'     => $saved['grid']['grid_key'],
			'title'   => $saved['grid']['title'],
			'version' => $saved['grid']['version'],
		),
		'elements' => array_map( __NAMESPACE__ . '\\bdg_element_view', $saved['grid']['layout']['elements'] ),
	);
}

/**
 * POST /grids/{key}/autoplan. Plan a layout from a brief. Writes nothing.
 *
 * @param \WP_REST_Request $request Request.
 */
function bdg_rest_autoplan( \WP_REST_Request $request ) {
	$brief = array();
	foreach ( array( 'top_story', 'section', 'story_count', 'ad_cells', 'note' ) as $field ) {
		if ( null !== $request->get_param( $field ) ) {
			$brief[ $field ] = $request->get_param( $field );
		}
	}
	$res = bdg_autoplan( (string) $request['key'], $brief );
	if ( empty( $res['ok'] ) ) {
		$status = 'not_found' === ( $res['error'] ?? '' ) ? 404 : 400;
		return new \WP_Error( 'bdg_' . ( $res['error'] ?? 'bad_request' ), implode( '; ', (array) ( $res['errors'] ?? array( $res['error'] ?? 'bad_request' ) ) ), array( 'status' => $status, 'errors' => $res['errors'] ?? array() ) );
	}

	return $res;
}

/**
 * POST /grids/{key}/restore. Restore one saved version as a new version.
 *
 * @param \WP_REST_Request $request Request.
 */
function bdg_rest_restore( \WP_REST_Request $request ) {
	if ( bdg_layout_locked() ) {
		return bdg_layout_locked_error();
	}
	$key     = bdg_clean_key( (string) $request['key'] );
	$version = absint( $request->get_param( 'version' ) ?? 0 );
	$saved   = bdg_restore_version( $key, $version, get_current_user_id(), (string) ( $request->get_param( 'note' ) ?? '' ) );
	if ( empty( $saved['ok'] ) ) {
		$err    = (string) ( $saved['error'] ?? 'bad_request' );
		$status = in_array( $err, array( 'not_found', 'version_not_found' ), true ) ? 404 : 400;
		return new \WP_Error( 'bdg_' . $err, $err, array( 'status' => $status ) );
	}

	return array(
		'ok'               => true,
		'version'          => $saved['version'],
		'restored_version' => $version,
		'summary'          => bdg_layout_summary( $saved['grid']['layout'] ),
	);
}
