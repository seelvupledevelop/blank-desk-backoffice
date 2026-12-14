<?php
/**
 * The small helpers of the SEO plugin: the paper, its words, the settings, the
 * post types that carry the fields and the values of one story.
 *
 * @package ChangeSeo
 */

declare( strict_types = 1 );

namespace ChangeSeo;

defined( 'ABSPATH' ) || exit;

/** Post meta: the search title. */
const META_TITLE = '_change_seo_title';

/** Post meta: the search description. */
const META_DESC = '_change_seo_desc';

/** Post meta: the focus keyword. */
const META_KEYWORD = '_change_seo_keyword';

/** Post meta: keep the page out of the index. */
const META_NOINDEX = '_change_seo_noindex';

/** Post meta: the address the page points at. */
const META_CANONICAL = '_change_seo_canonical';

/** Post meta: the schema type. */
const META_SCHEMA = '_change_seo_schema';

/** Post meta: the picture on the share card. */
const META_OG_IMAGE = '_change_seo_og_image';

/**
 * The story stays out of the sitemap, but the search engines may still see it.
 */
const META_SITEMAP = '_change_seo_sitemap';

/**
 * The story is a paid story: a part of it sits behind the wall.
 */
const META_PAID = '_change_seo_paid';

/** The class of the wall in the page, as the schema names it. */
const PAID_SELECTOR = '.paywall';

/** The post types that carry the fields by default. */
const TYPES = array( 'post', 'page', 'change_ad', 'podcast' );

/** The schema types the desk offers. */
const SCHEMAS = array( 'NewsArticle', 'Article', 'BlogPosting', 'WebPage' );

/**
 * The settings as they start.
 *
 * @return array<string, mixed>
 */
function defaults(): array {
	return array(
		'title_pattern'  => '{title} — {paper}',
		'site_suffix'    => '',
		'default_desc'   => '',
		'default_image'  => '',
		'publisher_name' => '',
		'publisher_logo' => '',
		'sitemap'        => 1,
		'noindex_reader' => 1,
		'robots_extra'   => '',
		'auto'           => 1,
		'auto_keyword'   => 1,

		/* The sitemaps. */
		'sitemap_images'      => 1,
		'sitemap_news'        => 1,
		'sitemap_news_hours'  => 48,
		'sitemap_news_types'  => array( 'post' ),
		'sitemap_video'       => 1,
		'sitemap_rss'         => 1,
		'sitemap_page_size'   => 1000,
		'sitemap_custom'      => '',
		/* sitemap_types and sitemap_taxes are not here on purpose. A list that
		   nobody set yet is on, so the first day has a file for every type. The
		   screen writes the two keys on its first save, with the ticks of the
		   editor. */
		'sitemap_priority'    => array(),
		'sitemap_changefreq'  => array(),
		'news_name'           => '',
		'news_language'       => '',
		'indexnow'            => 0,
	);
}

/**
 * The settings, completed with the defaults.
 *
 * @return array<string, mixed>
 */
function settings(): array {
	$stored = get_option( 'change_seo', array() );
	$stored = is_array( $stored ) ? $stored : array();
	$out    = defaults();

	foreach ( $out as $key => $value ) {
		if ( array_key_exists( $key, $stored ) ) {
			$out[ $key ] = $stored[ $key ];
		}
	}

	return $out;
}

/**
 * One setting.
 *
 * @param string $key The key.
 * @return mixed
 */
function setting( string $key ) {
	$settings = settings();

	return $settings[ $key ] ?? null;
}

/**
 * The slug of the paper this site serves.
 */
function paper(): string {
	$fixed = sanitize_key( (string) get_option( 'change_seo_paper', '' ) );

	if ( '' === $fixed && function_exists( 'get_theme_file_path' ) ) {
		$file = get_theme_file_path( 'paper.txt' );

		if ( is_readable( $file ) ) {
			$fixed = sanitize_key( trim( (string) file_get_contents( $file ) ) );
		}
	}

	return '' !== $fixed ? $fixed : 'paper';
}

/**
 * The paper's name as the paper prints it.
 *
 * @param string $paper Paper slug.
 */
function paper_name( string $paper ): string {
	$name = trim( (string) get_option( 'change_seo_paper_name', '' ) );

	if ( '' !== $name ) {
		return $name;
	}

	if ( function_exists( '\\ChangePaper\\paper_name' ) ) {
		$theme = trim( (string) \ChangePaper\paper_name( $paper ) );

		if ( '' !== $theme && strtolower( $theme ) !== strtolower( $paper ) ) {
			return $theme;
		}
	}

	$site = trim( (string) get_bloginfo( 'name' ) );

	if ( '' !== $site ) {
		return $site;
	}

	return ucfirst( $paper );
}

/**
 * Is this paper printed with English words?
 *
 * @param string $paper Paper slug.
 */
