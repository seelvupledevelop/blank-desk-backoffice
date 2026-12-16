<?php
/**
 * Hermes AI commands, added through the automation registry filter.
 *
 * The plugin boots without the automation plugin. When automation is active,
 * these commands appear in the catalog, in the MCP server, in /ai/{command}
 * and through the signed grid webhook.
 *
 * Abilities use the grid scopes (grid:read, grid:plan, grid:write). Guard maps
 * them to the older scopes (stories:read, stories:plan, front:write) when the
 * new scope is not listed, so existing Hermes identities keep working.
 *
 * @package BlankDesk\Grid
 */

declare( strict_types = 1 );

namespace BlankDesk\Grid;

defined( 'ABSPATH' ) || exit;

add_action( 'plugins_loaded', __NAMESPACE__ . '\\bdg_hermes_register', 1 );

/**
 * Command definitions for the grid feature. Each entry maps to a grid REST
 * handler; when automation is active the shared bd_hermes_register_command()
 * wrapper supplies permission, schema, dry_run and audit checks.
 *
 * @return array<string, array<string, mixed>>
 */
function bdg_hermes_command_defs(): array {
	$object = array(
		'type'                 => 'object',
		'additionalProperties' => true,
	);
	return array(
		'grid-list' => array(
			'description' => 'List the page grids of the site: key, title, surface, version and last update.',
			'ability'     => 'grid:read',
			'kind'        => 'read',
			'maps_to'     => 'grid',
			'handler'     => __NAMESPACE__ . '\\bdg_rest_list',
			'schema'      => array(
				'type'       => 'object',
				'properties' => array( 'dry_run' => array( 'type' => 'boolean' ) ),
			),
		),
		'grid-worksheet' => array(
			'description' => 'Read one page as a grid worksheet: cells A1 to F4, elements, types, sections, recent stories with pin marks, ad cells. Writes nothing.',
			'ability'     => 'grid:read',
			'kind'        => 'read',
			'maps_to'     => 'grid',
			'handler'     => __NAMESPACE__ . '\\bdg_rest_worksheet',
			'schema'      => array(
				'type'       => 'object',
				'required'   => array( 'key' ),
				'properties' => array(
					'key'     => array( 'type' => 'string' ),
					'dry_run' => array( 'type' => 'boolean' ),
				),
			),
		),
		'grid-plan' => array(
			'description' => 'Plan a grid change (pin articles or a section, carousels, lists, widgets, move, resize, remove). Checks cells and overlaps and returns the new layout. Writes nothing.',
			'ability'     => 'grid:plan',
			'kind'        => 'plan',
			'maps_to'     => 'grid',
			'handler'     => __NAMESPACE__ . '\\bdg_rest_plan',
			'schema'      => array(
				'type'       => 'object',
				'required'   => array( 'key', 'operations' ),
				'properties' => array(
					'key'        => array( 'type' => 'string' ),
					'operations' => array( 'type' => 'array' ),
					'note'       => array( 'type' => 'string' ),
					'dry_run'    => array( 'type' => 'boolean' ),
				),
			),
		),
		'grid-autoplan' => array(
			'description' => 'Plan the front page from a short brief: top_story, section, story_count, ad_cells. Uses the story catalog and returns pin, carousel, list, heading and ad operations. Writes nothing.',
			'ability'     => 'grid:plan',
			'kind'        => 'plan',
			'maps_to'     => 'grid',
			'handler'     => __NAMESPACE__ . '\\bdg_rest_autoplan',
			'schema'      => array(
				'type'       => 'object',
				'required'   => array( 'key' ),
				'properties' => array(
					'key'         => array( 'type' => 'string' ),
					'top_story'   => array( 'type' => 'integer' ),
					'section'     => array( 'type' => 'string' ),
					'story_count' => array( 'type' => 'integer', 'minimum' => 2, 'maximum' => 10 ),
					'ad_cells'    => array( 'type' => 'integer', 'minimum' => 0, 'maximum' => 4 ),
					'note'        => array( 'type' => 'string' ),
					'dry_run'     => array( 'type' => 'boolean' ),
				),
			),
		),
		'grid-apply' => array(
			'description' => 'Apply grid changes: pin articles, create carousels, place widgets, move, resize or remove elements. Needs a note and saves a new version. With draft=true it only plans and writes nothing.',
			'ability'     => 'grid:write',
			'kind'        => 'write',
			'maps_to'     => 'grid',
			'handler'     => __NAMESPACE__ . '\\bdg_rest_apply',
			'schema'      => array(
				'type'       => 'object',
				'required'   => array( 'key' ),
				'properties' => array(
					'key'        => array( 'type' => 'string' ),
					'operations' => array( 'type' => 'array' ),
					'layout'     => $object,
					'note'       => array( 'type' => 'string' ),
					'draft'      => array( 'type' => 'boolean' ),
					'dry_run'    => array( 'type' => 'boolean' ),
				),
			),
		),
		'grid-create' => array(
			'description' => 'Create an empty page grid with a key and title.',
			'ability'     => 'grid:write',
			'kind'        => 'write',
			'maps_to'     => 'grid',
			'handler'     => __NAMESPACE__ . '\\bdg_rest_create',
			'schema'      => array(
				'type'       => 'object',
				'required'   => array( 'key' ),
				'properties' => array(
					'key'     => array( 'type' => 'string' ),
					'title'   => array( 'type' => 'string' ),
					'surface' => array( 'type' => 'string', 'enum' => array( 'page', 'front', 'section', 'archive' ) ),
					'ref_id'  => array( 'type' => 'integer' ),
					'dry_run' => array( 'type' => 'boolean' ),
				),
			),
		),
		'grid-restore' => array(
			'description' => 'Restore one saved version of a grid as a new version (roll back in one call).',
			'ability'     => 'grid:write',
			'kind'        => 'write',
			'maps_to'     => 'grid',
			'handler'     => __NAMESPACE__ . '\\bdg_rest_restore',
			'schema'      => array(
				'type'       => 'object',
				'required'   => array( 'key', 'version' ),
				'properties' => array(
					'key'     => array( 'type' => 'string' ),
					'version' => array( 'type' => 'integer', 'minimum' => 1 ),
					'note'    => array( 'type' => 'string' ),
					'dry_run' => array( 'type' => 'boolean' ),
				),
			),
		),
	);
}

