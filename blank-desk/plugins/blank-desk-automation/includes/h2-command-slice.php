<?php
declare(strict_types=1);
/**
 * H2 command command map helper.
 *
 * Read/list command target functions live in the plugins listed in the
 * brainstorm H2 coverage table. H2 adds command map entries for those
 * target functions for one plugin at a time. This file is a temporary,
 * one-turn helper for the next open slice only.
 */

if (!function_exists('bd_h2_command_slice')) {
    /**
     * Return the next target slice Hands-on build needs right now.
     *
     * For this H2 slice:
     * - blank-desk-core: get-editions is read-only against the option bd_editions.
     * - blank-desk-editorial: save-editions is the write command.
     *
     * All other H2 target functions are intentionally not started.
     *
     * This is a command map slice only; the handlers themselves are already
     * present as real service functions in the plugins.
     */
    function bd_h2_command_slice(): array {
        return [
            // read-only command: the registry already supports editions via
            // bd_routes(), but H2 needs a named read command against the
            // command registry, not only the admin shell.
            'get-editions' => [
                'description' => 'List the edition registry as a named read command.',
                'ability'    => 'editions:read',
                'kind'       => 'read',
                'maps_to'    => 'editions',
                'handler'    => 'bd_rest_get_editions',
                'schema'     => ['type' => 'object'],
            ],
            // write command: saves edition registry via the existing editorial
            // service, with the same validation the admin screen already uses.
            'save-editions' => [
                'description' => 'Save the edition registry from a command payload.',
                'ability'    => 'editions:save',
                'kind'       => 'write',
                'maps_to'    => 'editions',
                'handler'    => 'bd_rest_save_editions',
                'schema'     => [
                    'type'       => 'object',
                    'required'   => ['editions'],
                    'properties' => [
                        'editions' => [
                            'type'  => 'array',
                            'items' => [
                                'type'       => 'object',
                                'required'   => ['code','segment','labels','languages'],
                                'properties' => [
                                    'code'     => ['type' => 'string'],
                                    'segment'  => ['type' => 'string'],
                                    'labels'   => ['type' => 'object'],
                                    'languages' => ['type' => 'object'],
                                    'country'  => ['type' => 'string'],
                                    'city'     => ['type' => 'string'],
                                    'roster'   => ['type' => 'string'],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
        ];
    }
}
