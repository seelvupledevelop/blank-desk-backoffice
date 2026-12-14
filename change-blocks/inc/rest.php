<?php
/**
 * The HTTP routes, the signed hook, and the readable URL.
 *
 * A read is a GET and a GET never writes. A write is a POST with a command
 * line. Every surface ends in command_run(), so they cannot disagree.
 *
 * @package ChangeBlocks
 */

declare( strict_types = 1 );

namespace ChangeBlocks;

defined( 'ABSPATH' ) || exit;

add_action( 'rest_api_init', __NAMESPACE__ . '\\rest_routes' );
add_action( 'init', __NAMESPACE__ . '\\readable_rules' );
add_action( 'template_redirect', __NAMESPACE__ . '\\readable_answer', 1 );

/**
 * The routes of the desk.
 */
function rest_routes(): void {
	register_rest_route(
		'change-blocks/v1',
		'/catalog',
		array(
			'methods'             => 'GET',
			'permission_callback' => __NAMESPACE__ . '\\rest_guard',
			'callback'            => static function () {
				return rest_ensure_response( catalog() );
			},
		)
	);

	register_rest_route(
		'change-blocks/v1',
		'/status',
		array(
			'methods'             => 'GET',
			'permission_callback' => __NAMESPACE__ . '\\rest_guard',
			'callback'            => static function () {
				return rest_ensure_response( status() );
			},
		)
	);

	register_rest_route(
		'change-blocks/v1',
		'/layout/(?P<id>\d+)',
		array(
			'methods'             => 'GET',
			'permission_callback' => __NAMESPACE__ . '\\rest_guard',
			'callback'            => static function ( \WP_REST_Request $request ) {
				$answer = command_run( 'list ' . (int) $request['id'], array( 'source' => 'http' ) );

				return rest_ensure_response( $answer );
			},
		)
	);

	register_rest_route(
		'change-blocks/v1',
		'/command',
		array(
			'methods'             => 'POST',
			'permission_callback' => __NAMESPACE__ . '\\rest_guard',
			'callback'            => static function ( \WP_REST_Request $request ) {
				$line = (string) ( $request->get_param( 'cmd' ) ?? '' );

				return rest_ensure_response( command_run( $line, array( 'source' => 'http' ) ) );
			},
		)
	);

	register_rest_route(
		'change-blocks/v1',
		'/preview',
		array(
			'methods'             => 'POST',
			'permission_callback' => __NAMESPACE__ . '\\rest_guard',
			'callback'            => static function ( \WP_REST_Request $request ) {
				$block = (string) ( $request->get_param( 'block' ) ?? '' );
				$args  = (array) ( $request->get_param( 'args' ) ?? array() );
				$flags = array();

				foreach ( $args as $key => $value ) {
					if ( is_scalar( $value ) ) {
						$flags[ sanitize_key( (string) $key ) ] = (string) $value;
					}
				}

				return rest_ensure_response( command_run( 'preview ' . $block . ' ' . http_build_query( $flags, '', ' ' ), array( 'source' => 'http' ) ) );
			},
		)
	);

	register_rest_route(
		'change-blocks/v1',
		'/placements',
		array(
			array(
				'methods'             => 'GET',
				'permission_callback' => __NAMESPACE__ . '\\rest_guard',
				'callback'            => static function () {
					return rest_ensure_response(
						array(
							'ok'     => true,
							'places' => place_state(),
							'words'  => place_words(),
						)
					);
				},
			),
			array(
				'methods'             => 'POST',
				'permission_callback' => __NAMESPACE__ . '\\rest_guard',
				'callback'            => static function ( \WP_REST_Request $request ) {
					$name  = (string) ( $request->get_param( 'name' ) ?? '' );
					$where = (string) ( $request->get_param( 'where' ) ?? '' );

					return rest_ensure_response( command_run( 'place ' . $name . ' ' . $where, array( 'source' => 'http' ) ) );
				},
			),
		)
	);

	register_rest_route(
		'change-blocks/v1',
		'/hook',
		array(
			'methods'             => 'POST',
			'permission_callback' => '__return_true',
			'callback'            => __NAMESPACE__ . '\\rest_hook',
		)
	);
}

/**
 * May this call pass? A call with no user is 401, a call of a user without the
 * right is 403.
 *
 * @param \WP_REST_Request $request The call.
 * @return bool|\WP_Error
 */
function rest_guard( \WP_REST_Request $request ) {
	if ( ! is_user_logged_in() ) {
		return new \WP_Error(
			'rest_forbidden',
			desk_t( 'Ehhez a híváshez be kell jelentkezni.', 'This call needs a signed-in user.' ),
			array( 'status' => 401 )
		);
	}

	$line = (string) ( $request->get_param( 'cmd' ) ?? '' );

	if ( '' === $line ) {
		$line = (string) $request->get_header( 'X-Change-Command' );
	}

	$verb = strtolower( (string) ( command_tokens( $line )[0] ?? '' ) );
	$verb = 'theme' === $verb ? 'look' : $verb;
	$need = in_array( $verb, array( 'look', 'place', 'log', 'status' ), true ) ? 'manage_options' : 'edit_posts';

	if ( current_user_can( $need ) ) {
		return true;
	}

	return new \WP_Error(
		'rest_forbidden',
		desk_t( 'Nincs jogod ehhez a híváshoz.', 'You may not make this call.' ),
		array( 'status' => 403 )
	);
}

