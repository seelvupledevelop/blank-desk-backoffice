<?php
/**
 * The reader side: the network script, the places of the page, the shortcode
 * and the ads.txt file.
 *
 * @package ChangeAds
 */

declare( strict_types = 1 );

namespace ChangeAds;

defined( 'ABSPATH' ) || exit;

/**
 * The page of one place, or an empty string when nothing shows there.
 *
 * @param string $place The place.
 */
function slot_html( string $place ): string {
	$place = place_ok( $place );

	if ( '' === $place || ! show_place( $place ) || is_feed() || is_admin() ) {
		return '';
	}

	$setting = ads_option();
	$open    = '<div class="change-ad change-ad--' . esc_attr( $place ) . '">';

	if ( '1' === $setting['test'] ) {
		return $open . '<span class="change-ad__test">' . esc_html( desk_t( 'Hirdetés helye', 'Advertising place' ) ) . ' · ' . esc_html( $place ) . '</span></div>';
	}

	$unit = (string) ( $setting['slots'][ $place ] ?? '' );

	if ( 'adsense' === $setting['network'] ) {
		if ( '' === $unit ) {
			return '';
		}

		$GLOBALS['change_ads_pushes'] = (int) ( $GLOBALS['change_ads_pushes'] ?? 0 ) + 1;

		/* No script in the place: a theme may run the text through kses, which
		 * strips it. The footer asks for the advert of every place. */
		return $open
			. '<ins class="adsbygoogle" style="display:block" data-ad-client="' . esc_attr( adsense_client() ) . '"'
			. ' data-ad-slot="' . esc_attr( $unit ) . '" data-ad-format="auto" data-full-width-responsive="true"></ins>'
			. '</div>';
	}

	if ( 'admanager' === $setting['network'] ) {
		$id   = 'change-ad-' . $place;
		$path = '' !== $unit ? $unit : '/' . $setting['gpt_network'] . '/' . $place;

		if ( '/' !== substr( $path, 0, 1 ) ) {
			$path = '/' . $setting['gpt_network'] . '/' . $path;
		}

		return $open . '<div id="' . esc_attr( $id ) . '"></div>'
			. '<script>(function(){var g=window.googletag=window.googletag||{cmd:[]};'
			. 'g.cmd.push(function(){var s=g.defineSlot("' . esc_js( $path ) . '",[[300,250],[728,90],[970,250]],"' . esc_js( $id ) . '");'
			. 's.addService(g.pubads());g.pubads().enableSingleRequest();g.enableServices();g.display("' . esc_js( $id ) . '");});})();</script>'
			. '</div>';
	}

	return '';
}

/**
 * The network script and the small styles of a place, once on the page. A
 * paper theme may build its own head and call only the footer, so the same
 * step runs in both.
 */
function network_script(): void {
	static $done = false;

	if ( $done || ! ads_ready() ) {
		return;
	}

	$done    = true;
	$setting = ads_option();

	if ( 'admanager' === $setting['network'] ) {
		echo '<script async src="https://securepubads.g.doubleclick.net/tag/js/gpt.js" crossorigin="anonymous"></script>' . "\n";
	}

	if ( 'adsense' === $setting['network'] && '1' !== $setting['test'] ) {
		echo '<meta name="google-adsense-account" content="' . esc_attr( adsense_client() ) . '">' . "\n";
		echo '<script async src="https://pagead2.googlesyndication.com/pagead/js/adsbygoogle.js?client=' . esc_attr( adsense_client() ) . '" crossorigin="anonymous"></script>' . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- a fixed tag with an escaped id.
	}

	echo '<style>.change-ad{margin:1.6rem auto;max-width:970px;text-align:center}'
		. '.change-ad__test{display:block;padding:2.2rem 1rem;border:1px dashed currentColor;opacity:.55;'
		. 'font:600 .78rem/1.4 system-ui,sans-serif;letter-spacing:.08em;text-transform:uppercase}'
		. '.change-advert{margin:1.8rem auto;max-width:970px;text-align:center}'
		. '.change-advert__label{font:600 .68rem/1 system-ui,sans-serif;letter-spacing:.12em;text-transform:uppercase;opacity:.5;margin-bottom:.5rem}'
		. '.change-advert__img{max-width:100%;height:auto;display:inline-block}'
		. '.change-advert__note{margin:0;font-size:1rem;line-height:1.5}'
		. '.change-advert__brand{margin:.4rem 0 0;font:600 .72rem/1.3 system-ui,sans-serif;opacity:.7}'
		. '.change-advert__link{display:block;text-decoration:none;color:inherit}'
		. '.change-advert--footer{border-top:1px solid currentColor;padding-top:1rem}'
		. '</style>' . "\n";
}
add_action( 'wp_head', __NAMESPACE__ . '\\network_script', 5 );
add_action( 'wp_footer', __NAMESPACE__ . '\\network_script', 1 );

/**
 * The place at the top of the page.
 */
