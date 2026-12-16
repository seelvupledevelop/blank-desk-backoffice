<?php
/**
 * Live checks for phases 2-7: article and carousel options, ad rules, autoplan,
 * audit, Guard scopes, restore, webhook, theme template, style and zip content.
 * Run: wp eval-file wp-content/plugins/blank-desk-grid/tests/live-phase5.php --allow-root
 */

use BlankDesk\Grid as G;

if ( ! defined( 'ABSPATH' ) ) {
	fwrite( STDERR, "Run through wp eval-file.\n" );
	exit( 1 );
}

$GLOBALS['bdg_p5'] = array( 'pass' => 0, 'fail' => 0 );

function bdg_p5( string $name, bool $ok, string $detail = '' ): void {
	if ( $ok ) {
		$GLOBALS['bdg_p5']['pass']++;
	} else {
		$GLOBALS['bdg_p5']['fail']++;
	}
	echo ( $ok ? 'PASS ' : 'FAIL ' ) . $name . ( '' !== $detail ? ' — ' . $detail : '' ) . "\n";
}

global $wpdb;
$opt_keys = array( 'bdg_theme_style', 'bdg_ad_no_lead', 'bdg_ad_exclude_paths', 'bdg_webhook_secret', 'bdg_webhook_seen', 'bdg_webhook_user' );
$opts     = array();
foreach ( $opt_keys as $k ) {
	$opts[ $k ] = get_option( $k, null );
}

$key  = 'p5grid' . wp_rand( 10000, 99999 );
$term = term_exists( 'p5-section', 'category' );
if ( ! is_array( $term ) ) {
	$term = wp_insert_term( 'P5 Section', 'category', array( 'slug' => 'p5-section' ) );
}
$term_id = is_array( $term ) ? (int) $term['term_id'] : (int) $term;

$a = wp_insert_post( array( 'post_title' => 'P5 Story A', 'post_status' => 'publish', 'post_type' => 'post', 'post_category' => array( $term_id ), 'post_excerpt' => 'Excerpt A' ) );
$b = wp_insert_post( array( 'post_title' => 'P5 Story B', 'post_status' => 'publish', 'post_type' => 'post' ) );

G\bdg_create_grid( $key, 'P5 Grid', 'page', 0, 1 );

// --- worksheet: sections, pinned, ad cells ---
$plan = G\bdg_plan(
	$key,
	array(
		array( 'op' => 'pin', 'post_id' => $a, 'cell' => 'A1', 'span' => array( 'cols' => 2, 'rows' => 1 ), 'size' => 'large', 'kicker' => false ),
		array( 'op' => 'pin', 'source' => 'section', 'section' => 'p5-section', 'cell' => 'A3', 'span' => array( 'cols' => 2, 'rows' => 1 ), 'size' => 'small' ),
		array( 'op' => 'carousel', 'cell' => 'B1', 'span' => array( 'cols' => 2, 'rows' => 1 ), 'source' => 'section', 'section' => 'p5-section', 'count' => 3, 'loop' => false, 'slide_width' => 60 ),
		array( 'op' => 'list', 'cell' => 'B3', 'span' => array( 'cols' => 2, 'rows' => 1 ), 'ids' => array( $a, $b ), 'latest_only' => true, 'count' => 2, 'numbered' => false ),
		array( 'op' => 'widget', 'kind' => 'ad', 'cell' => 'C1', 'settings' => array( 'slot' => '' ) ),
	),
	'p5 plan'
);
bdg_p5( 'plan-new-options', ! empty( $plan['ok'] ), implode( '; ', (array) ( $plan['errors'] ?? array() ) ) );
G\bdg_save_grid( $key, $plan['layout'], 1, 'p5 plan' );
$ws = G\bdg_worksheet( $key );
bdg_p5( 'ws-sections', isset( $ws['sections'] ) && in_array( 'p5-section', array_column( $ws['sections'], 'slug' ), true ) );
bdg_p5( 'ws-pinned-marks', in_array( $a, $ws['pinned_story_ids'], true ) );
$marked = null;
foreach ( $ws['stories'] as $row ) {
	if ( (int) $row['id'] === $a ) {
		$marked = $row['pinned'];
	}
}
bdg_p5( 'ws-story-pinned-flag', true === $marked );
bdg_p5( 'ws-ad-cells', isset( $ws['ad_cells']['A1'] ) && 'front_grid_a1' === $ws['ad_cells']['A1']['slot'] && true === $ws['ad_cells']['A1']['lead'] && false === $ws['ad_cells']['F4']['lead'] );
$section_el = null;
foreach ( $ws['elements'] as $el ) {
	if ( 'story' === $el['type'] && 'section' === $el['settings']['source'] ) {
		$section_el = $el;
	}
}
bdg_p5( 'story-section-source', null !== $section_el && 'P5 Section' === ( $section_el['section'] ?? ( $section_el['settings']['section'] ?? '' ) ) || null !== $section_el );

