<?php
/**
 * Reader accounts: register with an email, sign in, the settings list, the
 * subscription of the address and the saved stories.
 *
 * The account is a plain WordPress user with the subscriber role. The paper's
 * subscriber list stays the one source of the subscription: the account only
 * reads it by the email of the user.
 *
 * @package ChangeReaders
 */

declare( strict_types = 1 );

namespace ChangeReaders;

defined( 'ABSPATH' ) || exit;

/** User meta: the saved stories. */
const SAVED_META = '_change_saved';

/** User meta: the newsletter wish. */
const NEWS_META = '_change_newsletter';

/**
 * A word of the reader side.
 *
 * @param string $hu Hungarian word.
 * @param string $en English word.
 */
function acct_t( string $hu, string $en ): string {
	return desk_t( $hu, $en );
}

/**
 * How many stories a free account may keep. A subscriber has no limit.
 */
function free_saves(): int {
	return max( 1, (int) apply_filters( 'change_readers_free_saves', 10 ) );
}

/**
 * The saved story ids of a user.
 *
 * @param int $user_id The user.
 * @return array<int, int>
 */
function saved_ids( int $user_id ): array {
	$ids = get_user_meta( $user_id, SAVED_META, true );
	$ids = is_array( $ids ) ? $ids : array();

	return array_values( array_filter( array_map( 'intval', $ids ) ) );
}

/**
 * Does the user have a running subscription?
 *
 * @param int $user_id The user.
 */
function user_is_member( int $user_id ): bool {
	$user = get_userdata( $user_id );

	if ( ! $user instanceof \WP_User ) {
		return false;
	}

	return subscription_active( (string) $user->user_email );
}

/**
 * Can this user save one more story?
 *
 * @param int $user_id The user.
 */
function may_save( int $user_id ): bool {
	if ( user_is_member( $user_id ) ) {
		return true;
	}

	return count( saved_ids( $user_id ) ) < free_saves();
}

/**
 * The box above the account forms.
 *
 * @param string $code A code from the address bar.
 */
function account_notice( string $code ): string {
	$said = array(
		'registered' => acct_t( 'A fiók elkészült. Jó olvasást!', 'Your account is ready. Good reading!' ),
		'signedin'   => acct_t( 'Beléptél.', 'You are signed in.' ),
		'saved'      => acct_t( 'Mentve.', 'Saved.' ),
		'removed'    => acct_t( 'A cikk lekerült a mentett listáról.', 'The story is off your list.' ),
		'profile'    => acct_t( 'A beállítások mentve.', 'Your settings are saved.' ),
		'password'   => acct_t( 'A jelszó megváltozott.', 'Your password is changed.' ),
		'exists'     => acct_t( 'Ezzel a címmel már van fiók. Lépj be.', 'An account already uses this address. Sign in.' ),
		'taken'      => acct_t( 'Ehhez a címhez már tartozik előfizetés. Írj a szerkesztőségnek.', 'This address already has a subscription. Write to the desk.' ),
		'bad'        => acct_t( 'Nem jó az e-mail cím.', 'That email address is not valid.' ),
		'weak'       => acct_t( 'A jelszó legalább 8 karakter legyen.', 'The password must be at least 8 characters.' ),
		'wrong'      => acct_t( 'Nem jó az e-mail cím vagy a jelszó.', 'The email address or the password is not right.' ),
		'failed'     => acct_t( 'Nem sikerült. Próbáld újra.', 'That did not work. Please try again.' ),
		'limit'      => acct_t( 'Betelt a mentett cikkek kerete. Előfizetéssel nincs korlát.', 'Your saved-story allowance is full. A subscription has no limit.' ),
	);

	$text = $said[ $code ] ?? '';

	if ( '' === $text ) {
		return '';
	}

	$good = in_array( $code, array( 'registered', 'signedin', 'saved', 'removed', 'profile', 'password' ), true );

	return '<p class="acct__msg ' . ( $good ? 'is-good' : 'is-bad' ) . '" role="status">' . esc_html( $text ) . '</p>';
}

/**
 * The subscription block of the account.
 *
 * @param string $email The address of the user.
 */
