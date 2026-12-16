<?php
/**
 * WordPress wrapper around the pure AI Desk policy model.
 */
declare(strict_types=1);
defined('ABSPATH')||exit;

use EclecticEdition\BlankDesk\AiDesk\Policy;

/** Jobs created today (UTC) for one role, not counting blocked or rejected jobs. */
function bd_ai_jobs_today_count(string $role_key): int {
    $role_key=sanitize_key($role_key);
    if($role_key==='') return 0;
    bd_ai_install();
    global $wpdb;
    $since=gmdate('Y-m-d 00:00:00');
    return (int)$wpdb->get_var($wpdb->prepare(
        'SELECT COUNT(*) FROM '.bd_ai_table('jobs')." WHERE role_key=%s AND created_at>=%s AND state NOT IN ('blocked','rejected')",
        $role_key,$since
    ));
}

/** Is the command marked destructive in the shared command registry? */
function bd_ai_command_destructive(string $command): bool {
    if(!function_exists('bd_hermes_command_registry')) return false;
    $reg=bd_hermes_command_registry();
    return isset($reg[$command]) && strtolower((string)($reg[$command]['kind']??''))==='destructive';
}

/**
 * Run the policy check for one job.
 *
 * @param array<string,mixed> $role
 * @param array<string,mixed>|null $skill
 * @param array<string,mixed> $payload
 * @param array<string,mixed> $extra skill_key, skill_missing, skill_version
 * @return array{allowed:bool,requires_approval:bool,reasons:list<string>,dangerous:bool,level:string}
 */
function bd_ai_policy_check(array $role, ?array $skill, string $command, array $payload, array $extra=[]): array {
    $settings=bd_ai_settings();
    $patterns=isset($settings['dangerous_commands'])&&is_array($settings['dangerous_commands'])
        ? array_values(array_filter(array_map('strval',$settings['dangerous_commands'])))
        : Policy::DEFAULT_DANGEROUS;
    $context=[
        'dangerous_patterns'=>$patterns,
        'destructive'=>bd_ai_command_destructive($command),
        'today_jobs'=>bd_ai_jobs_today_count((string)($role['role_key']??'')),
        'site_policy_version'=>(string)($settings['policy_version']??''),
        'skill_requested'=>!empty($extra['skill_key']),
        'skill_missing'=>!empty($extra['skill_missing']),
        'skill_version'=>(string)($extra['skill_version']??''),
        'is_publish'=>Policy::isPublishCommand($command),
    ];
    return Policy::evaluate($role,$skill,$command,$payload,$context);
}
