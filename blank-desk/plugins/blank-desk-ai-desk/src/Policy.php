<?php
// Pure AI Desk policy model. No WordPress dependency. Tested by tests/run.php.
declare(strict_types=1);
namespace EclecticEdition\BlankDesk\AiDesk;

final class Policy {
    public const VERSION = '1.0.0';
    public const LEVELS = ['A','B','C'];
    public const DEFAULT_DANGEROUS = [
        'publish','schedule','delete','trash','apply-correction','execute-plan',
        'restore-layout-version','run-migration','trigger-backup','consent-purge',
        'set-plugin-state',
    ];

    /** @return list<string> */
    public static function levels(): array {
        return self::LEVELS;
    }

    public static function validLevel(string $level): bool {
        return in_array(strtoupper(trim($level)),self::LEVELS,true);
    }

    /** Normalise a command allowlist from a list or a comma/newline string. */
    public static function normalizeCommands($value): array {
        if (is_string($value)) {
            $parts = preg_split('/[\s,]+/', $value) ?: [];
        } elseif (is_array($value)) {
            $parts = $value;
        } else {
            return [];
        }
        $out = [];
        foreach ($parts as $part) {
            if (is_array($part) || is_object($part)) continue;
            $cmd = strtolower(trim((string)$part));
            if ($cmd === '') continue;
            if ($cmd === '*') { $out[] = '*'; continue; }
            if (preg_match('/^[a-z][a-z0-9_-]*$/', $cmd) !== 1) continue;
            $out[] = $cmd;
            if (count($out) >= 200) break;
        }
        return array_values(array_unique($out));
    }

    /** Does the command name match a dangerous pattern or is it a publish command? */
    public static function matchesAny(string $command, array $patterns): bool {
        $command = strtolower(trim($command));
        if ($command === '') return false;
        foreach ($patterns as $pattern) {
            $p = strtolower(trim((string)$pattern));
            if ($p === '') continue;
            if ($p === '*') return true;
            if (str_contains($command, $p)) return true;
        }
        return false;
    }

    public static function isDangerous(string $command, array $patterns = [], bool $destructive = false): bool {
        if ($destructive) return true;
        $list = $patterns === [] ? self::DEFAULT_DANGEROUS : $patterns;
        return self::matchesAny($command, $list);
    }

    public static function isPublishCommand(string $command): bool {
        return self::matchesAny($command, ['publish','schedule']);
    }

    /**
     * Evaluate one job against a role, an optional skill and the site rules.
     *
     * Context keys:
     *   dangerous_patterns, destructive, today_jobs, site_policy_version,
     *   skill_requested, skill_missing, skill_version, is_publish
     *
     * @return array{allowed:bool,requires_approval:bool,reasons:list<string>,dangerous:bool,level:string}
     */
    public static function evaluate(array $role, ?array $skill, string $command, array $payload, array $context = []): array {
        $reasons = [];
        $roleKey = strtolower(trim((string)($role['role_key'] ?? '')));
        $level = strtoupper(trim((string)($role['level'] ?? '')));
        if ($roleKey === '' || $role === []) {
            $reasons[] = 'role_not_found';
        } else {
            if (empty($role['active'])) $reasons[] = 'role_inactive';
            if (!self::validLevel($level)) $reasons[] = 'invalid_level';
            $allowed = self::normalizeCommands($role['allowed_commands'] ?? []);
            if ($allowed !== [] && !in_array('*', $allowed, true) && !in_array(strtolower(trim($command)), $allowed, true)) {
                $reasons[] = 'command_not_allowed';
            }
        }
        $command = strtolower(trim($command));
        if ($command === '' || preg_match('/^[a-z][a-z0-9_-]*$/', $command) !== 1) {
            $reasons[] = 'invalid_command';
        }

        $skillRequested = is_array($skill) || !empty($context['skill_requested']) || !empty($context['skill_missing']);
        if ($skillRequested) {
            if (!is_array($skill)) {
                $reasons[] = 'skill_not_found';
            } else {
                if (empty($skill['active'])) $reasons[] = 'skill_inactive';
                $skillRole = strtolower(trim((string)($skill['role_key'] ?? '')));
                if ($skillRole !== '' && $roleKey !== '' && $skillRole !== $roleKey) $reasons[] = 'skill_role_mismatch';
                $skillAllowed = self::normalizeCommands($skill['allowed_commands'] ?? []);
                if ($skillAllowed !== [] && !in_array('*', $skillAllowed, true) && !in_array($command, $skillAllowed, true)) {
                    $reasons[] = 'skill_command_not_allowed';
                }
                $skillVersion = trim((string)($skill['prompt_version'] ?? ''));
                $jobVersion = trim((string)($context['skill_version'] ?? ''));
                if ($skillVersion !== '' && $jobVersion !== '' && $skillVersion !== $jobVersion) {
                    $reasons[] = 'skill_version_mismatch';
                }
            }
        }

        $rolePolicy = trim((string)($role['policy_version'] ?? ''));
        $sitePolicy = trim((string)($context['site_policy_version'] ?? ''));
        if ($rolePolicy !== '' && $sitePolicy !== '' && $rolePolicy !== $sitePolicy) {
            $reasons[] = 'stale_policy';
        }

        $limits = is_array($role['limits'] ?? null) ? $role['limits'] : [];
        $max = (int)($limits['max_stories_per_day'] ?? 0);
        if ($max > 0 && (int)($context['today_jobs'] ?? 0) >= $max) $reasons[] = 'daily_limit';

        $languages = array_values(array_filter(array_map(fn($v) => strtolower(trim((string)$v)), is_array($limits['languages'] ?? null) ? $limits['languages'] : [])));
        $payloadLang = strtolower(trim((string)($payload['language'] ?? '')));
        if ($languages !== [] && $payloadLang !== '' && !in_array($payloadLang, $languages, true)) {
            $reasons[] = 'language_not_allowed';
        }

        if (!empty($limits['dry_run_only'])) {
            $dry = !empty($payload['dry_run']) && filter_var($payload['dry_run'], FILTER_VALIDATE_BOOLEAN);
            if (!$dry) $reasons[] = 'dry_run_only';
        }

        $patterns = is_array($context['dangerous_patterns'] ?? null) ? $context['dangerous_patterns'] : [];
        $dangerous = self::isDangerous($command, $patterns, !empty($context['destructive']));
        $isPublish = self::isPublishCommand($command) || !empty($context['is_publish']);
        if (!empty($limits['publish_forbidden']) && $isPublish) $reasons[] = 'publish_forbidden';

        $requiresApproval = $dangerous || in_array($level, ['B','C'], true);
        $reasons = array_values(array_unique($reasons));
        return [
            'allowed' => $reasons === [],
            'requires_approval' => $requiresApproval,
            'reasons' => $reasons,
            'dangerous' => $dangerous,
            'level' => $level,
        ];
    }
}
