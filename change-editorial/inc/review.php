<?php
/**
 * The workflow of a story: draft, review, approval, return, publish.
 *
 * The stages sit on the WordPress statuses, so a story that waits for review
 * is really a pending post: WordPress itself hides it from the page.
 *
 * @package ChangePaper
 */

declare( strict_types = 1 );

namespace ChangeEditorial;

defined( 'ABSPATH' ) || exit;

/**
 * The stage of a story in the desk.
 *
 * @param \WP_Post $post Story.
 */
function stage( \WP_Post $post ): string {
	$map = array(
		'publish' => 'published',
		'future'  => 'scheduled',
		'pending' => 'review',
		'private' => 'private',
		'trash'   => 'trash',
	);

	if ( isset( $map[ $post->post_status ] ) ) {
		return $map[ $post->post_status ];
	}

	$stage = (string) get_post_meta( $post->ID, META_STAGE, true );

	return in_array( $stage, array( 'editing', 'approved', 'returned' ), true ) ? $stage : 'draft';
}

/**
 * The name of a stage.
 *
 * @param string $stage Stage.
 */
function stage_label( string $stage ): string {
	$labels = array(
		'draft'     => array( 'Vázlat', 'Draft' ),
		'editing'   => array( 'Szerkesztés alatt', 'In editing' ),
		'review'    => array( 'Jóváhagyásra vár', 'Waiting for review' ),
		'approved'  => array( 'Jóváhagyva', 'Approved' ),
		'returned'  => array( 'Visszaküldve', 'Returned' ),
		'scheduled' => array( 'Ütemezve', 'Scheduled' ),
		'published' => array( 'Megjelent', 'Published' ),
		'private'   => array( 'Belső', 'Private' ),
		'trash'     => array( 'Kukában', 'In the bin' ),
	);

	$pair = $labels[ $stage ] ?? array( $stage, $stage );

	return desk_t( $pair[0], $pair[1] );
}

/**
 * The checks of a story before it goes on the page.
 *
 * @param \WP_Post $post Story.
 *
 * @return array<int, array{key: string, label: string, ok: bool, hard: bool}>
 */
function checks( \WP_Post $post ): array {
	$term  = first_topic( $post );
	$image = get_post_meta( $post->ID, META_PHOTO, true );
	$data  = is_string( $image ) && '' !== $image ? json_decode( $image, true ) : null;
	$lead  = trim( wp_strip_all_tags( (string) $post->post_excerpt ) );
	$title = trim( wp_strip_all_tags( (string) $post->post_title ) );
	$body  = trim( wp_strip_all_tags( (string) $post->post_content ) );
	$has   = is_array( $data ) && '' !== (string) ( $data['url'] ?? '' );
	$has   = $has || has_post_thumbnail( $post );
	$credit = is_array( $data ) ? trim( (string) ( $data['credit'] ?? '' ) ) : '';

	return array(
		array(
			'key'   => 'section',
			'label' => desk_t( 'Rovathoz tartozik', 'It has a section' ),
			'ok'    => $term instanceof \WP_Term,
			'hard'  => true,
		),
		array(
			'key'   => 'photo',
			'label' => desk_t( 'Van kép', 'It has a photo' ),
			'ok'    => (bool) $has,
			'hard'  => true,
		),
		array(
			'key'   => 'lead',
			'label' => desk_t( 'Van bevezető (legfeljebb 300 betű)', 'It has a lead (300 characters at most)' ),
			'ok'    => '' !== $lead && mb_strlen( $lead ) <= 300,
			'hard'  => false,
		),
		array(
			'key'   => 'credit',
			'label' => desk_t( 'A kép alatt van forrás', 'The photo has a credit' ),
			'ok'    => '' !== $credit,
			'hard'  => false,
		),
		array(
			'key'   => 'title',
			'label' => desk_t( 'A cím 90 betűnél rövidebb', 'The title is shorter than 90 characters' ),
			'ok'    => '' !== $title && mb_strlen( $title ) <= 90,
			'hard'  => false,
		),
		array(
			'key'   => 'body',
			'label' => desk_t( 'A szöveg 500 betűnél hosszabb', 'The text is longer than 500 characters' ),
			'ok'    => mb_strlen( $body ) >= 500,
			'hard'  => false,
		),
	);
}

/**
 * The hard checks a story fails, in words.
 *
 * @param \WP_Post $post Story.
 *
 * @return array<int, string>
 */
