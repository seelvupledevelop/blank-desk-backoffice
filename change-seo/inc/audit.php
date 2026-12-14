<?php
/**
 * The site audit: the published stories and pages, and the problems of their
 * search data.
 *
 * @package ChangeSeo
 */

declare( strict_types = 1 );

namespace ChangeSeo;

defined( 'ABSPATH' ) || exit;

/**
 * The menu line of the audit, under Articles.
 */
function audit_menu(): void {
	add_submenu_page(
		'edit.php',
		desk_t( 'Oldalvizsgálat', 'Site audit' ),
		desk_t( 'Oldalvizsgálat', 'Site audit' ),
		'manage_options',
		'paper-seo-audit',
		__NAMESPACE__ . '\\screen_audit'
	);
}
add_action( 'admin_menu', __NAMESPACE__ . '\\audit_menu', 12 );

/**
 * The published stories and pages.
 *
 * @return array<int, \WP_Post>
 */
function audit_posts(): array {
	return get_posts(
		array(
			'post_type'        => array( 'post', 'page' ),
			'post_status'      => 'publish',
			'posts_per_page'   => 1000,
			'orderby'          => 'date',
			'order'            => 'DESC',
			'suppress_filters' => false,
		)
	);
}

/**
 * The problems of one post, as the audit names them.
 *
 * @param \WP_Post $post Story.
 * @return array<string, array{label: string, items: array<int, array{id: int, title: string, note: string}>}>
 */
function audit_report( array $posts ): array {
	$report = array(
		'desc_missing' => array(
			'label' => desk_t( 'Nincs leírás', 'No description' ),
			'items' => array(),
		),
		'desc_long'    => array(
			'label' => desk_t( 'A leírás 160 betűnél hosszabb', 'The description is longer than 160 characters' ),
			'items' => array(),
		),
		'title_long'   => array(
			'label' => desk_t( 'A cím 60 betűnél hosszabb', 'The title is longer than 60 characters' ),
			'items' => array(),
		),
		'no_keyword'   => array(
			'label' => desk_t( 'Nincs fókusz kulcsszó', 'No focus keyword' ),
			'items' => array(),
		),
		'no_alt'       => array(
			'label' => desk_t( 'A képnek nincs alt szövege', 'The picture has no alt text' ),
			'items' => array(),
		),
	);

	$titles  = array();
	$descs   = array();
	$by_post = array();

	foreach ( $posts as $post ) {
		$title = search_title( $post->ID );
		$desc  = description_for_post( $post->ID );
		$key   = mb_strtolower( $title );

		$by_post[ $post->ID ] = array(
			'title' => $title,
			'desc'  => $desc,
		);

		$titles[ $key ][] = (int) $post->ID;

		if ( '' !== $desc ) {
			$descs[ mb_strtolower( $desc ) ][] = (int) $post->ID;
		}

		if ( '' === trim( $desc ) ) {
			$report['desc_missing']['items'][] = array(
				'id'    => (int) $post->ID,
				'title' => $title,
				'note'  => '',
			);
		} elseif ( mb_strlen( $desc ) > 160 ) {
			$report['desc_long']['items'][] = array(
				'id'    => (int) $post->ID,
				'title' => $title,
				'note'  => mb_strlen( $desc ) . ' ' . desk_t( 'betű', 'characters' ),
			);
		}

		if ( mb_strlen( $title ) > 60 ) {
			$report['title_long']['items'][] = array(
				'id'    => (int) $post->ID,
				'title' => $title,
				'note'  => mb_strlen( $title ) . ' ' . desk_t( 'betű', 'characters' ),
			);
		}

		if ( '' === trim( (string) get_post_meta( $post->ID, META_KEYWORD, true ) ) ) {
			$report['no_keyword']['items'][] = array(
				'id'    => (int) $post->ID,
				'title' => $title,
				'note'  => '',
			);
		}

		if ( '' === image_alt( $post->ID ) ) {
			$report['no_alt']['items'][] = array(
				'id'    => (int) $post->ID,
				'title' => $title,
				'note'  => '',
			);
		}
	}

	$report['dup_title'] = array(
		'label' => desk_t( 'Ismétlődő cím', 'Duplicate title' ),
		'items' => array(),
	);

	foreach ( $titles as $ids ) {
		if ( count( $ids ) < 2 ) {
			continue;
		}

		foreach ( $ids as $id ) {
			$report['dup_title']['items'][] = array(
				'id'    => $id,
				'title' => $by_post[ $id ]['title'],
				'note'  => (string) count( $ids ) . '×',
			);
		}
	}

	$report['dup_desc'] = array(
		'label' => desk_t( 'Ismétlődő leírás', 'Duplicate description' ),
		'items' => array(),
	);

	foreach ( $descs as $ids ) {
		if ( count( $ids ) < 2 ) {
			continue;
		}

		foreach ( $ids as $id ) {
			$report['dup_desc']['items'][] = array(
				'id'    => $id,
				'title' => $by_post[ $id ]['title'],
				'note'  => (string) count( $ids ) . '×',
			);
		}
	}

	return $report;
}

