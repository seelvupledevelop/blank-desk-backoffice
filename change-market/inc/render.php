<?php
/**
 * The markup of the market parts: the ticker, the quote cards, the screener
 * table, the coins list and the currency converter. A theme may change the
 * look with CSS variables and may print the same parts with the plain calls.
 *
 * @package ChangeMarket
 */

declare( strict_types = 1 );

namespace ChangeMarket;

defined( 'ABSPATH' ) || exit;

add_action( 'wp_enqueue_scripts', __NAMESPACE__ . '\\assets' );

/**
 * The style and the script of the parts. The files are small, so every page
 * carries them: a theme may print a part in a place this plugin cannot see.
 */
function assets(): void {
	if ( is_admin() || is_feed() ) {
		return;
	}

	wp_enqueue_style( 'change-market', CHANGE_MARKET_URL . 'assets/market.css', array(), CHANGE_MARKET_VERSION );
	wp_enqueue_script(
		'change-market',
		CHANGE_MARKET_URL . 'assets/market.js',
		array(),
		CHANGE_MARKET_VERSION,
		array(
			'in_footer' => true,
			'strategy'  => 'defer',
		)
	);
}

/**
 * The look of a part: plain, panel, paper or dark.
 */
function design_of( string $design ): string {
	$designs = array( 'plain', 'panel', 'paper', 'dark' );
	$design  = sanitize_key( $design );

	return in_array( $design, $designs, true ) ? $design : 'plain';
}

/**
 * A number with the decimals a price needs.
 */
function money( float $value ): string {
	$decimals = $value >= 1 ? 2 : ( $value >= 0.01 ? 4 : 6 );

	return number_format( $value, $decimals, is_english() ? '.' : ',', is_english() ? ',' : ' ' );
}

/**
 * A percentage with a sign.
 */
function percent( float $value ): string {
	$text = number_format( abs( $value ), 2, is_english() ? '.' : ',', '' ) . '%';

	if ( $value > 0.0001 ) {
		return '+' . $text;
	}

	if ( $value < -0.0001 ) {
		return '-' . $text;
	}

	return $text;
}

/**
 * The class of a move: is-up, is-down, or nothing.
 */
function move_class( float $value ): string {
	if ( $value > 0.0001 ) {
		return ' is-up';
	}

	if ( $value < -0.0001 ) {
		return ' is-down';
	}

	return '';
}

/**
 * A short market value: 1.2T, 340B, 15M.
 */
function short_number( float $value ): string {
	$units = array(
		array( 1000000000000, 'T' ),
		array( 1000000000, 'B' ),
		array( 1000000, 'M' ),
		array( 1000, 'K' ),
	);

	foreach ( $units as $unit ) {
		if ( $value >= $unit[0] ) {
			return number_format( $value / $unit[0], 1, is_english() ? '.' : ',', '' ) . $unit[1];
		}
	}

	return number_format( $value, 0, is_english() ? '.' : ',', is_english() ? ',' : ' ' );
}

/**
 * The time of a quote in the clock of the reader.
 */
function time_text( int $stamp ): string {
	return $stamp > 0 ? wp_date( 'H:i', $stamp ) : '';
}

/**
 * One part of a table: a name, a sign and its numbers.
 *
 * @param array<string, mixed> $data price, change, percent, currency, market, time.
 * @return array<string, mixed>
 */
function item_row( string $name, string $symbol, array $data ): array {
	return array(
		'name'     => $name,
		'symbol'   => strtoupper( $symbol ),
		'price'    => (float) ( $data['price'] ?? 0 ),
		'change'   => (float) ( $data['change'] ?? 0 ),
		'percent'  => (float) ( $data['percent'] ?? 0 ),
		'currency' => (string) ( $data['currency'] ?? 'USD' ),
		'market'   => (float) ( $data['market'] ?? 0 ),
		'time'     => (int) ( $data['time'] ?? 0 ),
	);
}

/**
 * One row of a share.
 *
 * @param array<string, mixed> $quote The answer of the source.
 * @return array<string, mixed>
 */
function share_row( array $quote ): array {
	if ( (float) ( $quote['price'] ?? 0 ) <= 0 ) {
		return array();
	}

	return item_row(
		(string) ( $quote['name'] ?? $quote['symbol'] ?? '' ),
		(string) ( $quote['symbol'] ?? '' ),
		$quote
	);
}

/**
 * One row of a coin.
 *
 * @param array<string, mixed> $coin The answer of the source.
 * @return array<string, mixed>
 */
