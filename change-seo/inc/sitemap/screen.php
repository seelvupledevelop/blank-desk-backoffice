<?php
/**
 * The screen of the sitemaps, under Articles.
 *
 * It shows every file with its address, its number of addresses and the moment
 * the cache keeps it. It holds the switches, the page size, the window of the
 * news sitemap, the addresses of the box, the priority of a list and the
 * engine of IndexNow.
 *
 * @package ChangeSeo
 */

declare( strict_types = 1 );

namespace ChangeSeo;

defined( 'ABSPATH' ) || exit;

/**
 * The menu line of the sitemaps.
 */
function sitemaps_menu(): void {
	add_submenu_page(
		'edit.php',
		desk_t( 'Oldaltérképek', 'Sitemaps' ),
		desk_t( 'Oldaltérképek', 'Sitemaps' ),
		'manage_options',
		'paper-sitemaps',
		__NAMESPACE__ . '\screen_sitemaps'
	);
}
add_action( 'admin_menu', __NAMESPACE__ . '\sitemaps_menu', 13 );

/**
 * Make the cache again from the screen.
 */
function handle_rebuild(): void {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html( desk_t( 'Nincs jogod ehhez az oldalhoz.', 'You are not allowed to see this page.' ) ) );
	}

	check_admin_referer( 'change_seo_sitemap_rebuild' );

	$done = sitemap_rebuild();

	wp_safe_redirect(
		add_query_arg(
			array(
				'page'        => 'paper-sitemaps',
				'change_done' => 'rebuild',
				'change_n'    => $done,
			),
			admin_url( 'edit.php' )
		)
	);
	exit;
}
add_action( 'admin_post_change_seo_sitemap_rebuild', __NAMESPACE__ . '\handle_rebuild' );

/**
 * Send the newest addresses from the screen.
 */
function handle_indexnow_send(): void {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html( desk_t( 'Nincs jogod ehhez az oldalhoz.', 'You are not allowed to see this page.' ) ) );
	}

	check_admin_referer( 'change_seo_indexnow_send' );

	if ( ! indexnow_on() ) {
		wp_safe_redirect(
			add_query_arg(
				array(
					'page'        => 'paper-sitemaps',
					'change_done' => 'off',
				),
				admin_url( 'edit.php' )
			)
		);
		exit;
	}

	$answer = indexnow_send( indexnow_newest(), 'manual' );

	wp_safe_redirect(
		add_query_arg(
			array(
				'page'        => 'paper-sitemaps',
				'change_done' => $answer['sent'] ? 'sent' : 'failed',
				'change_code' => (int) $answer['code'],
				'change_text' => rawurlencode( (string) $answer['message'] ),
			),
			admin_url( 'edit.php' )
		)
	);
	exit;
}
add_action( 'admin_post_change_seo_sitemap_send', __NAMESPACE__ . '\handle_indexnow_send' );

/**
 * One line of the settings form: a switch.
 *
 * @param string $name    The key of the setting.
 * @param string $label   The words of the switch.
 * @param string $help    A short help line.
 * @param int    $checked Is the switch on?
 */
function switch_row( string $name, string $label, string $help, int $checked ): void {
	?>
	<tr>
		<th scope="row"><?php echo esc_html( $label ); ?></th>
		<td>
			<label>
				<input type="checkbox" name="change_seo[<?php echo esc_attr( $name ); ?>]" value="1" <?php checked( 1, $checked ); ?>>
				<?php echo esc_html( $label ); ?>
			</label>
			<?php if ( '' !== $help ) : ?>
				<p class="description"><?php echo esc_html( $help ); ?></p>
			<?php endif; ?>
		</td>
	</tr>
	<?php
}

/**
 * The screen of the sitemaps.
 */
