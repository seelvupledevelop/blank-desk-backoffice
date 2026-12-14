<?php
/**
 * The marks of an editor on a story: the review list, its place in that list,
 * and the lead story of a section.
 *
 * The marks are the same keys the paper theme used, so a story keeps its marks
 * when the desk takes the job. A theme only reads them, through
 * `change_review_stories()` or its own query.
 *
 * @package ChangeEditorial
 */

declare( strict_types = 1 );

namespace ChangeEditorial;

defined( 'ABSPATH' ) || exit;

/** Is the story on the review list? LEAD_META is defined in helpers.php. */
const SZEMLE_META = '_change_szemle';

/** The place of the story in the review list. 0 keeps the newest first. */
const SZEMLE_ORDER = '_change_szemle_order';

/** How many stories the list carries. */
const SZEMLE_LIMIT = 4;

/**
 * Is the story on the review list?
 *
 * @param \WP_Post $post Story.
 */
function is_szemle( \WP_Post $post ): bool {
	return '1' === (string) get_post_meta( $post->ID, SZEMLE_META, true );
}

/**
 * Is the story the lead of its section?
 *
 * @param \WP_Post $post Story.
 */
function is_lead( \WP_Post $post ): bool {
	return '1' === (string) get_post_meta( $post->ID, LEAD_META, true );
}

/**
 * The review list of the desk: the marked stories, in their order.
 *
 * @param int $limit How many.
 *
 * @return array<int, \WP_Post>
 */
function review_stories( int $limit = SZEMLE_LIMIT ): array {
	$query = new \WP_Query(
		array(
			'post_type'      => 'post',
			'post_status'    => 'publish',
			'posts_per_page' => max( 1, $limit ),
			'no_found_rows'  => true,
			'meta_key'       => SZEMLE_ORDER, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- the order of a short list.
			'orderby'        => array(
				'meta_value_num' => 'ASC',
				'date'           => 'DESC',
			),
			'meta_query'     => array(
				array(
					'key'   => SZEMLE_META,
					'value' => '1',
				),
			),
		)
	);

	return array_values( array_filter( $query->posts, static fn ( $post ): bool => $post instanceof \WP_Post ) );
}

/**
 * The lead story of a section, or the newest story of the section when no
 * story carries the mark.
 *
 * @param int $term_id Section id.
 */
function section_lead( int $term_id ): ?\WP_Post {
	$marked = new \WP_Query(
		array(
			'post_type'      => 'post',
			'post_status'    => 'publish',
			'posts_per_page' => 1,
			'no_found_rows'  => true,
			'cat'            => $term_id,
			'meta_query'     => array(
				array(
					'key'   => LEAD_META,
					'value' => '1',
				),
			),
		)
	);

	if ( isset( $marked->posts[0] ) && $marked->posts[0] instanceof \WP_Post ) {
		return $marked->posts[0];
	}

	$newest = new \WP_Query(
		array(
			'post_type'      => 'post',
			'post_status'    => 'publish',
			'posts_per_page' => 1,
			'no_found_rows'  => true,
			'cat'            => (int) $term_id,
		)
	);

	return isset( $newest->posts[0] ) && $newest->posts[0] instanceof \WP_Post ? $newest->posts[0] : null;
}

/**
 * The box of the marks, on the story screen.
 *
 * @param \WP_Post $post Story.
 */
function marks_box( \WP_Post $post ): void {
	wp_nonce_field( 'change_marks', 'change_marks_nonce' );

	$szemle = is_szemle( $post ) ? '1' : '0';
	$order  = (int) get_post_meta( $post->ID, SZEMLE_ORDER, true );
	$lead   = is_lead( $post ) ? '1' : '0';
	?>
	<p>
		<label><input type="checkbox" name="change_szemle" value="1" <?php checked( $szemle, '1' ); ?>>
			<?php echo esc_html( desk_t( 'Bekerül a Szemlébe', 'Put this story in the review list' ) ); ?></label>
	</p>
	<p>
		<label for="change_szemle_order"><b><?php echo esc_html( desk_t( 'Helye a Szemlében', 'Place in the review list' ) ); ?></b></label><br>
		<input type="number" min="0" step="1" id="change_szemle_order" name="change_szemle_order" value="<?php echo esc_attr( (string) $order ); ?>" size="4">
		<span class="description"><?php echo esc_html( desk_t( '1 kerül előre. A 0 a legújabbat hozza előre.', '1 comes first. 0 keeps the newest first.' ) ); ?></span>
	</p>
	<p>
		<label><input type="checkbox" name="change_lead" value="1" <?php checked( $lead, '1' ); ?>>
			<?php echo esc_html( desk_t( 'A rovata kiemelt cikke', 'Lead story of its section' ) ); ?></label>
	</p>
	<?php
}

/**
 * Put the box on the story screen. A paper theme that carries its own box owns
 * the marks, so the screen never shows the same box twice.
 */
function marks_box_add(): void {
	if ( function_exists( '\ChangePaper\is_szemle' ) ) {
		return;
	}

	add_meta_box(
		'change-marks',
		desk_t( 'Szemle (Review)', 'Szemle (Review)' ),
		__NAMESPACE__ . '\\marks_box',
		'post',
		'side',
		'high'
	);
}
add_action( 'add_meta_boxes', __NAMESPACE__ . '\\marks_box_add' );

/**
 * Save the marks.
 *
 * @param int $post_id Story.
 */
function save_marks( int $post_id ): void {
	if ( ! isset( $_POST['change_marks_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( (string) $_POST['change_marks_nonce'] ) ), 'change_marks' ) ) {
		return;
	}

	if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || ! current_user_can( 'edit_post', $post_id ) ) {
		return;
	}

	update_post_meta( $post_id, SZEMLE_META, isset( $_POST['change_szemle'] ) ? '1' : '0' );
	update_post_meta( $post_id, SZEMLE_ORDER, isset( $_POST['change_szemle_order'] ) ? max( 0, (int) $_POST['change_szemle_order'] ) : 0 );
	update_post_meta( $post_id, LEAD_META, isset( $_POST['change_lead'] ) ? '1' : '0' );
}
add_action( 'save_post_post', __NAMESPACE__ . '\\save_marks' );
