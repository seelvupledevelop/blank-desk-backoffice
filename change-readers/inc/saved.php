<?php
/**
 * Saving a story for later: the button under the text, the list on the account
 * page and the small door the button calls.
 *
 * The button is added to the text of a story, so any theme shows it without a
 * template change.
 *
 * @package ChangeReaders
 */

declare( strict_types = 1 );

namespace ChangeReaders;

defined( 'ABSPATH' ) || exit;

/**
 * A story that may be saved.
 *
 * @param int $post_id The story.
 */
function saveable( int $post_id ): bool {
	$post = get_post( $post_id );

	return $post instanceof \WP_Post && 'post' === $post->post_type && 'publish' === $post->post_status;
}

/**
 * The words of the save button.
 *
 * @param bool $saved Is the story on the list?
 * @param bool $full  Is the allowance full?
 */
function save_words( bool $saved, bool $full ): array {
	if ( $saved ) {
		return array(
			'label'   => acct_t( 'Mentve', 'Saved' ),
			'hint'    => acct_t( 'A mentett cikkek között van.', 'It is on your saved list.' ),
			'action'  => 'unsave',
		);
	}

	if ( $full ) {
		return array(
			'label'  => acct_t( 'Betelt a keret', 'Allowance full' ),
			'hint'   => acct_t( 'Előfizetéssel nincs korlát.', 'A subscription has no limit.' ),
			'action' => 'full',
		);
	}

	return array(
		'label'  => acct_t( 'Mentés későbbre', 'Save for later' ),
		'hint'   => acct_t( 'A fiókodban olvasod újra.', 'You find it again in your account.' ),
		'action' => 'save',
	);
}

/**
 * The address of the plain save control.
 *
 * The control is a link, not a form: a theme that cleans the story text with
 * kses keeps a link, but a form loses its fields and does nothing.
 *
 * @param int $post_id The story.
 */
function save_url( int $post_id ): string {
	return wp_nonce_url(
		add_query_arg(
			array(
				'action'  => 'change_readers_save',
				'post_id' => $post_id,
			),
			admin_url( 'admin-post.php' )
		),
		'change_readers_save'
	);
}

/**
 * The button under a story.
 *
 * @param int $post_id The story.
 */
function save_button( int $post_id ): string {
	if ( ! is_user_logged_in() ) {
		return '<div class="acct-save">'
			. '<a class="acct-save__button" href="' . esc_url( account_url() ) . '">' . esc_html( acct_t( 'Belépés a mentéshez', 'Sign in to save' ) ) . '</a>'
			. '<span class="acct-save__hint">' . esc_html( acct_t( 'Fiókkal mentheted a cikkeket.', 'With an account you can save stories.' ) ) . '</span>'
			. '</div>';
	}

	$user  = get_current_user_id();
	$saved = in_array( $post_id, saved_ids( $user ), true );
	$full  = ! $saved && ! may_save( $user );
	$words = save_words( $saved, $full );

	return '<div class="acct-save" data-saved="' . ( $saved ? '1' : '0' ) . '" data-post="' . esc_attr( (string) $post_id ) . '">'
		. '<a class="acct-save__button" data-save-button role="button" href="' . esc_url( save_url( $post_id ) ) . '"'
		. ( $full ? ' aria-disabled="true"' : '' ) . '>' . esc_html( $words['label'] ) . '</a>'
		. '<span class="acct-save__hint" data-save-hint>' . esc_html( $words['hint'] ) . '</span>'
		. '</div>';
}

/**
 * Put the button after the text of a story.
 *
 * @param string $content The text of the story.
 */
function add_save_button( string $content ): string {
	static $done = array();

	if ( ! is_singular( 'post' ) || is_admin() || is_feed() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
		return $content;
	}

	$id = (int) get_queried_object_id();

	if ( $id < 1 || isset( $done[ $id ] ) ) {
		return $content;
	}

	$done[ $id ] = true;

	return $content . save_button( $id );
}
add_filter( 'the_content', __NAMESPACE__ . '\\add_save_button', 20 );

