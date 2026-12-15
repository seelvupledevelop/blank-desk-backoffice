<?php
/**
 * The screen of the series: the parts in reading order, the box under the
 * story.
 *
 * @package ChangeSeries
 */

declare( strict_types = 1 );

namespace ChangeSeries;

defined( 'ABSPATH' ) || exit;

/**
 * The menu line of the screen, under the stories.
 */
function menu(): void {
	// UI phase 1: the screen is a submenu of Blank Desk. The slug and capability do not change.
	add_submenu_page(
		'bd',
		desk_t( 'Sorozat rendje', 'Series order' ),
		desk_t( 'Sorozat rendje', 'Series order' ),
		'edit_others_posts',
		'change-series',
		__NAMESPACE__ . '\\screen',
		12
	);
}
add_action( 'admin_menu', __NAMESPACE__ . '\\menu', 13 );

/**
 * The style of the parts on the screen.
 *
 * @param string $hook The screen.
 */
function admin_assets( string $hook ): void {
	if ( ! in_array( $hook, array( 'posts_page_change-series', 'blank-desk_page_change-series' ), true ) ) {
		return;
	}

	wp_enqueue_style( 'change-series', asset( 'series.css' ), array(), CHANGE_SERIES_VERSION );
}
add_action( 'admin_enqueue_scripts', __NAMESPACE__ . '\\admin_assets' );

/**
 * The filter of the Posts screen: every series in one list.
 */
