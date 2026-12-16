<?php
/**
 * Live checks for the Grid Elements plugin.
 * Run: wp eval-file wp-content/plugins/blank-desk-grid/tests/live-grid.php --allow-root
 */

use BlankDesk\Grid as G;

if ( ! defined( 'ABSPATH' ) ) {
	fwrite( STDERR, "Run through wp eval-file.\n" );
	exit( 1 );
}

$GLOBALS['bdg_t'] = array( 'pass' => 0, 'fail' => 0 );

function bdg_t( string $name, bool $ok, string $detail = '' ): void {
	if ( $ok ) {
		$GLOBALS['bdg_t']['pass']++;
	} else {
		$GLOBALS['bdg_t']['fail']++;
	}
	echo ( $ok ? 'PASS ' : 'FAIL ' ) . $name . ( '' !== $detail ? ' — ' . $detail : '' ) . "\n";
}

global $wpdb;
$key = 'testgrid' . wp_rand( 10000, 99999 );
$grids_table = $wpdb->prefix . 'bdg_grids';
$revs_table  = $wpdb->prefix . 'bdg_revisions';

// Make two published test stories.
$post_a = wp_insert_post( array( 'post_title' => 'Grid Test Story A', 'post_content' => 'Alpha content', 'post_status' => 'publish', 'post_type' => 'post' ) );
$post_b = wp_insert_post( array( 'post_title' => 'Grid Test Story B', 'post_content' => 'Beta content', 'post_status' => 'publish', 'post_type' => 'post' ) );
$draft  = wp_insert_post( array( 'post_title' => 'Grid Test Draft', 'post_content' => 'Draft', 'post_status' => 'draft', 'post_type' => 'post' ) );

// --- tables ---
$cols = $wpdb->get_col( "SHOW COLUMNS FROM {$grids_table}" );
bdg_t( 'table-grids-columns', in_array( 'grid_key', $cols, true ) && in_array( 'layout', $cols, true ) && in_array( 'version', $cols, true ), implode( ',', $cols ) );
$rcols = $wpdb->get_col( "SHOW COLUMNS FROM {$revs_table}" );
bdg_t( 'table-revisions-columns', in_array( 'grid_id', $rcols, true ) && in_array( 'version', $rcols, true ), implode( ',', $rcols ) );

// --- geometry ---
bdg_t( 'shape', G\bdg_shape() === array( 'cols' => 4, 'rows' => array( 'A', 'B', 'C', 'D', 'E', 'F' ), 'cells' => 24 ) );
bdg_t( 'cell-parse', ( G\bdg_cell_parse( 'c3' )['label'] ?? '' ) === 'C3' && ( G\bdg_cell_parse( 'X9' ) === null ) );
bdg_t( 'cell-names', count( G\bdg_cell_names() ) === 24 && in_array( 'F4', G\bdg_cell_names(), true ) );

// --- create grid ---
$res = G\bdg_create_grid( $key, 'Test Grid', 'front', 0, 1 );
bdg_t( 'create-grid', ! empty( $res['ok'] ) && ( $res['grid']['version'] ?? 0 ) === 1 );
$dup = G\bdg_create_grid( $key, 'Again' );
bdg_t( 'create-duplicate-rejected', empty( $dup['ok'] ) && ( $dup['error'] ?? '' ) === 'exists' );
bdg_t( 'create-bad-key', empty( G\bdg_create_grid( '!!!', 'x' )['ok'] ) );

// --- worksheet ---
$ws = G\bdg_worksheet( $key );
bdg_t( 'worksheet-ok', ! empty( $ws['ok'] ) && count( $ws['cells'] ) === 24 && array_key_exists( 'A1', $ws['cells'] ) && null === $ws['cells']['A1'] );
bdg_t( 'worksheet-types', isset( $ws['element_types']['carousel'] ) && isset( $ws['element_types']['story'] ) );
bdg_t( 'worksheet-stories', in_array( $post_a, array_column( $ws['stories'], 'id' ), true ) && ! in_array( $draft, array_column( $ws['stories'], 'id' ), true ) );
bdg_t( 'worksheet-missing', empty( G\bdg_worksheet( 'no-such-grid' )['ok'] ) );

