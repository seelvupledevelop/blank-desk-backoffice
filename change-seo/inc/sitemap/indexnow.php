<?php
/**
 * IndexNow: the desk tells Bing and Yandex about a new story at once.
 *
 * The engine needs a key file at the root of the site. The plugin writes the
 * key, answers the file, and sends the address of a story when it goes live.
 * The switch starts off: a site sends nothing until an editor turns it on.
 *
 * @package ChangeSeo
 */

declare( strict_types = 1 );

namespace ChangeSeo;

defined( 'ABSPATH' ) || exit;

/** The address of the IndexNow engine. */
const INDEXNOW_ENGINE = 'https://api.indexnow.org/indexnow';

/** The most answers the desk keeps. */
const INDEXNOW_LOG_MAX = 10;

/**
 * Is IndexNow on?
 */
function indexnow_on(): bool {
	return 1 === (int) setting( 'indexnow' ) && '' !== indexnow_key();
}

/**
 * The key of the site. The desk makes one when the switch turns on.
 */
function indexnow_key(): string {
	$key = (string) get_option( 'change_seo_indexnow_key', '' );

	if ( '' === $key && 1 === (int) setting( 'indexnow' ) ) {
		$key = indexnow_make_key();
	}

	return $key;
}

/**
 * A new key of the site.
 */
function indexnow_make_key(): string {
	$key = '';
	$raw = random_bytes( 16 );

	$key = bin2hex( $raw );

	update_option( 'change_seo_indexnow_key', $key, false );

	return $key;
}

/**
 * The address of the key file.
 */
function indexnow_key_url(): string {
	$key = indexnow_key();

	return '' === $key ? '' : home_url( '/' . $key . '.txt' );
}

/**
 * The host of the site, as IndexNow reads it.
 */
function indexnow_host(): string {
	return (string) wp_parse_url( home_url( '/' ), PHP_URL_HOST );
}

/**
 * Can the desk send to the engine? A local address cannot: the engine would
 * refuse it, and a message to it would be noise.
 */
function indexnow_host_ok(): bool {
	$host = strtolower( indexnow_host() );

	if ( '' === $host || false === strpos( $host, '.' ) ) {
		return false;
	}

	if ( in_array( $host, array( 'localhost', '127.0.0.1', '::1' ), true ) ) {
		return false;
	}

	foreach ( array( '.local', '.test', '.localhost', '.invalid', '.example' ) as $end ) {
		if ( $end === substr( $host, -strlen( $end ) ) ) {
			return false;
		}
	}

	return true;
}

/**
 * The message the engine takes.
 *
 * @param array<int, string> $urls The addresses.
 * @return array<string, mixed>
 */
function indexnow_payload( array $urls ): array {
	return array(
		'host'        => indexnow_host(),
		'key'         => indexnow_key(),
		'keyLocation' => indexnow_key_url(),
		'urlList'     => array_values( array_unique( array_filter( array_map( 'strval', $urls ) ) ) ),
	);
}

/**
 * The word of a send mode, for the screen.
 *
 * @param string $mode auto or manual.
 */
function mode_word( string $mode ): string {
	return 'auto' === $mode ? desk_t( 'automatikus', 'auto' ) : desk_t( 'kézi', 'manual' );
}

/**
 * The answers the desk keeps, the newest first.
 *
 * @return array<int, array<string, mixed>>
 */
function indexnow_logs(): array {
	$logs = get_option( 'change_seo_indexnow_log', array() );

	return is_array( $logs ) ? $logs : array();
}

/**
 * Keep one answer.
 *
 * @param array<string, mixed> $entry The answer.
 */
function indexnow_remember( array $entry ): void {
	$logs = indexnow_logs();

	array_unshift( $logs, $entry );

	update_option( 'change_seo_indexnow_log', array_slice( $logs, 0, INDEXNOW_LOG_MAX ), false );
}

/**
 * Tell the engine about addresses.
 *
 * A story that goes live sends in the background, so the save stays quick.
 * The screen and the command line send in front, so the answer can be read.
 *
 * @param array<int, string> $urls The addresses.
 * @param string             $mode auto or manual.
 * @return array{code: int, message: string, sent: bool}
 */
