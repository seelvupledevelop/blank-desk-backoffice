<?php
/**
 * The command door: one plain line, one answer, from the command line, the
 * HTTP route, the readable URL or the signed hook.
 *
 * The door is narrow on purpose. A line may name a known block and its known
 * settings. It cannot carry HTML, a theme, a user or a publish. Every real
 * write becomes one WordPress revision, every line is in the log, and one user
 * may write sixty times an hour.
 *
 * @package ChangeBlocks
 */

declare( strict_types = 1 );

namespace ChangeBlocks;

defined( 'ABSPATH' ) || exit;

const LOG_OPTION     = 'change_blocks_log';
const COMMAND_LIMIT  = 60;
const LOG_ROWS       = 50;
const SECRET_NAME    = 'CHANGE_BLOCKS_SECRET';

/**
 * The settings a command may write, for each block, as the table of the
 * plugin holds them. A flag that is not in this list is refused.
 *
 * @param string $name The block name.
 * @return array<int, string>
 */
function command_settings( string $name ): array {
	$specs = block_specs();

	if ( ! isset( $specs[ $name ] ) ) {
		return array();
	}

	return array_keys( $specs[ $name ]['attributes'] );
}

/**
 * The short names a person types, and the setting they fill.
 *
 * @return array<string, string>
 */
function command_aliases(): array {
	return array(
		'link'     => 'linkText',
		'linkurl'  => 'linkUrl',
		'link_url' => 'linkUrl',
		'linktext' => 'linkText',
		'url'      => 'linkUrl',
		'id'       => 'cbId',
	);
}

/**
 * The verbs of the door.
 *
 * @return array<int, string>
 */
function command_verbs(): array {
	return array( 'catalog', 'status', 'list', 'show', 'add', 'update', 'move', 'remove', 'preview', 'look', 'place', 'reset', 'log' );
}

/**
 * The verbs that change something.
 *
 * @return array<int, string>
 */
function command_writes(): array {
	return array( 'add', 'update', 'move', 'remove', 'look', 'place', 'reset' );
}

/**
 * Cut a line into words, and keep a quoted value as one word.
 *
 * @param string $line The line after the command name.
 * @return array<int, string>
 */
function command_tokens( string $line ): array {
	$found = array();

	preg_match_all( '/[^\s"\']+=(?:"[^"]*"|\'[^\']*\')|"[^"]*"|\'[^\']*\'|[^\s]+/', $line, $found );

	$tokens = array();

	foreach ( $found[0] as $token ) {
		if ( false !== strpos( $token, '=' ) ) {
			$pair            = explode( '=', $token, 2 );
			$tokens[]        = $pair[0] . '=' . command_unquote( $pair[1] );
		} else {
			$tokens[] = command_unquote( $token );
		}
	}

	return $tokens;
}

/**
 * Take the quotes off one word.
 *
 * @param string $word The word.
 */
function command_unquote( string $word ): string {
	$word  = trim( $word );
	$first = substr( $word, 0, 1 );

	if ( ( '"' === $first || "'" === $first ) && substr( $word, -1 ) === $first ) {
		return substr( $word, 1, -1 );
	}

	return $word;
}

/**
 * An answer of the door, the shape every surface prints.
 *
 * @param string               $verb  The verb.
 * @param array<string, mixed> $extra More fields.
 * @return array<string, mixed>
 */
function command_answer( string $verb, array $extra = array() ): array {
	return array_merge(
		array(
			'ok'           => true,
			'verb'         => $verb,
			'post'         => 0,
			'block'        => '',
			'block_id'     => '',
			'revision'     => 0,
			'dry'          => false,
			'message'      => '',
			'html_preview' => '',
		),
		$extra
	);
}

/**
 * A refusal: the code, the words of the desk and a hint the agent can use.
 *
 * @param string             $verb    The verb.
 * @param string             $code    The failure code.
 * @param string             $message The words.
 * @param array<int, string> $hint    What the agent may try.
 * @return array<string, mixed>
 */
function command_deny( string $verb, string $code, string $message, array $hint = array() ): array {
	return array(
		'ok'      => false,
		'verb'    => $verb,
		'code'    => $code,
		'message' => $message,
		'hint'    => $hint,
	);
}

/**
 * Run one line, from any surface.
 *
 * @param string               $line    The line after the command name.
 * @param array<string, mixed> $options source (cli, http, hook, url) and dry.
 * @return array<string, mixed>
 */
