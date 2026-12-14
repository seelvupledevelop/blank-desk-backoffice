<?php
/**
 * The sitemaps of the desk: one index, a file for every post type and every
 * taxonomy, the news file, the film file, the addresses of the box and the
 * feed.
 *
 * The addresses answer from this file. WordPress core builds no sitemap while
 * the switch is on, so one index answers and one set of files stands behind it.
 *
 * @package ChangeSeo
 */

declare( strict_types = 1 );

namespace ChangeSeo;

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/posts.php';
require_once __DIR__ . '/media.php';
require_once __DIR__ . '/news.php';
require_once __DIR__ . '/video.php';
require_once __DIR__ . '/custom.php';
require_once __DIR__ . '/rss.php';
require_once __DIR__ . '/indexnow.php';
require_once __DIR__ . '/screen.php';
require_once __DIR__ . '/cli.php';

/** How long one page of a sitemap stays in the cache. */
const SITEMAP_TTL = 43200;

/** The namespace of the image tags. */
const NS_IMAGE = 'xmlns:image="http://www.google.com/schemas/sitemap-image/1.1"';

/** The namespace of the news tags. */
const NS_NEWS = 'xmlns:news="http://www.google.com/schemas/sitemap-news/0.9"';

/** The namespace of the film tags. */
const NS_VIDEO = 'xmlns:video="http://www.google.com/schemas/sitemap-video/1.1"';

/**
 * Does this plugin write the sitemap?
 */
function sitemap_on(): bool {
	return 1 === (int) setting( 'sitemap' ) && ! owner();
}

/**
 * The path of the request, without the folder of the site.
 */
function request_path(): string {
	$uri  = isset( $_SERVER['REQUEST_URI'] ) ? (string) $_SERVER['REQUEST_URI'] : '';
	$path = (string) wp_parse_url( $uri, PHP_URL_PATH );
	$home = (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH );
	$home = '/' === $home ? '' : rtrim( $home, '/' );

	if ( '' !== $home && 0 === strpos( $path, $home ) ) {
		$path = substr( $path, strlen( $home ) );
	}

	return trim( rawurldecode( $path ), '/' );
}

/**
 * The sitemap the request asks for.
 *
 * @return array<string, mixed>
 */
function sitemap_route(): array {
	$path = request_path();

	if ( '' === $path ) {
		return array();
	}

	if ( 'wp-sitemap.xml' === $path ) {
		return array( 'kind' => 'index' );
	}

	if ( in_array( $path, array( 'sitemap.xml', 'sitemap_index.xml', 'sitemap-index.xml' ), true ) ) {
		return array( 'kind' => 'alias' );
	}

	if ( 'news-sitemap.xml' === $path ) {
		return array( 'kind' => 'news' );
	}

	if ( 'video-sitemap.xml' === $path ) {
		return array( 'kind' => 'video' );
	}

	if ( 'sitemap.rss' === $path ) {
		return array( 'kind' => 'rss' );
	}

	if ( 'sitemap.xsl' === $path ) {
		return array( 'kind' => 'xsl' );
	}

	if ( 1 === preg_match( '~^sitemap-([a-z0-9_\-]{1,40})-(\d{1,4})\.xml$~i', $path, $found ) ) {
		return array(
			'kind' => 'list',
			'name' => strtolower( $found[1] ),
			'page' => max( 1, (int) $found[2] ),
		);
	}

	$key = indexnow_key();

	if ( '' !== $key && $path === $key . '.txt' ) {
		return array( 'kind' => 'key' );
	}

	return array();
}

/**
 * Answer the sitemap of the request, or step back.
 */
