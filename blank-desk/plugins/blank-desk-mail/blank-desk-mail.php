<?php
/**
 * Plugin Name: Blank Desk Mail
 * Description: Transactional email delivery. Verification, password reset and account mail go through one stream with its own From address, its own log and its own queue. Newsletter mail stays with the newsletter plugin and uses the newsletter stream. Recommended delivery engine: FluentSMTP (free logs and failover). Works without it through WordPress wp_mail and PHPMailer SMTP settings.
 * Version: 1.0.0
 * Requires at least: 6.5
 * Requires PHP: 8.2
 * Author: Eclectic Edition
 * License: GPL-2.0-or-later
 * Text Domain: blank-desk-mail
 */
declare(strict_types=1);
defined('ABSPATH')||exit;

define('BD_MAIL_VERSION','1.0.0');

require_once __DIR__.'/includes/config.php';
require_once __DIR__.'/includes/log.php';
require_once __DIR__.'/includes/send.php';
require_once __DIR__.'/includes/admin.php';

add_action('plugins_loaded','bd_mail_install',6);
register_activation_hook(__FILE__,'bd_mail_install');

// Hermes / MCP command to queue one transactional email. Does not send during the command.
add_action('plugins_loaded', function (): void {
    if (!function_exists('bd_hermes_register_command')) return;
    bd_hermes_register_command('queue-transactional-mail', [
        'description' => 'Queue one transactional email job. The background worker sends it later. No real mail is sent by this command.',
        'ability' => 'mail:write', 'kind' => 'write', 'maps_to' => 'mail',
        'schema' => ['type' => 'object', 'required' => ['to', 'subject', 'text'], 'properties' => [
            'to' => ['type' => 'string'],
            'subject' => ['type' => 'string'],
            'text' => ['type' => 'string'],
            'html' => ['type' => 'string'],
            'kind' => ['type' => 'string'],
            'dry_run' => ['type' => 'boolean'],
        ]],
        'handler' => function (array $args, int $uid): array|WP_Error {
            $to = trim((string)($args['to'] ?? ''));
            $subject = trim((string)($args['subject'] ?? ''));
            $text = (string)($args['text'] ?? '');
            if (!is_email($to)) return new WP_Error('bd_mail_address', 'Invalid email address', ['status' => 400]);
            if ($subject === '' || $text === '') return new WP_Error('bd_mail_empty', 'Subject and text are required', ['status' => 400]);
            if (!function_exists('bd_queue_job')) return new WP_Error('bd_jobs_missing', 'Job queue is not active', ['status' => 501]);
            $kind = sanitize_key((string)($args['kind'] ?? 'manual')) ?: 'manual';
            $jobId = bd_queue_job('transactional_mail', $to, [
                'to' => $to, 'subject' => $subject, 'text' => $text,
                'html' => (string)($args['html'] ?? ''), 'kind' => $kind,
            ]);
            if ($jobId < 1) return new WP_Error('bd_queue_failed', 'Could not queue mail', ['status' => 500]);
            return ['ok' => true, 'job_id' => $jobId, 'queued' => true, 'kind' => $kind];
        },
    ]);
}, 20);