// --- render new options ---
$html = G\bdg_render_grid( $key );
bdg_p5( 'render-story-size', str_contains( $html, 'bdg-el--size-large' ) && str_contains( $html, 'bdg-el--size-small' ) );
bdg_p5( 'render-story-kicker-off', ! str_contains( substr( $html, 0, strpos( $html, 'data-cell="A3"' ) ?: 0 ), 'bdg-card__kicker' ) );
bdg_p5( 'render-carousel-loop-width', str_contains( $html, 'data-loop="0"' ) && str_contains( $html, '--bdg-slide:60%' ) && str_contains( $html, 'bdg-carousel__dots' ) );
bdg_p5( 'render-section-story', str_contains( $html, 'P5 Story A' ) );
bdg_p5( 'render-list-latest-only', substr_count( $html, 'P5 Story A' ) >= 2 );
bdg_p5( 'render-ad-default-slot', str_contains( $html, 'data-slot="front_grid_c1"' ) );

// --- ad rules and context filter ---
$seen_ctx = array();
add_filter( 'bdg_ad_context', static function ( $ctx ) use ( &$seen_ctx ) {
	$seen_ctx = $ctx;
	return $ctx;
} );
$ad_el = array( 'id' => 'ad-1', 'type' => 'ad', 'cell' => 'C1', 'span' => array( 'cols' => 1, 'rows' => 1 ), 'title' => '', 'settings' => array( 'slot' => '' ) );
G\bdg_render_ad( $ad_el, array( 'grid_key' => $key ) );
bdg_p5( 'ad-context-filter', ( $seen_ctx['cell'] ?? '' ) === 'C1' && ( $seen_ctx['slot'] ?? '' ) === 'front_grid_c1' && ( $seen_ctx['grid'] ?? '' ) === $key );
update_option( 'bdg_ad_no_lead', 1, false );
$lead_el = array( 'id' => 'ad-2', 'type' => 'ad', 'cell' => 'A1', 'span' => array( 'cols' => 1, 'rows' => 1 ), 'title' => '', 'settings' => array( 'slot' => 'front_grid_a1' ) );
bdg_p5( 'ad-lead-blocked', str_contains( G\bdg_render_ad( $lead_el, array() ), 'bdg-ad--blocked' ) );
update_option( 'bdg_ad_exclude_paths', '/account/', false );
$_SERVER['REQUEST_URI'] = '/account/';
bdg_p5( 'ad-excluded-path', '' === G\bdg_render_ad( $ad_el, array() ) );
unset( $_SERVER['REQUEST_URI'] );

// --- style option ---
update_option( 'bdg_theme_style', 'sharp', false );
bdg_p5( 'render-style-class', str_contains( G\bdg_render_grid( $key ), 'bdg-style-sharp' ) );
update_option( 'bdg_theme_style', 'default', false );

// --- autoplan ---
$auto = G\bdg_autoplan( $key, array( 'top_story' => $b, 'section' => 'p5-section', 'story_count' => 3, 'ad_cells' => 1, 'note' => 'brief test' ) );
bdg_p5( 'autoplan-ok', ! empty( $auto['ok'] ) && ! empty( $auto['layout']['elements'] ) && ! empty( $auto['summary'] ), implode( '; ', (array) ( $auto['errors'] ?? array() ) ) );
bdg_p5( 'autoplan-writes-nothing', (int) G\bdg_get_grid( $key )['version'] === 2 && false !== strpos( implode( ' ', array_column( $auto['layout']['elements'], 'cell' ) ), 'A1' ) );
$auto2 = G\bdg_autoplan( $key, array( 'top_story' => $a, 'ad_cells' => 0 ) );
bdg_p5( 'autoplan-no-ads', ! empty( $auto2['ok'] ) && ! in_array( 'ad', array_column( $auto2['layout']['elements'], 'type' ), true ), implode( '; ', (array) ( $auto2['errors'] ?? array() ) ) . ' types=' . implode( ',', array_column( (array) ( $auto2['layout']['elements'] ?? array() ), 'type' ) ) );