function serve_sitemap(): void {
	if ( is_admin() || wp_doing_ajax() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
		return;
	}

	if ( owner() ) {
		return;
	}

	$route = sitemap_route();

	if ( array() === $route ) {
		return;
	}

	if ( 'xsl' === $route['kind'] ) {
		sitemap_send( (string) file_get_contents( CHANGE_SEO_DIR . '/assets/sitemap.xsl' ), 'text/xsl; charset=UTF-8' );
	}

	if ( 'alias' === $route['kind'] ) {
		wp_safe_redirect( home_url( '/wp-sitemap.xml' ), 301 );
		exit;
	}

	if ( ! sitemap_on() ) {
		return;
	}

	$body = '';
	$type = 'application/xml; charset=UTF-8';

	if ( 'index' === $route['kind'] ) {
		$body = memo( sitemap_cache_key( 'index' ), __NAMESPACE__ . '\sitemap_index_xml' );
	} elseif ( 'news' === $route['kind'] && news_on() ) {
		$body = memo( sitemap_cache_key( 'news' ), __NAMESPACE__ . '\sitemap_news_xml' );
	} elseif ( 'video' === $route['kind'] && 1 === (int) setting( 'sitemap_video' ) ) {
		$body = memo( sitemap_cache_key( 'video' ), __NAMESPACE__ . '\sitemap_video_xml' );
	} elseif ( 'rss' === $route['kind'] && 1 === (int) setting( 'sitemap_rss' ) ) {
		$body = memo( sitemap_cache_key( 'rss' ), __NAMESPACE__ . '\rss_sitemap' );
		$type = 'application/rss+xml; charset=UTF-8';
	} elseif ( 'key' === $route['kind'] && indexnow_on() ) {
		$body = indexnow_key();
		$type = 'text/plain; charset=UTF-8';
	} elseif ( 'list' === $route['kind'] ) {
		$body = sitemap_list_answer( (string) $route['name'], (int) $route['page'] );
	}

	if ( '' === $body ) {
		return;
	}

	sitemap_send( $body, $type );
}
add_action( 'parse_request', __NAMESPACE__ . '\serve_sitemap', 1 );

/**
 * Write a body and stop.
 *
 * @param string $body The body.
 * @param string $type The content type.
 */
function sitemap_send( string $body, string $type = 'application/xml; charset=UTF-8' ): void {
	if ( ! headers_sent() ) {
		status_header( 200 );
		header( 'Content-Type: ' . $type );
		header( 'X-Robots-Tag: noindex, follow', true );
		header( 'Cache-Control: public, max-age=3600' );
	}

	echo $body; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- every value is escaped by esc_xml().

	exit;
}

/**
 * A text as XML.
 *
 * @param string $text The text.
 */
function esc_xml( string $text ): string {
	return htmlspecialchars( $text, ENT_QUOTES | ENT_XML1, 'UTF-8' );
}

/**
 * The first line of a sitemap and the opening tag.
 *
 * @param string $extra The extra namespaces.
 */
function xml_open( string $extra = '' ): string {
	$out  = '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
	$out .= '<?xml-stylesheet type="text/xsl" href="' . esc_xml( home_url( '/sitemap.xsl' ) ) . '"?>' . "\n";
	$out .= '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9"';

	if ( '' !== $extra ) {
		$out .= ' ' . $extra;
	}

	return $out . '>' . "\n";
}

/**
 * One address of a sitemap.
 *
 * @param array<string, mixed> $entry  The entry.
 * @param bool                 $images Write the image tags.
 * @param bool                 $news   Write the news tags.
 * @param bool                 $film   Write the film tags.
 */