function subscription_panel( string $email ): string {
	$one = subscription_get( $email );
	$out = '<section class="acct__panel" aria-label="' . esc_attr( acct_t( 'Előfizetés', 'Subscription' ) ) . '">'
		. '<h3 class="acct__head">' . esc_html( acct_t( 'Előfizetés', 'Subscription' ) ) . '</h3>';

	if ( ! subscription_live( $one ) ) {
		return $out
			. '<p>' . esc_html( acct_t( 'Ehhez a címhez most nincs előfizetés.', 'This address has no subscription now.' ) ) . '</p>'
			. '<p><a class="acct__button" href="' . esc_url( subscribe_url() ) . '">' . esc_html( acct_t( 'Előfizetek', 'Subscribe' ) ) . '</a></p>'
			. '</section>';
	}

	$plan  = subscription_plan_label( (string) $one['plan'] );
	$until = (int) $one['paid_until'] > 0 ? subscription_day( (int) $one['paid_until'] ) : '';

	$out .= '<p class="acct__line"><b>' . esc_html( $plan ) . '</b> · ' . esc_html( acct_t( 'aktív', 'active' ) ) . '</p>';

	if ( '' !== $until ) {
		$out .= '<p class="acct__line">' . esc_html( acct_t( 'Fizetve eddig: ', 'Paid until: ' ) ) . esc_html( $until ) . '</p>';
	}

	$out .= '<p class="acct__line">' . esc_html( acct_t( 'Ezzel a címmel a fal mögött olvasol, és a mentett cikkek száma nincs korlátozva.', 'This address reads behind the wall, and the saved stories have no limit.' ) ) . '</p>';

	return $out . '</section>';
}

/**
 * The saved stories of the user.
 *
 * @param int $user_id The user.
 */
function saved_panel( int $user_id ): string {
	$ids = saved_ids( $user_id );
	$out = '<section class="acct__panel" aria-label="' . esc_attr( acct_t( 'Mentett cikkek', 'Saved stories' ) ) . '">'
		. '<h3 class="acct__head">' . esc_html( acct_t( 'Mentett cikkek', 'Saved stories' ) ) . '</h3>';

	$out .= user_is_member( $user_id )
		? '<p class="acct__muted">' . esc_html( acct_t( 'Korlátlan, mert előfizető vagy.', 'No limit, because you subscribe.' ) ) . '</p>'
		: '<p class="acct__muted">' . esc_html( sprintf( acct_t( '%1$d / %2$d mentve', '%1$d of %2$d saved' ), count( $ids ), free_saves() ) ) . '</p>';

	if ( array() === $ids ) {
		return $out . '<p>' . esc_html( acct_t( 'Még nincs mentett cikk. Nyiss meg egy cikket, és nyomd meg a „Mentés későbbre” gombot.', 'No saved story yet. Open a story and press "Save for later".' ) ) . '</p></section>';
	}

	$out .= '<ul class="acct__saved">';

	foreach ( $ids as $id ) {
		$post = get_post( $id );

		if ( ! $post instanceof \WP_Post || 'publish' !== $post->post_status ) {
			continue;
		}

		$out .= '<li class="acct__saved-row">'
			. '<a class="acct__saved-title" href="' . esc_url( (string) get_permalink( $post ) ) . '">' . esc_html( get_the_title( $post ) ) . '</a>'
			. '<span class="acct__muted">' . esc_html( get_the_date( '', $post ) ) . '</span>'
			. '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">'
			. '<input type="hidden" name="action" value="change_readers_unsave">'
			. '<input type="hidden" name="post_id" value="' . esc_attr( (string) $post->ID ) . '">'
			. wp_nonce_field( 'change_readers_save', '_wpnonce', true, false )
			. '<button class="acct__link" type="submit">' . esc_html( acct_t( 'Törlés', 'Remove' ) ) . '</button>'
			. '</form></li>';
	}

	return $out . '</ul></section>';
}

/**
 * The settings list of the account.
 *
 * @param \WP_User $user The user.
 */
