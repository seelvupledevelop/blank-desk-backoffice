<?php
/**
 * The advertising islands: a named place of the page that the desk fills with
 * a video, a moving background, a picture, a text or a network unit.
 *
 * The desk decides what runs and where. A theme only names the place, so any
 * theme shows the island: a PHP call, a marker comment, a data attribute or a
 * shortcode. When the theme prints none of them, the plugin puts the island in
 * the page by itself.
 *
 * @package ChangeAds
 */

declare( strict_types = 1 );

namespace ChangeAds;

defined( 'ABSPATH' ) || exit;

/** The choice of one story, page or section: auto, none, or the id of an advert. */
const META_ISLAND_CHOICE = '_change_ad_island';

/**
 * The places that hold a page island. The page choice of a story, a page or a
 * section speaks for these.
 *
 * @return array<int, string>
 */
function island_places(): array {
	return (array) apply_filters( 'change_ads_island_places', array( 'header', 'front', 'section', 'skin' ) );
}

/**
 * Is this a place a theme may name? Both the network places and the direct
 * places count.
 *
 * @param string $place The place.
 */
function island_place_ok( string $place ): bool {
	$all = places() + direct_places();

	return isset( $all[ $place ] );
}

/*
 * ------------------------------------------------------------------------
 * The shapes the desk offers
 * ------------------------------------------------------------------------
 */

/**
 * The forms of an island.
 *
 * @return array<string, string>
 */
function island_formats(): array {
	return array(
		'image'   => desk_t( 'Kép', 'Picture' ),
		'text'    => desk_t( 'Szöveg', 'Text' ),
		'video'   => desk_t( 'Videó', 'Video' ),
		'motion'  => desk_t( 'Mozgó háttér', 'Moving background' ),
		'network' => desk_t( 'Hálózat (AdSense, Ad Manager)', 'Network (AdSense, Ad Manager)' ),
	);
}

/**
 * The pages an island may run on.
 *
 * @return array<string, string>
 */
function island_wheres(): array {
	return array(
		'all'     => desk_t( 'Minden oldal', 'Every page' ),
		'front'   => desk_t( 'Címlap', 'Front page' ),
		'section' => desk_t( 'Rovat', 'Section' ),
		'story'   => desk_t( 'Cikk', 'Story' ),
		'page'    => desk_t( 'Oldal', 'Page' ),
		'archive' => desk_t( 'Archívum és keresés', 'Archive and search' ),
	);
}

/**
 * The moving backgrounds, made by the stylesheet: no file, no picture.
 *
 * @return array<string, string>
 */
function island_motions(): array {
	return array(
		'drift' => desk_t( 'Sodrás', 'Drift' ),
		'sweep' => desk_t( 'Fény', 'Sweep' ),
		'grain' => desk_t( 'Szemcse', 'Grain' ),
		'none'  => desk_t( 'Nincs', 'None' ),
	);
}

/**
 * The form of one advert.
 *
 * @param \WP_Post $ad Advert.
 */
function island_format( \WP_Post $ad ): string {
	$format = (string) get_post_meta( $ad->ID, META_AD_FORMAT, true );
	$all    = island_formats();

	if ( isset( $all[ $format ] ) ) {
		return $format;
	}

	/* An old advert without a form: a picture, else a text. */
	return '' !== (string) get_post_meta( $ad->ID, META_AD_IMAGE, true ) ? 'image' : 'text';
}

/*
 * ------------------------------------------------------------------------
 * The choice of the page
 * ------------------------------------------------------------------------
 */

/**
 * The choice of the page on show: auto, none, or the id of an advert.
 */
function island_choice(): string {
	$choice = '';

	if ( is_singular() ) {
		$choice = (string) get_post_meta( (int) get_queried_object_id(), META_ISLAND_CHOICE, true );
	} elseif ( is_category() ) {
		$choice = (string) get_term_meta( (int) get_queried_object_id(), META_ISLAND_CHOICE, true );
	}

	$choice = trim( $choice );

	if ( 'none' === $choice ) {
		return 'none';
	}

	$id = (int) $choice;

	return $id > 0 ? (string) $id : 'auto';
}