function coin_row( array $coin ): array {
	return item_row(
		(string) ( $coin['name'] ?? '' ),
		(string) ( $coin['symbol'] ?? '' ),
		array(
			'price'   => (float) ( $coin['price'] ?? 0 ),
			'change'  => (float) ( $coin['change'] ?? 0 ),
			'percent' => (float) ( $coin['change'] ?? 0 ),
			'market'  => (float) ( $coin['market'] ?? 0 ),
			'time'    => (int) ( $coin['at'] ?? 0 ),
		)
	);
}

/**
 * The rows of the ticker: the shares, the coins and the currencies.
 *
 * @return array<int, array<string, mixed>>
 */
function ticker_rows( string $kind = 'all' ): array {
	$kind  = in_array( $kind, array( 'all', 'stocks', 'crypto', 'fx' ), true ) ? $kind : 'all';
	$saved = settings();
	$rows  = array();

	if ( 'all' === $kind || 'stocks' === $kind ) {
		foreach ( stock_quotes( stock_symbols( (string) $saved['stocks'] ) ) as $quote ) {
			$row = share_row( $quote );
			if ( array() !== $row ) {
				$rows[] = $row;
			}
		}
	}

	if ( 'all' === $kind || 'crypto' === $kind ) {
		foreach ( coin_quotes( coin_list( (string) $saved['coins'] ) ) as $coin ) {
			$rows[] = coin_row( $coin );
		}
	}

	if ( 'all' === $kind || 'fx' === $kind ) {
		$rates = currency_rates();
		$pairs = array( 'EUR/USD', 'USD/HUF', 'EUR/HUF' );

		foreach ( $pairs as $pair ) {
			$parts = explode( '/', $pair );
			$one   = convert( 1.0, $parts[0], $parts[1] );

			if ( array() === $one ) {
				continue;
			}

			$rows[] = item_row( $pair, $pair, $one );
		}
	}

	return (array) apply_filters( 'change_market_ticker_rows', $rows, $kind );
}

/**
 * One item of the ticker.
 *
 * @param array<string, mixed> $row The row.
 */
function ticker_item( array $row ): string {
	return '<span class="change-ticker__item">'
		. '<span class="change-ticker__sym">' . esc_html( (string) $row['symbol'] ) . '</span>'
		. '<span class="change-ticker__price">' . esc_html( money( (float) $row['price'] ) ) . '</span>'
		. '<span class="change-ticker__change' . esc_attr( move_class( (float) $row['percent'] ) ) . '">' . esc_html( percent( (float) $row['percent'] ) ) . '</span>'
		. '</span>';
}

/**
 * The ticker.
 *
 * @param array<string, mixed> $args kind, label, move, speed.
 */
function ticker_html( array $args = array() ): string {
	$args = wp_parse_args(
		$args,
		array(
			'kind'   => 'all',
			'label'  => '',
			'move'   => true,
			'speed'  => 45,
			'design' => 'plain',
		)
	);

	$design = design_of( (string) $args['design'] );
	$rows   = ticker_rows( (string) $args['kind'] );
	$label = '' !== (string) $args['label']
		? '<span class="change-market__label">' . esc_html( (string) $args['label'] ) . '</span>'
		: '';

	if ( array() === $rows ) {
		return '<div class="change-market change-market--empty change-market--' . esc_attr( $design ) . '">' . $label
			. '<p class="change-market__note">' . esc_html( desk_t( 'A piaci adat most nem érhető el.', 'Market data is not available now.' ) ) . '</p></div>';
	}

	$items = '';
	foreach ( $rows as $row ) {
		$items .= ticker_item( $row );
	}

	$move  = (bool) $args['move'];
	$speed = max( 15, min( 120, (int) $args['speed'] ) );

	return '<div class="change-market change-market--' . esc_attr( $design ) . ' change-ticker' . esc_attr( $move ? ' change-ticker--moving' : ' change-ticker--still' ) . '">'
		. $label
		. '<div class="change-ticker__window"><div class="change-ticker__track" style="--change-market-speed:' . esc_attr( (string) $speed ) . 's">'
		. '<span class="change-ticker__group">' . $items . '</span>'
		. ( $move ? '<span class="change-ticker__group" aria-hidden="true">' . $items . '</span>' : '' )
		. '</div></div></div>';
}

/**
 * Quote cards or a screener table.
 *
 * @param string               $symbols Comma separated symbols.
 * @param array<string, mixed> $args    kind, layout, label.
 */