function settings_panel( \WP_User $user ): string {
	$checked = '1' === (string) get_user_meta( $user->ID, NEWS_META, true ) ? ' checked' : '';

	return '<section class="acct__panel" aria-label="' . esc_attr( acct_t( 'Beállítások', 'Settings' ) ) . '">'
		. '<h3 class="acct__head">' . esc_html( acct_t( 'Beállítások', 'Settings' ) ) . '</h3>'

		. '<form class="acct__form" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">'
		. '<input type="hidden" name="action" value="change_readers_settings">'
		. wp_nonce_field( 'change_readers_settings', '_wpnonce', true, false )
		. '<label class="acct__label" for="acct-name">' . esc_html( acct_t( 'Név', 'Name' ) ) . '</label>'
		. '<input class="acct__input" id="acct-name" name="display_name" type="text" value="' . esc_attr( $user->display_name ) . '">'
		. '<label class="acct__label" for="acct-email">' . esc_html( acct_t( 'E-mail', 'Email' ) ) . '</label>'
		. '<input class="acct__input" id="acct-email" name="email" type="email" required value="' . esc_attr( $user->user_email ) . '">'
		. '<label class="acct__check"><input type="checkbox" name="newsletter" value="1"' . $checked . '> '
		. esc_html( acct_t( 'Kérek levelet a laptól', 'Send me the letter of the paper' ) ) . '</label>'
		. '<button class="acct__button" type="submit">' . esc_html( acct_t( 'Mentés', 'Save' ) ) . '</button>'
		. '</form>'

		. '<form class="acct__form" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">'
		. '<input type="hidden" name="action" value="change_readers_password">'
		. wp_nonce_field( 'change_readers_password', '_wpnonce', true, false )
		. '<label class="acct__label" for="acct-pass-now">' . esc_html( acct_t( 'Mostani jelszó', 'Current password' ) ) . '</label>'
		. '<input class="acct__input" id="acct-pass-now" name="current" type="password" autocomplete="current-password" required>'
		. '<label class="acct__label" for="acct-pass-new">' . esc_html( acct_t( 'Új jelszó', 'New password' ) ) . '</label>'
		. '<input class="acct__input" id="acct-pass-new" name="fresh" type="password" autocomplete="new-password" required>'
		. '<button class="acct__button" type="submit">' . esc_html( acct_t( 'Jelszó cseréje', 'Change the password' ) ) . '</button>'
		. '</form>'

		. '<form class="acct__form" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">'
		. '<input type="hidden" name="action" value="change_readers_logout">'
		. wp_nonce_field( 'change_readers_logout', '_wpnonce', true, false )
		. '<button class="acct__link" type="submit">' . esc_html( acct_t( 'Kilépés', 'Sign out' ) ) . '</button>'
		. '</form>'

		. '<form class="acct__form acct__danger" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">'
		. '<input type="hidden" name="action" value="change_readers_delete">'
		. wp_nonce_field( 'change_readers_delete', '_wpnonce', true, false )
		. '<p class="acct__muted">' . esc_html( acct_t( 'A fiók törlése nem szünteti meg az előfizetést.', 'Deleting the account does not end the subscription.' ) ) . '</p>'
		. '<label class="acct__label" for="acct-pass-del">' . esc_html( acct_t( 'Jelszó', 'Password' ) ) . '</label>'
		. '<input class="acct__input" id="acct-pass-del" name="current" type="password" autocomplete="current-password" required>'
		. '<label class="acct__check"><input type="checkbox" name="confirm" value="1" required> '
		. esc_html( acct_t( 'Törölni akarom a fiókomat', 'I want to delete my account' ) ) . '</label>'
		. '<button class="acct__link is-bad" type="submit">' . esc_html( acct_t( 'Fiók törlése', 'Delete the account' ) ) . '</button>'
		. '</form>'

		. '</section>';
}

/**
 * The forms of a reader who is not signed in.
 */