/**
 * The choice of one story, page or section, for the screens.
 *
 * @param int $id Story, page or section id.
 */
function island_choice_of( int $id, string $kind = 'post' ): string {
	$value = 'term' === $kind
		? (string) get_term_meta( $id, META_ISLAND_CHOICE, true )
		: (string) get_post_meta( $id, META_ISLAND_CHOICE, true );

	$value = trim( $value );

	if ( 'none' === $value ) {
		return 'none';
	}

	$advert = (int) $value;

	return $advert > 0 ? (string) $advert : 'auto';
}

/**
 * The adverts the desk may choose for one page.
 *
 * @return array<int, \WP_Post>
 */
function choice_adverts(): array {
	$query = new \WP_Query(
		array(
			'post_type'      => AD_TYPE,
			'post_status'    => 'publish',
			'posts_per_page' => 100,
			'no_found_rows'  => true,
			'orderby'        => 'date',
			'order'          => 'DESC',
		)
	);

	return $query->posts;
}

/*
 * ------------------------------------------------------------------------
 * Which advert runs
 * ------------------------------------------------------------------------
 */

/**
 * Is the feature on?
 */
function islands_on(): bool {
	return '1' === ads_option()['islands'];
}

/**
 * Does this reader see an island? A subscriber of the paper may be spared,
 * as with every other advert.
 *
 * @param string $place The place.
 */
function island_visible( string $place ): bool {
	if ( ! islands_on() || is_admin() || is_feed() || island_excluded() ) {
		return false;
	}

	$setting = ads_option();

	if ( '1' === $setting['hide_readers'] && function_exists( 'ChangeReaders\\paywall_is_subscriber' ) && \ChangeReaders\paywall_is_subscriber() ) {
		return false;
	}

	return (bool) apply_filters( 'change_ads_show', true, $place );
}

/**
 * Is this address kept clear of islands? The account and subscribe pages are
 * clear by default: a commercial block on a form confuses the reader.
 */
function island_excluded(): bool {
	$list = ads_option()['island_exclude'];

	if ( '' === trim( $list ) ) {
		return false;
	}

	$uri  = isset( $_SERVER['REQUEST_URI'] ) ? (string) wp_unslash( $_SERVER['REQUEST_URI'] ) : '/';
	$path = (string) wp_parse_url( $uri, PHP_URL_PATH );
	$path = '/' . trim( $path, '/' );

	foreach ( explode( ',', $list ) as $entry ) {
		$entry = '/' . trim( trim( $entry ), '/' );

		if ( '/' === $entry ) {
			continue;
		}

		if ( $path === $entry || 0 === strpos( $path, $entry . '/' ) ) {
			return true;
		}
	}

	return false;
}

/**
 * The priority of an advert, 1 to 10. The higher wins a place.
 *
 * @param \WP_Post $ad Advert.
 */
function island_priority( \WP_Post $ad ): int {
	$value = (int) get_post_meta( $ad->ID, META_AD_PRIORITY, true );

	if ( $value < 1 || $value > 10 ) {
		$value = 5;
	}

	return $value;
}

/**
 * Is this advert on its days today?
 *
 * @param \WP_Post $ad Advert.
 */
function island_running( \WP_Post $ad ): bool {
	$today = current_time( 'Y-m-d' );
	$start = (string) get_post_meta( $ad->ID, META_AD_START, true );
	$end   = (string) get_post_meta( $ad->ID, META_AD_END, true );

	if ( '' !== $start && $start > $today ) {
		return false;
	}

	if ( '' !== $end && $end < $today ) {
		return false;
	}

	return true;
}