function screen_sitemaps(): void {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html( desk_t( 'Nincs jogod ehhez az oldalhoz.', 'You are not allowed to see this page.' ) ) );
	}

	$settings = settings();
	$lists    = sitemap_lists( true );
	$done     = isset( $_GET['change_done'] ) ? sanitize_key( (string) wp_unslash( $_GET['change_done'] ) ) : '';
	$count    = isset( $_GET['change_n'] ) ? (int) $_GET['change_n'] : 0;
	$code     = isset( $_GET['change_code'] ) ? (int) $_GET['change_code'] : 0;
	$text     = isset( $_GET['change_text'] ) ? sanitize_text_field( (string) wp_unslash( $_GET['change_text'] ) ) : '';
	$state    = indexnow_state();

	?>
	<div class="wrap change-desk">
		<h1><?php echo esc_html( desk_t( 'Oldaltérképek', 'Sitemaps' ) ); ?></h1>

		<?php if ( owner() ) : ?>
			<div class="notice notice-warning">
				<p><?php echo esc_html( desk_t( 'Egy másik SEO bővítmény dolgozik az oldalon. Ez a bővítmény nem ír oldaltérképet.', 'Another SEO plugin runs on this site. This plugin writes no sitemap.' ) ); ?></p>
			</div>
		<?php endif; ?>

		<?php if ( isset( $_GET['settings-updated'] ) ) : ?>
			<div class="notice notice-success is-dismissible">
				<p><?php echo esc_html( desk_t( 'A beállítások elmentek.', 'The settings are saved.' ) ); ?></p>
			</div>
		<?php endif; ?>

		<?php if ( 'rebuild' === $done ) : ?>
			<div class="notice notice-success is-dismissible">
				<p><?php echo esc_html( sprintf( desk_t( 'A gyorsítótár új. %d oldal készült el.', 'The cache is new. %d page(s) made.' ), $count ) ); ?></p>
			</div>
		<?php elseif ( 'sent' === $done ) : ?>
			<div class="notice notice-success is-dismissible">
				<p><?php echo esc_html( sprintf( desk_t( 'Elküldve. A válasz: %1$d %2$s', 'Sent. The answer: %1$d %2$s' ), $code, $text ) ); ?></p>
			</div>
		<?php elseif ( 'off' === $done ) : ?>
			<div class="notice notice-warning is-dismissible">
				<p><?php echo esc_html( desk_t( 'Nem ment el. Előbb kapcsold be az IndexNow-t.', 'Nothing was sent. Turn IndexNow on first.' ) ); ?></p>
			</div>
		<?php elseif ( 'failed' === $done ) : ?>
			<div class="notice notice-warning is-dismissible">
				<p><?php echo esc_html( sprintf( desk_t( 'Nem ment el. A válasz: %1$d %2$s', 'Nothing was sent. The answer: %1$d %2$s' ), $code, $text ) ); ?></p>
			</div>
		<?php endif; ?>

		<p class="change-muted">
			<?php echo esc_html( desk_t( 'A címek a bővítményből jönnek. A WordPress saját oldaltérképe nem fut, amíg ez a kapcsoló be van kapcsolva.', 'The addresses come from the plugin. The sitemap of WordPress does not run while this switch is on.' ) ); ?>
			<a href="<?php echo esc_url( admin_url( 'edit.php?page=paper-seo' ) ); ?>"><?php echo esc_html( desk_t( 'Keresőoptimalizálás', 'SEO settings' ) ); ?></a>
		</p>

		<h2><?php echo esc_html( desk_t( 'A fájlok', 'The files' ) ); ?></h2>
		<table class="widefat striped change-table">
			<thead>
				<tr>
					<th><?php echo esc_html( desk_t( 'Lista', 'List' ) ); ?></th>
					<th><?php echo esc_html( desk_t( 'Cím', 'Address' ) ); ?></th>
					<th><?php echo esc_html( desk_t( 'Hivatkozások', 'Addresses' ) ); ?></th>
					<th><?php echo esc_html( desk_t( 'Oldalak', 'Pages' ) ); ?></th>
					<th><?php echo esc_html( desk_t( 'A gyorsítótárban', 'In the cache' ) ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php foreach ( $lists as $list ) : ?>
					<?php $when = list_cache_time( $list ); ?>
					<tr>
						<td><strong><?php echo esc_html( (string) $list['label'] ); ?></strong></td>
						<td><a href="<?php echo esc_url( (string) $list['url'] ); ?>" target="_blank" rel="noopener"><?php echo esc_html( (string) $list['url'] ); ?></a></td>
						<td><?php echo (int) $list['count']; ?></td>
						<td><?php echo (int) $list['pages']; ?></td>
						<td><?php echo $when > 0 ? esc_html( gmdate( 'Y-m-d H:i', $when ) ) : '&mdash;'; ?></td>
					</tr>
				<?php endforeach; ?>
				<tr>
					<td><strong><?php echo esc_html( desk_t( 'Hírcsatorna', 'Feed' ) ); ?></strong></td>
					<td><a href="<?php echo esc_url( home_url( '/sitemap.rss' ) ); ?>" target="_blank" rel="noopener"><?php echo esc_html( home_url( '/sitemap.rss' ) ); ?></a></td>
					<td><?php echo (int) rss_count(); ?></td>
					<td>1</td>
					<td>&mdash;</td>
				</tr>
			</tbody>
		</table>

		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="change-inline-form">
			<?php wp_nonce_field( 'change_seo_sitemap_rebuild' ); ?>
			<input type="hidden" name="action" value="change_seo_sitemap_rebuild">
			<?php submit_button( desk_t( 'Gyorsítótár újraépítése', 'Rebuild the cache' ), 'secondary', 'submit', false ); ?>
		</form>

		<form method="post" action="options.php">
			<?php settings_fields( 'change_seo' ); ?>
			<input type="hidden" name="change_seo[_form]" value="sitemap">
			<?php /* This form speaks about the lists of types and taxonomies, also when no box is ticked. */ ?>
			<input type="hidden" name="change_seo[sitemap_lists_form]" value="1">

			<h2><?php echo esc_html( desk_t( 'Kapcsolók', 'Switches' ) ); ?></h2>
			<table class="form-table" role="presentation">
				<?php
				switch_row( 'sitemap', desk_t( 'Oldaltérkép', 'Sitemap' ), desk_t( 'A cím: /wp-sitemap.xml', 'The address: /wp-sitemap.xml' ), (int) $settings['sitemap'] );
				switch_row( 'sitemap_images', desk_t( 'Képek a címeknél', 'Pictures with the addresses' ), desk_t( 'A kiemelt kép, a cikk képe és a szöveg képei.', 'The featured picture, the picture of the story and the pictures in the text.' ), (int) $settings['sitemap_images'] );
				switch_row( 'sitemap_news', desk_t( 'Hírek oldaltérkép', 'News sitemap' ), desk_t( 'A cím: /news-sitemap.xml. Csak az utolsó két nap cikkei.', 'The address: /news-sitemap.xml. Only the stories of the last two days.' ), (int) $settings['sitemap_news'] );
				switch_row( 'sitemap_video', desk_t( 'Filmek oldaltérkép', 'Video sitemap' ), desk_t( 'A cím: /video-sitemap.xml. A film a cikk szövegéből.', 'The address: /video-sitemap.xml. The film comes from the text of the story.' ), (int) $settings['sitemap_video'] );
				switch_row( 'sitemap_rss', desk_t( 'Hírcsatorna', 'Feed' ), desk_t( 'A cím: /sitemap.rss', 'The address: /sitemap.rss' ), (int) $settings['sitemap_rss'] );
				?>
			</table>

			<h2><?php echo esc_html( desk_t( 'Beállítások', 'Settings' ) ); ?></h2>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><label for="change-seo-size"><?php echo esc_html( desk_t( 'Hivatkozás egy oldalon', 'Addresses on one page' ) ); ?></label></th>
					<td>
						<input type="number" id="change-seo-size" class="small-text" min="<?php echo (int) SITEMAP_SIZE_MIN; ?>" max="<?php echo (int) SITEMAP_SIZE_MAX; ?>" name="change_seo[sitemap_page_size]" value="<?php echo esc_attr( (string) sitemap_page_size() ); ?>">
						<p class="description"><?php echo esc_html( sprintf( desk_t( 'A Google %d hivatkozást enged egy fájlban. A legkisebb itt %d.', 'Google allows %1$d addresses in one file. The smallest here is %2$d.' ), SITEMAP_SIZE_MAX, SITEMAP_SIZE_MIN ) ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="change-seo-hours"><?php echo esc_html( desk_t( 'A hírek ablaka', 'The window of the news' ) ); ?></label></th>
					<td>
						<input type="number" id="change-seo-hours" class="small-text" min="1" max="<?php echo (int) NEWS_HOURS; ?>" name="change_seo[sitemap_news_hours]" value="<?php echo esc_attr( (string) news_hours() ); ?>">
						<p class="description"><?php echo esc_html( desk_t( 'Óra. A Google két napot enged, ezért 48 a felső határ.', 'Hours. Google allows two days, so 48 is the top.' ) ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="change-seo-news-name"><?php echo esc_html( desk_t( 'A kiadó neve a hírben', 'The publication name in the news' ) ); ?></label></th>
					<td>
						<input type="text" id="change-seo-news-name" class="regular-text" name="change_seo[news_name]" value="<?php echo esc_attr( (string) $settings['news_name'] ); ?>" placeholder="<?php echo esc_attr( news_name() ); ?>">
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="change-seo-news-lang"><?php echo esc_html( desk_t( 'A hír nyelve', 'The language of the news' ) ); ?></label></th>
					<td>
						<input type="text" id="change-seo-news-lang" class="small-text" maxlength="2" name="change_seo[news_language]" value="<?php echo esc_attr( (string) $settings['news_language'] ); ?>" placeholder="<?php echo esc_attr( news_language() ); ?>">
						<p class="description"><?php echo esc_html( desk_t( 'Két betű, például hu vagy en. Üresen az oldal nyelve.', 'Two letters, for example hu or en. Empty, the language of the site.' ) ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php echo esc_html( desk_t( 'A hír típusai', 'The types of the news' ) ); ?></th>
					<td>
						<?php foreach ( sitemap_post_types() as $type ) : ?>
							<label class="change-check">
								<input type="checkbox" name="change_seo[sitemap_news_types][]" value="<?php echo esc_attr( $type ); ?>" <?php checked( in_array( $type, news_types(), true ) ); ?>>
								<?php echo esc_html( type_label( $type ) ); ?>
							</label>
						<?php endforeach; ?>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="change-seo-custom"><?php echo esc_html( desk_t( 'Saját hivatkozások', 'Own addresses' ) ); ?></label></th>
					<td>
						<textarea id="change-seo-custom" class="large-text code" rows="4" name="change_seo[sitemap_custom]" placeholder="https://example.com/page | 2026-12-01"><?php echo esc_textarea( (string) $settings['sitemap_custom'] ); ?></textarea>
						<p class="description"><?php echo esc_html( desk_t( 'Soronként egy cím. A dátum nem kötelező.', 'One address a line. The date is not needed.' ) ); ?></p>
					</td>
				</tr>
			</table>

			<h2><?php echo esc_html( desk_t( 'A listák', 'The lists' ) ); ?></h2>
			<table class="form-table" role="presentation">
				<?php foreach ( sitemap_post_types() as $type ) : ?>
					<tr>
						<th scope="row">
							<label class="change-check">
								<input type="checkbox" name="change_seo[sitemap_types][]" value="<?php echo esc_attr( $type ); ?>" <?php checked( type_enabled( $type ) ); ?>>
								<?php echo esc_html( type_label( $type ) ); ?>
							</label>
						</th>
						<td>
							<label class="change-inline">
								<?php echo esc_html( desk_t( 'Prioritás', 'Priority' ) ); ?>
								<input type="number" class="small-text" step="0.1" min="0" max="1" name="change_seo[sitemap_priority][<?php echo esc_attr( $type ); ?>]" value="<?php echo esc_attr( priority_for( $type ) ); ?>">
							</label>
							<label class="change-inline">
								<?php echo esc_html( desk_t( 'Változás', 'Change' ) ); ?>
								<select name="change_seo[sitemap_changefreq][<?php echo esc_attr( $type ); ?>]">
									<?php foreach ( changefreq_words() as $one => $word ) : ?>
										<option value="<?php echo esc_attr( $one ); ?>" <?php selected( changefreq_for( $type ), $one ); ?>><?php echo esc_html( $word ); ?></option>
									<?php endforeach; ?>
								</select>
							</label>
						</td>
					</tr>
				<?php endforeach; ?>
				<tr>
					<th scope="row"><?php echo esc_html( desk_t( 'A Google nem olvassa', 'Google reads none of it' ) ); ?></th>
					<td>
						<p class="description"><?php echo esc_html( desk_t( 'A Google a prioritást és a változást nem olvassa. A dátumot igen.', 'Google reads neither the priority nor the change. It reads the date.' ) ); ?></p>
					</td>
				</tr>
				<?php foreach ( sitemap_taxonomies() as $taxonomy ) : ?>
					<tr>
						<th scope="row">
							<label class="change-check">
								<input type="checkbox" name="change_seo[sitemap_taxes][]" value="<?php echo esc_attr( $taxonomy ); ?>" <?php checked( taxonomy_enabled( $taxonomy ) ); ?>>
								<?php echo esc_html( taxonomy_label( $taxonomy ) ); ?>
							</label>
						</th>
						<td></td>
					</tr>
				<?php endforeach; ?>
			</table>

			<h2><?php echo esc_html( desk_t( 'IndexNow', 'IndexNow' ) ); ?></h2>
			<table class="form-table" role="presentation">
				<?php switch_row( 'indexnow', desk_t( 'Bekapcsolva', 'On' ), desk_t( 'A Bing és a Yandex azonnal értesül az új cikkről. A kapcsoló alapból ki van.', 'Bing and Yandex hear of a new story at once. The switch starts off.' ), (int) $settings['indexnow'] ); ?>
				<tr>
					<th scope="row"><?php echo esc_html( desk_t( 'A kulcs', 'The key' ) ); ?></th>
					<td>
						<?php if ( '' === $state['key'] ) : ?>
							<p class="description"><?php echo esc_html( desk_t( 'A kulcs a kapcsoló bekapcsolásakor készül el.', 'The desk makes the key when the switch turns on.' ) ); ?></p>
						<?php else : ?>
							<code><?php echo esc_html( $state['key'] ); ?></code>
							<p class="description">
								<a href="<?php echo esc_url( (string) $state['url'] ); ?>" target="_blank" rel="noopener"><?php echo esc_html( (string) $state['url'] ); ?></a>
							</p>
						<?php endif; ?>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php echo esc_html( desk_t( 'Az utolsó küldés', 'The last send' ) ); ?></th>
					<td>
						<?php if ( null === $state['last'] ) : ?>
							<p class="description"><?php echo esc_html( desk_t( 'Még nem ment el semmi.', 'Nothing has been sent yet.' ) ); ?></p>
						<?php else : ?>
							<p>
								<?php echo esc_html( gmdate( 'Y-m-d H:i', (int) $state['last']['time'] ) ); ?>
								&middot; <?php echo esc_html( mode_word( (string) $state['last']['mode'] ) ); ?>
								&middot; <?php echo (int) $state['last']['count']; ?>
								&middot; <?php echo esc_html( sprintf( '%d %s', (int) $state['last']['code'], (string) $state['last']['message'] ) ); ?>
							</p>
						<?php endif; ?>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php echo esc_html( desk_t( 'Az utolsó tíz válasz', 'The last ten answers' ) ); ?></th>
					<td>
						<?php $logs = indexnow_logs(); ?>
						<?php if ( array() === $logs ) : ?>
							<p class="description"><?php echo esc_html( desk_t( 'Még nem ment el semmi.', 'Nothing has been sent yet.' ) ); ?></p>
						<?php else : ?>
							<table class="widefat striped change-table">
								<thead>
									<tr>
										<th><?php echo esc_html( desk_t( 'Idő', 'Time' ) ); ?></th>
										<th><?php echo esc_html( desk_t( 'Mód', 'Mode' ) ); ?></th>
										<th><?php echo esc_html( desk_t( 'Címek', 'Addresses' ) ); ?></th>
										<th><?php echo esc_html( desk_t( 'Válasz', 'Answer' ) ); ?></th>
									</tr>
								</thead>
								<tbody>
									<?php foreach ( $logs as $log ) : ?>
										<tr>
											<td><?php echo esc_html( gmdate( 'Y-m-d H:i', (int) ( $log['time'] ?? 0 ) ) ); ?></td>
											<td><?php echo esc_html( mode_word( (string) ( $log['mode'] ?? '' ) ) ); ?></td>
											<td><?php echo (int) ( $log['count'] ?? 0 ); ?></td>
											<td><?php echo esc_html( sprintf( '%d %s', (int) ( $log['code'] ?? 0 ), (string) ( $log['message'] ?? '' ) ) ); ?></td>
										</tr>
									<?php endforeach; ?>
								</tbody>
							</table>
						<?php endif; ?>
					</td>
				</tr>
			</table>

			<?php submit_button( desk_t( 'Beállítások mentése', 'Save Changes' ) ); ?>
		</form>

		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<?php wp_nonce_field( 'change_seo_indexnow_send' ); ?>
			<input type="hidden" name="action" value="change_seo_sitemap_send">
			<p class="description"><?php echo esc_html( desk_t( 'A legutolsó tíz cikk címe és a címlap megy el.', 'The addresses of the last ten stories go, and the front page.' ) ); ?></p>
			<?php submit_button( desk_t( 'Új cikkek küldése az IndexNow-nak', 'Send the new stories to IndexNow' ), 'secondary', 'submit', false ); ?>
		</form>
	</div>
	<?php
}
