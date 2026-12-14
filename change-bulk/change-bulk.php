<?php
/**
 * Plugin Name:       change bulk
 * Plugin URI:        https://github.com/change/change-bulk
 * Description:       Bulk approve and publish for the AI worker, on a plain WordPress. No settings, no custom post types. The worker submits posts over the REST API as drafts; a human selects them and picks "Publish (approve)".
 * Version:           0.1.0
 * Requires at least: 6.6
 * Requires PHP:      8.0
 * Author:            change
 * License:           MIT
 * License URI:       https://opensource.org/licenses/MIT
 * Text Domain:       change-bulk
 *
 * @package ChangeBulk
 */

declare( strict_types = 1 );

namespace ChangeBulk;

defined( 'ABSPATH' ) || exit;

/**
 * Application passwords over plain HTTP, for a site on loopback only.
 *
 * WordPress offers application passwords only over TLS or in a local
 * environment. A local test site on http://127.0.0.1 needs them for the AI
 * worker. The site binds to loopback, so the password does not cross a network.
 */
\add_filter(
	'wp_is_application_passwords_available',
	static function ( $available ) {
		if ( $available ) {
			return true;
		}
		return defined( 'CHANGE_APP_PASSWORDS_OVER_HTTP' ) && CHANGE_APP_PASSWORDS_OVER_HTTP;
	}
);

/**
 * The bulk action, on posts and on pages.
 */
function add_bulk_action( array $actions ): array {
	$actions['change_publish'] = __( 'Publish (approve)', 'change-bulk' );
	return $actions;
}
add_filter( 'bulk_actions-edit-post', __NAMESPACE__ . '\\add_bulk_action' );
add_filter( 'bulk_actions-edit-page', __NAMESPACE__ . '\\add_bulk_action' );

/**
 * Run the bulk action: set every selected item to publish, now.
 *
 * Drafts, pending and future items are all approved. The date moves to now, so
 * an approved item does not show a date in the past. Items the user may not
 * publish are skipped, not failed.
 */
function handle_bulk_action( string $redirect, string $action, array $ids ): string {
	if ( 'change_publish' !== $action ) {
		return $redirect;
	}

	$published = 0;
	$skipped   = 0;

	foreach ( $ids as $id ) {
		$id    = (int) $id;
		$post  = get_post( $id );
		$types = [ 'post' => 'publish_posts', 'page' => 'publish_pages' ];

		if ( ! $post || ! isset( $types[ $post->post_type ] ) || ! current_user_can( $types[ $post->post_type ] ) ) {
			$skipped++;
			continue;
		}

		if ( 'publish' === $post->post_status ) {
			continue;
		}

		$result = wp_update_post(
			[
				'ID'          => $id,
				'post_status' => 'publish',
				'post_date'   => current_time( 'mysql' ),
			],
			true
		);

		if ( is_wp_error( $result ) ) {
			$skipped++;
		} else {
			$published++;
		}
	}

	return add_query_arg(
		[
			'change_published' => $published,
			'change_skipped'   => $skipped,
		],
		$redirect
	);
}
add_filter( 'handle_bulk_actions-edit-post', __NAMESPACE__ . '\\handle_bulk_action', 10, 3 );
add_filter( 'handle_bulk_actions-edit-page', __NAMESPACE__ . '\\handle_bulk_action', 10, 3 );

/**
 * Say what the bulk action did.
 */
