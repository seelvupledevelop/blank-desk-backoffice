<?php
/**
 * The price of a plan and the way money comes in.
 *
 * The paper sells its own plans: the price of each plan sits in one option, the
 * desk edits it on the Prices and payment screen, and the reader pays on the
 * hosted page of the payment provider. No card number reaches this server: the
 * provider keeps it and tells this site, with a signed message, that the money
 * arrived.
 *
 * One provider fits here: Stripe, with its hosted checkout and its webhook.
 * Another provider is a second file, not a rewrite: the site asks
 * payment_checkout_open() for a payment page and payment_webhook() for the
 * answer.
 *
 * @package ChangePaper
 */

declare( strict_types = 1 );

namespace ChangeReaders;

defined( 'ABSPATH' ) || exit;

/** Where the price of each plan lives. */
const PRICES_OPTION = 'change_plan_prices';

/** Where the keys of the provider and the open window live. */
const PAYMENT_OPTION = 'change_payment';

/** Where the tip of each paper lives: an account number and a tip page. */
const TIP_OPTION = 'change_tips';

/** How long a signed payment reference stays good. */
const PAYMENT_REF_TTL = 3600;

/** How old a signed webhook message may be. */
const PAYMENT_SIGN_TOLERANCE = 300;

/**
 * The currencies the desk may pick, and how each one prints.
 *
 * @return array<string, string>
 */
function payment_currencies(): array {
	return array(
		'HUF' => 'HUF',
		'EUR' => 'EUR',
		'USD' => 'USD',
		'GBP' => 'GBP',
		'AED' => 'AED',
	);
}

/**
 * Currencies with no subunit: the smallest unit of the currency is the unit a
 * reader knows. Two forints is two forints, not two fillér.
 *
 * @return array<int, string>
 */
function payment_zero_decimal(): array {
	return array( 'HUF', 'JPY', 'KRW', 'CLP', 'ISK', 'VND', 'XOF', 'XAF' );
}

/**
 * How many decimals the provider counts in this currency.
 *
 * @param string $currency The currency.
 */
function payment_minor( string $currency ): int {
	return in_array( strtoupper( $currency ), payment_zero_decimal(), true ) ? 0 : 2;
}

/**
 * A sum as the paper prints it: "1 490 Ft", "€ 6", "AED 19".
 *
 * @param int    $amount   The sum in minor units.
 * @param string $currency The currency.
 */
function payment_money( int $amount, string $currency ): string {
	$currency = strtoupper( $currency );
	$minor    = payment_minor( $currency );
	$value    = $minor > 0 ? $amount / ( 10 ** $minor ) : $amount;
	$whole    = 0 === ( $minor > 0 ? $amount % ( 10 ** $minor ) : 0 );

	$text = number_format( $value, $whole ? 0 : $minor, ',', ' ' );

	if ( 'HUF' === $currency ) {
		return $text . ' Ft';
	}

	if ( 'EUR' === $currency ) {
		return '€ ' . $text;
	}

	if ( 'USD' === $currency ) {
		return '$ ' . $text;
	}

	if ( 'GBP' === $currency ) {
		return '£ ' . $text;
	}

	return $currency . ' ' . $text;
}

/**
 * The price of the plans of a paper as the theme ships them, in minor units.
 *
 * @param string $paper Paper slug.
 * @return array<string, array{amount: int, currency: string, period: string}>
 */
function plan_price_defaults( string $paper ): array {
	if ( 'eclectic' === $paper ) {
		return array(
			'digital' => array(
				'amount'   => 600,
				'currency' => 'EUR',
				'period'   => 'month',
			),
			'premium' => array(
				'amount'   => 1200,
				'currency' => 'EUR',
				'period'   => 'month',
			),
			'annual'  => array(
				'amount'   => 12000,
				'currency' => 'EUR',
				'period'   => 'year',
			),
		);
	}

	if ( 'letterofpalms' === $paper ) {
		return array(
			'digital' => array(
				'amount'   => 1900,
				'currency' => 'AED',
				'period'   => 'month',
			),
			'premium' => array(
				'amount'   => 3900,
				'currency' => 'AED',
				'period'   => 'month',
			),
			'annual'  => array(
				'amount'   => 39000,
				'currency' => 'AED',
				'period'   => 'year',
			),
		);
	}

	return array(
		'digital' => array(
			'amount'   => 1490,
			'currency' => 'HUF',
			'period'   => 'month',
		),
		'premium' => array(
			'amount'   => 2990,
			'currency' => 'HUF',
			'period'   => 'month',
		),
		'annual'  => array(
			'amount'   => 29900,
			'currency' => 'HUF',
			'period'   => 'year',
		),
	);
}

/**
 * The price of one plan of a paper: the number the desk set, or the number the
 * theme ships with.
 *
 * @param string $key   The key of the plan.
 * @param string $paper Paper slug, empty for the paper of this site.
 * @return array{amount: int, currency: string, period: string, shown: string}
 */
function plan_price( string $key, string $paper = '' ): array {
	$paper = '' !== $paper ? $paper : paper();
	$all   = get_option( PRICES_OPTION, array() );
	$all   = is_array( $all ) ? $all : array();
	$row   = isset( $all[ $paper ][ $key ] ) && is_array( $all[ $paper ][ $key ] ) ? $all[ $paper ][ $key ] : array();

	$defaults = plan_price_defaults( $paper );
	$base     = $defaults[ $key ] ?? array(
		'amount'   => 0,
		'currency' => 'EUR',
		'period'   => 'month',
	);

	$currency = strtoupper( sanitize_text_field( (string) ( $row['currency'] ?? $base['currency'] ) ) );
	$currency = isset( payment_currencies()[ $currency ] ) ? $currency : $base['currency'];
	$amount   = max( 0, (int) ( $row['amount'] ?? $base['amount'] ) );
	$period   = 'year' === ( $row['period'] ?? $base['period'] ) ? 'year' : 'month';
	$shown    = trim( sanitize_text_field( (string) ( $row['shown'] ?? '' ) ) );

	return array(
		'amount'   => $amount,
		'currency' => $currency,
		'period'   => $period,
		'shown'    => '' !== $shown ? $shown : payment_money( $amount, $currency ),
	);
}

/**
 * May this plan be sold now? A plan without a price is not for sale: the paper
 * opens no payment page for it, so nobody gets it free.
 *
 * @param string $key The key of the plan.
 */
function plan_sells( string $key ): bool {
	return plan_price( $key )['amount'] > 0;
}

/**
 * The word under the price: "per month" or "per year", in the language of the
 * paper.
 *
 * @param string $period month or year.
 * @param string $paper  Paper slug.
 */
function plan_period_words( string $period, string $paper = '' ): string {
	$paper = '' !== $paper ? $paper : paper();

	if ( is_english( $paper ) ) {
		return 'year' === $period ? 'per year' : 'per month';
	}

	return 'year' === $period ? 'évente' : 'havonta';
}

/**
 * The settings of the payment: the mode, the keys of the provider and the open
 * window of the paper.
 *
 * @return array{mode: string, sk_test: string, whsec_test: string, sk_live: string, whsec_live: string, days: int}
 */
function payment_settings(): array {
	$saved = get_option( PAYMENT_OPTION, array() );
	$saved = is_array( $saved ) ? $saved : array();

	return array(
		'mode'       => 'live' === ( $saved['mode'] ?? '' ) ? 'live' : 'test',
		'sk_test'    => (string) ( $saved['sk_test'] ?? '' ),
		'whsec_test' => (string) ( $saved['whsec_test'] ?? '' ),
		'sk_live'    => (string) ( $saved['sk_live'] ?? '' ),
		'whsec_live' => (string) ( $saved['whsec_live'] ?? '' ),
		'days'       => max( 0, (int) ( $saved['days'] ?? 0 ) ),
	);
}

/**
 * One key of the provider for the mode the desk chose. A constant in wp-config
 * wins over the stored key, so the key can stay out of the database.
 *
 * @param string $which secret or webhook.
 */