/**
 * Does the page on show fit the "Where" rule of the advert?
 *
 * @param \WP_Post $ad Advert.
 */
function island_page_ok( \WP_Post $ad ): bool {
	$where = (string) get_post_meta( $ad->ID, META_AD_WHERE, true );
	$wheres = island_wheres();

	if ( ! isset( $wheres[ $where ] ) ) {
		$where = 'all';
	}

	$ids = array_filter(
		array_map(
			'intval',
			preg_split( '/[^0-9]+/', (string) get_post_meta( $ad->ID, META_AD_WHERE_IDS, true ) ) ?: array()
		)
	);

	$on_page = false;

	switch ( $where ) {
		case 'front':
			$on_page = is_front_page();
			break;
		case 'section':
			$on_page = is_category();
			break;
		case 'story':
			$on_page = is_singular( 'post' );
			break;
		case 'page':
			$on_page = is_page();
			break;
		case 'archive':
			$on_page = is_archive() || is_search();
			break;
		case 'all':
		default:
			return true;
	}

	if ( ! $on_page ) {
		return false;
	}

	if ( array() === $ids ) {
		return true;
	}

	/* The story on show. A theme may filter its text outside the main loop, so
	 * the post in hand speaks first. */
	$page_id = (int) get_queried_object_id();
	$current = $GLOBALS['post'] ?? null;

	if ( is_singular() && $current instanceof \WP_Post && in_array( $current->post_type, array( 'post', 'page', AD_TYPE ), true ) ) {
		$page_id = (int) $current->ID;
	}

	return in_array( $page_id, $ids, true );
}

/**
 * The adverts of one place that run today and fit the page, the highest
 * priority first, the newest first among equals.
 *
 * @param string $place The place.
 *
 * @return array<int, \WP_Post>
 */
function island_candidates( string $place ): array {
	$query = new \WP_Query(
		array(
			'post_type'      => AD_TYPE,
			'post_status'    => 'publish',
			'posts_per_page' => 100,
			'no_found_rows'  => true,
			'meta_key'       => META_AD_POSITION, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- a small list of adverts.
			'meta_value'     => $place, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
		)
	);

	$list = array();

	foreach ( $query->posts as $ad ) {
		if ( ! $ad instanceof \WP_Post || ! island_running( $ad ) || ! island_page_ok( $ad ) || ! language_ok( $ad ) || ! edition_ok( $ad ) ) {
			continue;
		}

		$list[] = $ad;
	}

	usort(
		$list,
		static function ( \WP_Post $a, \WP_Post $b ): int {
			$by_priority = island_priority( $b ) <=> island_priority( $a );

			return 0 !== $by_priority ? $by_priority : strcmp( (string) $b->post_date, (string) $a->post_date );
		}
	);

	return $list;
}

/**
 * The advert of one place today, after the choice of the page, or null.
 *
 * The choice of a story, a page or a section wins over the "Where" rule:
 * "none" leaves the page empty, an id shows that island only.
 *
 * @param string $place The place.
 */
function island_for( string $place ): ?\WP_Post {
	if ( ! island_place_ok( $place ) || ! island_visible( $place ) ) {
		return null;
	}

	$choice = island_choice();

	if ( 'none' === $choice ) {
		return null;
	}

	$chosen = (int) $choice;

	/* The chosen island is the island of the page: it takes the header place.
	 * The story, the foot and the full-page background keep their own rule. */
	if ( $chosen > 0 && 'header' === $place ) {
		$ad = get_post( $chosen );

		if ( ! $ad instanceof \WP_Post || AD_TYPE !== $ad->post_type || 'publish' !== $ad->post_status || ! island_running( $ad ) ) {
			return null;
		}

		return $ad;
	}

	$list = island_candidates( $place );

	return $list[0] ?? null;
}

/*
 * ------------------------------------------------------------------------
 * The page of one island
 * ------------------------------------------------------------------------
 */

