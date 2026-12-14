<?php
/**
 * The episode type and its fields. The plugin registers the type only when no
 * theme or other plugin has done it already. A theme that carries the type
 * keeps its own copy of the data, so a site never has two owners of one type.
 *
 * @package ChangeEpisodes
 */

declare( strict_types = 1 );

namespace ChangeEpisodes;

defined( 'ABSPATH' ) || exit;

/**
 * Did this plugin make the episode type?
 */
function we_registered(): bool {
	return ! empty( $GLOBALS['change_episodes_owns'] );
}

/**
 * The episode type.
 */
function register_type(): void {
	if ( post_type_exists( TYPE ) ) {
		$GLOBALS['change_episodes_owns'] = false;

		return;
	}

	register_post_type(
		TYPE,
		array(
			'labels'          => array(
				'name'               => desk_t( 'Epizódok', 'Podcast episodes' ),
				'singular_name'      => desk_t( 'Epizód', 'Episode' ),
				'add_new'            => desk_t( 'Új epizód', 'New episode' ),
				'add_new_item'       => desk_t( 'Új epizód', 'Add an episode' ),
				'edit_item'          => desk_t( 'Epizód szerkesztése', 'Edit the episode' ),
				'new_item'           => desk_t( 'Új epizód', 'New episode' ),
				'view_item'          => desk_t( 'Epizód megtekintése', 'See the episode' ),
				'search_items'       => desk_t( 'Epizód keresése', 'Search episodes' ),
				'not_found'          => desk_t( 'Nincs epizód', 'No episode yet' ),
				'not_found_in_trash' => desk_t( 'Nincs epizód a kukában', 'No episode in the bin' ),
			),
			'description'     => desk_t( 'A lap hanganyagai.', 'The sound of the paper.' ),
			'public'          => true,
			'publicly_queryable' => true,
			'exclude_from_search' => false,
			'has_archive'     => 'podcast',
			'rewrite'         => array(
				'slug'       => 'podcast',
				'with_front' => false,
			),
			'show_ui'         => true,
			'show_in_menu'    => true,
			'show_in_rest'    => true,
			'menu_icon'       => 'dashicons-microphone',
			'menu_position'   => 27,
			'supports'        => array( 'title', 'editor', 'excerpt', 'thumbnail' ),
			'capability_type' => array( 'podcast', 'podcasts' ),
			'map_meta_cap'    => true,
		)
	);

	$GLOBALS['change_episodes_owns'] = true;
}
add_action( 'init', __NAMESPACE__ . '\\register_type', 20 );

/**
 * The box of the episode: series, length, sound, film and the cover behind the
 * player.
 *
 * @param \WP_Post $post Episode.
 */
function episode_box( \WP_Post $post ): void {
	wp_nonce_field( 'change_episode', 'change_episode_nonce' );

	$series = (string) get_post_meta( $post->ID, META_SERIES, true );
	$time   = (string) get_post_meta( $post->ID, META_TIME, true );
	$audio  = (string) get_post_meta( $post->ID, META_AUDIO, true );
	$link   = (string) get_post_meta( $post->ID, META_LINK, true );
	$behind = '1' === (string) get_post_meta( $post->ID, META_COVER, true );
	?>
	<p>
		<label for="pod_series"><b><?php echo esc_html( desk_t( 'Sorozat', 'Series' ) ); ?></b></label><br>
		<input type="text" class="widefat" id="pod_series" name="pod_series" value="<?php echo esc_attr( $series ); ?>">
	</p>
	<p style="display:flex;gap:1.5em;flex-wrap:wrap">
		<span>
			<label for="pod_duration"><b><?php echo esc_html( desk_t( 'Hossz', 'Length' ) ); ?></b></label><br>
			<input type="text" id="pod_duration" name="pod_duration" value="<?php echo esc_attr( $time ); ?>" placeholder="32:10" size="8">
		</span>
		<span>
			<label for="pod_audio"><b><?php echo esc_html( desk_t( 'Hangfájl címe', 'Sound file address' ) ); ?></b></label><br>
			<input type="url" class="widefat" id="pod_audio" name="pod_audio" value="<?php echo esc_attr( $audio ); ?>" placeholder="https://…/episode.mp3">
		</span>
	</p>
	<p>
		<label for="pod_link"><b><?php echo esc_html( desk_t( 'YouTube vagy Vimeo link', 'YouTube or Vimeo link' ) ); ?></b></label><br>
		<input type="url" class="widefat" id="pod_link" name="pod_link" value="<?php echo esc_attr( $link ); ?>" placeholder="https://www.youtube.com/watch?v=…">
	</p>
	<p>
		<label><input type="checkbox" name="pod_cover" value="1" <?php checked( $behind ); ?>>
			<?php echo esc_html( desk_t( 'A borító a lejátszó mögött, halványan', 'The cover behind the player, faint' ) ); ?></label>
	</p>
	<p class="description"><?php echo esc_html( desk_t( 'A borítóhoz állítsd be a kiemelt képet. Egy forrás elég: hangfájl vagy videó.', 'Set the featured image for the cover. One source is enough: a sound file or a video.' ) ); ?></p>
	<?php
}