function payment_key( string $which ): string {
	$settings = payment_settings();
	$mode     = $settings['mode'];

	$field = 'secret' === $which ? 'sk_' . $mode : 'whsec_' . $mode;
	$const = 'secret' === $which
		? ( 'live' === $mode ? 'CHANGE_STRIPE_SECRET_LIVE' : 'CHANGE_STRIPE_SECRET_TEST' )
		: ( 'live' === $mode ? 'CHANGE_STRIPE_WEBHOOK_LIVE' : 'CHANGE_STRIPE_WEBHOOK_TEST' );

	if ( defined( $const ) && '' !== trim( (string) constant( $const ) ) ) {
		return trim( (string) constant( $const ) );
	}

	return trim( (string) ( $settings[ $field ] ?? '' ) );
}

/**
 * Can a reader pay on this site now?
 */
function payment_ready(): bool {
	return '' !== payment_key( 'secret' );
}

/**
 * Can this site check the word of the provider?
 */
function payment_webhook_ready(): bool {
	return '' !== payment_key( 'webhook' );
}

/**
 * Is the site taking real money? The desk screen says so in one word.
 */
function payment_is_live(): bool {
	return 'live' === payment_settings()['mode'] && payment_ready();
}

/**
 * The webhook address the provider calls. It stays the same in both modes.
 */
function payment_webhook_url(): string {
	return admin_url( 'admin-post.php?action=change_payment_webhook' );
}

/**
 * A signed reference to one address and one plan. It travels to the provider
 * and comes back on the success page, so the page can find the record without a
 * reader account.
 *
 * @param string $email The address.
 * @param string $plan  The key of the plan.
 */
function payment_reference( string $email, string $plan ): string {
	$body = base64_encode( strtolower( trim( $email ) ) . '|' . $plan . '|' . ( time() + PAYMENT_REF_TTL ) );
	$body = rtrim( strtr( $body, '+/', '-_' ), '=' );

	return $body . '.' . hash_hmac( 'sha256', $body, wp_salt( 'auth' ) );
}

/**
 * The address and the plan behind a reference, when the mark is good and the
 * reference is young enough.
 *
 * @param string $ref The reference from the address bar.
 * @return array{email: string, plan: string}|array{}
 */
function payment_reference_read( string $ref ): array {
	$parts = explode( '.', $ref );

	if ( 2 !== count( $parts ) ) {
		return array();
	}

	$body = $parts[0];
	$want = hash_hmac( 'sha256', $body, wp_salt( 'auth' ) );

	if ( ! hash_equals( $want, $parts[1] ) ) {
		return array();
	}

	$raw   = (string) base64_decode( strtr( $body, '-_', '+/' ), true );
	$cells = explode( '|', $raw );

	if ( 3 !== count( $cells ) ) {
		return array();
	}

	list( $email, $plan, $until ) = $cells;

	if ( (int) $until < time() ) {
		return array();
	}

	$email = sanitize_email( $email );
	$plan  = sanitize_key( $plan );

	if ( '' === $email || ! is_email( $email ) ) {
		return array();
	}

	$keys = array();

	foreach ( plans( paper() ) as $one ) {
		$keys[] = (string) $one['key'];
	}

	if ( ! in_array( $plan, $keys, true ) ) {
		return array();
	}

	return array(
		'email' => $email,
		'plan'  => $plan,
	);
}

/**
 * Call the provider.
 *
 * @param string              $method GET or POST.
 * @param string              $path   The path after /v1/.
 * @param array<string,mixed> $params The fields of the call.
 * @return array{ok: bool, data: array<string, mixed>, error: string}
 */
function payment_api( string $method, string $path, array $params = array() ): array {
	$key = payment_key( 'secret' );

	if ( '' === $key ) {
		return array(
			'ok'    => false,
			'data'  => array(),
			'error' => 'no key',
		);
	}

	$base = (string) apply_filters( 'change_paper_payment_api_base', 'https://api.stripe.com' );
	$url  = rtrim( $base, '/' ) . '/v1/' . ltrim( $path, '/' );

	$args = array(
		'method'  => $method,
		'timeout' => 20,
		'headers' => array(
			'Authorization' => 'Bearer ' . $key,
		),
	);

	if ( 'POST' === $method ) {
		$args['body'] = $params;
	} else {
		$url = add_query_arg( $params, $url );
	}

	$answer = wp_remote_request( $url, $args );

	if ( is_wp_error( $answer ) ) {
		return array(
			'ok'    => false,
			'data'  => array(),
			'error' => $answer->get_error_message(),
		);
	}

	$data = json_decode( (string) wp_remote_retrieve_body( $answer ), true );
	$data = is_array( $data ) ? $data : array();
	$code = (int) wp_remote_retrieve_response_code( $answer );

	if ( $code < 200 || $code > 299 ) {
		return array(
			'ok'    => false,
			'data'  => $data,
			'error' => (string) ( $data['error']['message'] ?? 'http ' . $code ),
		);
	}

	return array(
		'ok'    => true,
		'data'  => $data,
		'error' => '',
	);
}

/**
 * Open the payment page of the provider for one address and one plan.
 *
 * The card fields stay on the page of the provider. The plan, its price and the
 * address travel with the payment as a signed reference and as metadata, so the
 * webhook can find the reader even when the browser never comes back.
 *
 * @param string $email The address.
 * @param string $plan  The key of the plan.
 * @return array{ok: bool, url: string, error: string}
 */
function payment_checkout_open( string $email, string $plan ): array {
	$email = strtolower( trim( $email ) );
	$price = plan_price( $plan );
	$name  = subscription_plan_label( $plan ) . ' · ' . paper_name( paper() );

	/* No price means no sale: the provider is never called. */
	if ( $price['amount'] < 1 ) {
		return array(
			'ok'    => false,
			'url'   => '',
			'error' => 'no price',
		);
	}
	$ref   = payment_reference( $email, $plan );
	$back  = add_query_arg( 'change_ref', rawurlencode( $ref ), subscribe_url() );

	$params = array(
		'mode'                                      => 'subscription',
		'success_url'                               => $back . '&session_id={CHECKOUT_SESSION_ID}',
		'cancel_url'                                => add_query_arg( 'change_sub', 'cancel', subscribe_url() ),
		'client_reference_id'                       => $ref,
		'customer_email'                            => $email,
		'line_items[0][quantity]'                   => 1,
		'line_items[0][price_data][currency]'        => strtolower( $price['currency'] ),
		'line_items[0][price_data][unit_amount]'     => $price['amount'],
		'line_items[0][price_data][recurring][interval]' => $price['period'],
		'line_items[0][price_data][product_data][name]'  => $name,
		'metadata[email]'                           => $email,
		'metadata[plan]'                            => $plan,
		'subscription_data[metadata][email]'        => $email,
		'subscription_data[metadata][plan]'         => $plan,
	);

	$answer = payment_api( 'POST', 'checkout/sessions', $params );

	if ( ! $answer['ok'] ) {
		log_add( 'payment', 0, desk_t( 'A fizetés oldala nem nyílt meg', 'The payment page did not open' ) . ': ' . $answer['error'] );

		return array(
			'ok'    => false,
			'url'   => '',
			'error' => $answer['error'],
		);
	}

	return array(
		'ok'    => true,
		'url'   => (string) ( $answer['data']['url'] ?? '' ),
		'error' => '',
	);
}

/**
 * The next charge date of a plan, counted from a day.
 *
 * @param string $period month or year.
 * @param int    $from   The day to count from.
 */
function payment_until( string $period, int $from ): int {
	try {
		$date = ( new \DateTimeImmutable( '@' . $from ) )->modify( 'year' === $period ? '+1 year' : '+1 month' );
	} catch ( \Exception $e ) {
		return $from + ( 'year' === $period ? YEAR_IN_SECONDS : 30 * DAY_IN_SECONDS );
	}

	return $date->getTimestamp();
}

/**
 * The day a payment arrived, in the count of the provider. A day that is
 * missing or ahead of the clock is this moment: no plan starts in the future.
 *
 * @param int $start The day the provider wrote, 0 when it wrote none.
 * @param int $now   The clock of this site.
 */
