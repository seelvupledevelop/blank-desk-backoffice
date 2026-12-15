<?php
/**
 * The two doors of a person who does not use the block editor: a shortcode in
 * the text, and a plain call in a theme.
 *
 * Both end in dispatch(), the same renderer as the block, so the three doors
 * cannot differ.
 *
 * The theme calls live in the global namespace, because a theme calls them
 * without a prefix of the plugin. Every one of them returns a string and
 * prints nothing, so a theme guards it with function_exists() and echoes the
 * answer.
 *
 * @package ChangeBlocks
 */

declare( strict_types = 1 );

namespace ChangeBlocks {

	defined( 'ABSPATH' ) || exit;

	add_action( 'init', __NAMESPACE__ . '\\register_shortcodes', 11 );

	/**
	 * The shortcodes, and the block each one calls.
	 *
	 * The list holds the name of a shortcode setting and the name of the block
	 * setting it fills. A name that is not in the list is not a setting, and it
	 * prints nothing.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	function shortcode_specs(): array {
		$story = array(
			'count'  => 'count',
			'offset' => 'offset',
			'source' => 'source',
			'order'  => 'order',
			'look'   => 'look',
			'fade'   => 'fade',
			'id'     => 'cbId',
		);

		return array(
			'change_tape'         => array(
				'block'    => 'change/blocks-ticker',
				'settings' => array_merge(
					$story,
					array(
						'time'  => 'time',
						'speed' => 'speed',
					)
				),
			),
			'change_headlines'    => array(
				'block'    => 'change/blocks-headlines',
				'settings' => array_merge(
					$story,
					array( 'time' => 'time' )
				),
			),
			'change_cards'        => array(
				'block'    => 'change/blocks-cards',
				'settings' => array_merge(
					$story,
					array(
						'kicker'  => 'kicker',
						'time'    => 'time',
						'excerpt' => 'excerpt',
						'picture' => 'picture',
					)
				),
			),
			'change_carousel'     => array(
				'block'    => 'change/blocks-carousel',
				'settings' => array_merge(
					$story,
					array(
						'mode'    => 'mode',
						'excerpt' => 'excerpt',
						'picture' => 'picture',
						'speed'   => 'speed',
					)
				),
			),
			'change_headliner'    => array(
				'block'    => 'change/blocks-headliner',
				'settings' => array_merge(
					$story,
					array( 'label' => 'label' )
				),
			),
			'change_grid'         => array(
				'block'    => 'change/blocks-grid',
				'settings' => array_merge(
					$story,
					array(
						'kicker'  => 'kicker',
						'time'    => 'time',
						'excerpt' => 'excerpt',
						'picture' => 'picture',
						'columns' => 'columns',
						'feature' => 'feature',
					)
				),
			),
			'change_section_head' => array(
				'block'    => 'change/blocks-section-head',
				'settings' => array(
					'title'    => 'title',
					'link'     => 'linkText',
					'link_url' => 'linkUrl',
					'look'     => 'look',
					'fade'     => 'fade',
					'id'       => 'cbId',
				),
			),
			'change_market_ticker' => array(
				'block'    => 'change/blocks-market-ticker',
				'settings' => array(
					'kind'  => 'kind',
					'label' => 'label',
					'move'  => 'move',
					'speed' => 'speed',
					'look'  => 'look',
					'fade'  => 'fade',
					'id'    => 'cbId',
				),
			),
			'change_quote'        => array(
				'block'    => 'change/blocks-quote',
				'content'  => 'text',
				'settings' => array(
					'text'   => 'text',
					'cite'   => 'cite',
					'who'    => 'cite',
					'effect' => 'effect',
					'fade'   => 'fade',
					'look'   => 'look',
					'id'     => 'cbId',
				),
			),
			'change_text'         => array(
				'block'    => 'change/blocks-text',
				'settings' => array(
					'text'   => 'text',
					'effect' => 'effect',
					'fade'   => 'fade',
					'look'   => 'look',
					'id'     => 'cbId',
				),
			),
			'change_ad'           => array(
				'block'    => 'change/blocks-ad',
				'settings' => array(
					'place' => 'place',
					'slot'  => 'place',
					'label' => 'label',
					'brand' => 'brand',
					'title' => 'title',
					'body'  => 'body',
					'cta'   => 'cta',
					'mark'  => 'mark',
					'fade'  => 'fade',
					'look'  => 'look',
					'id'    => 'cbId',
				),
			),
			'change_market_quotes' => array(
				'block'    => 'change/blocks-market-quotes',
				'settings' => array(
					'symbols' => 'symbols',
					'kind'    => 'kind',
					'layout'  => 'layout',
					'look'    => 'look',
					'fade'    => 'fade',
					'id'      => 'cbId',
				),
			),
		);
	}

	/**
	 * Put the shortcodes in the list of WordPress.
	 *
	 * The old name of the news tape, change_ticker, comes back as a second name
	 * for it, but only when no other plugin holds that name. change-market
	 * gives [change_ticker] to the price tape, and that name must stay his: a
	 * page that asks for the price tape gets the price tape.
	 */
	function register_shortcodes(): void {
		foreach ( array_keys( shortcode_specs() ) as $tag ) {
			add_shortcode(
				$tag,
				static function ( $attributes = array(), $content = '', $name = '' ) use ( $tag ): string {
					return shortcode( $tag, is_array( $attributes ) ? $attributes : array(), (string) $content );
				}
			);
		}

		if ( shortcode_exists( 'change_ticker' ) ) {
			return;
		}

		add_shortcode(
			'change_ticker',
			static function ( $attributes = array(), $content = '', $name = '' ): string {
				return shortcode( 'change_tape', is_array( $attributes ) ? $attributes : array() );
			}
		);

		$GLOBALS['change_blocks_ticker_alias'] = true;
	}

