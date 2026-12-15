<?php
/**
 * The command line: wp change-blocks <line>
 *
 * It runs the same function as the HTTP route and the readable URL. A person
 * on the server has the full trust of the server, so no user is needed here.
 *
 * @package ChangeBlocks
 */

declare( strict_types = 1 );

namespace ChangeBlocks;

defined( 'ABSPATH' ) || exit;

if ( defined( 'WP_CLI' ) && WP_CLI ) {
	\WP_CLI::add_command( 'change-blocks', __NAMESPACE__ . '\\cli_command' );
}

/**
 * One line from the terminal.
 *
 * ## OPTIONS
 *
 * <line>...
 * : The command, for example: add 12 ticker look=dark
 *
 * [--format=<format>]
 * : json prints the answer as JSON, table prints a table. --json is the short
 *   form of --format=json in the command line of WordPress.
 *
 * ## EXAMPLES
 *
 *     wp change-blocks catalog --json
 *     wp change-blocks add 12 ticker count=5 look=dark
 *
 * @param array<int, string>    $args  The words.
 * @param array<string, string> $flags The flags of the command line.
 */
function cli_command( array $args, array $flags ): void {
	$format = strtolower( (string) ( $flags['format'] ?? 'table' ) );
	$json   = 'json' === $format;
	unset( $flags['format'] );

	$line = implode( ' ', array_map( 'strval', $args ) );

	foreach ( $flags as $key => $value ) {
		$line .= ' ' . $key . '=' . ( is_bool( $value ) ? '1' : (string) $value );
	}

	$answer = command_run( $line, array( 'source' => 'cli' ) );

	if ( $json ) {
		\WP_CLI::line( (string) wp_json_encode( $answer ) );
	} else {
		$rows = array(
			array(
				'ok'       => empty( $answer['ok'] ) ? 'no' : 'yes',
				'verb'     => (string) ( $answer['verb'] ?? '' ),
				'post'     => (string) ( $answer['post'] ?? '' ),
				'block'    => (string) ( $answer['block'] ?? '' ),
				'block id' => (string) ( $answer['block_id'] ?? '' ),
				'revision' => (string) ( $answer['revision'] ?? '' ),
				'answer'   => (string) ( $answer['message'] ?? $answer['code'] ?? '' ),
			),
		);

		\WP_CLI\Utils\format_items( 'table', $rows, array( 'ok', 'verb', 'post', 'block', 'block id', 'revision', 'answer' ) );
	}

	if ( empty( $answer['ok'] ) ) {
		\WP_CLI::halt( 1 );
	}
}
