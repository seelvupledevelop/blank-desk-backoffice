<?php
/**
 * Pure PHP unit tests for Story Importance rules.
 * Run: php wp-content/plugins/blank-desk-story-importance/tests/run.php
 */
declare(strict_types=1);
require_once __DIR__.'/../src/Model.php';
require_once __DIR__.'/../src/ScoreEngine.php';
require_once __DIR__.'/../src/SlotEngine.php';

use EclecticEdition\BlankDesk\StoryImportance\Model;
use EclecticEdition\BlankDesk\StoryImportance\ScoreEngine;
use EclecticEdition\BlankDesk\StoryImportance\SlotEngine;

$ok = 0;
$fail = 0;
function check(string $name, bool $cond, string $detail=''): void {
    global $ok, $fail;
    if ($cond) $ok++; else $fail++;
    echo ($cond ? 'PASS' : 'FAIL').' '.$name.($detail !== '' ? ' - '.$detail : '')."\n";
}

// Record shape and category normalization.
$rec = Model::defaultRecord(7);
$wanted = ['scope','category','category_score','overall_score','probability_weight','scored_revision','source','score'];
check('default-has-new-fields', array_diff($wanted, array_keys($rec)) === []);
check('default-score-equals-overall', $rec['score'] === $rec['overall_score']);
check('categories-normalized', Model::normalizeCategory('public-life') === 'publicLife'
    && Model::normalizeCategory('global-politics') === 'world'
    && Model::normalizeCategory('Tech') === 'science'
    && Model::normalizeCategory('bogus') === null);

// Local/world tag per desk.
check('scope-city-desk-local', ScoreEngine::scopeFor('milan') === 'local');
check('scope-global-on-city-world', ScoreEngine::scopeFor('global', 'milan') === 'world');
check('scope-global-on-world-desk-local', ScoreEngine::scopeFor('global', 'world') === 'local');
check('scope-global-default-world', ScoreEngine::scopeFor('global') === 'world');

// Deterministic rules and exact values.
$base = [
    'scope' => 'world',
    'category' => 'culture',
    'section' => 'culture',
    'age_hours' => 10,
    'independent_sources' => 1,
    'reasons' => [],
    'editor_boost' => 0,
];
$a = ScoreEngine::score($base, 1000000);
$b = ScoreEngine::score($base, 1000000);
check('same-inputs-deterministic', $a === $b);
check('category-score-formula', $a['category_score'] === 40 + 8 + 8 + 3, 'got '.$a['category_score']);
check('overall-adds-scope', $a['overall_score'] === $a['category_score'] + 4, 'got '.$a['overall_score']);
check('score-equals-overall', $a['score'] === $a['overall_score']);
check('probability-weight', abs($a['probability_weight'] - (20 + $a['overall_score'])) < 0.001);

$local = ScoreEngine::score(array_merge($base, ['scope' => 'local']), 1000000);
check('local-scope-boost', $local['category_score'] === $a['category_score']
    && $local['overall_score'] === $a['overall_score'] + 2);

$reasoned = ScoreEngine::score(array_merge($base, ['reasons' => [
    'major_development', 'public_safety', 'local_impact', 'official_decision', 'ongoing_live', 'correction', 'unknown_reason'
]]), 1000000);
check('pin-reasons-capped', $reasoned['category_score'] === min(100, $a['category_score'] + 25), 'got '.$reasoned['category_score']);

$boosted = ScoreEngine::score(array_merge($base, ['editor_boost' => 10]), 1000000);
check('editor-boost', $boosted['category_score'] === $a['category_score'] + 10, 'got '.$boosted['category_score']);

$older = ScoreEngine::score(array_merge($base, ['age_hours' => 200]), 1000000);
check('freshness-drops', $older['category_score'] === $a['category_score'] - 8, 'got '.$older['category_score']);

$moreSources = ScoreEngine::score(array_merge($base, ['independent_sources' => 4]), 1000000);
check('sources-increase', $moreSources['category_score'] === $a['category_score'] + 7, 'got '.$moreSources['category_score']);

$fitMismatch = ScoreEngine::score(array_merge($base, ['section' => 'sport']), 1000000);
check('category-fit-zero-on-mismatch', $fitMismatch['category_score'] === $a['category_score'] - 8);

// Model validation, score mirror, editor lock.
$valid = Model::apply(Model::defaultRecord(1), [
    'scope' => 'local', 'category' => 'economy',
    'category_score' => 66, 'overall_score' => 72,
    'probability_weight' => 92.5, 'scored_revision' => 3, 'source' => 'automatic',
]);
check('valid-new-fields', !isset($valid['_error']) && $valid['scope'] === 'local'
    && $valid['category'] === 'economy' && $valid['category_score'] === 66
    && $valid['overall_score'] === 72 && $valid['score'] === 72
    && $valid['probability_weight'] === 92.5 && $valid['scored_revision'] === 3);

$bad = [
    'bad-scope' => ['scope' => 'regional'],
    'bad-category' => ['category' => 'weather'],
    'bad-category-score-high' => ['category_score' => 101],
    'bad-category-score-low' => ['category_score' => -1],
    'bad-overall-high' => ['overall_score' => 101],
    'bad-overall-text' => ['overall_score' => 'high'],
    'bad-probability-negative' => ['probability_weight' => -2],
    'bad-revision' => ['scored_revision' => -1],
    'bad-source' => ['source' => 'robot'],
    'score-mismatch' => ['score' => 50, 'overall_score' => 60],
    'bad-score-range' => ['score' => 150],
];
foreach ($bad as $name => $input) {
    $out = Model::apply(Model::defaultRecord(1), $input);
    check('reject-'.$name, isset($out['_error']));
}