/**
 * The signed call of an actor: no user, one secret, one line.
 *
 * @param \WP_REST_Request $request The call.
 * @return \WP_REST_Response
 */
function rest_hook( \WP_REST_Request $request ): \WP_REST_Response {
	$body      = (string) $request->get_body();
	$stamp     = (string) $request->get_header( 'X-Change-Timestamp' );
	$nonce     = (string) $request->get_header( 'X-Change-Nonce' );
	$signature = (string) $request->get_header( 'X-Change-Signature' );
	$line      = (string) $request->get_header( 'X-Change-Command' );

	if ( '' === $line ) {
		$line = (string) ( $request->get_param( 'cmd' ) ?? '' );
	}

	if ( '' === $stamp || '' === $nonce || '' === $signature ) {
		return new \WP_REST_Response( command_deny( '', 'bad_signature', desk_t( 'A pecsét, a nonce és az aláírás kell.', 'The stamp, the nonce and the signature are needed.' ) ), 401 );
	}

	$fault = command_signature( $stamp, $nonce, $signature, $body );

	if ( '' !== $fault ) {
		$words = array(
			'bad_signature' => desk_t( 'Az aláírás nem stimmel.', 'The signature does not match.' ),
			'stale_stamp'   => desk_t( 'A hívás öt percnél öregebb.', 'The call is older than five minutes.' ),
			'used_nonce'    => desk_t( 'Ezt a hívást már láttuk.', 'This call arrived before.' ),
		);

		return new \WP_REST_Response( command_deny( '', $fault, $words[ $fault ] ?? $fault ), 401 );
	}

	return new \WP_REST_Response( command_run( $line, array( 'source' => 'hook' ) ), 200 );
}

/**
 * The rules of the readable URL.
 */
function readable_rules(): void {
	add_rewrite_rule( '^change-block/catalog/?$', 'index.php?change_block=catalog', 'top' );
	add_rewrite_rule( '^change-block/status/?$', 'index.php?change_block=status', 'top' );
	add_rewrite_rule( '^change-block/layout/([0-9]+)/?$', 'index.php?change_block=layout&cb_id=$matches[1]', 'top' );
	add_rewrite_rule( '^change-block/preview/([^/]+)/?(.*)$', 'index.php?change_block=preview&cb_block=$matches[1]&rest=$matches[2]', 'top' );

	add_rewrite_tag( '%change_block%', '([a-z]+)' );
	add_rewrite_tag( '%cb_id%', '([0-9]+)' );
	add_rewrite_tag( '%cb_block%', '([a-zA-Z0-9_-]+)' );
	add_rewrite_tag( '%rest%', '(.*)' );
}

/**
 * The answer of the readable URL: a query with no rewrite, or a plain path.
 */
function readable_answer(): void {
	// A query keeps its word in $_GET; a plain path keeps it in the query vars
	// of WordPress. Both arrive here.
	$what = isset( $_GET['change_block'] ) ? (string) $_GET['change_block'] : (string) get_query_var( 'change_block' );
	$what = sanitize_key( $what );

	if ( '' === $what ) {
		return;
	}

	$answer = array();

	switch ( $what ) {
		case 'catalog':
			$answer = catalog();
			break;

		case 'status':
			$answer = status();
			break;

		case 'layout':
			$page   = $_GET['id'] ?? get_query_var( 'cb_id' );
			$answer = command_run( 'list ' . (int) $page, array( 'source' => 'url' ) );
			break;

		case 'preview':
			$flags = array();
			$rest  = (string) ( $_GET['rest'] ?? get_query_var( 'rest' ) );

			foreach ( (array) $_GET as $key => $value ) {
				if ( in_array( (string) $key, array( 'change_block', 'block', 'rest' ), true ) || ! is_scalar( $value ) ) {
					continue;
				}

				$flags[] = sanitize_key( (string) $key ) . '=' . sanitize_text_field( (string) $value );
			}

			if ( '' !== $rest ) {
				foreach ( explode( '/', $rest ) as $pair ) {
					if ( false !== strpos( $pair, '=' ) ) {
						$bits    = explode( '=', $pair, 2 );
						$flags[] = sanitize_key( $bits[0] ) . '=' . sanitize_text_field( $bits[1] );
					}
				}
			}

			$block  = (string) ( $_GET['block'] ?? get_query_var( 'cb_block' ) );
			$answer = command_run( 'preview ' . sanitize_key( $block ) . ' ' . implode( ' ', $flags ), array( 'source' => 'url' ) );
			break;

		default:
			$answer = command_deny( '', 'bad_command', desk_t( 'A cím nem ismert.', 'That address is not known.' ), array( 'catalog', 'status', 'layout', 'preview' ) );
	}

	nocache_headers();
	header( 'Content-Type: application/json; charset=utf-8' );
	echo wp_json_encode( $answer );
	exit;
}