function indexnow_send( array $urls, string $mode = 'manual' ): array {
	$urls = array_values( array_unique( array_filter( array_map( 'strval', $urls ) ) ) );

	if ( array() === $urls ) {
		return array(
			'code'    => 0,
			'message' => desk_t( 'Nincs elküldhető hivatkozás.', 'There is no address to send.' ),
			'sent'    => false,
		);
	}

	$payload = indexnow_payload( $urls );

	/**
	 * An answer instead of a message to the engine. A test uses this, so the
	 * build of the desk never talks to the engine.
	 *
	 * @param array<string, mixed>|null $answer The answer, or null.
	 * @param array<string, mixed>      $payload The message.
	 * @param string                    $mode    auto or manual.
	 */
	$answer = apply_filters( 'change_seo_indexnow_response', null, $payload, $mode );

	if ( is_array( $answer ) ) {
		$result = array(
			'code'    => (int) ( $answer['code'] ?? 0 ),
			'message' => (string) ( $answer['message'] ?? '' ),
			'sent'    => true,
		);
	} elseif ( ! indexnow_host_ok() ) {
		$result = array(
			'code'    => 0,
			'message' => desk_t( 'A helyi címre nem küldhető.', 'A local address cannot be sent.' ),
			'sent'    => false,
		);
	} else {
		$response = wp_remote_post(
			INDEXNOW_ENGINE,
			array(
				'timeout'     => 'auto' === $mode ? 2 : 10,
				'blocking'    => 'auto' !== $mode,
				'redirection' => 2,
				'headers'     => array( 'Content-Type' => 'application/json; charset=utf-8' ),
				'body'        => (string) wp_json_encode( $payload ),
			)
		);

		if ( is_wp_error( $response ) ) {
			$result = array(
				'code'    => 0,
				'message' => $response->get_error_message(),
				'sent'    => false,
			);
		} else {
			$code     = (int) wp_remote_retrieve_response_code( $response );
			$result   = array(
				'code'    => $code,
				'message' => 'auto' === $mode
					? desk_t( 'Elküldve.', 'Sent.' )
					: trim( (string) wp_remote_retrieve_response_message( $response ) ),
				'sent'    => true,
			);
		}
	}

	indexnow_remember(
		array(
			'time'    => time(),
			'mode'    => $mode,
			'count'   => count( $urls ),
			'code'    => $result['code'],
			'message' => $result['message'],
		)
	);

	return $result;
}

/**
 * The story that just went live goes to the engine.
 *
 * @param string   $new  The new status.
 * @param string   $old  The old status.
 * @param \WP_Post $post Story.
 */
function indexnow_maybe_send( string $new, string $old, $post ): void {
	unset( $old );

	if ( 'publish' !== $new || ! $post instanceof \WP_Post ) {
		return;
	}

	if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || wp_is_post_revision( (int) $post->ID ) ) {
		return;
	}

	if ( ! indexnow_on() ) {
		return;
	}

	if ( ! in_array( (string) $post->post_type, sitemap_post_types(), true ) ) {
		return;
	}

	if ( is_excluded( (int) $post->ID ) ) {
		return;
	}

	/**
	 * The addresses of a story for the engine.
	 *
	 * @param array<int, string> $urls The addresses.
	 * @param \WP_Post           $post Story.
	 */
	$urls = (array) apply_filters( 'change_seo_indexnow_urls', array( (string) get_permalink( (int) $post->ID ) ), $post );

	indexnow_send( $urls, 'auto' );
}
add_action( 'transition_post_status', __NAMESPACE__ . '\indexnow_maybe_send', 20, 3 );

/**
 * The newest addresses of the desk: the front page and the last stories.
 *
 * @param int $count How many stories.
 * @return array<int, string>
 */
function indexnow_newest( int $count = 10 ): array {
	$posts = get_posts(
		array(
			'post_type'              => news_types(),
			'post_status'            => 'publish',
			'numberposts'            => max( 1, $count ),
			'orderby'                => 'date',
			'order'                  => 'DESC',
			'fields'                 => 'ids',
			'no_found_rows'          => true,
			'has_password'           => false,
			'update_post_term_cache' => false,
			'update_post_meta_cache' => false,
		)
	);

	$urls = array( home_url( '/' ) );

	foreach ( $posts as $post_id ) {
		$urls[] = (string) get_permalink( (int) $post_id );
	}

	return $urls;
}

/**
 * The state of the engine, for a theme or a report.
 *
 * @return array{on: bool, key: string, url: string, last: array<string, mixed>|null}
 */
function indexnow_state(): array {
	$logs = indexnow_logs();

	return array(
		'on'   => indexnow_on(),
		'key'  => indexnow_key(),
		'url'  => indexnow_key_url(),
		'last' => array() !== $logs ? $logs[0] : null,
	);
}
