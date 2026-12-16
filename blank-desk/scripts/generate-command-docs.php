<?php
/**
 * Generate the command list, command reference and MCP tool list from the single
 * command schema (bd_hermes_command_registry()).
 *
 * Run inside a WordPress stack with all plugins active:
 *   wp eval-file /bd-scripts/generate-command-docs.php write
 *   wp eval-file /bd-scripts/generate-command-docs.php check
 *
 * Outputs:
 *   plugins/blank-desk-automation/schemas/commands.json
 *   docs/command-reference.md
 *   docs/command-do-dont.md
 *   docs/mcp-tools.md
 *
 * The command map (docs/hermes-command-map.md) stays hand-written for operators.
 * It must name every command in the schema; this script fails when one is missing.
 *
 * Environment:
 *   BD_DOCS_OUT   output docs folder (default: /bd-docs when present, else ../docs)
 *   BD_SCHEMA_OUT output schema path (default: the active automation plugin schema)
 */
defined('ABSPATH') || exit;
require_once __DIR__.'/command-guidance.php';

$mode = (string)($args[0] ?? 'check');
if (!in_array($mode, ['write', 'check'], true)) {
    fwrite(STDERR, "Usage: wp eval-file generate-command-docs.php write|check\n");
    exit(2);
}

$docsDir = (string)(getenv('BD_DOCS_OUT') ?: (is_dir('/bd-docs') ? '/bd-docs' : dirname(__DIR__).'/docs'));
$schemaOut = (string)(getenv('BD_SCHEMA_OUT') ?: WP_CONTENT_DIR.'/plugins/blank-desk-automation/schemas/commands.json');

$GLOBALS['gd_pass'] = 0;
$GLOBALS['gd_fail'] = 0;
function gdcheck(string $name, bool $ok, string $detail = ''): void {
    if ($ok) $GLOBALS['gd_pass']++; else $GLOBALS['gd_fail']++;
    echo ($ok ? 'PASS' : 'FAIL').' '.$name.($detail !== '' ? ' — '.$detail : '')."\n";
}
function gdcell(string $text): string {
    return trim(str_replace(["|", "\r", "\n"], ['\\|', ' ', ' '], $text));
}
function gdrequired(array $schema): string {
    $req = array_values(array_map('strval', (array)($schema['required'] ?? [])));
    return $req === [] ? '—' : implode(', ', array_map(fn($r) => '`'.$r.'`', $req));
}

if (!function_exists('bd_hermes_command_registry')) {
    gdcheck('command registry exists', false, 'blank-desk-automation is not active');
    echo "\nCOMMAND_DOCS pass=".$GLOBALS['gd_pass'].' fail='.$GLOBALS['gd_fail']."\n";
    exit(1);
}

$registry = bd_hermes_command_registry();
$names = array_map('strval', array_keys($registry));
$validKinds = ['read', 'write', 'plan', 'destructive'];
$invalid = [];
foreach ($registry as $name => $c) {
    if (!is_array($c)
        || (string)($c['description'] ?? '') === ''
        || (string)($c['ability'] ?? '') === ''
        || !in_array((string)($c['kind'] ?? ''), $validKinds, true)
        || !is_array($c['schema'] ?? null)) {
        $invalid[] = (string)$name;
    }
}
gdcheck('registry commands valid', $registry !== [] && $invalid === [],
    $registry === [] ? 'registry is empty' : ($invalid === [] ? count($registry).' commands' : 'invalid: '.implode(', ', $invalid)));

// The MCP tool list must be the same set of commands as the single schema.
$mcpTools = function_exists('bd_mcp_tools') ? bd_mcp_tools() : [];
$onlyReg = array_values(array_diff($names, array_map('strval', array_keys($mcpTools))));
$onlyMcp = array_values(array_diff(array_map('strval', array_keys($mcpTools)), $names));
gdcheck('mcp tools match registry', $mcpTools !== [] && $onlyReg === [] && $onlyMcp === [],
    $mcpTools === [] ? 'bd_mcp_tools() not available' : ($onlyReg === [] && $onlyMcp === [] ? count($mcpTools).' tools' : 'missing in MCP: '.implode(',', $onlyReg).'; not in registry: '.implode(',', $onlyMcp)));

