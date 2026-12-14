<?php
/**
 * The direct adverts of the desk: an advert is a post with a place, a picture
 * or a short text, a link and the days it runs.
 *
 * The type and its keys are the same as the ones the paper theme used, so an
 * old advert keeps its place, its dates and its numbers. A theme that already
 * carries the type wins, and this file steps back.
 *
 * @package ChangeAds
 */

declare( strict_types = 1 );

namespace ChangeAds;

defined( 'ABSPATH' ) || exit;

/** The advert type. */
const AD_TYPE = 'change_ad';

/** The fields of an advert. */
const META_AD_POSITION = '_ad_position';
const META_AD_IMAGE    = '_ad_image';
const META_AD_HTML     = '_ad_html';
const META_AD_URL      = '_ad_url';
const META_AD_BRAND    = '_ad_brand';
const META_AD_START    = '_ad_start';
const META_AD_END      = '_ad_end';
const META_AD_HOUSE    = '_ad_house';
const META_AD_VIEWS    = '_ad_views';
const META_AD_CLICKS   = '_ad_clicks';
const META_AD_FORMAT   = '_ad_format';
const META_AD_VIDEO    = '_ad_video';
const META_AD_POSTER   = '_ad_poster';
const META_AD_MOTION   = '_ad_motion';
const META_AD_WHERE    = '_ad_where';
const META_AD_WHERE_IDS = '_ad_where_ids';
const META_AD_PRIORITY = '_ad_priority';
const META_AD_LANGS    = '_ad_langs';
const META_AD_EDITIONS = '_ad_editions';

/**
 * Did this plugin make the advert type?
 */
function owns_adverts(): bool {
	return ! empty( $GLOBALS['change_ads_owns_adverts'] );
}

/**
 * The places of the page where a direct advert can run.
 *
 * @return array<string, string>
 */
function direct_places(): array {
	return array(
		'header'  => desk_t( 'A lap teteje, a fejléc alatt', 'Top of the page, under the header' ),
		'front'   => desk_t( 'Címlap, a friss hírek alatt', 'Front page, under the latest stories' ),
		'section' => desk_t( 'Rovatoldal, a kiemelt cikk alatt', 'Section page, under the lead story' ),
		'article' => desk_t( 'Cikk, a második bekezdés után', 'Story, after the second paragraph' ),
		'footer'  => desk_t( 'Lap alja, a lábléc fölött', 'Foot of the page, above the footer' ),
	);
}

/**
 * The advert type and its screen.
 */
function register_adverts(): void {
	if ( post_type_exists( AD_TYPE ) ) {
		$GLOBALS['change_ads_owns_adverts'] = false;

		return;
	}

	register_post_type(
		AD_TYPE,
		array(
			'labels'          => array(
				'name'               => desk_t( 'Hirdetések', 'Adverts' ),
				'singular_name'      => desk_t( 'Hirdetés', 'Advert' ),
				'add_new'            => desk_t( 'Új hirdetés', 'New advert' ),
				'add_new_item'       => desk_t( 'Új hirdetés', 'Add an advert' ),
				'edit_item'          => desk_t( 'Hirdetés szerkesztése', 'Edit the advert' ),
				'new_item'           => desk_t( 'Új hirdetés', 'New advert' ),
				'view_item'          => desk_t( 'Hirdetés megtekintése', 'See the advert' ),
				'search_items'       => desk_t( 'Hirdetés keresése', 'Search adverts' ),
				'not_found'          => desk_t( 'Nincs hirdetés', 'No advert yet' ),
				'not_found_in_trash' => desk_t( 'Nincs hirdetés a kukában', 'No advert in the bin' ),
				'menu_name'          => desk_t( 'Hirdetések', 'Adverts' ),
			),
			'description'     => desk_t( 'A lap saját hirdetései.', 'The own adverts of the paper.' ),
			'public'          => false,
			'show_ui'         => true,
			'show_in_menu'    => 'edit.php',
			'show_in_rest'    => false,
			'supports'        => array( 'title' ),
			'capability_type' => 'post',
			'map_meta_cap'    => true,
		)
	);

	$GLOBALS['change_ads_owns_adverts'] = true;
}
add_action( 'init', __NAMESPACE__ . '\\register_adverts', 20 );

