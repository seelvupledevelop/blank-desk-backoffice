<?php
/**
 * Sync Blank Desk Hermes roles, limits, policy version and skills into WordPress AI Desk.
 *
 * Run with WP-CLI:
 *   wp eval-file /bd-scripts/sync-hermes-ai.php --allow-root
 *
 * Environment:
 *   BD_HERMES_DIR  path to the hermes folder (default: /bd-hermes if present)
 *
 * Never prints secrets. Safe to run again.
 */
defined('ABSPATH') || exit;

$hermesDir = (string)(getenv('BD_HERMES_DIR') ?: (is_dir('/bd-hermes') ? '/bd-hermes' : dirname(__DIR__).'/hermes'));
$mapFile = rtrim($hermesDir, '/').'/ai-desk-map.json';
$skillsRoot = rtrim($hermesDir, '/').'/skills';
$errors = [];
if (!function_exists('bd_ai_install') || !function_exists('bd_ai_role_save') || !function_exists('bd_ai_skill_save')) {
    fwrite(STDERR, "ERROR: blank-desk-ai-desk is not active\n");
    exit(1);
}
if (!is_file($mapFile)) {
    fwrite(STDERR, "ERROR: missing map $mapFile\n");
    exit(1);
}
$map = json_decode((string)file_get_contents($mapFile), true);
if (!is_array($map) || !is_array($map['roles'] ?? null) || !is_array($map['skills'] ?? null)) {
    fwrite(STDERR, "ERROR: invalid map $mapFile\n");
    exit(1);
}

bd_ai_install();

function bd_hermes_frontmatter(string $text): array {
    $out = ['name' => '', 'description' => '', 'version' => ''];
    $lines = preg_split('/\r?\n/', $text) ?: [];
    if (($lines[0] ?? '') !== '---') return $out;
    foreach (array_slice($lines, 1) as $line) {
        if (trim($line) === '---') break;
        if (preg_match('/^(name|description|version):\s*(.*)$/', $line, $m)) {
            $value = trim($m[2]);
            if (strlen($value) >= 2 && ($value[0] === '"' || $value[0] === "'") && $value[0] === substr($value, -1)) {
                $value = substr($value, 1, -1);
            }
            $out[$m[1]] = $value;
        }
    }
    return $out;
}

$policyVersion = substr(trim((string)($map['policy_version'] ?? '')), 0, 32);
$roleDefaults = is_array($map['role_defaults'] ?? null) ? $map['role_defaults'] : [];
$maxDefault = isset($roleDefaults['max_stories_per_day']) ? (int)$roleDefaults['max_stories_per_day'] : 0;

$registry = function_exists('bd_hermes_command_registry') ? bd_hermes_command_registry() : [];
$roleSaved = 0;
foreach ($map['roles'] as $key => $spec) {
    if (!is_array($spec)) { $errors[] = "$key: role entry is not an object"; continue; }
    $roleKey = strtolower(trim((string)$key));
    $allowed = is_array($spec['allowed_commands'] ?? null) ? array_values(array_map('strval', $spec['allowed_commands'])) : [];
    if ($allowed === []) { $errors[] = "$roleKey: allowed_commands is missing"; continue; }
    if (in_array('*', $allowed, true)) { $errors[] = "$roleKey: allowed_commands must not use *"; continue; }
    if ($registry !== []) {
        $missing = array_values(array_diff($allowed, array_map('strval', array_keys($registry))));
        if ($missing !== []) { $errors[] = "$roleKey: unknown commands ".implode(', ', $missing); continue; }
    }
    $data = [
        'role_key' => $roleKey,
        'label' => (string)($spec['label'] ?? ucwords(str_replace('-', ' ', $roleKey))),
        'level' => strtoupper((string)($spec['level'] ?? 'B')),
        'desk' => (string)($spec['desk'] ?? ''),
        'allowed_commands' => $allowed,
        'max_stories_per_day' => (int)($spec['max_stories_per_day'] ?? $maxDefault),
    ];
    if ($policyVersion !== '') $data['policy_version'] = $policyVersion;
    $saved = bd_ai_role_save($data);
    if (is_wp_error($saved)) { $errors[] = "$roleKey role: ".$saved->get_error_message(); continue; }
    $roleSaved++;
}

$skillSaved = 0;
foreach ($map['skills'] as $key => $spec) {
    if (!is_array($spec)) { $errors[] = "$key: skill entry is not an object"; continue; }
    if (($spec['sync'] ?? null) === false || ($spec['active'] ?? null) === false) continue;
    $skillKey = strtolower(trim((string)$key));
    $file = rtrim($skillsRoot, '/').'/'.$skillKey.'/SKILL.md';
    if (!is_file($file)) { $errors[] = "$skillKey: SKILL.md missing"; continue; }
    $meta = bd_hermes_frontmatter((string)file_get_contents($file));
    $version = trim((string)($spec['prompt_version'] ?? $meta['version'] ?? ''));
    if ($version === '') { $errors[] = "$skillKey: prompt version missing"; continue; }
    $commands = is_array($spec['allowed_commands'] ?? null) ? array_values(array_map('strval', $spec['allowed_commands'])) : [];
    if ($registry !== []) {
        $missing = array_values(array_diff($commands, array_map('strval', array_keys($registry))));
        if ($missing !== []) { $errors[] = "$skillKey: unknown commands ".implode(', ', $missing); continue; }
    }
    $data = [
        'skill_key' => $skillKey,
        'name' => (string)($spec['name'] ?? $meta['name'] ?? $skillKey),
        'description' => (string)($meta['description'] ?? ''),
        'role_key' => (string)($spec['role_key'] ?? ''),
        'allowed_commands' => $commands,
        'prompt_version' => $version,
        'source' => 'hermes',
        'active' => true,
    ];
    $saved = bd_ai_skill_save($data);
    if (is_wp_error($saved)) { $errors[] = "$skillKey skill: ".$saved->get_error_message(); continue; }
    $skillSaved++;
}

if ($policyVersion !== '') {
    $settings = get_option('bd_ai_settings', []);
    if (!is_array($settings)) $settings = [];
    $settings['policy_version'] = $policyVersion;
    update_option('bd_ai_settings', $settings, false);
}

if ($errors !== []) {
    fwrite(STDERR, "ERROR: ".implode('; ', $errors)."\n");
    exit(1);
}
$maxLabel = $maxDefault > 0 ? (string)$maxDefault : 'unlimited';
echo "HERMES_SYNC_OK roles=$roleSaved skills=$skillSaved policy=$policyVersion max_per_day=$maxLabel\n";
