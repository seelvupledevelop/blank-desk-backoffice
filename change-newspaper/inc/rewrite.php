<?php
/**
 * Rewrite rules and template loader for /Edition-<City>/<LANG>/<article>.
 *
 * @package ChangeNewspaper
 */

declare( strict_types = 1 );

namespace ChangeNewspaper\Rewrite;

defined( 'ABSPATH' ) || exit;

const REWRITE_VERSION = '1';

function register_rules(): void {
    add_rewrite_rule(
        '^Edition-([^/]+)/([^/]+)/([^/]+)/?$',
        'index.php?change_newspaper_edition=$matches[1]&change_newspaper_lang=$matches[2]&change_newspaper_article=$matches[3]',
        'top'
    );
}

function query_vars( array $vars ): array {
    $vars[] = 'change_newspaper_edition';
    $vars[] = 'change_newspaper_lang';
    $vars[] = 'change_newspaper_article';
    return $vars;
}

function current_article(): ?array {
    static $cached = null;
    static $done = false;
    if ( $done ) {
        return $cached;
    }
    $done = true;
    $edition_slug = get_query_var( 'change_newspaper_edition' );
    $lang = get_query_var( 'change_newspaper_lang' );
    $segment = get_query_var( 'change_newspaper_article' );
    if ( $edition_slug === '' || $segment === '' ) {
        return null;
    }
    $edition = \ChangeNewspaper\Editions\get_by_slug( (string) $edition_slug );
    if ( ! $edition ) {
        return null;
    }
    $lang = $lang !== '' ? strtoupper( (string) $lang ) : 'EN';
    $articles = \ChangeNewspaper\Articles\list_for_edition( (int) $edition['id'], '', 100000, 0 );
    $candidates = [];
    foreach ( $articles as $a ) {
        $last = basename( (string) ( $a['url_path'] ?? '' ) );
        if ( strcasecmp( $last, (string) $segment ) === 0 ) {
            $candidates[] = $a;
        }
    }
    if ( ! $candidates ) {
        return null;
    }
    // Prefer the requested language, else the first candidate.
    foreach ( $candidates as $c ) {
        if ( strtoupper( (string) ( $c['language_code'] ?? '' ) ) === $lang ) {
            $cached = $c;
            return $cached;
        }
    }
    $cached = $candidates[0];
    // Expose requested lang via meta for the template.
    $cached['_requested_lang'] = $lang;
    return $cached;
}

function template_include( $template ) {
    $edition_slug = get_query_var( 'change_newspaper_edition' );
    $segment = get_query_var( 'change_newspaper_article' );
    if ( $edition_slug === '' || $segment === '' ) {
        return $template;
    }
    $article = current_article();
    $edition = \ChangeNewspaper\Editions\get_by_slug( (string) $edition_slug );
    if ( ! $article || ! $edition ) {
        global $wp_query;
        if ( isset( $wp_query ) ) {
            $wp_query->set_404();
        }
        status_header( 404 );
        $plugin_tpl = \ChangeNewspaper\Rewrite\plugin_template( '404.php' );
        return file_exists( $plugin_tpl ) ? $plugin_tpl : $template;
    }
    global $change_newspaper_current_article, $change_newspaper_current_edition, $change_newspaper_current_lang;
    $change_newspaper_current_article = $article;
    $change_newspaper_current_edition = $edition;
    $change_newspaper_current_lang = strtoupper( (string) get_query_var( 'change_newspaper_lang' ) );
    if ( $change_newspaper_current_lang === '' ) {
        $change_newspaper_current_lang = 'EN';
    }
    $plugin_tpl = \ChangeNewspaper\Rewrite\plugin_template( 'article.php' );
    return file_exists( $plugin_tpl ) ? $plugin_tpl : $template;
}

function plugin_template( string $file ): string {
    return CHANGE_NEWSPAPER_DIR . '/templates/' . $file;
}

function maybe_flush(): void {
    if ( get_option( 'change_newspaper_rewrite_version' ) !== REWRITE_VERSION ) {
        flush_rewrite_rules( false );
        update_option( 'change_newspaper_rewrite_version', REWRITE_VERSION );
    }
}