function series_filter(): void {
	global $typenow;

	if ( 'post' !== $typenow ) {
		return;
	}

	$terms = series_list( 0, true );

	if ( array() === $terms ) {
		return;
	}

	$current = isset( $_GET[ TAX ] ) ? sanitize_title( (string) wp_unslash( $_GET[ TAX ] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a filter of the screen.

	wp_dropdown_categories(
		array(
			'show_option_all' => desk_t( 'Minden sorozat', 'All series' ),
			'taxonomy'        => TAX,
			'name'            => TAX,
			'value_field'     => 'slug',
			'selected'        => $current,
			'hierarchical'    => false,
			'hide_empty'      => false,
		)
	);
}
add_action( 'restrict_manage_posts', __NAMESPACE__ . '\\series_filter' );

/**
 * Keep only the stories of the chosen series.
 *
 * @param \WP_Query $query The query of the screen.
 */
function filter_query( \WP_Query $query ): void {
	if ( ! is_admin() || ! $query->is_main_query() || 'post' !== $query->get( 'post_type' ) ) {
		return;
	}

	$slug = isset( $_GET[ TAX ] ) ? sanitize_title( (string) wp_unslash( $_GET[ TAX ] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a filter of the screen.

	if ( '' === $slug || '0' === $slug ) {
		return;
	}

	$query->set(
		'tax_query',
		array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query
			array(
				'taxonomy' => TAX,
				'field'    => 'slug',
				'terms'    => $slug,
			),
		)
	);
}
add_action( 'parse_query', __NAMESPACE__ . '\\filter_query' );

/**
 * Back to the screen with one word.
 *
 * @param string $notice The notice.
 * @param int    $count  A number for the notice.
 */
function back( string $notice, int $count = 0 ): void {
	$args = array(
		'page'                  => 'change-series',
		'change_series_notice'  => $notice,
	);

	if ( $count > 0 ) {
		$args['change_series_count'] = $count;
	}

	wp_safe_redirect( add_query_arg( $args, admin_url( 'admin.php' ) ) );
	exit;
}

/**
 * The screen.
 */
function screen(): void {
	if ( ! current_user_can( 'edit_others_posts' ) ) {
		wp_die( esc_html( desk_t( 'Nincs jogod ehhez az oldalhoz.', 'You may not open this page.' ) ) );
	}

	$saved   = settings();
	$notice  = isset( $_GET['change_series_notice'] ) ? sanitize_key( (string) $_GET['change_series_notice'] ) : '';
	$count   = isset( $_GET['change_series_count'] ) ? (int) $_GET['change_series_count'] : 0;
	$terms   = series_list( 0, true );
	?>
	<div class="wrap bd-ui-page">
		<div class="bd-ui-page-header"><h1><?php echo esc_html( desk_t( 'Sorozat rendje', 'Series order' ) ); ?></h1></div>

		<?php if ( '' !== $notice ) : ?>
			<div class="bd-ui-notice bd-ui-notice-ok is-dismissible"><p>
				<?php
				switch ( $notice ) {
					case 'saved':
						echo esc_html( desk_t( 'A beállítás elmentve.', 'The settings are saved.' ) );
						break;
					case 'moved':
						echo esc_html( desk_t( 'A sorrend megváltozott.', 'The order is changed.' ) );
						break;
					case 'published':
						echo esc_html( sprintf( desk_t( '%d rész megjelent.', '%d parts are published.' ), $count ) );
						break;
					case 'unpublished':
						echo esc_html( sprintf( desk_t( '%d rész visszakerült piszkozatba.', '%d parts went back to draft.' ), $count ) );
						break;
					default:
						echo esc_html( desk_t( 'Kész.', 'Done.' ) );
				}
				?>
			</p></div>
		<?php endif; ?>

		<p class="description">
			<?php echo esc_html( desk_t( 'Egy sorozat vagy egy lapszám. A hely adja az olvasás sorrendjét, az olvasó a lista helyét látja.', 'A series or an issue. The place sets the reading order; the reader sees the place in the list.' ) ); ?>
		</p>

		<p>
			<a class="button" href="<?php echo esc_url( admin_url( 'edit-tags.php?taxonomy=' . TAX . '&post_type=post' ) ); ?>"><?php echo esc_html( desk_t( 'Sorozatok kezelése', 'Manage the series' ) ); ?></a>
			<a class="button" href="<?php echo esc_url( admin_url( 'edit-tags.php?taxonomy=' . TAX . '&post_type=post' ) ); ?>#addtag"><?php echo esc_html( desk_t( 'Új sorozat', 'Add a series' ) ); ?></a>
		</p>

		<h2><?php echo esc_html( desk_t( 'A részek sorrendje', 'The order of the parts' ) ); ?></h2>

		<?php if ( array() === $terms ) : ?>
			<?php echo bd_ui_empty( desk_t( 'Még nincs sorozat. Írj egy nevet az új sorozatnak, majd tedd a bejegyzéseket a Sorozat dobozba.', 'No series yet. Add a name for the first series, then put the stories in the Series box.' ) ); ?>
		<?php endif; ?>

		<?php foreach ( $terms as $term_row ) : ?>
			<?php $rows = parts( (int) $term_row['id'], 0, true ); ?>
			<details class="change-series-admin"<?php echo 1 === count( $terms ) ? ' open' : ''; ?>>
				<summary>
					<strong><?php echo esc_html( (string) $term_row['name'] ); ?></strong>
					— <?php echo esc_html( sprintf( desk_t( '%d rész', '%d parts' ), count( $rows ) ) ); ?>
					<?php if ( '' !== (string) $term_row['url'] ) : ?>
						<a href="<?php echo esc_url( (string) $term_row['url'] ); ?>" target="_blank" rel="noopener"><?php echo esc_html( desk_t( 'Megnézés', 'View' ) ); ?></a>
					<?php endif; ?>
				</summary>

				<?php if ( array() !== $rows ) : ?>
					<div class="bd-ui-table-scroll"><table class="widefat striped bd-ui-table change-series-admin__table">
						<thead>
							<tr>
								<th scope="col"><?php echo esc_html( desk_t( 'Hely', 'Place' ) ); ?></th>
								<th scope="col"><?php echo esc_html( desk_t( 'Rész', 'Part' ) ); ?></th>
								<th scope="col"><?php echo esc_html( desk_t( 'Állapot', 'State' ) ); ?></th>
								<th scope="col"><?php echo esc_html( desk_t( 'Nap', 'Day' ) ); ?></th>
								<th scope="col"><?php echo esc_html( desk_t( 'Sorrend', 'Order' ) ); ?></th>
							</tr>
						</thead>
						<tbody>
						<?php foreach ( $rows as $row ) : ?>
							<?php $state = get_post_status_object( (string) $row['status'] ); ?>
							<tr>
								<td><?php echo esc_html( (string) $row['part'] ); ?></td>
								<td>
									<a href="<?php echo esc_url( (string) get_edit_post_link( (int) $row['id'] ) ); ?>"><?php echo esc_html( (string) $row['title'] ); ?></a>
								</td>
								<td><?php echo bd_ui_badge( $state instanceof \stdClass ? (string) $state->label : (string) $row['status'] ); ?></td>
								<td><?php echo esc_html( date_text( (int) $row['id'] ) ); ?></td>
								<td><div class="bd-ui-row-actions">
									<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline">
										<input type="hidden" name="action" value="change_series_move">
										<input type="hidden" name="term_id" value="<?php echo esc_attr( (string) $term_row['id'] ); ?>">
										<input type="hidden" name="post_id" value="<?php echo esc_attr( (string) $row['id'] ); ?>">
										<input type="hidden" name="dir" value="up">
										<?php wp_nonce_field( 'change_series_move' ); ?>
										<button type="submit" class="button button-small" <?php disabled( 1, (int) $row['part'] ); ?> title="<?php echo esc_attr( desk_t( 'Feljebb', 'Up' ) ); ?>">&uarr;</button>
									</form>
									<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline">
										<input type="hidden" name="action" value="change_series_move">
										<input type="hidden" name="term_id" value="<?php echo esc_attr( (string) $term_row['id'] ); ?>">
										<input type="hidden" name="post_id" value="<?php echo esc_attr( (string) $row['id'] ); ?>">
										<input type="hidden" name="dir" value="down">
										<?php wp_nonce_field( 'change_series_move' ); ?>
										<button type="submit" class="button button-small" <?php disabled( count( $rows ), (int) $row['part'] ); ?> title="<?php echo esc_attr( desk_t( 'Lejjebb', 'Down' ) ); ?>">&darr;</button>
									</form>
								</div></td>
							</tr>
						<?php endforeach; ?>
						</tbody>
					</table></div>
				<?php endif; ?>

				<div class="change-series-admin__actions bd-ui-row-actions bd-ui-toolbar">
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline">
						<input type="hidden" name="action" value="change_series_publish">
						<input type="hidden" name="term_id" value="<?php echo esc_attr( (string) $term_row['id'] ); ?>">
						<input type="hidden" name="mode" value="publish">
						<?php wp_nonce_field( 'change_series_publish' ); ?>
						<button type="submit" class="button"><?php echo esc_html( desk_t( 'Minden rész megjelenítése', 'Publish every part' ) ); ?></button>
					</form>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline">
						<input type="hidden" name="action" value="change_series_publish">
						<input type="hidden" name="term_id" value="<?php echo esc_attr( (string) $term_row['id'] ); ?>">
						<input type="hidden" name="mode" value="draft">
						<?php wp_nonce_field( 'change_series_publish' ); ?>
						<button type="submit" class="button"><?php echo esc_html( desk_t( 'Minden rész visszavonása', 'Unpublish every part' ) ); ?></button>
					</form>
				</div>
			</details>
		<?php endforeach; ?>

		<hr>

		<h2><?php echo esc_html( desk_t( 'A sorozat doboza a cikk alatt', 'The series box under the story' ) ); ?></h2>
		<p class="description">
			<?php echo esc_html( desk_t( 'A doboz magától megjelenik a cikk alatt, bármely témában, ha a cikk egy sorozatban van.', 'The box prints by itself under the story, on any theme, when the story is in a series.' ) ); ?>
		</p>

		<form class="bd-ui-form-section" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="change_series_box">
			<?php wp_nonce_field( 'change_series_box' ); ?>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><?php echo esc_html( desk_t( 'Hely', 'Place' ) ); ?></th>
					<td>
						<label><input type="radio" name="box" value="after" <?php checked( $saved['box'], 'after' ); ?>> <?php echo esc_html( desk_t( 'A cikk után', 'After the story' ) ); ?></label><br>
						<label><input type="radio" name="box" value="before" <?php checked( $saved['box'], 'before' ); ?>> <?php echo esc_html( desk_t( 'A cikk előtt', 'Before the story' ) ); ?></label><br>
						<label><input type="radio" name="box" value="off" <?php checked( $saved['box'], 'off' ); ?>> <?php echo esc_html( desk_t( 'Nincs doboz (a rövid kód kiadja)', 'No box (the shortcode prints it)' ) ); ?></label>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="change_series_design"><?php echo esc_html( desk_t( 'Külső', 'Look' ) ); ?></label></th>
					<td>
						<select id="change_series_design" name="design">
							<?php foreach ( designs() as $key => $label ) : ?>
								<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $saved['design'], $key ); ?>><?php echo esc_html( $label ); ?></option>
							<?php endforeach; ?>
						</select>
					</td>
				</tr>
			</table>

			<h2><?php echo esc_html( desk_t( 'Így néz ki', 'How it looks' ) ); ?></h2>
			<div class="change-series-admin__preview">
				<?php
				if ( array() !== $terms ) {
					$preview = new \WP_Query(
						array(
							'post_type'      => 'post',
							'posts_per_page' => 1,
							'tax_query'      => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query
								array(
									'taxonomy' => TAX,
									'field'    => 'term_id',
									'terms'    => array_column( $terms, 'id' ),
								),
							),
						)
					);

					echo $preview->posts ? box_html( $preview->posts[0], array( 'design' => (string) $saved['design'], 'limit' => 8 ) ) : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in the renderer.
				}
				?>
			</div>

			<?php submit_button( desk_t( 'Mentés', 'Save' ) ); ?>
		</form>

		<hr>

		<h2><?php echo esc_html( desk_t( 'A kódok', 'The codes' ) ); ?></h2>
		<p class="description"><?php echo esc_html( desk_t( 'Bármely oldalra vagy bejegyzésbe, bármely témában. A doboz a cikk alatt magától is megjelenik.', 'On any page or story, on any theme. The box also prints by itself under the story.' ) ); ?></p>
		<p>
			<code>[change_series_box]</code>
			<code>[change_series_box design="paper"]</code>
			<code>[change_series_nav]</code>
			<code>[change_series_posts series="the-name"]</code>
			<code>[change_series_list limit="12"]</code>
		</p>

		<h2><?php echo esc_html( desk_t( 'A téma hívásai', 'The calls of a theme' ) ); ?></h2>
		<p>
			<code>change_series_fields( $post )</code>
			<code>change_series_box( $post, $args )</code>
			<code>change_series_box_html( $post, $args )</code>
			<code>change_series_nav( $post )</code>
			<code>change_series_posts( 'the-name' )</code>
			<code>change_series_list()</code>
		</p>
	</div>
	<?php
}

/**
 * Save the box settings.
 */
function save_box(): void {
	if ( ! current_user_can( 'edit_others_posts' ) ) {
		wp_die( esc_html( desk_t( 'Nincs jogod ehhez.', 'You may not do this.' ) ) );
	}

	check_admin_referer( 'change_series_box' );

	$box    = isset( $_POST['box'] ) ? sanitize_key( (string) wp_unslash( $_POST['box'] ) ) : 'after';
	$design = isset( $_POST['design'] ) ? sanitize_key( (string) wp_unslash( $_POST['design'] ) ) : 'plain';
	$clean  = settings();

	$clean['box']    = in_array( $box, array( 'after', 'before', 'off' ), true ) ? $box : 'after';
	$clean['design'] = design_of( $design );

	update_option( SETTINGS, $clean, false );

	back( 'saved' );
}
add_action( 'admin_post_change_series_box', __NAMESPACE__ . '\\save_box' );


/**
 * Move one part of a series.
 */
function do_move(): void {
	if ( ! current_user_can( 'edit_others_posts' ) ) {
		wp_die( esc_html( desk_t( 'Nincs jogod ehhez.', 'You may not do this.' ) ) );
	}

	check_admin_referer( 'change_series_move' );

	$post_id = isset( $_POST['post_id'] ) ? (int) $_POST['post_id'] : 0;
	$term_id = isset( $_POST['term_id'] ) ? (int) $_POST['term_id'] : 0;
	$dir     = isset( $_POST['dir'] ) ? sanitize_key( (string) wp_unslash( $_POST['dir'] ) ) : 'up';

	if ( $post_id <= 0 || $term_id <= 0 || ! current_user_can( 'edit_post', $post_id ) ) {
		back( 'moved' );
	}

	move_part( $post_id, $term_id, 'up' === $dir ? 'up' : 'down' );

	back( 'moved' );
}
add_action( 'admin_post_change_series_move', __NAMESPACE__ . '\\do_move' );

/**
 * Publish or unpublish every part of a series.
 */
function do_publish(): void {
	if ( ! current_user_can( 'edit_others_posts' ) ) {
		wp_die( esc_html( desk_t( 'Nincs jogod ehhez.', 'You may not do this.' ) ) );
	}

	check_admin_referer( 'change_series_publish' );

	$term_id = isset( $_POST['term_id'] ) ? (int) $_POST['term_id'] : 0;
	$mode    = isset( $_POST['mode'] ) ? sanitize_key( (string) wp_unslash( $_POST['mode'] ) ) : 'publish';

	if ( $term_id <= 0 ) {
		back( 'published' );
	}

	$count = set_published( $term_id, 'publish' === $mode );

	back( 'publish' === $mode ? 'published' : 'unpublished', $count );
}
add_action( 'admin_post_change_series_publish', __NAMESPACE__ . '\\do_publish' );