function quotes_html( string $symbols, array $args = array() ): string {
	$args = wp_parse_args(
		$args,
		array(
			'kind'   => 'stocks',
			'layout' => 'cards',
			'label'  => '',
			'design' => 'plain',
		)
	);

	$design = design_of( (string) $args['design'] );
	$layout = in_array( (string) $args['layout'], array( 'cards', 'table', 'screener' ), true ) ? (string) $args['layout'] : 'cards';
	$layout = 'screener' === $layout ? 'table' : $layout;
	$rows   = array();

	if ( 'crypto' === $args['kind'] ) {
		foreach ( coin_quotes( coin_list( $symbols ) ) as $coin ) {
			$rows[] = coin_row( $coin );
		}
	} else {
		foreach ( stock_quotes( stock_symbols( $symbols ) ) as $quote ) {
			$row = share_row( $quote );
			if ( array() !== $row ) {
				$rows[] = $row;
			}
		}
	}

	if ( array() === $rows ) {
		return '<div class="change-market change-market--empty change-market--' . esc_attr( $design ) . '"><p class="change-market__note">'
			. esc_html( desk_t( 'Nincs ár ehhez a jelzéshez most.', 'No price for this symbol now.' ) ) . '</p></div>';
	}

	$html = '<div class="change-market change-market--' . esc_attr( $design ) . ' change-quotes change-quotes--' . esc_attr( $layout ) . '">';

	if ( '' !== (string) $args['label'] ) {
		$html .= '<h3 class="change-market__title">' . esc_html( (string) $args['label'] ) . '</h3>';
	}

	if ( 'table' === $layout ) {
		$html .= '<table class="change-quotes__table"><thead><tr>'
			. '<th scope="col">' . esc_html( desk_t( 'Név', 'Name' ) ) . '</th>'
			. '<th scope="col">' . esc_html( desk_t( 'Ár', 'Last' ) ) . '</th>'
			. '<th scope="col">' . esc_html( desk_t( 'Változás', 'Change' ) ) . '</th>'
			. '<th scope="col">' . esc_html( desk_t( 'Idő', 'Time' ) ) . '</th>'
			. '</tr></thead><tbody>';

		foreach ( $rows as $row ) {
			$html .= '<tr>'
				. '<td><span class="change-quotes__sym">' . esc_html( (string) $row['symbol'] ) . '</span> <span class="change-quotes__name">' . esc_html( (string) $row['name'] ) . '</span></td>'
				. '<td>' . esc_html( money( (float) $row['price'] ) ) . ' <span class="change-quotes__cur">' . esc_html( (string) $row['currency'] ) . '</span></td>'
				. '<td><span class="change-quotes__move' . esc_attr( move_class( (float) $row['percent'] ) ) . '">' . esc_html( percent( (float) $row['percent'] ) ) . '</span></td>'
				. '<td>' . esc_html( time_text( (int) $row['time'] ) ) . '</td>'
				. '</tr>';
		}

		$html .= '</tbody></table>';
	} else {
		$html .= '<div class="change-quotes__grid">';

		foreach ( $rows as $row ) {
			$html .= '<article class="change-quote">'
				. '<p class="change-quote__name">' . esc_html( (string) $row['name'] ) . '</p>'
				. '<p class="change-quote__sym">' . esc_html( (string) $row['symbol'] ) . '</p>'
				. '<p class="change-quote__price">' . esc_html( money( (float) $row['price'] ) ) . ' <span class="change-quote__cur">' . esc_html( (string) $row['currency'] ) . '</span></p>'
				. '<p class="change-quote__change' . esc_attr( move_class( (float) $row['percent'] ) ) . '">' . esc_html( percent( (float) $row['percent'] ) ) . '</p>'
				. '</article>';
		}

		$html .= '</div>';
	}

	return $html . '</div>';
}

/**
 * The list of the top coins.
 *
 * @param array<string, mixed> $args limit, label.
 */
function coins_html( array $args = array() ): string {
	$args  = wp_parse_args(
		$args,
		array(
			'limit'  => 10,
			'label'  => '',
			'design' => 'plain',
		)
	);
	$design = design_of( (string) $args['design'] );
	$limit  = max( 1, min( 50, (int) $args['limit'] ) );
	$rows  = array();

	foreach ( coin_quotes( array(), $limit ) as $coin ) {
		$rows[] = coin_row( $coin );
	}

	$html = '<div class="change-market change-market--' . esc_attr( $design ) . ' change-coins">';

	if ( '' !== (string) $args['label'] ) {
		$html .= '<h3 class="change-market__title">' . esc_html( (string) $args['label'] ) . '</h3>';
	}

	if ( array() === $rows ) {
		return '<div class="change-market change-market--empty change-market--' . esc_attr( $design ) . '"><p class="change-market__note">'
			. esc_html( desk_t( 'A kripto árak most nem érhetők el.', 'The coin prices are not available now.' ) ) . '</p></div>';
	}

	$html .= '<table class="change-coins__table"><thead><tr>'
		. '<th scope="col">' . esc_html( desk_t( 'Hely', 'Rank' ) ) . '</th>'
		. '<th scope="col">' . esc_html( desk_t( 'Érme', 'Coin' ) ) . '</th>'
		. '<th scope="col">' . esc_html( desk_t( 'Ár', 'Price' ) ) . '</th>'
		. '<th scope="col">' . esc_html( desk_t( '24 óra', '24 h' ) ) . '</th>'
		. '<th scope="col">' . esc_html( desk_t( 'Piaci érték', 'Market cap' ) ) . '</th>'
		. '</tr></thead><tbody>';

	foreach ( $rows as $index => $row ) {
		$html .= '<tr>'
			. '<td>' . esc_html( (string) ( $index + 1 ) ) . '</td>'
			. '<td><span class="change-coins__sym">' . esc_html( (string) $row['symbol'] ) . '</span> ' . esc_html( (string) $row['name'] ) . '</td>'
			. '<td>' . esc_html( money( (float) $row['price'] ) ) . '</td>'
			. '<td><span class="change-coins__move' . esc_attr( move_class( (float) $row['percent'] ) ) . '">' . esc_html( percent( (float) $row['percent'] ) ) . '</span></td>'
			. '<td>' . esc_html( short_number( (float) $row['market'] ) ) . '</td>'
			. '</tr>';
	}

	return $html . '</tbody></table></div>';
}

