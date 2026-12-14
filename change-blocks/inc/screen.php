<?php
/**
 * The Articles screen: the look of the desk, the on and off switch of every
 * block, and the code to copy.
 *
 * The screen needs the right to edit a story to open. It needs manage_options
 * to save, so a writer sees the settings and cannot break them.
 *
 * @package ChangeBlocks
 */

declare( strict_types = 1 );

namespace ChangeBlocks;

defined( 'ABSPATH' ) || exit;

add_action( 'admin_menu', __NAMESPACE__ . '\\screen_menu' );
add_action( 'admin_enqueue_scripts', __NAMESPACE__ . '\\screen_assets' );
add_action( 'admin_post_change_blocks_save', __NAMESPACE__ . '\\screen_save' );
add_action( 'admin_post_change_blocks_undo', __NAMESPACE__ . '\\screen_undo' );

/**
 * The screen, under Articles.
 */
function screen_menu(): void {
	add_submenu_page(
		'edit.php',
		desk_t( 'Elrendezés', 'Layout blocks' ),
		desk_t( 'Elrendezés', 'Layout blocks' ),
		'edit_posts',
		'change-blocks',
		__NAMESPACE__ . '\\screen_page'
	);
}

/**
 * The stylesheet of the three looks, the fonts and the sheet of the screen.
 *
 * @param string $hook The page that is opening.
 */
function screen_assets( string $hook ): void {
	if ( 'posts_page_change-blocks' !== $hook ) {
		return;
	}

	styles();
	fonts();

	wp_enqueue_style(
		'change-blocks-backoffice',
		CHANGE_BLOCKS_URL . 'assets/backoffice.css',
		array( 'change-blocks-looks' ),
		CHANGE_BLOCKS_VERSION
	);

	wp_enqueue_script(
		'change-blocks-backoffice',
		CHANGE_BLOCKS_URL . 'assets/backoffice.js',
		array(),
		CHANGE_BLOCKS_VERSION,
		true
	);
}

/**
 * Save the look and the switches.
 */
function screen_save(): void {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die(
			esc_html( desk_t( 'Nincs jogod ehhez a mentéshez.', 'You may not save this screen.' ) ),
			esc_html( desk_t( 'Nincs jog', 'No right' ) ),
			array( 'response' => 403 )
		);
	}

	check_admin_referer( 'change_blocks_screen' );

	$look = sanitize_key( (string) ( $_POST['look'] ?? '' ) );
	update_option( LOOK_OPTION, resolve_look( $look ) );

	$off = array();

	foreach ( array_keys( block_specs() ) as $name ) {
		if ( empty( $_POST['block'][ $name ] ) ) {
			$off[] = $name;
		}
	}

	update_option( OFF_OPTION, $off );

	// The places: one tape to one place, taken from the table of the screen.
	$state = array();

	foreach ( TAPES as $tape ) {
		$place = sanitize_key( (string) ( $_POST['place'][ $tape ] ?? 'off' ) );

		if ( ! in_array( $place, array( 'top', 'side-left', 'side-right' ), true ) ) {
			continue;
		}

		$state[ $place ] = array(
			'tape'  => $tape,
			'kind'  => market_kind( (string) ( $_POST['place-kind'][ $tape ] ?? 'all' ) ),
			'label' => sanitize_text_field( (string) ( $_POST['place-label'][ $tape ] ?? '' ) ),
			'speed' => place_speed( $tape, $_POST['place-speed'][ $tape ] ?? '' ),
			'look'  => resolve_look( (string) ( $_POST['place-look'][ $tape ] ?? 'default' ) ),
		);
	}

	update_option( PLACE_OPTION, $state );

	wp_safe_redirect(
		add_query_arg(
			array(
				'page' => 'change-blocks',
				'cb'   => 'saved',
			),
			admin_url( 'edit.php' )
		)
	);
	exit;
}

/**
 * Undo one row of the log: run reset on that page and revision.
 */
