<?php
/**
 * The market data of the desk.
 *
 * Three public sources, so a desk shows prices with no account and no key:
 * Nasdaq for the shares of the American market, CoinGecko for the coins, and
 * the European Central Bank through frankfurter.dev for the currencies.
 * Every answer is kept in a transient, and an old answer is kept for six
 * hours, so a slow or a closed source never stops the page.
 *
 * The prices are indicative and may be delayed. They are not a quote and not
 * advice. A desk that needs a licence buys a feed of its own.
 *
 * @package ChangeMarket
 */

declare( strict_types = 1 );

namespace ChangeMarket;

defined( 'ABSPATH' ) || exit;

/**
 * The short id of a coin, for a writer who types BTC and not bitcoin.
 *
 * @return string[]
 */
function coin_names(): array {
	return array(
		'BTC'  => 'bitcoin',
		'ETH'  => 'ethereum',
		'USDT' => 'tether',
		'BNB'  => 'binancecoin',
		'SOL'  => 'solana',
		'XRP'  => 'ripple',
		'USDC' => 'usd-coin',
		'ADA'  => 'cardano',
		'DOGE' => 'dogecoin',
		'TRX'  => 'tron',
		'AVAX' => 'avalanche-2',
		'LINK' => 'chainlink',
		'DOT'  => 'polkadot',
		'MATIC' => 'matic-network',
		'LTC'  => 'litecoin',
		'SHIB' => 'shiba-inu',
		'XLM'  => 'stellar',
		'ATOM' => 'cosmos',
		'NEAR' => 'near',
		'TON'  => 'the-open-network',
	);
}

/**
 * The CoinGecko id of one token: an id as typed, or a short symbol.
 */
function coin_id( string $token ): string {
	$token = strtoupper( trim( $token ) );
	$names = coin_names();

	if ( isset( $names[ $token ] ) ) {
		return $names[ $token ];
	}

	return sanitize_key( $token );
}

/**
 * A clean list of CoinGecko ids.
 *
 * @return string[]
 */
function coin_list( string $input ): array {
	$items = preg_split( '/[\s,;]+/', $input ) ?: array();
	$ids   = array();

	foreach ( $items as $item ) {
		$id = coin_id( $item );
		if ( '' !== $id ) {
			$ids[] = $id;
		}
	}

	return array_values( array_unique( $ids ) );
}

/**
 * Read one JSON answer.
 *
 * @param string $url The address.
 * @return array<string, mixed>
 */
function read_json( string $url ): array {
	$answer = wp_remote_get(
		$url,
		array(
			'timeout' => 8,
			'headers' => array(
				'Accept'          => 'application/json, text/plain, */*',
				'Accept-Language' => 'en',
				'User-Agent'      => 'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/124.0 Safari/537.36',
			),
		)
	);

	if ( is_wp_error( $answer ) ) {
		return array();
	}

	/* A source that says no often says why in the body of the answer, so the
	 * body is read whatever the code of the answer is. */
	$data = json_decode( (string) wp_remote_retrieve_body( $answer ), true );

	return is_array( $data ) ? $data : array();
}

/**
 * A number out of a text such as "$338.45", "-0.87%" or "41,328,814".
 */
function read_number( string $text ): float {
	$text = str_replace( array( ',', '$', '%', '+', ' ' ), '', trim( $text ) );

	if ( '' === $text || 'N/A' === $text || 'UNCH' === $text || 'NA' === $text ) {
		return 0.0;
	}

	return is_numeric( $text ) ? (float) $text : 0.0;
}

/**
 * The prices of some shares, step by step. Nasdaq answers one symbol at a time,
 * so the loop stops after eight.
 *
 * @param string[] $symbols Symbols such as AAPL, MSFT or SPY.
 * @return array<int, array<string, mixed>>
 */
function stock_quotes( array $symbols ): array {
	$symbols = array_slice( array_values( array_unique( $symbols ) ), 0, 8 );

	if ( array() === $symbols ) {
		return array();
	}

	$saved  = settings();
	$key    = 'change_market_stock_' . md5( implode( ',', $symbols ) . ':' . (string) $saved['source'] . ':' . ( '' !== key_of() ? 'k' : '' ) );
	$cached = get_transient( $key );

	if ( is_array( $cached ) ) {
		return $cached;
	}

	$rows = array();

	foreach ( $symbols as $symbol ) {
		/* A free key covers indices, commodities and shares outside the
		 * American market. Without an answer the Nasdaq source speaks. */
		$row = keyed_quote( $symbol );

		if ( ! isset( $row['price'] ) ) {
			$row = one_stock( $symbol );
		}

		if ( array() !== $row && isset( $row['price'] ) ) {
			$rows[] = $row;
		}
	}

	if ( array() === $rows ) {
		$old  = get_transient( $key . '_old' );
		$rows = is_array( $old ) ? $old : array();
	}

	set_transient( $key, $rows, array() === $rows ? 300 : 180 );

	if ( array() !== $rows ) {
		set_transient( $key . '_old', $rows, 6 * HOUR_IN_SECONDS );
	}

	return $rows;
}

