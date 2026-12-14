<?php
/**
 * A series is a taxonomy of the stories, and every story has a place in it.
 *
 * A series holds an issue of the paper, a set of lessons, or the chapters of
 * one story. The place of a story sets the reading order. The reader sees the
 * place in the list, so the numbers always run 1 to the end.
 *
 * @package ChangeSeries
 */

declare( strict_types = 1 );

namespace ChangeSeries;

defined( 'ABSPATH' ) || exit;

const TAX        = 'change_series';
const META_PART  = '_change_series_part';
const META_COVER = '_change_series_cover';
const META_ORDER = '_change_series_order';

/**
 * The series taxonomy of the stories.
 */
function register_taxonomy_series(): void {
	if ( taxonomy_exists( TAX ) ) {
		return;
	}

	register_taxonomy(
		TAX,
		array( 'post' ),
		array(
			'labels'             => array(
				'name'              => desk_t( 'Sorozatok', 'Series' ),
				'singular_name'     => desk_t( 'Sorozat', 'Series' ),
				'menu_name'         => desk_t( 'Sorozatok', 'Series' ),
				'all_items'         => desk_t( 'Minden sorozat', 'All series' ),
				'add_new_item'      => desk_t( 'Új sorozat', 'Add a series' ),
				'edit_item'         => desk_t( 'Sorozat szerkesztése', 'Edit the series' ),
				'update_item'       => desk_t( 'Sorozat mentése', 'Save the series' ),
				'search_items'      => desk_t( 'Sorozat keresése', 'Search series' ),
				'not_found'         => desk_t( 'Nincs sorozat', 'No series yet' ),
				'back_to_items'     => desk_t( 'Vissza a sorozatokhoz', 'Back to the series' ),
				'featured_image'    => desk_t( 'A sorozat borítója', 'The cover of the series' ),
			),
			'description'        => desk_t( 'Egy sorozat vagy egy lapszám, a részek sorrendjében.', 'A series or an issue, with its parts in reading order.' ),
			'public'             => true,
			'publicly_queryable' => true,
			'hierarchical'       => false,
			'show_ui'            => true,
			'show_in_menu'       => true,
			'show_in_rest'       => true,
			'show_admin_column'  => true,
			'show_tagcloud'      => false,
			'rewrite'            => array(
				'slug'       => 'series',
				'with_front' => false,
			),
		)
	);
}
add_action( 'init', __NAMESPACE__ . '\\register_taxonomy_series', 20 );

/**
 * The cover and the place of a series.
 *
 * @param int $term_id Series.
 * @return array{cover: string, order: int}
 */
function term_fields( int $term_id ): array {
	return array(
		'cover' => (string) get_term_meta( $term_id, META_COVER, true ),
		'order' => (int) get_term_meta( $term_id, META_ORDER, true ),
	);
}

/**
 * The fields of a new series.
 */
function term_add_fields(): void {
	wp_nonce_field( 'change_series_term', 'change_series_term_nonce' );
	?>
	<div class="form-field">
		<label for="change_series_cover"><?php echo esc_html( desk_t( 'Borító képe, cím', 'Cover picture, address' ) ); ?></label>
		<input type="url" name="change_series_cover" id="change_series_cover" value="" placeholder="https://…/cover.jpg">
		<p><?php echo esc_html( desk_t( 'A kép a sorozat oldalának tetején és a sorozat kártyáján jelenik meg.', 'The picture appears at the top of the series page and on its card.' ) ); ?></p>
	</div>
	<div class="form-field">
		<label for="change_series_order"><?php echo esc_html( desk_t( 'Hely a sorozatok listájában', 'Place in the list of series' ) ); ?></label>
		<input type="number" name="change_series_order" id="change_series_order" value="0" step="1">
	</div>
	<?php
}
add_action( 'change_series_add_form_fields', __NAMESPACE__ . '\\term_add_fields' );

/**
 * The fields of a saved series.
 *
 * @param \WP_Term $term The series.
 */
function term_edit_fields( \WP_Term $term ): void {
	$fields = term_fields( (int) $term->term_id );

	wp_nonce_field( 'change_series_term', 'change_series_term_nonce' );
	?>
	<tr class="form-field">
		<th scope="row"><label for="change_series_cover"><?php echo esc_html( desk_t( 'Borító képe, cím', 'Cover picture, address' ) ); ?></label></th>
		<td>
			<input type="url" class="large-text" name="change_series_cover" id="change_series_cover" value="<?php echo esc_attr( $fields['cover'] ); ?>" placeholder="https://…/cover.jpg">
			<p class="description"><?php echo esc_html( desk_t( 'A kép a sorozat oldalának tetején és a sorozat kártyáján jelenik meg.', 'The picture appears at the top of the series page and on its card.' ) ); ?></p>
		</td>
	</tr>
	<tr class="form-field">
		<th scope="row"><label for="change_series_order"><?php echo esc_html( desk_t( 'Hely a sorozatok listájában', 'Place in the list of series' ) ); ?></label></th>
		<td>
			<input type="number" name="change_series_order" id="change_series_order" value="<?php echo esc_attr( (string) $fields['order'] ); ?>" step="1">
			<p class="description"><?php echo esc_html( desk_t( 'A kisebb szám előbb jelenik meg. 0: a név szerint.', 'A smaller number comes first. 0: by name.' ) ); ?></p>
		</td>
	</tr>
	<?php
}
add_action( 'change_series_edit_form_fields', __NAMESPACE__ . '\\term_edit_fields' );

