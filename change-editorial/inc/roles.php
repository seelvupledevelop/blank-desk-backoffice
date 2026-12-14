<?php
/**
 * The desk of the paper: roles, the safety rules and the helpers the other
 * desk files use.
 *
 * A story is approved by the editor of its writer, or by an editor of its
 * section, or by the chief editor. That rule lives here, on the server, not in
 * a button.
 *
 * @package ChangePaper
 */

declare( strict_types = 1 );

namespace ChangeEditorial;

defined( 'ABSPATH' ) || exit;

const ROLE_WRITER  = 'change_writer';
const ROLE_EDITOR  = 'change_editor';
const ROLE_CHIEF   = 'change_chief';
const ROLE_PHOTO   = 'change_photo';
const ROLE_PODCAST = 'change_pod';
const ROLE_ADS     = 'change_ads';

/** User meta: the editor of a writer. */
const META_EDITOR = '_change_editor';

/** User meta: the section slugs of an editor. */
const META_SECTIONS = '_change_sections';

/** Story meta: the stage of the story in the desk. */
const META_STAGE = '_change_stage';

const META_APPROVED_BY = '_change_approved_by';
const META_APPROVED_AT = '_change_approved_at';
const META_RETURN_NOTE = '_change_return_note';
const META_RETURNED_AT = '_change_returned_at';
const META_BLOCKED     = '_change_blocked';

/** Story meta: the picture of the story. */
const META_PHOTO = '_change_image';

/** The work log of the desk. It is the option the rest of the paper reads. */
const LOG_OPTION = 'cikk_log';

/** The front page plan of the desk. */
const PLAN_OPTION = 'change_front_plan';

/**
 * A word of the desk: Hungarian on the Hungarian paper, English on the others.
 *
 * @param string $hu Hungarian word.
 * @param string $en English word.
 */
function desk_t( string $hu, string $en ): string {
	return function_exists( __NAMESPACE__ . '\is_english' ) && is_english( paper() ) ? $en : $hu;
}

/**
 * The roles of the paper and their rights.
 *
 * @return array<string, array{name: string, caps: array<string, bool>}>
 */
function role_table(): array {
	$read = array( 'read' => true );

	return array(
		ROLE_WRITER  => array(
			'name' => desk_t( 'Író', 'Writer' ),
			'caps' => $read + array(
				'edit_posts'   => true,
				'delete_posts' => true,
				'upload_files' => true,
				'change_write' => true,
			),
		),
		ROLE_EDITOR  => array(
			'name' => desk_t( 'Rovatszerkesztő', 'Section editor' ),
			'caps' => $read + array(
				'edit_posts'           => true,
				'edit_others_posts'    => true,
				'edit_published_posts' => true,
				'edit_private_posts'   => true,
				'delete_posts'         => true,
				'delete_others_posts'  => true,
				'delete_published_posts' => true,
				'publish_posts'        => true,
				'upload_files'         => true,
				'read_private_posts'   => true,
				'change_write'         => true,
				'change_approve'       => true,
			),
		),
		ROLE_CHIEF   => array(
			'name' => desk_t( 'Főszerkesztő', 'Chief editor' ),
			'caps' => $read + array(
				'edit_posts'             => true,
				'edit_others_posts'      => true,
				'edit_published_posts'   => true,
				'edit_private_posts'     => true,
				'delete_posts'           => true,
				'delete_others_posts'    => true,
				'delete_published_posts' => true,
				'delete_private_posts'   => true,
				'publish_posts'          => true,
				'upload_files'           => true,
				'read_private_posts'     => true,
				'moderate_comments'      => true,
				'change_write'           => true,
				'change_approve'         => true,
				'change_plan'            => true,
				'change_team'            => true,
				'change_settings'        => true,
			),
		),
		ROLE_PHOTO   => array(
			'name' => desk_t( 'Fotós', 'Photo editor' ),
			'caps' => $read + array(
				'upload_files'          => true,
				'edit_posts'            => true,
				'delete_posts'          => true,
				'change_media'          => true,
			),
		),
		ROLE_PODCAST => array(
			'name' => desk_t( 'Podcast készítő', 'Podcast producer' ),
			'caps' => $read + array(
				'upload_files'            => true,
				'edit_podcasts'           => true,
				'edit_others_podcasts'    => true,
				'publish_podcasts'        => true,
				'delete_podcasts'         => true,
				'edit_podcast'            => true,
				'edit_others_podcast'     => true,
				'edit_published_podcast'  => true,
				'publish_podcast'         => true,
				'delete_podcast'          => true,
				'delete_published_podcast' => true,
				'read_private_podcast'    => true,
				'change_podcast'          => true,
			),
		),
		ROLE_ADS     => array(
			'name' => desk_t( 'Hirdetéskezelő', 'Ad manager' ),
			'caps' => $read + array(
				'upload_files'        => true,
				'edit_ads'            => true,
				'edit_others_ads'     => true,
				'publish_ads'         => true,
				'delete_ads'          => true,
				'edit_ad'             => true,
				'edit_others_ad'      => true,
				'edit_published_ad'   => true,
				'publish_ad'          => true,
				'delete_ad'           => true,
				'delete_published_ad' => true,
				'read_private_ad'     => true,
				'change_ads'          => true,
			),
		),
	);
}