/**
 * The price of one share on Nasdaq. A symbol with no share is asked again as an
 * exchange traded fund, so SPY and QQQ work too.
 *
 * @param string $symbol The symbol.
 * @return array<string, mixed>
 */
function one_stock( string $symbol ): array {
	$symbol = ltrim( strtoupper( $symbol ), '^' );

	if ( ! preg_match( '/^[A-Z0-9.\-]{1,12}$/', $symbol ) ) {
		return array();
	}

	foreach ( array( 'stocks', 'etf' ) as $class ) {
		$data = read_json( 'https://api.nasdaq.com/api/quote/' . rawurlencode( $symbol ) . '/info?assetclass=' . $class );
		$info = $data['data'] ?? array();
		$main = $info['primaryData'] ?? array();
		$last = isset( $main['lastSalePrice'] ) ? read_number( (string) $main['lastSalePrice'] ) : 0.0;

		if ( $last <= 0 || '' === (string) ( $info['symbol'] ?? '' ) ) {
			continue;
		}

		$name = (string) ( $info['companyName'] ?? $symbol );
		$name = trim( (string) preg_replace( '/\s+(Common Stock|Class [A-Z]|Ordinary Shares|American Depositary Shares).*$/i', '', $name ) );

		return array(
			'symbol'   => (string) $info['symbol'],
			'name'     => '' !== $name ? $name : $symbol,
			'price'    => $last,
			'change'   => read_number( (string) ( $main['netChange'] ?? '0' ) ),
			'percent'  => read_number( (string) ( $main['percentageChange'] ?? '0' ) ),
			'currency' => (string) ( $main['currency'] ?? 'USD' ),
			'at'       => (int) strtotime( (string) ( $main['lastTradeTimestamp'] ?? '' ) ),
		);
	}

	return array();
}

/**
 * The key of the keyed source, clean, or an empty string.
 *
 * The key never goes into the database: a saved database travels in the
 * package of the desk. It comes from wp-config first, then from the
 * environment, and a key left by version 0.2.0 in the option is read last and
 * only until the desk removes it.
 */
function key_of(): string {
	$key = '';

	if ( defined( 'CHANGE_MARKET_KEY' ) ) {
		$key = (string) constant( 'CHANGE_MARKET_KEY' );
	}

	if ( '' === $key ) {
		$env = getenv( 'CHANGE_MARKET_KEY' );

		if ( false === $env && isset( $_SERVER['CHANGE_MARKET_KEY'] ) ) {
			$env = (string) $_SERVER['CHANGE_MARKET_KEY'];
		}

		if ( false === $env && isset( $_ENV['CHANGE_MARKET_KEY'] ) ) {
			$env = (string) $_ENV['CHANGE_MARKET_KEY'];
		}

		$key = false !== $env ? (string) $env : '';
	}

	if ( '' === $key ) {
		$key = (string) settings()['key'];
	}

	return (string) preg_replace( '/[^A-Za-z0-9]/', '', $key );
}

/**
 * Where the key comes from: config, env, database, or an empty string.
 */
function key_source(): string {
	if ( defined( 'CHANGE_MARKET_KEY' ) && '' !== (string) preg_replace( '/[^A-Za-z0-9]/', '', (string) constant( 'CHANGE_MARKET_KEY' ) ) ) {
		return 'config';
	}

	$env = getenv( 'CHANGE_MARKET_KEY' );

	if ( false === $env && isset( $_SERVER['CHANGE_MARKET_KEY'] ) ) {
		$env = (string) $_SERVER['CHANGE_MARKET_KEY'];
	}

	if ( false !== $env && '' !== (string) preg_replace( '/[^A-Za-z0-9]/', '', (string) $env ) ) {
		return 'env';
	}

	if ( '' !== (string) preg_replace( '/[^A-Za-z0-9]/', '', (string) settings()['key'] ) ) {
		return 'database';
	}

	return '';
}

/**
 * The name of the source, for the screen and for the cache.
 */
