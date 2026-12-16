<?php
/**
 * Public reader-event route for the Breaking Popup.
 * The browser reports popup.shown and popup.dismissed so signed webhook
 * events and the History screen can show both. No reader data is stored.
 */
declare(strict_types=1);
defined('ABSPATH')||exit;

add_action('rest_api_init', 'bd_popup_register_routes');

function bd_popup_register_routes(): void {
    register_rest_route('blank-desk/v1', '/breaking-popup/event', [
        'methods' => 'POST',
        'permission_callback' => '__return_true',
        'args' => [
            'popup_id' => ['type' => 'integer', 'required' => true, 'minimum' => 1],
            'story_id' => ['type' => 'integer', 'required' => true, 'minimum' => 1],
            'event' => ['type' => 'string', 'required' => true, 'enum' => ['shown', 'dismissed']],
        ],
        'callback' => function (WP_REST_Request $request): array|WP_Error {
            $popupId = (int)$request->get_param('popup_id');
            $storyId = (int)$request->get_param('story_id');
            $event = strtolower(trim((string)$request->get_param('event')));
            $out = bd_popup_record_event($popupId, $storyId, $event);
            if (is_wp_error($out)) return $out;
            return [
                'ok' => true,
                'event' => $event,
                'popup_id' => $popupId,
                'story_id' => $storyId,
                'state' => (string)($out['state'] ?? 'approved'),
                'shown_at' => $out['shown_at'] ?? null,
                'dismissed_at' => $out['dismissed_at'] ?? null,
            ];
        },
    ]);
}