// --- plan: pin, carousel, list, widget ---
$plan = G\bdg_plan(
	$key,
	array(
		array( 'op' => 'pin', 'post_id' => $post_a, 'cell' => 'A1', 'span' => array( 'cols' => 2, 'rows' => 1 ), 'title' => 'Lead story' ),
		array( 'op' => 'carousel', 'cell' => 'A3', 'span' => array( 'cols' => 2, 'rows' => 1 ), 'ids' => array( $post_a, $post_b ), 'autoplay' => true, 'title' => 'Top stories' ),
		array( 'op' => 'list', 'cell' => 'B1', 'span' => array( 'cols' => 1, 'rows' => 2 ), 'source' => 'latest', 'count' => 3 ),
		array( 'op' => 'widget', 'kind' => 'ad', 'cell' => 'B2', 'settings' => array( 'slot' => 'front_grid' ) ),
		array( 'op' => 'widget', 'kind' => 'heading', 'cell' => 'B4', 'settings' => array( 'text' => 'World' ) ),
		array( 'op' => 'widget', 'kind' => 'html', 'cell' => 'C2', 'settings' => array( 'html' => '<p>Hi</p><script>alert(1)</script>' ) ),
		array( 'op' => 'widget', 'kind' => 'widget', 'cell' => 'C3', 'settings' => array( 'name' => 'weather' ) ),
	),
	'first plan'
);
bdg_t( 'plan-ok', ! empty( $plan['ok'] ) && ( $plan['count'] ?? 0 ) === 7, implode( '; ', (array) ( $plan['errors'] ?? array() ) ) );
bdg_t( 'plan-writes-nothing', (int) ( G\bdg_get_grid( $key )['version'] ?? 0 ) === 1 );
$html_el = null;
foreach ( (array) ( $plan['layout']['elements'] ?? array() ) as $el ) {
	if ( 'html' === $el['type'] ) {
		$html_el = $el;
	}
}
bdg_t( 'plan-html-sanitized', null !== $html_el && ! str_contains( (string) $html_el['settings']['html'], '<script' ) && str_contains( (string) $html_el['settings']['html'], '<p>Hi</p>' ) );

// --- apply the first plan ---
$apply = G\bdg_save_grid( $key, $plan['layout'], 1, 'first plan' );
bdg_t( 'apply-save', ! empty( $apply['ok'] ) && (int) $apply['version'] === 2 );
$ws2 = G\bdg_worksheet( $key );
// --- plan rejects overlap, bounds, draft story, unknown type ---
$overlap = G\bdg_plan( $key, array( array( 'op' => 'pin', 'post_id' => $post_b, 'cell' => 'A1' ) ) );
bdg_t( 'plan-overlap-rejected', empty( $overlap['ok'] ) && str_contains( implode( ';', (array) $overlap['errors'] ), 'is taken' ) );

$replace = G\bdg_plan( $key, array( array( 'op' => 'pin', 'post_id' => $post_b, 'cell' => 'A1', 'replace' => true ) ) );
$replaced = array_values( array_filter( $replace['layout']['elements'] ?? array(), static fn( $e ) => 'A1' === $e['cell'] ) )[0] ?? array();
bdg_t( 'plan-replace-ok', ! empty( $replace['ok'] ) && ( $replace['count'] ?? 0 ) === 7 && ( $replaced['settings']['post_id'] ?? 0 ) === $post_b );

$bounds = G\bdg_plan( $key, array( array( 'op' => 'carousel', 'cell' => 'D4', 'span' => array( 'cols' => 2, 'rows' => 1 ), 'source' => 'latest' ) ) );
bdg_t( 'plan-bounds-rejected', empty( $bounds['ok'] ) );

$badpost = G\bdg_plan( $key, array( array( 'op' => 'pin', 'post_id' => $draft, 'cell' => 'F4' ) ) );
bdg_t( 'plan-draft-story-rejected', empty( $badpost['ok'] ) && str_contains( implode( ';', (array) $badpost['errors'] ), 'not published' ) );

$unknown = G\bdg_plan( $key, array( array( 'op' => 'explode', 'cell' => 'F4' ) ) );
bdg_t( 'plan-unknown-op-rejected', empty( $unknown['ok'] ) );

$ws2 = G\bdg_worksheet( $key );
bdg_t( 'worksheet-elements', count( $ws2['elements'] ) === 7 );
bdg_t( 'worksheet-cell-map', ( $ws2['cells']['A1']['id'] ?? '' ) === $ws2['elements'][0]['id'] && ( $ws2['cells']['B1']['lead'] ?? true ) === true && ( $ws2['cells']['C1']['lead'] ?? true ) === false );
bdg_t( 'worksheet-covers', in_array( 'A2', $ws2['elements'][0]['position']['covers'], true ) );

