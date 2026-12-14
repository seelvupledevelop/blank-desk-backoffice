<?php
/**
 * The subscription page: the plans of the paper and the form that takes an
 * address.
 *
 * The form sends the reader to the payment page of the provider with the plan
 * and a signed reference. On the way back the page looks for the record of the
 * address: a record that the webhook of the provider has opened gives the pass
 * at once, one that waits shows the waiting words.
 *
 * A site without a key of the provider keeps the old way: the address waits for
 * the desk.
 *
 * @package ChangePaper
 */

declare( strict_types = 1 );

namespace ChangePaper;

defined( 'ABSPATH' ) || exit;

/** Where the subscription page lives. */
const SUBSCRIBE_SLUG = 'elofizetes';

/**
 * The address of the subscription page. The English paper keeps it in English.
 */
function subscribe_url(): string {
	return home_url( '/' . ( 'eclectic' === paper() ? 'subscribe' : SUBSCRIBE_SLUG ) . '/' );
}

/**
 * The words of the subscription page.
 *
 * @param string $paper Paper slug.
 * @return array<string, string>
 */
function subscribe_words( string $paper ): array {
	if ( 'eclectic' === $paper ) {
		return array(
			'crumb'     => 'Breadcrumb',
			'here'      => 'Subscribe',
			'title'     => 'Subscribe',
			'stand'     => 'The digital edition of Eclectic: every story, without advertising, in your mailbox at seven in the morning. Cancel at any time.',
			'plan'      => 'Plan',
			'email'     => 'E-mail address',
			'submit'    => 'Subscribe',
			'ok'        => 'Thank you. We wrote down your address. This browser reads every story as soon as the desk opens the subscription.',
			'bad'       => 'That address does not look right.',
			'already'   => 'We already have this address. We will write when it opens.',
			'fail'      => 'The address did not go through. Please try again.',
			'cancel'    => 'The payment was not completed. Nothing was charged, and the paper stays as it was.',
			'note'      => 'No payment is taken here yet. We keep the address until the subscription opens, and we write once.',
			'paynote'   => 'You pay on the secure page of Stripe. The paper never sees your card. This browser opens the paper as soon as the payment arrives.',
			'testnote'  => 'Test mode. This shop is a test: no real money moves and no card is charged. Use the card 4242 4242 4242 4242 with a later date, for example 12/34, and any three digits.',
			'otag'      => 'Your subscription',
			'otitle'    => 'Your subscription is open',
			'olead'     => 'This browser reads every story in full, without the wall. Nothing more is needed on this page.',
			'ogo'       => 'Read the paper',
			'waittag'   => 'Payment',
			'waittitle' => 'We are waiting for the word of the bank',
			'waitlead'  => 'Nothing more is needed on this page. When the payment arrives, this browser opens the paper. The desk holds the address too.',
			'waitgo'    => 'Check again',
			'notsale'   => 'Not on sale now',
			'nosale'    => 'Subscriptions are not on sale now. No payment page opens from this page. Please come back later.',
			'noprice'   => 'This plan is not on sale now. Nothing was charged. Pick another plan.',
			'badplan'   => 'That plan is no longer for sale. Pick another plan.',
			'plans'     => array(),
		);
	}

	if ( 'letterofpalms' === $paper ) {
		return array(
			'crumb'     => 'Breadcrumb',
			'here'      => 'Subscribe',
			'title'     => 'Subscribe',
			'stand'     => 'The nurseries, the prices and the water numbers, without advertising. One plan, cancel when you like.',
			'plan'      => 'Plan',
			'email'     => 'E-mail address',
			'submit'    => 'Subscribe',
			'ok'        => 'Thank you. We wrote down your address. This browser reads every story as soon as the desk opens the subscription.',
			'bad'       => 'That address does not look right.',
			'already'   => 'We already have this address. We will write when it opens.',
			'fail'      => 'The address did not go through. Please try again.',
			'cancel'    => 'The payment was not completed. Nothing was charged, and the paper stays as it was.',
			'note'      => 'No payment is taken here yet. We keep the address until the subscription opens, and we write once.',
			'paynote'   => 'You pay on the secure page of Stripe. The paper never sees your card. This browser opens the paper as soon as the payment arrives.',
			'testnote'  => 'Test mode. This shop is a test: no real money moves and no card is charged. Use the card 4242 4242 4242 4242 with a later date, for example 12/34, and any three digits.',
			'otag'      => 'Your subscription',
			'otitle'    => 'Your subscription is open',
			'olead'     => 'This browser reads every story in full, without the wall. Nothing more is needed on this page.',
			'ogo'       => 'Read the paper',
			'waittag'   => 'Payment',
			'waittitle' => 'We are waiting for the word of the bank',
			'waitlead'  => 'Nothing more is needed on this page. When the payment arrives, this browser opens the paper. The desk holds the address too.',
			'waitgo'    => 'Check again',
			'notsale'   => 'Not on sale now',
			'nosale'    => 'Subscriptions are not on sale now. No payment page opens from this page. Please come back later.',
			'noprice'   => 'This plan is not on sale now. Nothing was charged. Pick another plan.',
			'badplan'   => 'That plan is no longer for sale. Pick another plan.',
			'plans'     => array(),
		);
	}

	return array(
		'crumb'     => 'Útvonal',
		'here'      => 'Előfizetés',
		'title'     => 'Előfizetés',
		'stand'     => 'A Magyar Eklektika digitális kiadása: minden cikk, hirdetés nélkül, reggel hétkor a postaládában. Bármikor lemondható.',
		'plan'      => 'Csomag',
		'email'     => 'E-mail cím',
		'submit'    => 'Előfizetek',
		'ok'        => 'Köszönjük! Felírtuk az e-mail címed. Amint a szerkesztőség megnyitja az előfizetést, ebben a böngészőben minden cikket olvashatsz.',
		'bad'       => 'Ez az e-mail cím nem tűnik valódinak.',
		'already'   => 'Ezzel a címmel már felírtunk. Szólunk, amikor indul.',
		'fail'      => 'Nem sikerült elküldeni. Próbáld újra.',
		'cancel'    => 'A fizetés nem fejeződött be. Semmit nem vontunk le, a lap úgy maradt, ahogy volt.',
		'note'      => 'Itt még nem történik fizetés. A címet az indulásig őrizzük, és egyszer írunk.',
		'paynote'   => 'A fizetés a Stripe biztonságos oldalán történik. A lap soha nem látja a kártyádat. Amint a pénz megérkezik, ebben a böngészőben megnyílik a lap.',
		'otag'      => 'Az előfizetésed',
		'otitle'    => 'Az előfizetésed nyitva van',
		'olead'     => 'Ebben a böngészőben minden cikk végig olvasható, fal nélkül. Ezen az oldalon nincs több tennivaló.',
		'ogo'       => 'Olvasd a lapot',
		'waittag'   => 'Fizetés',
		'waittitle' => 'A bank szavára várunk',
		'waitlead'  => 'Ezen az oldalon nincs több tennivaló. Amint a fizetés megérkezik, ez a böngésző megnyitja a lapot. A címet a szerkesztőség is látja.',
		'waitgo'    => 'Újra megnézem',
		'notsale'   => 'Most nem kapható',
		'nosale'    => 'Az előfizetés most nem kapható. Erről az oldalról nem nyílik fizetés. Nézz vissza később.',
		'noprice'   => 'Ez a csomag most nem kapható. Semmit nem vontunk le. Válassz másik csomagot.',
		'badplan'   => 'Ez a csomag már nem kapható. Válassz másik csomagot.',
		'plans'     => array(),
	);
}