function command_run( string $line, array $options = array() ): array {
	$source = (string) ( $options['source'] ?? 'http' );
	$tokens = command_tokens( (string) $line );

	if ( array() === $tokens ) {
		return command_deny( '', 'bad_command', desk_t( 'Az üres sor nem parancs.', 'An empty line is not a command.' ), command_verbs() );
	}

	$verb = strtolower( (string) array_shift( $tokens ) );
	$args = array();
	$flags = array();

	foreach ( $tokens as $token ) {
		if ( false !== strpos( $token, '=' ) ) {
			$pair           = explode( '=', $token, 2 );
			$flags[ strtolower( $pair[0] ) ] = $pair[1];
		} else {
			$args[] = $token;
		}
	}

	// The easy words of the desk.
	$easy = array(
		'theme'             => 'look',
		'theme-grad'        => 'look',
		'theme-light'       => 'look',
		'theme-traditional' => 'look',
		'theme-dark'        => 'look',
	);

	if ( isset( $easy[ $verb ] ) ) {
		if ( 'look' === $verb ) {
			$args = array( str_replace( 'theme-', '', $verb ) );
		}
		$verb = $easy[ $verb ];
	}

	if ( ! in_array( $verb, command_verbs(), true ) ) {
		$answer = command_deny(
			$verb,
			'bad_command',
			/* translators: %s: the verb a person typed. */
			sprintf( desk_t( 'Nincs ilyen ige: %s.', 'That verb is not known: %s.' ), $verb ),
			command_verbs()
		);

		command_log_add( $line, $answer, $source, isset( $args[0] ) && is_numeric( $args[0] ) ? (int) $args[0] : 0 );

		return $answer;
	}

	$dry = isset( $flags['dry'] ) && shortcode_flag( (string) $flags['dry'] );

	if ( blocks_layout_locked() && in_array( $verb, command_writes(), true ) && ! $dry ) {
		$answer = command_deny(
			$verb,
			'layout_locked',
			desk_t( 'Az elrendezés zárolva van. Oldd fel az Eclectic Theme Editorban.', 'The layout is locked. Unlock it in the Eclectic Theme Editor.' ),
			array( 'theme editor' )
		);
		command_log_add( $line, $answer, $source, isset( $args[0] ) && is_numeric( $args[0] ) ? (int) $args[0] : 0 );

		return $answer;
	}

	$refused = command_rights( $verb, $args, $source );

	if ( '' !== $refused ) {
		return command_deny( $verb, 'no_right', $refused );
	}

	if ( in_array( $verb, command_writes(), true ) && ! $dry && ! in_array( $source, array( 'cli', 'hook' ), true ) && 0 === (int) get_current_user_id() ) {
		return command_deny( $verb, 'no_right', desk_t( 'Ehhez be kell jelentkezni.', 'You must sign in for this.' ) );
	}

	if ( in_array( $verb, command_writes(), true ) && ! $dry && ! command_rate_ok() ) {
		return command_deny(
			$verb,
			'rate_limited',
			desk_t( 'Egy órában hatvannál több írás nem megy.', 'More than sixty writes an hour do not pass.' ),
			array( 'wait an hour' )
		);
	}

	$answer = command_do( $verb, $args, $flags, $dry, $source );

	if ( in_array( $verb, command_writes(), true ) && ! $dry ) {
		command_rate_add();
	}

	if ( in_array( $verb, command_writes(), true ) || empty( $answer['ok'] ) ) {
		$page = (int) ( $answer['post'] ?? 0 );

		if ( 0 === $page && isset( $args[0] ) && is_numeric( $args[0] ) ) {
			$page = (int) $args[0];
		}

		command_log_add( $line, $answer, $source, $page );
	}

	return $answer;
}

/**
 * May this user run this verb? The answer is an empty string when the user
 * may; otherwise it is the words of the refusal.
 *
 * @param string             $verb   The verb.
 * @param array<int, string> $args   The words after the verb.
 * @param string             $source Where the line came from.
 */
function command_rights( string $verb, array $args, string $source ): string {
	// The shell of the server and a call with the shared secret carry their
	// own trust. No WordPress user is involved in either.
	if ( 'cli' === $source || 'hook' === $source ) {
		return '';
	}

	// The readable URL shows one block as HTML, the same HTML a reader sees on
	// a public page. A page under repair stays closed to it.
	if ( 'url' === $source && 'preview' === $verb ) {
		return '';
	}

	$needs_options = in_array( $verb, array( 'look', 'place', 'log', 'status' ), true );

	if ( $needs_options ) {
		return current_user_can( 'manage_options' ) ? '' : desk_t( 'Ehhez kezelői jog kell.', 'This needs the manager right.' );
	}

	if ( ! current_user_can( 'edit_posts' ) ) {
		return desk_t( 'Ehhez szerkesztői jog kell.', 'This needs the right to edit a story.' );
	}

	if ( in_array( $verb, array( 'list', 'show', 'add', 'update', 'move', 'remove', 'reset' ), true ) && isset( $args[0] ) ) {
		$post = (int) $args[0];

		if ( $post > 0 && ! current_user_can( 'edit_post', $post ) ) {
			return desk_t( 'Ezt az oldalt nem szerkesztheted.', 'You may not edit this page.' );
		}
	}

	return '';
}

/**
 * The switch of the rate limit, one hour long.
 *
 * @param int $user The user.
 */
function command_rate_key( int $user ): string {
	return 'change_blocks_rate_' . $user;
}

/**
 * May this user write now?
 */
function command_rate_ok(): bool {
	$value = get_transient( command_rate_key( (int) get_current_user_id() ) );

	if ( ! is_array( $value ) ) {
		return true;
	}

	return (int) ( $value['count'] ?? 0 ) < COMMAND_LIMIT;
}

/**
 * Count one write.
 */
function command_rate_add(): void {
	$key   = command_rate_key( (int) get_current_user_id() );
	$value = get_transient( $key );
	$count = is_array( $value ) ? (int) ( $value['count'] ?? 0 ) : 0;

	set_transient( $key, array( 'count' => $count + 1 ), HOUR_IN_SECONDS );
}

/**
 * The log of the last fifty commands, newest first.
 *
 * @return array<int, array<string, mixed>>
 */
function command_log(): array {
	$rows = get_option( LOG_OPTION, array() );

	return is_array( $rows ) ? array_values( $rows ) : array();
}

/**
 * Add one row to the log.
 *
 * @param string               $line   The line as it arrived.
 * @param array<string, mixed> $answer The answer of the door.
 * @param string               $source Where the line came from.
 * @param int                  $page   The page of the line, when there is one.
 */
function command_log_add( string $line, array $answer, string $source, int $page = 0 ): void {
	$user  = wp_get_current_user();
	$rows  = command_log();
	$row   = array(
		'time'     => time(),
		'who'      => (int) $user->ID,
		'name'     => (string) $user->user_login,
		'source'   => $source,
		'line'     => substr( $line, 0, 200 ),
		'post'     => 0 !== $page ? $page : (int) ( $answer['post'] ?? 0 ),
		'block'    => (string) ( $answer['block'] ?? '' ),
		'revision' => (int) ( $answer['revision'] ?? 0 ),
		'ok'       => ! empty( $answer['ok'] ),
		'code'     => (string) ( $answer['code'] ?? '' ),
		'message'  => (string) ( $answer['message'] ?? '' ),
	);

	array_unshift( $rows, $row );
	$rows = array_slice( $rows, 0, LOG_ROWS );

	update_option( LOG_OPTION, $rows, false );
}

/**
 * One page, or a refusal.
 *
 * @param string $verb The verb, for the refusal.
 * @param mixed  $id   The page id.
 * @return array<string, mixed>|\WP_Post
 */