function header_place(): void {
	echo place_html( 'header' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built and escaped above.
}
add_action( 'wp_body_open', __NAMESPACE__ . '\\header_place', 5 );

/**
 * The places of a story.
 *
 * The theme may print the text through its own template, outside the loop (this
 * is how a paper theme keeps its look), so the filter does not ask for the
 * loop. It asks for a story page instead, and puts each place once.
 *
 * @param string $content The text.
 */
function content_places( string $content ): string {
	static $done = false;

	if ( $done || is_feed() || is_admin() || ! is_singular( 'post' ) ) {
		return $content;
	}

	/* Only the text of the story on show. A list of teasers also runs the
	 * filter; an island belongs to the story, not to a teaser. */
	$current = $GLOBALS['post'] ?? null;

	if ( ! $current instanceof \WP_Post || (int) $current->ID !== (int) get_queried_object_id() ) {
		return $content;
	}

	$done  = true;
	$top   = place_html( 'article_top' );
	$mid   = place_html( 'article' );
	$end   = place_html( 'article_bottom' );

	if ( '' === $top && '' === $mid && '' === $end ) {
		return $content;
	}

	$parts = preg_split( '#(</p>)#i', $content, -1, PREG_SPLIT_DELIM_CAPTURE );

	if ( '' !== $mid && is_array( $parts ) ) {
		$content = middle_after( $parts, $mid );
	} elseif ( '' !== $mid ) {
		$content .= $mid;
	}

	return $top . $content . $end;
}
add_filter( 'the_content', __NAMESPACE__ . '\\content_places', 8 );

/**
 * The text, with the middle place after the second paragraph.
 *
 * @param array<int, string> $parts The text, cut at every </p>.
 * @param string             $ad    The place.
 */
function middle_after( array $parts, string $ad ): string {
	$out     = '';
	$closing = 0;

	foreach ( $parts as $part ) {
		$out .= $part;

		if ( '</p>' === $part ) {
			$closing++;

			if ( 2 === $closing ) {
				$out .= $ad;
			}
		}
	}

	return $closing < 2 ? $out . $ad : $out;
}

/**
 * The place above the footer, and the push of the AdSense places.
 */
function footer_place(): void {
	echo place_html( 'footer' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built and escaped above.

	if ( (int) ( $GLOBALS['change_ads_pushes'] ?? 0 ) > 0 ) {
		echo '<script>(function(){var a=document.querySelectorAll(".change-ad .adsbygoogle");'
			. 'for(var i=0;i<a.length;i++){(window.adsbygoogle=window.adsbygoogle||[]).push({});}})();</script>' . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- a fixed tag.
	}
}
add_action( 'wp_footer', __NAMESPACE__ . '\\footer_place', 5 );

/**
 * Any place, from a page or a template: [change_ad place="header"].
 *
 * @param array<string, string>|string $atts The attributes.
 */
function shortcode( $atts ): string {
	$atts = shortcode_atts(
		array( 'place' => 'article_middle' ),
		is_array( $atts ) ? $atts : array(),
		'change_ad'
	);

	return place_html( (string) $atts['place'] );
}
add_shortcode( 'change_ad', __NAMESPACE__ . '\\shortcode' );

/**
 * [change_advert place="front"] — a direct advert of the desk.
 *
 * @param array<string, string>|string $atts The attributes.
 */
function advert_shortcode( $atts ): string {
	$atts = shortcode_atts(
		array( 'place' => 'front' ),
		is_array( $atts ) ? $atts : array(),
		'change_advert'
	);

	return advert_html( (string) $atts['place'] );
}
add_shortcode( 'change_advert', __NAMESPACE__ . '\\advert_shortcode' );

/**
 * The ads.txt file, written by the desk.
 */
function ads_txt_rule(): void {
	add_rewrite_rule( '^ads\.txt$', 'index.php?change_ads_txt=1', 'top' );
}
add_action( 'init', __NAMESPACE__ . '\\ads_txt_rule' );

/**
 * The query variable of ads.txt.
 *
 * @param array<int, string> $vars The public variables.
 *
 * @return array<int, string>
 */
function ads_txt_var( array $vars ): array {
	$vars[] = 'change_ads_txt';

	return $vars;
}
add_filter( 'query_vars', __NAMESPACE__ . '\\ads_txt_var' );

/**
 * Print ads.txt when the address asks for it.
 */
function ads_txt(): void {
	if ( '1' !== (string) get_query_var( 'change_ads_txt' ) ) {
		return;
	}

	$text = trim( ads_option()['ads_txt'] );

	header( 'Content-Type: text/plain; charset=utf-8' );
	echo '' !== $text ? $text . "\n" : '# ' . desk_t( 'A hirdetés beállításai közt írd be az ads.txt sorait.', 'Write the lines of ads.txt on the advertising screen.' ) . "\n";
	exit;
}
add_action( 'template_redirect', __NAMESPACE__ . '\\ads_txt', 1 );

/**
 * Write the rewrite table once, when the plugin starts.
 */
function activate(): void {
	ads_txt_rule();
	flush_rewrite_rules();
}
register_activation_hook( CHANGE_ADS_DIR . '/change-ads.php', __NAMESPACE__ . '\\activate' );
