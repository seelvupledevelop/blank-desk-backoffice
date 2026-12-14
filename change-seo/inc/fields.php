<?php
/**
 * The fields of a story: the search title, the description, the focus keyword,
 * the canonical, the robots switch and the schema type.
 *
 * @package ChangeSeo
 */

declare( strict_types = 1 );

namespace ChangeSeo;

defined( 'ABSPATH' ) || exit;

/**
 * The sheet of the desk on the screens of the plugin and the story editors.
 */
function admin_assets(): void {
	$page   = isset( $_GET['page'] ) ? sanitize_key( (string) wp_unslash( $_GET['page'] ) ) : '';
	$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
	$ours   = in_array( $page, array( 'paper-seo', 'paper-seo-audit', 'paper-sitemaps' ), true );
	$ids    = array( 'edit-post', 'post', 'edit-page', 'page', 'edit-change_ad', 'change_ad', 'edit-podcast', 'podcast' );
	$story  = $screen instanceof \WP_Screen && in_array( $screen->id, $ids, true );

	if ( ! $ours && ! $story ) {
		return;
	}

	if ( ! wp_style_is( 'change-desk', 'registered' ) ) {
		wp_register_style( 'change-desk', asset( 'backoffice.css' ), array(), CHANGE_SEO_VERSION );
	}

	wp_enqueue_style( 'change-desk' );
}
add_action( 'admin_enqueue_scripts', __NAMESPACE__ . '\\admin_assets' );

/**
 * The box on the story and the page screens.
 */
function add_box(): void {
	foreach ( types() as $type ) {
		add_meta_box(
			'change_seo_fields',
			desk_t( 'Keresőoptimalizálás', 'Search engine optimisation' ),
			__NAMESPACE__ . '\\box',
			$type,
			'normal',
			'high'
		);
	}
}
add_action( 'add_meta_boxes', __NAMESPACE__ . '\\add_box' );

/**
 * The fields of the box.
 *
 * @param \WP_Post $post Story.
 */
