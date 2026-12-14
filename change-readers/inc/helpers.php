<?php
/**
 * The small helpers of the readers plugin: paper, words, the log, the address
 * of the subscription page and the terms of the plans.
 *
 * The plugin keeps the option names of the paper, so the data of an earlier
 * install stays where it is.
 *
 * @package ChangeReaders
 */

declare( strict_types = 1 );

namespace ChangeReaders;

defined( 'ABSPATH' ) || exit;

/**
 * The slug of the paper this site sells.
 */
function paper(): string {
	$fixed = sanitize_key( (string) get_option( 'change_readers_paper', '' ) );

	if ( '' === $fixed && function_exists( 'get_theme_file_path' ) ) {
		$file = get_theme_file_path( 'paper.txt' );

		if ( is_readable( $file ) ) {
			$fixed = sanitize_key( trim( (string) file_get_contents( $file ) ) );
		}
	}

	return '' !== $fixed ? $fixed : 'paper';
}

/**
 * The paper's name as the paper prints it.
 *
 * @param string $paper Paper slug.
 */
function paper_name( string $paper ): string {
	$name = trim( (string) get_option( 'change_readers_paper_name', '' ) );

	return '' !== $name ? $name : ucfirst( $paper );
}

/**
 * Is this paper printed with English words?
 *
 * @param string $paper Paper slug.
 */
function is_english( string $paper ): bool {
	$language = sanitize_key( (string) get_option( 'change_readers_language', '' ) );

	if ( '' === $language ) {
		if ( in_array( $paper, array( 'eclectic', 'letterofpalms' ), true ) ) {
			$language = 'en';
		} else {
			$language = 0 === strpos( (string) get_locale(), 'hu' ) ? 'hu' : 'en';
		}
	}

	return 'hu' !== $language;
}

/**
 * A word of the desk: Hungarian on the Hungarian paper, English on the others.
 *
 * @param string $hu Hungarian word.
 * @param string $en English word.
 */
function desk_t( string $hu, string $en ): string {
	return is_english( paper() ) ? $en : $hu;
}

/**
 * A file of this plugin, as a url.
 *
 * @param string $path Path under assets/.
 */
function asset( string $path ): string {
	return CHANGE_READERS_URL . 'assets/' . ltrim( $path, '/' );
}

/**
 * Write one line in the log of the desk. The editorial plugin reads the same
 * option, so one log holds the work of the whole desk.
 *
 * @param string $action The action.
 * @param int    $post_id A story, or 0.
 * @param string $note   More words.
 */
function log_add( string $action, int $post_id = 0, string $note = '' ): void {
	$log = get_option( 'cikk_log', array() );
	$log = is_array( $log ) ? $log : array();
	$user = wp_get_current_user();

	array_unshift(
		$log,
		array(
			'time'   => time(),
			'user'   => $user->exists() ? (string) $user->user_login : '—',
			'action' => $action,
			'post'   => $post_id,
			'title'  => $post_id > 0 ? (string) get_the_title( $post_id ) : '',
			'note'   => $note,
		)
	);

	update_option( 'cikk_log', array_slice( $log, 0, 200 ), false );
}

/**
 * The address of the subscription page.
 *
 * A page of the site wins. A theme that serves its own designed page says so
 * with add_theme_support( 'change_readers_subscribe' ), and then the plugin
 * keeps the plain address.
 */
function subscribe_url(): string {
	$id = (int) get_option( 'change_readers_subscribe_page', 0 );

	if ( $id > 0 ) {
		$link = get_permalink( $id );

		if ( is_string( $link ) && '' !== $link ) {
			return $link;
		}
	}

	if ( current_theme_supports( 'change_readers_subscribe' ) ) {
		return home_url( '/' . ( is_english( paper() ) ? 'subscribe' : 'elofizetes' ) . '/' );
	}

	return home_url( '/subscribe/' );
}

/**
 * The address of the account page.
 */
function account_url(): string {
	$id = (int) get_option( 'change_readers_account_page', 0 );

	if ( $id > 0 ) {
		$link = get_permalink( $id );

		if ( is_string( $link ) && '' !== $link ) {
			return $link;
		}
	}

	return wp_login_url();
}

/**
 * The plans this paper sells.
 *
 * The catalogue lives in one option, so the desk edits it and no theme holds
 * the product copy. The three plans of the paper are the defaults.
 *
 * @param string $paper Paper slug.
 * @return array<int, array{key: string, name: string, lines: array<int, string>, archive: bool, price: string, when: string, amount: int, currency: string, period: string}>
 */
