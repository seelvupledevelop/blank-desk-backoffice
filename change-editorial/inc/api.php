<?php
/**
 * The plain calls of the editorial desk.
 *
 * @package ChangeEditorial
 */

declare( strict_types = 1 );

defined( 'ABSPATH' ) || exit;

if ( ! function_exists( 'change_review_stories' ) ) {
	/**
	 * The review list of the desk, for a theme's own template.
	 *
	 * @param int $limit How many.
	 *
	 * @return array<int, \WP_Post>
	 */
	function change_review_stories( int $limit = 4 ): array {
		return \ChangeEditorial\review_stories( $limit );
	}
}

if ( ! function_exists( 'change_section_lead' ) ) {
	/**
	 * The lead story of a section, for a theme's own template.
	 *
	 * @param int $term_id Section id.
	 */
	function change_section_lead( int $term_id ): ?\WP_Post {
		return \ChangeEditorial\section_lead( $term_id );
	}
}

if ( ! function_exists( 'change_front_plan' ) ) {
	/**
	 * The front page plan of the desk: the main story, the thumbnails and the
	 * review rail, as stories.
	 *
	 * A theme prints the plan with its own markup and never reads the option:
	 *
	 *     $plan = change_front_plan();
	 *
	 *     if ( $plan['main'] instanceof \WP_Post ) {
	 *         echo esc_html( get_the_title( $plan['main'] ) );
	 *     }
	 *
	 *     foreach ( $plan['thumbs'] as $post ) { ... }
	 *     foreach ( $plan['szemle'] as $post ) { ... }
	 *
	 * Only a published story comes back, in the order of the desk. Empty, the
	 * desk has no plan yet.
	 *
	 * @return array{main: \WP_Post|null, thumbs: array<int, \WP_Post>, szemle: array<int, \WP_Post>}
	 */
	function change_front_plan(): array {
		return \ChangeEditorial\front_plan_posts();
	}
}

if ( ! function_exists( 'change_paper_issue' ) ) {
	/**
	 * Print the issue line: Volume I · No. 1.
	 *
	 * @param string $language Language code. Empty, the language of the desk.
	 */
	function change_paper_issue( string $language = '' ): void {
		echo esc_html( change_paper_issue_text( $language ) );
	}
}

if ( ! function_exists( 'change_paper_issue_text' ) ) {
	/**
	 * The issue line as a string, in the words of one language.
	 *
	 * @param string $language Language code, e.g. ar, de, hu, zh. Empty, the
	 *                         language of the desk.
	 */
	function change_paper_issue_text( string $language = '' ): string {
		return \ChangeEditorial\paper_issue_line( $language );
	}
}

if ( ! function_exists( 'change_paper_language' ) ) {
	/**
	 * The language code of the desk.
	 */
	function change_paper_language(): string {
		return \ChangeEditorial\paper_language();
	}
}

if ( ! function_exists( 'change_paper_languages' ) ) {
	/**
	 * Every language of the desk: code => the name in its own words.
	 *
	 * @return array<string, string>
	 */
	function change_paper_languages(): array {
		return wp_list_pluck( \ChangeEditorial\paper_languages(), 'name' );
	}
}

if ( ! function_exists( 'change_story_image' ) ) {
	/**
	 * The picture of a story: the url, the alt text, the credit and the caption.
	 *
	 * @param \WP_Post|null $post Story. Empty, the story of the page.
	 * @return array{url: string, alt: string, credit: string, caption: string}
	 */
	function change_story_image( ?\WP_Post $post = null ): array {
		$post = $post instanceof \WP_Post ? $post : get_post();

		if ( ! $post instanceof \WP_Post ) {
			return array(
				'url'     => '',
				'alt'     => '',
				'credit'  => '',
				'caption' => '',
			);
		}

		return \ChangeEditorial\image_of( $post );
	}
}

if ( ! function_exists( 'change_section_fields' ) ) {
	/**
	 * The fields of one section: its name, its address and its six settings.
	 *
	 * @param \WP_Term|int|string $section The section, its id or its slug.
	 * @return array{id: int, name: string, slug: string, url: string, intro: string, colour: string, order: int, in_menu: bool, lead: int, in_szemle: bool}
	 */
	function change_section_fields( $section ): array {
		$empty = array(
			'id'        => 0,
			'name'      => '',
			'slug'      => '',
			'url'       => '',
			'intro'     => '',
			'colour'    => '',
			'order'     => 0,
			'in_menu'   => false,
			'lead'      => 0,
			'in_szemle' => false,
		);

		if ( $section instanceof \WP_Term ) {
			$term = $section;
		} elseif ( is_string( $section ) && '' !== $section ) {
			$term = get_category_by_slug( $section );
		} else {
			$term = get_term( (int) $section, 'category' );
		}

		if ( ! $term instanceof \WP_Term ) {
			return $empty;
		}

		$fields = \ChangeEditorial\section_meta( (int) $term->term_id );
		$url    = get_term_link( $term );

		return array(
			'id'        => (int) $term->term_id,
			'name'      => (string) $term->name,
			'slug'      => (string) $term->slug,
			'url'       => is_string( $url ) ? $url : '',
			'intro'     => (string) $fields['intro'],
			'colour'    => (string) $fields['colour'],
			'order'     => (int) $fields['order'],
			'in_menu'   => (bool) $fields['in_menu'],
			'lead'      => (int) $fields['lead'],
			'in_szemle' => (bool) $fields['in_szemle'],
		);
	}
}