function box( \WP_Post $post ): void {
	$title     = (string) get_post_meta( $post->ID, META_TITLE, true );
	$desc      = (string) get_post_meta( $post->ID, META_DESC, true );
	$keyword   = (string) get_post_meta( $post->ID, META_KEYWORD, true );
	$canonical = (string) get_post_meta( $post->ID, META_CANONICAL, true );
	$image     = (string) get_post_meta( $post->ID, META_OG_IMAGE, true );
	$schema    = (string) get_post_meta( $post->ID, META_SCHEMA, true );
	$schema    = in_array( $schema, SCHEMAS, true ) ? $schema : ( 'page' === $post->post_type ? 'WebPage' : 'NewsArticle' );
	$noindex   = '1' === (string) get_post_meta( $post->ID, META_NOINDEX, true );
	$sitemap   = '1' === (string) get_post_meta( $post->ID, META_SITEMAP, true );
	$paid      = '1' === (string) get_post_meta( $post->ID, META_PAID, true );

	wp_nonce_field( 'change_seo_fields', 'change_seo_nonce' );

	?>
	<div class="change-seo-grid">
		<p class="change-seo-field">
			<label for="change-seo-title"><strong><?php echo esc_html( desk_t( 'Kereső cím', 'Search title' ) ); ?></strong></label>
			<input type="text" id="change-seo-title" name="change_seo_title" class="widefat"
				value="<?php echo esc_attr( $title ); ?>"
				placeholder="<?php echo esc_attr( search_title( $post->ID ) ); ?>">
			<span class="description"><?php echo esc_html( desk_t( 'Üresen a minta: cím — lap, 60 betűig.', 'Empty, the pattern writes it: title — paper, up to 60 characters.' ) ); ?></span>
		</p>

		<p class="change-seo-field">
			<label for="change-seo-desc"><strong><?php echo esc_html( desk_t( 'Leírás', 'Description' ) ); ?></strong></label>
			<textarea id="change-seo-desc" name="change_seo_desc" class="widefat" rows="3"
				placeholder="<?php echo esc_attr( wp_trim_words( wp_strip_all_tags( (string) $post->post_excerpt ), 30, '…' ) ); ?>"><?php echo esc_textarea( $desc ); ?></textarea>
			<span class="description"><?php echo esc_html( desk_t( 'Üresen a bevezető, majd a szöveg első szavai. 160 betűig.', 'Empty, the lead, then the first words of the text. Up to 160 characters.' ) ); ?></span>
		</p>

		<p class="change-seo-field">
			<label for="change-seo-keyword"><strong><?php echo esc_html( desk_t( 'Fókusz kulcsszó', 'Focus keyword' ) ); ?></strong></label>
			<input type="text" id="change-seo-keyword" name="change_seo_keyword" class="regular-text"
				value="<?php echo esc_attr( $keyword ); ?>">
		</p>

		<p class="change-seo-field">
			<label for="change-seo-canonical"><strong><?php echo esc_html( desk_t( 'Kanonikus hivatkozás', 'Canonical address' ) ); ?></strong></label>
			<input type="text" id="change-seo-canonical" name="change_seo_canonical" class="widefat"
				value="<?php echo esc_attr( $canonical ); ?>"
				placeholder="<?php echo esc_attr( (string) get_permalink( $post->ID ) ); ?>">
			<span class="description"><?php echo esc_html( desk_t( 'Csak akkor kell, ha a cikk másutt is megjelent.', 'Only when the story lives somewhere else too.' ) ); ?></span>
		</p>

		<p class="change-seo-field">
			<label for="change-seo-image"><strong><?php echo esc_html( desk_t( 'Kép a megosztáshoz', 'Picture of the share card' ) ); ?></strong></label>
			<input type="text" id="change-seo-image" name="change_seo_og_image" class="widefat"
				value="<?php echo esc_attr( $image ); ?>">
			<span class="description"><?php echo esc_html( desk_t( 'Üresen a cikk képe, majd az alapértelmezett kép.', 'Empty, the picture of the story, then the default picture.' ) ); ?></span>
		</p>

		<p class="change-seo-field">
			<label for="change-seo-schema"><strong><?php echo esc_html( desk_t( 'Adatséma típusa', 'Schema type' ) ); ?></strong></label>
			<select id="change-seo-schema" name="change_seo_schema">
				<?php foreach ( SCHEMAS as $one ) : ?>
					<option value="<?php echo esc_attr( $one ); ?>" <?php selected( $schema, $one ); ?>><?php echo esc_html( $one ); ?></option>
				<?php endforeach; ?>
			</select>
		</p>

		<p class="change-seo-field">
			<label class="change-seo-check">
				<input type="checkbox" name="change_seo_noindex" value="1" <?php checked( $noindex ); ?>>
				<?php echo esc_html( desk_t( 'Ne kerüljön a keresőbe', 'Keep this page out of the search engines' ) ); ?>
			</label>
		</p>

		<p class="change-seo-field">
			<label class="change-seo-check">
				<input type="checkbox" name="change_seo_sitemap" value="1" <?php checked( $sitemap ); ?>>
				<?php echo esc_html( desk_t( 'Ne kerüljön az oldaltérképbe', 'Keep this page out of the sitemap' ) ); ?>
			</label>
			<span class="description"><?php echo esc_html( desk_t( 'A kereső továbbra is látja; csak az oldaltérkép hagyja ki.', 'The search engine still sees it; only the sitemap leaves it out.' ) ); ?></span>
		</p>

		<p class="change-seo-field">
			<label class="change-seo-check">
				<input type="checkbox" name="change_seo_paid" value="1" <?php checked( $paid ); ?>>
				<?php echo esc_html( desk_t( 'Fizető cikk', 'Paid story' ) ); ?>
			</label>
			<span class="description">
				<?php echo esc_html( desk_t( 'A Google News ezt a jelölést olvassa. A fizetőfal is bejelöli magától.', 'Google News reads this mark. The wall marks a story by itself too.' ) ); ?>
				<?php if ( ! $paid && wall_paid( (int) $post->ID ) ) : ?>
					<strong><?php echo esc_html( desk_t( 'A fizetőfal miatt fizetőnek számít.', 'The wall makes it a paid story.' ) ); ?></strong>
				<?php endif; ?>
			</span>
		</p>
	</div>

	<?php echo panel( $post ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the panel escapes its words. ?>
	<?php
}

/**
 * Keep the fields of the box.
 *
 * @param int      $post_id Story.
 * @param \WP_Post $post    Story.
 */
function save( int $post_id, \WP_Post $post ): void {
	unset( $post );

	if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
		return;
	}

	if ( wp_is_post_revision( $post_id ) ) {
		return;
	}

	if ( ! isset( $_POST['change_seo_nonce'] ) ) {
		return;
	}

	$nonce = sanitize_text_field( (string) wp_unslash( $_POST['change_seo_nonce'] ) );

	if ( ! wp_verify_nonce( $nonce, 'change_seo_fields' ) ) {
		return;
	}

	if ( ! current_user_can( 'edit_post', $post_id ) ) {
		return;
	}

	$texts = array(
		META_TITLE   => isset( $_POST['change_seo_title'] ) ? sanitize_text_field( (string) wp_unslash( $_POST['change_seo_title'] ) ) : '',
		META_DESC    => isset( $_POST['change_seo_desc'] ) ? sanitize_textarea_field( (string) wp_unslash( $_POST['change_seo_desc'] ) ) : '',
		META_KEYWORD => isset( $_POST['change_seo_keyword'] ) ? sanitize_text_field( (string) wp_unslash( $_POST['change_seo_keyword'] ) ) : '',
	);

	foreach ( $texts as $key => $value ) {
		if ( '' === trim( $value ) ) {
			delete_post_meta( $post_id, $key );
		} else {
			update_post_meta( $post_id, $key, $value );
		}
	}

	$addresses = array(
		META_CANONICAL => isset( $_POST['change_seo_canonical'] ) ? esc_url_raw( (string) wp_unslash( $_POST['change_seo_canonical'] ) ) : '',
		META_OG_IMAGE  => isset( $_POST['change_seo_og_image'] ) ? esc_url_raw( (string) wp_unslash( $_POST['change_seo_og_image'] ) ) : '',
	);

	foreach ( $addresses as $key => $value ) {
		if ( '' === trim( $value ) ) {
			delete_post_meta( $post_id, $key );
		} else {
			update_post_meta( $post_id, $key, $value );
		}
	}

	$schema = isset( $_POST['change_seo_schema'] ) ? sanitize_key( (string) wp_unslash( $_POST['change_seo_schema'] ) ) : '';
	$schema = '' !== $schema ? $schema : '';
	$match  = '';

	foreach ( SCHEMAS as $one ) {
		if ( strtolower( $one ) === $schema ) {
			$match = $one;
		}
	}

	if ( '' === $match ) {
		delete_post_meta( $post_id, META_SCHEMA );
	} else {
		update_post_meta( $post_id, META_SCHEMA, $match );
	}

	if ( isset( $_POST['change_seo_noindex'] ) ) {
		update_post_meta( $post_id, META_NOINDEX, '1' );
	} else {
		delete_post_meta( $post_id, META_NOINDEX );
	}

	if ( isset( $_POST['change_seo_sitemap'] ) ) {
		update_post_meta( $post_id, META_SITEMAP, '1' );
	} else {
		delete_post_meta( $post_id, META_SITEMAP );
	}

	if ( isset( $_POST['change_seo_paid'] ) ) {
		update_post_meta( $post_id, META_PAID, '1' );
	} else {
		delete_post_meta( $post_id, META_PAID );
	}
}
add_action( 'save_post', __NAMESPACE__ . '\\save', 10, 2 );
