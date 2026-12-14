<?php
/**
 * The plain subscription page of the plugin: one shortcode, one form, the
 * plans of the catalogue and the tip under them.
 *
 * A theme that serves its own designed page keeps it. The shortcode is the
 * page for every other theme.
 *
 * @package ChangeReaders
 */

declare( strict_types = 1 );

namespace ChangeReaders;

defined( 'ABSPATH' ) || exit;

/**
 * The words of the plain page.
 *
 * @return array<string, string>
 */
function page_words(): array {
	return array(
		'title'    => desk_t( 'Előfizetés', 'Subscribe' ),
		'stand'    => desk_t( 'A lap minden cikke, hirdetés nélkül, reggel hétkor a postaládádban. Bármikor lemondható.', 'Every story of the paper, without advertising, in your mailbox at seven in the morning. Cancel at any time.' ),
		'email'    => desk_t( 'E-mail', 'Email' ),
		'submit'   => desk_t( 'Előfizetek', 'Subscribe' ),
		'plan'     => desk_t( 'Csomag', 'Plan' ),
		'paynote'  => desk_t( 'A fizetés a Stripe biztonságos oldalán történik. A lap soha nem lát kártyaszámot.', 'You pay on the secure page of Stripe. The paper never sees your card.' ),
		'testnote' => desk_t( 'Teszt mód. Ez a bolt teszt: valódi pénz nem mozdul, kártya nem terhelődik. Használd a 4242 4242 4242 4242 kártyát, későbbi dátummal, például 12/34, és bármilyen három számjegyet.', 'Test mode. This shop is a test: no real money moves and no card is charged. Use the card 4242 4242 4242 4242 with a later date, for example 12/34, and any three digits.' ),
		'nosale'   => desk_t( 'Az előfizetés most nem kapható. Nézz vissza később.', 'Subscriptions are not on sale now. Please come back later.' ),
		'bad'      => desk_t( 'Nem jó az e-mail cím.', 'That email address is not valid.' ),
		'fail'     => desk_t( 'Nem sikerült elküldeni. Próbáld újra.', 'That did not go through. Please try again.' ),
		'cancel'   => desk_t( 'A fizetés nem fejeződött be. Semmit nem vontunk le.', 'The payment was not completed. Nothing was charged.' ),
		'noprice'  => desk_t( 'Ez a csomag most nem kapható. Válassz másikat.', 'That plan is not on sale now. Please pick another one.' ),
		'badplan'  => desk_t( 'Ez a csomag már nem kapható. Válassz másikat.', 'That plan is no longer for sale. Please pick another one.' ),
		'open'     => desk_t( 'Az előfizetésed nyitva van.', 'Your subscription is open.' ),
		'read'     => desk_t( 'Olvasás', 'Read the paper' ),
		'off'      => desk_t( 'Köszönjük! Felírtuk az e-mail címed. Amint az előfizetés megnyílik, ebben a böngészőben minden cikket olvashatsz.', 'Thank you. We wrote down your address. This browser reads every story as soon as the subscription opens.' ),
		'wait'     => desk_t( 'A bank szavára várunk', 'We are waiting for the word of the bank' ),
		'waitnote' => desk_t( 'Ezen az oldalon nincs több tennivaló. Amint a fizetés megérkezik, ez a böngésző megnyitja a lapot. A címet a szerkesztőség is látja.', 'Nothing more is needed on this page. When the payment arrives, this browser opens the paper. The desk holds the address too.' ),
		'waitgo'   => desk_t( 'Újra megnézem', 'Check again' ),
	);
}

/**
 * The subscription page.
 */