function payment_start_day( int $start, int $now ): int {
	return $start > 0 && $start <= $now ? $start : $now;
}

/**
 * The signature of a webhook message, in the shape the provider sends it:
 * t=<day>,v1=<mark>.
 *
 * @param string $payload   The raw body of the message.
 * @param string $header    The signature header.
 * @param string $secret    The webhook secret.
 * @param int    $tolerance How old the message may be, in seconds.
 */
function payment_signature_ok( string $payload, string $header, string $secret, int $tolerance = PAYMENT_SIGN_TOLERANCE ): bool {
	if ( '' === $payload || '' === $header || '' === $secret ) {
		return false;
	}

	$stamp = 0;
	$marks = array();

	foreach ( explode( ',', $header ) as $part ) {
		$pair = explode( '=', trim( $part ), 2 );

		if ( 2 !== count( $pair ) ) {
			continue;
		}

		if ( 't' === $pair[0] ) {
			$stamp = (int) $pair[1];
		}

		if ( 'v1' === $pair[0] ) {
			$marks[] = $pair[1];
		}
	}

	if ( $stamp < 1 || array() === $marks ) {
		return false;
	}

	if ( abs( time() - $stamp ) > $tolerance ) {
		return false;
	}

	$want = hash_hmac( 'sha256', $stamp . '.' . $payload, $secret );

	foreach ( $marks as $one ) {
		if ( hash_equals( $want, $one ) ) {
			return true;
		}
	}

	return false;
}

/**
 * Write one answer of the webhook and stop.
 *
 * @param int                 $code The HTTP code.
 * @param array<string,mixed> $body The answer.
 */
function payment_answer( int $code, array $body ): void {
	status_header( $code );
	header( 'Content-Type: application/json; charset=utf-8' );
	echo wp_json_encode( $body );
	exit;
}

/**
 * Keep the address of a reader who started to pay, so the desk sees the attempt
 * even when the money never arrives. No pass is given here.
 *
 * @param string $email The address.
 * @param string $plan  The key of the plan.
 */
function payment_ask( string $email, string $plan ): void {
	$key = strtolower( trim( $email ) );
	$now = time();

	subscriptions_change(
		static function ( array $list ) use ( $key, $plan, $now ): array {
			if ( isset( $list[ $key ] ) ) {
				return $list;
			}

			$list[ $key ] = array(
				'plan'  => $plan,
				'at'    => $now,
				'state' => SUB_ASKED,
				'since' => 0,
				'ended' => 0,
			);

			return $list;
		}
	);
}

/**
 * The money arrived: the plan runs from the day of the payment, and the next
 * charge is one period away. The same event twice, or a second event of the
 * same payment, changes nothing twice.
 *
 * @param array{email: string, plan: string, session: string, subscription: string, event: string, amount: int, currency: string, until?: int, start?: int, invoice?: string} $payment What the provider said.
 * @return string active when the plan turned on, unchanged when it was on already.
 */
function payment_activate( array $payment ): string {
	$key   = strtolower( trim( $payment['email'] ) );
	$now   = time();
	$start = payment_start_day( (int) ( $payment['start'] ?? 0 ), $now );
	$done  = 'unchanged';

	subscriptions_change(
		static function ( array $list ) use ( $payment, $key, $now, $start, &$done ): array {
			$old = $list[ $key ] ?? array();

			/* The same message twice, or a later message about the same session, changes nothing. */
			if ( '' !== $payment['event'] && payment_event_seen( $old, $payment['event'] ) ) {
				return $list;
			}

			if ( SUB_ACTIVE === ( $old['state'] ?? '' ) && '' !== $payment['subscription'] && ( $old['gateway_id'] ?? '' ) === $payment['subscription'] ) {
				/* The invoice may have opened the record first: fill the start day. */
				if ( (int) ( $old['since'] ?? 0 ) < 1 ) {
					$list[ $key ]['since'] = $start;
				}

				return $list;
			}

			$since = SUB_ACTIVE === ( $old['state'] ?? '' ) && (int) ( $old['since'] ?? 0 ) > 0
				? (int) $old['since']
				: $start;

			$price = plan_price( $payment['plan'] );
			$until = (int) ( $payment['until'] ?? 0 );
			$end   = max(
				(int) ( $old['paid_until'] ?? 0 ),
				$until > 0 ? $until : payment_until( $price['period'], $now )
			);

			$list[ $key ] = array(
				'plan'           => $payment['plan'],
				'at'             => max( 0, (int) ( $old['at'] ?? 0 ) ) > 0 ? (int) $old['at'] : $now,
				'state'          => SUB_ACTIVE,
				'since'          => $since,
				'ended'          => 0,
				'ended_why'     => '',
				'gateway'        => 'stripe',
				'gateway_id'     => '' !== $payment['subscription'] ? $payment['subscription'] : $payment['session'],
				'gateway_event'  => $payment['event'],
				'gateway_events' => payment_event_list( $old, $payment['event'] ),
				'paid_until'     => $end,
				'paid_at'        => $now,
				'last_renewal'   => (int) ( $old['last_renewal'] ?? 0 ),
				'last_invoice'   => '' !== (string) ( $payment['invoice'] ?? '' ) ? (string) $payment['invoice'] : (string) ( $old['last_invoice'] ?? '' ),
				'renewals'       => max( 0, (int) ( $old['renewals'] ?? 0 ) ),
				'amount'         => $payment['amount'],
				'currency'       => $payment['currency'],
			);

			$done = 'active';

			return $list;
		}
	);

	return $done;
}

/**
 * Did this record already answer this message of the provider?
 *
 * @param array<string, mixed> $one   The stored record.
 * @param string               $event The mark of the message.
 */
function payment_event_seen( array $one, string $event ): bool {
	if ( '' === $event ) {
		return false;
	}

	if ( (string) ( $one['gateway_event'] ?? '' ) === $event ) {
		return true;
	}

	return in_array( $event, (array) ( $one['gateway_events'] ?? array() ), true );
}

/**
 * The last ten message marks of one record, newest first. A record keeps them,
 * so a message that comes twice after another one still changes nothing.
 *
 * @param array<string, mixed> $one   The stored record.
 * @param string               $event The mark to put on top.
 * @return array<int, string>
 */
function payment_event_list( array $one, string $event ): array {
	$events = array_map( 'strval', (array) ( $one['gateway_events'] ?? array() ) );

	if ( '' !== $event && ! in_array( $event, $events, true ) ) {
		array_unshift( $events, $event );
	}

	return array_slice( array_values( array_unique( $events ) ), 0, 10 );
}

/**
 * The keys of the plans of the paper.
 *
 * @return array<int, string>
 */
function payment_plan_keys(): array {
	$keys = array();

	foreach ( plans( paper() ) as $one ) {
		$keys[] = (string) $one['key'];
	}

	return $keys;
}

/**
 * The subscription behind an invoice. The provider moved this field around in
 * its versions, so all three places are read.
 *
 * @param array<string, mixed> $invoice The object of the event.
 */
function payment_invoice_subscription( array $invoice ): string {
	$one = (string) ( $invoice['subscription'] ?? '' );

	if ( '' === $one ) {
		$one = (string) ( $invoice['subscription_details']['subscription'] ?? '' );
	}

	if ( '' === $one ) {
		$one = (string) ( $invoice['parent']['subscription_details']['subscription'] ?? '' );
	}

	return sanitize_text_field( $one );
}

/**
 * The day the paid period of an invoice ends: the end of its first line, or the
 * end of the invoice.
 *
 * @param array<string, mixed> $invoice The object of the event.
 */
function payment_invoice_end( array $invoice ): int {
	$line = (int) ( $invoice['lines']['data'][0]['period']['end'] ?? 0 );

	if ( $line > 0 ) {
		return $line;
	}

	return (int) ( $invoice['period_end'] ?? 0 );
}

/**
 * One cell of the metadata of the subscription behind an invoice.
 *
 * @param array<string, mixed> $invoice The object of the event.
 * @param string               $field   The cell.
 */
