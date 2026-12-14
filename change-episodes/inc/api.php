<?php
/**
 * The plain calls of the episodes plugin. A theme calls these names, so the
 * theme needs no knowledge of the namespace of the plugin.
 *
 * @package ChangeEpisodes
 */

declare( strict_types = 1 );

defined( 'ABSPATH' ) || exit;

if ( ! function_exists( 'change_episode_player' ) ) {
	/**
	 * The player of an episode, for a theme's own template.
	 *
	 * @param int|\WP_Post|null $episode Episode id, episode, or null for the current one.
	 * @param bool              $heading Print the name of the episode.
	 */
	function change_episode_player( $episode = null, bool $heading = false ): string {
		$post = $episode instanceof \WP_Post ? $episode : ( (int) $episode > 0 ? get_post( (int) $episode ) : get_post() );

		return $post instanceof \WP_Post ? \ChangeEpisodes\player_html( $post, $heading ) : '';
	}
}

if ( ! function_exists( 'change_episodes' ) ) {
	/**
	 * The newest episodes as data, for a theme that builds its own cards:
	 * id, title, lead, url, meta, time, audio, link, platform, video, cover.
	 *
	 * @param int    $limit  How many.
	 * @param string $series One series, or an empty string for all.
	 * @return array<int, array<string, mixed>>
	 */
	function change_episodes( int $limit = 4, string $series = '' ): array {
		return \ChangeEpisodes\episodes( $limit, $series );
	}
}

if ( ! function_exists( 'change_episodes_list' ) ) {
	/**
	 * The list of the newest episodes, for a theme's own template.
	 *
	 * @param int    $limit  How many.
	 * @param string $series One series, or an empty string for all.
	 * @param string $title  A heading, or an empty string for none.
	 */
	function change_episodes_list( int $limit = 4, string $series = '', string $title = '' ): string {
		return \ChangeEpisodes\list_html( $limit, $series, $title );
	}
}