function screen_undo(): void {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die(
			esc_html( desk_t( 'Nincs jogod ehhez.', 'You may not do this.' ) ),
			esc_html( desk_t( 'Nincs jog', 'No right' ) ),
			array( 'response' => 403 )
		);
	}

	check_admin_referer( 'change_blocks_undo' );

	$post     = (int) ( $_GET['post'] ?? 0 );
	$revision = (int) ( $_GET['revision'] ?? 0 );
	$answer   = command_run( 'reset ' . $post . ' ' . $revision, array( 'source' => 'http' ) );
	$flag     = empty( $answer['ok'] ) ? 'undo_failed' : 'undone';

	wp_safe_redirect(
		add_query_arg(
			array(
				'page' => 'change-blocks',
				'cb'   => $flag,
			),
			admin_url( 'edit.php' )
		)
	);
	exit;
}

/**
 * The name of one block on the screen, in the language of the desk.
 *
 * @param string $name  The block name.
 * @param string $title The title the editor uses.
 */
function screen_name( string $name, string $title ): string {
	$names = array(
		'change/blocks-grid'         => desk_t( 'Cikkrács', 'Article grid' ),
		'change/blocks-headlines'    => desk_t( 'Címlista', 'Headlines' ),
		'change/blocks-cards'        => desk_t( 'Kártyasor', 'Compact cards' ),
		'change/blocks-ticker'       => desk_t( 'Futószalag', 'Ticker' ),
		'change/blocks-carousel'     => desk_t( 'Körhinta', 'Carousel' ),
		'change/blocks-headliner'    => desk_t( 'Friss sáv', 'Headliner' ),
		'change/blocks-section-head' => desk_t( 'Rovatfej', 'Section head' ),
		'change/blocks-market-ticker' => desk_t( 'Piaci futószalag', 'Market ticker' ),
		'change/blocks-market-quotes' => desk_t( 'Piaci árak', 'Market quotes' ),
	);

	return $names[ $name ] ?? $title;
}

/**
 * One sample card, drawn with the real stylesheet of the look.
 *
 * @param string $look Traditional, light or dark.
 */
function screen_sample( string $look ): string {
	$html  = '<div class="cb cb--' . esc_attr( $look ) . ' cb--ground cb-sample" data-look="' . esc_attr( $look ) . '">';
	$html .= '<div class="ex-row">';
	$html .= '<span class="latest-card"><span class="latest-card__kicker">' . esc_html( desk_t( 'Legfrissebb', 'Latest' ) ) . '</span>';
	$html .= '<b class="latest-card__title">' . esc_html( desk_t( 'Minta cím a kártyán', 'A sample title on a card' ) ) . '</b>';
	$html .= '<span class="latest-card__meta">' . esc_html( desk_t( '22 perc', '22 min' ) ) . '</span></span>';
	$html .= '</div>';
	$html .= '<div class="headline-ticker"><div class="headline-ticker__track"><ul class="headline-list">';
	$html .= '<li><a href="#">' . esc_html( desk_t( 'Egy sor a futószalagon', 'One line of the tape' ) ) . '</a><span class="when">' . esc_html( desk_t( '5 ó', '5 h' ) ) . '</span></li>';
	$html .= '</ul></div></div>';
	$html .= '<div class="sec__head"><h2>' . esc_html( desk_t( 'Rovat', 'Section' ) ) . '</h2><a href="#">' . esc_html( desk_t( 'Legfrissebb', 'Latest' ) ) . '</a></div>';

	return $html . '</div>';
}

/**
 * How many pages and stories hold this block or its shortcode.
 *
 * @param string $name The block name.
 */
function screen_usage( string $name ): int {
	$tag    = screen_shortcode_of( $name );
	$ids    = get_posts(
		array(
			'post_type'        => array( 'post', 'page' ),
			'post_status'      => 'publish',
			'numberposts'      => -1,
			'fields'           => 'ids',
			'suppress_filters' => false,
		)
	);
	$count  = 0;

	foreach ( $ids as $id ) {
		$post = get_post( (int) $id );

		if ( ! $post instanceof \WP_Post ) {
			continue;
		}

		if ( has_block( $name, $post ) || ( '' !== $tag && has_shortcode( (string) $post->post_content, $tag ) ) ) {
			++$count;
		}
	}

	return $count;
}

/**
 * The shortcode of a block, or an empty string when it has none yet.
 *
 * @param string $name The block name.
 */
function screen_shortcode_of( string $name ): string {
	foreach ( shortcode_specs() as $tag => $spec ) {
		if ( (string) $spec['block'] === $name ) {
			return $tag;
		}
	}

	return '';
}