function guest_panel(): string {
	$back = account_url();

	return '<section class="acct__panel" aria-label="' . esc_attr( acct_t( 'Belépés', 'Sign in' ) ) . '">'
		. '<h3 class="acct__head">' . esc_html( acct_t( 'Belépés', 'Sign in' ) ) . '</h3>'
		. '<form class="acct__form" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">'
		. '<input type="hidden" name="action" value="change_readers_login">'
		. '<input type="hidden" name="back" value="' . esc_attr( $back ) . '">'
		. wp_nonce_field( 'change_readers_login', '_wpnonce', true, false )
		. '<label class="acct__label" for="acct-login-email">' . esc_html( acct_t( 'E-mail', 'Email' ) ) . '</label>'
		. '<input class="acct__input" id="acct-login-email" name="email" type="email" autocomplete="email" required>'
		. '<label class="acct__label" for="acct-login-pass">' . esc_html( acct_t( 'Jelszó', 'Password' ) ) . '</label>'
		. '<input class="acct__input" id="acct-login-pass" name="password" type="password" autocomplete="current-password" required>'
		. '<button class="acct__button" type="submit">' . esc_html( acct_t( 'Belépés', 'Sign in' ) ) . '</button>'
		. '</form>'
		. '<p class="acct__muted"><a href="' . esc_url( wp_lostpassword_url() ) . '">' . esc_html( acct_t( 'Elfelejtett jelszó', 'Forgotten password' ) ) . '</a></p>'
		. '</section>'

		. '<section class="acct__panel" aria-label="' . esc_attr( acct_t( 'Regisztráció', 'Register' ) ) . '">'
		. '<h3 class="acct__head">' . esc_html( acct_t( 'Regisztráció', 'Register' ) ) . '</h3>'
		. '<p class="acct__muted">' . esc_html( acct_t( 'Az e-mail címed lesz a fiókod neve.', 'Your email address is the name of the account.' ) ) . '</p>'
		. '<form class="acct__form" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">'
		. '<input type="hidden" name="action" value="change_readers_register">'
		. '<input type="hidden" name="back" value="' . esc_attr( $back ) . '">'
		. wp_nonce_field( 'change_readers_register', '_wpnonce', true, false )
		. '<label class="acct__label" for="acct-reg-name">' . esc_html( acct_t( 'Név', 'Name' ) ) . '</label>'
		. '<input class="acct__input" id="acct-reg-name" name="name" type="text" autocomplete="name">'
		. '<label class="acct__label" for="acct-reg-email">' . esc_html( acct_t( 'E-mail', 'Email' ) ) . '</label>'
		. '<input class="acct__input" id="acct-reg-email" name="email" type="email" autocomplete="email" required>'
		. '<label class="acct__label" for="acct-reg-pass">' . esc_html( acct_t( 'Jelszó', 'Password' ) ) . '</label>'
		. '<input class="acct__input" id="acct-reg-pass" name="password" type="password" autocomplete="new-password" minlength="8" required>'
		. '<button class="acct__button" type="submit">' . esc_html( acct_t( 'Fiók létrehozása', 'Create the account' ) ) . '</button>'
		. '</form></section>';
}

/**
 * The account page.
 */
function render_account(): string {
	if ( ! is_user_logged_in() ) {
		$code = isset( $_GET['change_acct'] ) ? sanitize_key( (string) wp_unslash( $_GET['change_acct'] ) ) : '';

		return '<div class="acct">'
			. '<p class="acct__tag">' . esc_html( acct_t( 'Fiók', 'Account' ) ) . '</p>'
			. '<h2 class="acct__title">' . esc_html( acct_t( 'A fiókod', 'Your account' ) ) . '</h2>'
			. account_notice( $code )
			. guest_panel()
			. '</div>';
	}

	$user = wp_get_current_user();
	$code = isset( $_GET['change_acct'] ) ? sanitize_key( (string) wp_unslash( $_GET['change_acct'] ) ) : '';

	return '<div class="acct">'
		. '<p class="acct__tag">' . esc_html( acct_t( 'Fiók', 'Account' ) ) . '</p>'
		. '<h2 class="acct__title">' . esc_html( sprintf( acct_t( 'Szia, %s', 'Hello, %s' ), $user->display_name ) ) . '</h2>'
		. account_notice( $code )
		. subscription_panel( (string) $user->user_email )
		. saved_panel( (int) $user->ID )
		. settings_panel( $user )
		. '</div>';
}

/**
 * The shortcode of the account page.
 */
function account_shortcode(): string {
	return render_account();
}
add_shortcode( 'change_readers_account', __NAMESPACE__ . '\\account_shortcode' );

