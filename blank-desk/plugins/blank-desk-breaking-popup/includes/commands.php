<?php
/**
 * Hermes / MCP commands for Breaking Popup.
 * The registry wrapper handles permission, schema, dry_run and audit.
 */
declare(strict_types=1);
defined('ABSPATH')||exit;

use EclecticEdition\BlankDesk\BreakingPopup\Model;

add_action('plugins_loaded', 'bd_popup_register_commands', 20);

function bd_popup_register_commands(): void {
    if (!function_exists('bd_hermes_register_command')) return;

    bd_hermes_register_command('list-popup-queue', [
        'description' => 'List popup requests by desk, language, tier and state. Use pending_only or history_only for the queue and history views.',
        'ability' => 'popup:read', 'kind' => 'read', 'maps_to' => 'popup',
        'schema' => ['type' => 'object', 'properties' => [
            'popup_id' => ['type' => 'integer', 'minimum' => 1],
            'story_id' => ['type' => 'integer', 'minimum' => 1],
            'desk' => ['type' => 'string'],
            'language' => ['type' => 'string'],
            'tier' => ['type' => 'string', 'enum' => array_keys(Model::tiers())],
            'state' => ['type' => 'string', 'enum' => array_keys(Model::states())],
            'pending_only' => ['type' => 'boolean'],
            'history_only' => ['type' => 'boolean'],
            'active_only' => ['type' => 'boolean'],
            'days' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 365],
            'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 200],
            'dry_run' => ['type' => 'boolean'],
        ]],
        'handler' => function (array $args, int $uid): array|WP_Error {
            $listArgs = $args;
            if (isset($args['popup_id'])) $listArgs['id'] = (int)$args['popup_id'];
            unset($listArgs['popup_id'], $listArgs['dry_run']);
            $list = bd_popup_list($listArgs);
            return ['ok' => true, 'count' => count($list), 'popups' => $list];
        },
    ]);

    bd_hermes_register_command('request-popup', [
        'description' => 'Request a breaking popup for one published story. The request enters the editor approval queue, or is approved at once for a level A breaking request when the desk rule allows it.',
        'ability' => 'popup:write', 'kind' => 'write', 'maps_to' => 'popup',
        'schema' => ['type' => 'object', 'required' => ['story_id'], 'properties' => [
            'story_id' => ['type' => 'integer', 'minimum' => 1],
            'desk' => ['type' => 'string'],
            'language' => ['type' => 'string'],
            'tier' => ['type' => 'string', 'enum' => array_keys(Model::tiers())],
            'expires_at' => ['type' => 'string'],
            'role_key' => ['type' => 'string'],
            'role_level' => ['type' => 'string', 'enum' => ['A', 'B', 'C']],
            'note' => ['type' => 'string'],
            'dry_run' => ['type' => 'boolean'],
        ]],
        'handler' => function (array $args, int $uid): array|WP_Error {
            $storyId = (int)($args['story_id'] ?? 0);
            $input = $args;
            unset($input['story_id'], $input['dry_run']);
            $out = bd_popup_request($storyId, $input, $uid, 'command');
            if (is_wp_error($out)) return $out;
            return ['ok' => true, 'story_id' => $storyId, 'popup' => $out];
        },
    ]);

    bd_hermes_register_command('cancel-popup', [
        'description' => 'Cancel one pending or approved popup request by popup_id, or the active request for story_id.',
        'ability' => 'popup:write', 'kind' => 'write', 'maps_to' => 'popup',
        'schema' => ['type' => 'object', 'properties' => [
            'popup_id' => ['type' => 'integer', 'minimum' => 1],
            'story_id' => ['type' => 'integer', 'minimum' => 1],
            'note' => ['type' => 'string'],
            'dry_run' => ['type' => 'boolean'],
        ]],
        'handler' => function (array $args, int $uid): array|WP_Error {
            $note = (string)($args['note'] ?? '');
            if (!empty($args['popup_id'])) {
                $out = bd_popup_cancel((int)$args['popup_id'], $uid, $note);
            } elseif (!empty($args['story_id'])) {
                $out = bd_popup_cancel_for_story((int)$args['story_id'], $uid, $note);
            } else {
                return new WP_Error('bd_popup_bad_request', 'popup_id or story_id is required', ['status' => 400]);
            }
            if (is_wp_error($out)) return $out;
            return ['ok' => true, 'popup' => $out];
        },
    ]);

    bd_hermes_register_command('get-popup-settings', [
        'description' => 'Read the global popup rules and the effective rules for one desk, if given.',
        'ability' => 'popup:read', 'kind' => 'read', 'maps_to' => 'popup',
        'schema' => ['type' => 'object', 'properties' => [
            'desk' => ['type' => 'string'],
            'dry_run' => ['type' => 'boolean'],
        ]],
        'handler' => function (array $args, int $uid): array|WP_Error {
            $payload = bd_popup_settings_payload((string)($args['desk'] ?? ''));
            return array_merge(['ok' => true], $payload);
        },
    ]);

    bd_hermes_register_command('save-popup-settings', [
        'description' => 'Save popup rules for one desk, or the global defaults when desk is empty. Partial input keeps the other settings.',
        'ability' => 'popup:write', 'kind' => 'write', 'maps_to' => 'popup',
        'schema' => ['type' => 'object', 'properties' => [
            'desk' => ['type' => 'string'],
            'enabled' => ['type' => 'boolean'],
            'min_tier' => ['type' => 'string', 'enum' => array_keys(Model::tiers())],
            'cooldown_minutes' => ['type' => 'integer', 'minimum' => 0, 'maximum' => 1440],
            'quiet_start' => ['type' => 'string'],
            'quiet_end' => ['type' => 'string'],
            'expiry_minutes' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 43200],
            'max_per_session' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 50],
            'auto_approve_level_a_breaking' => ['type' => 'boolean'],
            'allow_level_a_auto_approve' => ['type' => 'boolean'],
            'dry_run' => ['type' => 'boolean'],
        ]],
        'handler' => function (array $args, int $uid): array|WP_Error {
            $desk = (string)($args['desk'] ?? '');
            $input = $args;
            unset($input['desk'], $input['dry_run']);
            $out = bd_popup_save_settings($desk, $input, $uid, 'command');
            if (is_wp_error($out)) return $out;
            return ['ok' => true, 'desk' => sanitize_key($desk), 'settings' => $out];
        },
    ]);

    bd_hermes_register_command('preview-popup', [
        'description' => 'Build a preview of the popup card for one story without creating a queue request. Returns the fields and escaped HTML.',
        'ability' => 'popup:read', 'kind' => 'read', 'maps_to' => 'popup',
        'schema' => ['type' => 'object', 'required' => ['story_id'], 'properties' => [
            'story_id' => ['type' => 'integer', 'minimum' => 1],
            'desk' => ['type' => 'string'],
            'language' => ['type' => 'string'],
            'tier' => ['type' => 'string', 'enum' => array_keys(Model::tiers())],
            'dry_run' => ['type' => 'boolean'],
        ]],
        'handler' => function (array $args, int $uid): array|WP_Error {
            $storyId = (int)($args['story_id'] ?? 0);
            $out = bd_popup_preview_payload($storyId, $args);
            if (is_wp_error($out)) return $out;
            return $out;
        },
    ]);
}