/**
 * An example of the shortcode of a block, with its usual settings.
 *
 * @param string $name The block name.
 */
function screen_example( string $name ): string {
	$tag = screen_shortcode_of( $name );

	if ( '' === $tag ) {
		return '';
	}

	$examples = array(
		'change_tape'         => '[change_tape count="5" source="city-desk" speed="normal" time="1"]',
		'change_headlines'    => '[change_headlines count="4" time="1"]',
		'change_cards'        => '[change_cards count="3" picture="1"]',
		'change_carousel'     => '[change_carousel mode="arrows" count="6" excerpt="1"]',
		'change_headliner'    => '[change_headliner count="4" label="Urgent"]',
		'change_grid'         => '[change_grid count="8" columns="3" excerpt="1" picture="1" feature="1"]',
		'change_section_head' => '[change_section_head title="Economy" link="Latest" link_url="/category/economy"]',
		'change_quote'        => '[change_quote text="The decision came after a long session." cite="Marta Oliveira" effect="both"]',
		'change_text'         => '[change_text text="Independent journalism, quietly funded." effect="gradient"]',
		'change_ad'           => '[change_ad place="front"]',
		'change_market_ticker' => '[change_market_ticker kind="stocks" label="Markets" move="1" speed="45"]',
		'change_market_quotes' => '[change_market_quotes symbols="AAPL,MSFT,SPY" layout="cards"]',
	);

	return $examples[ $tag ] ?? '[' . $tag . ']';
}

/**
 * The screen.
 */