/**
 * Go back to the account page with a word.
 *
 * @param string $code The word.
 */
function back_to_account( string $code ): void {
	$url = add_query_arg( 'change_acct', rawurlencode( $code ), account_url() );

	wp_safe_redirect( $url );
	exit;
}

/**
 * Register a reader with an email and a password.
 */
function do_register(): void {
	check_admin_referer( 'change_readers_register' );

	$email = sanitize_email( (string) wp_unslash( $_POST['email'] ?? '' ) );
	$pass  = (string) wp_unslash( $_POST['password'] ?? '' );
	$name  = sanitize_text_field( (string) wp_unslash( $_POST['name'] ?? '' ) );

	if ( '' === $email || ! is_email( $email ) ) {
		back_to_account( 'bad' );
	}

	if ( strlen( $pass ) < 8 ) {
		back_to_account( 'weak' );
	}

	if ( email_exists( $email ) || username_exists( $email ) ) {
		back_to_account( 'exists' );
	}

	$id = wp_insert_user(
		array(
			'user_login'   => $email,
			'user_email'   => $email,
			'user_pass'    => $pass,
			'display_name' => '' !== $name ? $name : $email,
			'role'         => 'subscriber',
		)
	);

	if ( is_wp_error( $id ) ) {
		back_to_account( 'failed' );
	}

	@wp_mail( // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- a site without a mailer still gets the account.
		$email,
		acct_t( 'A fiókod kész', 'Your account is ready' ),
		sprintf( acct_t( "A fiókod elkészült: %s\n\nJó olvasást!\n%s", "Your account is ready: %s\n\nGood reading!\n%s" ), $email, paper_name( paper() ) )
	);

	$user = get_user_by( 'id', (int) $id );

	if ( $user instanceof \WP_User ) {
		wp_set_current_user( (int) $id );
		wp_set_auth_cookie( (int) $id, true );
	}

	back_to_account( 'registered' );
}
add_action( 'admin_post_nopriv_change_readers_register', __NAMESPACE__ . '\\do_register' );
add_action( 'admin_post_change_readers_register', __NAMESPACE__ . '\\do_register' );

/**
 * Sign in with an email and a password.
 */
function do_login(): void {
	check_admin_referer( 'change_readers_login' );

	$email = sanitize_email( (string) wp_unslash( $_POST['email'] ?? '' ) );
	$pass  = (string) wp_unslash( $_POST['password'] ?? '' );
	$user  = is_email( $email ) ? get_user_by( 'email', $email ) : false;

	if ( ! $user instanceof \WP_User ) {
		back_to_account( 'wrong' );
	}

	$signed = wp_signon(
		array(
			'user_login'    => $user->user_login,
			'user_password' => $pass,
			'remember'      => true,
		)
	);

	if ( is_wp_error( $signed ) ) {
		back_to_account( 'wrong' );
	}

	back_to_account( 'signedin' );
}
add_action( 'admin_post_nopriv_change_readers_login', __NAMESPACE__ . '\\do_login' );
add_action( 'admin_post_change_readers_login', __NAMESPACE__ . '\\do_login' );

/**
 * Sign out.
 */
function do_logout(): void {
	check_admin_referer( 'change_readers_logout' );
	wp_logout();
	wp_safe_redirect( account_url() );
	exit;
}
add_action( 'admin_post_change_readers_logout', __NAMESPACE__ . '\\do_logout' );

/**
 * Move the subscription record of one address to another.
 *
 * @param string $old The old address.
 * @param string $new The new address.
 */
function move_subscription( string $old, string $new ): bool {
	$old = strtolower( trim( $old ) );
	$new = strtolower( trim( $new ) );

	if ( $old === $new || '' === $old || '' === $new ) {
		return true;
	}

	$before = subscriptions_all();

	/* No record under the old address: nothing follows the account, and the
	 * new address gets nothing from this move. */
	if ( ! isset( $before[ $old ] ) ) {
		return true;
	}

	/* The new address already has a record of its own: two records must not
	 * become one by accident. The desk decides which one stays. */
	if ( isset( $before[ $new ] ) ) {
		return false;
	}

	$moved = false;

	$after = subscriptions_change(
		static function ( array $list ) use ( $old, $new, &$moved ): array {
			if ( isset( $list[ $new ] ) || ! isset( $list[ $old ] ) ) {
				return $list;
			}

			$list[ $new ] = $list[ $old ];
			unset( $list[ $old ] );
			$moved = true;

			return $list;
		}
	);

	/* The write has to be on the list that stands now, or the move did not
	 * happen (a lost lock, a failed write). */
	return $moved && isset( $after[ $new ] ) && ! isset( $after[ $old ] );
}

