<?php
/**
 * The rule of the desk, in one place, and the gates that enforce it on every
 * road a story can be put on the page.
 *
 * The theme keeps its own helpers in inc/roles.php (is_chief, editor_of,
 * user_sections, first_topic). This file gives the rule the name the desk of
 * the paper uses everywhere, `change_can_approve()`, and runs it on the REST
 * save, on Quick Edit, on a direct update and on XML-RPC.
 *
 * This file is in the global namespace on purpose: the function keeps its
 * plain name, and the namespaced code of the theme finds it.
 *
 * @package ChangePaper
 */

declare( strict_types = 1 );

defined( 'ABSPATH' ) || exit;

if ( ! function_exists( 'change_can_approve' ) ) {
	/**
	 * Can this user approve this story?
	 *
	 * True only when the user has the approve right AND the user is
	 *  - the chief editor or an administrator, or
	 *  - the editor of the author (the Szerkesztője field of the author), or
	 *  - an editor of the section of the story.
	 *
	 * @param WP_Post|int  $post Story, or its ID.
	 * @param WP_User|null $user A user, or the current user.
	 */
	function change_can_approve( $post, ?WP_User $user = null ): bool {
		$post = $post instanceof WP_Post ? $post : ( is_numeric( $post ) ? get_post( (int) $post ) : null );
		$user = $user instanceof WP_User ? $user : wp_get_current_user();

		if ( ! $post instanceof WP_Post || ! $user->exists() ) {
			return false;
		}

		/* The first condition: the approve right. A writer never has it. */
		if ( ! user_can( $user, 'change_approve' ) ) {
			return false;
		}

		/* Chief editor and administrator approve everything. */
		if ( function_exists( '\ChangeEditorial\is_chief' ) && \ChangeEditorial\is_chief( $user ) ) {
			return true;
		}

		/* The author of the story is one of the writers of this user. */
		$editor = (int) get_user_meta( (int) $post->post_author, '_change_editor', true );

		if ( $editor > 0 && $editor === (int) $user->ID ) {
			return true;
		}

		/* The section of the story is one of the sections of this user. */
		$sections = function_exists( '\ChangeEditorial\user_sections' )
			? \ChangeEditorial\user_sections( (int) $user->ID )
			: (array) get_user_meta( (int) $user->ID, '_change_sections', true );

		$slug = '';

		foreach ( (array) get_the_category( $post->ID ) as $term ) {
			if ( $term instanceof WP_Term && 'uncategorized' !== $term->slug ) {
				$slug = (string) $term->slug;
				break;
			}
		}

		return '' !== $slug && in_array( $slug, array_map( 'strval', $sections ), true );
	}
}

/**
 * A writer never keeps the publish right and the raw HTML right.
 *
 * @param array<string, bool> $allcaps Rights of the user.
 * @param array<int, string>  $caps    Rights asked for.
 * @param array<int, mixed>   $args    Arguments of the check.
 * @param WP_User             $user    The user.
 *
 * @return array<string, bool>
 */
function change_writer_rights( array $allcaps, $caps, $args, $user ): array {
	if ( ! $user instanceof WP_User ) {
		return $allcaps;
	}

	if ( ! in_array( 'change_writer', (array) $user->roles, true ) ) {
		return $allcaps;
	}

	unset( $allcaps['publish_posts'], $allcaps['publish_pages'], $allcaps['unfiltered_html'] );

	return $allcaps;
}
add_filter( 'user_has_cap', 'change_writer_rights', 10, 4 );

/**
 * Why a publish was refused, in the words of the paper.
 */
function change_refusal_text(): string {
	$hu = 'Ezt a cikket nem teheted ki: nincs jóváhagyásod rá.';
	$en = 'You may not publish this story: it is outside your writers and sections.';

	return function_exists( '\ChangeEditorial\desk_t' ) ? \ChangeEditorial\desk_t( $hu, $en ) : $hu;
}

/**
 * The rule on the REST save: the block editor and every REST client end here.
 *
 * @param object $prepared Post, before the save.
 * @param mixed  $request  The request.
 *
 * @return object|WP_Error
 */
function change_rest_gate( $prepared, $request ) {
	if ( ! is_object( $prepared ) || ! isset( $prepared->post_type ) || 'post' !== $prepared->post_type ) {
		return $prepared;
	}

	$status = isset( $prepared->post_status ) ? (string) $prepared->post_status : '';

	if ( ! in_array( $status, array( 'publish', 'future' ), true ) ) {
		return $prepared;
	}

	$id   = isset( $prepared->ID ) ? (int) $prepared->ID : 0;
	$user = wp_get_current_user();

	if ( $id > 0 && change_can_approve( $id, $user ) ) {
		return $prepared;
	}

	if ( 0 === $id ) {
		/* A new story has no section yet: the author decides, and the gate of
		 * a writer is the publish right it does not have. */
		$author = isset( $prepared->post_author ) ? (int) $prepared->post_author : (int) $user->ID;
		$probe  = new WP_Post( (object) array( 'ID' => 0, 'post_author' => $author ) );

		if ( change_can_approve( $probe, $user ) ) {
			return $prepared;
		}
	}

	return new WP_Error(
		'change_approval_required',
		change_refusal_text(),
		array( 'status' => 403 )
	);
}
add_filter( 'rest_pre_insert_post', 'change_rest_gate', 10, 2 );