/**
 * The currency converter. The reference rates travel with the page, so the
 * converter needs no second request. It works with no JavaScript too: the
 * first answer is printed by the desk.
 *
 * @param array<string, mixed> $args amount, from, to.
 */
function convert_html( array $args = array() ): string {
	$args  = wp_parse_args(
		$args,
		array(
			'amount' => 100,
			'from'   => 'EUR',
			'to'     => 'USD',
			'design' => 'plain',
		)
	);
	$design = design_of( (string) $args['design'] );
	$rates  = currency_rates();
	unset( $rates['date'], $rates['prev'] );

	if ( array() === $rates ) {
		return '<div class="change-market change-market--empty change-market--' . esc_attr( $design ) . '"><p class="change-market__note">'
			. esc_html( desk_t( 'Az árfolyam most nem érhető el.', 'The rates are not available now.' ) ) . '</p></div>';
	}

	$rates['EUR'] = 1.0;
	ksort( $rates );

	$amount = max( 0, (float) $args['amount'] );
	$from   = strtoupper( (string) $args['from'] );
	$to     = strtoupper( (string) $args['to'] );

	if ( ! isset( $rates[ $from ] ) ) {
		$from = 'EUR';
	}

	if ( ! isset( $rates[ $to ] ) || $to === $from ) {
		$to = 'EUR' === $from ? 'USD' : 'EUR';
	}

	$out  = $amount * (float) $rates[ $to ] / (float) $rates[ $from ];
	$data = wp_json_encode( $rates, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_SLASHES );
	$data = is_string( $data ) ? $data : '{}';

	$html = '<form class="change-market change-market--' . esc_attr( $design ) . ' change-convert" method="get" aria-label="' . esc_attr( desk_t( 'Átszámítás', 'Currency conversion' ) ) . '">'
		. '<script type="application/json" class="change-convert__rates">' . $data . '</script>' // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON, tags and ampersands escaped.
		. '<div class="change-convert__row">'
		. '<label class="change-convert__field"><span>' . esc_html( desk_t( 'Összeg', 'Amount' ) ) . '</span>'
		. '<input class="change-convert__amount" type="number" min="0" step="any" value="' . esc_attr( (string) $amount ) . '"></label>'
		. '<label class="change-convert__field"><span>' . esc_html( desk_t( 'Innen', 'From' ) ) . '</span><select class="change-convert__from">';

	foreach ( array_keys( $rates ) as $code ) {
		$html .= '<option value="' . esc_attr( (string) $code ) . '"' . selected( $from, (string) $code, false ) . '>' . esc_html( (string) $code ) . '</option>';
	}

	$html .= '</select></label>'
		. '<span class="change-convert__swap" aria-hidden="true">&rarr;</span>'
		. '<label class="change-convert__field"><span>' . esc_html( desk_t( 'Ide', 'To' ) ) . '</span><select class="change-convert__to">';

	foreach ( array_keys( $rates ) as $code ) {
		$html .= '<option value="' . esc_attr( (string) $code ) . '"' . selected( $to, (string) $code, false ) . '>' . esc_html( (string) $code ) . '</option>';
	}

	$html .= '</select></label></div>'
		. '<p class="change-convert__out"><output class="change-convert__value" aria-live="polite">' . esc_html( money( $out ) ) . '</output>'
		. '<span class="change-convert__code">' . esc_html( $to ) . '</span></p>'
		. '<p class="change-convert__note">' . esc_html( desk_t( 'Jegybanki referencia-árfolyam, tájékoztató adat.', 'Central bank reference rate, for information only.' ) ) . '</p>'
		. '</form>';

	return $html;
}