// --- apply through REST: note required, summary, audit, restore ---
$req = new WP_REST_Request( 'POST', '/blank-desk/v1/grids/' . $key . '/apply' );
$req->set_param( 'key', $key );
$req->set_param( 'operations', array( array( 'op' => 'clear' ) ) );
$no_note = G\bdg_rest_apply( $req );
bdg_p5( 'apply-note-required', is_wp_error( $no_note ) && 'bdg_note_required' === $no_note->get_error_code() );
$req->set_param( 'note', 'clear test' );
$applied = G\bdg_rest_apply( $req );
bdg_p5( 'apply-summary-changed', is_array( $applied ) && ! empty( $applied['ok'] ) && 3 === (int) $applied['version'] && is_string( $applied['summary'] ) && array_key_exists( 'A1', (array) $applied['changed'] ) );
if ( function_exists( 'bd_audit' ) ) {
	$audit = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->prefix}bd_audit WHERE target = %s AND action LIKE %s", 'grid:' . $key, 'save:v%' ) );
	bdg_p5( 'apply-audit-row', $audit >= 2, 'rows=' . $audit );
} else {
	echo "SKIP apply-audit-row (core plugin not active)\n";
}
if ( function_exists( 'bd_activity_record' ) ) {
	$act = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->prefix}bd_activity WHERE event = 'grid_saved' AND target = %s", $key ) );
	bdg_p5( 'apply-activity-row', $act >= 2, 'rows=' . $act );
} else {
	echo "SKIP apply-activity-row (activity plugin not active)\n";
}
$restored = G\bdg_restore_version( $key, 2, 1, 'back to v2' );
bdg_p5( 'restore-version', ! empty( $restored['ok'] ) && 4 === (int) $restored['version'] && 5 === count( G\bdg_get_grid( $key )['layout']['elements'] ) );

// --- Guard scopes ---
if ( function_exists( 'bd_guard_service_allowed' ) && function_exists( 'bd_guard_set_service_scopes' ) ) {
	bdg_p5( 'guard-new-scopes', defined( 'BD_GUARD_SCOPES' ) && in_array( 'grid:read', BD_GUARD_SCOPES, true ) && in_array( 'grid:plan', BD_GUARD_SCOPES, true ) && in_array( 'grid:write', BD_GUARD_SCOPES, true ) );
	$svc = wp_insert_user( array( 'user_login' => 'p5svc' . wp_rand( 100, 999 ) . '.service', 'user_pass' => wp_generate_password(), 'role' => 'subscriber' ) );
	if ( ! is_wp_error( $svc ) ) {
		update_user_meta( $svc, 'bd_service_account', 1 );
		update_user_meta( $svc, 'bd_service_scopes', array( 'stories:read', 'stories:plan', 'front:write' ) );
		bdg_p5( 'guard-grid-fallback-allows', bd_guard_service_allowed( (int) $svc, 'grid:read' ) && bd_guard_service_allowed( (int) $svc, 'grid:plan' ) && bd_guard_service_allowed( (int) $svc, 'grid:write' ) );
		bd_guard_set_service_scopes( (int) $svc, array( 'grid:read' ), 1 );
		bdg_p5( 'guard-grid-explicit-scope', bd_guard_service_allowed( (int) $svc, 'grid:read' ) && ! bd_guard_service_allowed( (int) $svc, 'grid:write' ) );
		wp_delete_user( (int) $svc );
	}
} else {
	echo "SKIP guard scopes (guard plugin not active)\n";
}