function url_block( array $entry, bool $images = true, bool $news = false, bool $film = false ): string {
	$out = "\t" . '<url>' . "\n";

	$out .= "\t\t" . '<loc>' . esc_xml( (string) ( $entry['loc'] ?? '' ) ) . '</loc>' . "\n";

	if ( ! empty( $entry['lastmod'] ) ) {
		$out .= "\t\t" . '<lastmod>' . esc_xml( (string) $entry['lastmod'] ) . '</lastmod>' . "\n";
	}

	if ( ! empty( $entry['changefreq'] ) ) {
		$out .= "\t\t" . '<changefreq>' . esc_xml( (string) $entry['changefreq'] ) . '</changefreq>' . "\n";
	}

	if ( ! empty( $entry['priority'] ) ) {
		$out .= "\t\t" . '<priority>' . esc_xml( (string) $entry['priority'] ) . '</priority>' . "\n";
	}

	if ( $images && ! empty( $entry['images'] ) && is_array( $entry['images'] ) ) {
		foreach ( $entry['images'] as $image ) {
			$out .= "\t\t" . '<image:image>' . "\n";
			$out .= "\t\t\t" . '<image:loc>' . esc_xml( (string) ( $image['loc'] ?? '' ) ) . '</image:loc>' . "\n";

			if ( '' !== (string) ( $image['title'] ?? '' ) ) {
				$out .= "\t\t\t" . '<image:title>' . esc_xml( (string) $image['title'] ) . '</image:title>' . "\n";
			}

			if ( '' !== (string) ( $image['caption'] ?? '' ) ) {
				$out .= "\t\t\t" . '<image:caption>' . esc_xml( (string) $image['caption'] ) . '</image:caption>' . "\n";
			}

			$out .= "\t\t" . '</image:image>' . "\n";
		}
	}

	if ( $news && ! empty( $entry['news'] ) && is_array( $entry['news'] ) ) {
		$out .= "\t\t" . '<news:news>' . "\n";
		$out .= "\t\t\t" . '<news:publication>' . "\n";
		$out .= "\t\t\t\t" . '<news:name>' . esc_xml( (string) ( $entry['news']['name'] ?? '' ) ) . '</news:name>' . "\n";
		$out .= "\t\t\t\t" . '<news:language>' . esc_xml( (string) ( $entry['news']['language'] ?? '' ) ) . '</news:language>' . "\n";
		$out .= "\t\t\t" . '</news:publication>' . "\n";
		$out .= "\t\t\t" . '<news:publication_date>' . esc_xml( (string) ( $entry['news']['date'] ?? '' ) ) . '</news:publication_date>' . "\n";
		$out .= "\t\t\t" . '<news:title>' . esc_xml( (string) ( $entry['news']['title'] ?? '' ) ) . '</news:title>' . "\n";

		if ( '' !== (string) ( $entry['news']['keywords'] ?? '' ) ) {
			$out .= "\t\t\t" . '<news:keywords>' . esc_xml( (string) $entry['news']['keywords'] ) . '</news:keywords>' . "\n";
		}

		$out .= "\t\t" . '</news:news>' . "\n";
	}

	if ( $film && ! empty( $entry['video'] ) && is_array( $entry['video'] ) ) {
		$video = $entry['video'];

		$out .= "\t\t" . '<video:video>' . "\n";
		$out .= "\t\t\t" . '<video:thumbnail_loc>' . esc_xml( (string) ( $video['thumbnail'] ?? '' ) ) . '</video:thumbnail_loc>' . "\n";
		$out .= "\t\t\t" . '<video:title>' . esc_xml( (string) ( $video['title'] ?? '' ) ) . '</video:title>' . "\n";
		$out .= "\t\t\t" . '<video:description>' . esc_xml( (string) ( $video['desc'] ?? '' ) ) . '</video:description>' . "\n";
		$out .= "\t\t\t" . '<video:player_loc>' . esc_xml( (string) ( $video['player'] ?? '' ) ) . '</video:player_loc>' . "\n";

		if ( ! empty( $video['seconds'] ) ) {
			$out .= "\t\t\t" . '<video:duration>' . (int) $video['seconds'] . '</video:duration>' . "\n";
		}

		if ( '' !== (string) ( $video['published'] ?? '' ) ) {
			$out .= "\t\t\t" . '<video:publication_date>' . esc_xml( (string) $video['published'] ) . '</video:publication_date>' . "\n";
		}

		$out .= "\t\t" . '</video:video>' . "\n";
	}

	return $out . "\t" . '</url>' . "\n";
}