/**
 * The box of an advert.
 *
 * @param \WP_Post $post Advert.
 */
function advert_box( \WP_Post $post ): void {
	wp_nonce_field( 'change_ad', 'change_ad_nonce' );

	$position = (string) get_post_meta( $post->ID, META_AD_POSITION, true );
	$brand    = (string) get_post_meta( $post->ID, META_AD_BRAND, true );
	$image    = (string) get_post_meta( $post->ID, META_AD_IMAGE, true );
	$html     = (string) get_post_meta( $post->ID, META_AD_HTML, true );
	$url      = (string) get_post_meta( $post->ID, META_AD_URL, true );
	$start    = (string) get_post_meta( $post->ID, META_AD_START, true );
	$end      = (string) get_post_meta( $post->ID, META_AD_END, true );
	$format   = island_format( $post );
	$video    = (string) get_post_meta( $post->ID, META_AD_VIDEO, true );
	$poster   = (string) get_post_meta( $post->ID, META_AD_POSTER, true );
	$motion   = (string) get_post_meta( $post->ID, META_AD_MOTION, true );
	$where    = (string) get_post_meta( $post->ID, META_AD_WHERE, true );
	$where_id = (string) get_post_meta( $post->ID, META_AD_WHERE_IDS, true );
	$priority = island_priority( $post );
	$house    = '1' === (string) get_post_meta( $post->ID, META_AD_HOUSE, true );
	$views    = (int) get_post_meta( $post->ID, META_AD_VIEWS, true );
	$clicks   = (int) get_post_meta( $post->ID, META_AD_CLICKS, true );
	?>
	<p>
		<label for="ad_position"><b><?php echo esc_html( desk_t( 'Hely', 'Place' ) ); ?></b></label><br>
		<select id="ad_position" name="ad_position">
			<?php foreach ( direct_places() as $key => $label ) : ?>
				<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $position, $key ); ?>><?php echo esc_html( $label ); ?></option>
			<?php endforeach; ?>
		</select>
	</p>
	<p>
		<label for="ad_brand"><b><?php echo esc_html( desk_t( 'Hirdető neve', 'The name of the advertiser' ) ); ?></b></label><br>
		<input type="text" class="widefat" id="ad_brand" name="ad_brand" value="<?php echo esc_attr( $brand ); ?>">
	</p>
	<p>
		<label for="ad_image"><b><?php echo esc_html( desk_t( 'Kép címe', 'Picture address' ) ); ?></b></label><br>
		<input type="url" class="widefat" id="ad_image" name="ad_image" value="<?php echo esc_attr( $image ); ?>" placeholder="https://…/advert.jpg">
	</p>
	<p>
		<label for="ad_html"><b><?php echo esc_html( desk_t( 'Vagy rövid szöveg', 'Or a short text' ) ); ?></b></label><br>
		<textarea class="widefat" rows="3" id="ad_html" name="ad_html"><?php echo esc_textarea( $html ); ?></textarea>
	</p>
	<p>
		<label for="ad_url"><b><?php echo esc_html( desk_t( 'Hova visz a kattintás', 'Where a click goes' ) ); ?></b></label><br>
		<input type="url" class="widefat" id="ad_url" name="ad_url" value="<?php echo esc_attr( $url ); ?>">
	</p>
	<?php island_form_rows( $post ); ?>
	<p style="display:flex;gap:1.5em;flex-wrap:wrap">
		<span>
			<label for="ad_start"><b><?php echo esc_html( desk_t( 'Kezdete', 'First day' ) ); ?></b></label><br>
			<input type="date" id="ad_start" name="ad_start" value="<?php echo esc_attr( $start ); ?>">
		</span>
		<span>
			<label for="ad_end"><b><?php echo esc_html( desk_t( 'Utolsó napja', 'Last day' ) ); ?></b></label><br>
			<input type="date" id="ad_end" name="ad_end" value="<?php echo esc_attr( $end ); ?>">
		</span>
	</p>
	<p>
		<label><input type="checkbox" name="ad_house" value="1" <?php checked( $house ); ?>>
			<?php echo esc_html( desk_t( 'Saját hirdetés, nem fizet', 'Own advert, not paid' ) ); ?></label>
	</p>
	<p class="description">
		<?php
		echo esc_html(
			sprintf(
				/* translators: 1: views, 2: clicks. */
				desk_t( 'Megtekintés: %1$d · Kattintás: %2$d', 'Views: %1$d · Clicks: %2$d' ),
				$views,
				$clicks
			)
		);
		?>
	</p>
	<?php
}