function payment_invoice_meta( array $invoice, string $field ): string {
	$meta = $invoice['subscription_details']['metadata']
		?? ( $invoice['parent']['subscription_details']['metadata'] ?? ( $invoice['metadata'] ?? array() ) );

	if ( ! is_array( $meta ) ) {
		return '';
	}

	return (string) ( $meta[ $field ] ?? '' );
}

/**
 * The provider charged the plan again: the paid day moves to the end of the
 * period the money covers.
 *
 * The record is found by the mark of the subscription, so an invoice without an
 * address still lands on the right row. The same invoice twice, or a message
 * this record answered already, changes nothing.
 *
 * @param array{subscription: string, invoice: string, event: string, email: string, amount: int, currency: string, until: int, start?: int} $payment What the provider said.
 * @return string renewed, unchanged, or unknown when no record holds this subscription.
 */
function payment_renew( array $payment ): string {
	$now   = time();
	$start = payment_start_day( (int) ( $payment['start'] ?? 0 ), $now );
	$done  = 'unknown';

	subscriptions_change(
		static function ( array $list ) use ( $payment, $now, $start, &$done ): array {
			$key = '';

			if ( '' !== $payment['subscription'] ) {
				foreach ( $list as $email => $one ) {
					if ( (string) $one['gateway_id'] === $payment['subscription'] ) {
						$key = (string) $email;

						break;
					}
				}
			}

			if ( '' === $key && '' !== $payment['email'] ) {
				$guess = strtolower( trim( $payment['email'] ) );

				if ( isset( $list[ $guess ] ) ) {
					$key = $guess;
				}
			}

			if ( '' === $key ) {
				return $list;
			}

			$old = $list[ $key ];

			if ( payment_event_seen( $old, $payment['event'] ) ) {
				$done = 'unchanged';

				return $list;
			}

			/* One charge reaches this door as two messages (invoice.paid and invoice.payment_succeeded). The invoice counts once. */
			if ( '' !== $payment['invoice'] && (string) ( $old['last_invoice'] ?? '' ) === $payment['invoice'] ) {
				$done = 'unchanged';

				return $list;
			}

			$until = (int) $payment['until'];

			if ( $until < 1 ) {
				$price = plan_price( (string) $old['plan'] );
				$until = payment_until( $price['period'], max( $now, (int) $old['paid_until'] ) );
			}

			$was = SUB_ACTIVE === (string) ( $old['state'] ?? '' );

			$list[ $key ] = array_merge(
				$old,
				array(
					'state'          => SUB_ACTIVE,
					'since'          => $was && (int) ( $old['since'] ?? 0 ) > 0 ? (int) $old['since'] : $start,
					'ended'          => 0,
					'ended_why'     => '',
					'gateway'        => '' !== $old['gateway'] ? $old['gateway'] : 'stripe',
					'gateway_id'     => '' !== $payment['subscription'] ? $payment['subscription'] : $old['gateway_id'],
					'gateway_event'  => $payment['event'],
					'gateway_events' => payment_event_list( $old, $payment['event'] ),
					'paid_until'     => max( (int) $old['paid_until'], $until ),
					'paid_at'        => $now,
					'last_renewal'   => $was ? $now : 0,
					'last_invoice'   => $payment['invoice'],
					'renewals'       => $was ? max( 0, (int) $old['renewals'] ) + 1 : 0,
					'amount'         => $payment['amount'] > 0 ? $payment['amount'] : (int) $old['amount'],
					'currency'       => '' !== $payment['currency'] ? $payment['currency'] : $old['currency'],
				)
			);

			$done = 'renewed';

			return $list;
		}
	);

	return $done;
}

/**
 * The plan stops: the reader cancelled it, the payment failed, or the money
 * went back.
 *
 * The record is found by the mark of the subscription, the invoice of the
 * payment, or the address. A cancel and a refund stop the plan at once, and the
 * wall closes with it. A failed payment keeps the days the money covered, and
 * the plan stops at the end of them. The same message twice changes nothing.
 *
 * @param array{subscription: string, invoice: string, email: string, event: string, why: string, when?: int, stop: bool} $payment What the provider said.
 * @return string ended, failed, unchanged, or unknown when no record holds this plan.
 */
function payment_stop( array $payment ): string {
	$now  = time();
	$when = (int) ( $payment['when'] ?? 0 );
	/* A day in the future would end the plan before it stops: keep the mark on today. */
	$when = $when > 0 && $when <= $now ? $when : $now;
	$done = 'unknown';

	subscriptions_change(
		static function ( array $list ) use ( $payment, $now, $when, &$done ): array {
			$key = '';

			foreach ( $list as $email => $one ) {
				if ( '' !== $payment['subscription'] && (string) ( $one['gateway_id'] ?? '' ) === $payment['subscription'] ) {
					$key = (string) $email;

					break;
				}

				if ( '' !== $payment['invoice'] && (string) ( $one['last_invoice'] ?? '' ) === $payment['invoice'] ) {
					$key = (string) $email;

					break;
				}
			}

			if ( '' === $key && '' !== $payment['email'] ) {
				$guess = strtolower( trim( $payment['email'] ) );

				if ( isset( $list[ $guess ] ) ) {
					$key = $guess;
				}
			}

			if ( '' === $key ) {
				return $list;
			}

			$old = $list[ $key ];

			if ( payment_event_seen( $old, $payment['event'] ) ) {
				$done = 'unchanged';

				return $list;
			}

			$list[ $key ] = array_merge(
				$old,
				array(
					'gateway_event'  => $payment['event'],
					'gateway_events' => payment_event_list( $old, $payment['event'] ),
				)
			);

			/* A plan that does not run has nothing to stop. */
			if ( SUB_ACTIVE !== (string) ( $old['state'] ?? '' ) ) {
				$done = 'unchanged';

				return $list;
			}

			$until = (int) ( $old['paid_until'] ?? 0 );

			if ( ! $payment['stop'] ) {
				$list[ $key ]['last_failed'] = $when;

				/* The days the money covered still run: the wall closes at their end. */
				if ( $until < 1 || $until > $now ) {
					$done = 'failed';

					return $list;
				}
			}

			$list[ $key ]['state']      = SUB_ENDED;
			$list[ $key ]['ended']      = $when;
			$list[ $key ]['ended_why'] = $payment['why'];
			$list[ $key ]['paid_until'] = $until > 0 ? min( $until, $when ) : 0;

			$done = 'ended';

			return $list;
		}
	);

	return $done;
}

/**
 * The word of the provider: check the mark, read the plan and the address, turn
 * the plan on. A message without a good mark is refused.
 */
