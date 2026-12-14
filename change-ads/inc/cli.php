<?php
/**
 * The command line of the islands: the desk screens, without a browser.
 *
 *   wp change-ads island list
 *   wp change-ads island add --title="Autumn sale" --place=header --format=video --video=https://…/film.mp4
 *   wp change-ads island off --id=12
 *
 * @package ChangeAds
 */

declare( strict_types = 1 );

namespace ChangeAds;

defined( 'ABSPATH' ) || exit;

if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	return;
}

/**
 * The islands from the command line.
 */
class Island_Command {

	/**
	 * The adverts and their fields.
	 *
	 * ## OPTIONS
	 *
	 * [--place=<place>]
	 * : One place only.
	 *
	 * [--running]
	 * : Only the islands that run today.
	 *
	 * @param array<int, string>    $args  The arguments.
	 * @param array<string, string> $assoc The flags.
	 */
	public function list( array $args = array(), array $assoc = array() ): void {
		$place   = isset( $assoc['place'] ) ? (string) $assoc['place'] : '';
		$running = isset( $assoc['running'] );

		$query = new \WP_Query(
			array(
				'post_type'      => AD_TYPE,
				'post_status'    => 'publish',
				'posts_per_page' => 200,
				'no_found_rows'  => true,
				'orderby'        => 'date',
				'order'          => 'DESC',
			)
		);

		$rows = array();

		foreach ( $query->posts as $ad ) {
			if ( ! $ad instanceof \WP_Post ) {
				continue;
			}

			$fields = island_fields( $ad );

			if ( '' !== $place && $fields['place'] !== $place ) {
				continue;
			}

			if ( $running && ! $fields['running'] ) {
				continue;
			}

			$rows[] = array(
				'id'       => $fields['id'],
				'title'    => $fields['title'],
				'place'    => $fields['place'],
				'format'   => $fields['format'],
				'where'    => $fields['where'],
				'priority' => $fields['priority'],
				'running'  => $fields['running'] ? 'yes' : 'no',
				'views'    => $fields['views'],
				'clicks'   => $fields['clicks'],
			);
		}

		if ( array() === $rows ) {
			\WP_CLI::log( desk_t( 'Nincs hirdetés.', 'No island yet.' ) );

			return;
		}

		\WP_CLI\Utils\format_items( 'table', $rows, array( 'id', 'title', 'place', 'format', 'where', 'priority', 'running', 'views', 'clicks' ) );
	}

	/**
	 * Create an island, or change one with --id.
	 *
	 * ## OPTIONS
	 *
	 * --title=<title>
	 * : The name of the advert.
	 *
	 * [--id=<id>]
	 * : Change this advert instead of making a new one.
	 *
	 * [--place=<place>]
	 * : header, front, section, article, article_top, article_middle, article_bottom, footer or skin.
	 *
	 * [--format=<format>]
	 * : image, text, video, motion or network.
	 *
	 * [--video=<url>]
	 * : A file, a YouTube link or a Vimeo link.
	 *
	 * [--poster=<url>]
	 * : The picture before the video plays.
	 *
	 * [--motion=<motion>]
	 * : drift, sweep or grain.
	 *
	 * [--image=<url>]
	 * : The picture of the island.
	 *
	 * [--text=<text>]
	 * : A short line under the picture.
	 *
	 * [--link=<url>]
 * : Where a click goes.
	 *
	 * [--brand=<name>]
	 * : The advertiser.
	 *
	 * [--where=<where>]
	 * : all, front, section, story, page or archive.
	 *
	 * [--ids=<ids>]
	 * : Story, page or section ids, separated by commas.
	 *
	 * [--priority=<1-10>]
	 * : The higher number wins a place.
	 *
	 * [--langs=<codes>]
	 * : Language codes, separated by commas. Empty runs in every language.
	 *
	 * [--editions=<slugs>]
	 * : Edition slugs, separated by commas. Empty runs in every edition.
	 *
	 * [--starts=<date>]
	 * : The first day, YYYY-MM-DD.
	 *
	 * [--ends=<date>]
	 * : The last day, YYYY-MM-DD.
	 *
	 * [--house]
	 * : An own advert, not paid.
	 *
	 * ## EXAMPLES
	 *
	 *     wp change-ads island add --title="Autumn sale" --place=header --format=video --video=https://example.com/sale.mp4 --link=https://example.com/sale
	 *
	 * @param array<int, string>    $args  The arguments.
	 * @param array<string, string> $assoc The flags.
	 */
	public function add( array $args = array(), array $assoc = array() ): void {
		$id = isset( $assoc['id'] ) ? (int) $assoc['id'] : 0;

		if ( '' === trim( (string) ( $assoc['title'] ?? '' ) ) ) {
			\WP_CLI::error( desk_t( 'Adj címet: --title.', 'Give a title with --title.' ) );
		}

		$saved = island_store(
			array(
				'title'     => (string) ( $assoc['title'] ?? '' ),
				'place'     => (string) ( $assoc['place'] ?? 'header' ),
				'format'    => (string) ( $assoc['format'] ?? 'image' ),
				'video'     => (string) ( $assoc['video'] ?? '' ),
				'poster'    => (string) ( $assoc['poster'] ?? '' ),
				'motion'    => (string) ( $assoc['motion'] ?? 'drift' ),
				'image'     => (string) ( $assoc['image'] ?? '' ),
				'text'      => (string) ( $assoc['text'] ?? '' ),
				'url'       => (string) ( $assoc['link'] ?? '' ),
				'brand'     => (string) ( $assoc['brand'] ?? '' ),
				'where'     => (string) ( $assoc['where'] ?? 'all' ),
				'where_ids' => (string) ( $assoc['ids'] ?? '' ),
				'priority'  => (int) ( $assoc['priority'] ?? 5 ),
				'langs'     => (string) ( $assoc['langs'] ?? '' ),
				'editions'  => (string) ( $assoc['editions'] ?? '' ),
				'starts'    => (string) ( $assoc['starts'] ?? '' ),
				'ends'      => (string) ( $assoc['ends'] ?? '' ),
				'house'     => isset( $assoc['house'] ),
				'status'    => 'publish',
			),
			$id
		);

		if ( 0 === $saved ) {
			\WP_CLI::error( desk_t( 'A hirdetés nem mentődött el.', 'The island was not saved.' ) );
		}

		\WP_CLI::success( desk_t( 'Hirdetés: ', 'Island: ' ) . $saved );
	}

