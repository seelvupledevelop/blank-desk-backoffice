<?php
/**
 * The JSON calls of the islands: the shape a machine reads and writes.
 *
 * GET  /wp-json/change-ads/v1/islands      the adverts and their fields
 * POST /wp-json/change-ads/v1/islands      create or change one island
 *
 * @package ChangeAds
 */

declare( strict_types = 1 );

namespace ChangeAds;

defined( 'ABSPATH' ) || exit;

/**
 * The list of the adverts with every field of an island.
 *
 * @param \WP_REST_Request $request The request.
 */
function rest_islands( \WP_REST_Request $request ): \WP_REST_Response {
	$running = '1' === (string) $request->get_param( 'running' );

	$query = new \WP_Query(
		array(
			'post_type'      => AD_TYPE,
			'post_status'    => 'publish',
			'posts_per_page' => 200,
			'no_found_rows'  => true,
			'orderby'        => 'date',
			'order'          => 'DESC',
		)
	);

	$list = array();

	foreach ( $query->posts as $ad ) {
		if ( ! $ad instanceof \WP_Post ) {
			continue;
		}

		$fields = island_fields( $ad );

		if ( $running && ! $fields['running'] ) {
			continue;
		}

		$list[] = $fields;
	}

	return new \WP_REST_Response(
		array(
			'places'  => array_keys( places() + direct_places() ),
			'formats' => array_keys( island_formats() ),
			'wheres'  => array_keys( island_wheres() ),
			'islands' => $list,
		),
		200
	);
}

/**
 * The lists of the desk and the codes of this view.
 */
function rest_languages(): \WP_REST_Response {
	return new \WP_REST_Response(
		array(
			'language' => current_language(),
			'edition'  => current_edition(),
			'languages'=> language_list(),
			'editions' => edition_list_desk(),
		),
		200
	);
}

/**
 * Set the languages and the editions of the desk, or add to them.
 *
 * A list comes as an object {code: label}, an array of codes, or as text with
 * one "code | label" on a line. A missing list keeps the stored one.
 *
 * @param \WP_REST_Request $request The request.
 */
function rest_languages_save( \WP_REST_Request $request ): \WP_REST_Response {
	$data   = $request->get_json_params();
	$data   = is_array( $data ) ? $data : (array) $request->get_params();
	$saved  = ads_option();
	$option = get_option( OPTION, array() );
	$option = is_array( $option ) ? $option : array();
	$add    = ! empty( $data['add'] );

	foreach ( array( 'languages', 'editions' ) as $key ) {
		if ( ! array_key_exists( $key, $data ) ) {
			continue;
		}

		$value = $data[ $key ];
		$list  = is_array( $value ) ? $value : parse_pairs( (string) $value );

		/* An array of codes, not of pairs. */
		$clean = array();

		foreach ( $list as $code => $label ) {
			if ( is_int( $code ) ) {
				$code  = sanitize_key( (string) $label );
				$label = $code;
			}

			$code = sanitize_key( (string) $code );

			if ( '' !== $code ) {
				$clean[ $code ] = '' !== (string) $label ? sanitize_text_field( (string) $label ) : $code;
			}
		}

		$option[ $key ] = $add ? array_merge( (array) ( $option[ $key ] ?? array() ), $clean ) : $clean;
	}

	update_option( OPTION, $option, false );

	$saved = ads_option();

	return new \WP_REST_Response(
		array(
			'languages' => $saved['languages'],
			'editions'  => $saved['editions'],
		),
		200
	);
}

/**
 * The right to read the list: anyone may see the adverts that run.
 */
function rest_islands_readable(): bool {
	return true;
}

/**
 * Create or change one island. The fields are the same ones the desk saves.
 *
 * @param \WP_REST_Request $request The request.
 */
function rest_island_save( \WP_REST_Request $request ): \WP_REST_Response {
	$data = $request->get_json_params();

	if ( ! is_array( $data ) ) {
		$data = $request->get_params();
	}

	$id = isset( $data['id'] ) ? (int) $data['id'] : 0;

	if ( $id > 0 ) {
		$ad = get_post( $id );

		if ( ! $ad instanceof \WP_Post || AD_TYPE !== $ad->post_type ) {
			return new \WP_REST_Response( array( 'error' => 'no_island' ), 404 );
		}
	}

	$saved = island_store( $data, $id );

	if ( 0 === $saved ) {
		return new \WP_REST_Response( array( 'error' => 'not_saved' ), 500 );
	}

	$ad = get_post( $saved );

	return new \WP_REST_Response(
		$ad instanceof \WP_Post ? island_fields( $ad ) : array( 'id' => $saved ),
		200
	);
}

/**
 * The right to write: an editor of the desk.
 */
function rest_island_writable(): bool {
	return current_user_can( 'edit_posts' );
}

/**
 * The two calls.
 */
function rest_routes(): void {
	register_rest_route(
		'change-ads/v1',
		'/islands',
		array(
			array(
				'methods'             => 'GET',
				'callback'            => __NAMESPACE__ . '\\rest_islands',
				'permission_callback' => __NAMESPACE__ . '\\rest_islands_readable',
			),
			array(
				'methods'             => 'POST',
				'callback'            => __NAMESPACE__ . '\\rest_island_save',
				'permission_callback' => __NAMESPACE__ . '\\rest_island_writable',
			),
		)
	);

	register_rest_route(
		'change-ads/v1',
		'/languages',
		array(
			array(
				'methods'             => 'GET',
				'callback'            => __NAMESPACE__ . '\\rest_languages',
				'permission_callback' => __NAMESPACE__ . '\\rest_islands_readable',
			),
			array(
				'methods'             => 'POST',
				'callback'            => __NAMESPACE__ . '\\rest_languages_save',
				'permission_callback' => __NAMESPACE__ . '\\rest_island_writable',
			),
		)
	);
}
add_action( 'rest_api_init', __NAMESPACE__ . '\\rest_routes' );