/**
 * A video address: a file, a YouTube link or a Vimeo link.
 *
 * @param string $url The address.
 *
 * @return array{0: string, 1: string} The kind and the id or the extension.
 */
function video_source( string $url ): array {
	$url = trim( $url );

	if ( '' === $url ) {
		return array( '', '' );
	}

	if ( preg_match( '#(?:youtube\.com/(?:watch\?v=|embed/|shorts/)|youtu\.be/)([A-Za-z0-9_-]{6,20})#', $url, $match ) ) {
		return array( 'youtube', $match[1] );
	}

	if ( preg_match( '#vimeo\.com/(?:video/)?(\d{5,12})#', $url, $match ) ) {
		return array( 'vimeo', $match[1] );
	}

	if ( preg_match( '#\.(mp4|webm|ogv|ogg|m4v)(?:\?|$)#i', $url, $match ) ) {
		return array( 'file', strtolower( $match[1] ) );
	}

	return array( '', '' );
}

/**
 * The address an embed plays in the background: no sound, no controls, a loop.
 *
 * @param string $kind youtube or vimeo.
 * @param string $id   The video id.
 */
function embed_src( string $kind, string $id ): string {
	if ( 'youtube' === $kind ) {
		return 'https://www.youtube-nocookie.com/embed/' . rawurlencode( $id )
			. '?autoplay=1&mute=1&loop=1&playlist=' . rawurlencode( $id )
			. '&controls=0&modestbranding=1&playsinline=1&rel=0';
	}

	return 'https://player.vimeo.com/video/' . rawurlencode( $id )
		. '?background=1&autoplay=1&muted=1&loop=1';
}

/**
 * The picture or the moving thing of one island.
 *
 * @param \WP_Post $ad    Advert.
 * @param string   $place The place.
 */
function island_media( \WP_Post $ad, string $place ): string {
	$format = island_format( $ad );
	$poster = (string) get_post_meta( $ad->ID, META_AD_POSTER, true );
	$image  = (string) get_post_meta( $ad->ID, META_AD_IMAGE, true );

	if ( 'image' === $format || 'text' === $format ) {
		if ( '' === $image ) {
			return '';
		}

		return '<img class="change-advert__img advert__img" src="' . esc_url( $image ) . '" alt="' . esc_attr( (string) get_post_meta( $ad->ID, META_AD_BRAND, true ) ) . '" loading="lazy" decoding="async">';
	}

	if ( 'motion' === $format ) {
		$motion = (string) get_post_meta( $ad->ID, META_AD_MOTION, true );
		$all    = island_motions();

		if ( ! isset( $all[ $motion ] ) || 'none' === $motion ) {
			$motion = 'drift';
		}

		$out = '<div class="change-advert__motion change-advert__motion--' . esc_attr( $motion ) . '" aria-hidden="true"></div>';

		if ( '' !== $image ) {
			$out .= '<img class="change-advert__img change-advert__img--over" src="' . esc_url( $image ) . '" alt="' . esc_attr( (string) get_post_meta( $ad->ID, META_AD_BRAND, true ) ) . '" loading="lazy" decoding="async">';
		}

		return $out;
	}

	if ( 'network' === $format ) {
		return slot_html( $place );
	}

	$video = (string) get_post_meta( $ad->ID, META_AD_VIDEO, true );
	$kind  = video_source( $video );

	if ( '' === $kind[0] ) {
		/* A video form without a good address falls back to the picture. */
		return '' !== $poster
			? '<img class="change-advert__img" src="' . esc_url( $poster ) . '" alt="" loading="lazy" decoding="async">'
			: '';
	}

	if ( 'file' === $kind[0] ) {
		$type = in_array( $kind[1], array( 'webm', 'ogv', 'ogg' ), true ) ? 'video/' . $kind[1] : 'video/mp4';

		return '<video class="change-advert__video" muted loop playsinline preload="none" tabindex="-1" aria-hidden="true"'
			. ( '' !== $poster ? ' poster="' . esc_url( $poster ) . '"' : '' )
			. ' data-change-island-video><source src="' . esc_url( $video ) . '" type="' . esc_attr( $type ) . '"></video>';
	}

	return '<div class="change-advert__video change-advert__video--embed" aria-hidden="true"'
		. ' data-change-island-embed="' . esc_url( embed_src( $kind[0], $kind[1] ) ) . '"'
		. ( '' !== $poster ? ' data-change-island-poster="' . esc_url( $poster ) . '"' : '' )
		. '></div>';
}