$editor = Model::apply(Model::defaultRecord(1), ['scope' => 'world', 'category' => 'opinion', 'source' => 'editor']);
check('editor-source-sets-lock', $editor['source'] === 'editor' && $editor['manual'] === true);
check('lock-helper', Model::isEditorLocked($editor) === true
    && Model::allowsSource($editor, 'automatic') === false
    && Model::allowsSource($editor, 'ai') === false
    && Model::allowsSource($editor, 'editor') === true);
$auto = Model::apply(Model::defaultRecord(1), ['source' => 'automatic']);
check('automatic-not-locked', Model::isEditorLocked($auto) === false
    && Model::allowsSource($auto, 'automatic') === true);
$blocked = Model::apply($editor, ['category_score' => 99, 'source' => 'automatic']);
check('model-lock-precedence', isset($blocked['_error']) && $blocked['_error'] === 'editor_locked');

// Slot allocation: pins first, required next, probability last.
$meta = [];
foreach (range(1, 5) as $i) {
    $meta[100 + $i] = ['scope' => 'local', 'category' => 'economy', 'overall_score' => 90 - $i, 'category_score' => 80 - $i];
    $meta[200 + $i] = ['scope' => 'world', 'category' => 'world', 'overall_score' => 85 - $i, 'category_score' => 75 - $i];
}
$preset = ['key' => 'balanced', 'label' => 'Balanced 50/50', 'local' => 50, 'world' => 50];
$baseSlots = [
    'desk' => 'milan', 'desk_code' => 'milan', 'language' => 'it', 'page' => 'front',
    'day' => '2026-12-17', 'preset' => $preset,
    'local' => [101, 102, 103, 104, 105], 'world' => [201, 202, 203, 204, 205],
    'pins' => [['story_id' => 205, 'reason' => 'local_impact', 'scope' => 'world']],
    'required_rules' => ['require_local', 'require_world'], 'meta' => $meta,
];
$slotA = SlotEngine::allocate($baseSlots);
$slotB = SlotEngine::allocate($baseSlots);
check('slots-deterministic', $slotA === $slotB);
check('slots-pin-first', ($slotA['slots'][0]['slot_type'] ?? '') === 'editor_pin' && ($slotA['slots'][0]['story_id'] ?? 0) === 205);
check('slots-required-next', ($slotA['slots'][1]['slot_type'] ?? '') === 'required' && ($slotA['slots'][1]['scope'] ?? '') === 'local' && ($slotA['slots'][1]['story_id'] ?? 0) === 101);
check('slots-pin-satisfies-required-world', count(array_filter($slotA['required_rules'], fn($r) => $r['rule'] === 'require_world' && $r['status'] === 'satisfied_by_existing')) === 1);
$types = array_column($slotA['slots'], 'slot_type');
check('slots-probability-last', count(array_filter($types, fn($t) => $t === 'probability')) === 8
    && array_slice($types, 2) === array_fill(0, 8, 'probability'));
check('slots-preset-counts-hold', $slotA['local'] === 5 && $slotA['world'] === 5 && count($slotA['slots']) === 10);
$probs = array_map(fn($s) => (float)$s['probability'], array_slice($slotA['slots'], 2));
check('slots-probability-range', min($probs) > 0 && max($probs) <= 1 && min($probs) <= max($probs));
$breakingMeta = $meta;
foreach ($breakingMeta as $id => $row) { $breakingMeta[$id]['overall_score'] = 40; }
$breakingMeta[101]['overall_score'] = 85;
$breaking = SlotEngine::allocate(array_merge($baseSlots, ['required_rules' => ['breaking_80'], 'pins' => [], 'meta' => $breakingMeta]));
check('slots-breaking-required', ($breaking['slots'][0]['slot_type'] ?? '') === 'required' && ($breaking['slots'][0]['story_id'] ?? 0) === 101 && ($breaking['slots'][0]['overall_score'] ?? 0) >= 80);
$noWorld = SlotEngine::allocate(array_merge($baseSlots, ['world' => [], 'pins' => [], 'required_rules' => ['require_local', 'require_world']]));
check('slots-required-gap', count(array_filter($noWorld['gaps'], fn($g) => $g['rule'] === 'require_world')) === 1
    && !in_array(0, array_column($noWorld['slots'], 'story_id'), true));
$noBreakMeta = $meta;
foreach ($noBreakMeta as $id => $row) { $noBreakMeta[$id]['overall_score'] = 50; }
$noBreaking = SlotEngine::allocate(array_merge($baseSlots, ['pins' => [], 'meta' => $noBreakMeta, 'required_rules' => ['breaking_80']]));
check('slots-breaking-gap', count(array_filter($noBreaking['gaps'], fn($g) => $g['rule'] === 'breaking_80')) === 1);
$worldMeta = [];
foreach ([201, 202, 203] as $i => $id) { $worldMeta[$id] = ['scope' => 'local', 'category' => 'world', 'overall_score' => 80 - $i, 'category_score' => 70 - $i]; }
$worldDesk = SlotEngine::allocate(array_merge($baseSlots, ['desk' => 'world', 'desk_code' => 'global', 'world' => [], 'local' => [201, 202, 203], 'pins' => [], 'required_rules' => ['require_local'], 'preset' => ['key' => 'world', 'label' => 'World only', 'local' => 0, 'world' => 100], 'meta' => $worldMeta]));
check('slots-world-desk-local', $worldDesk['local'] === 3 && $worldDesk['world'] === 0 && ($worldDesk['slots'][0]['scope'] ?? '') === 'local');

$ok += 0;
echo "\nSCORE ENGINE: {$ok} passed, {$fail} failed\n";
exit($fail === 0 ? 0 : 1);
