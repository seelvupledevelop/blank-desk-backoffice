<?php
/**
 * Theme bootstrap. The design is the paper's own static page; this file wires
 * the front page, the story pages, the topic pages, the subscription page and
 * the Arabic view to it.
 *
 * @package ChangePaper
 */

declare( strict_types = 1 );

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/inc/shell.php';
require_once __DIR__ . '/inc/edition.php';
require_once __DIR__ . '/inc/article.php';
require_once __DIR__ . '/inc/share.php';
require_once __DIR__ . '/inc/nevnap.php';
require_once __DIR__ . '/inc/topics.php';
require_once __DIR__ . '/inc/szemle.php';
require_once __DIR__ . '/inc/settings.php';
require_once __DIR__ . '/inc/strip.php';
require_once __DIR__ . '/inc/live.php';
require_once __DIR__ . '/inc/subscribe.php';
require_once __DIR__ . '/inc/podcast.php';
require_once __DIR__ . '/inc/ads.php';
require_once __DIR__ . '/inc/page-templates.php';
require_once __DIR__ . '/inc/install.php';
require_once __DIR__ . '/inc/plugins.php';

/** Bump this when a rewrite rule in this file changes. */
const CHANGE_REWRITE = '4';

add_action(
	'after_setup_theme',
	static function (): void {
		add_theme_support( 'title-tag' );

		/* The readers plugin keeps this designed subscription page and the
		 * designed story view prints the wall itself. */
		add_theme_support( 'change_readers_subscribe' );
		add_theme_support( 'change_readers_paywall' );
	}
);

/* The account page is part of the site, not a story of the paper. */
add_filter(
	'change_paper_utility_pages',
	static function ( array $slugs ): array {
		$slugs[] = 'account';

		return $slugs;
	}
);

/**
 * A page can carry a topic too, so a page can be a story of the paper.
 */
add_action(
	'init',
	static function (): void {
		register_taxonomy_for_object_type( 'category', 'page' );
	}
);

/**
 * /ar/ is the Arabic view of the Letter of Palms. It is a view of the same
 * desk, not a second install, so one rewrite rule is enough. /elofizetes/ is
 * the subscription page.
 */
add_action(
	'init',
	static function (): void {
		add_rewrite_rule(
			'^(' . \ChangePaper\SUBSCRIBE_SLUG . '|subscribe)/?$',
			'index.php?change_view=subscribe',
			'top'
		);
		add_rewrite_rule( '^ar/?$', 'index.php?change_lang=ar', 'top' );

		/* A story keeps its topic in the address:
		 * /gazdasag/a-parlament-elfogadta/ and the topic page at /gazdasag/. */
		$slugs = \ChangePaper\topic_slugs();

		foreach ( $slugs as $slug ) {
			add_rewrite_rule(
				'^' . preg_quote( $slug, '#' ) . '/([^/]+)/?$',
				'index.php?category_name=' . $slug . '&name=$matches[1]',
				'top'
			);
			add_rewrite_rule(
				'^' . preg_quote( $slug, '#' ) . '/?$',
				'index.php?category_name=' . $slug,
				'top'
			);
		}

		/* One flush when the rules or the topics change, never on every view. */
		$hash = md5( CHANGE_REWRITE . '|' . implode( ',', $slugs ) );

		if ( get_option( 'change_topic_hash' ) !== $hash ) {
			flush_rewrite_rules( false );
			update_option( 'change_topic_hash', $hash, false );
		}
	}
);

/**
 * The address of a story carries its topic: /gazdasag/a-parlament-elfogadta/
 *
 * @param string   $link Address WordPress built.
 * @param \WP_Post $post Story.
 */
add_filter(
	'post_link',
	static function ( string $link, \WP_Post $post ): string {
		$term = \ChangePaper\first_topic( $post );

		if ( null === $term ) {
			return $link;
		}

		return home_url( '/' . $term->slug . '/' . $post->post_name . '/' );
	},
	10,
	2
);

/**
 * A topic page lives at its own name: /gazdasag/
 *
 * @param string $link Address WordPress built.
 * @param int    $id   Topic id.
 */
add_filter(
	'category_link',
	static function ( string $link, int $id ): string {
		$term = get_term( $id, 'category' );

		if ( ! $term instanceof \WP_Term || 'uncategorized' === $term->slug ) {
			return $link;
		}

		return home_url( '/' . $term->slug . '/' );
	},
	10,
	2
);

add_filter(
	'query_vars',
	static function ( array $vars ): array {
		$vars[] = 'change_lang';
		$vars[] = 'change_view';

		return $vars;
	}
);

/**
 * A topic page with no story yet is a page of the paper, not a 404. The theme
 * prints the empty line of that section.
 *
 * @param bool      $handled Whether WordPress finished the page.
 * @param \WP_Query $query   The main query.
 */
add_filter(
	'pre_handle_404',
	static function ( $handled, $query ) {
		if ( $query instanceof \WP_Query && $query->is_category() ) {
			$query->is_404 = false;

			return true;
		}

		return $handled;
	},
	10,
	2
);

/**
 * The subscription page is the paper's own page, not a WordPress page.
 */
add_action(
	'template_redirect',
	static function (): void {
		if ( 'subscribe' === (string) get_query_var( 'change_view' ) ) {
			\ChangePaper\render_subscribe();
			exit;
		}
	}
);

/**
 * One setup on activation: the topics, the pages of the site, the addresses.
 */
add_action(
	'after_switch_theme',
	static function (): void {
		\ChangePaper\install();
	}
);