function command_post( string $verb, $id ) {
	$post = get_post( (int) $id );

	if ( ! $post instanceof \WP_Post || ! in_array( (string) $post->post_type, array( 'post', 'page' ), true ) ) {
		return command_deny(
			$verb,
			'no_post',
			/* translators: %s: the page id. */
			sprintf( desk_t( 'Nincs ilyen oldal: %s.', 'There is no page with that id: %s.' ), (string) $id ),
			array( 'status' )
		);
	}

	return $post;
}

/**
 * The blocks of a page, with their ids.
 *
 * @param \WP_Post $post The page.
 * @param bool     $fill Write a short id into a block that has none.
 */
function command_blocks( \WP_Post $post, bool $fill = false ): array {
	$blocks = parse_blocks( (string) $post->post_content );
	$out    = array();

	foreach ( $blocks as $index => $block ) {
		$name = (string) ( $block['blockName'] ?? '' );

		if ( 0 !== strpos( $name, 'change/blocks-' ) ) {
			$out[] = $block;
			continue;
		}

		if ( $fill && empty( $block['attrs']['cbId'] ) ) {
			$block['attrs']['cbId'] = command_new_id( $blocks );
		}

		$out[] = $block;
	}

	return $out;
}

/**
 * A short id that the page does not hold yet.
 *
 * @param array<int, array<string, mixed>> $blocks The blocks of the page.
 */
function command_new_id( array $blocks ): string {
	$have = array();

	foreach ( $blocks as $block ) {
		if ( ! empty( $block['attrs']['cbId'] ) ) {
			$have[] = (string) $block['attrs']['cbId'];
		}
	}

	do {
		$id = substr( bin2hex( random_bytes( 3 ) ), 0, 4 );
	} while ( in_array( $id, $have, true ) );

	return $id;
}

/**
 * The place of one block among the blocks of the plugin, from one.
 *
 * @param array<int, array<string, mixed>> $blocks The blocks of the page.
 * @param string                           $id     The short id.
 */
function command_find( array $blocks, string $id ): int {
	$place = 0;

	foreach ( $blocks as $index => $block ) {
		if ( 0 !== strpos( (string) ( $block['blockName'] ?? '' ), 'change/blocks-' ) ) {
			continue;
		}

		++$place;

		if ( (string) ( $block['attrs']['cbId'] ?? '' ) === $id ) {
			return (int) $index;
		}
	}

	return -1;
}

/**
 * A block name from a short word: ticker, grid or change/blocks-grid.
 *
 * @param string $word The word.
 */
function command_block( string $word ): string {
	$name = block_name( $word );

	return $name;
}

/**
 * The settings of a block from the flags of a line, cleaned one by one.
 *
 * @param string                $verb  The verb, for the refusal.
 * @param string                $name  The block.
 * @param array<string, string> $flags The flags.
 * @return array<string, mixed>|array<int, mixed>
 */
function command_attrs( string $verb, string $name, array $flags ) {
	$specs    = block_specs()[ $name ]['attributes'] ?? array();
	$aliases  = command_aliases();
	$settings = array();

	foreach ( $flags as $key => $value ) {
		if ( in_array( $key, array( 'dry', 'pos' ), true ) ) {
			continue;
		}

		$target = $aliases[ $key ] ?? $key;

		if ( ! isset( $specs[ $target ] ) ) {
			return command_deny(
				$verb,
				'unknown_setting',
				/* translators: 1: the setting, 2: the block. */
				sprintf( desk_t( 'A blokkban nincs ilyen beállítás: %1$s (%2$s).', 'The block has no such setting: %1$s (%2$s).' ), $key, $name ),
				command_settings( $name )
			);
		}

		$type   = (string) ( $specs[ $target ]['type'] ?? 'string' );
		$answer = command_value( $verb, $name, $target, $type, (string) $value );

		if ( is_array( $answer ) ) {
			return $answer;
		}

		$settings[ $target ] = $answer;
	}

	return $settings;
}

/**
 * One value, kept inside the words and the range of its setting.
 *
 * @param string $verb  The verb, for the refusal.
 * @param string $name  The block.
 * @param string $key   The setting.
 * @param string $type  number, boolean or string.
 * @param string $value The value a person typed.
 * @return array<string, mixed>|int|bool|string
 */
function command_value( string $verb, string $name, string $key, string $type, string $value ) {
	if ( 'number' === $type ) {
		if ( ! is_numeric( $value ) ) {
			return command_deny(
				$verb,
				'bad_value',
				/* translators: 1: the setting, 2: the value. */
				sprintf( desk_t( 'A(z) %1$s szám kell legyen, nem ez: %2$s.', 'The %1$s must be a number, not this: %2$s.' ), $key, $value ),
				array( $key )
			);
		}

		$number = (int) $value;

		if ( 'count' === $key && ( $number < 1 || $number > MAX_COUNT ) ) {
			return command_deny( $verb, 'bad_value', sprintf( desk_t( '%1$s: 1 és %2$d között.', '%1$s: between 1 and %2$d.' ), $key, MAX_COUNT ), array( 'count' ) );
		}

		if ( 'columns' === $key && ! in_array( $number, array( 2, 3, 4 ), true ) ) {
			return command_deny( $verb, 'bad_value', desk_t( 'A columns 2, 3 vagy 4.', 'columns is 2, 3 or 4.' ), array( 'columns' ) );
		}

		if ( 'speed' === $key && 'change/blocks-market-ticker' === $name && ( $number < 15 || $number > 120 ) ) {
			return command_deny( $verb, 'bad_value', desk_t( 'A sebesség 15 és 120 másodperc között.', 'The speed is 15 to 120 seconds.' ), array( 'speed' ) );
		}

		return $number;
	}

	if ( 'boolean' === $type ) {
		return shortcode_flag( $value );
	}

	$words = array(
		'look'   => array_merge( array_keys( looks() ), array_keys( look_aliases() ) ),
		'effect' => array( 'shine', 'gradient', 'both', 'off', 'plain' ),
		'mode'   => array( 'arrows', 'side', 'auto', 'plain' ),
		'speed'  => array( 'slow', 'normal', 'fast', '15', '120' ),
		'kind'   => array_merge( MARKET_KINDS, array( 'stocks', 'crypto' ) ),
		'layout' => MARKET_LAYOUT,
	);

	if ( isset( $words[ $key ] ) ) {
		$clean = strtolower( trim( $value ) );

		if ( 'speed' === $key && 'change/blocks-market-ticker' === $name ) {
			return $value;
		}

		if ( ! in_array( $clean, $words[ $key ], true ) ) {
			return command_deny(
				$verb,
				'bad_value',
				/* translators: 1: the setting, 2: the value. */
				sprintf( desk_t( 'A(z) %1$s nem lehet ez: %2$s.', 'The %1$s cannot be this: %2$s.' ), $key, $value ),
				$words[ $key ]
			);
		}

		return 'look' === $key ? resolve_look( $clean ) : $clean;
	}

	if ( 'cbId' === $key ) {
		return safe_id( $value );
	}

	return sanitize_text_field( $value );
}