/**
 * The lists of the sitemap: a name, a kind, a count and a first address.
 *
 * @param bool $all Keep the empty lists too.
 * @return array<string, array<string, mixed>>
 */
function sitemap_lists( bool $all = false ): array {
	static $done = array();

	$key = $all ? 'all' : 'live';

	if ( isset( $done[ $key ] ) ) {
		return $done[ $key ];
	}

	$out  = array();
	$size = sitemap_page_size();

	foreach ( list_map() as $name => $item ) {
		$total = 'type' === $item['kind'] ? type_total( $item['id'] ) : term_total( $item['id'] );
		$last  = 'type' === $item['kind'] ? type_lastmod( $item['id'] ) : '';

		$out[ $name ] = array(
			'name'    => $name,
			'kind'    => $item['kind'],
			'id'      => $item['id'],
			'label'   => $item['label'],
			'count'   => $total,
			'pages'   => max( 1, (int) ceil( $total / $size ) ),
			'lastmod' => $last,
			'url'     => list_url( $name, 1 ),
		);
	}

	if ( news_on() ) {
		$news = news_entries();

		$out['news'] = array(
			'name'    => 'news',
			'kind'    => 'news',
			'id'      => 'news',
			'label'   => desk_t( 'Hírek', 'News' ),
			'count'   => $news['total'],
			'pages'   => 1,
			'lastmod' => array() !== $news['entries'] ? (string) ( $news['entries'][0]['lastmod'] ?? '' ) : '',
			'url'     => home_url( '/news-sitemap.xml' ),
		);
	}

	if ( 1 === (int) setting( 'sitemap_video' ) ) {
		$films = video_all_entries();

		$out['video'] = array(
			'name'    => 'video',
			'kind'    => 'video',
			'id'      => 'video',
			'label'   => desk_t( 'Filmek', 'Films' ),
			'count'   => count( $films ),
			'pages'   => 1,
			'lastmod' => array() !== $films ? (string) ( $films[0]['lastmod'] ?? '' ) : '',
			'url'     => home_url( '/video-sitemap.xml' ),
		);
	}

	$custom = custom_entries();

	if ( $custom['total'] > 0 ) {
		$out['custom'] = array(
			'name'    => 'custom',
			'kind'    => 'custom',
			'id'      => 'custom',
			'label'   => desk_t( 'Saját hivatkozások', 'Own addresses' ),
			'count'   => $custom['total'],
			'pages'   => max( 1, (int) ceil( $custom['total'] / $size ) ),
			'lastmod' => '',
			'url'     => home_url( '/sitemap-custom-1.xml' ),
		);
	}

	if ( ! $all ) {
		$out = array_filter(
			$out,
			static function ( array $item ): bool {
				return $item['count'] > 0;
			}
		);
	}

	$done[ $key ] = $out;

	return $out;
}

/**
 * The post types and the taxonomies of the sitemap, by the name in the address.
 *
 * @return array<string, array<string, string>>
 */
function list_map(): array {
	$map = array();

	foreach ( sitemap_post_types() as $type ) {
		if ( ! type_enabled( $type ) ) {
			continue;
		}

		$map[ $type ] = array(
			'kind'  => 'type',
			'id'    => $type,
			'label' => type_label( $type ),
		);
	}

	foreach ( sitemap_taxonomies() as $taxonomy ) {
		if ( ! taxonomy_enabled( $taxonomy ) ) {
			continue;
		}

		$name = $taxonomy;

		if ( isset( $map[ $name ] ) || in_array( $name, array( 'news', 'video', 'custom' ), true ) ) {
			$name = 'tax-' . $taxonomy;
		}

		$map[ $name ] = array(
			'kind'  => 'tax',
			'id'    => $taxonomy,
			'label' => taxonomy_label( $taxonomy ),
		);
	}

	return $map;
}

/**
 * The address of one page of a list.
 *
 * @param string $name The name of the list.
 * @param int    $page The page.
 */