	/**
	 * Does the old name of the news tape print the news tape? It does when
	 * change-market is not active, because then no other plugin holds the name.
	 */
	function ticker_alias_active(): bool {
		return ! empty( $GLOBALS['change_blocks_ticker_alias'] );
	}

	/**
	 * The HTML of one shortcode.
	 *
	 * @param string               $tag        The name of the shortcode, without the brackets.
	 * @param array<string, mixed> $attributes The values between the brackets.
	 */
	function shortcode( string $tag, array $attributes = array(), string $content = '' ): string {
		$specs = shortcode_specs();

		if ( ! isset( $specs[ $tag ] ) ) {
			return '';
		}

		$spec = $specs[ $tag ];
		$args = shortcode_args( $spec, $attributes );

		/* A quote may carry its words between the brackets instead. */
		if ( isset( $spec['content'] ) && '' === (string) ( $args[ (string) $spec['content'] ] ?? '' ) ) {
			$words = trim( sanitize_text_field( wp_strip_all_tags( $content ) ) );

			if ( '' !== $words ) {
				$args[ (string) $spec['content'] ] = $words;
			}
		}

		if ( is_feed() ) {
			return feed_text( (string) $spec['block'], $args );
		}

		return dispatch( (string) $spec['block'], $args );
	}

	/**
	 * Clean the values of a shortcode, one by one, by the type of the block
	 * setting they fill.
	 *
	 * @param array<string, mixed> $spec       The shortcode and its block.
	 * @param array<string, mixed> $attributes The values between the brackets.
	 * @return array<string, mixed>
	 */
	function shortcode_args( array $spec, array $attributes ): array {
		$block  = (string) $spec['block'];
		$blocks = block_specs();
		$args   = array();

		foreach ( $attributes as $key => $value ) {
			$key = (string) $key;

			if ( ! isset( $spec['settings'][ $key ] ) || is_array( $value ) ) {
				continue;
			}

			$target = (string) $spec['settings'][ $key ];
			$type   = (string) ( $blocks[ $block ]['attributes'][ $target ]['type'] ?? 'string' );

			if ( 'number' === $type ) {
				$args[ $target ] = shortcode_number( $target, $value );
			} elseif ( 'boolean' === $type ) {
				$args[ $target ] = shortcode_flag( (string) $value );
			} else {
				$args[ $target ] = sanitize_text_field( (string) $value );
			}
		}

		return $args;
	}

	/**
	 * A number from a shortcode, kept inside the range of its setting.
	 *
	 * @param string $key   The name of the block setting.
	 * @param mixed  $value The value.
	 */
	function shortcode_number( string $key, $value ): int {
		$number = (int) $value;

		if ( 'count' === $key ) {
			return max( 1, min( MAX_COUNT, $number ) );
		}

		if ( 'offset' === $key ) {
			return max( 0, $number );
		}

		if ( 'columns' === $key ) {
			return in_array( $number, array( 2, 3, 4 ), true ) ? $number : 4;
		}

		return $number;
	}