/**
 * Run one verb.
 *
 * @param string                $verb   The verb.
 * @param array<int, string>    $args   The words.
 * @param array<string, string> $flags  The settings.
 * @param bool                  $dry    A rehearsal.
 * @param string                $source Where the line came from.
 * @return array<string, mixed>
 */
function command_do( string $verb, array $args, array $flags, bool $dry, string $source ): array {
	$name = (string) ( $args[0] ?? '' );

	switch ( $verb ) {
		case 'catalog':
			return command_answer( $verb, array( 'message' => desk_t( 'A katalógus.', 'The catalogue.' ), 'catalog' => catalog() ) );

		case 'status':
			return command_answer( $verb, array( 'message' => desk_t( 'A hírlap állapota.', 'The state of the desk.' ), 'status' => status() ) );

		case 'log':
			$rows = command_log();
			$many = max( 1, min( LOG_ROWS, (int) ( $args[0] ?? LOG_ROWS ) ) );

			return command_answer( $verb, array( 'message' => desk_t( 'A napló.', 'The log.' ), 'rows' => array_slice( $rows, 0, $many ) ) );

		case 'look':
			return command_look( $verb, $name, $dry );

		case 'place':
			return command_place( $verb, $name, (string) ( $args[1] ?? '' ), $flags, $dry );

		case 'preview':
			return command_preview( $verb, $name, $flags );

		case 'list':
			return command_list( $verb, $name, $dry );

		case 'show':
			return command_show( $verb, $name, (string) ( $args[1] ?? '' ) );

		case 'add':
			return command_add( $verb, $name, (string) ( $args[1] ?? '' ), $flags, $dry );

		case 'update':
			return command_update( $verb, $name, (string) ( $args[1] ?? '' ), $flags, $dry );

		case 'move':
			return command_move( $verb, $name, (string) ( $args[1] ?? '' ), $flags, $dry );

		case 'remove':
			return command_remove( $verb, $name, (string) ( $args[1] ?? '' ), $dry );

		case 'reset':
			return command_reset( $verb, $name, (string) ( $args[1] ?? '' ), $dry );
	}

	return command_deny( $verb, 'bad_command', desk_t( 'Nincs ilyen ige.', 'That verb is not known.' ), command_verbs() );
}

/**
 * The look of the desk.
 *
 * @param string $verb The verb.
 * @param string $word The look.
 * @param bool   $dry  A rehearsal.
 * @return array<string, mixed>
 */
function command_look( string $verb, string $word, bool $dry ): array {
	if ( '' === $word ) {
		return command_deny( $verb, 'bad_value', desk_t( 'Mondd meg a megjelenést: traditional, light vagy dark.', 'Name the look: traditional, light or dark.' ), array_keys( looks() ) );
	}

	$look = resolve_look( $word );
	$old  = default_look();

	if ( $dry ) {
		return command_answer(
			$verb,
			array(
				'dry'     => true,
				'message' => sprintf( desk_t( 'Próba: a megjelenés %s lenne.', 'Rehearsal: the look would be %s.' ), $look ),
				'look'    => $look,
			)
		);
	}

	update_option( LOOK_OPTION, $look );

	return command_answer(
		$verb,
		array(
			'message' => sprintf( desk_t( 'A megjelenés %1$s lett (előtte %2$s).', 'The look is %1$s now (it was %2$s).' ), $look, $old ),
			'look'    => $look,
		)
	);
}

/**
 * Put a tape in a place, or take it off.
 *
 * @param string                $verb  The verb.
 * @param string                $name  The tape.
 * @param string                $where The place.
 * @param array<string, string> $flags kind, label, speed, look.
 * @param bool                  $dry   A rehearsal.
 * @return array<string, mixed>
 */
function command_place( string $verb, string $name, string $where, array $flags, bool $dry ): array {
	$name  = sanitize_key( str_replace( '_', '-', $name ) );
	$where = sanitize_key( $where );
	$names = array( 'market-ticker', 'market_ticker', 'market', 'news-ticker', 'news_ticker', 'news' );

	if ( ! in_array( $name, $names, true ) ) {
		return command_deny( $verb, 'unknown_block', desk_t( 'Csak piaci vagy hírszalag mehet helyre.', 'Only a market tape or a news tape goes into a place.' ), array( 'market-ticker', 'news-ticker' ) );
	}

	if ( 0 === strpos( $name, 'market' ) ) {
		$name = 'market-ticker';
	} else {
		$name = 'news-ticker';
	}

	if ( ! in_array( $where, PLACES, true ) ) {
		return command_deny( $verb, 'bad_value', desk_t( 'A hely: inside, top, side-left, side-right vagy off.', 'The place is inside, top, side-left, side-right or off.' ), PLACES );
	}

	$speed = trim( (string) ( $flags['speed'] ?? '' ) );

	if ( '' !== $speed ) {
		if ( 'news-ticker' === $name ) {
			if ( ! in_array( strtolower( $speed ), place_speeds_word(), true ) ) {
				return command_deny( $verb, 'bad_value', desk_t( 'A hírszalag sebessége slow, normal vagy fast.', 'The speed of the news tape is slow, normal or fast.' ), place_speeds_word() );
			}
		} elseif ( ! is_numeric( $speed ) || (int) $speed < 15 || (int) $speed > 120 ) {
			return command_deny( $verb, 'bad_value', desk_t( 'A piaci szalag sebessége 15 és 120 másodperc között.', 'The speed of the price tape is 15 to 120 seconds.' ), array( '15', '45', '120' ) );
		}
	}

	$entry = array(
		'tape'  => $name,
		'kind'  => market_kind( (string) ( $flags['kind'] ?? 'all' ) ),
		'label' => sanitize_text_field( (string) ( $flags['label'] ?? '' ) ),
		'speed' => place_speed( $name, $speed ),
		'look'  => resolve_look( (string) ( $flags['look'] ?? 'default' ) ),
	);

	if ( $dry ) {
		return command_answer( $verb, array( 'dry' => true, 'message' => sprintf( desk_t( 'Próba: a(z) %1$s a(z) %2$s helyre menne.', 'Rehearsal: the %1$s would go to the %2$s place.' ), $name, $where ) ) );
	}

	$state = array();

	foreach ( place_state() as $place => $held ) {
		if ( (string) $held['tape'] !== $name && $place !== $where ) {
			$state[ $place ] = $held;
		}
	}

	if ( 'off' !== $where && 'inside' !== $where ) {
		$state[ $where ] = $entry;
	}

	update_option( PLACE_OPTION, $state );

	return command_answer(
		$verb,
		array(
			'message' => 'off' === $where
				? sprintf( desk_t( 'A(z) %s szalag lekerült a helyéről.', 'The %s tape is off its place.' ), $name )
				: sprintf( desk_t( 'A(z) %1$s a(z) %2$s helyre került.', 'The %1$s is in the %2$s place.' ), $name, $where ),
			'place'   => $where,
			'tape'    => $name,
		)
	);
}