function is_english( string $paper ): bool {
	$language = sanitize_key( (string) get_option( 'change_seo_language', '' ) );

	if ( '' === $language ) {
		if ( in_array( $paper, array( 'eclectic', 'letterofpalms' ), true ) ) {
			$language = 'en';
		} else {
			$language = 0 === strpos( (string) get_locale(), 'hu' ) ? 'hu' : 'en';
		}
	}

	return 'hu' !== $language;
}

/**
 * A word of the desk: Hungarian on the Hungarian paper, English on the others.
 *
 * @param string $hu Hungarian word.
 * @param string $en English word.
 */
function desk_t( string $hu, string $en ): string {
	return is_english( paper() ) ? $en : $hu;
}

/**
 * A file of this plugin, as a url.
 *
 * @param string $path Path under assets/.
 */
function asset( string $path ): string {
	return CHANGE_SEO_URL . 'assets/' . ltrim( $path, '/' );
}

/**
 * Does another SEO plugin own the tags of this site?
 *
 * One plugin writes the tags. When Yoast, Rank Math or All in One SEO is on,
 * this one steps back and says so on its settings screen.
 */
function owner(): bool {
	return defined( 'WPSEO_VERSION' )
		|| class_exists( 'RankMath', false )
		|| defined( 'AIOSEO_VERSION' );
}

/**
 * The post types that carry the fields.
 *
 * @return array<int, string>
 */
function types(): array {
	$types = (array) apply_filters( 'change_seo_post_types', TYPES );

	return array_values( array_filter( array_map( 'strval', $types ), 'post_type_exists' ) );
}

/**
 * Does the wall of the readers plugin hold a part of this story?
 *
 * The wall has three states of its own: a story may be open, locked, or follow
 * the switch of the paper. The schema must say the same as the page, so this
 * answer comes from the story and the switch, never from the reader who looks
 * at the page now.
 *
 * @param int $post_id Story.
 */
function wall_paid( int $post_id ): bool {
	if ( 'post' !== (string) get_post_type( $post_id ) ) {
		return false;
	}

	if ( ! function_exists( '\\ChangeReaders\\paywall_settings' ) ) {
		return false;
	}

	$mode = (string) get_post_meta( $post_id, '_change_paywall', true );

	if ( 'open' === $mode ) {
		return false;
	}

	if ( 'locked' === $mode ) {
		return true;
	}

	$settings = \ChangeReaders\paywall_settings();

	return is_array( $settings ) && ! empty( $settings['on'] );
}

/**
 * Is this a paid story? The switch of the story is the first word; the wall of
 * the readers plugin is the second.
 *
 * @param int $post_id Story.
 */
function is_paid_story( int $post_id ): bool {
	if ( '1' === (string) get_post_meta( $post_id, META_PAID, true ) ) {
		return true;
	}

	return wall_paid( $post_id );
}

/**
 * Is this page the reader account, or a page the reader owns?
 */
function reader_page(): bool {
	if ( ! is_page() ) {
		return false;
	}

	$id      = (int) get_queried_object_id();
	$account = (int) get_option( 'change_readers_account_page', 0 );

	if ( $account > 0 && $account === $id ) {
		return true;
	}

	$post = get_post( $id );

	if ( ! $post instanceof \WP_Post ) {
		return false;
	}

	return false !== strpos( (string) $post->post_content, '[change_readers_account]' )
		|| false !== strpos( (string) $post->post_content, '[change_readers_saved]' );
}

/**
 * Does the page come back from a payment? Such a page stays out of the index.
 */
function paid_return(): bool {
	return isset( $_GET['change_paid'] ) || isset( $_GET['session_id'] ) || isset( $_GET['change_ref'] );
}

/**
 * A picture address from the store of the theme: a full url, or a path.
 *
 * @param string $url The address as it is stored.
 */
function image_url( string $url ): string {
	$url = trim( $url );

	if ( '' === $url || 0 === strpos( $url, 'http' ) || 0 === strpos( $url, '//' ) ) {
		return $url;
	}

	if ( 0 === strpos( $url, '/wp-content/' ) || 0 === strpos( $url, '/wp-includes/' ) ) {
		return home_url( $url );
	}

	return home_url( '/' . ltrim( $url, '/' ) );
}

/**
 * The alt text of the picture of a story.
 *
 * @param int $post_id Story.
 */
function image_alt( int $post_id ): string {
	$alt = trim( (string) get_post_meta( $post_id, '_change_image_alt', true ) );

	if ( '' !== $alt ) {
		return $alt;
	}

	$raw = (string) get_post_meta( $post_id, '_change_image', true );

	if ( '' !== $raw ) {
		$data = json_decode( $raw, true );
		$alt  = is_array( $data ) ? trim( (string) ( $data['alt'] ?? '' ) ) : '';

		if ( '' !== $alt ) {
			return $alt;
		}
	}

	$thumb = (int) get_post_thumbnail_id( $post_id );

	if ( $thumb > 0 ) {
		return trim( (string) get_post_meta( $thumb, '_wp_attachment_image_alt', true ) );
	}

	return '';
}