/**
 * The rows of an island: the form, the video, the moving background, the
 * pages and the weight. The own box and the island box of a theme that keeps
 * the advert type both print these.
 *
 * @param \WP_Post $post Advert.
 */
function island_form_rows( \WP_Post $post ): void {
	$format   = island_format( $post );
	$video    = (string) get_post_meta( $post->ID, META_AD_VIDEO, true );
	$poster   = (string) get_post_meta( $post->ID, META_AD_POSTER, true );
	$motion   = (string) get_post_meta( $post->ID, META_AD_MOTION, true );
	$where    = (string) get_post_meta( $post->ID, META_AD_WHERE, true );
	$where_id = (string) get_post_meta( $post->ID, META_AD_WHERE_IDS, true );
	$priority = island_priority( $post );
	$langs    = code_pieces( (string) get_post_meta( $post->ID, META_AD_LANGS, true ) );
	$editions = code_pieces( (string) get_post_meta( $post->ID, META_AD_EDITIONS, true ) );
	?>
	<p>
		<label for="ad_format"><b><?php echo esc_html( desk_t( 'Forma', 'Form' ) ); ?></b></label><br>
		<select id="ad_format" name="ad_format" class="widefat">
			<?php foreach ( island_formats() as $key => $label ) : ?>
				<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $format, $key ); ?>><?php echo esc_html( $label ); ?></option>
			<?php endforeach; ?>
		</select>
	</p>
	<p>
		<label for="ad_video"><b><?php echo esc_html( desk_t( 'Videó címe', 'Video address' ) ); ?></b></label><br>
		<input type="url" class="widefat" id="ad_video" name="ad_video" value="<?php echo esc_attr( $video ); ?>" placeholder="https://…/film.mp4">
		<span class="description"><?php echo esc_html( desk_t( 'mp4 vagy webm, vagy YouTube / Vimeo hivatkozás. A videó halkan, ismételve, magától indul, amikor a látómezőbe ér.', 'mp4 or webm, or a YouTube / Vimeo link. The video plays muted, in a loop, when it comes into view.' ) ); ?></span>
	</p>
	<p>
		<label for="ad_poster"><b><?php echo esc_html( desk_t( 'Kép a videó előtt', 'Picture before the video' ) ); ?></b></label><br>
		<input type="url" class="widefat" id="ad_poster" name="ad_poster" value="<?php echo esc_attr( $poster ); ?>" placeholder="https://…/elso-kep.jpg">
	</p>
	<p>
		<label for="ad_motion"><b><?php echo esc_html( desk_t( 'Mozgó háttér', 'Moving background' ) ); ?></b></label><br>
		<select id="ad_motion" name="ad_motion" class="widefat">
			<?php foreach ( island_motions() as $key => $label ) : ?>
				<option value="<?php echo esc_attr( $key ); ?>" <?php selected( '' === $motion ? 'drift' : $motion, $key ); ?>><?php echo esc_html( $label ); ?></option>
			<?php endforeach; ?>
		</select>
	</p>
	<p>
		<label for="ad_where"><b><?php echo esc_html( desk_t( 'Melyik oldalon', 'Where it runs' ) ); ?></b></label><br>
		<select id="ad_where" name="ad_where" class="widefat">
			<?php foreach ( island_wheres() as $key => $label ) : ?>
				<option value="<?php echo esc_attr( $key ); ?>" <?php selected( '' === $where ? 'all' : $where, $key ); ?>><?php echo esc_html( $label ); ?></option>
			<?php endforeach; ?>
		</select>
		<span class="description"><?php echo esc_html( desk_t( 'Rovat, cikk vagy oldal esetén az azonosítók szűkítik a helyet. Üresen minden ilyen oldal.', 'For a section, story or page the ids narrow the place. Empty means every such page.' ) ); ?></span>
	</p>
	<p>
		<label for="ad_where_ids"><b><?php echo esc_html( desk_t( 'Azonosítók', 'Ids' ) ); ?></b></label><br>
		<input type="text" class="widefat" id="ad_where_ids" name="ad_where_ids" value="<?php echo esc_attr( $where_id ); ?>" placeholder="55, 61">
	</p>
	<p>
		<label for="ad_priority"><b><?php echo esc_html( desk_t( 'Súly', 'Priority' ) ); ?></b></label><br>
		<input type="number" min="1" max="10" step="1" id="ad_priority" name="ad_priority" value="<?php echo esc_attr( (string) $priority ); ?>">
		<span class="description"><?php echo esc_html( desk_t( '1-től 10-ig. Egy helyen a nagyobb számú hirdetés látszik.', 'From 1 to 10. On one place the advert with the higher number shows.' ) ); ?></span>
	</p>
	<p>
		<label for="ad_langs"><b><?php echo esc_html( desk_t( 'Nyelvek', 'Languages' ) ); ?></b></label><br>
		<select id="ad_langs" name="ad_langs[]" multiple size="6" style="min-width:18em">
			<?php foreach ( language_list() as $code => $label ) : ?>
				<option value="<?php echo esc_attr( (string) $code ); ?>" <?php echo in_array( strtolower( (string) $code ), $langs, true ) ? 'selected' : ''; ?>>
					<?php echo esc_html( (string) $label . ' (' . (string) $code . ')' ); ?>
				</option>
			<?php endforeach; ?>
		</select>
		<span class="description"><?php echo esc_html( desk_t( 'Kiválasztás nélkül minden nyelven fut. Ctrl vagy Cmd a többhöz.', 'No choice runs in every language. Ctrl or Cmd picks more than one.' ) ); ?></span>
	</p>
	<p>
		<label for="ad_editions"><b><?php echo esc_html( desk_t( 'Kiadások', 'Editions' ) ); ?></b></label><br>
		<select id="ad_editions" name="ad_editions[]" multiple size="6" style="min-width:18em">
			<?php foreach ( edition_list_desk() as $slug => $label ) : ?>
				<option value="<?php echo esc_attr( (string) $slug ); ?>" <?php echo in_array( strtolower( (string) $slug ), $editions, true ) ? 'selected' : ''; ?>>
					<?php echo esc_html( (string) $label . ' (' . (string) $slug . ')' ); ?>
				</option>
			<?php endforeach; ?>
		</select>
		<span class="description"><?php echo esc_html( desk_t( 'Kiválasztás nélkül minden kiadásban fut. A kiadásokat a Hirdetés beállításainál írod be.', 'No choice runs in every edition. The editions are written on the Advertising settings.' ) ); ?></span>
	</p>
	<?php
}