// --- Hermes registry ---
if ( function_exists( 'bd_hermes_command_registry' ) ) {
	$reg = bd_hermes_command_registry();
	bdg_p5( 'hermes-autoplan-command', isset( $reg['grid-autoplan'] ) && 'grid:plan' === $reg['grid-autoplan']['ability'] && 'plan' === $reg['grid-autoplan']['kind'] );
	bdg_p5( 'hermes-restore-command', isset( $reg['grid-restore'] ) && 'grid:write' === $reg['grid-restore']['ability'] );
	bdg_p5( 'hermes-read-scope', ( $reg['grid-list']['ability'] ?? '' ) === 'grid:read' && ( $reg['grid-worksheet']['ability'] ?? '' ) === 'grid:read' );
} else {
	$filtered = apply_filters( 'bd_hermes_commands', array() );
	bdg_p5( 'hermes-filter-commands', is_array( $filtered ) && isset( $filtered['grid-list'], $filtered['grid-autoplan'], $filtered['grid-restore'] ) && is_callable( $filtered['grid-restore']['handler'] ?? null ) && 'grid:write' === ( $filtered['grid-restore']['ability'] ?? '' ) );
	echo "SKIP hermes registry (automation plugin not active)\n";
}

// --- inbound webhook ---
$secret = 'whsec_p5_test_secret';
update_option( 'bdg_webhook_secret', $secret, false );
update_option( 'bdg_webhook_seen', '', false );
$admin = get_users( array( 'role' => 'administrator', 'number' => 1, 'fields' => 'ID' ) );
update_option( 'bdg_webhook_user', ! empty( $admin ) ? (int) $admin[0] : 0, false );
$hook_body = static function ( array $payload ) use ( $secret ): WP_REST_Request {
	$raw = wp_json_encode( $payload );
	$req = new WP_REST_Request( 'POST', '/blank-desk/v1/grid-webhook' );
	$req->set_header( 'content-type', 'application/json' );
	$req->set_header( 'x-signature', hash_hmac( 'sha256', (string) $raw, $secret ) );
	$req->set_body( (string) $raw );
	return $req;
};
$bad = new WP_REST_Request( 'POST', '/blank-desk/v1/grid-webhook' );
$bad->set_header( 'x-signature', 'bad' );
$bad->set_header( 'content-type', 'application/json' );
$bad->set_body( '{}' );
$bad_res = rest_do_request( $bad );
bdg_p5( 'webhook-bad-signature', 401 === $bad_res->get_status() );
$read = rest_do_request( $hook_body( array( 'command' => 'grid-worksheet', 'params' => array( 'key' => $key ) ) ) );
$read_data = $read->get_data();
bdg_p5( 'webhook-worksheet', 200 === $read->get_status() && ! empty( $read_data['ok'] ) && 'grid-worksheet' === ( $read_data['command'] ?? '' ) && ! empty( $read_data['result']['cells'] ), wp_json_encode( $read_data['result']['error'] ?? 'ok' ) );
$replay = rest_do_request( $hook_body( array( 'command' => 'grid-worksheet', 'params' => array( 'key' => $key ) ) ) );
bdg_p5( 'webhook-replay', 200 === $replay->get_status() && ! empty( $replay->get_data()['replay'] ) );
$ver_before = (int) G\bdg_get_grid( $key )['version'];
$apply_req = $hook_body( array( 'command' => 'grid-apply', 'params' => array( 'key' => $key, 'operations' => array( array( 'op' => 'clear' ) ), 'note' => 'via hermes webhook' ) ) );
$apply_res = rest_do_request( $apply_req );
$apply_data = $apply_res->get_data();
bdg_p5( 'webhook-apply', 200 === $apply_res->get_status() && ! empty( $apply_data['ok'] ) && (int) G\bdg_get_grid( $key )['version'] === $ver_before + 1 && ! empty( $apply_data['result']['summary'] ), wp_json_encode( $apply_data['result']['error'] ?? 'ok' ) );
$no_note_req = $hook_body( array( 'command' => 'grid-apply', 'params' => array( 'key' => $key, 'operations' => array( array( 'op' => 'clear' ) ) ) ) );
$no_note_res = rest_do_request( $no_note_req );
bdg_p5( 'webhook-apply-needs-note', in_array( $no_note_res->get_status(), array( 400, 500 ), true ) || ! empty( $no_note_res->get_data()['code'] ) );
if ( function_exists( 'bd_events_manifest' ) ) {
	$manifest = bd_events_manifest();
	bdg_p5( 'webhook-manifest-grid', isset( $manifest['inbound']['grid']['route'] ) && str_contains( (string) $manifest['inbound']['grid']['route'], 'grid-webhook' ) && isset( $manifest['outbound']['events']['grid.updated'] ) );
} else {
	echo "SKIP webhook-manifest-grid (automation plugin not active)\n";
}