/**
 * The island of one advert, ready to print.
 *
 * @param \WP_Post $ad    Advert.
 * @param string   $place The place.
 */
function island_frame( \WP_Post $ad, string $place ): string {
	$format = island_format( $ad );
	$text   = trim( (string) get_post_meta( $ad->ID, META_AD_HTML, true ) );
	$media  = island_media( $ad, $place );

	if ( '' === $media && '' === $text ) {
		return '';
	}

	$brand = (string) get_post_meta( $ad->ID, META_AD_BRAND, true );
	$url   = (string) get_post_meta( $ad->ID, META_AD_URL, true );
	$speed = (int) ads_option()['motion_speed'];

	$body = $media;

	if ( '' !== $text && 'network' !== $format ) {
		$body .= '<p class="change-advert__note advert__note">' . esc_html( $text ) . '</p>';
	}

	if ( '' !== $url && 'network' !== $format ) {
		$body = '<a class="change-advert__link advert__link" href="' . esc_url( advert_click_url( $ad ) ) . '" rel="sponsored nofollow">' . $body . '</a>';
	}

	$classes = 'change-advert change-advert--' . $place . ' change-advert--' . $format;

	if ( 'motion' === $format ) {
		$classes .= ' change-advert--motion';
	}

	return '<aside class="' . esc_attr( $classes ) . '" data-advert="' . esc_attr( (string) $ad->ID ) . '"'
		. ' aria-label="' . esc_attr( desk_t( 'Hirdetés', 'Advertisement' ) ) . '"'
		. ' style="--island-speed:' . esc_attr( (string) $speed ) . 's">'
		. '<div class="change-advert__label">' . esc_html( desk_t( 'Hirdetés', 'Advertisement' ) ) . '</div>'
		. '<div class="change-advert__body">' . $body . '</div>'
		. ( '' !== $brand ? '<p class="change-advert__brand advert__brand">' . esc_html( $brand ) . '</p>' : '' )
		. '</aside>';
}

/**
 * The full-page background: the same advert, behind the content.
 *
 * @param \WP_Post $ad Advert.
 */
function skin_frame( \WP_Post $ad ): string {
	$media = island_media( $ad, 'skin' );

	if ( '' === $media ) {
		return '';
	}

	$url = (string) get_post_meta( $ad->ID, META_AD_URL, true );

	if ( '' !== $url ) {
		$media = '<a class="change-advert__link" href="' . esc_url( advert_click_url( $ad ) ) . '" rel="sponsored nofollow">' . $media . '</a>';
	}

	return '<div class="change-advert-skin change-advert-skin--' . esc_attr( island_format( $ad ) ) . '" data-advert="' . esc_attr( (string) $ad->ID ) . '" aria-hidden="true"'
		. ' style="--island-speed:' . esc_attr( (string) ads_option()['motion_speed'] ) . 's">'
		. $media . '</div>';
}

/**
 * The style and the script of the island, once on the page. A theme that calls
 * no wp_head still shows a styled island.
 */
function island_assets(): string {
	static $done = false;

	if ( $done ) {
		return '';
	}

	$done = true;
	$ver  = defined( 'CHANGE_ADS_VERSION' ) ? CHANGE_ADS_VERSION : '0.3.0';

	return '<link rel="stylesheet" id="change-islands-css" href="' . esc_url( CHANGE_ADS_URL . 'assets/islands.css?ver=' . $ver ) . '">'
		. '<script defer src="' . esc_url( CHANGE_ADS_URL . 'assets/islands.js?ver=' . $ver ) . '" id="change-islands-js"></script>';
}