// --- move, resize, remove ---
$move = G\bdg_plan( $key, array( array( 'op' => 'move', 'id' => 'story-1', 'cell' => 'E2' ) ) );
bdg_t( 'plan-move', ! empty( $move['ok'] ) && in_array( 'E2', array_column( $move['layout']['elements'], 'cell' ), true ) );

$resize = G\bdg_plan( $key, array( array( 'op' => 'resize', 'id' => 'html-1', 'span' => array( 'cols' => 1, 'rows' => 2 ) ) ) );
$html_el2 = array_values( array_filter( $resize['layout']['elements'] ?? array(), static fn( $e ) => 'html' === $e['type'] ) )[0] ?? null;
bdg_t( 'plan-resize', ! empty( $resize['ok'] ) && null !== $html_el2 && 2 === $html_el2['span']['rows'] );
$resize_bad = G\bdg_plan( $key, array( array( 'op' => 'resize', 'id' => 'carousel-1', 'span' => array( 'cols' => 2, 'rows' => 2 ) ) ) );
bdg_t( 'plan-resize-overlap-rejected', empty( $resize_bad['ok'] ) );

$remove = G\bdg_plan( $key, array( array( 'op' => 'remove', 'id' => 'story-1' ) ) );
bdg_t( 'plan-remove', ! empty( $remove['ok'] ) && ! in_array( 'story-1', array_column( $remove['layout']['elements'], 'id' ), true ) );

// --- full layout apply and versions ---
$layout = array(
	'elements' => array(
		array( 'type' => 'story', 'cell' => 'A1', 'span' => array( 'cols' => 2, 'rows' => 1 ), 'title' => '', 'settings' => array( 'post_id' => $post_a ) ),
		array( 'type' => 'carousel', 'cell' => 'A3', 'span' => array( 'cols' => 2, 'rows' => 1 ), 'title' => 'More', 'settings' => array( 'source' => 'latest', 'count' => 3 ) ),
	),
);
$saved = G\bdg_save_grid( $key, $layout, 1, 'plain layout' );
bdg_t( 'save-layout', ! empty( $saved['ok'] ) && (int) $saved['version'] === 3 );
$revs = G\bdg_grid_revisions( (int) $saved['grid']['id'], 10 );
bdg_t( 'revisions-saved', count( $revs ) === 2 && (int) $revs[0]['version'] === 3 && 'plain layout' === $revs[0]['note'] );
bdg_t( 'save-invalid-rejected', empty( G\bdg_save_grid( $key, array( 'elements' => array( array( 'type' => 'story', 'cell' => 'Z9' ) ) ) )['ok'] ) );

// --- render ---
$out = G\bdg_render_grid( $key );
bdg_t( 'render-grid', str_contains( $out, 'class="bdg-grid"' ) && str_contains( $out, 'data-cell="A1"' ) && str_contains( $out, 'Grid Test Story A' ) );
bdg_t( 'render-carousel', str_contains( $out, 'bdg-carousel__track' ) && substr_count( $out, 'bdg-carousel__btn' ) >= 2 );
bdg_t( 'render-style-vars', str_contains( $out, '--bdg-col:1' ) && str_contains( $out, '--bdg-colspan:2' ) );
$short = do_shortcode( '[bd_grid key="' . $key . '"]' );
bdg_t( 'shortcode', str_contains( $short, 'data-grid="' . $key . '"' ) && str_contains( $short, 'Grid Test Story A' ) );
bdg_t( 'render-missing-empty', '' === G\bdg_render_grid( 'no-such-grid' ) );

// Placeholder outputs for ad and widget (no ad plugin function in this minimal test, or ad plugin present).
$place = G\bdg_plan( $key, array( array( 'op' => 'widget', 'kind' => 'ad', 'cell' => 'F4', 'settings' => array( 'slot' => 'front_bottom' ) ) ) );
$saved3 = G\bdg_save_grid( $key, $place['layout'], 1, 'ad test' );
$out3 = G\bdg_render_grid( $key );
bdg_t( 'render-ad-element', ! empty( $saved3['ok'] ) && str_contains( $out3, 'data-slot="front_bottom"' ) );