function source_name(): string {
	$names = array(
		'twelvedata'   => 'Twelve Data',
		'alphavantage' => 'Alpha Vantage',
		'eodhd'        => 'EODHD',
	);

	return $names[ (string) settings()['source'] ] ?? '';
}

/**
 * The price of one share from the source of the free key. An empty array when
 * the desk keeps no key. An error key when the source says no.
 *
 * @param string $symbol The symbol as the writer typed it.
 * @return array<string, mixed>
 */
function keyed_quote( string $symbol ): array {
	$source = (string) settings()['source'];
	$key    = key_of();

	if ( 'none' === $source || '' === $key ) {
		return array();
	}

	if ( 'twelvedata' === $source ) {
		return twelvedata_quote( $symbol, $key );
	}

	if ( 'alphavantage' === $source ) {
		return alphavantage_quote( $symbol, $key );
	}

	if ( 'eodhd' === $source ) {
		return eodhd_quote( $symbol, $key );
	}

	return array();
}

/**
 * Twelve Data, free plan: 800 calls a day, 8 a minute. A symbol such as AAPL,
 * SPX, DJI, IXIC, EUR/USD or XAU/USD.
 *
 * @param string $symbol The symbol.
 * @param string $key    The key.
 * @return array<string, mixed>
 */
function twelvedata_quote( string $symbol, string $key ): array {
	$symbol = (string) preg_replace( '/[^A-Za-z0-9.\-\/\^=]/', '', $symbol );

	if ( '' === $symbol ) {
		return array();
	}

	$data = read_json( 'https://api.twelvedata.com/quote?symbol=' . rawurlencode( $symbol ) . '&apikey=' . rawurlencode( $key ) );

	if ( isset( $data['status'] ) && 'error' === $data['status'] ) {
		return array( 'error' => (string) ( $data['message'] ?? 'Twelve Data said no.' ) );
	}

	$price = (float) ( $data['close'] ?? 0 );

	if ( $price <= 0 ) {
		return array( 'error' => (string) ( $data['message'] ?? 'Twelve Data gave no price for this symbol.' ) );
	}

	return array(
		'symbol'   => (string) ( $data['symbol'] ?? $symbol ),
		'name'     => (string) ( $data['name'] ?? $symbol ),
		'price'    => $price,
		'change'   => (float) ( $data['change'] ?? 0 ),
		'percent'  => (float) ( $data['percent_change'] ?? 0 ),
		'currency' => (string) ( $data['currency'] ?? 'USD' ),
		'at'       => (int) ( $data['last_quote_at'] ?? time() ),
	);
}

/**
 * Alpha Vantage, free plan: 25 calls a day. A share only; the free plan keeps
 * no index.
 *
 * @param string $symbol The symbol.
 * @param string $key    The key.
 * @return array<string, mixed>
 */
function alphavantage_quote( string $symbol, string $key ): array {
	$symbol = (string) preg_replace( '/[^A-Za-z0-9.\-]/', '', $symbol );

	if ( '' === $symbol ) {
		return array();
	}

	$data = read_json( 'https://www.alphavantage.co/query?function=GLOBAL_QUOTE&symbol=' . rawurlencode( $symbol ) . '&apikey=' . rawurlencode( $key ) );
	$note = (string) ( $data['Information'] ?? $data['Note'] ?? $data['Error Message'] ?? '' );
	$one  = is_array( $data['Global Quote'] ?? null ) ? $data['Global Quote'] : array();
	$price = read_number( (string) ( $one['05. price'] ?? '0' ) );

	if ( $price <= 0 ) {
		return array( 'error' => '' !== $note ? $note : 'Alpha Vantage gave no price for this symbol.' );
	}

	return array(
		'symbol'   => (string) ( $one['01. symbol'] ?? $symbol ),
		'name'     => (string) ( $one['01. symbol'] ?? $symbol ),
		'price'    => $price,
		'change'   => read_number( (string) ( $one['09. change'] ?? '0' ) ),
		'percent'  => read_number( (string) ( $one['10. change percent'] ?? '0' ) ),
		'currency' => 'USD',
		'at'       => (int) strtotime( (string) ( $one['07. latest trading day'] ?? '' ) ),
	);
}

/**
 * EODHD, free plan: 20 calls a day. A share, a currency or a coin with the
 * suffix of the market, for example AAPL.US, EURUSD.FOREX or BTC-USD.CC.
 *
 * @param string $symbol The symbol.
 * @param string $key    The key.
 * @return array<string, mixed>
 */