function render_page(): string {
	$words    = page_words();
	$plans    = plans( paper() );
	$sellable = array();

	foreach ( $plans as $one ) {
		if ( plan_sells( (string) $one['key'] ) ) {
			$sellable[] = (string) $one['key'];
		}
	}

	$first = (string) ( $sellable[0] ?? '' );
	$code  = isset( $_GET['change_sub'] ) ? sanitize_key( (string) wp_unslash( $_GET['change_sub'] ) ) : '';
	$said  = array(
		'bad'     => $words['bad'],
		'fail'    => $words['fail'],
		'cancel'  => $words['cancel'],
		'noprice' => $words['noprice'],
		'badplan' => $words['badplan'],
	);
	$note  = isset( $said[ $code ] ) ? '<p class="readers-page__bad" role="status">' . esc_html( $said[ $code ] ) . '</p>' : '';

	if ( 'off' === $code ) {
		$note = '<p class="readers-page__ok" role="status">' . esc_html( $words['off'] ) . '</p>';
	}

	/* The signed reference of the payment comes back on this page. */
	$ref  = isset( $_GET['change_ref'] ) ? sanitize_text_field( (string) wp_unslash( $_GET['change_ref'] ) ) : '';
	$back = '' !== $ref ? payment_reference_read( $ref ) : array();

	/* The provider said paid and the record runs: the pass comes now, not before. */
	if ( array() !== $back && subscription_active( $back['email'] ) ) {
		paywall_give_pass( $back['email'] );
	}
	$html  = '<div class="readers-page">'
		. '<h2 class="readers-page__title">' . esc_html( $words['title'] ) . '</h2>'
		. '<p class="readers-page__stand">' . esc_html( $words['stand'] ) . '</p>'
		. $note;

	if ( paywall_pass_holder() ) {
		return $html
			. '<div class="readers-open"><p class="readers-open__tag">' . esc_html( desk_t( 'Előfizetés', 'Subscription' ) ) . '</p>'
			. '<p class="readers-open__title">' . esc_html( $words['open'] ) . '</p>'
			. '<p><a class="readers-page__button" href="' . esc_url( home_url( '/' ) ) . '">' . esc_html( $words['read'] ) . '</a></p></div>'
			. tip_block()
			. '</div>';
	}

	/* The payment is on its way: the webhook has not opened the record yet. */
	if ( array() !== $back ) {
		return $html
			. '<div class="readers-open readers-open--wait"><p class="readers-open__tag">' . esc_html( desk_t( 'Fizetés', 'Payment' ) ) . '</p>'
			. '<p class="readers-open__title">' . esc_html( $words['wait'] ) . '</p>'
			. '<p class="readers-open__note">' . esc_html( $words['waitnote'] ) . '</p>'
			. '<p><a class="readers-page__button" href="' . esc_url( add_query_arg( 'change_ref', rawurlencode( $ref ), subscribe_url() ) ) . '">' . esc_html( $words['waitgo'] ) . '</a></p></div>'
			. '</div>';
	}

	if ( array() === $sellable ) {
		return $html . '<p class="readers-page__bad">' . esc_html( $words['nosale'] ) . '</p>' . tip_block() . '</div>';
	}

	if ( payment_ready() && ! payment_is_live() ) {
		$html .= '<p class="readers-page__test">' . esc_html( $words['testnote'] ) . '</p>';
	}

	$cards = '';

	foreach ( $plans as $plan ) {
		$on    = plan_sells( (string) $plan['key'] );
		$lines = '';

		foreach ( $plan['lines'] as $line ) {
			$lines .= '<li>' . esc_html( $line ) . '</li>';
		}

		$cards .= '<label class="readers-plan' . ( $on ? '' : ' is-off' ) . '">'
			. '<input type="radio" name="plan" value="' . esc_attr( (string) $plan['key'] ) . '"'
			. ( $on && $plan['key'] === $first ? ' checked' : '' )
			. ( $on ? '' : ' disabled' ) . '>'
			. '<span class="readers-plan__name">' . esc_html( (string) $plan['name'] ) . '</span>'
			. '<span class="readers-plan__price">' . esc_html( (string) $plan['price'] ) . '</span>'
			. '<span class="readers-plan__when">' . esc_html( (string) $plan['when'] ) . '</span>'
			. '<ul class="readers-plan__lines">' . $lines . '</ul>'
			. '</label>';
	}

	$html .= '<form class="readers-form" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">'
		. '<input type="hidden" name="action" value="change_checkout">'
		. '<fieldset class="readers-plans">' . $cards . '</fieldset>'
		. '<label class="readers-form__label" for="readers-email">' . esc_html( $words['email'] ) . '</label>'
		. '<input class="readers-form__input" id="readers-email" name="email" type="email" autocomplete="email" required>'
		. '<button class="readers-page__button" type="submit">' . esc_html( $words['submit'] ) . '</button>'
		. '<p class="readers-form__note">' . esc_html( $words['paynote'] ) . '</p>'
		. '</form>';

	return $html . tip_block() . '</div>';
}

/**
 * The shortcode of the subscription page.
 */
function page_shortcode(): string {
	return render_page();
}
add_shortcode( 'change_subscribe', __NAMESPACE__ . '\\page_shortcode' );
add_shortcode( 'change_readers_subscribe', __NAMESPACE__ . '\\page_shortcode' );