/**
 * The island of one place, or an empty string when nothing runs there.
 *
 * @param string $place The place.
 */
function island_html( string $place ): string {
	if ( ! island_place_ok( $place ) || ! island_visible( $place ) ) {
		return '';
	}

	/* One island for one place on one page: a theme call, a marker and the
	 * footer hook may all name the same place. */
	$printed = (array) ( $GLOBALS['change_ads_island_places'] ?? array() );

	if ( ! empty( $printed[ $place ] ) ) {
		return '';
	}

	$ad = island_for( $place );

	if ( ! $ad instanceof \WP_Post ) {
		return '';
	}

	static $counted = array();

	if ( ! isset( $counted[ $ad->ID ] ) ) {
		$counted[ $ad->ID ] = true;
		update_post_meta( $ad->ID, META_AD_VIEWS, (int) get_post_meta( $ad->ID, META_AD_VIEWS, true ) + 1 );
	}

	$html = 'skin' === $place ? skin_frame( $ad ) : island_frame( $ad, $place );

	if ( '' === $html ) {
		return '';
	}

	$html = (string) apply_filters( 'change_ads_island_html', $html, $place, $ad );

	if ( '' === $html ) {
		return '';
	}

	$GLOBALS['change_ads_island_places'][ $place ] = true;

	return island_assets() . $html;
}

/*
 * ------------------------------------------------------------------------
 * The island without a call from the theme
 * ------------------------------------------------------------------------
 */

/**
 * Start the buffer that puts the island in the page when the theme names no
 * place. It fills the marker, the empty data attribute, the skin and the page
 * island, each once.
 */
function island_buffer_start(): void {
	if ( ! islands_on() || is_admin() || is_feed() || wp_doing_ajax() || is_embed() ) {
		return;
	}

	if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
		return;
	}

	if ( '1' !== ads_option()['island_auto'] ) {
		return;
	}

	ob_start( __NAMESPACE__ . '\\island_buffer' );
}
add_action( 'template_redirect', __NAMESPACE__ . '\\island_buffer_start', 2 );

/**
 * The page, with the islands the theme did not print.
 *
 * @param string $html The page.
 */
function island_buffer( string $html ): string {
	if ( '' === $html || false === stripos( $html, '<body' ) ) {
		return $html;
	}

	/* A marker of a design: <!--render:ad:header-->. */
	$html = (string) preg_replace_callback(
		'#<!--\s*render:ad:([a-z_]+)\s*-->#',
		static function ( array $match ): string {
			return island_html( $match[1] );
		},
		$html
	);

	/* An empty place a theme leaves: <div data-change-island="header"></div>. */
	$html = (string) preg_replace_callback(
		'#<div([^>]*?)\sdata-change-island="([a-z_]+)"([^>]*)>\s*</div>#i',
		static function ( array $match ): string {
			$place = $match[2];
			$inner = island_html( $place );

			return '' === $inner ? '' : '<div' . $match[1] . ' data-change-island="' . esc_attr( $place ) . '"' . $match[3] . '>' . $inner . '</div>';
		},
		$html
	);

	/* The full-page background sits right after the body tag. */
	if ( false === strpos( $html, 'change-advert-skin' ) ) {
		$skin = island_html( 'skin' );

		if ( '' !== $skin ) {
			$html = (string) preg_replace( '#(<body\b[^>]*>)#i', '$1' . $skin, $html, 1 );
		}
	}

	/* The page island, when the theme names no place at all. */
	if ( false === strpos( $html, 'change-advert--header' ) ) {
		$page_island = island_html( 'header' );

		if ( '' !== $page_island ) {
			$wrapped = '<div class="change-island-auto">' . $page_island . '</div>';

			if ( false !== stripos( $html, '</main>' ) ) {
				$html = (string) preg_replace( '#</main>#i', $wrapped . '</main>', $html, 1 );
			} else {
				$html = (string) preg_replace( '#</body>#i', $wrapped . '</body>', $html, 1 );
			}
		}
	}

	return $html;
}