/**
 * Make the roles on first run. It only adds, it never takes a right away.
 */
function install_roles(): void {
	foreach ( role_table() as $slug => $spec ) {
		$role = get_role( $slug );

		if ( null === $role ) {
			add_role( $slug, $spec['name'], $spec['caps'] );
			continue;
		}

		foreach ( $spec['caps'] as $cap => $on ) {
			$role->add_cap( $cap, (bool) $on );
		}
	}

	/* The episode and advert types carry their own rights; every one of them
	 * goes to the roles that work with them. */
	foreach ( array( ROLE_PODCAST => PODCAST_TYPE, ROLE_ADS => AD_TYPE ) as $role_slug => $type ) {
		$role = get_role( $role_slug );
		$type_object = get_post_type_object( $type );

		if ( null === $role || ! $type_object instanceof \WP_Post_Type ) {
			continue;
		}

		foreach ( (array) $type_object->cap as $cap ) {
			$role->add_cap( (string) $cap );
		}
	}

	/* The writer never publishes and never writes raw HTML, whatever the
	 * stored role says. */
	$writer = get_role( ROLE_WRITER );

	if ( null !== $writer ) {
		$writer->remove_cap( 'publish_posts' );
		$writer->remove_cap( 'publish_pages' );
		$writer->remove_cap( 'unfiltered_html' );
	}

	/* The administrator owns every right of the desk. */
	$admin = get_role( 'administrator' );

	if ( null !== $admin ) {
		$caps = array( 'change_write', 'change_approve', 'change_plan', 'change_team', 'change_settings',
			'change_media', 'change_podcast', 'change_ads' );

		foreach ( array( PODCAST_TYPE, AD_TYPE ) as $type ) {
			$type_object = get_post_type_object( $type );

			if ( $type_object instanceof \WP_Post_Type ) {
				foreach ( (array) $type_object->cap as $cap ) {
					$caps[] = (string) $cap;
				}
			}
		}

		foreach ( array_unique( $caps ) as $cap ) {
			$admin->add_cap( $cap );
		}
	}
}

/**
 * The administrator and the chief editor.
 *
 * @param \WP_User|null $user A user, or the current user.
 */
function is_chief( ?\WP_User $user = null ): bool {
	$user = $user instanceof \WP_User ? $user : wp_get_current_user();

	if ( ! $user->exists() ) {
		return false;
	}

	return in_array( 'administrator', (array) $user->roles, true )
		|| in_array( ROLE_CHIEF, (array) $user->roles, true );
}

/**
 * The section slugs of an editor.
 *
 * @param int $user_id User.
 *
 * @return array<int, string>
 */
function user_sections( int $user_id ): array {
	$slugs = get_user_meta( $user_id, META_SECTIONS, true );

	if ( ! is_array( $slugs ) ) {
		return array();
	}

	return array_values( array_filter( array_map( 'strval', $slugs ) ) );
}

/**
 * The editor of a writer, 0 when the writer has none.
 *
 * @param int $user_id Writer.
 */
function editor_of( int $user_id ): int {
	return (int) get_user_meta( $user_id, META_EDITOR, true );
}

/**
 * The writers under one editor.
 *
 * @param int $editor_id Editor.
 *
 * @return array<int, int>
 */
function writers_of( int $editor_id ): array {
	$users = get_users(
		array(
			'meta_key'   => META_EDITOR,
			'meta_value' => (string) $editor_id,
			'fields'     => 'ID',
		)
	);

	return array_map( 'intval', (array) $users );
}

/**
 * The users who can approve a story.
 *
 * @return array<int, \WP_User>
 */
