<?php
/**
 * Plugin Name: Blank Desk Consent
 * Description: Cookie and consent management. Functional, statistics, ads and third-party media categories with script gating, so ad and media scripts load only after consent. A banner alone is not the product: scripts stay out until the choice is saved.
 * Version: 1.0.1
 * Requires at least: 6.5
 * Requires PHP: 8.2
 * Author: Eclectic Edition
 * License: GPL-2.0-or-later
 * Text Domain: blank-desk-consent
 */
declare(strict_types=1);
defined('ABSPATH')||exit;

define('BD_CONSENT_VERSION','1.0.1');

require_once __DIR__.'/includes/choice.php';
require_once __DIR__.'/includes/banner.php';
require_once __DIR__.'/includes/gate.php';
require_once __DIR__.'/includes/admin.php';

add_action('plugins_loaded','bd_consent_install',6);
register_activation_hook(__FILE__,'bd_consent_install');

// Hermes / MCP commands for consent settings and retention purge.
add_action('plugins_loaded', function (): void {
    if (!function_exists('bd_hermes_register_command')) return;
    bd_hermes_register_command('consent-settings-save', [
        'description' => 'Save consent banner and category text settings.',
        'ability' => 'consent:write', 'kind' => 'write', 'maps_to' => 'consent',
        'schema' => ['type' => 'object', 'properties' => [
            'banner_title' => ['type' => 'string'],
            'banner_text' => ['type' => 'string'],
            'accept_all' => ['type' => 'string'],
            'reject_all' => ['type' => 'string'],
            'customize' => ['type' => 'string'],
            'save' => ['type' => 'string'],
            'text_statistics' => ['type' => 'string'],
            'text_ads' => ['type' => 'string'],
            'text_media' => ['type' => 'string'],
            'dry_run' => ['type' => 'boolean'],
        ]],
        'handler' => function (array $args, int $uid): array {
            bd_consent_save_settings($args);
            return ['ok' => true, 'settings' => bd_consent_settings()];
        },
    ]);
    bd_hermes_register_command('consent-purge', [
        'description' => 'Delete consent log rows older than the retention window. Safe mode: pass confirm=true.',
        'ability' => 'consent:write', 'kind' => 'destructive', 'maps_to' => 'consent',
        'schema' => ['type' => 'object', 'properties' => [
            'today' => ['type' => 'string', 'description' => 'YYYY-MM-DD date used as today. Empty means today.'],
            'confirm' => ['type' => 'boolean'],
            'dry_run' => ['type' => 'boolean'],
        ]],
        'handler' => function (array $args, int $uid): array {
            $today = trim((string)($args['today'] ?? ''));
            $deleted = bd_consent_purge_old($today !== '' ? $today : null);
            return ['ok' => true, 'deleted' => $deleted];
        },
    ]);
}, 20);