/**
 * Save the cover and the place of a series.
 *
 * @param int $term_id Series.
 */
function save_term_fields( int $term_id ): void {
	if ( ! current_user_can( 'manage_categories' ) ) {
		return;
	}

	if ( ! isset( $_POST['change_series_term_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( (string) $_POST['change_series_term_nonce'] ) ), 'change_series_term' ) ) {
		return;
	}

	$cover = isset( $_POST['change_series_cover'] ) ? esc_url_raw( (string) wp_unslash( $_POST['change_series_cover'] ) ) : '';
	$order = isset( $_POST['change_series_order'] ) ? (int) $_POST['change_series_order'] : 0;

	update_term_meta( $term_id, META_COVER, $cover );
	update_term_meta( $term_id, META_ORDER, $order );
}
add_action( 'created_' . TAX, __NAMESPACE__ . '\\save_term_fields' );
add_action( 'edited_' . TAX, __NAMESPACE__ . '\\save_term_fields' );

/**
 * The first series of a story.
 *
 * @param \WP_Post|null $post Story. Empty, the story of the page.
 */
function series_of( ?\WP_Post $post = null ): ?\WP_Term {
	$post = $post instanceof \WP_Post ? $post : get_post();

	if ( ! $post instanceof \WP_Post ) {
		return null;
	}

	$terms = get_the_terms( $post->ID, TAX );

	if ( ! is_array( $terms ) || array() === $terms ) {
		return null;
	}

	return $terms[0] instanceof \WP_Term ? $terms[0] : null;
}

/**
 * The parts of a series, in reading order.
 *
 * A story with a place comes first, by the place. A story with no place
 * follows, by the date.
 *
 * @param int  $term_id Series.
 * @param int  $limit   How many. 0 gives every part.
 * @param bool $all     True takes the drafts and the other states too.
 * @return array<int, array{id: int, title: string, url: string, date: int, place: int, status: string, part: int, count: int}>
 */
function parts( int $term_id, int $limit = 0, bool $all = false ): array {
	if ( $term_id <= 0 ) {
		return array();
	}

	$query = new \WP_Query(
		array(
			'post_type'           => 'post',
			'post_status'         => $all ? array( 'publish', 'future', 'draft', 'pending', 'private' ) : 'publish',
			'posts_per_page'      => 200,
			'tax_query'           => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query
				array(
					'taxonomy' => TAX,
					'field'    => 'term_id',
					'terms'    => $term_id,
				),
			),
			'no_found_rows'       => true,
			'ignore_sticky_posts' => true,
			'orderby'             => 'date',
			'order'               => 'ASC',
		)
	);

	$rows = array();

	foreach ( $query->posts as $one ) {
		if ( ! $one instanceof \WP_Post ) {
			continue;
		}

		$rows[] = array(
			'id'     => (int) $one->ID,
			'title'  => (string) get_the_title( $one ),
			'url'    => (string) get_permalink( $one ),
			'date'   => (int) get_post_time( 'U', false, $one ),
			'place'  => (int) get_post_meta( (int) $one->ID, META_PART, true ),
			'status' => (string) $one->post_status,
		);
	}

	usort(
		$rows,
		static function ( array $a, array $b ): int {
			$a_key = $a['place'] > 0 ? $a['place'] : PHP_INT_MAX;
			$b_key = $b['place'] > 0 ? $b['place'] : PHP_INT_MAX;

			if ( $a_key !== $b_key ) {
				return $a_key <=> $b_key;
			}

			return $a['date'] <=> $b['date'];
		}
	);

	$count  = count( $rows );
	$out    = array();
	$number = 0;

	foreach ( $rows as $row ) {
		$number++;
		$row['part']  = $number;
		$row['count'] = $count;
		$out[]        = $row;

		if ( $limit > 0 && count( $out ) >= $limit ) {
			break;
		}
	}

	return $out;
}

/**
 * The fields of the series of one story, with the next and the previous part.
 *
 * @param \WP_Post|null $post Story. Empty, the story of the page.
 * @return array{has: bool, id: int, name: string, slug: string, url: string, description: string, cover: string, part: int, count: int, prev: array{id: int, title: string, url: string, part: int}, next: array{id: int, title: string, url: string, part: int}}
 */
function fields( ?\WP_Post $post = null ): array {
	$none = array(
		'id'   => 0,
		'title' => '',
		'url'  => '',
		'part' => 0,
	);

	$empty = array(
		'has'         => false,
		'id'          => 0,
		'name'        => '',
		'slug'        => '',
		'url'         => '',
		'description' => '',
		'cover'       => '',
		'part'        => 0,
		'count'       => 0,
		'prev'        => $none,
		'next'        => $none,
	);

	$post = $post instanceof \WP_Post ? $post : get_post();
	$term = series_of( $post );

	if ( ! $term instanceof \WP_Term || ! $post instanceof \WP_Post ) {
		return $empty;
	}

	$link   = get_term_link( $term );
	$meta   = term_fields( (int) $term->term_id );
	$rows   = parts( (int) $term->term_id );
	$at     = -1;

	foreach ( $rows as $index => $row ) {
		if ( $row['id'] === (int) $post->ID ) {
			$at = $index;
			break;
		}
	}

	$prev = $at > 0 && isset( $rows[ $at - 1 ] ) ? $rows[ $at - 1 ] : $none;
	$next = $at >= 0 && isset( $rows[ $at + 1 ] ) ? $rows[ $at + 1 ] : $none;

	return array(
		'has'         => true,
		'id'          => (int) $term->term_id,
		'name'        => (string) $term->name,
		'slug'        => (string) $term->slug,
		'url'         => is_string( $link ) ? $link : '',
		'description' => (string) $term->description,
		'cover'       => $meta['cover'],
		'part'        => $at >= 0 ? $at + 1 : 0,
		'count'       => count( $rows ),
		'prev'        => array(
			'id'    => (int) $prev['id'],
			'title' => (string) $prev['title'],
			'url'   => (string) $prev['url'],
			'part'  => (int) $prev['part'],
		),
		'next'        => array(
			'id'    => (int) $next['id'],
			'title' => (string) $next['title'],
			'url'   => (string) $next['url'],
			'part'  => (int) $next['part'],
		),
	);
}

/**
 * Every series of the desk, in the order of the screen.
 *
 * @param int  $limit How many. 0 gives every series.
 * @param bool $empty True keeps a series with no story.
 * @return array<int, array{id: int, name: string, slug: string, url: string, description: string, cover: string, count: int}>
 */
function series_list( int $limit = 0, bool $empty = true ): array {
	$terms = get_terms(
		array(
			'taxonomy'   => TAX,
			'hide_empty' => ! $empty,
		)
	);

	if ( is_wp_error( $terms ) || ! is_array( $terms ) ) {
		return array();
	}

	$rows = array();

	foreach ( $terms as $term ) {
		if ( ! $term instanceof \WP_Term ) {
			continue;
		}

		$link = get_term_link( $term );
		$meta = term_fields( (int) $term->term_id );

		$rows[] = array(
			'id'          => (int) $term->term_id,
			'name'        => (string) $term->name,
			'slug'        => (string) $term->slug,
			'url'         => is_string( $link ) ? $link : '',
			'description' => (string) $term->description,
			'cover'       => $meta['cover'],
			'count'       => (int) $term->count,
			'order'       => $meta['order'],
		);
	}

	usort(
		$rows,
		static function ( array $a, array $b ): int {
			return array( $a['order'], $a['name'] ) <=> array( $b['order'], $b['name'] );
		}
	);

	if ( $limit > 0 ) {
		$rows = array_slice( $rows, 0, $limit );
	}

	return $rows;
}

/**
 * The next free place in a series.
 *
 * @param int $term_id Series.
 */
function next_place( int $term_id ): int {
	$ids = get_objects_in_term( $term_id, TAX );
	$max = 0;

	foreach ( (array) $ids as $post_id ) {
		$max = max( $max, (int) get_post_meta( (int) $post_id, META_PART, true ) );
	}

	return $max + 1;
}

/**
 * Move one part of a series up or down, and write the new order.
 *
 * @param int    $post_id Story.
 * @param int    $term_id Series.
 * @param string $dir     up or down.
 */
function move_part( int $post_id, int $term_id, string $dir ): bool {
	$rows = parts( $term_id, 0, true );
	$ids  = array_column( $rows, 'id' );
	$at   = array_search( $post_id, $ids, true );

	if ( false === $at ) {
		return false;
	}

	$target = 'up' === $dir ? $at - 1 : $at + 1;

	if ( ! isset( $ids[ $target ] ) ) {
		return false;
	}

	$swap        = $ids[ $at ];
	$ids[ $at ]  = $ids[ $target ];
	$ids[ $target ] = $swap;

	foreach ( $ids as $index => $id ) {
		update_post_meta( (int) $id, META_PART, $index + 1 );
	}

	return true;
}

/**
 * Publish or unpublish every part of a series.
 *
 * @param int  $term_id Series.
 * @param bool $publish True publishes, false gives the stories back to draft.
 */
function set_published( int $term_id, bool $publish ): int {
	$rows  = parts( $term_id, 0, true );
	$count = 0;

	foreach ( $rows as $row ) {
		$post_id = (int) $row['id'];

		if ( $publish ) {
			if ( in_array( $row['status'], array( 'draft', 'pending', 'future' ), true ) && current_user_can( 'publish_post', $post_id ) ) {
				wp_publish_post( $post_id );
				$count++;
			}

			continue;
		}

		if ( 'publish' === $row['status'] && current_user_can( 'edit_post', $post_id ) ) {
			wp_update_post(
				array(
					'ID'          => $post_id,
					'post_status' => 'draft',
				)
			);
			$count++;
		}
	}

	return $count;
}