if ( ! function_exists( 'change_sections' ) ) {
	/**
	 * The sections of the menu, in the order of the desk, with their fields.
	 *
	 * The default category is not a section. A section taken out of the menu
	 * stays out.
	 *
	 * @return array<int, array{id: int, name: string, slug: string, url: string, intro: string, colour: string, order: int, in_menu: bool, lead: int, in_szemle: bool}>
	 */
	function change_sections(): array {
		$terms = get_terms(
			array(
				'taxonomy'   => 'category',
				'hide_empty' => false,
			)
		);

		if ( is_wp_error( $terms ) || ! is_array( $terms ) ) {
			return array();
		}

		$default = (int) get_option( 'default_category' );
		$out     = array();

		foreach ( $terms as $term ) {
			if ( ! $term instanceof \WP_Term || (int) $term->term_id === $default ) {
				continue;
			}

			$fields = change_section_fields( $term );

			if ( ! $fields['in_menu'] ) {
				continue;
			}

			$out[] = $fields;
		}

		usort(
			$out,
			static function ( array $a, array $b ): int {
				return array( $a['order'], $a['name'] ) <=> array( $b['order'], $b['name'] );
			}
		);

		return $out;
	}
}

if ( ! function_exists( 'change_starter_word' ) ) {
	/**
	 * The word of one section or one page, in one language.
	 *
	 * The custom word of the desk wins, then the table of the language, then
	 * the English word.
	 *
	 * @param string $kind     section or page.
	 * @param string $key      Key of the section or the page, e.g. politics.
	 * @param string $language Language code. Empty, the language of the desk.
	 */
	function change_starter_word( string $kind, string $key, string $language = '' ): string {
		return \ChangeEditorial\starter_word( $kind, $key, $language );
	}
}

if ( ! function_exists( 'change_episode_fields' ) ) {
	/**
	 * The fields of one podcast episode: the series, the length, the sound
	 * file, the video address and the cover.
	 *
	 * @param \WP_Post|int|null $episode Episode. Empty, the post of the page.
	 * @return array{series: string, duration: string, audio: string, link: string, cover_behind: bool}
	 */
	function change_episode_fields( $episode = null ): array {
		$empty = array(
			'series'       => '',
			'duration'     => '',
			'audio'        => '',
			'link'         => '',
			'cover_behind' => false,
		);

		if ( $episode instanceof \WP_Post ) {
			$post = $episode;
		} elseif ( is_numeric( $episode ) && (int) $episode > 0 ) {
			$post = get_post( (int) $episode );
		} else {
			$post = get_post();
		}

		if ( ! $post instanceof \WP_Post ) {
			return $empty;
		}

		return array(
			'series'       => (string) get_post_meta( $post->ID, '_pod_series', true ),
			'duration'     => (string) get_post_meta( $post->ID, '_pod_duration', true ),
			'audio'        => (string) get_post_meta( $post->ID, '_pod_audio', true ),
			'link'         => (string) get_post_meta( $post->ID, '_pod_link', true ),
			'cover_behind' => '1' === (string) get_post_meta( $post->ID, '_pod_cover_behind', true ),
		);
	}
}

if ( ! function_exists( 'change_story_reads' ) ) {
	/**
	 * The number of times a story was opened. The desk counts a view of the
	 * story page, so a theme prints the number only.
	 *
	 * @param \WP_Post|null $post Story. Empty, the story of the page.
	 */
	function change_story_reads( ?\WP_Post $post = null ): int {
		$post = $post instanceof \WP_Post ? $post : get_post();

		return $post instanceof \WP_Post ? \ChangeEditorial\read_count( $post ) : 0;
	}
}

if ( ! function_exists( 'change_story_fields' ) ) {
	/**
	 * The desk fields of one story: the wall, the language, the review list,
	 * the lead, the stage and the approval.
	 *
	 * @param \WP_Post|null $post Story. Empty, the story of the page.
	 * @return array{paywall: string, locked: bool, language: string, in_review: bool, review_order: int, lead: bool, stage: string, blocked: string, approved_by: int, approved_by_name: string, approved_at: int, return_note: string, returned_at: int}
	 */
	function change_story_fields( ?\WP_Post $post = null ): array {
		$empty = array(
			'paywall'          => '',
			'locked'           => false,
			'language'         => '',
			'in_review'        => false,
			'review_order'     => 0,
			'lead'             => false,
			'stage'            => '',
			'blocked'          => '',
			'approved_by'      => 0,
			'approved_by_name' => '',
			'approved_at'      => 0,
			'return_note'      => '',
			'returned_at'      => 0,
		);

		$post = $post instanceof \WP_Post ? $post : get_post();

		if ( ! $post instanceof \WP_Post ) {
			return $empty;
		}

		$paywall  = (string) get_post_meta( $post->ID, '_change_paywall', true );
		$approved = (int) get_post_meta( $post->ID, '_change_approved_by', true );
		$who      = $approved > 0 ? get_userdata( $approved ) : null;

		return array(
			'paywall'          => $paywall,
			'locked'           => 'locked' === $paywall,
			'language'         => (string) get_post_meta( $post->ID, '_change_language', true ),
			'in_review'        => '1' === (string) get_post_meta( $post->ID, '_change_szemle', true ),
			'review_order'     => (int) get_post_meta( $post->ID, '_change_szemle_order', true ),
			'lead'             => '1' === (string) get_post_meta( $post->ID, '_change_lead', true ),
			'stage'            => \ChangeEditorial\stage( $post ),
			'blocked'          => (string) get_post_meta( $post->ID, '_change_blocked', true ),
			'approved_by'      => $approved,
			'approved_by_name' => $who instanceof \WP_User ? (string) $who->display_name : '',
			'approved_at'      => (int) get_post_meta( $post->ID, '_change_approved_at', true ),
			'return_note'      => (string) get_post_meta( $post->ID, '_change_return_note', true ),
			'returned_at'      => (int) get_post_meta( $post->ID, '_change_returned_at', true ),
		);
	}
}