	/**
	 * One on or off value from a shortcode: 1, true, yes, on or igen.
	 *
	 * @param string $value The value.
	 */
	function shortcode_flag( string $value ): bool {
		return in_array( strtolower( trim( $value ) ), array( '1', 'true', 'yes', 'on', 'igen' ), true );
	}

	/**
	 * The text of a shortcode inside a feed. A feed carries no stylesheet and
	 * no script, so it gets the words and the links only.
	 *
	 * @param string               $block The name of the block.
	 * @param array<string, mixed> $args  The settings.
	 */
	function feed_text( string $block, array $args ): string {
		if ( 'change/blocks-section-head' === $block ) {
			$title = trim( (string) ( $args['title'] ?? '' ) );

			return esc_html( '' === $title ? desk_t( 'Legfrissebb', 'Latest' ) : $title );
		}

		/* A feed carries the words of a quote or a line, and no advert. */
		if ( 'change/blocks-quote' === $block || 'change/blocks-text' === $block ) {
			$text = trim( (string) ( $args['text'] ?? '' ) );

			return '' === $text ? '' : '<p>' . esc_html( $text ) . '</p>';
		}

		if ( 'change/blocks-ad' === $block ) {
			return '';
		}

		$stories = posts( $args );

		if ( array() === $stories ) {
			return esc_html( desk_t( 'Még nincs cikk.', 'No stories yet.' ) );
		}

		$lines = array();

		foreach ( $stories as $story ) {
			$title = trim( (string) get_the_title( $story ) );

			if ( '' === $title ) {
				$title = desk_t( '(nincs cím)', '(no title)' );
			}

			$lines[] = '<a href="' . esc_url( (string) get_permalink( $story ) ) . '">' . esc_html( $title ) . '</a>';
		}

		return '<p>' . implode( ' · ', $lines ) . '</p>';
	}

	/**
	 * One block by name, with its settings, as the doors of a theme ask for it.
	 *
	 * @param string               $name The block: change/blocks-grid, blocks-grid or grid.
	 * @param array<string, mixed> $args The settings.
	 */
	function widget( string $name, array $args = array() ): string {
		$block = block_name( $name );

		if ( '' === $block ) {
			return '';
		}

		return dispatch( $block, $args );
	}

	/**
	 * A short name, a long name or a bare name, turned into a block name.
	 *
	 * @param string $name The name a person wrote.
	 */
	function block_name( string $name ): string {
		$name  = str_replace( '_', '-', sanitize_text_field( $name ) );
		$specs = block_specs();

		if ( isset( $specs[ $name ] ) ) {
			return $name;
		}

		foreach ( array( 'change/blocks-', 'change/', 'blocks-' ) as $prefix ) {
			if ( isset( $specs[ $prefix . $name ] ) ) {
				return $prefix . $name;
			}
		}

		return '';
	}
}

namespace {

	use function ChangeBlocks\default_look;
	use function ChangeBlocks\widget;

	/**
	 * One widget as HTML, by name.
	 *
	 * @param string               $name The block.
	 * @param array<string, mixed> $args The settings.
	 */
	if ( ! function_exists( 'change_blocks' ) ) {
		function change_blocks( string $name, array $args = array() ): string {
			return widget( $name, $args );
	}
	}

	/**
	 * The same call, with the long name.
	 *
	 * @param string               $name The block.
	 * @param array<string, mixed> $args The settings.
	 */
	if ( ! function_exists( 'change_blocks_render' ) ) {

		function change_blocks_render( string $name, array $args = array() ): string {
			return widget( $name, $args );
		}
	}


	/**
	 * The default look of the desk, as a word.
	 */
	if ( ! function_exists( 'change_blocks_look' ) ) {

		function change_blocks_look(): string {
			return default_look();
		}
	}


	/**
	 * The ticker.
	 *
	 * @param array<string, mixed> $args The settings.
	 */
	if ( ! function_exists( 'change_blocks_ticker' ) ) {

		function change_blocks_ticker( array $args = array() ): string {
			return widget( 'change/blocks-ticker', $args );
		}
	}


