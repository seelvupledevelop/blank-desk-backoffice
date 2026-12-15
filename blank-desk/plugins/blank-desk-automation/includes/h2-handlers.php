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
     * Maps directly to bd_save_editions() so the command has the same rules,
     * same audit row, and same capability check as the admin screen.
     *
     * Expected payload: { "editions": [ ... ] }.
     * The same-day/idempotent replay path uses the same ability gate as the
     * first call; denied maps to 403 because the admin screen denies unknown
     * users there.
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
                'Payload must include "editions" as an array.',
                ['status' => 400]
            );
        }

        $uid = bd_rest_actor();
        if (!is_int($uid) || $uid < 1) {
            return new WP_Error(
                'bd_denied',
                'No readable user for this command.',
                ['status' => 403]
            );
        }

        $out = bd_save_editions($d, $uid);
        if (isset($out['error'])) {
            return new WP_Error(
                'bd_' . $out['error'],
                $out['error'],
                ['status' => 403]
            );
        }

        return [
            'ok'        => true,
            'editions'  => array_values($out['editions'] ?? []),
            'saved'     => true,
        ];
    }
}