function approvers(): array {
	return get_users(
		array(
			'role__in' => array( ROLE_EDITOR, ROLE_CHIEF, 'administrator' ),
			'orderby'  => 'display_name',
		)
	);
}

/**
 * Is this story inside the review scope of this user?
 *
 * @param \WP_Post $post Story.
 * @param \WP_User $user User.
 */
function approval_scope( \WP_Post $post, \WP_User $user ): bool {
	if ( is_chief( $user ) ) {
		return true;
	}

	if ( ! user_can( $user, 'change_approve' ) ) {
		return false;
	}

	if ( (int) $post->post_author === (int) $user->ID ) {
		return true;
	}

	if ( editor_of( (int) $post->post_author ) === (int) $user->ID ) {
		return true;
	}

	$term = first_topic( $post );

	if ( ! $term instanceof \WP_Term ) {
		return false;
	}

	return in_array( $term->slug, user_sections( (int) $user->ID ), true );
}

/**
 * Can this user approve this story? The one rule of the desk.
 *
 * @param int           $post_id Story.
 * @param \WP_User|null $user    A user, or the current user.
 */
function can_approve( int $post_id, ?\WP_User $user = null ): bool {
	/* One rule, one name: every button and every gate of the desk asks the
	 * function the desk of the paper uses everywhere. */
	if ( function_exists( 'change_can_approve' ) ) {
		return change_can_approve( $post_id, $user );
	}

	$post = get_post( $post_id );
	$user = $user instanceof \WP_User ? $user : wp_get_current_user();

	if ( ! $post instanceof \WP_Post || ! $user->exists() ) {
		return false;
	}

	if ( ! user_can( $user, 'change_approve' ) ) {
		return false;
	}

	return approval_scope( $post, $user );
}

/**
 * The one rule of the desk, enforced on the server: a writer never publishes,
 * an editor only inside their own scope.
 *
 * @param array<int, string> $caps    The rights WordPress would give.
 * @param string             $cap     The right asked for.
 * @param int                $user_id The user.
 * @param array<int, mixed>  $args    The arguments of the check.
 *
 * @return array<int, string>
 */
function map_caps( array $caps, string $cap, int $user_id, array $args ): array {
	$user = get_userdata( $user_id );

	if ( ! $user instanceof \WP_User || is_chief( $user ) ) {
		return $caps;
	}

	if ( ! in_array( $cap, array( 'edit_post', 'delete_post', 'publish_post' ), true ) ) {
		return $caps;
	}

	$id   = isset( $args[0] ) ? (int) $args[0] : 0;
	$post = $id > 0 ? get_post( $id ) : null;

	if ( ! $post instanceof \WP_Post ) {
		return $caps;
	}

	$own = (int) $post->post_author === $user_id;

	if ( $own ) {
		/* A writer may send a story for review, not put it on the page. */
		if ( 'publish_post' === $cap && ! user_can( $user, 'change_approve' ) && 'publish' !== $post->post_status ) {
			return array( 'do_not_allow' );
		}

		return $caps;
	}

	if ( user_can( $user, 'change_approve' ) && approval_scope( $post, $user ) ) {
		return $caps;
	}

	return array( 'do_not_allow' );
}
add_filter( 'map_meta_cap', __NAMESPACE__ . '\map_caps', 10, 4 );

/**
 * One line in the log of the desk. The log keeps the last 200 lines and an
 * editor cannot erase it.
 *
 * @param string $action  What happened.
 * @param int    $post_id The story, 0 when it is not about a story.
 * @param string $note    A short note.
 */
function log_add( string $action, int $post_id = 0, string $note = '' ): void {
	$log = get_option( LOG_OPTION, array() );

	if ( ! is_array( $log ) ) {
		$log = array();
	}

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

	update_option( LOG_OPTION, array_slice( $log, 0, 200 ), false );
}

/**
 * The link of a desk action, with its nonce.
 *
 * @param string               $do      The action.
 * @param array<string, mixed> $args    More arguments.
 */
function action_url( string $do, array $args = array() ): string {
	$args = array_merge( array( 'action' => 'change_review', 'do' => $do ), $args );

	return wp_nonce_url( add_query_arg( $args, admin_url( 'admin-post.php' ) ), 'change_review' );
}

/**
 * The editor field and the section fields on the user screen.
 *
 * @param \WP_User $user The user on the screen.
 */