/**
 * Add the box when this plugin owns the type.
 */
function add_box(): void {
	if ( ! we_registered() ) {
		return;
	}

	add_meta_box(
		'change-episode',
		desk_t( 'Az epizód', 'The episode' ),
		__NAMESPACE__ . '\\episode_box',
		TYPE,
		'normal',
		'high'
	);
}
add_action( 'add_meta_boxes', __NAMESPACE__ . '\\add_box' );

/**
 * The episode page of a theme that has no template of its own. The plugin
 * brings one, so an episode opens on any theme.
 *
 * @param string $template The template of WordPress.
 */
function episode_template( string $template ): string {
	if ( ! is_singular( TYPE ) ) {
		return $template;
	}

	$own = locate_template( array( 'single-' . TYPE . '.php', 'single.php' ) );

	if ( '' !== (string) $own ) {
		return $template;
	}

	return CHANGE_EPISODES_DIR . '/templates/single-episode.php';
}
add_filter( 'template_include', __NAMESPACE__ . '\\episode_template', 20 );

/**
 * Save the fields of an episode.
 *
 * @param int $post_id Episode.
 */
function save_episode( int $post_id ): void {
	if ( ! isset( $_POST['change_episode_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( (string) $_POST['change_episode_nonce'] ) ), 'change_episode' ) ) {
		return;
	}

	if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || ! current_user_can( 'edit_post', $post_id ) ) {
		return;
	}

	$fields = array(
		'series'   => array( META_SERIES, 'sanitize_text_field' ),
		'duration' => array( META_TIME, 'sanitize_text_field' ),
		'audio'    => array( META_AUDIO, 'esc_url_raw' ),
		'link'     => array( META_LINK, 'esc_url_raw' ),
	);

	foreach ( $fields as $field => $pair ) {
		$raw = isset( $_POST[ 'pod_' . $field ] ) ? (string) wp_unslash( $_POST[ 'pod_' . $field ] ) : '';

		update_post_meta( $post_id, $pair[0], (string) call_user_func( $pair[1], $raw ) );
	}

	update_post_meta( $post_id, META_COVER, isset( $_POST['pod_cover'] ) ? '1' : '0' );
}
add_action( 'save_post_' . TYPE, __NAMESPACE__ . '\\save_episode' );

/**
 * The rights of the episode type.
 *
 * The type has its own rights, so WordPress does not give them to the
 * administrator by itself. A desk with this plugin and no theme must still
 * add an episode, so the administrator gets the rights.
 */
function grant_caps(): void {
	if ( ! we_registered() ) {
		return;
	}

	$role = get_role( 'administrator' );

	if ( ! $role instanceof \WP_Role || $role->has_cap( 'edit_podcasts' ) ) {
		return;
	}

	foreach (
		array(
			'edit_podcast',
			'read_podcast',
			'delete_podcast',
			'edit_podcasts',
			'edit_others_podcasts',
			'publish_podcasts',
			'read_private_podcasts',
			'delete_podcasts',
			'delete_private_podcasts',
			'delete_published_podcasts',
			'delete_others_podcasts',
			'edit_private_podcasts',
			'edit_published_podcasts',
		) as $cap
	) {
		$role->add_cap( $cap );
	}
}
add_action( 'init', __NAMESPACE__ . '\\grant_caps', 21 );

/**
 * A series of the desk: every series name in use.
 *
 * @return array<int, string>
 */
function series_list(): array {
	global $wpdb;

	$names = $wpdb->get_col(
		$wpdb->prepare(
			"SELECT DISTINCT meta_value FROM {$wpdb->postmeta} WHERE meta_key = %s AND meta_value <> '' ORDER BY meta_value",
			META_SERIES
		)
	);

	return array_values( array_filter( array_map( 'strval', (array) $names ) ) );
}