/**
 * The HTML of a block, written nowhere.
 *
 * @param string                $verb  The verb.
 * @param string                $word  The block.
 * @param array<string, string> $flags The settings.
 * @return array<string, mixed>
 */
function command_preview( string $verb, string $word, array $flags ): array {
	$name = command_block( $word );

	if ( '' === $name ) {
		return command_deny( $verb, 'unknown_block', sprintf( desk_t( 'Nincs ilyen blokk: %s.', 'That block is not known: %s.' ), $word ), array_keys( block_specs() ) );
	}

	$attrs = command_attrs( $verb, $name, $flags );

	if ( isset( $attrs['ok'] ) ) {
		return $attrs;
	}

	$html = dispatch( $name, $attrs );

	return command_answer(
		$verb,
		array(
			'block'        => $name,
			'dry'          => true,
			'message'      => desk_t( 'A blokk HTML-je.', 'The HTML of the block.' ),
			'html_preview' => $html,
		)
	);
}

/**
 * The blocks of a page, in order.
 *
 * @param string $verb The verb.
 * @param string $id   The page id.
 * @param bool   $dry  A rehearsal.
 * @return array<string, mixed>
 */
function command_list( string $verb, string $id, bool $dry ): array {
	$post = command_post( $verb, $id );

	if ( is_array( $post ) ) {
		return $post;
	}

	$blocks = command_blocks( $post, false );
	$needs  = false;

	foreach ( $blocks as $block ) {
		if ( 0 === strpos( (string) ( $block['blockName'] ?? '' ), 'change/blocks-' ) && empty( $block['attrs']['cbId'] ) ) {
			$needs = true;
			break;
		}
	}

	$revision = 0;

	if ( $needs && ! $dry ) {
		$blocks   = command_blocks( $post, true );
		$revision = command_write( $post, $blocks );
	}

	$rows  = array();
	$place = 0;

	foreach ( $blocks as $block ) {
		$name = (string) ( $block['blockName'] ?? '' );

		if ( 0 !== strpos( $name, 'change/blocks-' ) ) {
			continue;
		}

		++$place;

		$rows[] = array(
			'n'      => $place,
			'id'     => (string) ( $block['attrs']['cbId'] ?? '' ),
			'block'  => $name,
			'name'   => command_name( $name ),
			'look'   => (string) ( $block['attrs']['look'] ?? 'default' ),
			'summary' => command_summary( $name, (array) ( $block['attrs'] ?? array() ) ),
		);
	}

	return command_answer(
		$verb,
		array(
			'post'     => (int) $post->ID,
			'revision' => $revision,
			'blocks'   => $rows,
			'message'  => $needs ? desk_t( 'A blokkok, és a hiányzó azonosítók beírva.', 'The blocks, and the missing ids written.' ) : desk_t( 'A blokkok.', 'The blocks.' ),
		)
	);
}

/**
 * One block of a page, with every setting.
 *
 * @param string $verb The verb.
 * @param string $id   The page id.
 * @param string $word The short id of the block.
 * @return array<string, mixed>
 */
function command_show( string $verb, string $id, string $word ): array {
	$post = command_post( $verb, $id );

	if ( is_array( $post ) ) {
		return $post;
	}

	$blocks = command_blocks( $post, false );
	$index  = command_find( $blocks, safe_id( $word ) );

	if ( $index < 0 ) {
		return command_deny( $verb, 'no_block', sprintf( desk_t( 'Ezen az oldalon nincs %s azonosítójú blokk.', 'The page has no block with the id %s.' ), $word ), array( 'list ' . (int) $post->ID ) );
	}

	$block = $blocks[ $index ];

	return command_answer(
		$verb,
		array(
			'post'    => (int) $post->ID,
			'block'   => (string) $block['blockName'],
			'block_id' => (string) ( $block['attrs']['cbId'] ?? '' ),
			'settings' => with_defaults( (string) $block['blockName'], (array) ( $block['attrs'] ?? array() ) ),
			'message' => desk_t( 'A blokk beállításai.', 'The settings of the block.' ),
		)
	);
}

/**
 * Put a block into a page.
 *
 * @param string                $verb  The verb.
 * @param string                $id    The page id.
 * @param string                $word  The block.
 * @param array<string, string> $flags The settings.
 * @param bool                  $dry   A rehearsal.
 * @return array<string, mixed>
 */