function list_url( string $name, int $page ): string {
	$map = list_map();

	if ( isset( $map[ $name ] ) ) {
		return home_url( '/sitemap-' . $name . '-' . max( 1, $page ) . '.xml' );
	}

	if ( 'custom' === $name ) {
		return home_url( '/sitemap-custom-' . max( 1, $page ) . '.xml' );
	}

	return '';
}

/**
 * The answer of one page of a list.
 *
 * @param string $name The name of the list.
 * @param int    $page The page.
 */
function sitemap_list_answer( string $name, int $page ): string {
	if ( 'custom' === $name ) {
		$custom = custom_entries( $page );

		if ( 0 === $custom['total'] || $page > max( 1, (int) ceil( $custom['total'] / sitemap_page_size() ) ) ) {
			return '';
		}

		return memo(
			sitemap_cache_key( 'custom', '', $page ),
			static function () use ( $page ): string {
				return sitemap_custom_xml( $page );
			}
		);
	}

	$map = list_map();

	if ( ! isset( $map[ $name ] ) ) {
		return '';
	}

	$item  = $map[ $name ];
	$total = 'type' === $item['kind'] ? type_total( $item['id'] ) : term_total( $item['id'] );

	/* A page past the end answers nothing, so the address is a 404 and the
	   search engine does not keep an empty file. */
	if ( $total < 1 || $page > max( 1, (int) ceil( $total / sitemap_page_size() ) ) ) {
		return '';
	}

	return memo(
		sitemap_cache_key( 'list', $name, $page ),
		static function () use ( $name, $page ): string {
			return sitemap_list_xml( $name, $page );
		}
	);
}

/**
 * One page of a post type or a taxonomy.
 *
 * @param string $name The name of the list.
 * @param int    $page The page.
 */
function sitemap_list_xml( string $name, int $page ): string {
	$map = list_map();

	if ( ! isset( $map[ $name ] ) ) {
		return '';
	}

	$item = $map[ $name ];

	if ( 'type' === $item['kind'] ) {
		$data   = type_entries( $item['id'], $page );
		$images = 1 === (int) setting( 'sitemap_images' );
	} else {
		$data   = term_entries( $item['id'], $page );
		$images = false;
	}

	$out = xml_open( $images ? NS_IMAGE : '' );

	foreach ( $data['entries'] as $entry ) {
		$out .= url_block( $entry, $images );
	}

	return $out . '</urlset>' . "\n";
}

/**
 * One page of the addresses of the box.
 *
 * @param int $page The page.
 */
function sitemap_custom_xml( int $page ): string {
	$data = custom_entries( $page );
	$out  = xml_open();

	foreach ( $data['entries'] as $entry ) {
		$out .= url_block( $entry, false );
	}

	return $out . '</urlset>' . "\n";
}

/**
 * The news sitemap.
 */
function sitemap_news_xml(): string {
	$data   = news_entries();
	$images = 1 === (int) setting( 'sitemap_images' );
	$out    = xml_open( $images ? NS_IMAGE . ' ' . NS_NEWS : NS_NEWS );

	foreach ( $data['entries'] as $entry ) {
		$out .= url_block( $entry, $images, true );
	}

	return $out . '</urlset>' . "\n";
}

/**
 * The video sitemap.
 */
function sitemap_video_xml(): string {
	$out = xml_open( NS_IMAGE . ' ' . NS_NEWS . ' ' . NS_VIDEO );

	foreach ( video_all_entries() as $entry ) {
		$out .= url_block( $entry, true, false, true );
	}

	return $out . '</urlset>' . "\n";
}

/**
 * The index: every page of every list.
 */