function payment_webhook(): void {
	$raw   = (string) file_get_contents( 'php://input' );
	$mark  = isset( $_SERVER['HTTP_STRIPE_SIGNATURE'] ) ? (string) wp_unslash( $_SERVER['HTTP_STRIPE_SIGNATURE'] ) : '';
	$secret = payment_key( 'webhook' );

	if ( '' === $raw || ! payment_signature_ok( $raw, $mark, $secret ) ) {
		payment_answer(
			400,
			array(
				'ok'    => false,
				'error' => 'bad signature',
			)
		);
	}

	$event = json_decode( $raw, true );

	if ( ! is_array( $event ) ) {
		payment_answer(
			400,
			array(
				'ok'    => false,
				'error' => 'bad body',
			)
		);
	}

	$id     = sanitize_text_field( (string) ( $event['id'] ?? '' ) );
	$type   = sanitize_text_field( (string) ( $event['type'] ?? '' ) );
	$object = isset( $event['data']['object'] ) && is_array( $event['data']['object'] ) ? $event['data']['object'] : array();

	/* A renewal charge: the plan earns the days the money covers. */
	if ( in_array( $type, array( 'invoice.paid', 'invoice.payment_succeeded' ), true ) ) {
		$sub   = payment_invoice_subscription( $object );
		$until = payment_invoice_end( $object );
		$who   = sanitize_email( payment_invoice_meta( $object, 'email' ) );
		$which = sanitize_key( payment_invoice_meta( $object, 'plan' ) );
		$sum   = (int) ( $object['amount_paid'] ?? $object['total'] ?? 0 );
		$coin  = strtoupper( sanitize_text_field( (string) ( $object['currency'] ?? '' ) ) );
		/* The day the money arrived: the day the invoice marks as paid, else the day it was written. */
		$paid_at = (int) ( $object['status_transitions']['paid_at'] ?? 0 );
		$start   = $paid_at > 0 ? $paid_at : (int) ( $object['created'] ?? 0 );

		$state = '' !== $sub || '' !== $who
			? payment_renew(
				array(
					'subscription' => $sub,
					'invoice'      => sanitize_text_field( (string) ( $object['id'] ?? '' ) ),
					'event'        => $id,
					'email'        => $who,
					'amount'       => $sum,
					'currency'     => $coin,
					'until'        => $until,
					'start'        => $start,
				)
			)
			: 'unknown';

		/* The first word about a plan may never come: the invoice alone turns it on. */
		if ( 'unknown' === $state && in_array( $which, payment_plan_keys(), true ) && is_email( $who ) ) {
			$state = payment_activate(
				array(
					'email'        => $who,
					'plan'         => $which,
					'session'      => '',
					'subscription' => $sub,
					'event'        => $id,
					'amount'       => $sum,
					'currency'     => $coin,
					'until'        => $until,
					'start'        => $start,
					'invoice'      => sanitize_text_field( (string) ( $object['id'] ?? '' ) ),
				)
			);
		}

		if ( 'renewed' === $state ) {
			log_add(
				'payment',
				0,
				sprintf(
					/* translators: 1: the address or the subscription, 2: the plan. */
					desk_t( 'Megújítás érkezett: %1$s · %2$s', 'Renewal received: %1$s · %2$s' ),
					'' !== $who ? $who : $sub,
					'' !== $which ? subscription_plan_label( $which ) : desk_t( 'a csomag szerint', 'as the record says' )
				)
			);
		}

		payment_answer(
			200,
			array(
				'ok'       => true,
				'received' => true,
				'state'    => $state,
			)
		);
	}

	/*
	 * The plan stops. The reader cancelled it, the payment failed, or the money went
	 * back. The record closes, so the wall closes with it.
	 */
	if ( 'customer.subscription.deleted' === $type ) {
		$who  = sanitize_email( (string) ( $object['metadata']['email'] ?? '' ) );
		$when = (int) ( $object['canceled_at'] ?? 0 );
		$when = $when > 0 ? $when : (int) ( $object['ended_at'] ?? 0 );

		$state = payment_stop(
			array(
				'subscription' => sanitize_text_field( (string) ( $object['id'] ?? '' ) ),
				'invoice'      => '',
				'email'        => $who,
				'event'        => $id,
				'why'          => 'cancel',
				'when'         => $when,
				'stop'         => true,
			)
		);

		if ( 'ended' === $state ) {
			log_add(
				'payment',
				0,
				sprintf(
					/* translators: %s: the address of the reader. */
					desk_t( 'Előfizetés lemondva: %s', 'Subscription cancelled: %s' ),
					'' !== $who ? $who : sanitize_text_field( (string) ( $object['id'] ?? '' ) )
				)
			);
		}

		payment_answer(
			200,
			array(
				'ok'       => true,
				'received' => true,
				'state'    => $state,
				'why'      => 'cancel',
			)
		);
	}

	if ( 'invoice.payment_failed' === $type ) {
		$who   = sanitize_email( payment_invoice_meta( $object, 'email' ) );
		$sub   = payment_invoice_subscription( $object );
		$which = sanitize_key( payment_invoice_meta( $object, 'plan' ) );

		$state = payment_stop(
			array(
				'subscription' => $sub,
				'invoice'      => sanitize_text_field( (string) ( $object['id'] ?? '' ) ),
				'email'        => $who,
				'event'        => $id,
				'why'          => 'fail',
				'when'         => (int) ( $object['created'] ?? 0 ),
				'stop'         => false,
			)
		);

		if ( 'ended' === $state || 'failed' === $state ) {
			log_add(
				'payment',
				0,
				sprintf(
					/* translators: 1: the address or the subscription, 2: the plan. */
					desk_t( 'Sikertelen fizetés: %1$s · %2$s', 'Payment failed: %1$s · %2$s' ),
					'' !== $who ? $who : $sub,
					'' !== $which ? subscription_plan_label( $which ) : desk_t( 'a csomag szerint', 'as the record says' )
				)
			);
		}

		payment_answer(
			200,
			array(
				'ok'       => true,
				'received' => true,
				'state'    => $state,
				'why'      => 'fail',
			)
		);
	}

	if ( 'charge.refunded' === $type ) {
		$sum   = (int) ( $object['amount'] ?? 0 );
		$back  = (int) ( $object['amount_refunded'] ?? 0 );
		$whole = $sum > 0 && $back >= $sum;
		$coin  = strtoupper( sanitize_text_field( (string) ( $object['currency'] ?? '' ) ) );

		/* Money back on a part of the charge: the plan runs on, the desk sees the sum. */
		if ( ! $whole ) {
			log_add(
				'payment',
				0,
				sprintf(
					/* translators: %s: the sum that went back. */
					desk_t( 'Részleges visszatérítés: %s', 'Partial refund: %s' ),
					payment_money( $back, '' !== $coin ? $coin : 'EUR' )
				)
			);

			payment_answer(
				200,
				array(
					'ok'       => true,
					'received' => true,
					'state'    => 'partial',
					'why'      => 'refund',
				)
			);
		}

		$who = sanitize_email( (string) ( $object['billing_details']['email'] ?? ( $object['metadata']['email'] ?? '' ) ) );

		$state = payment_stop(
			array(
				'subscription' => '',
				'invoice'      => sanitize_text_field( (string) ( $object['invoice'] ?? '' ) ),
				'email'        => $who,
				'event'        => $id,
				'why'          => 'refund',
				'when'         => (int) ( $object['created'] ?? 0 ),
				'stop'         => true,
			)
		);

		if ( 'ended' === $state ) {
			log_add(
				'payment',
				0,
				sprintf(
					/* translators: 1: the address of the reader, 2: the sum that went back. */
					desk_t( 'Visszatérítés, az előfizetés lezárva: %1$s · %2$s', 'Refund, the subscription closed: %1$s · %2$s' ),
					'' !== $who ? $who : desk_t( 'a fizetés szerint', 'as the payment says' ),
					payment_money( $back, '' !== $coin ? $coin : 'EUR' )
				)
			);
		}

		payment_answer(
			200,
			array(
				'ok'       => true,
				'received' => true,
				'state'    => $state,
				'why'      => 'refund',
			)
		);
	}

	if ( ! in_array( $type, array( 'checkout.session.completed', 'checkout.session.async_payment_succeeded' ), true ) ) {
		payment_answer(
			200,
			array(
				'ok'      => true,
				'received' => true,
				'ignored' => $type,
			)
		);
	}

	$paid = in_array( (string) ( $object['payment_status'] ?? '' ), array( 'paid', 'no_payment_required' ), true );

	if ( ! $paid ) {
		payment_answer(
			200,
			array(
				'ok'       => true,
				'received' => true,
				'unpaid'   => true,
			)
		);
	}

	$email = sanitize_email(
		(string) (
			$object['customer_details']['email']
			?? $object['customer_email']
			?? ( $object['metadata']['email'] ?? '' )
		)
	);

	$plan = sanitize_key( (string) ( $object['metadata']['plan'] ?? '' ) );

	/* The signed reference carries the address and the plan too, when the metadata is missing. */
	if ( ( '' === $email || '' === $plan ) && isset( $object['client_reference_id'] ) ) {
		$ref = payment_reference_read( (string) $object['client_reference_id'] );

		if ( array() !== $ref ) {
			$email = '' !== $email ? $email : $ref['email'];
			$plan  = '' !== $plan ? $plan : $ref['plan'];
		}
	}

	if ( '' === $email || ! is_email( $email ) || ! in_array( $plan, payment_plan_keys(), true ) ) {
		payment_answer(
			200,
			array(
				'ok'       => true,
				'received' => true,
				'ignored'  => 'no address or plan',
			)
		);
	}

	$state = payment_activate(
		array(
			'email'        => $email,
			'plan'         => $plan,
			'session'      => sanitize_text_field( (string) ( $object['id'] ?? '' ) ),
			'subscription' => sanitize_text_field( (string) ( $object['subscription'] ?? '' ) ),
			'event'        => $id,
			'amount'       => (int) ( $object['amount_total'] ?? 0 ),
			'currency'     => strtoupper( sanitize_text_field( (string) ( $object['currency'] ?? '' ) ) ),
			'invoice'      => sanitize_text_field( (string) ( $object['invoice'] ?? '' ) ),
		)
	);

	if ( 'active' === $state ) {
		log_add( 'payment', 0, sprintf( desk_t( 'Fizetés érkezett: %1$s · %2$s', 'Payment received: %1$s · %2$s' ), $email, subscription_plan_label( $plan ) ) );
	}

	payment_answer(
		200,
		array(
			'ok'       => true,
			'received' => true,
			'state'    => $state,
		)
	);
}
add_action( 'admin_post_nopriv_change_payment_webhook', __NAMESPACE__ . '\payment_webhook' );
add_action( 'admin_post_change_payment_webhook', __NAMESPACE__ . '\payment_webhook' );