function command_add( string $verb, string $id, string $word, array $flags, bool $dry ): array {
	$post = command_post( $verb, $id );

	if ( is_array( $post ) ) {
		return $post;
	}

	$name = command_block( $word );

	if ( '' === $name ) {
		return command_deny( $verb, 'unknown_block', sprintf( desk_t( 'Nincs ilyen blokk: %s.', 'That block is not known: %s.' ), $word ), array_keys( block_specs() ) );
	}

	$attrs = command_attrs( $verb, $name, $flags );

	if ( isset( $attrs['ok'] ) ) {
		return $attrs;
	}

	$blocks = command_blocks( $post, false );
	$id_new = command_new_id( $blocks );
	$attrs  = array_merge( $attrs, array( 'cbId' => $id_new ) );
	$block  = array(
		'blockName'    => $name,
		'attrs'        => $attrs,
		'innerBlocks'  => array(),
		'innerHTML'    => '',
		'innerContent' => array(),
	);

	$blocks = command_insert( $blocks, $block, $flags['pos'] ?? '' );
	$html   = dispatch( $name, $attrs );

	if ( $dry ) {
		return command_answer(
			$verb,
			array(
				'post'         => (int) $post->ID,
				'block'        => $name,
				'block_id'     => $id_new,
				'dry'          => true,
				'message'      => desk_t( 'Próba: a blokk bekerülne.', 'Rehearsal: the block would go in.' ),
				'html_preview' => $html,
			)
		);
	}

	$revision = command_write( $post, $blocks );

	return command_answer(
		$verb,
		array(
			'post'         => (int) $post->ID,
			'block'        => $name,
			'block_id'     => $id_new,
			'revision'     => $revision,
			'message'      => sprintf( desk_t( 'A blokk bekerült: %1$s (%2$s).', 'The block is in: %1$s (%2$s).' ), command_name( $name ), $id_new ),
			'html_preview' => $html,
		)
	);
}

/**
 * Change the settings of a block.
 *
 * @param string                $verb  The verb.
 * @param string                $id    The page id.
 * @param string                $word  The short id.
 * @param array<string, string> $flags The settings.
 * @param bool                  $dry   A rehearsal.
 * @return array<string, mixed>
 */
function command_update( string $verb, string $id, string $word, array $flags, bool $dry ): array {
	$post = command_post( $verb, $id );

	if ( is_array( $post ) ) {
		return $post;
	}

	$blocks = command_blocks( $post, false );
	$index  = command_find( $blocks, safe_id( $word ) );

	if ( $index < 0 ) {
		return command_deny( $verb, 'no_block', sprintf( desk_t( 'Ezen az oldalon nincs %s azonosítójú blokk.', 'The page has no block with the id %s.' ), $word ), array( 'list ' . (int) $post->ID ) );
	}

	$name  = (string) $blocks[ $index ]['blockName'];
	$attrs = command_attrs( $verb, $name, $flags );

	if ( isset( $attrs['ok'] ) ) {
		return $attrs;
	}

	if ( array() === $attrs ) {
		return command_deny( $verb, 'bad_command', desk_t( 'Nincs mit változtatni.', 'There is nothing to change.' ), command_settings( $name ) );
	}

	$blocks[ $index ]['attrs'] = array_merge( (array) ( $blocks[ $index ]['attrs'] ?? array() ), $attrs );
	$html                      = dispatch( $name, (array) $blocks[ $index ]['attrs'] );

	if ( $dry ) {
		return command_answer(
			$verb,
			array(
				'post'         => (int) $post->ID,
				'block'        => $name,
				'block_id'     => safe_id( $word ),
				'dry'          => true,
				'message'      => desk_t( 'Próba: a beállítások megváltoznának.', 'Rehearsal: the settings would change.' ),
				'html_preview' => $html,
			)
		);
	}

	$revision = command_write( $post, $blocks );

	return command_answer(
		$verb,
		array(
			'post'         => (int) $post->ID,
			'block'        => $name,
			'block_id'     => safe_id( $word ),
			'revision'     => $revision,
			'message'      => desk_t( 'A beállítások megváltoztak.', 'The settings changed.' ),
			'html_preview' => $html,
		)
	);
}

/**
 * Move a block to a position.
 *
 * @param string                $verb  The verb.
 * @param string                $id    The page id.
 * @param string                $word  The short id.
 * @param array<string, string> $flags pos.
 * @param bool                  $dry   A rehearsal.
 * @return array<string, mixed>
 */
function command_move( string $verb, string $id, string $word, array $flags, bool $dry ): array {
	$post = command_post( $verb, $id );

	if ( is_array( $post ) ) {
		return $post;
	}

	$blocks = command_blocks( $post, false );
	$index  = command_find( $blocks, safe_id( $word ) );

	if ( $index < 0 ) {
		return command_deny( $verb, 'no_block', sprintf( desk_t( 'Ezen az oldalon nincs %s azonosítójú blokk.', 'The page has no block with the id %s.' ), $word ), array( 'list ' . (int) $post->ID ) );
	}

	$block = $blocks[ $index ];
	unset( $blocks[ $index ] );
	$blocks = array_values( $blocks );
	$blocks = command_insert( $blocks, $block, $flags['pos'] ?? '' );

	if ( $dry ) {
		return command_answer( $verb, array( 'post' => (int) $post->ID, 'block' => (string) $block['blockName'], 'block_id' => safe_id( $word ), 'dry' => true, 'message' => desk_t( 'Próba: a blokk odébb menne.', 'Rehearsal: the block would move.' ) ) );
	}

	$revision = command_write( $post, $blocks );

	return command_answer( $verb, array( 'post' => (int) $post->ID, 'block' => (string) $block['blockName'], 'block_id' => safe_id( $word ), 'revision' => $revision, 'message' => desk_t( 'A blokk odébb ment.', 'The block moved.' ) ) );
}

/**
 * Take a block out of a page.
 *
 * @param string $verb The verb.
 * @param string $id   The page id.
 * @param string $word The short id.
 * @param bool   $dry  A rehearsal.
 * @return array<string, mixed>
 */
