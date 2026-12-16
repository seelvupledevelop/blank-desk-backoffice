<?php
/**
 * Live checks for Phase 1: block, seed grid front, front page.
 * Run: wp eval-file wp-content/plugins/blank-desk-grid/tests/live-phase1.php --allow-root
 */

use BlankDesk\Grid as G;

if ( ! defined( 'ABSPATH' ) ) {
	fwrite( STDERR, "Run through wp eval-file.\n" );
	exit( 1 );
}

$GLOBALS['bdg_p1'] = array( 'pass' => 0, 'fail' => 0 );

function bdg_p1( string $name, bool $ok, string $detail = '' ): void {
	if ( $ok ) {
		$GLOBALS['bdg_p1']['pass']++;
	} else {
		$GLOBALS['bdg_p1']['fail']++;
	}
	echo ( $ok ? 'PASS ' : 'FAIL ' ) . $name . ( '' !== $detail ? ' — ' . $detail : '' ) . "\n";
}

// --- block ---
bdg_p1( 'block-registered', WP_Block_Type_Registry::get_instance()->is_registered( 'bdg/grid' ) );
$reg = WP_Block_Type_Registry::get_instance()->get_registered( 'bdg/grid' );
bdg_p1( 'block-render-callback', null !== $reg && is_callable( $reg->render_callback ) );
bdg_p1( 'block-attribute-key', null !== $reg && isset( $reg->attributes['key'] ) && 'front' === $reg->attributes['key']['default'] );
$block_html = G\bdg_block_render( array( 'key' => 'front' ) );
bdg_p1( 'block-renders-front-grid', str_contains( $block_html, 'class="bdg-grid"' ) && str_contains( $block_html, 'data-grid="front"' ) );
bdg_p1( 'block-empty-key-empty', '' === G\bdg_block_render( array( 'key' => '' ) ) );
$parsed = do_blocks( '<!-- wp:bdg/grid {"key":"front"} /-->' );
bdg_p1( 'block-do-blocks', str_contains( $parsed, 'data-grid="front"' ) );
bdg_p1( 'block-editor-script', wp_script_is( 'bdg-grid-editor', 'registered' ) );

// --- seed idempotence ---
$grid = G\bdg_get_grid( 'front' );
bdg_p1( 'seed-grid-exists', null !== $grid && 'front' === $grid['surface'] );
bdg_p1( 'seed-layout-24-cells', null !== $grid && 24 === count( G\bdg_worksheet_cells( $grid['layout']['elements'] ) ) && ! in_array( null, G\bdg_worksheet_cells( $grid['layout']['elements'] ), true ), null !== $grid ? (string) count( $grid['layout']['elements'] ) . ' elements' : '' );
$types = array_unique( array_column( $grid['layout']['elements'] ?? array(), 'type' ) );
sort( $types );
bdg_p1( 'seed-has-types', ! array_diff( array( 'ad', 'carousel', 'heading', 'list', 'story' ), $types ), implode( ',', $types ) );
$version_before = (int) ( $grid['version'] ?? 0 );
$page_before    = (int) get_option( 'page_on_front', 0 );
$posts_before   = count( G\bdg_story_catalog( 100 ) );
$second         = G\bdg_seed_front();
$grid2          = G\bdg_get_grid( 'front' );
bdg_p1( 'seed-second-run-no-create', ! empty( $second['ok'] ) && empty( $second['created'] ) && (int) $grid2['version'] === $version_before );
bdg_p1( 'seed-second-run-no-new-posts', count( G\bdg_story_catalog( 100 ) ) === $posts_before && (int) get_option( 'page_on_front', 0 ) === $page_before );

// --- front page ---
bdg_p1( 'front-page-static', 'page' === get_option( 'show_on_front' ) && $page_before > 0 && get_post( $page_before ) instanceof WP_Post, 'page_on_front=' . $page_before );
$page = get_post( $page_before );
bdg_p1( 'front-page-has-block', $page instanceof WP_Post && has_block( 'bdg/grid', $page ) );
$rendered = $page instanceof WP_Post ? do_blocks( (string) $page->post_content ) : '';
bdg_p1( 'front-page-renders-grid', str_contains( $rendered, 'data-grid="front"' ) && str_contains( $rendered, 'bdg-el--story' ) && str_contains( $rendered, 'bdg-el--carousel' ) );

echo "\n" . $GLOBALS['bdg_p1']['pass'] . ' passed, ' . $GLOBALS['bdg_p1']['fail'] . " failed\n";
if ( $GLOBALS['bdg_p1']['fail'] > 0 ) {
	exit( 1 );
}