	/**
	 * Turn one island off: a draft keeps its fields and prints nowhere.
	 *
	 * ## OPTIONS
	 *
	 * --id=<id>
	 * : The advert.
	 *
	 * @param array<int, string>    $args  The arguments.
	 * @param array<string, string> $assoc The flags.
	 */
	public function off( array $args = array(), array $assoc = array() ): void {
		$id = isset( $assoc['id'] ) ? (int) $assoc['id'] : 0;

		if ( $id <= 0 ) {
			\WP_CLI::error( desk_t( 'Add meg az azonosítót: --id.', 'Give the id with --id.' ) );
		}

		$ad = get_post( $id );

		if ( ! $ad instanceof \WP_Post || AD_TYPE !== $ad->post_type ) {
			\WP_CLI::error( desk_t( 'Nincs ilyen hirdetés.', 'No such island.' ) );
		}

		wp_update_post(
			array(
				'ID'          => $id,
				'post_status' => 'draft',
			)
		);

		\WP_CLI::success( desk_t( 'A hirdetés kikapcsolva: ', 'The island is off: ' ) . $id );
	}
}

/**
 * The languages and the editions of the desk, from the command line.
 */
class Language_Command {

	/**
	 * The lists, and the codes of this view.
	 *
	 * @param array<int, string>    $args  The arguments.
	 * @param array<string, string> $assoc The flags.
	 */
	public function list( array $args = array(), array $assoc = array() ): void {
		$rows = array();

		foreach ( language_list() as $code => $label ) {
			$rows[] = array( 'kind' => 'language', 'code' => $code, 'label' => $label );
		}

		foreach ( edition_list_desk() as $slug => $label ) {
			$rows[] = array( 'kind' => 'edition', 'code' => $slug, 'label' => $label );
		}

		if ( array() === $rows ) {
			\WP_CLI::log( desk_t( 'Nincs nyelv és nincs kiadás.', 'No language and no edition.' ) );

			return;
		}

		\WP_CLI\Utils\format_items( 'table', $rows, array( 'kind', 'code', 'label' ) );
	}

	/**
	 * Write the lists of the desk.
	 *
	 * ## OPTIONS
	 *
	 * [--langs=<lines>]
	 * : One "code | name" on a line, or a comma separated list of codes.
	 *
	 * [--editions=<lines>]
	 * : The same for the editions.
	 *
	 * [--add]
	 * : Add to the stored lists instead of replacing them.
	 *
	 * ## EXAMPLES
	 *
	 *     wp change-ads language save --langs="hu | Magyar" --editions="dubai | Dubai"
	 *
	 * @param array<int, string>    $args  The arguments.
	 * @param array<string, string> $assoc The flags.
	 */
	public function save( array $args = array(), array $assoc = array() ): void {
		$option = get_option( OPTION, array() );
		$option = is_array( $option ) ? $option : array();
		$add    = isset( $assoc['add'] );

		foreach ( array( 'langs' => 'languages', 'editions' => 'editions' ) as $flag => $key ) {
			if ( ! isset( $assoc[ $flag ] ) ) {
				continue;
			}

			$list = parse_pairs( (string) $assoc[ $flag ] );

			if ( 1 === count( $list ) && false !== strpos( (string) $assoc[ $flag ], ',' ) ) {
				$list = parse_pairs( str_replace( ',', "\n", (string) $assoc[ $flag ] ) );
			}

			$option[ $key ] = $add ? array_merge( (array) ( $option[ $key ] ?? array() ), $list ) : $list;
		}

		update_option( OPTION, $option, false );

		\WP_CLI::success( desk_t( 'A listák elmentve.', 'The lists are saved.' ) );
	}
}

\WP_CLI::add_command( 'change-ads island', __NAMESPACE__ . '\\Island_Command' );
\WP_CLI::add_command( 'change-ads language', __NAMESPACE__ . '\\Language_Command' );
