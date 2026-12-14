<?php
/**
 * The settings of the plugin: the title pattern, the default description and
 * picture, the publisher, the sitemap and the robots lines.
 *
 * @package ChangeSeo
 */

declare( strict_types = 1 );

namespace ChangeSeo;

defined( 'ABSPATH' ) || exit;

/**
 * The settings of the plugin.
 */
function register_settings(): void {
	register_setting(
		'change_seo',
		'change_seo',
		array(
			'type'              => 'array',
			'sanitize_callback' => __NAMESPACE__ . '\\sanitize',
			'default'           => defaults(),
		)
	);
}
add_action( 'admin_init', __NAMESPACE__ . '\\register_settings' );

/**
 * Clean the settings of the form.
 *
 * Two screens write the same option, so a form names itself: the fields of
 * the other screen keep their value. A switch that is not in the form is not
 * in the settings either, which is how a box that is empty stays empty.
 *
 * @param mixed $value The settings as they came in.
 * @return array<string, mixed>
 */
function sanitize( $value ): array {
	$clean = settings();

	if ( ! is_array( $value ) ) {
		return $clean;
	}

	$form = isset( $value['_form'] ) ? sanitize_key( (string) $value['_form'] ) : 'general';

	$texts = array(
		'title_pattern'  => 'text',
		'site_suffix'    => 'text',
		'publisher_name' => 'text',
		'news_name'      => 'text',
		'publisher_logo' => 'url',
		'default_image'  => 'url',
		'default_desc'   => 'area',
		'robots_extra'   => 'area',
		'sitemap_custom' => 'area',
	);

	foreach ( $texts as $key => $kind ) {
		if ( ! array_key_exists( $key, $value ) ) {
			continue;
		}

		$raw = (string) $value[ $key ];

		if ( 'url' === $kind ) {
			$clean[ $key ] = esc_url_raw( $raw );
		} elseif ( 'area' === $kind ) {
			$clean[ $key ] = sanitize_textarea_field( $raw );
		} else {
			$clean[ $key ] = sanitize_text_field( $raw );
		}
	}

	if ( isset( $value['news_language'] ) ) {
		$clean['news_language'] = substr( sanitize_key( (string) $value['news_language'] ), 0, 2 );
	}

	if ( 'sitemap' === $form ) {
		foreach ( array( 'sitemap', 'sitemap_images', 'sitemap_news', 'sitemap_video', 'sitemap_rss', 'indexnow' ) as $key ) {
			$clean[ $key ] = empty( $value[ $key ] ) ? 0 : 1;
		}

		$size = (int) ( $value['sitemap_page_size'] ?? SITEMAP_SIZE );

		$clean['sitemap_page_size'] = max( SITEMAP_SIZE_MIN, min( SITEMAP_SIZE_MAX, $size > 0 ? $size : SITEMAP_SIZE ) );

		$hours = (int) ( $value['sitemap_news_hours'] ?? NEWS_HOURS );

		$clean['sitemap_news_hours'] = max( 1, min( NEWS_HOURS, $hours > 0 ? $hours : NEWS_HOURS ) );

		/* The screen says that it speaks about the two lists. A save that does
		   not say it keeps the lists the desk has, so a save from another
		   place cannot empty them by accident. */
		$lists = ! empty( $value['sitemap_lists_form'] );

		if ( $lists || array_key_exists( 'sitemap_types', $value ) ) {
			$clean['sitemap_types'] = array_values(
				array_filter(
					array_map( 'sanitize_key', (array) ( $value['sitemap_types'] ?? array() ) ),
					'post_type_exists'
				)
			);
		}

		if ( $lists || array_key_exists( 'sitemap_taxes', $value ) ) {
			$clean['sitemap_taxes'] = array_values(
				array_filter(
					array_map( 'sanitize_key', (array) ( $value['sitemap_taxes'] ?? array() ) ),
					'taxonomy_exists'
				)
			);
		}

		$news = array_values(
			array_filter(
				array_map( 'sanitize_key', (array) ( $value['sitemap_news_types'] ?? array() ) ),
				'post_type_exists'
			)
		);

		$clean['sitemap_news_types'] = array() === $news ? array( 'post' ) : $news;

		$priority = array();
		$change   = array();
		$allowed  = array( 'always', 'hourly', 'daily', 'weekly', 'monthly', 'yearly', 'never' );

		foreach ( (array) ( $value['sitemap_priority'] ?? array() ) as $type => $one ) {
			$type = sanitize_key( (string) $type );
			$one  = number_format( (float) $one, 1, '.', '' );

			if ( post_type_exists( $type ) ) {
				$priority[ $type ] = $one;
			}
		}

		foreach ( (array) ( $value['sitemap_changefreq'] ?? array() ) as $type => $one ) {
			$type = sanitize_key( (string) $type );

			if ( post_type_exists( $type ) && in_array( (string) $one, $allowed, true ) ) {
				$change[ $type ] = (string) $one;
			}
		}

		$clean['sitemap_priority']   = $priority;
		$clean['sitemap_changefreq'] = $change;

		if ( 1 === (int) $clean['indexnow'] && '' === (string) get_option( 'change_seo_indexnow_key', '' ) ) {
			indexnow_make_key();
		}
	} else {
		$clean['noindex_reader'] = empty( $value['noindex_reader'] ) ? 0 : 1;
		$clean['auto']           = empty( $value['auto'] ) ? 0 : 1;
		$clean['auto_keyword']   = empty( $value['auto_keyword'] ) ? 0 : 1;
	}

	if ( '' === trim( (string) $clean['title_pattern'] ) ) {
		$clean['title_pattern'] = (string) defaults()['title_pattern'];
	}

	return $clean;
}