/*
 * ------------------------------------------------------------------------
 * The desk and the machine speak the same fields
 * ------------------------------------------------------------------------
 */

/**
 * One island as plain fields. Hermes and the command line read this shape.
 *
 * @param \WP_Post $ad Advert.
 *
 * @return array<string, mixed>
 */
function island_fields( \WP_Post $ad ): array {
	return array(
		'id'        => (int) $ad->ID,
		'title'     => (string) $ad->post_title,
		'status'    => (string) $ad->post_status,
		'place'     => (string) get_post_meta( $ad->ID, META_AD_POSITION, true ),
		'format'    => island_format( $ad ),
		'video'     => (string) get_post_meta( $ad->ID, META_AD_VIDEO, true ),
		'poster'    => (string) get_post_meta( $ad->ID, META_AD_POSTER, true ),
		'motion'    => (string) get_post_meta( $ad->ID, META_AD_MOTION, true ),
		'image'     => (string) get_post_meta( $ad->ID, META_AD_IMAGE, true ),
		'text'      => (string) get_post_meta( $ad->ID, META_AD_HTML, true ),
		'url'       => (string) get_post_meta( $ad->ID, META_AD_URL, true ),
		'brand'     => (string) get_post_meta( $ad->ID, META_AD_BRAND, true ),
		'house'     => '1' === (string) get_post_meta( $ad->ID, META_AD_HOUSE, true ),
		'where'     => (string) get_post_meta( $ad->ID, META_AD_WHERE, true ),
		'where_ids' => (string) get_post_meta( $ad->ID, META_AD_WHERE_IDS, true ),
		'langs'     => (string) get_post_meta( $ad->ID, META_AD_LANGS, true ),
		'editions'  => (string) get_post_meta( $ad->ID, META_AD_EDITIONS, true ),
		'language'  => current_language(),
		'edition'   => current_edition(),
		'priority'  => island_priority( $ad ),
		'starts'    => (string) get_post_meta( $ad->ID, META_AD_START, true ),
		'ends'      => (string) get_post_meta( $ad->ID, META_AD_END, true ),
		'views'     => (int) get_post_meta( $ad->ID, META_AD_VIEWS, true ),
		'clicks'    => (int) get_post_meta( $ad->ID, META_AD_CLICKS, true ),
		'running'   => 'publish' === $ad->post_status && island_running( $ad ),
	);
}

/**
 * Create or change an island from plain fields. The REST call and the command
 * line both use this step, so a script and the desk save the same thing.
 *
 * @param array<string, mixed> $data The fields.
 * @param int                  $id   An existing advert, or 0 for a new one.
 */
