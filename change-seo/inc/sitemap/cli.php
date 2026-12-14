<?php
/**
 * The command line of the sitemap:
 *
 *   wp change-seo sitemap status
 *   wp change-seo sitemap rebuild
 *   wp change-seo sitemap urls --kind=news
 *   wp change-seo sitemap submit
 *
 * @package ChangeSeo
 */

declare( strict_types = 1 );

namespace ChangeSeo;

defined( 'ABSPATH' ) || exit;

/**
 * The four commands of the sitemap.
 */
final class Sitemap_Command {

	/**
	 * The lists, their address and their number of pages.
	 *
	 * ## OPTIONS
	 *
	 * [--all]
	 * : Show the empty lists too.
	 *
	 * ## EXAMPLES
	 *
	 *     wp change-seo sitemap status
	 *
	 * @param array<int, string>    $args  The arguments.
	 * @param array<string, string> $assoc The flags.
	 */
	public function status( array $args, array $assoc ): void {
		unset( $args );

		$all   = isset( $assoc['all'] );
		$lists = sitemap_lists( $all );
		$rows  = array();

		$on  = desk_t( 'be', 'on' );
		$off = desk_t( 'ki', 'off' );
		$now = array(
			desk_t( 'oldaltérkép', 'sitemap' )   => sitemap_on(),
			desk_t( 'képek', 'images' )          => 1 === (int) setting( 'sitemap_images' ),
			desk_t( 'hírek', 'news' )            => news_on(),
			desk_t( 'filmek', 'video' )          => 1 === (int) setting( 'sitemap_video' ),
			desk_t( 'hírcsatorna', 'rss' )       => 1 === (int) setting( 'sitemap_rss' ),
			'IndexNow'                           => indexnow_on(),
		);

		$state = array();

		foreach ( $now as $word => $is_on ) {
			$state[] = $word . ': ' . ( $is_on ? $on : $off );
		}

		\WP_CLI::line( implode( ' | ', $state ) );
		\WP_CLI::line( '' );

		$head = array(
			desk_t( 'név', 'name' ),
			desk_t( 'lista', 'label' ),
			desk_t( 'cím', 'url' ),
			desk_t( 'hivatkozások', 'count' ),
			desk_t( 'oldalak', 'pages' ),
			desk_t( 'gyorsítótár', 'kept' ),
		);

		foreach ( $lists as $list ) {
			$when   = list_cache_time( $list );
			$rows[] = array(
				$head[0] => (string) $list['name'],
				$head[1] => (string) $list['label'],
				$head[2] => (string) $list['url'],
				$head[3] => (int) $list['count'],
				$head[4] => (int) $list['pages'],
				$head[5] => $when > 0 ? gmdate( 'Y-m-d H:i:s', $when ) : '-',
			);
		}

		\WP_CLI\Utils\format_items( 'table', $rows, $head );
	}

	/**
	 * Make every page of the sitemap again, and keep them.
	 *
	 * ## EXAMPLES
	 *
	 *     wp change-seo sitemap rebuild
	 *
	 * @param array<int, string>    $args  The arguments.
	 * @param array<string, string> $assoc The flags.
	 */
	public function rebuild( array $args, array $assoc ): void {
		unset( $args, $assoc );

		$done = sitemap_rebuild();

		\WP_CLI::success( sprintf( desk_t( 'A gyorsítótár új. %d oldal készült el.', 'The cache is new. %d page(s) made.' ), $done ) );
	}

	/**
	 * The addresses of one list.
	 *
	 * ## OPTIONS
	 *
	 * [--kind=<kind>]
	 * : The list: a post type, a taxonomy, news, video or custom.
	 *
	 * ## EXAMPLES
	 *
	 *     wp change-seo sitemap urls --kind=news
	 *
	 * @param array<int, string>    $args  The arguments.
	 * @param array<string, string> $assoc The flags.
	 */
	public function urls( array $args, array $assoc ): void {
		unset( $args );

		$kind = (string) ( $assoc['kind'] ?? 'post' );

		if ( 'news' === $kind ) {
			$data = news_entries();
		} elseif ( 'video' === $kind ) {
			$data = video_entries( 1 );
		} elseif ( 'custom' === $kind ) {
			$data = custom_entries();
		} else {
			$map = list_map();

			if ( ! isset( $map[ $kind ] ) ) {
				/* translators: %s: the name a person typed. */
				\WP_CLI::error( sprintf( desk_t( 'Nincs ilyen lista: %s', 'No such list: %s' ), $kind ) );
				return;
			}

			$item = $map[ $kind ];
			$data = 'type' === $item['kind'] ? type_entries( $item['id'], 1 ) : term_entries( $item['id'], 1 );
		}

		if ( array() === $data['entries'] ) {
			\WP_CLI::warning( desk_t( 'A lista üres.', 'The list is empty.' ) );
			return;
		}

		foreach ( $data['entries'] as $entry ) {
			\WP_CLI::line( (string) $entry['loc'] );
		}
	}

	/**
	 * Send the newest addresses to IndexNow.
	 *
	 * ## EXAMPLES
	 *
	 *     wp change-seo sitemap submit
	 *
	 * @param array<int, string>    $args  The arguments.
	 * @param array<string, string> $assoc The flags.
	 */
	public function submit( array $args, array $assoc ): void {
		unset( $args, $assoc );

		if ( ! indexnow_on() ) {
			\WP_CLI::warning( desk_t( 'Az IndexNow ki van kapcsolva. Előbb kapcsold be.', 'IndexNow is off. Turn it on first.' ) );
			return;
		}

		$urls = indexnow_newest();

		$answer = indexnow_send( $urls, 'manual' );

		if ( $answer['sent'] ) {
			\WP_CLI::success( sprintf( desk_t( '%d cím elment. Válasz: %d %s', '%d address(es) sent. Answer: %d %s' ), count( $urls ), (int) $answer['code'], $answer['message'] ) );
			return;
		}

		\WP_CLI::warning( $answer['message'] );
	}
}

if ( defined( 'WP_CLI' ) && WP_CLI ) {
	\WP_CLI::add_command( 'change-seo sitemap', __NAMESPACE__ . '\Sitemap_Command' );
}
