<?php
/**
 * Inbound webhook for Hermes AI: one signed POST runs one grid command.
 *
 * Route:  POST /wp-json/blank-desk/v1/grid-webhook
 * Header: x-signature = HMAC-SHA256 of the raw body (lower hex)
 * Secret: option bdg_webhook_secret, then bd_webhook_secret_grid, then
 *         bd_webhook_secret_hermes-grid, then bd_webhook_secret.
 * Body:   {"command":"grid-apply","params":{"key":"front","operations":[...],"note":"..."}}
 *         or {"command":"grid-apply","key":"front","operations":[...],"note":"..."}
 *
 * The command runs through the Hermes command runner when the automation
 * plugin is active, so the same permission gate, schema check and audit row
 * apply. The actor is the user in option bdg_webhook_user, else the first
 * site administrator. A repeated body returns replay=true.
 *
 * Outbound: a save emits grid.updated through bd_event_emit() when present.
 *
 * @package BlankDesk\Grid
 */

declare( strict_types = 1 );

namespace BlankDesk\Grid;

defined( 'ABSPATH' ) || exit;

add_action( 'rest_api_init', __NAMESPACE__ . '\\bdg_webhook_routes' );

/**
 * Register the grid webhook route.
 */
function bdg_webhook_routes(): void {
	register_rest_route(
		'blank-desk/v1',
		'/grid-webhook',
		array(
			'methods'             => 'POST',
			'permission_callback' => '__return_true',
			'callback'            => __NAMESPACE__ . '\\bdg_rest_webhook',
		)
	);
}

/**
 * The webhook secret. First non-empty option wins.
 */
function bdg_webhook_secret(): string {
	foreach ( array( 'bdg_webhook_secret', 'bd_webhook_secret_grid', 'bd_webhook_secret_hermes-grid', 'bd_webhook_secret' ) as $name ) {
		$value = (string) get_option( $name, '' );
		if ( '' !== $value ) {
			return $value;
		}
	}

	return '';
}

/**
 * The user the webhook acts as.
 */
function bdg_webhook_user(): int {
	$uid = absint( get_option( 'bdg_webhook_user', 0 ) );
	if ( $uid > 0 && get_userdata( $uid ) ) {
		return $uid;
	}
	$admins = get_users(
		array(
			'role'    => 'administrator',
			'number'  => 1,
			'orderby' => 'ID',
			'order'   => 'ASC',
			'fields'  => 'ID',
		)
	);

	return ! empty( $admins ) ? (int) $admins[0] : 0;
}

/**
 * POST /blank-desk/v1/grid-webhook.
 *
 * @param \WP_REST_Request $request Request.
 * @return array<string, mixed>|\WP_Error
 */
function bdg_rest_webhook( \WP_REST_Request $request ) {
	$body = (string) $request->get_body();
	$sig  = strtolower( trim( (string) $request->get_header( 'x-signature' ) ) );
	$secret = bdg_webhook_secret();
	if ( '' === $secret ) {
		return new \WP_Error( 'bdg_webhook_unconfigured', 'webhook secret is not set', array( 'status' => 503 ) );
	}
	if ( '' === $sig || ! hash_equals( hash_hmac( 'sha256', $body, $secret ), $sig ) ) {
		return new \WP_Error( 'bdg_bad_signature', 'Bad signature', array( 'status' => 401 ) );
	}
	$hash = hash( 'sha256', $body );
	$seen = (string) get_option( 'bdg_webhook_seen', '' );
	if ( '' !== $seen && str_contains( $seen, $hash ) ) {
		return array( 'ok' => true, 'replay' => true );
	}
	update_option( 'bdg_webhook_seen', substr( $seen . $hash . ',', -4096 ), false );

	$data = json_decode( $body, true );
	if ( ! is_array( $data ) ) {
		return new \WP_Error( 'bdg_bad_body', 'Body must be a JSON object', array( 'status' => 400 ) );
	}
	$command = sanitize_key( (string) ( $data['command'] ?? '' ) );
	$allowed = array( 'grid-list', 'grid-worksheet', 'grid-plan', 'grid-autoplan', 'grid-apply', 'grid-create', 'grid-restore' );
	if ( ! in_array( $command, $allowed, true ) ) {
		return new \WP_Error( 'bdg_bad_command', 'command must be one of: ' . implode( ', ', $allowed ), array( 'status' => 400 ) );
	}
	$params = isset( $data['params'] ) && is_array( $data['params'] ) ? $data['params'] : $data;
	unset( $params['command'] );

	$uid = bdg_webhook_user();
	if ( $uid < 1 ) {
		return new \WP_Error( 'bdg_webhook_no_user', 'No user for the webhook', array( 'status' => 503 ) );
	}

	if ( function_exists( 'bd_automation_run_ai_command' ) ) {
		$out = bd_automation_run_ai_command( $command, $uid, $params, 'webhook' );
	} else {
		$out = bdg_webhook_run_local( $command, $uid, $params );
	}
	if ( function_exists( 'bd_activity_record' ) ) {
		bd_activity_record(
			array(
				'event'       => 'grid_webhook',
				'user_id'     => $uid,
				'target'      => bdg_clean_key( (string) ( $params['key'] ?? '' ) ),
				'description' => $command,
			)
		);
	}
	if ( is_wp_error( $out ) ) {
		$err = $out->get_error_data();
		$status = is_array( $err ) && isset( $err['status'] ) ? (int) $err['status'] : 400;
		return new \WP_Error( $out->get_error_code(), $out->get_error_message(), array( 'status' => $status ) );
	}

	return array(
		'ok'      => true,
		'command' => $command,
		'actor'   => $uid,
		'result'  => $out,
	);
}