/**
 * The island box of a desk whose theme keeps the advert type: the theme shows
 * its own rows, this box adds the island rows.
 *
 * @param \WP_Post $post Advert.
 */
function island_box( \WP_Post $post ): void {
	wp_nonce_field( 'change_ad_island_fields', 'change_ad_island_fields_nonce' );
	island_form_rows( $post );
}

/**
 * Save the island rows of the island box.
 *
 * @param int $post_id Advert.
 */
function save_island_box( int $post_id ): void {
	if ( ! isset( $_POST['change_ad_island_fields_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( (string) $_POST['change_ad_island_fields_nonce'] ) ), 'change_ad_island_fields' ) ) {
		return;
	}

	if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || ! current_user_can( 'edit_post', $post_id ) ) {
		return;
	}

	$formats = island_formats();
	$format  = isset( $_POST['ad_format'] ) ? sanitize_key( (string) wp_unslash( $_POST['ad_format'] ) ) : 'image';

	update_post_meta( $post_id, META_AD_FORMAT, isset( $formats[ $format ] ) ? $format : 'image' );

	$video  = isset( $_POST['ad_video'] ) ? esc_url_raw( (string) wp_unslash( $_POST['ad_video'] ) ) : '';
	$source = video_source( $video );

	update_post_meta( $post_id, META_AD_VIDEO, '' === $source[0] ? '' : $video );
	update_post_meta( $post_id, META_AD_POSTER, isset( $_POST['ad_poster'] ) ? esc_url_raw( (string) wp_unslash( $_POST['ad_poster'] ) ) : '' );

	$motions = island_motions();
	$motion  = isset( $_POST['ad_motion'] ) ? sanitize_key( (string) wp_unslash( $_POST['ad_motion'] ) ) : 'drift';

	update_post_meta( $post_id, META_AD_MOTION, isset( $motions[ $motion ] ) ? $motion : 'drift' );

	$wheres = island_wheres();
	$where  = isset( $_POST['ad_where'] ) ? sanitize_key( (string) wp_unslash( $_POST['ad_where'] ) ) : 'all';

	update_post_meta( $post_id, META_AD_WHERE, isset( $wheres[ $where ] ) ? $where : 'all' );

	$ids = array();

	foreach ( preg_split( '/[^0-9]+/', isset( $_POST['ad_where_ids'] ) ? (string) wp_unslash( $_POST['ad_where_ids'] ) : '' ) ?: array() as $piece ) {
		if ( '' !== $piece ) {
			$ids[] = (string) (int) $piece;
		}
	}

	update_post_meta( $post_id, META_AD_WHERE_IDS, implode( ',', array_values( array_unique( $ids ) ) ) );

	$priority = isset( $_POST['ad_priority'] ) ? (int) $_POST['ad_priority'] : 5;

	update_post_meta( $post_id, META_AD_PRIORITY, (string) max( 1, min( 10, $priority ) ) );

	$langs    = isset( $_POST['ad_langs'] ) ? (array) wp_unslash( $_POST['ad_langs'] ) : array();
	$editions = isset( $_POST['ad_editions'] ) ? (array) wp_unslash( $_POST['ad_editions'] ) : array();

	update_post_meta( $post_id, META_AD_LANGS, code_list( array_map( 'strval', $langs ) ) );
	update_post_meta( $post_id, META_AD_EDITIONS, code_list( array_map( 'strval', $editions ) ) );
}
add_action( 'save_post_' . AD_TYPE, __NAMESPACE__ . '\\save_island_box' );

/**
 * The box of the advert. When this plugin owns the type, one box holds every
 * row. When a theme owns the type, this box adds the island rows only.
 */
function advert_box_add(): void {
	if ( owns_adverts() ) {
		add_meta_box(
			'change-ad',
			desk_t( 'A hirdetés', 'The advert' ),
			__NAMESPACE__ . '\\advert_box',
			AD_TYPE,
			'normal',
			'high'
		);

		return;
	}

	/* A theme keeps the advert type and its own box: this box adds the island rows. */
	add_meta_box(
		'change-ad-island-fields',
		desk_t( 'A hirdetés szigete', 'The island of the advert' ),
		__NAMESPACE__ . '\\island_box',
		AD_TYPE,
		'normal',
		'high'
	);
}

add_action( 'add_meta_boxes', __NAMESPACE__ . '\\advert_box_add' );

/**
 * Save the fields of an advert.
 *
 * @param int $post_id Advert.
 */
function save_advert( int $post_id ): void {
	if ( ! owns_adverts() ) {
		return;
	}

	if ( ! isset( $_POST['change_ad_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( (string) $_POST['change_ad_nonce'] ) ), 'change_ad' ) ) {
		return;
	}

	if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || ! current_user_can( 'edit_post', $post_id ) ) {
		return;
	}

	$position = isset( $_POST['ad_position'] ) ? sanitize_key( (string) wp_unslash( $_POST['ad_position'] ) ) : 'front';

	if ( ! array_key_exists( $position, direct_places() ) ) {
		$position = 'front';
	}

	update_post_meta( $post_id, META_AD_POSITION, $position );
	update_post_meta( $post_id, META_AD_BRAND, isset( $_POST['ad_brand'] ) ? sanitize_text_field( (string) wp_unslash( $_POST['ad_brand'] ) ) : '' );
	update_post_meta( $post_id, META_AD_IMAGE, isset( $_POST['ad_image'] ) ? esc_url_raw( (string) wp_unslash( $_POST['ad_image'] ) ) : '' );
	update_post_meta( $post_id, META_AD_HTML, isset( $_POST['ad_html'] ) ? wp_kses_post( (string) wp_unslash( $_POST['ad_html'] ) ) : '' );
	update_post_meta( $post_id, META_AD_URL, isset( $_POST['ad_url'] ) ? esc_url_raw( (string) wp_unslash( $_POST['ad_url'] ) ) : '' );
	update_post_meta( $post_id, META_AD_START, isset( $_POST['ad_start'] ) ? sanitize_text_field( (string) wp_unslash( $_POST['ad_start'] ) ) : '' );
	update_post_meta( $post_id, META_AD_END, isset( $_POST['ad_end'] ) ? sanitize_text_field( (string) wp_unslash( $_POST['ad_end'] ) ) : '' );
	update_post_meta( $post_id, META_AD_HOUSE, isset( $_POST['ad_house'] ) ? '1' : '0' );

	$formats = island_formats();
	$format  = isset( $_POST['ad_format'] ) ? sanitize_key( (string) wp_unslash( $_POST['ad_format'] ) ) : 'image';

	if ( ! isset( $formats[ $format ] ) ) {
		$format = 'image';
	}

	update_post_meta( $post_id, META_AD_FORMAT, $format );

	$video = isset( $_POST['ad_video'] ) ? esc_url_raw( (string) wp_unslash( $_POST['ad_video'] ) ) : '';

	/* Only a file, a YouTube link or a Vimeo link. Anything else is dropped. */
	$source = video_source( $video );

	if ( '' === $source[0] ) {
		$video = '';
	}

	update_post_meta( $post_id, META_AD_VIDEO, $video );
	update_post_meta( $post_id, META_AD_POSTER, isset( $_POST['ad_poster'] ) ? esc_url_raw( (string) wp_unslash( $_POST['ad_poster'] ) ) : '' );

	$motions = island_motions();
	$motion  = isset( $_POST['ad_motion'] ) ? sanitize_key( (string) wp_unslash( $_POST['ad_motion'] ) ) : 'drift';

	update_post_meta( $post_id, META_AD_MOTION, isset( $motions[ $motion ] ) ? $motion : 'drift' );

	$wheres = island_wheres();
	$where  = isset( $_POST['ad_where'] ) ? sanitize_key( (string) wp_unslash( $_POST['ad_where'] ) ) : 'all';

	update_post_meta( $post_id, META_AD_WHERE, isset( $wheres[ $where ] ) ? $where : 'all' );

	$ids = array();

	foreach ( preg_split( '/[^0-9]+/', isset( $_POST['ad_where_ids'] ) ? (string) wp_unslash( $_POST['ad_where_ids'] ) : '' ) ?: array() as $piece ) {
		if ( '' !== $piece ) {
			$ids[] = (string) (int) $piece;
		}
	}

	update_post_meta( $post_id, META_AD_WHERE_IDS, implode( ',', array_values( array_unique( $ids ) ) ) );

	$priority = isset( $_POST['ad_priority'] ) ? (int) $_POST['ad_priority'] : 5;

	update_post_meta( $post_id, META_AD_PRIORITY, (string) max( 1, min( 10, $priority ) ) );

	$langs    = isset( $_POST['ad_langs'] ) ? (array) wp_unslash( $_POST['ad_langs'] ) : array();
	$editions = isset( $_POST['ad_editions'] ) ? (array) wp_unslash( $_POST['ad_editions'] ) : array();

	update_post_meta( $post_id, META_AD_LANGS, code_list( array_map( 'strval', $langs ) ) );
	update_post_meta( $post_id, META_AD_EDITIONS, code_list( array_map( 'strval', $editions ) ) );
}
add_action( 'save_post_' . AD_TYPE, __NAMESPACE__ . '\\save_advert' );

/**
 * The advert that runs in a place today, or null. The island module decides:
 * the choice of the page, the days, the page rule and the priority.
 *
 * @param string $place The place.
 */
function advert_for( string $place ): ?\WP_Post {
	return island_for( $place );
}

/**
 * The click address of an advert. It counts the click and sends the reader on.
 *
 * @param \WP_Post $ad Advert.
 */
function advert_click_url( \WP_Post $ad ): string {
	return add_query_arg( 'change_ad_click', (string) $ad->ID, home_url( '/' ) );
}

/**
 * The page of one advert, or an empty string when nothing runs there.
 *
 * @param string $place The place.
 */
function advert_html( string $place ): string {
	return island_html( $place );
}

/**
 * One place of the page: the direct advert of the desk, or the network unit.
 * A theme calls this, so the theme prints and the desk decides.
 *
 * @param string $place The place.
 */
function place_html( string $place ): string {
	$direct = advert_html( $place );

	if ( '' !== $direct ) {
		return $direct;
	}

	/* A direct place and a network place do not always share a name. */
	$network = array(
		'article' => 'article_middle',
		'front'   => 'header',
		'section' => 'article_top',
	);

	return slot_html( $network[ $place ] ?? $place );
}

/**
 * Count a click and send the reader to the client.
 */
function advert_click(): void {
	$id = isset( $_GET['change_ad_click'] ) ? (int) $_GET['change_ad_click'] : 0;

	if ( $id <= 0 ) {
		return;
	}

	$ad = get_post( $id );

	if ( ! $ad instanceof \WP_Post || AD_TYPE !== $ad->post_type ) {
		wp_safe_redirect( home_url( '/' ) );
		exit;
	}

	update_post_meta( $id, META_AD_CLICKS, (int) get_post_meta( $id, META_AD_CLICKS, true ) + 1 );

	$url = (string) get_post_meta( $id, META_AD_URL, true );

	wp_redirect( '' !== $url ? $url : home_url( '/' ), 302 ); // phpcs:ignore WordPress.Security.SafeRedirect -- the client's own address.
	exit;
}
add_action( 'template_redirect', __NAMESPACE__ . '\\advert_click', 1 );

/*
 * ------------------------------------------------------------------------
 * The island of one page
 * ------------------------------------------------------------------------
 */

/**
 * The choices of the box: auto, none, or one advert.
 *
 * @param string $current The stored choice.
 */
function island_choice_select( string $current ): void {
	?>
	<select id="change_ad_island" name="change_ad_island">
		<option value="auto" <?php selected( $current, 'auto' ); ?>><?php echo esc_html( desk_t( 'Automatikus (a hirdetés szabálya dönt)', 'Automatic (the rule of the advert decides)' ) ); ?></option>
		<option value="none" <?php selected( $current, 'none' ); ?>><?php echo esc_html( desk_t( 'Nincs hirdetés ezen az oldalon', 'No island on this page' ) ); ?></option>
		<?php foreach ( choice_adverts() as $ad ) : ?>
			<option value="<?php echo esc_attr( (string) $ad->ID ); ?>" <?php selected( $current, (string) $ad->ID ); ?>>
				<?php echo esc_html( '#' . $ad->ID . ' · ' . get_the_title( $ad ) ); ?>
			</option>
		<?php endforeach; ?>
	</select>
	<?php
}

/**
 * The box of a story or a page.
 *
 * @param \WP_Post $post Story or page.
 */
function island_choice_box( \WP_Post $post ): void {
	wp_nonce_field( 'change_ad_island', 'change_ad_island_nonce' );

	$current = island_choice_of( (int) $post->ID );
	?>
	<p><?php echo esc_html( desk_t( 'Ez az oldal melyik hirdetési szigetet mutassa?', 'Which advertising island does this page show?' ) ); ?></p>
	<?php island_choice_select( $current ); ?>
	<p class="description">
		<?php echo esc_html( desk_t( 'Az Automatikus a hirdetés Melyik oldalon szabályát követi. A Nincs minden szigetet kikapcsol ezen az oldalon. Egy kiválasztott hirdetés csak itt jelenik meg.', 'Automatic follows the Where rule of the advert. None turns every island off on this page. A chosen advert shows here only.' ) ); ?>
	</p>
	<?php
}

/**
 * Add the box to a story and a page.
 */
function island_choice_box_add(): void {
	foreach ( array( 'post', 'page' ) as $type ) {
		add_meta_box(
			'change-ad-island',
			desk_t( 'Hirdetési sziget', 'Advertising island' ),
			__NAMESPACE__ . '\\island_choice_box',
			$type,
			'side',
			'default'
		);
	}
}
add_action( 'add_meta_boxes', __NAMESPACE__ . '\\island_choice_box_add' );

/**
 * Save the choice of a story or a page.
 *
 * @param int $post_id Story or page.
 */
function save_island_choice( int $post_id ): void {
	if ( ! isset( $_POST['change_ad_island_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( (string) $_POST['change_ad_island_nonce'] ) ), 'change_ad_island' ) ) {
		return;
	}

	if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || ! current_user_can( 'edit_post', $post_id ) ) {
		return;
	}

	$choice = isset( $_POST['change_ad_island'] ) ? sanitize_key( (string) wp_unslash( $_POST['change_ad_island'] ) ) : 'auto';

	if ( 'none' !== $choice ) {
		$choice = (int) $choice > 0 ? (string) (int) $choice : 'auto';
	}

	update_post_meta( $post_id, META_ISLAND_CHOICE, $choice );
}
add_action( 'save_post', __NAMESPACE__ . '\\save_island_choice' );

/**
 * The same choice on a section.
 */
function island_term_box(): void {
	$term    = get_queried_object();
	$term_id = $term instanceof \WP_Term ? (int) $term->term_id : 0;
	$current = $term_id > 0 ? island_choice_of( $term_id, 'term' ) : 'auto';

	wp_nonce_field( 'change_ad_island', 'change_ad_island_nonce' );
	?>
	<tr class="form-field">
		<th scope="row"><label for="change_ad_island"><?php echo esc_html( desk_t( 'Hirdetési sziget', 'Advertising island' ) ); ?></label></th>
		<td>
			<?php island_choice_select( $current ); ?>
			<p class="description"><?php echo esc_html( desk_t( 'Az Automatikus a hirdetés szabályát követi. A Nincs kikapcsolja a szigeteket ezen a rovaton.', 'Automatic follows the rule of the advert. None turns the islands off on this section.' ) ); ?></p>
		</td>
	</tr>
	<?php
}
add_action( 'category_edit_form_fields', __NAMESPACE__ . '\\island_term_box' );

/**
 * The choice on the new section screen.
 */
function island_term_add_box(): void {
	wp_nonce_field( 'change_ad_island', 'change_ad_island_nonce' );
	?>
	<div class="form-field">
		<label for="change_ad_island"><?php echo esc_html( desk_t( 'Hirdetési sziget', 'Advertising island' ) ); ?></label>
		<?php island_choice_select( 'auto' ); ?>
		<p><?php echo esc_html( desk_t( 'Az Automatikus a hirdetés szabályát követi.', 'Automatic follows the rule of the advert.' ) ); ?></p>
	</div>
	<?php
}
add_action( 'category_add_form_fields', __NAMESPACE__ . '\\island_term_add_box' );

/**
 * Save the choice of a section.
 *
 * @param int $term_id Section id.
 */
function save_island_term( int $term_id ): void {
	if ( ! isset( $_POST['change_ad_island_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( (string) $_POST['change_ad_island_nonce'] ) ), 'change_ad_island' ) ) {
		return;
	}

	if ( ! current_user_can( 'manage_categories' ) ) {
		return;
	}

	$choice = isset( $_POST['change_ad_island'] ) ? sanitize_key( (string) wp_unslash( $_POST['change_ad_island'] ) ) : 'auto';

	if ( 'none' !== $choice ) {
		$choice = (int) $choice > 0 ? (string) (int) $choice : 'auto';
	}

	update_term_meta( $term_id, META_ISLAND_CHOICE, $choice );
}
add_action( 'edited_category', __NAMESPACE__ . '\\save_island_term' );
add_action( 'created_category', __NAMESPACE__ . '\\save_island_term' );
