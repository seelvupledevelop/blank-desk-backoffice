<?php
/**
 * The hooks of the plugin: the blocks, the editor script, the stylesheet and
 * the fonts.
 *
 * The stylesheet loads only on a page that holds a block. The fonts load only
 * on such a page too, and never when the desk keeps them alone.
 *
 * @package ChangeBlocks
 */

declare( strict_types = 1 );

namespace ChangeBlocks;

defined( 'ABSPATH' ) || exit;

add_action( 'init', __NAMESPACE__ . '\\register_blocks' );
add_action( 'enqueue_block_editor_assets', __NAMESPACE__ . '\\editor_assets' );
add_action( 'enqueue_block_assets', __NAMESPACE__ . '\\editor_canvas_styles' );
add_action( 'wp_enqueue_scripts', __NAMESPACE__ . '\\front_assets' );

/**
 * Does the page in front of the reader hold a block of this plugin?
 */
function page_has_block(): bool {
	$post = get_post();

	if ( ! $post instanceof \WP_Post || '' === (string) $post->post_content ) {
		return false;
	}

	foreach ( array_keys( block_specs() ) as $name ) {
		if ( has_block( $name, $post ) ) {
			return true;
		}
	}

	// A shortcode asks for the same stylesheet as a block.
	foreach ( array_keys( shortcode_specs() ) as $tag ) {
		if ( has_shortcode( (string) $post->post_content, $tag ) ) {
			return true;
		}
	}

	return false;
}

/**
 * Does the page hold a block that moves? Only such a page needs the script.
 */
function page_has_moving_block(): bool {
	$post = get_post();

	if ( ! $post instanceof \WP_Post || '' === (string) $post->post_content ) {
		return false;
	}

	$moving = array( 'change/blocks-ticker', 'change/blocks-carousel', 'change/blocks-quote', 'change/blocks-text', 'change/blocks-ad' );

	foreach ( $moving as $name ) {
		if ( has_block( $name, $post ) ) {
			return true;
		}
	}

	foreach ( array( 'change_tape', 'change_ticker', 'change_carousel', 'change_quote', 'change_text', 'change_ad' ) as $tag ) {
		if ( has_shortcode( (string) $post->post_content, $tag ) ) {
			return true;
		}
	}

	// A tape in a place moves too.
	return place_is_set();
}

/**
 * The script of the editor, the stylesheet and the fonts.
 */
function editor_assets(): void {
	wp_enqueue_script(
		'change-blocks-editor',
		CHANGE_BLOCKS_URL . 'assets/editor.js',
		array( 'wp-blocks', 'wp-element', 'wp-components', 'wp-block-editor', 'wp-server-side-render', 'wp-i18n' ),
		CHANGE_BLOCKS_VERSION,
		true
	);

	wp_set_script_translations( 'change-blocks-editor', 'change-blocks', CHANGE_BLOCKS_DIR . '/languages' );

	styles();
	fonts();
}

/**
 * The stylesheet inside the canvas of the editor.
 */
function editor_canvas_styles(): void {
	if ( ! is_admin() ) {
		return;
	}

	styles();
	fonts();
}

/**
 * The stylesheet and the fonts on the front end, for a page with a block.
 */
function front_assets(): void {
    if ( ! page_has_block() && ! place_is_set() ) {
        return;
    }

    styles();
    fonts();

    if ( ! page_has_moving_block() ) {
        return;
    }

    wp_enqueue_script(
        'change-blocks-widgets',
        CHANGE_BLOCKS_URL . 'assets/widgets.js',
        array(),
        CHANGE_BLOCKS_VERSION,
        true
    );
}

const USAGE_TRANSIENT = 'change_blocks_usage_v1';
const USAGE_TTL       = 300;

/** Clear the cached block usage counts. */
function usage_clear_cache(): void {
    delete_transient( USAGE_TRANSIENT );
}

add_action( 'save_post', __NAMESPACE__ . '\\usage_clear_cache' );
add_action( 'deleted_post', __NAMESPACE__ . '\\usage_clear_cache' );
add_action( 'trashed_post', __NAMESPACE__ . '\\usage_clear_cache' );
add_action( 'untrashed_post', __NAMESPACE__ . '\\usage_clear_cache' );

/**
 * Count published posts and pages for every block and shortcode in one pass.
 * The result is cached for five minutes and cleared on post save or delete.
 *
 * @return array<string, mixed>
 */
function usage_counts( bool $fresh = false ): array {
    if ( ! $fresh ) {
        $cached = get_transient( USAGE_TRANSIENT );

        if ( is_array( $cached ) && isset( $cached['blocks'], $cached['pages_with_block'], $cached['all_with_block'] ) ) {
            return $cached;
        }
    }

    global $wpdb;

    $specs  = block_specs();
    $blocks = array_fill_keys( array_keys( $specs ), 0 );
    $tags   = array();

    foreach ( shortcode_specs() as $tag => $spec ) {
        $block = (string) ( $spec['block'] ?? '' );

        if ( isset( $blocks[ $block ] ) ) {
            $tags[ $tag ] = $block;
        }
    }

    $rows = $wpdb->get_results(
        "SELECT ID, post_type, post_content FROM {$wpdb->posts} WHERE post_type IN ('post','page') AND post_status='publish'",
        ARRAY_A
    ) ?: array();

    $tag_pattern = array() !== $tags ? get_shortcode_regex( array_keys( $tags ) ) : '';
    $pages       = 0;
    $all         = 0;

    foreach ( $rows as $row ) {
        $content = (string) ( $row['post_content'] ?? '' );
        $found   = array();

        if ( '' !== $content ) {
            if ( str_contains( $content, '<!-- wp:' ) ) {
                $stack = parse_blocks( $content );

                while ( $stack ) {
                    $item = array_pop( $stack );
                    $name = (string) ( $item['blockName'] ?? '' );

                    if ( '' !== $name && isset( $blocks[ $name ] ) ) {
                        $found[ $name ] = true;
                    }

                    if ( ! empty( $item['innerBlocks'] ) && is_array( $item['innerBlocks'] ) ) {
                        foreach ( $item['innerBlocks'] as $inner ) {
                            $stack[] = $inner;
                        }
                    }
                }
            }

            if ( '' !== $tag_pattern && preg_match_all( '/' . $tag_pattern . '/s', $content, $matches ) ) {
                foreach ( (array) ( $matches[2] ?? array() ) as $tag ) {
                    $tag = (string) $tag;

                    if ( isset( $tags[ $tag ] ) ) {
                        $found[ $tags[ $tag ] ] = true;
                    }
                }
            }
        }

        foreach ( array_keys( $found ) as $name ) {
            if ( isset( $blocks[ $name ] ) ) {
                ++$blocks[ $name ];
            }
        }

        if ( array() !== $found ) {
            ++$all;

            if ( 'page' === (string) ( $row['post_type'] ?? '' ) ) {
                ++$pages;
            }
        }
    }

    $out = array(
        'blocks'           => $blocks,
        'pages_with_block' => $pages,
        'all_with_block'   => $all,
        'at'               => time(),
    );

    set_transient( USAGE_TRANSIENT, $out, USAGE_TTL );

    return $out;
}