function blocked_reasons( \WP_Post $post ): array {
	$out = array();

	foreach ( checks( $post ) as $check ) {
		if ( $check['hard'] && ! $check['ok'] ) {
			$out[] = $check['label'];
		}
	}

	return $out;
}

/**
 * The address of the desk screen to come back to. Only a desk address is
 * accepted, so a link cannot send an editor far away.
 *
 * @param string $fallback Address to use when there is none.
 */
function back_to( string $fallback ): string {
	$back = isset( $_REQUEST['back'] ) ? esc_url_raw( (string) wp_unslash( $_REQUEST['back'] ) ) : '';

	if ( '' === $back ) {
		return $fallback;
	}

	$host = wp_parse_url( admin_url() , PHP_URL_HOST );

	if ( $host !== wp_parse_url( $back, PHP_URL_HOST ) ) {
		return $fallback;
	}

	return $back;
}

/**
 * A note for the desk after an action.
 *
 * @param string $code    The code of the note.
 * @param string $reasons Extra text.
 */
function notice( string $code, string $reasons = '' ): void {
	$map = array(
		'approved' => array( 'A cikk jóváhagyva és megjelent.', 'The story is approved and published.' ),
		'returned' => array( 'A cikk visszaküldve az írónak.', 'The story went back to the writer.' ),
		'submitted' => array( 'A cikk bekerült a jóváhagyásra várók közé.', 'The story is waiting for review.' ),
		'blocked'  => array( 'A cikk nem mehetett a lapba: ', 'The story cannot go on the page: ' ),
		'pinned'   => array( 'A cikk a címlapra került.', 'The story is on the front page.' ),
		'unpinned' => array( 'A cikk lekerült a címlapról.', 'The story left the front page.' ),
		'saved'    => array( 'Mentve.', 'Saved.' ),
		'denied'   => array( 'Nincs jogod ehhez a művelethez.', 'You are not allowed to do this.' ),
	);

	$pair = $map[ $code ] ?? array( $code, $code );

	$text = desk_t( $pair[0], $pair[1] ) . $reasons;
	$url  = add_query_arg( 'change_notice_' . $code, rawurlencode( $text ), back_to( admin_url( 'edit.php' ) ) );

	wp_safe_redirect( $url );
	exit;
}

/**
 * The actions of the desk: approve, return, submit for review, pin.
 */
function review_action(): void {
	check_admin_referer( 'change_review' );

	$do   = isset( $_GET['do'] ) ? sanitize_key( (string) $_GET['do'] ) : '';
	$id   = isset( $_GET['post'] ) ? (int) $_GET['post'] : 0;
	$post = $id > 0 ? get_post( $id ) : null;

	if ( ! $post instanceof \WP_Post ) {
		notice( 'denied' );
	}

	$user  = wp_get_current_user();
	$scope = approval_scope( $post, $user );
	$own   = (int) $post->post_author === (int) $user->ID;

	if ( in_array( $do, array( 'approve', 'return' ), true ) ) {
		if ( ! can_approve( $id, $user ) ) {
			notice( 'denied' );
		}
	} elseif ( 'submit' === $do ) {
		if ( ! ( $own || ( user_can( $user, 'change_approve' ) && $scope ) ) || ! current_user_can( 'edit_post', $id ) ) {
			notice( 'denied' );
		}
	} elseif ( in_array( $do, array( 'pin', 'unpin' ), true ) ) {
		if ( ! ( user_can( $user, 'change_approve' ) && $scope ) ) {
			notice( 'denied' );
		}
	}

	switch ( $do ) {
		case 'submit':
			update_post_meta( $id, META_STAGE, 'review' );
			delete_post_meta( $id, META_RETURN_NOTE );
			wp_update_post(
				array(
					'ID'          => $id,
					'post_status' => 'pending',
				)
			);
			log_add( 'submit', $id );
			notice( 'submitted' );

			break;

		case 'approve':
			$reasons = blocked_reasons( $post );

			if ( array() !== $reasons ) {
				update_post_meta( $id, META_BLOCKED, implode( ' · ', $reasons ) );
				notice( 'blocked', implode( ' · ', $reasons ) );
			}

			$when = (string) $post->post_date_gmt;

			if ( '' === $when || '0000-00-00 00:00:00' === $when ) {
				$when = gmdate( 'Y-m-d H:i:s' );
			}

			$status = strtotime( $when . ' UTC' ) > time() + 60 ? 'future' : 'publish';

			update_post_meta( $id, META_STAGE, 'approved' );
			update_post_meta( $id, META_APPROVED_BY, (int) $user->ID );
			update_post_meta( $id, META_APPROVED_AT, time() );
			delete_post_meta( $id, META_RETURN_NOTE );
			delete_post_meta( $id, META_BLOCKED );

			wp_update_post(
				array(
					'ID'          => $id,
					'post_status' => $status,
				)
			);

			log_add( 'approve', $id, 'future' === $status ? 'scheduled' : '' );
			notice( 'approved' );

			break;

		case 'return':
			$note = isset( $_GET['note'] ) ? sanitize_textarea_field( (string) wp_unslash( $_GET['note'] ) ) : '';

			if ( '' === $note ) {
				$note = desk_t( 'Kérjük, javítsd a jelzett részeket.', 'Please fix the marked parts.' );
			}

			update_post_meta( $id, META_STAGE, 'returned' );
			update_post_meta( $id, META_RETURN_NOTE, $note );
			update_post_meta( $id, META_RETURNED_AT, time() );
			delete_post_meta( $id, META_APPROVED_AT );

			wp_update_post(
				array(
					'ID'          => $id,
					'post_status' => 'draft',
				)
			);

			log_add( 'return', $id, $note );
			notice( 'returned' );

			break;

		case 'pin':
			update_post_meta( $id, LEAD_META, '1' );
			log_add( 'pin', $id );
			notice( 'pinned' );

			break;

		case 'unpin':
			delete_post_meta( $id, LEAD_META );
			log_add( 'unpin', $id );
			notice( 'unpinned' );

			break;

		default:
			notice( 'denied' );
	}
}
add_action( 'admin_post_change_review', __NAMESPACE__ . '\review_action' );