/**
 * Register the grid commands. Use the shared automation helper when automation
 * is active, else expose the same definitions through the registry filter so
 * the plugin still boots alone.
 */
function bdg_hermes_register(): void {
	if ( function_exists( 'bd_hermes_register_command' ) ) {
		foreach ( bdg_hermes_command_defs() as $name => $def ) {
			$callback = $def['handler'];
			$adapter  = static function ( array $params, int $uid ) use ( $callback ) {
				$req = new \WP_REST_Request( 'POST', '/blank-desk/v1/grids' );
				foreach ( $params as $key => $value ) {
					$req->set_param( $key, $value );
				}
				$prev = get_current_user_id();
				if ( $uid > 0 && $prev !== $uid ) {
					wp_set_current_user( $uid );
				}
				try {
					return $callback( $req );
				} finally {
					if ( $uid > 0 && $prev !== $uid ) {
						wp_set_current_user( $prev );
					}
				}
			};
			bd_hermes_register_command(
				$name,
				array(
					'description' => $def['description'],
					'ability'     => $def['ability'],
					'kind'        => $def['kind'],
					'maps_to'     => $def['maps_to'],
					'schema'      => $def['schema'],
					'handler'     => $adapter,
				)
			);
		}
		return;
	}
	add_filter( 'bd_hermes_commands', __NAMESPACE__ . '\\bdg_hermes_commands', 20, 1 );
}

/**
 * Add the grid commands to the Hermes command registry when automation is absent.
 *
 * @param mixed $map Command map.
 * @return array<string, mixed>
 */
function bdg_hermes_commands( $map ): array {
	if ( ! is_array( $map ) ) {
		$map = array();
	}
	foreach ( bdg_hermes_command_defs() as $name => $def ) {
		$map[ $name ] = array(
			'description' => $def['description'],
			'ability'     => $def['ability'],
			'kind'        => $def['kind'],
			'maps_to'     => $def['maps_to'],
			'handler'     => $def['handler'],
			'schema'      => $def['schema'],
		);
	}
	return $map;
}