function command_remove( string $verb, string $id, string $word, bool $dry ): array {
	$post = command_post( $verb, $id );

	if ( is_array( $post ) ) {
		return $post;
	}

	$blocks = command_blocks( $post, false );
	$index  = command_find( $blocks, safe_id( $word ) );

	if ( $index < 0 ) {
		return command_deny( $verb, 'no_block', sprintf( desk_t( 'Ezen az oldalon nincs %s azonosítójú blokk.', 'The page has no block with the id %s.' ), $word ), array( 'list ' . (int) $post->ID ) );
	}

	$name = (string) $blocks[ $index ]['blockName'];
	unset( $blocks[ $index ] );
	$blocks = array_values( $blocks );

	if ( $dry ) {
		return command_answer( $verb, array( 'post' => (int) $post->ID, 'block' => $name, 'block_id' => safe_id( $word ), 'dry' => true, 'message' => desk_t( 'Próba: a blokk kikerülne.', 'Rehearsal: the block would come out.' ) ) );
	}

	$revision = command_write( $post, $blocks );

	return command_answer( $verb, array( 'post' => (int) $post->ID, 'block' => $name, 'block_id' => safe_id( $word ), 'revision' => $revision, 'message' => desk_t( 'A blokk kikerült.', 'The block came out.' ) ) );
}

/**
 * Put a page back to an earlier revision.
 *
 * @param string $verb The verb.
 * @param string $id   The page id.
 * @param string $word The revision id, or nothing.
 * @param bool   $dry  A rehearsal.
 * @return array<string, mixed>
 */
function command_reset( string $verb, string $id, string $word, bool $dry ): array {
	$post = command_post( $verb, $id );

	if ( is_array( $post ) ) {
		return $post;
	}

	if ( ! wp_revisions_enabled( $post ) ) {
		return command_deny( $verb, 'no_revision', desk_t( 'Ezen az oldalon nincs verziókövetés.', 'This page has no revisions.' ) );
	}

	$want = (int) $word;
	$rows = wp_get_post_revisions( $post, array( 'numberposts' => 0 ) );
	$rows = is_array( $rows ) ? array_values( $rows ) : array();
	$pick = null;

	if ( $want > 0 ) {
		foreach ( $rows as $row ) {
			if ( (int) $row->ID === $want ) {
				$pick = $row;
				break;
			}
		}
	} else {
		// The newest revision holds the page as it is now, so the one before it
		// is the page before the last write.
		$pick = $rows[1] ?? null;
	}

	if ( ! $pick instanceof \WP_Post ) {
		return command_deny( $verb, 'no_revision', desk_t( 'Nincs korábbi verzió, amire vissza lehetne menni.', 'There is no earlier revision to go back to.' ), array( 'log' ) );
	}

	if ( $dry ) {
		return command_answer( $verb, array( 'post' => (int) $post->ID, 'dry' => true, 'revision' => (int) $pick->ID, 'message' => sprintf( desk_t( 'Próba: a(z) %s verzió jönne vissza.', 'Rehearsal: revision %s would come back.' ), (string) $pick->ID ) ) );
	}

	wp_update_post(
		array(
			'ID'           => (int) $post->ID,
			'post_content' => wp_slash( (string) $pick->post_content ),
		)
	);

	$newest = wp_get_post_revisions( $post, array( 'numberposts' => 1 ) );
	$newest = is_array( $newest ) ? array_values( $newest ) : array();
	$made   = isset( $newest[0] ) ? (int) $newest[0]->ID : 0;

	return command_answer(
		$verb,
		array(
			'post'     => (int) $post->ID,
			'revision' => $made,
			'message'  => sprintf( desk_t( 'A(z) %1$s verzió visszajött, új verzió: %2$s.', 'Revision %1$s came back, as revision %2$s.' ), (string) $pick->ID, (string) $made ),
		)
	);
}

/**
 * Write the blocks into the page, as one revision.
 *
 * @param \WP_Post                        $post   The page.
 * @param array<int, array<string, mixed>> $blocks The blocks.
 */
function command_write( \WP_Post $post, array $blocks ): int {
	$content = serialize_blocks( $blocks );

	if ( $content === (string) $post->post_content ) {
		return 0;
	}

	wp_update_post(
		array(
			'ID'           => (int) $post->ID,
			'post_content' => wp_slash( $content ),
		)
	);

	$rows = wp_get_post_revisions( $post, array( 'numberposts' => 1 ) );
	$rows = is_array( $rows ) ? array_values( $rows ) : array();

	return isset( $rows[0] ) ? (int) $rows[0]->ID : 0;
}

/**
 * Put a block at a position among the blocks of the plugin.
 *
 * @param array<int, array<string, mixed>> $blocks The blocks.
 * @param array<string, mixed>             $block  The new block.
 * @param string                           $pos    The position, from one; empty means the end.
 * @return array<int, array<string, mixed>>
 */
function command_insert( array $blocks, array $block, string $pos ): array {
	$want = (int) $pos;

	if ( $want < 1 ) {
		$blocks[] = $block;

		return $blocks;
	}

	$seen  = 0;
	$place = null;

	foreach ( $blocks as $index => $row ) {
		if ( 0 !== strpos( (string) ( $row['blockName'] ?? '' ), 'change/blocks-' ) ) {
			continue;
		}

		++$seen;

		if ( $seen >= $want ) {
			$place = $index;
			break;
		}
	}

	if ( null === $place ) {
		$blocks[] = $block;

		return $blocks;
	}

	array_splice( $blocks, $place, 0, array( $block ) );

	return $blocks;
}

/**
 * The plain name of a block, in the language of the desk.
 *
 * @param string $name The block name.
 */
function command_name( string $name ): string {
	$names = array(
		'change/blocks-grid'          => desk_t( 'Cikkrács', 'Article grid' ),
		'change/blocks-headlines'     => desk_t( 'Címlista', 'Headlines' ),
		'change/blocks-cards'         => desk_t( 'Kártyasor', 'Compact cards' ),
		'change/blocks-ticker'        => desk_t( 'Futószalag', 'Ticker' ),
		'change/blocks-carousel'      => desk_t( 'Körhinta', 'Carousel' ),
		'change/blocks-headliner'     => desk_t( 'Friss sáv', 'Headliner' ),
		'change/blocks-section-head'  => desk_t( 'Rovatfej', 'Section head' ),
		'change/blocks-market-ticker' => desk_t( 'Piaci futószalag', 'Market ticker' ),
		'change/blocks-market-quotes' => desk_t( 'Piaci árak', 'Market quotes' ),
	);

	return $names[ $name ] ?? $name;
}

/**
 * One short line about a block, for the list.
 *
 * @param string               $name  The block.
 * @param array<string, mixed> $attrs The settings.
 */