/**
 * Keep a story off the page when it fails the hard checks, and keep a writer
 * away from the publish step even when the screen is not the desk screen.
 *
 * @param array<string, mixed> $data    The story as it will be saved.
 * @param array<string, mixed> $postarr The story as it came in.
 *
 * @return array<string, mixed>
 */
function guard_publish( array $data, array $postarr ): array {
	if ( 'publish' !== ( $data['post_status'] ?? '' ) || 'post' !== ( $data['post_type'] ?? 'post' ) ) {
		return $data;
	}

	if ( ! is_user_logged_in() ) {
		return $data;
	}

	$user = wp_get_current_user();
	$id   = (int) ( $postarr['ID'] ?? 0 );

	if ( is_chief( $user ) ) {
		return $data;
	}

	if ( ! user_can( $user, 'change_approve' ) ) {
		$data['post_status'] = 'pending';

		return $data;
	}

	if ( $id > 0 ) {
		$post = get_post( $id );

		if ( $post instanceof \WP_Post ) {
			$reasons = blocked_reasons( $post );

			if ( array() !== $reasons ) {
				set_transient( 'change_blocked_' . (int) $user->ID, implode( ' · ', $reasons ), 120 );
				update_post_meta( $id, META_BLOCKED, implode( ' · ', $reasons ) );
				$data['post_status'] = 'pending';
			}
		}
	}

	return $data;
}
add_filter( 'wp_insert_post_data', __NAMESPACE__ . '\guard_publish', 20, 2 );

/**
 * The note on the desk screen when a story was stopped.
 */
function blocked_notice(): void {
	$user = wp_get_current_user();

	if ( ! $user->exists() ) {
		return;
	}

	$note = get_transient( 'change_blocked_' . (int) $user->ID );

	if ( ! is_string( $note ) || '' === $note ) {
		return;
	}

	delete_transient( 'change_blocked_' . (int) $user->ID );

	echo '<div class="notice notice-warning is-dismissible"><p>'
		. esc_html( desk_t( 'A cikk nem ment a lapba. Hiányzik: ', 'The story did not go on the page. Missing: ' ) . $note )
		. '</p></div>';
}
add_action( 'admin_notices', __NAMESPACE__ . '\blocked_notice' );

/**
 * The notes after a desk action, printed on the next screen.
 */