function screen_page(): void {
	if ( ! current_user_can( 'edit_posts' ) ) {
		return;
	}

	$can_save = current_user_can( 'manage_options' );
	$look     = default_look();
	$off      = off_blocks();
	$saved    = isset( $_GET['cb'] ) && 'saved' === sanitize_key( (string) $_GET['cb'] );

	echo '<div class="wrap cb-screen">';
	echo '<h1>' . esc_html( desk_t( 'Elrendezés', 'Layout blocks' ) ) . '</h1>';
	echo '<p class="cb-screen__lede">' . esc_html( desk_t( 'A három megjelenés, a blokkok és a kód, amit be kell másolni.', 'The three looks, the blocks and the code to copy.' ) ) . '</p>';

	if ( $saved ) {
		echo '<div class="notice notice-success is-dismissible"><p>' . esc_html( desk_t( 'A beállítások elmentve.', 'The settings are saved.' ) ) . '</p></div>';
	}

	if ( isset( $_GET['cb'] ) && 'undone' === sanitize_key( (string) $_GET['cb'] ) ) {
		echo '<div class="notice notice-success is-dismissible"><p>' . esc_html( desk_t( 'Az oldal visszajött a korábbi verzióra.', 'The page is back to the earlier revision.' ) ) . '</p></div>';
	}

	if ( isset( $_GET['cb'] ) && 'undo_failed' === sanitize_key( (string) $_GET['cb'] ) ) {
		echo '<div class="notice notice-error is-dismissible"><p>' . esc_html( desk_t( 'A visszaállítás nem sikerült.', 'The reset did not work.' ) ) . '</p></div>';
	}

	echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
	echo '<input type="hidden" name="action" value="change_blocks_save" />';
	wp_nonce_field( 'change_blocks_screen' );

	echo '<h2>' . esc_html( desk_t( 'A hivatal alapmegjelenése', 'The default look of the desk' ) ) . '</h2>';

	foreach ( looks() as $key => $label ) {
		echo '<label class="cb-look">';
		echo '<input type="radio" name="look" value="' . esc_attr( $key ) . '"' . checked( $look, $key, false ) . ' />';
		echo '<span class="cb-look__name">' . esc_html( $label ) . '</span>';
		echo screen_sample( $key ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- The sample carries its own escaped words.
		echo '</label>';
	}

	echo '<h2>' . esc_html( desk_t( 'A blokkok', 'The blocks' ) ) . '</h2>';
	echo '<table class="widefat striped cb-table"><thead><tr>';
	echo '<th>' . esc_html( desk_t( 'Blokk', 'Block' ) ) . '</th>';
	echo '<th>' . esc_html( desk_t( 'Hol használják', 'Where it is used' ) ) . '</th>';
	echo '<th>' . esc_html( desk_t( 'Be', 'On' ) ) . '</th>';
	echo '<th>' . esc_html( desk_t( 'Példa', 'Example' ) ) . '</th>';
	echo '</tr></thead><tbody>';

	foreach ( block_specs() as $name => $spec ) {
		$usage  = screen_usage( $name );
		$sample = screen_example( $name );
		$field  = 'block[' . $name . ']';

		echo '<tr>';
		echo '<td><b>' . esc_html( screen_name( $name, (string) $spec['title'] ) ) . '</b></td>';
		echo '<td><a href="' . esc_url( admin_url( 'edit.php' ) ) . '">' . esc_html( (string) $usage ) . '</a>';
		echo '<span class="cb-muted"> ' . esc_html( desk_t( 'oldal és cikk', 'pages and stories' ) ) . '</span></td>';
		echo '<td><input type="checkbox" name="' . esc_attr( $field ) . '" value="1"' . checked( ! in_array( $name, $off, true ), true, false ) . ( $can_save ? '' : ' disabled="disabled"' ) . ' /></td>';
		echo '<td>';

		if ( '' === $sample ) {
			echo '<span class="cb-muted">' . esc_html( desk_t( 'még nincs rövidkód', 'no shortcode yet' ) ) . '</span>';
		} else {
			echo '<input class="cb-code" type="text" readonly="readonly" value="' . esc_attr( $sample ) . '" aria-label="' . esc_attr( desk_t( 'Rövidkód', 'Shortcode' ) ) . '" /> ';
			echo '<button type="button" class="button cb-copy" data-copy="' . esc_attr( $sample ) . '">' . esc_html( desk_t( 'Másolás', 'Copy' ) ) . '</button>';
		}

		echo '</td></tr>';
	}

	echo '</tbody></table>';

	echo '<div class="notice notice-info inline cb-note"><p>';
	echo '<strong>' . esc_html( desk_t( 'A hírszalag neve: ', 'The name of the news tape: ' ) ) . '<code>[change_tape]</code></strong><br />';
	echo esc_html(
		ticker_alias_active()
			? desk_t(
				'A [change_ticker] név a change-market piaci szalagjáé, de az a modul most ki van kapcsolva, ezért a [change_ticker] egyelőre a hírszalagot adja. Új oldalra a [change_tape] való.',
				'The name [change_ticker] belongs to the price tape of change-market, but that plugin is off now, so [change_ticker] prints the news tape for the moment. Use [change_tape] in a new page.'
			)
			: desk_t(
				'A [change_ticker] név a change-market piaci szalagjáé. Amíg az a modul be van kapcsolva, a [change_ticker] a piaci szalagot adja, nem a hírszalagot. Hírszalaghoz mindig a [change_tape] kell.',
				'The name [change_ticker] belongs to the price tape of change-market. While that plugin is on, [change_ticker] prints the price tape, not the news tape. Use [change_tape] for the news tape.'
			)
	);
	echo '</p></div>';

	echo '<h2>' . esc_html( desk_t( 'A helyek', 'The places' ) ) . '</h2>';
	echo '<p class="cb-muted">' . esc_html( desk_t( 'A futószalag a cikken kívül is állhat: a fejléc alatt, vagy egy sávban az oldalon. A sáv 900 pixel alattt eltűnik.', 'A tape may sit outside the page: under the header, or in a rail at a side. A rail goes away under 900 pixels.' ) ) . '</p>';
	echo '<table class="widefat striped cb-table cb-places"><thead><tr>';
	echo '<th>' . esc_html( desk_t( 'Szalag', 'Tape' ) ) . '</th>';
	echo '<th>' . esc_html( desk_t( 'Hely', 'Place' ) ) . '</th>';
	echo '<th>' . esc_html( desk_t( 'Fajta', 'Kind' ) ) . '</th>';
	echo '<th>' . esc_html( desk_t( 'Felirat', 'Label' ) ) . '</th>';
	echo '<th>' . esc_html( desk_t( 'Sebesség', 'Speed' ) ) . '<br /><span class="cb-muted">' . esc_html( desk_t( 'mp / szó', 'seconds / word' ) ) . '</span></th>';
	echo '<th>' . esc_html( desk_t( 'Megjelenés', 'Look' ) ) . '</th>';
	echo '</tr></thead><tbody>';

	$state = place_state();

	foreach ( TAPES as $tape ) {
		$current = 'off';
		$entry   = array(
			'tape'  => $tape,
			'kind'  => 'all',
			'label' => '',
			'speed' => 45,
			'look'  => default_look(),
		);

		foreach ( $state as $place => $held ) {
			if ( (string) $held['tape'] === $tape ) {
				$current = (string) $place;
				$entry   = $held;
				break;
			}
		}

		$market = 'market-ticker' === $tape;

		echo '<tr>';
		echo '<td><b>' . esc_html( $market ? desk_t( 'Piaci futószalag', 'Market ticker' ) : desk_t( 'Hírek szalagja', 'News ticker' ) ) . '</b></td>';

		echo '<td><select name="place[' . esc_attr( $tape ) . ']">';
		foreach ( place_words() as $key => $word ) {
			echo '<option value="' . esc_attr( $key ) . '"' . selected( $current, $key, false ) . '>' . esc_html( $word ) . '</option>';
		}
		echo '</select></td>';

		echo '<td>';
		if ( $market ) {
			echo '<select name="place-kind[' . esc_attr( $tape ) . ']">';
			foreach ( array( 'all' => desk_t( 'Mind', 'All' ), 'stocks' => desk_t( 'Részvény', 'Shares' ), 'crypto' => desk_t( 'Kripto', 'Coins' ), 'fx' => desk_t( 'Deviza', 'Currencies' ) ) as $key => $word ) {
				echo '<option value="' . esc_attr( $key ) . '"' . selected( (string) $entry['kind'], $key, false ) . '>' . esc_html( $word ) . '</option>';
			}
			echo '</select>';
		} else {
			echo '<span class="cb-muted">-</span>';
		}
		echo '</td>';

		echo '<td><input type="text" name="place-label[' . esc_attr( $tape ) . ']" value="' . esc_attr( (string) $entry['label'] ) . '" size="10" /></td>';

		echo '<td>';
		if ( $market ) {
			echo '<input type="number" name="place-speed[' . esc_attr( $tape ) . ']" value="' . esc_attr( place_speed( $tape, $entry['speed'] ) ) . '" min="15" max="120" step="1" style="width:5rem" title="' . esc_attr( desk_t( 'Másodperc, egy kör', 'Seconds for one run' ) ) . '" />';
		} else {
			echo '<select name="place-speed[' . esc_attr( $tape ) . ']">';
			foreach ( array( 'slow' => desk_t( 'Lassú', 'Slow' ), 'normal' => desk_t( 'Normál', 'Normal' ), 'fast' => desk_t( 'Gyors', 'Fast' ) ) as $key => $word ) {
				echo '<option value="' . esc_attr( $key ) . '"' . selected( place_speed( $tape, $entry['speed'] ), $key, false ) . '>' . esc_html( $word ) . '</option>';
			}
			echo '</select>';
		}
		echo '</td>';

		echo '<td><select name="place-look[' . esc_attr( $tape ) . ']">';
		foreach ( looks() as $key => $word ) {
			echo '<option value="' . esc_attr( $key ) . '"' . selected( (string) $entry['look'], $key, false ) . '>' . esc_html( $word ) . '</option>';
		}
		echo '</select></td>';

		echo '</tr>';
	}

	echo '</tbody></table>';

	if ( $can_save ) {
		submit_button( desk_t( 'Mentés', 'Save' ) );
	} else {
		echo '<p class="cb-muted">' . esc_html( desk_t( 'A mentéshez kezelői jog kell. Kérj jogot, ha állítani akarsz.', 'Saving needs the manager right. Ask for it if you must change the settings.' ) ) . '</p>';
	}

	echo '</form>';

	screen_log();

	echo '<h2>' . esc_html( desk_t( 'A tények', 'The facts' ) ) . '</h2>';
	echo '<p class="cb-facts">';
	echo esc_html( 'Change Blocks ' . CHANGE_BLOCKS_VERSION );
	echo ' · ' . esc_html( desk_t( 'megjelenés', 'default look' ) . ': ' . looks()[ $look ] );
	echo ' · ' . esc_html( desk_t( 'oldal blokkal', 'pages with a block' ) . ': ' . (string) screen_pages_with_block() );
	echo ' · ' . esc_html( 'change-market ' . ( defined( 'CHANGE_MARKET_VERSION' ) ? (string) CHANGE_MARKET_VERSION : '-' ) );
	echo '</p>';

	echo '</div>';
}

/**
 * The number of pages that hold a block or a shortcode.
 */
function screen_pages_with_block(): int {
	$ids   = get_posts(
		array(
			'post_type'   => 'page',
			'post_status' => 'publish',
			'numberposts' => -1,
			'fields'      => 'ids',
		)
	);
	$count = 0;

	foreach ( $ids as $id ) {
		if ( page_holds_block( (int) $id ) ) {
			++$count;
		}
	}

	return $count;
}

/**
 * Does this page hold a block or a shortcode of the plugin?
 *
 * @param int $id The page.
 */
function page_holds_block( int $id ): bool {
	$post = get_post( $id );

	if ( ! $post instanceof \WP_Post ) {
		return false;
	}

	foreach ( array_keys( block_specs() ) as $name ) {
		if ( has_block( $name, $post ) ) {
			return true;
		}
	}

	foreach ( array_keys( shortcode_specs() ) as $tag ) {
		if ( has_shortcode( (string) $post->post_content, $tag ) ) {
			return true;
		}
	}

	return false;
}

/**
 * The last fifty commands, newest first, with an Undo button on every write.
 */
function screen_log(): void {
	$rows = command_log();

	echo '<h2>' . esc_html( desk_t( 'A napló', 'The log' ) ) . '</h2>';

	if ( array() === $rows ) {
		echo '<p class="cb-muted">' . esc_html( desk_t( 'Még nem futott parancs.', 'No command has run yet.' ) ) . '</p>';

		return;
	}

	echo '<table class="widefat striped cb-table cb-log"><thead><tr>';
	echo '<th>' . esc_html( desk_t( 'Idő', 'Time' ) ) . '</th>';
	echo '<th>' . esc_html( desk_t( 'Ki', 'Who' ) ) . '</th>';
	echo '<th>' . esc_html( desk_t( 'Sor', 'Line' ) ) . '</th>';
	echo '<th>' . esc_html( desk_t( 'Oldal', 'Page' ) ) . '</th>';
	echo '<th>' . esc_html( desk_t( 'Válasz', 'Answer' ) ) . '</th>';
	echo '<th>' . esc_html( desk_t( 'Verzió', 'Revision' ) ) . '</th>';
	echo '<th></th>';
	echo '</tr></thead><tbody>';

	foreach ( $rows as $row ) {
		$when   = (int) ( $row['time'] ?? 0 );
		$post   = (int) ( $row['post'] ?? 0 );
		$rev    = (int) ( $row['revision'] ?? 0 );
		$name   = (string) ( $row['name'] ?? '' );
		$source = (string) ( $row['source'] ?? '' );

		echo '<tr>';
		echo '<td>' . esc_html( date_i18n( 'j M H:i', $when ) ) . '</td>';
		echo '<td>' . esc_html( '' === $name ? $source : $name ) . '</td>';
		echo '<td><code>' . esc_html( (string) ( $row['line'] ?? '' ) ) . '</code></td>';
		echo '<td>' . ( $post > 0 ? esc_html( (string) $post ) : '-' ) . '</td>';
		echo '<td>' . esc_html( empty( $row['ok'] ) ? (string) ( $row['code'] ?? 'no' ) : desk_t( 'rendben', 'ok' ) ) . '</td>';
		echo '<td>' . ( $rev > 0 ? esc_html( (string) $rev ) : '-' ) . '</td>';
		echo '<td>';

		$back = ( $post > 0 && $rev > 0 ) ? command_previous_revision( $post, $rev ) : 0;

		if ( $back > 0 && current_user_can( 'manage_options' ) ) {
			$url = wp_nonce_url(
				add_query_arg(
					array(
						'action'   => 'change_blocks_undo',
						'post'     => $post,
						'revision' => $back,
					),
					admin_url( 'admin-post.php' )
				),
				'change_blocks_undo'
			);
			echo '<a class="button button-small" href="' . esc_url( $url ) . '">' . esc_html( desk_t( 'Vissza', 'Undo' ) ) . '</a>';
		}

		echo '</td></tr>';
	}

	echo '</tbody></table>';
}