// Keep the slash aliases that already ship, and check that each target exists.
$old = [];
if (is_file($schemaOut)) {
    $decoded = json_decode((string)file_get_contents($schemaOut), true);
    if (is_array($decoded)) $old = $decoded;
}
$aliases = [];
if (is_array($old['ai_aliases'] ?? null)) {
    foreach ($old['ai_aliases'] as $alias => $target) $aliases[(string)$alias] = (string)$target;
}
$badAliases = [];
foreach ($aliases as $alias => $target) {
    if (!isset($registry[$target])) $badAliases[] = $alias.'->'.$target;
}
gdcheck('slash aliases valid', $badAliases === [], $badAliases === [] ? count($aliases).' aliases' : implode(', ', $badAliases));

// --- commands.json -------------------------------------------------------
$schemaDoc = [
    'generated_by' => 'scripts/generate-command-docs.php',
    'source' => 'bd_hermes_command_registry()',
    'catalog_endpoint' => '/blank-desk/v1/ai/catalog',
    'commands' => $names,
    'ai_aliases' => $aliases,
    'count' => count($names),
];
$schemaJson = json_encode($schemaDoc, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)."\n";

// --- command-reference.md ------------------------------------------------
$byKind = array_fill_keys($validKinds, 0);
foreach ($registry as $c) $byKind[(string)$c['kind']]++;
$cmdLines = [];
$sorted = $registry;
ksort($sorted);
foreach ($sorted as $name => $c) {
    $cmdLines[] = sprintf(
        '| `%s` | %s | %s | %s | %s |',
        (string)$name,
        (string)$c['kind'],
        (string)$c['ability'],
        gdrequired((array)$c['schema']),
        gdcell((string)$c['description'])
    );
}
$commandDoc = "# Command reference (generated)\n\n"
    ."Generated from the single command schema (`bd_hermes_command_registry()`) by\n"
    ."`scripts/generate-command-docs.php`. Do not edit by hand.\n\n"
    .'- Commands: '.count($names)."\n"
    .'- Read: '.$byKind['read'].', write: '.$byKind['write'].', plan: '.$byKind['plan'].', destructive: '.$byKind['destructive']."\n"
    ."- Call a command with `POST /wp-json/blank-desk/v1/ai/{command}`, as an MCP tool with the same name,\n"
    ."  or from the Blank Desk automation screen.\n"
    ."- Every call checks permission and schema, accepts `dry_run=true`, and writes one audit row\n"
    ."  (`command:<name>`). Destructive commands also need `confirm=true`.\n"
    ."- Read `docs/command-do-dont.md` for the exact DO and DON'T rule of every command.\n\n"
    ."| Command | Kind | Ability | Required params | Description |\n"
    ."|---|---|---|---|---|\n"
    .implode("\n", $cmdLines)."\n";

// --- command-do-dont.md ------------------------------------------------
$guideLines = [];
foreach ($sorted as $name => $c) {
    [$do, $dont] = bd_command_guidance((string)$name, $c);
    $guideLines[] = sprintf(
        '| `%s` | %s | %s | %s |',
        (string)$name,
        (string)$c['kind'],
        gdcell($do),
        gdcell($dont)
    );
}
gdcheck('command DO and DON\'T guide covers schema', count($guideLines) === count($names), count($guideLines).' of '.count($names).' commands');
$guideDoc = "# Command DO and DON'T guide (generated)\n\n"
    ."Generated from the single command schema (`bd_hermes_command_registry()`) and\n"
    ."`scripts/command-guidance.php` by `scripts/generate-command-docs.php`. Do not edit by hand.\n\n"
    .'- Commands: '.count($names)."\n"
    ."- Read `docs/command-do-dont.md` before choosing or submitting a command.\n"
    ."- Every command checks permission and schema. Every call writes one audit row.\n"
    ."- Use `dry_run=true` to preview. Destructive commands need `confirm=true` after a human decision.\n"
    ."- AI Desk roles default to unlimited daily jobs (0 = no cap) across all desks.\n"
    ."- Never put API keys, MCP keys, passwords, webhook secrets or private reader data in prompts, notes, logs or chat.\n\n"
    ."| Command | Kind | Do | Don't |\n"
    ."|---|---|---|---|\n"
    .implode("\n", $guideLines)."\n";