function island_store( array $data, int $id = 0 ): int {
	$place   = isset( $data['place'] ) ? sanitize_key( (string) $data['place'] ) : 'header';
	$formats = island_formats();
	$format  = isset( $data['format'] ) ? sanitize_key( (string) $data['format'] ) : 'image';
	$wheres  = island_wheres();
	$where   = isset( $data['where'] ) ? sanitize_key( (string) $data['where'] ) : 'all';
	$motions = island_motions();
	$motion  = isset( $data['motion'] ) ? sanitize_key( (string) $data['motion'] ) : 'drift';

	if ( ! island_place_ok( $place ) ) {
		$place = 'header';
	}

	if ( ! isset( $formats[ $format ] ) ) {
		$format = 'image';
	}

	if ( ! isset( $wheres[ $where ] ) ) {
		$where = 'all';
	}

	if ( ! isset( $motions[ $motion ] ) ) {
		$motion = 'drift';
	}

	$video  = isset( $data['video'] ) ? esc_url_raw( (string) $data['video'] ) : '';
	$source = video_source( $video );

	if ( '' !== $video && '' === $source[0] ) {
		$video = '';
	}

	$ids = array();

	foreach ( preg_split( '/[^0-9]+/', isset( $data['where_ids'] ) ? (string) $data['where_ids'] : '' ) ?: array() as $piece ) {
		if ( '' !== $piece ) {
			$ids[] = (string) (int) $piece;
		}
	}

	$title  = isset( $data['title'] ) ? sanitize_text_field( (string) $data['title'] ) : '';
	$status = isset( $data['status'] ) && 'draft' === (string) $data['status'] ? 'draft' : 'publish';

	$postarr = array(
		'post_type'   => AD_TYPE,
		'post_status' => $status,
		'post_title'  => '' !== $title ? $title : desk_t( 'Hirdetés', 'Advert' ) . ' ' . $place,
	);

	if ( $id > 0 ) {
		$postarr['ID'] = $id;
		$post_id       = wp_update_post( $postarr, true );
	} else {
		$post_id = wp_insert_post( $postarr, true );
	}

	if ( is_wp_error( $post_id ) || 0 === (int) $post_id ) {
		return 0;
	}

	$post_id  = (int) $post_id;
	$priority = isset( $data['priority'] ) ? (int) $data['priority'] : 5;

	update_post_meta( $post_id, META_AD_POSITION, $place );
	update_post_meta( $post_id, META_AD_FORMAT, $format );
	update_post_meta( $post_id, META_AD_VIDEO, $video );
	update_post_meta( $post_id, META_AD_POSTER, isset( $data['poster'] ) ? esc_url_raw( (string) $data['poster'] ) : '' );
	update_post_meta( $post_id, META_AD_MOTION, $motion );
	update_post_meta( $post_id, META_AD_IMAGE, isset( $data['image'] ) ? esc_url_raw( (string) $data['image'] ) : '' );
	update_post_meta( $post_id, META_AD_HTML, isset( $data['text'] ) ? sanitize_textarea_field( (string) $data['text'] ) : '' );
	update_post_meta( $post_id, META_AD_URL, isset( $data['url'] ) ? esc_url_raw( (string) $data['url'] ) : '' );
	update_post_meta( $post_id, META_AD_BRAND, isset( $data['brand'] ) ? sanitize_text_field( (string) $data['brand'] ) : '' );
	update_post_meta( $post_id, META_AD_HOUSE, ! empty( $data['house'] ) ? '1' : '0' );
	update_post_meta( $post_id, META_AD_WHERE, $where );
	update_post_meta( $post_id, META_AD_WHERE_IDS, implode( ',', array_values( array_unique( $ids ) ) ) );
	update_post_meta( $post_id, META_AD_PRIORITY, (string) max( 1, min( 10, $priority ) ) );

	$langs    = isset( $data['langs'] ) ? (array) $data['langs'] : array();
	$editions = isset( $data['editions'] ) ? (array) $data['editions'] : array();

	if ( ! is_array( $langs ) ) {
		$langs = code_pieces( (string) $data['langs'] );
	}

	if ( ! is_array( $editions ) ) {
		$editions = code_pieces( (string) $data['editions'] );
	}

	update_post_meta( $post_id, META_AD_LANGS, code_list( array_map( 'strval', $langs ) ) );
	update_post_meta( $post_id, META_AD_EDITIONS, code_list( array_map( 'strval', $editions ) ) );
	update_post_meta( $post_id, META_AD_START, isset( $data['starts'] ) ? sanitize_text_field( (string) $data['starts'] ) : '' );
	update_post_meta( $post_id, META_AD_END, isset( $data['ends'] ) ? sanitize_text_field( (string) $data['ends'] ) : '' );

	return $post_id;
}