/**
 * The answer of the save door.
 *
 * @param bool   $ok      Did it work?
 * @param string $message A word for the reader.
 * @param array<string, mixed> $more More fields.
 */
function save_answer( bool $ok, string $message, array $more = array() ): void {
	wp_send_json( array_merge( array( 'ok' => $ok, 'message' => $message ), $more ) );
}

/**
 * Toggle one story on the list of the reader.
 */
function ajax_save(): void {
	check_ajax_referer( 'change_readers_save' );

	if ( ! is_user_logged_in() ) {
		save_answer( false, acct_t( 'Lépj be a mentéshez.', 'Sign in to save.' ) );
	}

	$user_id = get_current_user_id();
	$post_id = isset( $_POST['post_id'] ) ? (int) $_POST['post_id'] : 0;

	if ( $post_id < 1 || ! saveable( $post_id ) ) {
		save_answer( false, acct_t( 'Ezt a cikket nem lehet menteni.', 'This story cannot be saved.' ) );
	}

	$ids   = saved_ids( $user_id );
	$saved = in_array( $post_id, $ids, true );

	if ( $saved ) {
		$ids = array_values( array_diff( $ids, array( $post_id ) ) );
		update_user_meta( $user_id, SAVED_META, $ids );
		save_answer( true, acct_t( 'A cikk lekerült a listáról.', 'The story is off your list.' ), array( 'saved' => 0, 'label' => save_words( false, ! may_save( $user_id ) )['label'] ) );
	}

	if ( ! may_save( $user_id ) ) {
		save_answer( false, acct_t( 'Betelt a mentett cikkek kerete. Előfizetéssel nincs korlát.', 'Your saved-story allowance is full. A subscription has no limit.' ), array( 'saved' => 0, 'full' => 1 ) );
	}

	$ids[] = $post_id;
	update_user_meta( $user_id, SAVED_META, array_values( array_unique( $ids ) ) );

	save_answer( true, acct_t( 'Mentve.', 'Saved.' ), array( 'saved' => 1, 'label' => save_words( true, false )['label'] ) );
}
add_action( 'wp_ajax_change_readers_save', __NAMESPACE__ . '\\ajax_save' );

/**
 * The plain form of the save button, for a browser without JavaScript.
 */
function form_save(): void {
	check_admin_referer( 'change_readers_save' );

	if ( ! is_user_logged_in() ) {
		wp_safe_redirect( account_url() );
		exit;
	}

	$user_id = get_current_user_id();
	$post_id = isset( $_REQUEST['post_id'] ) ? (int) $_REQUEST['post_id'] : 0;
	$back    = $post_id > 0 ? (string) get_permalink( $post_id ) : home_url( '/' );

	if ( $post_id > 0 && saveable( $post_id ) ) {
		$ids = saved_ids( $user_id );

		if ( in_array( $post_id, $ids, true ) ) {
			update_user_meta( $user_id, SAVED_META, array_values( array_diff( $ids, array( $post_id ) ) ) );
		} elseif ( may_save( $user_id ) ) {
			$ids[] = $post_id;
			update_user_meta( $user_id, SAVED_META, array_values( array_unique( $ids ) ) );
		}
	}

	wp_safe_redirect( $back );
	exit;
}
add_action( 'admin_post_change_readers_save', __NAMESPACE__ . '\\form_save' );

/**
 * Take one story off the list.
 */
function form_unsave(): void {
	check_admin_referer( 'change_readers_save' );

	if ( ! is_user_logged_in() ) {
		wp_safe_redirect( account_url() );
		exit;
	}

	$user_id = get_current_user_id();
	$post_id = isset( $_POST['post_id'] ) ? (int) $_POST['post_id'] : 0;

	if ( $post_id > 0 ) {
		$ids = saved_ids( $user_id );
		update_user_meta( $user_id, SAVED_META, array_values( array_diff( $ids, array( $post_id ) ) ) );
	}

	wp_safe_redirect( add_query_arg( 'change_acct', 'removed', account_url() ) );
	exit;
}
add_action( 'admin_post_change_readers_unsave', __NAMESPACE__ . '\\form_unsave' );