// --- mcp-tools.md --------------------------------------------------------
$mcpSorted = $mcpTools;
ksort($mcpSorted);
$mcpKinds = array_fill_keys($validKinds, 0);
$mcpScopes = [];
$confirmTools = [];
$mcpLines = [];
foreach ($mcpSorted as $name => $t) {
    $kind = (string)($t['kind'] ?? 'write');
    if (isset($mcpKinds[$kind])) $mcpKinds[$kind]++;
    $scope = (string)($t['required_scope'] ?? '');
    $mcpScopes[$scope] = ($mcpScopes[$scope] ?? 0) + 1;
    $confirm = !empty($t['confirm']);
    if ($confirm) $confirmTools[] = (string)$name;
    $mcpLines[] = sprintf(
        '| `%s` | %s | %s | %s | %s | %s | %s |',
        (string)$name,
        (string)($t['source'] ?? ''),
        $kind,
        $scope,
        $confirm ? 'yes' : 'no',
        gdrequired((array)($t['inputSchema'] ?? [])),
        gdcell((string)($t['description'] ?? ''))
    );
}
ksort($mcpScopes);
$scopeText = [];
foreach ($mcpScopes as $scope => $count) $scopeText[] = $scope.' '.$count;
$mcpDoc = "# MCP tools (generated)\n\n"
    ."Generated from the MCP tool catalog (`bd_mcp_tools()`), which is built from the same command\n"
    ."schema (`bd_hermes_command_registry()`), by `scripts/generate-command-docs.php`. Do not edit by hand.\n\n"
    .'- Tools: '.count($mcpTools)."\n"
    .'- Kind: read '.$mcpKinds['read'].', write '.$mcpKinds['write'].', plan '.$mcpKinds['plan'].', destructive '.$mcpKinds['destructive']."\n"
    .'- Required scope: '.implode(', ', $scopeText)."\n"
    .'- Need `confirm=true`: '.($confirmTools === [] ? 'none' : implode(', ', array_map(fn($n) => '`'.$n.'`', $confirmTools)))."\n"
    ."- Any tool accepts `dry_run=true` to validate and return the plan without changing data.\n\n"
    ."| Tool | Source | Kind | Required scope | Confirm | Required params | Description |\n"
    ."|---|---|---|---|---|---|---|\n"
    .implode("\n", $mcpLines)."\n";

// --- command map coverage -------------------------------------------------
$mapPath = $docsDir.'/hermes-command-map.md';
$mapText = is_file($mapPath) ? (string)file_get_contents($mapPath) : '';
$missingMap = [];
foreach ($names as $name) {
    if (!str_contains($mapText, '`'.$name.'`')) $missingMap[] = $name;
}
gdcheck('command map covers schema', $mapText !== '' && $missingMap === [],
    $mapText === '' ? 'missing '.$mapPath : ($missingMap === [] ? count($names).' commands named' : 'missing: '.implode(', ', $missingMap)));

$outputs = [
    $schemaOut => $schemaJson,
    $docsDir.'/command-reference.md' => $commandDoc,
    $docsDir.'/command-do-dont.md' => $guideDoc,
    $docsDir.'/mcp-tools.md' => $mcpDoc,
];

if ($mode === 'write') {
    foreach ($outputs as $path => $content) {
        $dir = dirname($path);
        if (!is_dir($dir)) @mkdir($dir, 0775, true);
        $ok = @file_put_contents($path, $content);
        gdcheck('write '.basename($path), $ok !== false, $path);
    }
} else {
    foreach ($outputs as $path => $content) {
        $current = is_file($path) ? (string)file_get_contents($path) : null;
        $same = $current === $content;
        $detail = $path;
        if ($current === null) $detail .= ' (missing; run: sh scripts/generate-command-docs.sh)';
        elseif (!$same) $detail .= ' (out of date; run: sh scripts/generate-command-docs.sh)';
        gdcheck('generated '.basename($path), $same, $detail);
    }
}

echo "\nCOMMAND_DOCS pass=".$GLOBALS['gd_pass'].' fail='.$GLOBALS['gd_fail']."\n";
exit($GLOBALS['gd_fail'] > 0 ? 1 : 0);