add_action( 'bdg_widget_testbox', static function (): void { echo '<b>TESTWIDGET</b>'; } );
$wplace = G\bdg_plan( $key, array( array( 'op' => 'widget', 'kind' => 'widget', 'cell' => 'E4', 'settings' => array( 'name' => 'testbox' ) ) ) );
G\bdg_save_grid( $key, $wplace['layout'], 1, 'widget test' );
$out4 = G\bdg_render_grid( $key );
bdg_t( 'render-widget-hook', str_contains( $out4, 'TESTWIDGET' ) );
$wmiss = G\bdg_render_widget( array( 'id' => 'w-1', 'type' => 'widget', 'cell' => 'E4', 'span' => array( 'cols' => 1, 'rows' => 1 ), 'title' => '', 'settings' => array( 'name' => 'no_such_widget_hook' ) ), array() );
bdg_t( 'render-widget-placeholder', str_contains( $wmiss, 'bdg-widget--placeholder' ) && str_contains( $wmiss, 'no_such_widget_hook' ) );
$ad_out = G\bdg_render_ad( array( 'id' => 'ad-x', 'type' => 'ad', 'cell' => 'F4', 'span' => array( 'cols' => 1, 'rows' => 1 ), 'title' => '', 'settings' => array( 'slot' => 'front_bottom' ) ), array( 'grid_key' => $key ) );
bdg_t( 'render-ad-safe', function_exists( 'bd_ad_slot_html' ) ? str_contains( $ad_out, 'bdg-ad' ) : str_contains( $ad_out, 'bdg-ad--placeholder' ) );

// --- Hermes registry ---
if ( function_exists( 'bd_hermes_command_registry' ) ) {
	$reg = bd_hermes_command_registry();
	foreach ( array( 'grid-list', 'grid-worksheet', 'grid-plan', 'grid-apply', 'grid-create' ) as $cmd ) {
		bdg_t( 'hermes-' . $cmd, isset( $reg[ $cmd ] ) && is_callable( $reg[ $cmd ]['handler'] ) );
	}
	bdg_t( 'hermes-ability-apply', ( $reg['grid-apply']['ability'] ?? '' ) === 'grid:write' && 'write' === ( $reg['grid-apply']['kind'] ?? '' ) );
	$handler = $reg['grid-worksheet']['handler'] ?? null;
	if ( is_callable( $handler ) ) {
		$admin = (int) ( get_users( array( 'role' => 'administrator', 'number' => 1, 'fields' => 'ID' ) )[0] ?? 0 );
		$prev_user = get_current_user_id();
		if ( $admin > 0 ) {
			wp_set_current_user( $admin );
		}
		$req = new WP_REST_Request( 'GET', '/blank-desk/v1/grids/' . $key );
		$req->set_param( 'key', $key );
		$answer = $handler( $req );
		if ( $admin > 0 ) {
			wp_set_current_user( $prev_user );
		}
		bdg_t( 'hermes-handler-worksheet', is_array( $answer ) && ! empty( $answer['ok'] ) && count( $answer['cells'] ) === 24 );
	}
} else {
	$filtered = apply_filters( 'bd_hermes_commands', array() );
	$want     = array( 'grid-list', 'grid-worksheet', 'grid-plan', 'grid-autoplan', 'grid-apply', 'grid-create', 'grid-restore' );
	$have     = is_array( $filtered ) ? $filtered : array();
	bdg_t( 'hermes-filter-commands', empty( array_diff( $want, array_keys( $have ) ) ) && is_callable( $have['grid-apply']['handler'] ?? null ) && 'grid:write' === ( $have['grid-apply']['ability'] ?? '' ) );
	echo "SKIP hermes registry (automation plugin not active)\n";
}

// --- REST plan handler ---
$req = new WP_REST_Request( 'POST', '/blank-desk/v1/grids/' . $key . '/plan' );
$req->set_param( 'key', $key );
$req->set_param( 'operations', array( array( 'op' => 'clear' ) ) );
$plan_rest = G\bdg_rest_plan( $req );
bdg_t( 'rest-plan-handler', is_array( $plan_rest ) && ! empty( $plan_rest['ok'] ) && 0 === ( $plan_rest['count'] ?? -1 ) );

// --- cleanup ---
G\bdg_delete_grid( $key );
wp_delete_post( $post_a, true );
wp_delete_post( $post_b, true );
wp_delete_post( $draft, true );
bdg_t( 'cleanup', null === G\bdg_get_grid( $key ) );

echo "\n" . $GLOBALS['bdg_t']['pass'] . ' passed, ' . $GLOBALS['bdg_t']['fail'] . " failed\n";
if ( $GLOBALS['bdg_t']['fail'] > 0 ) {
	exit( 1 );
}