function sitemap_index_xml(): string {
	$out  = '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
	$out .= '<?xml-stylesheet type="text/xsl" href="' . esc_xml( home_url( '/sitemap.xsl' ) ) . '"?>' . "\n";
	$out .= '<sitemapindex xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";

	foreach ( sitemap_lists() as $list ) {
		$pages = (int) $list['pages'];
		$kind  = (string) $list['kind'];

		for ( $page = 1; $page <= $pages; $page++ ) {
			if ( 'type' === $kind || 'tax' === $kind ) {
				$url = list_url( (string) $list['name'], $page );
			} elseif ( 'custom' === $kind ) {
				$url = home_url( '/sitemap-custom-' . $page . '.xml' );
			} else {
				$url = (string) $list['url'];
			}

			if ( '' === $url ) {
				continue;
			}

			$out .= "\t" . '<sitemap>' . "\n";
			$out .= "\t\t" . '<loc>' . esc_xml( $url ) . '</loc>' . "\n";

			if ( '' !== (string) $list['lastmod'] ) {
				$out .= "\t\t" . '<lastmod>' . esc_xml( (string) $list['lastmod'] ) . '</lastmod>' . "\n";
			}

			$out .= "\t" . '</sitemap>' . "\n";
		}
	}

	return $out . '</sitemapindex>' . "\n";
}

/**
 * The key of one page in the cache.
 *
 * @param string $kind The kind of the page.
 * @param string $name The name of the list.
 * @param int    $page The page.
 */
function sitemap_cache_key( string $kind, string $name = '', int $page = 0 ): string {
	$stamp = (int) get_option( 'change_seo_sitemap_stamp', 0 );

	return 'cs_sm_' . $stamp . '_' . substr( md5( $kind . '|' . $name . '|' . $page ), 0, 12 );
}

/**
 * A page of a sitemap from the cache, or made now and kept.
 *
 * @param string   $key  The key in the cache.
 * @param callable $make The maker of the page.
 */
function memo( string $key, callable $make ): string {
	$hit = get_transient( $key );

	if ( is_string( $hit ) && '' !== $hit ) {
		return $hit;
	}

	$body = (string) $make();

	if ( '' === $body ) {
		return '';
	}

	set_transient( $key, $body, SITEMAP_TTL );

	$keys = get_option( 'change_seo_sitemap_keys', array() );
	$keys = is_array( $keys ) ? $keys : array();

	$keys[ $key ] = time();

	update_option( 'change_seo_sitemap_keys', $keys, false );

	return $body;
}

/**
 * When the cache of a page was made, or zero.
 *
 * @param string $key The key in the cache.
 */
function memo_time( string $key ): int {
	$keys = get_option( 'change_seo_sitemap_keys', array() );

	return is_array( $keys ) && isset( $keys[ $key ] ) ? (int) $keys[ $key ] : 0;
}

/**
 * Empty the cache of every page.
 */
function sitemap_cache_clear(): int {
	$keys = get_option( 'change_seo_sitemap_keys', array() );
	$done = 0;

	if ( is_array( $keys ) ) {
		foreach ( array_keys( $keys ) as $key ) {
			delete_transient( (string) $key );
			$done++;
		}
	}

	update_option( 'change_seo_sitemap_keys', array(), false );
	update_option( 'change_seo_sitemap_stamp', time(), false );

	return $done;
}

/**
 * When the first page of one list was kept, or zero.
 *
 * @param array<string, mixed> $list One line of sitemap_lists().
 */
function list_cache_time( array $list ): int {
	$kind = (string) ( $list['kind'] ?? 'type' );
	$name = (string) ( $list['name'] ?? '' );

	if ( 'news' === $kind ) {
		return memo_time( sitemap_cache_key( 'news' ) );
	}

	if ( 'video' === $kind ) {
		return memo_time( sitemap_cache_key( 'video' ) );
	}

	if ( 'custom' === $kind ) {
		return memo_time( sitemap_cache_key( 'custom', '', 1 ) );
	}

	return memo_time( sitemap_cache_key( 'list', $name, 1 ) );
}

/**
 * Empty the cache, then make every page again. The desk asked for it, so the
 * pages are warm for the first reader.
 *
 * @return int The pages made.
 */