/**
 * The reader pressed the subscribe button with a plan.
 *
 * The address waits in the list, and the browser goes to the payment page of
 * the provider. A site without a key keeps the old way: the address waits for
 * the desk, and no money moves.
 */
function payment_start(): void {
	$email = sanitize_email( (string) wp_unslash( $_POST['email'] ?? '' ) );
	$plan  = sanitize_key( (string) wp_unslash( $_POST['plan'] ?? '' ) );
	$keys  = payment_plan_keys();

	/* The catalogue is the only list of plans. A key that is not in it has no
	 * price, no record and no payment page: the desk decides what is for sale. */
	if ( ! in_array( $plan, $keys, true ) ) {
		wp_safe_redirect( add_query_arg( 'change_sub', 'badplan', subscribe_url() ) );
		exit;
	}

	/* A plan without a price is not for sale: no record and no payment page. */
	if ( ! plan_sells( $plan ) ) {
		wp_safe_redirect( add_query_arg( 'change_sub', 'noprice', subscribe_url() ) );
		exit;
	}

	if ( '' === $email || ! is_email( $email ) ) {
		wp_safe_redirect( add_query_arg( 'change_sub', 'bad', subscribe_url() ) );
		exit;
	}

	payment_ask( $email, $plan );

	if ( ! payment_ready() ) {
		wp_safe_redirect( add_query_arg( 'change_sub', 'off', subscribe_url() ) );
		exit;
	}

	$open = payment_checkout_open( $email, $plan );

	if ( ! $open['ok'] || '' === $open['url'] ) {
		wp_safe_redirect( add_query_arg( 'change_sub', 'fail', subscribe_url() ) );
		exit;
	}

	wp_redirect( $open['url'], 303 ); // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- the payment page of the provider.
	exit;
}
add_action( 'admin_post_nopriv_change_checkout', __NAMESPACE__ . '\payment_start' );
add_action( 'admin_post_change_checkout', __NAMESPACE__ . '\payment_start' );

/**
 * The fields of a tip.
 *
 * @return array<string, string>
 */
function tip_defaults(): array {
	return array(
		'name'  => '',
		'bank'  => '',
		'iban'  => '',
		'note'  => '',
		'link'  => '',
		'label' => '',
	);
}

/**
 * The tip of a paper: an account number, a tip page, or both.
 *
 * @param string $paper The paper. Empty reads this paper.
 * @return array<string, string>
 */
function tip_settings( string $paper = '' ): array {
	$paper = '' !== $paper ? $paper : paper();
	$all   = get_option( TIP_OPTION, array() );
	$all   = is_array( $all ) ? $all : array();
	$one   = isset( $all[ $paper ] ) && is_array( $all[ $paper ] ) ? (array) $all[ $paper ] : array();
	$out   = array();

	foreach ( tip_defaults() as $key => $empty ) {
		$value = (string) ( $one[ $key ] ?? '' );
		$out[ $key ] = 'link' === $key ? esc_url_raw( $value ) : sanitize_text_field( $value );
	}

	return $out;
}

/**
 * Is there a way for the reader to give a tip?
 */
function tip_ready(): bool {
	$tip = tip_settings();

	return '' !== $tip['iban'] || '' !== $tip['link'];
}

/**
 * The menu line of the prices, under Articles.
 */
function payment_menu(): void {
	add_submenu_page(
		'edit.php',
		desk_t( 'Árak és fizetés', 'Prices and payment' ),
		desk_t( 'Árak és fizetés', 'Prices and payment' ),
		'manage_options',
		'paper-payment',
		__NAMESPACE__ . '\screen_payment'
	);
}
add_action( 'admin_menu', __NAMESPACE__ . '\payment_menu', 14 );

/**
 * The sheet of the desk on the prices screen, the same as on the other screens.
 *
 * @param string $hook The screen.
 */
function payment_assets( string $hook ): void {
	$page = isset( $_GET['page'] ) ? sanitize_key( (string) wp_unslash( $_GET['page'] ) ) : '';

	if ( 'paper-payment' !== $page ) {
		return;
	}

	wp_enqueue_style(
		'change-desk',
		asset( 'css/backoffice.css' ),
		array(),
		(string) wp_get_theme()->get( 'Version' )
	);
}
add_action( 'admin_enqueue_scripts', __NAMESPACE__ . '\payment_assets' );

/**
 * The prices and payment screen of the desk.
 */