	/**
	 * The headline list.
	 *
	 * @param array<string, mixed> $args The settings.
	 */
	if ( ! function_exists( 'change_blocks_headlines' ) ) {

		function change_blocks_headlines( array $args = array() ): string {
			return widget( 'change/blocks-headlines', $args );
		}
	}


	/**
	 * The row of compact cards.
	 *
	 * @param array<string, mixed> $args The settings.
	 */
	if ( ! function_exists( 'change_blocks_cards' ) ) {

		function change_blocks_cards( array $args = array() ): string {
			return widget( 'change/blocks-cards', $args );
		}
	}


	/**
	 * The carousel.
	 *
	 * @param array<string, mixed> $args The settings.
	 */
	if ( ! function_exists( 'change_blocks_carousel' ) ) {

		function change_blocks_carousel( array $args = array() ): string {
			return widget( 'change/blocks-carousel', $args );
		}
	}


	/**
	 * The narrow list with a flag.
	 *
	 * @param array<string, mixed> $args The settings.
	 */
	if ( ! function_exists( 'change_blocks_headliner' ) ) {

		function change_blocks_headliner( array $args = array() ): string {
			return widget( 'change/blocks-headliner', $args );
		}
	}


	/**
	 * The article grid.
	 *
	 * @param array<string, mixed> $args The settings.
	 */
	if ( ! function_exists( 'change_blocks_grid' ) ) {

		function change_blocks_grid( array $args = array() ): string {
			return widget( 'change/blocks-grid', $args );
		}
	}


	/**
	 * The heading and its one link.
	 *
	 * @param array<string, mixed> $args The settings.
	 */
	if ( ! function_exists( 'change_blocks_section_head' ) ) {

		function change_blocks_section_head( array $args = array() ): string {
			return widget( 'change/blocks-section-head', $args );
		}
	}


	/**
	 * A pull quote with the gold shine.
	 *
	 * @param string               $text The words.
	 * @param array<string, mixed> $args The settings.
	 */
	if ( ! function_exists( 'change_blocks_quote' ) ) {

		function change_blocks_quote( string $text = '', array $args = array() ): string {
			$args['text'] = $text;

			return widget( 'change/blocks-quote', $args );
		}
	}


	/**
	 * A line of large text: plain, in the gold gradient, or with the shine.
	 *
	 * @param string               $text The words.
	 * @param array<string, mixed> $args The settings.
	 */
	if ( ! function_exists( 'change_blocks_text' ) ) {

		function change_blocks_text( string $text = '', array $args = array() ): string {
			$args['text'] = $text;

			return widget( 'change/blocks-text', $args );
		}
	}


	/**
	 * The ad plate: a change-ads place, or the house plate.
	 *
	 * @param string               $place The place of change-ads, or none.
	 * @param array<string, mixed> $args  The settings.
	 */
	if ( ! function_exists( 'change_blocks_ad' ) ) {

		function change_blocks_ad( string $place = 'front', array $args = array() ): string {
			$args['place'] = $place;

			return widget( 'change/blocks-ad', $args );
		}
	}


	/**
	 * The price tape, from change-market, in the look of the desk.
	 *
	 * @param array<string, mixed> $args The settings.
	 */
	if ( ! function_exists( 'change_blocks_market_ticker' ) ) {

		function change_blocks_market_ticker( array $args = array() ): string {
			return widget( 'change/blocks-market-ticker', $args );
		}
	}


	/**
	 * The quote cards or the screener line, from change-market.
	 *
	 * @param string               $symbols A list of symbols.
	 * @param array<string, mixed> $args    The settings.
	 */
	if ( ! function_exists( 'change_blocks_market_quotes' ) ) {

		function change_blocks_market_quotes( string $symbols = '', array $args = array() ): string {
			$args['symbols'] = $symbols;

			return widget( 'change/blocks-market-quotes', $args );
		}
	}


	/**
	 * Put a tape in a place: inside, top, side-left, side-right or off.
	 *
	 * @param string $name  market-ticker or news-ticker.
	 * @param string $where The place.
	 */
	if ( ! function_exists( 'change_blocks_place' ) ) {

		function change_blocks_place( string $name, string $where ): bool {
			return \ChangeBlocks\place_set( $name, $where );
		}
	}

}