/**
 * The subscription page, in the paper's own design.
 */
function render_subscribe(): void {
	$paper = paper();
	$words = subscribe_words( $paper );
	$parts = chrome( shell( $paper, 'index.html' ), $paper );
	$home  = home_url( '/' );
	$name  = paper_name( $paper );

	if ( '' === $parts[0] ) {
		wp_die( esc_html__( 'The theme has no design for this paper.', 'change-paper' ), '', array( 'response' => 500 ) );
	}

	/* A plan without a price is not for sale: no card and no form for it. */
	$sellable = array();

	foreach ( \ChangeReaders\plans( $paper ) as $one ) {
		if ( \ChangeReaders\plan_sells( (string) $one['key'] ) ) {
			$sellable[] = (string) $one['key'];
		}
	}

	$first = (string) ( $sellable[0] ?? '' );
	$cards = array();

	foreach ( \ChangeReaders\plans( $paper ) as $plan ) {
		$on    = \ChangeReaders\plan_sells( (string) $plan['key'] );
		$lines = array();

		foreach ( $plan['lines'] as $line ) {
			$lines[] = '<li>' . esc_html( $line ) . '</li>';
		}

		$cards[] = '<label class="sub-plan' . ( $on ? '' : ' sub-plan--off' ) . '">'
			. '<input type="radio" name="plan" value="' . esc_attr( $plan['key'] ) . '"'
			. ( $on && $plan['key'] === $first ? ' checked' : '' )
			. ( $on ? '' : ' disabled' ) . '>'
			. '<span class="sub-plan__name">' . esc_html( $plan['name'] ) . '</span>'
			. '<span class="sub-plan__price">' . esc_html( $plan['price'] ) . '</span>'
			. '<span class="sub-plan__when">' . esc_html( $plan['when'] ) . '</span>'
			. ( $on ? '' : '<span class="sub-plan__off">' . esc_html( $words['notsale'] ) . '</span>' )
			. '<ul class="sub-plan__lines">' . implode( '', $lines ) . '</ul>'
			. '</label>';
	}

	/* The signed reference of the payment comes back on this page. */
	$ref  = isset( $_GET['change_ref'] ) ? sanitize_text_field( (string) wp_unslash( $_GET['change_ref'] ) ) : '';
	$code = isset( $_GET['change_sub'] ) ? sanitize_key( (string) wp_unslash( $_GET['change_sub'] ) ) : '';
	$back = '' !== $ref ? \ChangeReaders\payment_reference_read( $ref ) : array();

	/* The provider said paid and the record runs: the pass comes now, not before. */
	if ( array() !== $back && \ChangeReaders\subscription_active( $back['email'] ) ) {
		\ChangeReaders\paywall_give_pass( $back['email'] );
	}

	if ( \ChangeReaders\paywall_pass_holder() ) {
		$plan = \ChangeReaders\subscription_get( \ChangeReaders\paywall_pass_email() )['plan'];
		$body = '<div class="sub__open">'
			. '<p class="sub__open-tag">' . esc_html( $words['otag'] ) . ( '' !== $plan ? ' · ' . esc_html( \ChangeReaders\subscription_plan_label( $plan ) ) : '' ) . '</p>'
			. '<p class="sub__open-title">' . esc_html( $words['otitle'] ) . '</p>'
			. '<p class="sub__open-lead">' . esc_html( $words['olead'] ) . '</p>'
			. '<p class="sub__open-go"><a class="sub__send" href="' . esc_url( $home ) . '">' . esc_html( $words['ogo'] ) . '</a></p>'
			. '</div>';
	} elseif ( array() !== $back ) {
		/* The payment is on its way: the webhook has not opened the record yet. */
		$body = '<div class="sub__wait">'
			. '<p class="sub__open-tag">' . esc_html( $words['waittag'] ) . '</p>'
			. '<p class="sub__open-title">' . esc_html( $words['waittitle'] ) . '</p>'
			. '<p class="sub__open-lead">' . esc_html( $words['waitlead'] ) . '</p>'
			. '<p class="sub__open-go"><a class="sub__send" href="' . esc_url( add_query_arg( 'change_ref', rawurlencode( $ref ), subscribe_url() ) ) . '">' . esc_html( $words['waitgo'] ) . '</a></p>'
			. '</div>';
	} elseif ( array() === $sellable ) {
		$body = '<p class="sub__msg is-bad" role="status">' . esc_html( $words['nosale'] ) . '</p>';
	} elseif ( \ChangeReaders\payment_ready() ) {
		$body = '<form class="sub__form" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">'
			. '<input type="hidden" name="action" value="change_checkout">'
			. '<fieldset class="sub__plans">' . implode( '', $cards ) . '</fieldset>'
			. '<div class="sub__row">'
			. '<label class="sub__label" for="sub-email">' . esc_html( $words['email'] ) . '</label>'
			. '<input class="sub__input" id="sub-email" name="email" type="email" autocomplete="email" required>'
			. '<button class="sub__send" type="submit">' . esc_html( $words['submit'] ) . '</button>'
			. '</div>'
			. '<p class="sub__note">' . esc_html( $words['paynote'] ) . '</p>'
			. '</form>';
	} else {
		$body = '<form class="sub__form" data-sub="1" data-ajax="' . esc_url( admin_url( 'admin-ajax.php' ) ) . '" novalidate>'
			. '<fieldset class="sub__plans">' . implode( '', $cards ) . '</fieldset>'
			. '<div class="sub__row">'
			. '<label class="sub__label" for="sub-email">' . esc_html( $words['email'] ) . '</label>'
			. '<input class="sub__input" id="sub-email" name="email" type="email" autocomplete="email" required>'
			. '<button class="sub__send" type="submit">' . esc_html( $words['submit'] ) . '</button>'
			. '</div>'
			. '<p class="sub__msg" data-sub-msg role="status" aria-live="polite"></p>'
			. '<p class="sub__note">' . esc_html( $words['note'] ) . '</p>'
			. '</form>';
	}

	/* A refused address or a payment left on the way says so above the form. */
	$said = array(
		'bad'     => $words['bad'],
		'fail'    => $words['fail'],
		'cancel'  => $words['cancel'],
		'noprice' => $words['noprice'],
		'badplan' => $words['badplan'],
	);
	$line = isset( $said[ $code ] ) ? '<p class="sub__msg is-bad" role="status">' . esc_html( $said[ $code ] ) . '</p>' : '';

	/* A test shop says so, before the reader types a card number. */
	if ( \ChangeReaders\payment_ready() && ! \ChangeReaders\payment_is_live() ) {
		$line .= '<p class="sub__msg is-test" role="note">' . esc_html( (string) ( $words['testnote'] ?? '' ) ) . '</p>';
	}

	$main = '<main class="st-main"><div class="wrap sub">'
		. '<nav class="post__crumb" aria-label="' . esc_attr( $words['crumb'] ) . '">'
		. '<a href="' . esc_url( $home ) . '">' . esc_html( $name ) . '</a>'
		. '<span>/</span><span>' . esc_html( $words['here'] ) . '</span></nav>'
		. '<h1 class="sub__title">' . esc_html( $words['title'] ) . '</h1>'
		. '<p class="sub__stand">' . esc_html( $words['stand'] ) . '</p>'
		. $line
		. $body
		. \ChangeReaders\tip_block()
		. '</div></main>';

	$head = wire_nav( strip_live( head_for( $parts[0], $paper, $words['title'] ), $paper ) );
	$foot = wire_links( $parts[1] );
	$foot = str_replace(
		'</body>',
		'<script src="' . esc_url( asset( 'js/subscribe.js' ) ) . '" defer></script></body>',
		$foot
	);

	echo $head . $main . $foot; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the designed page, with escaped values.
}