function command_summary( string $name, array $attrs ): string {
	$args = with_defaults( $name, $attrs );
	$bits = array();

	if ( 'change/blocks-market-ticker' === $name ) {
		$bits[] = (string) $args['kind'];
		$bits[] = (string) $args['speed'] . 's';
	} elseif ( 'change/blocks-market-quotes' === $name ) {
		$bits[] = (string) $args['kind'];
		$bits[] = (string) $args['layout'];
	} elseif ( 'change/blocks-section-head' === $name ) {
		$bits[] = (string) $args['title'];
	} else {
		$bits[] = (string) $args['count'] . ' ' . desk_t( 'cikk', 'stories' );

		if ( isset( $args['columns'] ) ) {
			$bits[] = (string) $args['columns'] . ' ' . desk_t( 'oszlop', 'columns' );
		}

		if ( isset( $args['mode'] ) ) {
			$bits[] = (string) $args['mode'];
		}

		if ( '' !== (string) $args['source'] && 'newest' !== (string) $args['source'] ) {
			$bits[] = (string) $args['source'];
		}
	}

	return implode( ', ', array_filter( $bits ) );
}

/**
 * The catalogue: every block with its settings, one example and its phase.
 *
 * @return array<string, mixed>
 */
function catalog(): array {
	$phases = array(
		'change/blocks-grid'          => 'P1',
		'change/blocks-headlines'     => 'P1',
		'change/blocks-section-head'  => 'P1',
		'change/blocks-cards'         => 'P3',
		'change/blocks-ticker'        => 'P2',
		'change/blocks-carousel'      => 'P2',
		'change/blocks-headliner'     => 'P2',
		'change/blocks-market-ticker' => 'P4',
		'change/blocks-market-quotes' => 'P4',
	);

	$short = array(
		'change/blocks-grid'          => 'grid',
		'change/blocks-headlines'     => 'headlines',
		'change/blocks-cards'         => 'cards',
		'change/blocks-ticker'        => 'ticker',
		'change/blocks-carousel'      => 'carousel',
		'change/blocks-headliner'     => 'headliner',
		'change/blocks-section-head'  => 'section-head',
		'change/blocks-market-ticker' => 'market-ticker',
		'change/blocks-market-quotes' => 'market-quotes',
	);

	$blocks = array();

	foreach ( block_specs() as $name => $spec ) {
		$settings = array();

		foreach ( $spec['attributes'] as $key => $setting ) {
			$settings[ $key ] = array(
				'type'    => $setting['type'],
				'default' => $setting['default'],
			);
		}

		$blocks[] = array(
			'name'    => $name,
			'title'   => (string) $spec['title'],
			'short'   => $short[ $name ] ?? $name,
			'phase'   => $phases[ $name ] ?? '',
			'example' => 'change-block add 12 ' . ( $short[ $name ] ?? $name ),
			'settings' => $settings,
		);
	}

	return array(
		'plugin'   => 'change-blocks',
		'version'  => CHANGE_BLOCKS_VERSION,
		'verbs'    => command_verbs(),
		'places'   => PLACES,
		'looks'    => array_keys( looks() ),
		'blocks'   => $blocks,
		'readable' => array( 'catalog', 'status', 'layout/<id>', 'preview/<block>' ),
	);
}

/**
 * The state of the desk.
 *
 * @return array<string, mixed>
 */
function status(): array {
	$rows = command_log();

	return array(
		'plugin'      => CHANGE_BLOCKS_VERSION,
		'wordpress'   => get_bloginfo( 'version' ),
		'php'         => PHP_VERSION,
		'market'      => defined( 'CHANGE_MARKET_VERSION' ) ? (string) CHANGE_MARKET_VERSION : '',
		'look'        => default_look(),
		'places'      => place_state(),
		'blocks'      => count( block_specs() ),
		'pages'       => command_pages_with_block(),
		'off'         => off_blocks(),
		'last'        => isset( $rows[0] ) ? (int) $rows[0]['time'] : 0,
	);
}

/**
 * How many pages hold a block or a shortcode.
 */
function command_pages_with_block(): int {
	$counts = usage_counts();

	return (int) ( $counts['all_with_block'] ?? 0 );
}

/**
 * The revision before one revision, for the Undo button of the screen.
 *
 * A revision holds the page as it was after a write, so the state before the
 * write is the revision under it.
 *
 * @param int $post     The page.
 * @param int $revision The revision of a write.
 */
function command_previous_revision( int $post, int $revision ): int {
	$page = get_post( $post );

	if ( ! $page instanceof \WP_Post ) {
		return 0;
	}

	$rows = wp_get_post_revisions( $page, array( 'numberposts' => 0 ) );
	$rows = is_array( $rows ) ? array_values( $rows ) : array();

	foreach ( $rows as $index => $row ) {
		if ( (int) $row->ID === $revision ) {
			return isset( $rows[ $index + 1 ] ) ? (int) $rows[ $index + 1 ]->ID : 0;
		}
	}

	return 0;
}

/**
 * The secret of the signed hook.
 */
function command_secret(): string {
	if ( ! defined( SECRET_NAME ) ) {
		return '';
	}

	return (string) constant( SECRET_NAME );
}

/**
 * Check a signed call.
 *
 * @param string $stamp     The stamp, in seconds.
 * @param string $nonce     One use only.
 * @param string $signature The signature, hex.
 * @param string $body      The raw body.
 * @return string An empty string when the call is good, or the failure code.
 */
function command_signature( string $stamp, string $nonce, string $signature, string $body ): string {
	$secret = command_secret();

	if ( '' === $secret ) {
		return 'bad_signature';
	}

	if ( abs( time() - (int) $stamp ) > 300 ) {
		return 'stale_stamp';
	}

	$want = hash_hmac( 'sha256', $stamp . '.' . $body, $secret );

	if ( ! hash_equals( $want, strtolower( trim( $signature ) ) ) ) {
		return 'bad_signature';
	}

	$key = 'change_blocks_nonce_' . md5( $nonce . '|' . $signature );

	if ( false !== get_transient( $key ) ) {
		return 'used_nonce';
	}

	set_transient( $key, 1, 600 );

	return '';
}
