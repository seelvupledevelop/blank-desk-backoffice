<?php
/**
 * The reader side: the list of the episodes, its styles and the shortcode.
 *
 * @package ChangeEpisodes
 */

declare( strict_types = 1 );

namespace ChangeEpisodes;

defined( 'ABSPATH' ) || exit;

/**
 * The styles of the list, once on the page.
 */
function assets(): void {
	static $done = false;

	if ( $done ) {
		return;
	}

	$done = true;

	wp_enqueue_style( 'change-episodes', CHANGE_EPISODES_URL . 'assets/episodes.css', array(), CHANGE_EPISODES_VERSION );
}

/**
 * One episode.
 *
 * @param array<string, mixed> $episode The episode.
 */
function episode_html( array $episode ): string {
	$cover = (string) $episode['cover'];
	$html  = '<article class="change-episode">';

	if ( '' !== $cover ) {
		$html .= '<a class="change-episode__cover" href="' . esc_url( (string) $episode['url'] ) . '">'
			. '<img src="' . esc_url( $cover ) . '" alt="" loading="lazy" decoding="async"></a>';
	}

	$html .= '<div class="change-episode__body">';
	$html .= '<h3 class="change-episode__name"><a href="' . esc_url( (string) $episode['url'] ) . '">' . esc_html( (string) $episode['title'] ) . '</a></h3>';

	if ( '' !== (string) $episode['meta'] ) {
		$html .= '<p class="change-episode__meta">' . esc_html( (string) $episode['meta'] ) . '</p>';
	}

	if ( '' !== (string) $episode['lead'] ) {
		$html .= '<p class="change-episode__lead">' . esc_html( (string) $episode['lead'] ) . '</p>';
	}

	if ( '' !== (string) $episode['audio'] ) {
		$html .= '<audio class="change-episode__audio" controls preload="none" src="' . esc_url( (string) $episode['audio'] ) . '"></audio>';
	} elseif ( '' !== (string) $episode['video'] ) {
		$html .= '<p class="change-episode__watch"><a href="' . esc_url( (string) $episode['link'] ) . '" rel="noopener">'
			. esc_html( 'youtube' === (string) $episode['platform'] ? desk_t( 'Megnézem a YouTube-on', 'Watch on YouTube' ) : desk_t( 'Megnézem a Vimeón', 'Watch on Vimeo' ) )
			. '</a></p>';
	}

	$html .= '</div></article>';

	return $html;
}

/**
 * The list of the episodes.
 *
 * @param int    $limit  How many.
 * @param string $series One series, or an empty string for all.
 * @param string $title  A heading, or an empty string for none.
 */
function list_html( int $limit = 4, string $series = '', string $title = '' ): string {
	$items = episodes( $limit, $series );

	if ( array() === $items ) {
		return '';
	}

	assets();

	$html = '<section class="change-episodes">';

	if ( '' !== $title ) {
		$html .= '<h2 class="change-episodes__title">' . esc_html( $title ) . '</h2>';
	}

	$html .= '<div class="change-episodes__list">';

	foreach ( $items as $episode ) {
		$html .= episode_html( $episode );
	}

	return $html . '</div></section>';
}

/**
 * [change_episodes limit="4" series="" title="Műsor"]
 *
 * @param array<string, string>|string $atts The attributes.
 */
function shortcode( $atts ): string {
	$atts = shortcode_atts(
		array(
			'limit'  => '4',
			'series' => '',
			'title'  => '',
		),
		is_array( $atts ) ? $atts : array(),
		'change_episodes'
	);

	return list_html( (int) $atts['limit'], (string) $atts['series'], (string) $atts['title'] );
}
add_shortcode( 'change_episodes', __NAMESPACE__ . '\\shortcode' );

/**
 * A place for a theme that wants the band in its own template.
 */