/**
 * Keep the address the reader gave, with the plan.
 *
 * This is the way of a site without a payment key. The pass comes when the desk
 * opens the record, never here.
 */
function ajax_subscribe(): void {
	$email = isset( $_POST['email'] ) ? sanitize_email( wp_unslash( (string) $_POST['email'] ) ) : '';
	$plan  = isset( $_POST['plan'] ) ? sanitize_key( wp_unslash( (string) $_POST['plan'] ) ) : '';
	$words = subscribe_words( paper() );

	if ( '' === $email || ! is_email( $email ) ) {
		wp_send_json( array( 'ok' => false, 'message' => $words['bad'] ) );
	}

	$keys = array();
	foreach ( \ChangeReaders\plans( paper() ) as $one ) {
		$keys[] = $one['key'];
	}

	if ( ! in_array( $plan, $keys, true ) ) {
		$plan = (string) ( $keys[0] ?? 'digital' );
	}

	/* A plan without a price is not for sale: no record for it. */
	if ( ! \ChangeReaders\plan_sells( $plan ) ) {
		wp_send_json( array( 'ok' => false, 'message' => $words['noprice'] ) );
	}

	$key = strtolower( $email );
	$had = '' !== \ChangeReaders\subscription_get( $key )['state'];

	/* The ask goes in under the lock of the store: the desk may write at the same moment. */
	\ChangeReaders\payment_ask( $email, $plan );

	wp_send_json(
		array(
			'ok'      => true,
			'message' => $had ? $words['already'] : $words['ok'],
		)
	);
}

add_action( 'wp_ajax_change_subscribe', __NAMESPACE__ . '\ajax_subscribe' );
add_action( 'wp_ajax_nopriv_change_subscribe', __NAMESPACE__ . '\ajax_subscribe' );