function screen_payment(): void {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html( desk_t( 'Nincs jogod ehhez az oldalhoz.', 'You are not allowed to see this page.' ) ) );
	}

	$settings = payment_settings();
	$tip      = tip_settings();
	$notice   = isset( $_GET['change_notice_saved'] ) ? sanitize_text_field( (string) wp_unslash( $_GET['change_notice_saved'] ) ) : '';
	$no_price = array();

	foreach ( plans( paper() ) as $one ) {
		if ( ! plan_sells( (string) $one['key'] ) ) {
			$no_price[] = (string) $one['name'];
		}
	}
	?>
	<div class="wrap change-desk">
		<h1><?php echo esc_html( desk_t( 'Árak és fizetés', 'Prices and payment' ) ); ?></h1>

		<?php if ( '' !== $notice ) : ?>
			<div class="notice notice-success is-dismissible"><p><?php echo esc_html( $notice ); ?></p></div>
		<?php endif; ?>

		<?php if ( array() !== $no_price ) : ?>
			<div class="notice notice-warning">
				<p>
					<?php
					echo esc_html(
						sprintf(
							/* translators: %s: the plans without a price. */
							desk_t( 'Ezeknek a csomagoknak nincs ára: %s. A lap rájuk nem nyit fizetési oldalt, így senki nem kapja ingyen. Tegyél be árat, ha újra el akarod adni.', 'These plans have no price: %s. The paper opens no payment page for them, so no one gets them free. Set a price to sell them again.' ),
							implode( ', ', $no_price )
						)
					);
					?>
				</p>
			</div>
		<?php endif; ?>

		<p class="description">
			<?php
			echo esc_html(
				desk_t(
					'A csomagok árát itt állítod. Az olvasó a fizetés oldalán fizet, a lap soha nem lát kártyaszámot. A bank üzenete nyitja ki a csomagot, nem a böngésző.',
					'Set the price of the plans here. The reader pays on the page of the provider, and the paper never sees a card number. The word of the provider opens the plan, not the browser.'
				)
			);
			?>
		</p>

		<p>
			<b>
				<?php
				echo esc_html(
					payment_ready()
						? ( payment_is_live()
							? desk_t( 'Éles mód: valódi pénz.', 'Live mode: real money.' )
							: desk_t( 'Teszt mód: a bank kártyája nem terhelődik.', 'Test mode: no card is charged.' ) )
						: desk_t( 'Nincs kulcs: az olvasó csak jelentkezni tud, fizetni nem.', 'No key: the reader can only ask, not pay.' )
				);
				?>
			</b>
			<span class="change-muted">
				·
				<a href="<?php echo esc_url( admin_url( 'edit.php?page=paper-subs' ) ); ?>"><?php echo esc_html( desk_t( 'Az előfizetők', 'The subscribers' ) ); ?></a>
				·
				<a href="<?php echo esc_url( subscribe_url() ); ?>" target="_blank" rel="noopener"><?php echo esc_html( desk_t( 'Az előfizetés oldala', 'The subscription page' ) ); ?></a>
			</span>
		</p>

		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="change_payment">
			<?php wp_nonce_field( 'change_payment' ); ?>

			<h2><?php echo esc_html( desk_t( 'A csomagok ára', 'The price of the plans' ) ); ?></h2>
			<table class="widefat striped change-table" id="change-price-table">
				<thead>
					<tr>
						<th><?php echo esc_html( desk_t( 'Csomag', 'Plan' ) ); ?></th>
						<th><?php echo esc_html( desk_t( 'Ár', 'Price' ) ); ?></th>
						<th><?php echo esc_html( desk_t( 'Pénznem', 'Currency' ) ); ?></th>
						<th><?php echo esc_html( desk_t( 'Időszak', 'Period' ) ); ?></th>
						<th><?php echo esc_html( desk_t( 'Így látja az olvasó', 'The reader sees' ) ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( plans( paper() ) as $plan ) : ?>
						<?php $price = plan_price( (string) $plan['key'] ); ?>
						<tr>
							<td data-label="<?php echo esc_attr( desk_t( 'Csomag', 'Plan' ) ); ?>">
								<b><?php echo esc_html( (string) $plan['name'] ); ?></b>
								<span class="change-muted">· <?php echo esc_html( (string) $plan['key'] ); ?></span>
							</td>
							<td data-label="<?php echo esc_attr( desk_t( 'Ár', 'Price' ) ); ?>">
								<input type="number" min="0" step="1" class="small-text" name="price[<?php echo esc_attr( (string) $plan['key'] ); ?>][amount]" value="<?php echo esc_attr( (string) $price['amount'] ); ?>">
								<p class="description">
									<?php
									echo esc_html(
										sprintf(
											/* translators: 1: the currency, 2: how many decimals it counts. */
											desk_t( '%1$s, legkisebb egységben. Ez a pénznem %2$d tizedesjegyet számol.', '%1$s in the smallest unit. This currency counts %2$d decimals.' ),
											$price['currency'],
											payment_minor( $price['currency'] )
										)
									);
									?>
								</p>
							</td>
							<td data-label="<?php echo esc_attr( desk_t( 'Pénznem', 'Currency' ) ); ?>">
								<select name="price[<?php echo esc_attr( (string) $plan['key'] ); ?>][currency]">
									<?php foreach ( payment_currencies() as $code => $label ) : ?>
										<option value="<?php echo esc_attr( $code ); ?>" <?php selected( $code, $price['currency'] ); ?>><?php echo esc_html( $label ); ?></option>
									<?php endforeach; ?>
								</select>
							</td>
							<td data-label="<?php echo esc_attr( desk_t( 'Időszak', 'Period' ) ); ?>">
								<select name="price[<?php echo esc_attr( (string) $plan['key'] ); ?>][period]">
									<option value="month" <?php selected( 'month', $price['period'] ); ?>><?php echo esc_html( desk_t( 'havonta', 'per month' ) ); ?></option>
									<option value="year" <?php selected( 'year', $price['period'] ); ?>><?php echo esc_html( desk_t( 'évente', 'per year' ) ); ?></option>
								</select>
							</td>
							<td data-label="<?php echo esc_attr( desk_t( 'Így látja az olvasó', 'The reader sees' ) ); ?>">
								<input type="text" class="regular-text" name="price[<?php echo esc_attr( (string) $plan['key'] ); ?>][shown]" value="<?php echo esc_attr( $price['shown'] ); ?>">
								<p class="description"><?php echo esc_html( desk_t( 'Ez a felirat áll a kártyán. Üresen a lap maga írja ki az árat.', 'This is the line on the card. Empty, the paper prints the price itself.' ) ); ?></p>
							</td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>

			<h2><?php echo esc_html( desk_t( 'A nyitott ablak', 'The open window' ) ); ?></h2>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><label for="payment-days"><?php echo esc_html( desk_t( 'Napok', 'Days' ) ); ?></label></th>
					<td>
						<input type="number" id="payment-days" name="days" min="0" max="3650" step="1" class="small-text" value="<?php echo esc_attr( (string) $settings['days'] ); ?>">
						<p class="description"><?php echo esc_html( desk_t( 'Az archívum nélküli csomag ennyi nap cikkét olvassa. Nulla a lap saját harminc napját hagyja.', 'A plan without the archive reads this many days of stories. Zero keeps the thirty days of the paper.' ) ); ?></p>
					</td>
				</tr>
			</table>

			<h2><?php echo esc_html( desk_t( 'A borravaló', 'The tip' ) ); ?></h2>
			<p class="description">
				<?php
				echo esc_html(
					desk_t(
						'Az olvasó itt tud borravalót adni a lapnak: a bankszámlára vagy egy külső fizetési oldalra. A borravaló nem előfizetés, a falat nem nyitja ki. Ha a számlaszám és a hivatkozás is üres, az oldal semmit nem mutat.',
						'Here the reader can tip the paper: to the bank account or to an outside payment page. A tip is not a subscription and does not open the wall. If both the account number and the link are empty, the page shows nothing.'
					)
				);
				?>
			</p>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><label for="tip-name"><?php echo esc_html( desk_t( 'A számla neve', 'Account name' ) ); ?></label></th>
					<td><input type="text" id="tip-name" name="tip[name]" class="regular-text" value="<?php echo esc_attr( $tip['name'] ); ?>"></td>
				</tr>
				<tr>
					<th scope="row"><label for="tip-bank"><?php echo esc_html( desk_t( 'A bank', 'The bank' ) ); ?></label></th>
					<td><input type="text" id="tip-bank" name="tip[bank]" class="regular-text" value="<?php echo esc_attr( $tip['bank'] ); ?>"></td>
				</tr>
				<tr>
					<th scope="row"><label for="tip-iban"><?php echo esc_html( desk_t( 'Számlaszám', 'Account number' ) ); ?></label></th>
					<td>
						<input type="text" id="tip-iban" name="tip[iban]" class="regular-text" value="<?php echo esc_attr( $tip['iban'] ); ?>" autocomplete="off">
						<p class="description"><?php echo esc_html( desk_t( 'Nemzetközi számlaszám (IBAN) vagy a hazai formája. A lap nagybetűvel írja ki.', 'An international account number (IBAN) or the local form. The paper prints it in capitals.' ) ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="tip-note"><?php echo esc_html( desk_t( 'Egy sor az olvasónak', 'A line for the reader' ) ); ?></label></th>
					<td><input type="text" id="tip-note" name="tip[note]" class="large-text" value="<?php echo esc_attr( $tip['note'] ); ?>"></td>
				</tr>
				<tr>
					<th scope="row"><label for="tip-link"><?php echo esc_html( desk_t( 'Fizetési oldal hivatkozása', 'The link of a tip page' ) ); ?></label></th>
					<td>
						<input type="url" id="tip-link" name="tip[link]" class="large-text" value="<?php echo esc_attr( $tip['link'] ); ?>" placeholder="https://">
						<p class="description"><?php echo esc_html( desk_t( 'Például egy Patreon vagy Ko-fi oldal. Az olvasó új lapon nyitja meg.', 'For example a Patreon or a Ko-fi page. The reader opens it in a new tab.' ) ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="tip-label"><?php echo esc_html( desk_t( 'A gomb felirata', 'The word on the button' ) ); ?></label></th>
					<td><input type="text" id="tip-label" name="tip[label]" class="regular-text" value="<?php echo esc_attr( $tip['label'] ); ?>"><p class="description"><?php echo esc_html( desk_t( 'Üresen a lap saját szava áll a gombon.', 'Empty, the paper puts its own word on the button.' ) ); ?></p></td>
				</tr>
			</table>

			<h2><?php echo esc_html( desk_t( 'A fizetés szolgáltatója', 'The payment provider' ) ); ?></h2>
			<p class="description">
				<?php
				echo esc_html(
					desk_t(
						'Stripe. A kulcsok a Stripe irányítópultjából jönnek: a titkos kulcs és a webhook titka. A teszt mód kulcsa teszt módban is működik, éles pénzt nem mozgat. Az üres mező a mentett kulcsot hagyja.',
						'Stripe. The keys come from the Stripe dashboard: the secret key and the webhook secret. A test mode key works in test mode and moves no real money. An empty field keeps the stored key.'
					)
				);
				?>
			</p>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><label for="payment-mode"><?php echo esc_html( desk_t( 'Mód', 'Mode' ) ); ?></label></th>
					<td>
						<select id="payment-mode" name="mode">
							<option value="test" <?php selected( 'test', $settings['mode'] ); ?>><?php echo esc_html( desk_t( 'Teszt', 'Test' ) ); ?></option>
							<option value="live" <?php selected( 'live', $settings['mode'] ); ?>><?php echo esc_html( desk_t( 'Éles', 'Live' ) ); ?></option>
						</select>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="payment-sk-test"><?php echo esc_html( desk_t( 'Titkos kulcs, teszt', 'Secret key, test' ) ); ?></label></th>
					<td>
						<input type="password" id="payment-sk-test" name="sk_test" class="regular-text" autocomplete="off" placeholder="<?php echo esc_attr( '' !== $settings['sk_test'] ? desk_t( 'Mentve', 'Stored' ) : 'sk_test_…' ); ?>">
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="payment-wh-test"><?php echo esc_html( desk_t( 'Webhook titka, teszt', 'Webhook secret, test' ) ); ?></label></th>
					<td>
						<input type="password" id="payment-wh-test" name="whsec_test" class="regular-text" autocomplete="off" placeholder="<?php echo esc_attr( '' !== $settings['whsec_test'] ? desk_t( 'Mentve', 'Stored' ) : 'whsec_…' ); ?>">
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="payment-sk-live"><?php echo esc_html( desk_t( 'Titkos kulcs, éles', 'Secret key, live' ) ); ?></label></th>
					<td>
						<input type="password" id="payment-sk-live" name="sk_live" class="regular-text" autocomplete="off" placeholder="<?php echo esc_attr( '' !== $settings['sk_live'] ? desk_t( 'Mentve', 'Stored' ) : 'sk_live_…' ); ?>">
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="payment-wh-live"><?php echo esc_html( desk_t( 'Webhook titka, éles', 'Webhook secret, live' ) ); ?></label></th>
					<td>
						<input type="password" id="payment-wh-live" name="whsec_live" class="regular-text" autocomplete="off" placeholder="<?php echo esc_attr( '' !== $settings['whsec_live'] ? desk_t( 'Mentve', 'Stored' ) : 'whsec_…' ); ?>">
					</td>
				</tr>
				<tr>
					<th scope="row"><?php echo esc_html( desk_t( 'A webhook címe', 'The webhook address' ) ); ?></th>
					<td>
						<input type="text" readonly class="large-text" value="<?php echo esc_attr( payment_webhook_url() ); ?>" onclick="this.select()">
						<p class="description">
							<?php
							echo esc_html(
								desk_t(
									'Ezt a címet írd be a Stripe irányítópultján a fejlesztők menü webhook sorába, és válaszd ezeket az eseményeket: checkout.session.completed, invoice.paid, invoice.payment_failed, customer.subscription.deleted, charge.refunded. A cím mindkét módban ugyanaz.',
									'Put this address in the webhook line of the developer menu of Stripe, and pick these events: checkout.session.completed, invoice.paid, invoice.payment_failed, customer.subscription.deleted, charge.refunded. The address is the same in both modes.'
								)
							);
							?>
						</p>
						<p class="description">
							<?php
							echo esc_html(
								payment_webhook_ready()
									? desk_t( 'A webhook titka megvan, a lap ellenőrizni tudja a bank üzenetét.', 'The webhook secret is here, so the paper can check the word of the provider.' )
									: desk_t( 'Webhook titok nélkül a lap minden üzenetet visszautasít.', 'Without the webhook secret the paper refuses every message.' )
							);
							?>
						</p>
					</td>
				</tr>
			</table>

			<p>
				<button class="button button-primary" type="submit"><?php echo esc_html( desk_t( 'Mentés', 'Save' ) ); ?></button>
			</p>
		</form>
	</div>
	<?php
}

/**
 * Keep the prices, the open window and the keys.
 */
function payment_save(): void {
	check_admin_referer( 'change_payment' );

	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html( desk_t( 'Nincs jogod ehhez.', 'You are not allowed to do this.' ) ) );
	}

	$paper  = paper();
	$known  = array();

	foreach ( plans( $paper ) as $one ) {
		$known[ (string) $one['key'] ] = true;
	}

	$in     = isset( $_POST['price'] ) && is_array( $_POST['price'] ) ? (array) wp_unslash( $_POST['price'] ) : array();
	$rows   = array();

	foreach ( $in as $key => $row ) {
		$key = sanitize_key( (string) $key );

		if ( ! isset( $known[ $key ] ) || ! is_array( $row ) ) {
			continue;
		}

		$currency = strtoupper( sanitize_text_field( (string) ( $row['currency'] ?? '' ) ) );

		if ( ! isset( payment_currencies()[ $currency ] ) ) {
			$currency = 'EUR';
		}

		$rows[ $key ] = array(
			'amount'   => max( 0, (int) ( $row['amount'] ?? 0 ) ),
			'currency' => $currency,
			'period'   => 'year' === ( $row['period'] ?? '' ) ? 'year' : 'month',
			'shown'    => sanitize_text_field( (string) ( $row['shown'] ?? '' ) ),
		);
	}

	$stored = get_option( PRICES_OPTION, array() );
	$stored = is_array( $stored ) ? $stored : array();
	$stored[ $paper ] = $rows;

	update_option( PRICES_OPTION, $stored, false );

	$old = payment_settings();
	$new = array(
		'mode'       => 'live' === sanitize_key( (string) ( $_POST['mode'] ?? '' ) ) ? 'live' : 'test',
		'days'       => min( 3650, max( 0, (int) ( $_POST['days'] ?? 0 ) ) ),
		'sk_test'    => $old['sk_test'],
		'whsec_test' => $old['whsec_test'],
		'sk_live'    => $old['sk_live'],
		'whsec_live' => $old['whsec_live'],
	);

	foreach ( array( 'sk_test', 'whsec_test', 'sk_live', 'whsec_live' ) as $field ) {
		$value = trim( sanitize_text_field( (string) ( $_POST[ $field ] ?? '' ) ) );

		if ( '' !== $value ) {
			$new[ $field ] = $value;
		}
	}

	update_option( PAYMENT_OPTION, $new, false );

	/* The tip: an account number, a tip page, or both. */
	$tip_in = isset( $_POST['tip'] ) && is_array( $_POST['tip'] ) ? (array) wp_unslash( $_POST['tip'] ) : array();
	$tip    = array();

	foreach ( tip_defaults() as $key => $empty ) {
		$value = sanitize_text_field( (string) ( $tip_in[ $key ] ?? '' ) );

		if ( 'link' === $key ) {
			$value = esc_url_raw( $value );
		} elseif ( 'iban' === $key ) {
			$value = strtoupper( $value );
		}

		$tip[ $key ] = $value;
	}

	$tips           = get_option( TIP_OPTION, array() );
	$tips           = is_array( $tips ) ? $tips : array();
	$tips[ $paper ] = $tip;

	update_option( TIP_OPTION, $tips, false );

	log_add( 'payment', 0, desk_t( 'Árak és fizetés beállítás', 'Prices and payment set' ) );

	wp_safe_redirect(
		add_query_arg(
			'change_notice_saved',
			rawurlencode( desk_t( 'Mentve.', 'Saved.' ) ),
			admin_url( 'edit.php?page=paper-payment' )
		)
	);
	exit;
}
add_action( 'admin_post_change_payment', __NAMESPACE__ . '\payment_save' );