/**
 * The picture of a story for the share card.
 *
 * @param int $post_id Story.
 */
function image_for( int $post_id ): string {
	$own = trim( (string) get_post_meta( $post_id, META_OG_IMAGE, true ) );

	if ( '' !== $own ) {
		return $own;
	}

	$raw = (string) get_post_meta( $post_id, '_change_image', true );

	if ( '' !== $raw ) {
		$data = json_decode( $raw, true );
		$url  = is_array( $data ) ? trim( (string) ( $data['url'] ?? '' ) ) : '';

		if ( '' !== $url ) {
			return image_url( $url );
		}
	}

	$thumb = get_the_post_thumbnail_url( $post_id, 'large' );

	return is_string( $thumb ) ? $thumb : '';
}

/**
 * The title the desk puts in the search title field, or the story title.
 *
 * @param int $post_id Story.
 */
function search_title( int $post_id ): string {
	$stored = trim( (string) get_post_meta( $post_id, META_TITLE, true ) );

	if ( '' !== $stored ) {
		return $stored;
	}

	return trim( wp_strip_all_tags( (string) get_the_title( $post_id ) ) );
}

/**
 * Fill the title pattern with a title.
 *
 * @param string $title The bare title.
 */
function pattern( string $title ): string {
	$settings = settings();
	$filled   = (string) ( $settings['title_pattern'] ?? '' );
	$filled   = '' !== trim( $filled ) ? $filled : (string) defaults()['title_pattern'];
	$title    = trim( $title );
	$paper    = paper_name( paper() );

	if ( '' === $title ) {
		return $paper;
	}

	$title = trim(
		str_replace(
			array( '{title}', '{paper}', '{site}' ),
			array( $title, $paper, (string) get_bloginfo( 'name' ) ),
			$filled
		)
	);

	$suffix = trim( (string) ( $settings['site_suffix'] ?? '' ) );

	/* The suffix goes after the title once; a pattern that names the site keeps it. */
	if ( '' !== $suffix && false === strpos( $title, $suffix ) ) {
		$title .= ' — ' . $suffix;
	}

	return $title;
}

/**
 * The title tag of a story.
 *
 * @param int $post_id Story.
 */
function title_for_post( int $post_id ): string {
	$stored = trim( (string) get_post_meta( $post_id, META_TITLE, true ) );

	if ( '' !== $stored ) {
		return $stored;
	}

	return pattern( trim( wp_strip_all_tags( (string) get_the_title( $post_id ) ) ) );
}

/**
 * The text of a block of html, with one space where a tag or a line break was.
 *
 * @param string $html The html.
 */
function plain_text( string $html ): string {
	$spaced = (string) preg_replace(
		'#<(?:/?)(?:p|h[1-6]|li|ul|ol|div|br|tr|td|th|blockquote|figure|figcaption|section)(?:[^>]*)>#i',
		' ',
		$html
	);

	return trim( (string) preg_replace( '/\s+/u', ' ', wp_strip_all_tags( $spaced ) ) );
}

/**
 * The description of a story: the field, the lead, then the first words.
 *
 * @param int $post_id Story.
 */
function description_for_post( int $post_id ): string {
	$stored = trim( wp_strip_all_tags( (string) get_post_meta( $post_id, META_DESC, true ) ) );

	if ( '' !== $stored ) {
		return $stored;
	}

	$post = get_post( $post_id );

	if ( ! $post instanceof \WP_Post ) {
		return '';
	}

	$lead = trim( wp_strip_all_tags( (string) $post->post_excerpt ) );

	if ( '' !== $lead ) {
		return $lead;
	}

	$body = plain_text( strip_shortcodes( (string) $post->post_content ) );

	if ( '' !== $body ) {
		return wp_trim_words( $body, 30, '…' );
	}

	return '';
}

/**
 * The text of the first paragraph of a story.
 *
 * @param string $html The content.
 */
function first_text( string $html ): string {
	if ( 1 === preg_match( '#<p[^>]*>(.*?)</p>#is', $html, $match ) ) {
		return trim( wp_strip_all_tags( $match[1] ) );
	}

	return trim( wp_strip_all_tags( $html ) );
}

/**
 * How many links of the text point inside the site.
 *
 * @param string $html The content.
 */
function internal_links( string $html ): int {
	$host  = (string) wp_parse_url( home_url( '/' ), PHP_URL_HOST );
	$count = 0;

	if ( 1 === preg_match_all( '#<a\s[^>]*href=["\']([^"\']+)["\']#i', $html, $matches ) ) {
		foreach ( $matches[1] as $href ) {
			$href = trim( (string) $href );

			if ( '' === $href || 0 === strpos( $href, '#' ) ) {
				continue;
			}

			$link_host = wp_parse_url( $href, PHP_URL_HOST );

			if ( null === $link_host || $host === $link_host ) {
				$count++;
			}
		}
	}

	return $count;
}