function user_fields( \WP_User $user ): void {
	if ( ! current_user_can( 'edit_user', $user->ID ) ) {
		return;
	}

	$editor   = editor_of( (int) $user->ID );
	$sections = user_sections( (int) $user->ID );
	$terms    = get_categories( array( 'hide_empty' => false ) );

	wp_nonce_field( 'change_user_fields', 'change_user_nonce' );
	?>
	<h2><?php echo esc_html( desk_t( 'A lap szerkesztősége', 'The desk of the paper' ) ); ?></h2>
	<table class="form-table" role="presentation">
		<tr>
			<th><label for="change_editor"><?php echo esc_html( desk_t( 'Szerkesztője', 'Their editor' ) ); ?></label></th>
			<td>
				<select name="change_editor" id="change_editor">
					<option value="0"><?php echo esc_html( desk_t( '— nincs —', '— none —' ) ); ?></option>
					<?php foreach ( approvers() as $one ) : ?>
						<option value="<?php echo esc_attr( (string) $one->ID ); ?>" <?php selected( $editor, (int) $one->ID ); ?>>
							<?php echo esc_html( $one->display_name ); ?>
						</option>
					<?php endforeach; ?>
				</select>
				<p class="description"><?php echo esc_html( desk_t( 'Ez a szerkesztő hagyja jóvá az író cikkeit.', 'This editor approves the stories of the writer.' ) ); ?></p>
			</td>
		</tr>
		<tr>
			<th><?php echo esc_html( desk_t( 'Rovatai', 'Their sections' ) ); ?></th>
			<td>
				<?php foreach ( $terms as $term ) : ?>
					<?php if ( 'uncategorized' === $term->slug ) : ?>
						<?php continue; ?>
					<?php endif; ?>
					<label style="display:inline-block;min-width:180px">
						<input type="checkbox" name="change_sections[]" value="<?php echo esc_attr( $term->slug ); ?>"
							<?php checked( in_array( $term->slug, $sections, true ) ); ?>>
						<?php echo esc_html( $term->name ); ?>
					</label>
				<?php endforeach; ?>
				<p class="description"><?php echo esc_html( desk_t( 'A szerkesztő ezeknek a rovatoknak a cikkeit is jóváhagyhatja.', 'The editor can also approve the stories of these sections.' ) ); ?></p>
			</td>
		</tr>
	</table>
	<?php
}
add_action( 'show_user_profile', __NAMESPACE__ . '\user_fields' );
add_action( 'edit_user_profile', __NAMESPACE__ . '\user_fields' );

/**
 * Save the desk fields of a user.
 *
 * @param int $user_id The user.
 */
function save_user_fields( int $user_id ): void {
	if ( ! current_user_can( 'edit_user', $user_id ) ) {
		return;
	}

	if ( ! isset( $_POST['change_user_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( (string) $_POST['change_user_nonce'] ) ), 'change_user_fields' ) ) {
		return;
	}

	$editor = isset( $_POST['change_editor'] ) ? (int) $_POST['change_editor'] : 0;
	update_user_meta( $user_id, META_EDITOR, $editor );

	$sections = array();

	if ( isset( $_POST['change_sections'] ) && is_array( $_POST['change_sections'] ) ) {
		foreach ( (array) wp_unslash( $_POST['change_sections'] ) as $slug ) {
			$sections[] = sanitize_title( (string) $slug );
		}
	}

	update_user_meta( $user_id, META_SECTIONS, array_values( array_unique( $sections ) ) );
}
add_action( 'personal_options_update', __NAMESPACE__ . '\save_user_fields' );
add_action( 'edit_user_profile_update', __NAMESPACE__ . '\save_user_fields' );

/**
 * The role of a user, in a word of the desk.
 *
 * @param \WP_User $user User.
 */
function role_label( \WP_User $user ): string {
	$table = role_table();

	foreach ( array_keys( $table ) as $slug ) {
		if ( in_array( $slug, (array) $user->roles, true ) ) {
			return (string) $table[ $slug ]['name'];
		}
	}

	return in_array( 'administrator', (array) $user->roles, true ) ? desk_t( 'Adminisztrátor', 'Administrator' ) : '—';
}

/**
 * The users of the desk.
 *
 * @return array<int, \WP_User>
 */
function desk_users(): array {
	return get_users(
		array(
			'role__in' => array( ROLE_WRITER, ROLE_EDITOR, ROLE_CHIEF, ROLE_PHOTO, ROLE_PODCAST, ROLE_ADS ),
			'orderby'  => 'display_name',
		)
	);
}