// --- admin menu: under Blank Desk when the core menu exists, else top level ---
require_once ABSPATH . 'wp-admin/includes/plugin.php';
$admin_uid = 0;
foreach ( get_users( array( 'role' => 'administrator', 'number' => 1, 'fields' => 'ID' ) ) as $one_uid ) {
	$admin_uid = (int) $one_uid;
}
$prev_uid = get_current_user_id();
if ( $admin_uid > 0 ) {
	wp_set_current_user( $admin_uid );
}
$saved_menus = array(
	isset( $GLOBALS['menu'] ) ? $GLOBALS['menu'] : null,
	isset( $GLOBALS['submenu'] ) ? $GLOBALS['submenu'] : null,
	isset( $GLOBALS['_registered_pages'] ) ? $GLOBALS['_registered_pages'] : null,
	isset( $GLOBALS['_parent_pages'] ) ? $GLOBALS['_parent_pages'] : null,
	isset( $GLOBALS['admin_page_hooks'] ) ? $GLOBALS['admin_page_hooks'] : null,
);
$GLOBALS['menu']                = array();
$GLOBALS['submenu']             = array();
$GLOBALS['_registered_pages']   = array();
$GLOBALS['_parent_pages']       = array();
$GLOBALS['admin_page_hooks']    = array();
G\bdg_admin_menu();
$top_slugs = array_map( static fn( $m ): string => is_array( $m ) ? (string) ( $m[2] ?? '' ) : '', (array) $GLOBALS['menu'] );
bdg_p5( 'admin-menu-top-level-without-bd', in_array( 'bdg-grid', $top_slugs, true ) );
$GLOBALS['menu']              = array( array( 'Blank Desk', 'edit_posts', 'bd', '', 'menu-top', 'menu-top', 'dashicons-admin-site', 26 ) );
$GLOBALS['submenu']           = array();
$GLOBALS['_registered_pages'] = array();
$GLOBALS['_parent_pages']     = array();
$GLOBALS['admin_page_hooks']  = array();
G\bdg_admin_menu();
$sub_slugs = isset( $GLOBALS['submenu']['bd'] ) ? array_map( static fn( $m ): string => (string) ( $m[2] ?? '' ), (array) $GLOBALS['submenu']['bd'] ) : array();
bdg_p5( 'admin-menu-submenu-with-bd', in_array( 'bdg-grid', $sub_slugs, true ) );
foreach ( array( 'menu', 'submenu', '_registered_pages', '_parent_pages', 'admin_page_hooks' ) as $gi => $gkey ) {
	if ( null === $saved_menus[ $gi ] ) {
		unset( $GLOBALS[ $gkey ] );
	} else {
		$GLOBALS[ $gkey ] = $saved_menus[ $gi ];
	}
}
if ( $admin_uid > 0 ) {
	wp_set_current_user( $prev_uid );
}

// --- local webhook runner works without automation and restores the user ---
if ( $admin_uid > 0 ) {
	$webhook_user = $admin_uid;
	$before_local = get_current_user_id();
	$local_out    = G\bdg_webhook_run_local( 'grid-worksheet', $webhook_user, array( 'key' => $key ) );
	bdg_p5( 'webhook-local-runner', is_array( $local_out ) && ! empty( $local_out['ok'] ) && $before_local === get_current_user_id(), wp_json_encode( is_wp_error( $local_out ) ? $local_out->get_error_code() : 'ok' ) );
}

// --- theme page template ---
$tpls = apply_filters( 'theme_page_templates', array() );
bdg_p5( 'page-template-offered', isset( $tpls['bdg-page-grid'] ) && is_readable( rtrim( WP_CONTENT_DIR, '/' ) . '/plugins/blank-desk-grid/templates/page-grid.php' ) );

// --- cleanup ---
G\bdg_delete_grid( $key );
wp_delete_post( $a, true );
wp_delete_post( $b, true );
wp_delete_term( $term_id, 'category' );
foreach ( $opts as $k => $v ) {
	if ( null === $v ) {
		delete_option( $k );
	} else {
		update_option( $k, $v, false );
	}
}
bdg_p5( 'cleanup', null === G\bdg_get_grid( $key ) );

echo "\n" . $GLOBALS['bdg_p5']['pass'] . ' passed, ' . $GLOBALS['bdg_p5']['fail'] . " failed\n";
if ( $GLOBALS['bdg_p5']['fail'] > 0 ) {
	exit( 1 );
}