/**
 * The rule on every other save: Quick Edit, XML-RPC, a direct update. A story
 * that may not be published keeps the status it had.
 *
 * @param array<string, mixed> $data    The story, before the save.
 * @param array<string, mixed> $postarr The story, as given.
 *
 * @return array<string, mixed>
 */
function change_save_gate( array $data, array $postarr ): array {
	if ( ! isset( $data['post_type'] ) || 'post' !== $data['post_type'] ) {
		return $data;
	}

	$status = isset( $data['post_status'] ) ? (string) $data['post_status'] : '';

	if ( ! in_array( $status, array( 'publish', 'future' ), true ) || ! is_user_logged_in() ) {
		return $data;
	}

	$user = wp_get_current_user();

	if ( ! $user->exists() ) {
		return $data;
	}

	$id = (int) ( $postarr['ID'] ?? 0 );

	if ( $id > 0 && change_can_approve( $id, $user ) ) {
		return $data;
	}

	$old = $id > 0 ? (string) get_post_status( $id ) : 'draft';

	if ( '' === $old || in_array( $old, array( 'publish', 'future' ), true ) ) {
		$old = 'draft';
	}

	$data['post_status'] = $old;

	return $data;
}
add_filter( 'wp_insert_post_data', 'change_save_gate', 10, 2 );

/**
 * The refusal after a save: a story asked for as published, and still not
 * published, is a refusal the caller must see.
 *
 * WordPress saves the story and quietly keeps its old status when a publish is
 * not allowed, so a client would read "true" for a story that never went out.
 *
 * @param mixed             $result What the method of the server answered.
 * @param array<int, mixed> $args   The arguments of the call.
 *
 * @return mixed
 */
function change_xmlrpc_after( $result, $args ) {
	if ( $result instanceof IXR_Error || ! is_array( $args ) ) {
		return $result;
	}

	$post_id = isset( $args[3] ) ? (int) $args[3] : 0;
	$fields  = isset( $args[4] ) && is_array( $args[4] ) ? $args[4] : array();
	$status  = isset( $fields['post_status'] ) ? (string) $fields['post_status'] : '';

	if ( $post_id <= 0 || ! in_array( $status, array( 'publish', 'future' ), true ) ) {
		return $result;
	}

	$now = (string) get_post_status( $post_id );

	if ( 'publish' === $now || 'future' === $now ) {
		return $result;
	}

	return new IXR_Error( 403, change_refusal_text() );
}

/**
 * The edit methods of XML-RPC, with the refusal in front of them.
 *
 * WordPress 7.2 stores a method as a string such as `this:wp_editPost`, and an
 * older WordPress stores it as an array. Both forms are wrapped here.
 *
 * @param array<int, mixed> $args The arguments of the call.
 *
 * @return mixed
 */
function change_xmlrpc_wp_editPost( $args ) {
	global $wp_xmlrpc_server;

	if ( ! is_object( $wp_xmlrpc_server ) || ! method_exists( $wp_xmlrpc_server, 'wp_editPost' ) ) {
		return new IXR_Error( -32601, 'server error. requested method does not exist.' );
	}

	return change_xmlrpc_after( $wp_xmlrpc_server->wp_editPost( $args ), $args );
}

/**
 * The metaWeblog edit method, with the refusal in front of it.
 *
 * @param array<int, mixed> $args The arguments of the call.
 *
 * @return mixed
 */
function change_xmlrpc_mw_editPost( $args ) {
	global $wp_xmlrpc_server;

	if ( ! is_object( $wp_xmlrpc_server ) || ! method_exists( $wp_xmlrpc_server, 'mw_editPost' ) ) {
		return new IXR_Error( -32601, 'server error. requested method does not exist.' );
	}

	return change_xmlrpc_after( $wp_xmlrpc_server->mw_editPost( $args ), $args );
}

/**
 * Wrap the edit methods of XML-RPC with the refusal.
 *
 * @param array<string, mixed> $methods The methods of the server.
 *
 * @return array<string, mixed>
 */
function change_xmlrpc_methods( array $methods ): array {
	$map = array(
		'wp.editPost'        => array( 'wp_editPost', 'change_xmlrpc_wp_editPost' ),
		'metaWeblog.editPost' => array( 'mw_editPost', 'change_xmlrpc_mw_editPost' ),
	);

	foreach ( $map as $name => $pair ) {
		if ( ! isset( $methods[ $name ] ) ) {
			continue;
		}

		if ( is_array( $methods[ $name ] ) ) {
			$original = $methods[ $name ];

			$methods[ $name ] = static function ( $args ) use ( $original ) {
				$result = call_user_func( $original, $args );

				return change_xmlrpc_after( $result, $args );
			};

			continue;
		}

		/* A function name: the server calls it with the arguments of the call. */
		$methods[ $name ] = $pair[1];
	}

	return $methods;
}
add_filter( 'xmlrpc_methods', 'change_xmlrpc_methods' );

/**
 * The log of the desk lives in the option the rest of the paper reads.
 *
 * The theme wrote it to `change_log`; the desk of the paper and every screen
 * of this theme now use `cikk_log`. The old lines move once.
 */
function change_migrate_log(): void {
	if ( ! is_array( get_option( 'cikk_log' ) ) || array() === get_option( 'cikk_log' ) ) {
		$old = get_option( 'change_log' );

		if ( is_array( $old ) && array() !== $old ) {
			update_option( 'cikk_log', $old, false );
		}
	}
}
add_action( 'admin_init', 'change_migrate_log' );