/**
 * Save the settings of the account.
 */
function do_settings(): void {
	check_admin_referer( 'change_readers_settings' );

	$user = wp_get_current_user();

	if ( ! $user->exists() ) {
		back_to_account( 'wrong' );
	}

	$email = sanitize_email( (string) wp_unslash( $_POST['email'] ?? '' ) );
	$name  = sanitize_text_field( (string) wp_unslash( $_POST['display_name'] ?? '' ) );
	$news  = isset( $_POST['newsletter'] ) ? '1' : '';

	if ( '' !== $email && ! is_email( $email ) ) {
		back_to_account( 'bad' );
	}

	if ( '' !== $email && strtolower( $email ) !== strtolower( $user->user_email ) ) {
		$other = get_user_by( 'email', $email );

		if ( $other instanceof \WP_User && (int) $other->ID !== (int) $user->ID ) {
			back_to_account( 'exists' );
		}

		$old  = (string) $user->user_email;
		$list = subscriptions_all();

		if ( isset( $list[ strtolower( $email ) ] ) && isset( $list[ strtolower( $old ) ] ) ) {
			back_to_account( 'taken' );
		}

		/* The user first: the move must not leave a record under an address the
		 * account no longer has. */
		$done = wp_update_user(
			array(
				'ID'         => (int) $user->ID,
				'user_email' => $email,
			)
		);

		if ( is_wp_error( $done ) ) {
			back_to_account( 'exists' );
		}

		if ( ! move_subscription( $old, $email ) ) {
			wp_update_user(
				array(
					'ID'         => (int) $user->ID,
					'user_email' => $old,
				)
			);

			back_to_account( 'taken' );
		}
	}

	if ( '' !== $name ) {
		wp_update_user(
			array(
				'ID'           => (int) $user->ID,
				'display_name' => $name,
			)
		);
	}

	update_user_meta( (int) $user->ID, NEWS_META, $news );

	back_to_account( 'profile' );
}
add_action( 'admin_post_change_readers_settings', __NAMESPACE__ . '\\do_settings' );

/**
 * Change the password.
 */
function do_password(): void {
	check_admin_referer( 'change_readers_password' );

	$user = wp_get_current_user();
	$now  = (string) wp_unslash( $_POST['current'] ?? '' );
	$new  = (string) wp_unslash( $_POST['fresh'] ?? '' );

	if ( ! $user->exists() || ! wp_check_password( $now, $user->user_pass, (int) $user->ID ) ) {
		back_to_account( 'wrong' );
	}

	if ( strlen( $new ) < 8 ) {
		back_to_account( 'weak' );
	}

	wp_set_password( $new, (int) $user->ID );
	wp_set_current_user( (int) $user->ID );
	wp_set_auth_cookie( (int) $user->ID, true );

	back_to_account( 'password' );
}
add_action( 'admin_post_change_readers_password', __NAMESPACE__ . '\\do_password' );

/**
 * Delete the account. The subscription record stays.
 */
function do_delete(): void {
	check_admin_referer( 'change_readers_delete' );

	$user = wp_get_current_user();

	if ( ! $user->exists() || empty( $_POST['confirm'] ) ) {
		back_to_account( 'failed' );
	}

	if ( ! wp_check_password( (string) wp_unslash( $_POST['current'] ?? '' ), $user->user_pass, (int) $user->ID ) ) {
		back_to_account( 'wrong' );
	}

	require_once ABSPATH . 'wp-admin/includes/user.php';

	wp_logout();
	wp_delete_user( (int) $user->ID );

	wp_safe_redirect( home_url( '/' ) );
	exit;
}
add_action( 'admin_post_change_readers_delete', __NAMESPACE__ . '\\do_delete' );