function plans( string $paper ): array {
	$stored = get_option( 'change_plan_catalogue', array() );
	$stored = is_array( $stored ) ? $stored : array();

	if ( array() === $stored ) {
		$stored = array(
			array(
				'key'     => 'digital',
				'name'    => 'Digital',
				'lines'   => array( 'Every new story', 'The morning letter', 'No advertising' ),
				'archive' => false,
			),
			array(
				'key'     => 'premium',
				'name'    => 'Premium',
				'lines'   => array( 'Everything in Digital', 'The podcast a day early', 'The full archive of the paper' ),
				'archive' => true,
			),
			array(
				'key'     => 'annual',
				'name'    => 'Premium, year',
				'lines'   => array( 'Two months free', 'Everything in Premium', 'First to the desk talks' ),
				'archive' => true,
			),
		);
	}

	$plans = array();

	foreach ( $stored as $one ) {
		$key = sanitize_key( (string) ( $one['key'] ?? '' ) );

		if ( '' === $key ) {
			continue;
		}

		$lines = array();

		foreach ( (array) ( $one['lines'] ?? array() ) as $line ) {
			$line = trim( (string) $line );

			if ( '' !== $line ) {
				$lines[] = $line;
			}
		}

		$price = plan_price( $key, $paper );

		$plans[] = array(
			'key'     => $key,
			'name'    => trim( (string) ( $one['name'] ?? '' ) ) !== '' ? trim( (string) $one['name'] ) : ucfirst( $key ),
			'lines'   => $lines,
			'archive' => ! empty( $one['archive'] ),
			'price'   => $price['amount'] > 0 ? $price['shown'] : '—',
			'when'    => plan_period_words( $price['period'], $paper ),
			'amount'  => $price['amount'],
			'currency' => $price['currency'],
			'period'  => $price['period'],
		);
	}

	return $plans;
}

/**
 * Does this plan of the paper open the whole archive?
 *
 * @param string $key The key of the plan.
 */
function plan_opens_archive( string $key ): bool {
	foreach ( plans( paper() ) as $one ) {
		if ( (string) $one['key'] === $key ) {
			return (bool) $one['archive'];
		}
	}

	return false;
}







/**
 * The words of the tip.
 *
 * @return array<string, string>
 */
function tip_words(): array {
	if ( is_english( paper() ) ) {
		return array(
			'kicker' => 'Support the paper',
			'title'  => 'The money goes to the paper',
			'text'   => 'The paper is free to read and has no advertising. Your gift pays for the translations, the cost of hosting and the other costs that keep the paper on the street.',
			'bank'   => 'Account number',
			'note'   => 'A gift is not a subscription. It does not open the wall.',
			'go'     => 'Tip the paper',
		);
	}

	return array(
		'kicker' => 'Támogasd a lapot',
		'title'  => 'A pénz a laphoz megy',
		'text'   => 'A lap ingyen olvasható, és nincs benne hirdetés. Az adomány a fordításokat, a tárhely költségét és a többi kiadást fedezi.',
		'bank'   => 'Számlaszám',
		'note'   => 'Az adomány nem előfizetés. A falat nem nyitja ki.',
		'go'     => 'Támogatom a lapot',
	);
}

/**
 * The tip block.
 */
function tip_block(): string {
	$tip = tip_settings();

	if ( ! tip_ready() ) {
		return '';
	}

	$words = tip_words();
	$html  = '<section class="sub__tip" aria-label="' . esc_attr( $words['title'] ) . '">'
		. '<p class="sub__tip-kicker">' . esc_html( $words['kicker'] ) . '</p>'
		. '<h2 class="sub__tip-title">' . esc_html( $words['title'] ) . '</h2>'
		. '<p class="sub__tip-text">' . esc_html( $words['text'] ) . '</p>';

	if ( '' !== trim( $tip['iban'] ) ) {
		$html .= '<dl class="sub__tip-bank">'
			. ( '' !== trim( $tip['name'] ) ? '<dt>' . esc_html( $tip['name'] ) . '</dt>' : '' )
			. '<dt>' . esc_html( $words['bank'] ) . '</dt>'
			. '<dd class="sub__tip-iban">' . esc_html( $tip['iban'] ) . '</dd>'
			. ( '' !== trim( $tip['bank'] ) ? '<dt>' . esc_html( $tip['bank'] ) . '</dt>' : '' )
			. '</dl>';

		if ( '' !== trim( $tip['note'] ) ) {
			$html .= '<p class="sub__tip-note">' . esc_html( $tip['note'] ) . '</p>';
		}
	}

	if ( '' !== trim( $tip['link'] ) ) {
		$html .= '<p class="sub__tip-go"><a class="sub__send" href="' . esc_url( $tip['link'] ) . '" target="_blank" rel="noopener">'
			. esc_html( '' !== trim( $tip['label'] ) ? $tip['label'] : $words['go'] ) . '</a></p>';
	}

	return $html . '</section>';
}