function action_notice(): void {
	foreach ( array( 'approved', 'returned', 'submitted', 'blocked', 'pinned', 'unpinned', 'saved', 'denied' ) as $code ) {
		$key = 'change_notice_' . $code;

		if ( ! isset( $_GET[ $key ] ) ) {
			continue;
		}

		$text = sanitize_text_field( rawurldecode( (string) wp_unslash( $_GET[ $key ] ) ) );
		$kind = 'denied' === $code || 'blocked' === $code ? 'warning' : 'success';

		echo '<div class="notice notice-' . esc_attr( $kind ) . ' is-dismissible"><p>'
			. esc_html( $text ) . '</p></div>';

		return;
	}
}
add_action( 'admin_notices', __NAMESPACE__ . '\action_notice' );

/**
 * A line in the log when a story goes on the page, whichever screen did it.
 *
 * @param string   $new   The new status.
 * @param string   $old   The old status.
 * @param \WP_Post $post  The story.
 */
function log_publish( string $new, string $old, \WP_Post $post ): void {
	if ( 'post' === $post->post_type && 'publish' === $new && 'publish' !== $old ) {
		log_add( 'publish', (int) $post->ID );
	}
}
add_action( 'transition_post_status', __NAMESPACE__ . '\log_publish', 10, 3 );

/**
 * The box on the story screen: the stage, the checks and the buttons the user
 * is allowed to press.
 *
 * @param \WP_Post $post Story.
 */
function stage_box( \WP_Post $post ): void {
	$user  = wp_get_current_user();
	$stage = stage( $post );
	$own   = (int) $post->post_author === (int) $user->ID;
	$back  = rawurlencode( get_edit_post_link( $post->ID, 'raw' ) ?? admin_url( 'edit.php' ) );

	echo '<p class="change-stage change-stage--' . esc_attr( $stage ) . '"><b>'
		. esc_html( stage_label( $stage ) ) . '</b></p>';

	$note = (string) get_post_meta( $post->ID, META_RETURN_NOTE, true );

	if ( '' !== $note && 'returned' === $stage ) {
		echo '<p class="change-return-note">' . esc_html( desk_t( 'A szerkesztő megjegyzése: ', 'The note of the editor: ' ) . $note ) . '</p>';
	}

	echo '<ul class="change-checks">';

	foreach ( checks( $post ) as $check ) {
		$mark = $check['ok'] ? '✓' : ( $check['hard'] ? '✕' : '!' );
		$class = $check['ok'] ? 'is-ok' : ( $check['hard'] ? 'is-hard' : 'is-soft' );
		echo '<li class="' . esc_attr( $class ) . '"><span>' . esc_html( $mark ) . '</span> ' . esc_html( $check['label'] ) . '</li>';
	}

	echo '</ul>';

	echo '<p class="change-actions">';

	if ( ( $own || can_approve( (int) $post->ID, $user ) ) && 'review' !== $stage && 'published' !== $stage && 'scheduled' !== $stage ) {
		echo '<a class="button" href="' . esc_url( action_url( 'submit', array( 'post' => $post->ID, 'back' => $back ) ) ) . '">'
			. esc_html( desk_t( 'Küldés jóváhagyásra', 'Send for review' ) ) . '</a> ';
	}

	if ( can_approve( (int) $post->ID, $user ) && 'published' !== $stage ) {
		echo '<a class="button button-primary" href="' . esc_url( action_url( 'approve', array( 'post' => $post->ID, 'back' => $back ) ) ) . '">'
			. esc_html( desk_t( 'Jóváhagy', 'Approve' ) ) . '</a> ';
		echo '<a class="button" href="' . esc_url( action_url( 'return', array( 'post' => $post->ID, 'back' => $back ) ) ) . '">'
			. esc_html( desk_t( 'Visszaküld', 'Return' ) ) . '</a> ';
	}

	echo '</p>';

	$approved = (int) get_post_meta( $post->ID, META_APPROVED_BY, true );

	if ( $approved > 0 ) {
		$who = get_userdata( $approved );
		echo '<p class="description">' . esc_html(
			desk_t( 'Jóváhagyta: ', 'Approved by: ' ) . ( $who instanceof \WP_User ? $who->display_name : '—' )
		) . '</p>';
	}
}

/**
 * Put the workflow box on the story screen.
 */
function add_stage_box(): void {
	add_meta_box(
		'change-stage',
		desk_t( 'A cikk állapota', 'The stage of the story' ),
		__NAMESPACE__ . '\stage_box',
		'post',
		'side',
		'high'
	);
}
add_action( 'add_meta_boxes', __NAMESPACE__ . '\add_stage_box' );