function bulk_notice(): void {
	if ( ! isset( $_GET['change_published'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		return;
	}

	$published = (int) $_GET['change_published']; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	$skipped   = isset( $_GET['change_skipped'] ) ? (int) $_GET['change_skipped'] : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

	printf(
		'<div class="notice notice-success is-dismissible"><p>%s</p></div>',
		esc_html(
			sprintf(
				/* translators: 1: published count, 2: skipped count */
				__( 'Published (approved): %1$d. Skipped: %2$d.', 'change-bulk' ),
				$published,
				$skipped
			)
		)
	);
}
add_action( 'admin_notices', __NAMESPACE__ . '\\bulk_notice' );

/**
 * Language
 * ========
 *
 * Every post can carry a language tag such as en-GB or ar-AE. It lives in the
 * post meta key _change_language and the REST API reads and writes it, so a
 * worker needs no admin screen for it.
 *
 *   GET  /wp-json/wp/v2/posts/<id>              -> change_language
 *   POST /wp-json/wp/v2/posts/<id>              <- {"change_language":"ar-AE"}
 *   GET  /wp-json/wp/v2/posts?change_language=ar-AE
 *   GET  /wp-json/change-bulk/v1/languages      -> counts per tag
 *   POST /wp-json/change-bulk/v1/language       <- {"ids":[1,2],"language":"ar-AE"}
 *
 * A post with no tag is in the site language, so a plain site needs no setting.
 */
const META_LANGUAGE = '_change_language';

/**
 * The site language as a tag: en_US becomes en-US.
 */
function site_tag(): string {
	return str_replace( '_', '-', (string) get_locale() );
}

/**
 * Check and tidy a tag. An empty string means "not a tag".
 */
function clean_tag( $value ): string {
	$parts = explode( '-', str_replace( '_', '-', trim( (string) $value ) ) );
	$lang  = strtolower( $parts[0] );

	if ( ! preg_match( '/^[a-z]{2,3}$/', $lang ) ) {
		return '';
	}

	if ( ! isset( $parts[1] ) || '' === $parts[1] ) {
		return $lang;
	}

	$region = strtoupper( $parts[1] );

	return preg_match( '/^[A-Z]{2}$/', $region ) ? $lang . '-' . $region : '';
}

/**
 * The language of a post, or the site language when it has none.
 */
function post_tag( int $id ): string {
	$tag = (string) get_post_meta( $id, META_LANGUAGE, true );

	return '' === $tag ? site_tag() : $tag;
}

/**
 * The field on every post, in the core REST API.
 */
add_action(
	'rest_api_init',
	static function (): void {
		register_rest_field(
			'post',
			'change_language',
			[
				'get_callback'    => static function ( $object ) {
					return post_tag( (int) $object['id'] );
				},
				'update_callback' => static function ( $value, $post ) {
					$tag = clean_tag( $value );

					if ( '' === $tag ) {
						return new \WP_Error(
							'change_bulk_bad_language',
							__( 'Use a language tag such as en-GB or ar-AE.', 'change-bulk' ),
							[ 'status' => 400 ]
						);
					}

					if ( ! current_user_can( 'edit_post', $post->ID ) ) {
						return new \WP_Error( 'change_bulk_forbidden', __( 'You may not edit this post.', 'change-bulk' ), [ 'status' => 403 ] );
					}

					update_post_meta( $post->ID, META_LANGUAGE, $tag );

					return true;
				},
				'schema'          => [
					'description' => __( 'The language of the story, such as en-GB or ar-AE.', 'change-bulk' ),
					'type'        => 'string',
					'context'     => [ 'view', 'edit' ],
				],
			]
		);

		register_rest_route(
			'change-bulk/v1',
			'/languages',
			[
				'methods'             => 'GET',
				'callback'            => __NAMESPACE__ . '\\languages_route',
				'permission_callback' => static function () {
					return current_user_can( 'edit_posts' );
				},
			]
		);

		register_rest_route(
			'change-bulk/v1',
			'/language',
			[
				'methods'             => 'POST',
				'callback'            => __NAMESPACE__ . '\\set_language_route',
				'permission_callback' => static function () {
					return current_user_can( 'edit_posts' );
				},
				'args'                => [
					'ids'      => [
						'required' => true,
						'type'     => 'array',
						'items'    => [ 'type' => 'integer' ],
					],
					'language' => [
						'required' => true,
						'type'     => 'string',
					],
				],
			]
		);
	}
);

/**
 * How many posts sit in each language.
 */
function languages_route(): \WP_REST_Response {
	global $wpdb;

	$rows = $wpdb->get_results(
		$wpdb->prepare(
			"SELECT pm.meta_value AS tag, COUNT(*) AS n
			 FROM {$wpdb->postmeta} pm
			 JOIN {$wpdb->posts} p ON p.ID = pm.post_id
			 WHERE pm.meta_key = %s AND p.post_type = 'post'
			   AND p.post_status IN ('publish','draft','pending','future')
			 GROUP BY pm.meta_value",
			META_LANGUAGE
		),
		ARRAY_A
	);

	$languages = [];

	foreach ( (array) $rows as $row ) {
		$tag = clean_tag( $row['tag'] );

		if ( '' === $tag ) {
			continue;
		}

		$languages[ $tag ] = ( $languages[ $tag ] ?? 0 ) + (int) $row['n'];
	}

	$missing = (int) $wpdb->get_var(
		"SELECT COUNT(*) FROM {$wpdb->posts} p
		 LEFT JOIN {$wpdb->postmeta} pm ON pm.post_id = p.ID AND pm.meta_key = '_change_language'
		 WHERE p.post_type = 'post' AND p.post_status IN ('publish','draft','pending','future')
		   AND pm.meta_id IS NULL"
	);

	$site = site_tag();

	if ( $missing > 0 ) {
		$languages[ $site ] = ( $languages[ $site ] ?? 0 ) + $missing;
	}

	return new \WP_REST_Response(
		[
			'site'      => $site,
			'languages' => $languages,
		],
		200
	);
}

/**
 * Set one language on many posts.
 */
function set_language_route( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
	$tag = clean_tag( $request['language'] );

	if ( '' === $tag ) {
		return new \WP_Error(
			'change_bulk_bad_language',
			__( 'Use a language tag such as en-GB or ar-AE.', 'change-bulk' ),
			[ 'status' => 400 ]
		);
	}

	$updated = 0;
	$skipped = [];

	foreach ( (array) $request['ids'] as $id ) {
		$id   = (int) $id;
		$post = get_post( $id );

		if ( ! $post || 'post' !== $post->post_type || ! current_user_can( 'edit_post', $id ) ) {
			$skipped[] = $id;
			continue;
		}

		update_post_meta( $id, META_LANGUAGE, $tag );
		$updated++;
	}

	return new \WP_REST_Response(
		[
			'language' => $tag,
			'updated'  => $updated,
			'skipped'  => $skipped,
		],
		200
	);
}

/**
 * Accept ?change_language=ar-AE on the posts list.
 */
add_filter(
	'rest_post_collection_params',
	static function ( array $params ): array {
		$params['change_language'] = [
			'description' => __( 'Only posts with this language tag, such as ar-AE.', 'change-bulk' ),
			'type'        => 'string',
		];

		return $params;
	}
);

/**
 * Turn that argument into a meta query.
 */
add_filter(
	'rest_post_query',
	static function ( array $args, $request ): array {
		$tag = clean_tag( $request->get_param( 'change_language' ) );

		if ( '' === $tag ) {
			return $args;
		}

		$args['meta_query'] = array_merge(
			(array) ( $args['meta_query'] ?? [] ),
			[
				[
					'key'   => META_LANGUAGE,
					'value' => $tag,
				],
			]
		);

		return $args;
	},
	10,
	2
);