/**
 * The audit screen.
 */
function screen_audit(): void {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html( desk_t( 'Nincs jogod ehhez az oldalhoz.', 'You are not allowed to see this page.' ) ) );
	}

	$posts  = audit_posts();
	$report = audit_report( $posts );
	$total  = 0;

	foreach ( $report as $one ) {
		$total += count( $one['items'] );
	}

	?>
	<div class="wrap change-desk">
		<h1><?php echo esc_html( desk_t( 'Oldalvizsgálat', 'Site audit' ) ); ?></h1>

		<p class="change-muted">
			<?php
			echo esc_html(
				sprintf(
					/* translators: %d: number of posts. */
					desk_t( '%d megjelent cikk és oldal átvizsgálva.', '%d published stories and pages scanned.' ),
					count( $posts )
				)
			);
			?>
			· <?php echo esc_html( sprintf( desk_t( '%d jelzés.', '%d findings.' ), $total ) ); ?>
		</p>

		<p>
			<a class="button" href="<?php echo esc_url( admin_url( 'edit.php?page=paper-seo-audit' ) ); ?>"><?php echo esc_html( desk_t( 'Vizsgálat újra', 'Run the check again' ) ); ?></a>
			<a class="button button-secondary" href="<?php echo esc_url( admin_url( 'edit.php?page=paper-seo' ) ); ?>"><?php echo esc_html( desk_t( 'Beállítások', 'Settings' ) ); ?></a>
		</p>

		<?php
		$filled = isset( $_GET['filled'] ) ? (int) $_GET['filled'] : -1;

		if ( $filled >= 0 ) :
			?>
			<div class="notice notice-success is-dismissible">
				<p><?php echo esc_html( sprintf( desk_t( '%d cikk kapta meg a kereső adatait.', '%d stories got their search data.' ), $filled ) ); ?></p>
			</div>
		<?php endif; ?>

		<h2><?php echo esc_html( desk_t( 'Automatika', 'Automatic' ) ); ?></h2>
		<p class="change-muted">
			<?php
			echo esc_html(
				auto_on()
					? desk_t( 'Új cikk megjelenésekor a cím, a leírás, a kulcsszó, az adatséma, a kép és az alt szöveg magától bekerül.', 'On a new story the title, the description, the keyword, the schema, the picture and the alt text fill themselves.' )
					: desk_t( 'Az automatikus kitöltés ki van kapcsolva.', 'The automatic fill is off.' )
			);
			?>
		</p>

		<?php $open = gaps(); ?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="change_seo_fill_all">
			<?php wp_nonce_field( 'change_seo_fill_all' ); ?>
			<p>
				<button type="submit" class="button button-primary" <?php disabled( array() === $open ); ?>>
					<?php echo esc_html( sprintf( desk_t( 'Üres mezők kitöltése (%d cikk)', 'Fill the empty fields (%d stories)' ), count( $open ) ) ); ?>
				</button>
				<span class="change-muted"><?php echo esc_html( desk_t( 'A már beírt értéket nem írja felül.', 'A value that is already there stays.' ) ); ?></span>
			</p>
		</form>

		<?php foreach ( $report as $one ) : ?>
			<h2>
				<?php echo esc_html( $one['label'] ); ?>
				<span class="change-muted">(<?php echo (int) count( $one['items'] ); ?>)</span>
			</h2>

			<?php if ( array() === $one['items'] ) : ?>
				<p class="change-ok"><?php echo esc_html( desk_t( 'Nincs ilyen jelzés.', 'No finding of this kind.' ) ); ?></p>
			<?php else : ?>
				<table class="widefat striped change-table">
					<thead>
						<tr>
							<th><?php echo esc_html( desk_t( 'Cikk', 'Story' ) ); ?></th>
							<th><?php echo esc_html( desk_t( 'Megjegyzés', 'Note' ) ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( array_slice( $one['items'], 0, 100 ) as $item ) : ?>
							<tr>
								<td>
									<a href="<?php echo esc_url( (string) get_edit_post_link( $item['id'] ) ); ?>"><?php echo esc_html( $item['title'] ); ?></a>
								</td>
								<td class="change-muted"><?php echo esc_html( $item['note'] ); ?></td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			<?php endif; ?>
		<?php endforeach; ?>
	</div>
	<?php
}
