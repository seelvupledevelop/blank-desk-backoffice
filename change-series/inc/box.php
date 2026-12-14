<?php
/**
 * The place of a story in its series, and the box under the story.
 *
 * The series itself comes from the Series box of WordPress, which sits on the
 * story screen with this taxonomy. This file adds the place and prints the box
 * on any theme.
 *
 * @package ChangeSeries
 */

declare( strict_types = 1 );

namespace ChangeSeries;

defined( 'ABSPATH' ) || exit;

/**
 * The place of the story in its series.
 */
function add_place_box(): void {
	add_meta_box(
		'change-series-place',
		desk_t( 'Hely a sorozatban', 'Place in the series' ),
		__NAMESPACE__ . '\\place_box',
		'post',
		'side',
		'default'
	);
}
add_action( 'add_meta_boxes', __NAMESPACE__ . '\\add_place_box' );

/**
 * The box of the place.
 *
 * @param \WP_Post $post Story.
 */
function place_box( \WP_Post $post ): void {
	wp_nonce_field( 'change_series_place', 'change_series_place_nonce' );

	$place  = (int) get_post_meta( (int) $post->ID, META_PART, true );
	$fields = fields( $post );
	?>
	<p>
		<label for="change_series_part"><b><?php echo esc_html( desk_t( 'Hely', 'Place' ) ); ?></b></label>
		<input type="number" min="0" step="1" id="change_series_part" name="change_series_part" value="<?php echo esc_attr( (string) $place ); ?>" class="small-text">
	</p>
	<p class="description">
		<?php echo esc_html( desk_t( 'A kisebb hely előbb jön. 0: a számozott részek után, a dátum szerint. Az olvasó a lista helyét látja.', 'A smaller place comes first. 0: after the numbered parts, by the date. The reader sees the place in the list.' ) ); ?>
	</p>
	<?php if ( ! empty( $fields['has'] ) ) : ?>
		<p class="description">
			<?php
			echo esc_html(
				(int) $fields['part'] > 0
					? sprintf( desk_t( 'Most: %1$d / %2$d rész.', 'Now: part %1$d of %2$d.' ), (int) $fields['part'], (int) $fields['count'] )
					: sprintf( desk_t( 'A sorozat: %s.', 'The series: %s.' ), (string) $fields['name'] )
			);
			?>
		</p>
	<?php endif; ?>
	<?php
}

/**
 * Save the place.
 *
 * @param int $post_id Story.
 */
function save_place( int $post_id ): void {
	if ( ! isset( $_POST['change_series_place_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( (string) $_POST['change_series_place_nonce'] ) ), 'change_series_place' ) ) {
		return;
	}

	if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || ! current_user_can( 'edit_post', $post_id ) ) {
		return;
	}

	$place = isset( $_POST['change_series_part'] ) ? max( 0, (int) $_POST['change_series_part'] ) : 0;

	update_post_meta( $post_id, META_PART, $place );
}
add_action( 'save_post_post', __NAMESPACE__ . '\\save_place' );

/**
 * The box under the story of the page, on any theme.
 *
 * @param string $content The text of the story.
 */
function content_box( string $content ): string {
	if ( is_admin() || is_feed() || ! is_singular( 'post' ) || ! in_the_loop() || ! is_main_query() ) {
		return $content;
	}

	/* A writer who put the shortcode in the story keeps one box only. */
	if ( ! empty( $GLOBALS['change_series_box_shown'] ) ) {
		return $content;
	}

	$settings = settings();

	if ( 'off' === $settings['box'] ) {
		return $content;
	}

	$box = box_html(
		get_post(),
		array(
			'design' => (string) $settings['design'],
			'limit'  => 50,
		)
	);

	if ( '' === $box ) {
		return $content;
	}

	$GLOBALS['change_series_box_shown'] = true;

	return 'before' === $settings['box'] ? $box . $content : $content . $box;
}
add_filter( 'the_content', __NAMESPACE__ . '\\content_box', 30 );