/**
 * Run one grid command without the automation plugin. Needs an editor user.
 *
 * @param string              $command Command name.
 * @param int                 $uid     User ID.
 * @param array<string,mixed> $params  Parameters.
 * @return array<string, mixed>|\WP_Error
 */
function bdg_webhook_run_local( string $command, int $uid, array $params ) {
	if ( ! user_can( $uid, 'edit_posts' ) && ! user_can( $uid, 'manage_options' ) ) {
		return new \WP_Error( 'bdg_denied', 'Denied', array( 'status' => 403 ) );
	}
	$req = new \WP_REST_Request( 'POST', '/blank-desk/v1/grids/' . (string) ( $params['key'] ?? '' ) );
	foreach ( $params as $k => $v ) {
		$req->set_param( $k, $v );
	}
	$previous = get_current_user_id();
	wp_set_current_user( $uid );
	try {
		switch ( $command ) {
			case 'grid-list':
				return bdg_rest_list( $req );
			case 'grid-worksheet':
				return bdg_rest_worksheet( $req );
			case 'grid-plan':
				return bdg_rest_plan( $req );
			case 'grid-autoplan':
				return bdg_rest_autoplan( $req );
			case 'grid-apply':
				return bdg_rest_apply( $req );
			case 'grid-create':
				$req->set_param( 'key', (string) ( $params['key'] ?? '' ) );
				return bdg_rest_create( $req );
			case 'grid-restore':
				return bdg_rest_restore( $req );
		}

		return new \WP_Error( 'bdg_bad_command', 'Unknown command', array( 'status' => 400 ) );
	} finally {
		if ( $previous !== $uid ) {
			wp_set_current_user( $previous );
		}
	}
}

/**
 * Tell the AI webhook manifest about the grid route and event.
 *
 * @param mixed $manifest Manifest.
 * @return array<string, mixed>
 */
function bdg_events_manifest_add( $manifest ): array {
	$manifest = is_array( $manifest ) ? $manifest : array();
	if ( ! isset( $manifest['inbound'] ) || ! is_array( $manifest['inbound'] ) ) {
		$manifest['inbound'] = array();
	}
	$manifest['inbound']['grid'] = array(
		'route'     => 'POST /wp-json/blank-desk/v1/grid-webhook',
		'signature' => 'HMAC-SHA256 of the raw body in x-signature. Secret: option bdg_webhook_secret (falls back to bd_webhook_secret_grid, bd_webhook_secret_hermes-grid, bd_webhook_secret).',
		'body'      => array( 'command' => 'grid-list|grid-worksheet|grid-plan|grid-autoplan|grid-apply|grid-create|grid-restore', 'params' => 'command parameters' ),
		'actor'     => 'option bdg_webhook_user, else the first site administrator',
		'replay'    => 'A repeated body hash returns replay=true.',
	);
	if ( isset( $manifest['outbound']['events'] ) && is_array( $manifest['outbound']['events'] ) ) {
		$manifest['outbound']['events']['grid.updated'] = 'A page grid was saved (key, version, element count).';
	}

	return $manifest;
}
add_filter( 'bd_events_manifest', __NAMESPACE__ . '\\bdg_events_manifest_add' );
