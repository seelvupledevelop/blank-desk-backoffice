<?php
/**
 * Plugin Name:       Change Readers
 * Description:       Subscriptions, Stripe payments, the paywall, the subscription page with the plans and the waiting words, reader accounts and saved stories of the paper. Works with any theme.
 * Version:           0.2.2
 * Requires at least: 6.6
 * Requires PHP:      8.0
 * Author:            change
 * License:           MIT
 * License URI:       https://opensource.org/licenses/MIT
 * Text Domain:       change-readers
 *
 * @package ChangeReaders
 */

declare( strict_types = 1 );

namespace ChangeReaders;

defined( 'ABSPATH' ) || exit;

define( 'CHANGE_READERS_VERSION', '0.2.2' );
define( 'CHANGE_READERS_DIR', __DIR__ );
define( 'CHANGE_READERS_URL', plugin_dir_url( __FILE__ ) );

require_once CHANGE_READERS_DIR . '/inc/helpers.php';
require_once CHANGE_READERS_DIR . '/inc/subscriptions.php';
require_once CHANGE_READERS_DIR . '/inc/paywall.php';
require_once CHANGE_READERS_DIR . '/inc/payments.php';
require_once CHANGE_READERS_DIR . '/inc/subscribe-page.php';
require_once CHANGE_READERS_DIR . '/inc/account.php';
require_once CHANGE_READERS_DIR . '/inc/saved.php';
require_once CHANGE_READERS_DIR . '/inc/settings.php';
require_once CHANGE_READERS_DIR . '/inc/api.php';

/**
 * The menu line of the subscribers. The screen itself is in subscriptions.php.
 */
function subscriptions_menu(): void {
	$waiting = subscriptions_pending();
	$label   = desk_t( 'Előfizetések', 'Subscriptions' );

	if ( $waiting > 0 ) {
		$label .= ' <span class="update-plugins count-' . $waiting . '"><span class="update-count">' . $waiting . '</span></span>';
	}

	add_submenu_page( 'edit.php', desk_t( 'Előfizetések', 'Subscriptions' ), $label, 'manage_options', 'paper-subs', __NAMESPACE__ . '\\screen_subscriptions' );
}
add_action( 'admin_menu', __NAMESPACE__ . '\\subscriptions_menu', 11 );

/**
 * The styles and the small script of the reader side.
 */
function reader_assets(): void {
	$on_story  = is_singular( 'post' );
	$post      = get_post();
	$on_account = $post instanceof \WP_Post && has_shortcode( (string) $post->post_content, 'change_readers_account' );
	$on_subs    = $post instanceof \WP_Post && ( has_shortcode( (string) $post->post_content, 'change_subscribe' ) || has_shortcode( (string) $post->post_content, 'change_readers_subscribe' ) );

	if ( ! $on_story && ! $on_account && ! $on_subs ) {
		return;
	}

	wp_enqueue_style( 'change-readers', asset( 'readers.css' ), array(), CHANGE_READERS_VERSION );

	if ( $on_story ) {
		wp_enqueue_style( 'change-readers-paywall', asset( 'paywall.css' ), array(), CHANGE_READERS_VERSION );
	}

	if ( $on_story && is_user_logged_in() ) {
		wp_enqueue_script( 'change-readers', asset( 'readers.js' ), array(), CHANGE_READERS_VERSION, true );
		wp_localize_script(
			'change-readers',
			'changeReaders',
			array(
				'ajax'  => admin_url( 'admin-ajax.php' ),
				'nonce' => wp_create_nonce( 'change_readers_save' ),
				'saved' => acct_t( 'Mentve', 'Saved' ),
				'save'  => acct_t( 'Mentés későbbre', 'Save for later' ),
				'full'  => acct_t( 'Betelt a keret', 'Allowance full' ),
				'error' => acct_t( 'Nem sikerült. Próbáld újra.', 'That did not work. Please try again.' ),
			)
		);
	}
}
add_action( 'wp_enqueue_scripts', __NAMESPACE__ . '\\reader_assets' );

/**
 * Give a standing page its shortcode when the page has no text.
 *
 * The desk makes the Subscribe page empty, so a theme with no designed
 * subscription page would print a word and nothing under it. The shortcode
 * fills that page. A page with text of its own keeps it.
 *
 * @param \WP_Post $page Standing page.
 */
function fill_subscribe_page( \WP_Post $page ): void {
	if ( '' !== trim( (string) $page->post_content ) ) {
		return;
	}

	wp_update_post(
		array(
			'ID'           => $page->ID,
			'post_content' => '[change_subscribe]',
		)
	);
}

/**
 * Make the pages of the plugin: the account, and the subscription page when
 * the theme does not serve its own.
 */
function install_pages(): void {
	$account = (int) get_option( 'change_readers_account_page', 0 );

	if ( $account < 1 || ! get_post( $account ) ) {
		$found = get_page_by_path( 'account' );

		if ( $found instanceof \WP_Post ) {
			update_option( 'change_readers_account_page', (int) $found->ID, false );
		} else {
			$id = wp_insert_post(
				array(
					'post_title'   => 'Account',
					'post_name'    => 'account',
					'post_type'    => 'page',
					'post_status'  => 'publish',
					'post_content' => '[change_readers_account]',
				),
				true
			);

			if ( ! is_wp_error( $id ) ) {
				update_option( 'change_readers_account_page', (int) $id, false );
			}
		}
	}

	if ( current_theme_supports( 'change_readers_subscribe' ) ) {
		return;
	}

	$subscribe = (int) get_option( 'change_readers_subscribe_page', 0 );
	$stored    = $subscribe > 0 ? get_post( $subscribe ) : null;

	if ( $stored instanceof \WP_Post ) {
		fill_subscribe_page( $stored );

		return;
	}

	$found = get_page_by_path( 'subscribe' );

	if ( $found instanceof \WP_Post ) {
		fill_subscribe_page( $found );
		update_option( 'change_readers_subscribe_page', (int) $found->ID, false );

		return;
	}

	$id = wp_insert_post(
		array(
			'post_title'   => 'Subscribe',
			'post_name'    => 'subscribe',
			'post_type'    => 'page',
			'post_status'  => 'publish',
			'post_content' => '[change_subscribe]',
		),
		true
	);

	if ( ! is_wp_error( $id ) ) {
		update_option( 'change_readers_subscribe_page', (int) $id, false );
	}
}

/**
 * The first setup, once.
 */
function activate(): void {
	install_pages();
}
register_activation_hook( __FILE__, __NAMESPACE__ . '\\activate' );

/*
 * The pages of the plugin follow the theme. A site that switches to a theme
 * without its own subscription page gets the plain page of the shortcode on the
 * next request, without a second visit to the Plugins screen. The step checks
 * the stored pages first, so a site that has them pays two reads only.
 */
add_action( 'init', __NAMESPACE__ . '\\install_pages', 20 );
