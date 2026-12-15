<?php
declare(strict_types=1);
/**
 * H2 handlers for the get-editions and save-editions commands only.
 *
 * These map to the same service/code the admin screen already uses, not to
 * new admin screens.
 */

if (!function_exists('bd_rest_get_editions')) {
    /**
     * Read command for the edition registry.
     *
     * Uses bd_editions_opt() so the read command stays on the same path the
     * admin screens use. Returns the edition codes and labels.
     */
    function bd_rest_get_editions(WP_REST_Request $r): array {
        $eds = bd_editions_opt();

        if (!is_array($eds) || empty($eds)) {
            return ['editions' => [], 'count' => 0];
        }

        $out = [];
        foreach ($eds as $e) {
            $code = (string)($e['code'] ?? '');
            if ($code === '') {
                continue;
            }
            $out[$code] = [
                'code'    => $code,
                'segment' => (string)($e['segment'] ?? ''),
                'labels'  => is_array($e['labels'] ?? null) ? $e['labels'] : [],
                'languages' => is_array($e['languages'] ?? null) ? $e['languages'] : [],
                'country' => (string)($e['country'] ?? ''),
                'city'    => (string)($e['city'] ?? ''),
                'roster'  => (string)($e['roster'] ?? ''),
            ];
        }

        return [
            'editions' => array_values($out),
            'count'    => count($out),
        ];
    }
}

if (!function_exists('bd_rest_save_editions')) {
    /**
     * Write command for the edition registry.
     *
     * Body: { "editions": [ { "code", "segment", "labels", "languages" }, ... ] }.
     * The list is passed straight to bd_save_editions(): an integer-keyed list
     * already uses each row's "code", so the command keeps the same rules,
     * same audit row, and same capability check as the admin screen.
     */
    function bd_rest_save_editions(WP_REST_Request $r): array|WP_Error {
        $d = $r->get_json_params();
        if (!is_array($d)) {
            return new WP_Error(
                'bd_invalid_body',
                'Request body must be JSON.',
                ['status' => 400]
            );
        }

        if (!isset($d['editions']) || !is_array($d['editions'])) {
            return new WP_Error(
                'bd_missing_editions',
                'Payload must include "editions" as a list of edition objects.',
                ['status' => 400]
            );
        }
        if (!array_is_list($d['editions'])) {
            return new WP_Error(
                'bd_bad_editions',
                'Payload "editions" must be a list of edition objects.',
                ['status' => 400]
            );
        }

        $uid = bd_rest_actor();
        if (!is_int($uid) || $uid < 1) {
            return new WP_Error(
                'bd_no_readable_user',
                'No readable user for this command.',
                ['status' => 403]
            );
        }
        if (!bd_can($uid, 'global', 'manage_any')) {
            return new WP_Error(
                'bd_denied',
                'Only a network administrator may change the edition registry.',
                ['status' => 403]
            );
        }

        $out = bd_save_editions($d['editions'], $uid);
        if (isset($out['error'])) {
            $error = (string) $out['error'];
            return new WP_Error(
                'bd_' . $error,
                $error,
                ['status' => $error === 'denied' ? 403 : 400]
            );
        }

        return [
            'ok'      => true,
            'editions' => array_values($out['editions'] ?? []),
            'saved'   => true,
        ];
    }
}