function eodhd_quote( string $symbol, string $key ): array {
	$symbol = (string) preg_replace( '/[^A-Za-z0-9.\-]/', '', $symbol );

	if ( '' === $symbol ) {
		return array();
	}

	if ( false === strpos( $symbol, '.' ) ) {
		$symbol .= '.US';
	}

	$data = read_json( 'https://eodhd.com/api/real-time/' . rawurlencode( $symbol ) . '?api_token=' . rawurlencode( $key ) . '&fmt=json' );
	$price = (float) ( $data['close'] ?? 0 );

	if ( $price <= 0 ) {
		return array( 'error' => 'EODHD gave no price. Check the key and the suffix of the symbol, for example AAPL.US.' );
	}

	$suffix   = strtoupper( (string) substr( (string) strrchr( $symbol, '.' ), 1 ) );
	$currency = array(
		'LSE' => 'GBP',
		'DE'  => 'EUR',
		'PA'  => 'EUR',
		'AS'  => 'EUR',
		'MI'  => 'EUR',
		'SW'  => 'CHF',
		'TO'  => 'CAD',
		'V'   => 'CAD',
		'T'   => 'JPY',
		'HK'  => 'HKD',
		'SI'  => 'SGD',
		'AX'  => 'AUD',
	)[ $suffix ] ?? 'USD';

	return array(
		'symbol'   => $symbol,
		'name'     => $symbol,
		'price'    => $price,
		'change'   => (float) ( $data['change'] ?? 0 ),
		'percent'  => (float) ( $data['change_p'] ?? 0 ),
		'currency' => $currency,
		'at'       => (int) ( $data['timestamp'] ?? time() ),
	);
}

/**
 * One answer of the keyed source, for the check button of the screen.
 *
 * @return array<string, mixed> ok, text.
 */
function source_test(): array {
	$saved   = settings();
	$symbols = stock_symbols( (string) $saved['stocks'] );
	$symbol  = '' !== (string) ( $symbols[0] ?? '' ) ? (string) $symbols[0] : 'AAPL';

	if ( '' === source_name() ) {
		return array( 'ok' => false, 'text' => desk_t( 'Nincs kulcsos forrás kiválasztva.', 'No keyed source is chosen.' ) );
	}

	if ( '' === key_of() ) {
		return array( 'ok' => false, 'text' => desk_t( 'Nincs kulcs. Illeszd be a kulcsot, és mentés után próbáld újra.', 'There is no key. Paste the key, and try again after the save.' ) );
	}

	$row = keyed_quote( $symbol );

	if ( isset( $row['price'] ) ) {
		return array(
			'ok'   => true,
			'text' => sprintf(
				/* translators: 1: source, 2: symbol, 3: price, 4: percent. */
				desk_t( '%1$s: %2$s ára %3$s, változás %4$s.', '%1$s: %2$s at %3$s, change %4$s.' ),
				source_name(),
				(string) $row['symbol'],
				number_format( (float) $row['price'], 2, '.', '' ),
				number_format( (float) $row['percent'], 2, '.', '' ) . '%'
			),
		);
	}

	$error = (string) ( $row['error'] ?? '' );

	return array(
		'ok'   => false,
		'text' => '' !== $error ? $error : desk_t( 'A forrás nem adott árat ehhez a jelzéshez.', 'The source gave no price for this symbol.' ),
	);
}

/**
 * The price of some coins from CoinGecko. With no id, the top of the market.
 *
 * @param string[] $ids   CoinGecko ids.
 * @param int      $limit How many coins, when there is no id.
 * @return array<int, array<string, mixed>>
 */
function coin_quotes( array $ids = array(), int $limit = 0 ): array {
	$ids   = array_slice( $ids, 0, 30 );
	$limit = max( 1, min( 50, 0 === $limit ? 10 : $limit ) );
	$key   = 'change_market_coin_' . md5( implode( ',', $ids ) . ':' . $limit );
	$cache = get_transient( $key );

	if ( is_array( $cache ) ) {
		return $cache;
	}

	$query = array(
		'vs_currency' => 'usd',
		'order'       => 'market_cap_desc',
		'per_page'    => array() === $ids ? (string) $limit : '30',
		'page'        => '1',
	);

	if ( array() !== $ids ) {
		$query['ids'] = implode( ',', $ids );
	}

	$data = read_json( 'https://api.coingecko.com/api/v3/coins/markets?' . http_build_query( $query ) );
	$rows = array();

	foreach ( $data as $coin ) {
		if ( ! is_array( $coin ) || ! isset( $coin['current_price'] ) ) {
			continue;
		}

		$rows[] = array(
			'id'     => (string) ( $coin['id'] ?? '' ),
			'name'   => (string) ( $coin['name'] ?? '' ),
			'symbol' => strtoupper( (string) ( $coin['symbol'] ?? '' ) ),
			'price'  => (float) $coin['current_price'],
			'change' => (float) ( $coin['price_change_percentage_24h'] ?? 0 ),
			'market' => (float) ( $coin['market_cap'] ?? 0 ),
			'at'     => (int) ( $coin['last_updated'] ?? '' ) === 0 ? time() : (int) strtotime( (string) ( $coin['last_updated'] ?? '' ) ),
		);
	}

	if ( array() === $rows ) {
		$old  = get_transient( $key . '_old' );
		$rows = is_array( $old ) ? $old : array();
	}

	set_transient( $key, $rows, array() === $rows ? 300 : 180 );

	if ( array() !== $rows ) {
		set_transient( $key . '_old', $rows, 6 * HOUR_IN_SECONDS );
	}

	return $rows;
}