/**
 * The menu line of the settings, under Articles.
 */
function settings_menu(): void {
	add_submenu_page(
		'edit.php',
		desk_t( 'Keresőoptimalizálás', 'SEO settings' ),
		desk_t( 'Keresőoptimalizálás', 'SEO settings' ),
		'manage_options',
		'paper-seo',
		__NAMESPACE__ . '\\screen_settings'
	);
}
add_action( 'admin_menu', __NAMESPACE__ . '\\settings_menu', 12 );

/**
 * The settings screen.
 */
function screen_settings(): void {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html( desk_t( 'Nincs jogod ehhez az oldalhoz.', 'You are not allowed to see this page.' ) ) );
	}

	$settings = settings();

	?>
	<div class="wrap change-desk">
		<h1><?php echo esc_html( desk_t( 'Keresőoptimalizálás', 'SEO settings' ) ); ?></h1>

		<?php if ( owner() ) : ?>
			<div class="notice notice-warning">
				<p><?php echo esc_html( desk_t( 'Egy másik SEO bővítmény dolgozik az oldalon. Ez a bővítmény nem ír a fejrészbe.', 'Another SEO plugin runs on this site. This plugin writes nothing into the head.' ) ); ?></p>
			</div>
		<?php endif; ?>

		<p class="change-muted">
			<?php echo esc_html( desk_t( 'A fejléc a WordPress fejrészén keresztül kapja a címkéket. Ha a téma nem hívja azt, a bővítmény a </head> elé teszi őket.', 'The head gets the tags through the WordPress head hook. If the theme calls no head hook, the plugin puts them before </head>.' ) ); ?>
			<a href="<?php echo esc_url( admin_url( 'edit.php?page=paper-seo-audit' ) ); ?>"><?php echo esc_html( desk_t( 'Oldalvizsgálat', 'Site audit' ) ); ?></a>
		</p>

		<form method="post" action="options.php">
			<?php settings_fields( 'change_seo' ); ?>
			<input type="hidden" name="change_seo[_form]" value="general">

			<h2><?php echo esc_html( desk_t( 'Cím és leírás', 'Title and description' ) ); ?></h2>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><label for="change-seo-pattern"><?php echo esc_html( desk_t( 'A cím mintája', 'The title pattern' ) ); ?></label></th>
					<td>
						<input type="text" id="change-seo-pattern" class="regular-text" name="change_seo[title_pattern]" value="<?php echo esc_attr( (string) $settings['title_pattern'] ); ?>">
						<p class="description"><?php echo esc_html( desk_t( 'Helyőrzők: {title}, {paper}, {site}.', 'Placeholders: {title}, {paper}, {site}.' ) ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="change-seo-suffix"><?php echo esc_html( desk_t( 'Az oldal neve a cím után', 'The site name suffix' ) ); ?></label></th>
					<td>
						<input type="text" id="change-seo-suffix" class="regular-text" name="change_seo[site_suffix]" value="<?php echo esc_attr( (string) $settings['site_suffix'] ); ?>" placeholder="<?php echo esc_attr( paper_name( paper() ) ); ?>">
						<p class="description"><?php echo esc_html( desk_t( 'A cím végére kerül, ha a minta nem nevezi meg az oldalt.', 'It goes after the title when the pattern does not name the site.' ) ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="change-seo-desc"><?php echo esc_html( desk_t( 'Alapértelmezett leírás', 'Default description' ) ); ?></label></th>
					<td>
						<textarea id="change-seo-desc" class="large-text" rows="3" name="change_seo[default_desc]"><?php echo esc_textarea( (string) $settings['default_desc'] ); ?></textarea>
						<p class="description"><?php echo esc_html( desk_t( 'A címlapon és a listákon, ha a cikknek nincs saját leírása.', 'On the front page and the lists, when a story has no description of its own.' ) ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="change-seo-image"><?php echo esc_html( desk_t( 'Alapértelmezett kép', 'Default picture' ) ); ?></label></th>
					<td>
						<input type="text" id="change-seo-image" class="large-text" name="change_seo[default_image]" value="<?php echo esc_attr( (string) $settings['default_image'] ); ?>">
						<p class="description"><?php echo esc_html( desk_t( 'A megosztási kártya képe, ha a cikknek nincs sajátja.', 'The picture of the share card when the story has none.' ) ); ?></p>
					</td>
				</tr>
			</table>

			<h2><?php echo esc_html( desk_t( 'Kiadó', 'Publisher' ) ); ?></h2>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><label for="change-seo-publisher"><?php echo esc_html( desk_t( 'A kiadó neve', 'The publisher name' ) ); ?></label></th>
					<td>
						<input type="text" id="change-seo-publisher" class="regular-text" name="change_seo[publisher_name]" value="<?php echo esc_attr( (string) $settings['publisher_name'] ); ?>" placeholder="<?php echo esc_attr( paper_name( paper() ) ); ?>">
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="change-seo-logo"><?php echo esc_html( desk_t( 'A kiadó emblémája', 'The publisher logo' ) ); ?></label></th>
					<td>
						<input type="text" id="change-seo-logo" class="large-text" name="change_seo[publisher_logo]" value="<?php echo esc_attr( (string) $settings['publisher_logo'] ); ?>">
						<p class="description"><?php echo esc_html( desk_t( 'A cikk adatsémájában jelenik meg.', 'It appears in the schema of a story.' ) ); ?></p>
					</td>
				</tr>
			</table>

			<h2><?php echo esc_html( desk_t( 'Kereső és robotok', 'Search and robots' ) ); ?></h2>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><?php echo esc_html( desk_t( 'Oldaltérkép', 'Sitemap' ) ); ?></th>
					<td>
						<p>
							<?php echo 1 === (int) $settings['sitemap'] ? esc_html( desk_t( 'Bekapcsolva.', 'On.' ) ) : esc_html( desk_t( 'Kikapcsolva.', 'Off.' ) ); ?>
							<a href="<?php echo esc_url( admin_url( 'edit.php?page=paper-sitemaps' ) ); ?>"><?php echo esc_html( desk_t( 'Oldaltérképek', 'Sitemaps' ) ); ?></a>
						</p>
						<p class="description"><?php echo esc_html( desk_t( 'A kapcsoló, a hírek, a filmek és a saját címek a saját oldalukon vannak.', 'The switch, the news, the films and the own addresses live on their own screen.' ) ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php echo esc_html( desk_t( 'Olvasói oldalak', 'Reader pages' ) ); ?></th>
					<td>
						<label>
							<input type="checkbox" name="change_seo[noindex_reader]" value="1" <?php checked( 1, (int) $settings['noindex_reader'] ); ?>>
							<?php echo esc_html( desk_t( 'A fiók és a mentett cikkek oldala ne kerüljön a keresőbe', 'Keep the account and the saved stories out of the search engines' ) ); ?>
						</label>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="change-seo-robots"><?php echo esc_html( desk_t( 'További robots.txt sorok', 'Extra robots.txt lines' ) ); ?></label></th>
					<td>
						<textarea id="change-seo-robots" class="large-text" rows="4" name="change_seo[robots_extra]"><?php echo esc_textarea( (string) $settings['robots_extra'] ); ?></textarea>
						<p class="description"><?php echo esc_html( desk_t( 'Az oldaltérkép sora magától bekerül.', 'The sitemap line is added by itself.' ) ); ?></p>
					</td>
				</tr>
			</table>

			<h2><?php echo esc_html( desk_t( 'Automatika', 'Automatic' ) ); ?></h2>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><?php echo esc_html( desk_t( 'Írás megjelenéskor', 'Fill on publish' ) ); ?></th>
					<td>
						<label>
							<input type="checkbox" name="change_seo[auto]" value="1" <?php checked( 1, (int) $settings['auto'] ); ?>>
							<?php echo esc_html( desk_t( 'A cím, a leírás, az adatséma, a kép és az alt szöveg magától bekerül, ha üres', 'The title, the description, the schema, the picture and the alt text fill themselves when empty' ) ); ?>
						</label>
						<p class="description"><?php echo esc_html( desk_t( 'A szerkesztő által beírt érték megmarad. Az importált és a REST-en jövő cikk is megkapja.', 'A value the editor typed stays. An imported story and a story from the REST interface get it too.' ) ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php echo esc_html( desk_t( 'Fókusz kulcsszó', 'Focus keyword' ) ); ?></th>
					<td>
						<label>
							<input type="checkbox" name="change_seo[auto_keyword]" value="1" <?php checked( 1, (int) $settings['auto_keyword'] ); ?>>
							<?php echo esc_html( desk_t( 'A bővítmény válasszon kulcsszót a címből, ha üres', 'The plugin picks a keyword from the title when it is empty' ) ); ?>
						</label>
						<p class="description"><?php echo esc_html( desk_t( 'Előbb a címke, aztán a rovat neve, végül a cím első szavai.', 'A tag first, then the category name, then the first words of the title.' ) ); ?></p>
					</td>
				</tr>
			</table>

			<?php submit_button(); ?>
		</form>
	</div>
	<?php
}
