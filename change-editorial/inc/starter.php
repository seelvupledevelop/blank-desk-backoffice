<?php
/**
 * The starter content of a news desk: the sections, the standing pages, the
 * addresses and the issue line.
 *
 * The desk makes this, not the theme. A theme is a look; a new desk needs its
 * sections and its pages whatever look it wears. The step adds only what is
 * missing, so it never overwrites a story, a section or a page.
 *
 * @package ChangeEditorial
 */

declare( strict_types = 1 );

namespace ChangeEditorial;

defined( 'ABSPATH' ) || exit;

/** The mark that the starter content ran once. */
const STARTER_OPTION = 'change_editorial_starter';

/**
 * Make every missing section.
 *
 * @return int How many were made.
 */
function make_sections(): int {
	$made = 0;

	foreach ( starter_sections() as $slug => $name ) {
		if ( get_category_by_slug( $slug ) instanceof \WP_Term ) {
			continue;
		}

		$term = wp_insert_term( $name, 'category', array( 'slug' => $slug ) );

		if ( is_wp_error( $term ) ) {
			continue;
		}

		$made++;
	}

	return $made;
}

/**
 * Make every missing standing page.
 *
 * @return int How many were made.
 */
function make_pages(): int {
	$made = 0;

	foreach ( starter_pages() as $slug => $title ) {
		if ( get_page_by_path( $slug ) instanceof \WP_Post ) {
			continue;
		}

		$id = wp_insert_post(
			array(
				'post_title'   => $title,
				'post_name'    => $slug,
				'post_type'    => 'page',
				'post_status'  => 'publish',
				'post_content' => '',
			),
			true
		);

		if ( is_wp_error( $id ) ) {
			continue;
		}

		$made++;
	}

	return $made;
}

/**
 * The addresses of a news desk: /the-name-of-the-story/.
 *
 * @return bool True when the step changed the address structure.
 */
function make_addresses(): bool {
	if ( '' !== (string) get_option( 'permalink_structure' ) ) {
		return false;
	}

	update_option( 'permalink_structure', '/%postname%/' );

	return true;
}

/**
 * The issue line of a new desk starts at Volume I, No. 1.
 *
 * @return bool True when the step wrote a number.
 */
function make_issue(): bool {
	$wrote = false;

	if ( '' === (string) get_option( 'change_paper_volume', '' ) ) {
		update_option( 'change_paper_volume', 'I' );
		$wrote = true;
	}

	if ( '' === (string) get_option( 'change_paper_issue', '' ) ) {
		update_option( 'change_paper_issue', '1' );
		$wrote = true;
	}

	return $wrote;
}

/**
 * Make the starter content: sections, pages, addresses and the issue line.
 *
 * @return array{sections: int, pages: int, addresses: bool, issue: bool}
 */
function make_starter_content(): array {
	$out = array(
		'sections'  => make_sections(),
		'pages'     => make_pages(),
		'addresses' => make_addresses(),
		'issue'     => make_issue(),
	);

	update_option( STARTER_OPTION, gmdate( 'c' ), false );
	flush_rewrite_rules();

	log_add( 'starter', 0, 'sections:' . $out['sections'] . ' pages:' . $out['pages'] );

	return $out;
}

/**
 * Has the desk a story of its own? A story outside the default category is a
 * story someone wrote; the demo post of a new site sits in the default one.
 */
function has_own_story(): bool {
	$default = (int) get_option( 'default_category' );
	$ids     = get_posts(
		array(
			'post_type'   => 'post',
			'post_status' => 'publish',
			'numberposts' => 20,
			'fields'      => 'ids',
		)
	);

	foreach ( $ids as $id ) {
		$cats = wp_get_post_categories( (int) $id );

		if ( array() !== array_diff( $cats, array( $default ) ) ) {
			return true;
		}
	}

	return false;
}

/**
 * Is this a new desk? A new desk has no section of the starter set and no
 * story of its own. A desk with content keeps its own sections, so the
 * starter step never adds its set to a site that already works.
 */
function site_is_new(): bool {
	$keys  = starter_keys();
	$slugs = array_merge(
		array_keys( $keys['section'] ),
		array_keys( $keys['page'] ),
		starter_legacy_slugs()
	);

	foreach ( $slugs as $slug ) {
		if ( get_category_by_slug( $slug ) instanceof \WP_Term || get_page_by_path( $slug ) instanceof \WP_Post ) {
			return false;
		}
	}

	return ! has_own_story();
}

/**
 * The first run, when the plugin turns on.
 */
function starter_activate(): void {
	if ( '' !== (string) get_option( STARTER_OPTION, '' ) || ! site_is_new() ) {
		return;
	}

	make_starter_content();
}
register_activation_hook( CHANGE_EDITORIAL_DIR . '/change-editorial.php', __NAMESPACE__ . '\\starter_activate' );

/**
 * The first run of a new desk, on the first request after the plugin turns
 * on. A fresh install reaches its sections, its pages and Volume I · No. 1
 * with no button to press. The option marks the run, so it happens once.
 */
function starter_first_run(): void {
	if ( '' !== (string) get_option( STARTER_OPTION, '' ) ) {
		return;
	}

	if ( function_exists( 'wp_installing' ) && wp_installing() ) {
		return;
	}

	if ( ! site_is_new() ) {
		return;
	}

	make_starter_content();
}
add_action( 'init', __NAMESPACE__ . '\\starter_first_run', 20 );

/**
 * The button on the desk settings: make what is missing now.
 */
function starter_action(): void {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html( desk_t( 'Nincs jogod ehhez.', 'You may not do this.' ) ) );
	}

	check_admin_referer( 'change_starter' );

	make_starter_content();

	wp_safe_redirect( add_query_arg( 'change_desk_saved', 'starter', admin_url( 'edit.php?page=paper-desk' ) ) );
	exit;
}
add_action( 'admin_post_change_starter', __NAMESPACE__ . '\\starter_action' );