/**
 * The reference rates of the European Central Bank, with the euro as the base.
 * The answer holds the last day, the day before it, and the change between the
 * two, so the ticker shows a move on a currency pair too.
 *
 * @return array<string, mixed>
 */
function currency_rates(): array {
	$key   = 'change_market_fx_eur';
	$cache = get_transient( $key );

	if ( is_array( $cache ) ) {
		return $cache;
	}

	$start  = gmdate( 'Y-m-d', time() - 10 * DAY_IN_SECONDS );
	$data   = read_json( 'https://api.frankfurter.dev/v1/' . $start . '..?base=EUR' );
	$series = is_array( $data['rates'] ?? null ) ? $data['rates'] : array();
	$dates  = array_keys( $series );
	sort( $dates );
	$rates = array();

	if ( array() !== $dates ) {
		$last  = (string) end( $dates );
		$prev  = count( $dates ) > 1 ? (string) $dates[ count( $dates ) - 2 ] : '';
		$today = $series[ $last ] ?? array();

		if ( is_array( $today ) ) {
			foreach ( $today as $code => $value ) {
				$code = strtoupper( (string) $code );
				if ( preg_match( '/^[A-Z]{3}$/', $code ) ) {
					$rates[ $code ] = (float) $value;
				}
			}
		}

		if ( '' !== $prev && is_array( $series[ $prev ] ?? null ) ) {
			$before = array();
			foreach ( $series[ $prev ] as $code => $value ) {
				$code = strtoupper( (string) $code );
				if ( preg_match( '/^[A-Z]{3}$/', $code ) ) {
					$before[ $code ] = (float) $value;
				}
			}
			$before['EUR'] = 1.0;
			$rates['prev'] = $before;
		}

		$rates['EUR']  = 1.0;
		$rates['date'] = $last;
	}

	if ( array() === $rates ) {
		$old   = get_transient( $key . '_old' );
		$rates = is_array( $old ) ? $old : array();
	}

	set_transient( $key, $rates, array() === $rates ? 300 : 1800 );

	if ( array() !== $rates ) {
		set_transient( $key . '_old', $rates, 6 * HOUR_IN_SECONDS );
	}

	return $rates;
}

/**
 * One conversion at the reference rate.
 *
 * @return array<string, mixed>
 */
function convert( float $amount, string $from, string $to ): array {
	$from = strtoupper( sanitize_key( $from ) );
	$to   = strtoupper( sanitize_key( $to ) );

	if ( $amount < 0 || $amount > 1000000000000 || ! preg_match( '/^[A-Z]{3}$/', $from ) || ! preg_match( '/^[A-Z]{3}$/', $to ) ) {
		return array();
	}

	if ( $from === $to ) {
		return array( 'price' => 1.0, 'change' => 0.0, 'percent' => 0.0, 'currency' => $to );
	}

	$rates = currency_rates();

	if ( ! isset( $rates[ $from ], $rates[ $to ] ) ) {
		return array();
	}

	$rate   = (float) $rates[ $to ] / (float) $rates[ $from ];
	$before = is_array( $rates['prev'] ?? null ) ? $rates['prev'] : array();
	$move   = 0.0;

	if ( isset( $before[ $from ], $before[ $to ] ) && (float) $before[ $from ] > 0 ) {
		$old  = (float) $before[ $to ] / (float) $before[ $from ];
		$move = $old > 0 ? ( $rate / $old - 1 ) * 100 : 0.0;
	}

	return array(
		'price'    => $rate,
		'change'   => $move,
		'percent'  => $move,
		'currency' => $to,
	);
}
