<?php
/**
 * The plain calls of the readers plugin.
 *
 * @package ChangeReaders
 */

declare( strict_types = 1 );

defined( 'ABSPATH' ) || exit;

if ( ! function_exists( 'change_subscribe_page' ) ) {
	/**
	 * The subscription page of the desk, as a string: the plans, the form, the
	 * open pass and the waiting words. A theme drops it into its own design, or
	 * prints the shortcode [change_subscribe].
	 */
	function change_subscribe_page(): string {
		return \ChangeReaders\render_page();
	}
}

if ( ! function_exists( 'change_paywall_locked' ) ) {
	/**
	 * Does the wall stand in front of this story for the reader on the site?
	 *
	 * @param \WP_Post|null $post Story. Empty, the story of the page.
	 */
	function change_paywall_locked( ?\WP_Post $post = null ): bool {
		$post = $post instanceof \WP_Post ? $post : get_post();

		return $post instanceof \WP_Post ? \ChangeReaders\paywall_locked( $post ) : false;
	}
}

if ( ! function_exists( 'change_paywall_cut' ) ) {
	/**
	 * The part of a story that a reader gets before the wall. A story that is
	 * open gives the whole text.
	 *
	 * @param string        $html The whole text of the story.
	 * @param \WP_Post|null $post Story. Empty, the story of the page.
	 */
	function change_paywall_cut( string $html, ?\WP_Post $post = null ): string {
		$post = $post instanceof \WP_Post ? $post : get_post();

		if ( ! $post instanceof \WP_Post || ! \ChangeReaders\paywall_locked( $post ) ) {
			return $html;
		}

		return \ChangeReaders\paywall_cut( $html, (int) \ChangeReaders\paywall_settings()['free'] );
	}
}

if ( ! function_exists( 'change_paywall_box' ) ) {
	/**
	 * The box that stands where the story stops: the tag, the words, the
	 * button and the sign-in line.
	 *
	 * @param \WP_Post|null $post Story. Empty, the story of the page.
	 */
	function change_paywall_box( ?\WP_Post $post = null ): string {
		$post = $post instanceof \WP_Post ? $post : get_post();

		return $post instanceof \WP_Post ? \ChangeReaders\paywall_box( $post ) : '';
	}
}

if ( ! function_exists( 'change_reader_member' ) ) {
	/**
	 * Does the reader on the site hold an open pass or a running plan?
	 */
	function change_reader_member(): bool {
		return \ChangeReaders\paywall_is_subscriber();
	}
}

if ( ! function_exists( 'change_plans' ) ) {
	/**
	 * The plans of the paper: key, name, lines, archive, price, when, amount,
	 * currency, period and sells (true when the desk can sell it now).
	 *
	 * @return array<int, array<string, mixed>>
	 */
	function change_plans(): array {
		$out = array();

		foreach ( \ChangeReaders\plans( \ChangeReaders\paper() ) as $plan ) {
			$plan['sells'] = \ChangeReaders\plan_sells( (string) $plan['key'] );
			$out[]         = $plan;
		}

		return $out;
	}
}

if ( ! function_exists( 'change_subscribe_url' ) ) {
	/**
	 * The address of the subscription page of the desk.
	 */
	function change_subscribe_url(): string {
		return \ChangeReaders\subscribe_url();
	}
}

if ( ! function_exists( 'change_account_url' ) ) {
	/**
	 * The address of the reader account page.
	 */
	function change_account_url(): string {
		return \ChangeReaders\account_url();
	}
}