function band(): void {
	echo list_html( 4, '', desk_t( 'Műsor', 'Podcast episodes' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built and escaped above.
}
add_action( 'change_episodes_band', __NAMESPACE__ . '\\band' );

/**
 * The player of one episode: the sound file, or the film behind a click.
 *
 * The cover can sit behind the player, faint, so a theme keeps its own
 * background. A theme calls this from its own template; the plugin brings the
 * rest of the page.
 *
 * @param \WP_Post|null $post    Episode, or null for the current one.
 * @param bool          $heading Print the name of the episode.
 */
function player_html( ?\WP_Post $post = null, bool $heading = false ): string {
	$post = $post instanceof \WP_Post ? $post : get_post();

	if ( ! $post instanceof \WP_Post || TYPE !== $post->post_type ) {
		return '';
	}

	assets();

	$audio  = (string) get_post_meta( $post->ID, META_AUDIO, true );
	$link   = (string) get_post_meta( $post->ID, META_LINK, true );
	$time   = (string) get_post_meta( $post->ID, META_TIME, true );
	$show   = (string) get_post_meta( $post->ID, META_SERIES, true );
	$behind = '1' === (string) get_post_meta( $post->ID, META_COVER, true );
	$cover  = (string) get_the_post_thumbnail_url( $post->ID, 'large' );
	$video  = video_id( $link );
	$meta   = array_filter( array( $show, $time ) );

	if ( '' === $audio && '' === $video[1] ) {
		return '';
	}

	$GLOBALS['change_episodes_printed'] = true;

	$style = '';
	$class = 'change-episode-player';

	if ( $behind && '' !== $cover ) {
		$class .= ' is-cover';
		$style  = ' style="--change-episode-cover:url(\'' . esc_url( $cover ) . '\')"';
	}

	$html = '<div class="' . esc_attr( $class ) . '"' . $style . '>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the url is escaped above.

	if ( $heading ) {
		$html .= '<h2 class="change-episode-player__title">' . esc_html( (string) get_the_title( $post ) ) . '</h2>';
	}

	if ( array() !== $meta ) {
		$html .= '<p class="change-episode-player__meta">' . esc_html( implode( ' · ', $meta ) ) . '</p>';
	}

	if ( '' !== $audio ) {
		$html .= '<audio class="change-episode__audio change-episode-player__audio" controls preload="none" src="' . esc_url( $audio ) . '"></audio>';
	} else {
		$html .= '<p class="change-episode-player__watch"><a href="' . esc_url( $link ) . '" rel="noopener">'
			. esc_html( 'youtube' === $video[0] ? desk_t( 'Megnézem a YouTube-on', 'Watch on YouTube' ) : desk_t( 'Megnézem a Vimeón', 'Watch on Vimeo' ) )
			. '</a></p>';
	}

	return $html . '</div>';
}

/**
 * Put the player above the text of an episode when the theme's own template
 * printed no player. This is how any theme opens an episode with sound.
 *
 * @param string $content The text of the episode.
 */
function content_player( string $content ): string {
	if ( is_admin() || is_feed() || ! is_singular( TYPE ) ) {
		return $content;
	}

	/* A theme that made the type prints its own player; a second one would
	 * play the same file twice. */
	if ( ! we_registered() ) {
		return $content;
	}

	if ( ! empty( $GLOBALS['change_episodes_printed'] ) ) {
		return $content;
	}

	$player = player_html( get_post(), false );

	return '' !== $player ? $player . $content : $content;
}
add_filter( 'the_content', __NAMESPACE__ . '\\content_player', 9 );

/**
 * [change_episode_player id="12" heading="1"]
 *
 * @param array<string, string>|string $atts The attributes.
 */
function player_shortcode( $atts ): string {
	$atts = shortcode_atts(
		array(
			'id'      => '0',
			'heading' => '0',
		),
		is_array( $atts ) ? $atts : array(),
		'change_episode_player'
	);

	$post = (int) $atts['id'] > 0 ? get_post( (int) $atts['id'] ) : get_post();

	return $post instanceof \WP_Post ? player_html( $post, '1' === (string) $atts['heading'] ) : '';
}
add_shortcode( 'change_episode_player', __NAMESPACE__ . '\\player_shortcode' );

/**
 * The player of the current episode, for a theme's own template.
 */
function the_player(): void {
	echo player_html( get_post(), true ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built and escaped above.
}