function sitemap_rebuild(): int {
	sitemap_cache_clear();

	$done = 0;

	if ( '' !== memo( sitemap_cache_key( 'index' ), __NAMESPACE__ . '\sitemap_index_xml' ) ) {
		$done++;
	}

	foreach ( sitemap_lists() as $list ) {
		$name  = (string) $list['name'];
		$kind  = (string) $list['kind'];
		$pages = max( 1, (int) $list['pages'] );

		if ( 'news' === $kind ) {
			if ( '' !== memo( sitemap_cache_key( 'news' ), __NAMESPACE__ . '\sitemap_news_xml' ) ) {
				$done++;
			}

			continue;
		}

		if ( 'video' === $kind ) {
			if ( '' !== memo( sitemap_cache_key( 'video' ), __NAMESPACE__ . '\sitemap_video_xml' ) ) {
				$done++;
			}

			continue;
		}

		for ( $page = 1; $page <= $pages; $page++ ) {
			if ( '' !== sitemap_list_answer( $name, $page ) ) {
				$done++;
			}
		}
	}

	if ( 1 === (int) setting( 'sitemap_rss' ) ) {
		if ( '' !== memo( sitemap_cache_key( 'rss' ), __NAMESPACE__ . '\rss_sitemap' ) ) {
			$done++;
		}
	}

	return $done;
}

/**
 * A story changed: the pages of the sitemap are old.
 *
 * @param int $post_id Story.
 */
function sitemap_flush_post( int $post_id ): void {
	if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || wp_is_post_revision( $post_id ) ) {
		return;
	}

	sitemap_cache_clear();
}
add_action( 'save_post', __NAMESPACE__ . '\sitemap_flush_post', 20 );
add_action( 'deleted_post', __NAMESPACE__ . '\sitemap_flush_post' );

/**
 * A term changed: the pages of the sitemap are old.
 */
function sitemap_flush_term(): void {
	sitemap_cache_clear();
}
add_action( 'edited_term', __NAMESPACE__ . '\sitemap_flush_term' );
add_action( 'delete_term', __NAMESPACE__ . '\sitemap_flush_term' );
add_action( 'created_term', __NAMESPACE__ . '\sitemap_flush_term' );

/**
 * The settings changed: the pages of the sitemap are old.
 */
function sitemap_flush_settings(): void {
	sitemap_cache_clear();
}
add_action( 'update_option_change_seo', __NAMESPACE__ . '\sitemap_flush_settings' );

/**
 * The sitemap of WordPress core stands down while this one answers.
 *
 * @param bool $enabled Is the core sitemap on?
 */
function core_sitemap_off( bool $enabled ): bool {
	/* This plugin is the one owner of the sitemap while its switch is on. With
	   the switch off it answers nothing, so WordPress may answer again. When a
	   bigger SEO plugin runs the site, the answer is not ours to change. */
	return sitemap_on() ? false : $enabled;
}
add_filter( 'wp_sitemaps_enabled', __NAMESPACE__ . '\core_sitemap_off' );

/**
 * The robots file: the lines of the desk, then the sitemaps.
 *
 * @param string $output The file as WordPress writes it.
 * @param bool   $public Is the site public?
 */
function robots_file( string $output, bool $public ): string {
	if ( ! $public ) {
		return $output;
	}

	$out   = rtrim( $output );
	$extra = trim( (string) setting( 'robots_extra' ) );

	if ( '' !== $extra ) {
		$out .= "\n" . $extra;
	}

	if ( sitemap_on() && false === stripos( $out, 'Sitemap:' ) ) {
		$out .= "\nSitemap: " . home_url( '/wp-sitemap.xml' );

		if ( news_on() ) {
			$out .= "\nSitemap: " . home_url( '/news-sitemap.xml' );
		}

		if ( 1 === (int) setting( 'sitemap_video' ) && array() !== video_all_entries() ) {
			$out .= "\nSitemap: " . home_url( '/video-sitemap.xml' );
		}
	}

	return $out . "\n";
}
add_filter( 'robots_txt', __NAMESPACE__ . '\robots_file', 10, 2 );
