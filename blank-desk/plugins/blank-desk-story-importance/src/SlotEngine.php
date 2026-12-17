<?php
/**
 * Pure deterministic page-slot allocator.
 *
 * Slots are ordered: editor pins, required-rule fills, then weighted
 * probability fills that keep the local/world preset ratio.
 */
declare(strict_types=1);
namespace EclecticEdition\BlankDesk\StoryImportance;

final class SlotEngine
{
    public const REQUIRED_RULES = ['require_local', 'require_world', 'require_section', 'breaking_80'];

    /** @param array<string,mixed> $input @return array<string,mixed> */
    public static function allocate(array $input): array
    {
        $desk = strtolower(trim((string)($input['desk'] ?? '')));
        $lang = strtolower(trim((string)($input['language'] ?? '')));
        $page = (string)($input['page'] ?? 'front');
        if ($page === '') $page = 'front';
        $pageCategory = self::normalizeCategory((string)($input['page_category'] ?? ($page === 'front' ? '' : $page)));
        $day = (string)($input['day'] ?? gmdate('Y-m-d'));
        $preset = is_array($input['preset'] ?? null) ? $input['preset'] : [];
        $presetKey = (string)($preset['key'] ?? 'balanced');
        $localPercent = max(0, min(100, (int)($preset['local'] ?? 50)));
        $worldPercent = max(0, min(100, (int)($preset['world'] ?? (100 - $localPercent))));
        $seedBase = (string)($input['seed'] ?? ($desk.'|'.$lang.'|'.$page.'|'.$day));

        $local = array_values(array_unique(array_map('intval', (array)($input['local'] ?? []))));
        $world = array_values(array_unique(array_map('intval', (array)($input['world'] ?? []))));
        $world = array_values(array_diff($world, $local));
        $meta = is_array($input['meta'] ?? null) ? $input['meta'] : [];
        $pins = is_array($input['pins'] ?? null) ? array_values($input['pins']) : [];
        $rules = array_values(array_unique(array_map('strval', (array)($input['required_rules'] ?? []))));

        $order = [];
        foreach ($local as $i => $id) $order[$id] = $i;
        foreach ($world as $i => $id) $order[$id] = count($local) + $i;

        $candidates = [];
        foreach (array_merge($local, $world) as $id) {
            $id = (int)$id;
            $m = is_array($meta[$id] ?? null) ? $meta[$id] : [];
            $origin = isset($order[$id]) && $order[$id] < count($local) ? 'local' : 'world';
            $scope = (string)($m['scope'] ?? '');
            if (!in_array($scope, ['local', 'world'], true)) $scope = $origin;
            $category = (string)($m['category'] ?? '');
            $categoryKey = self::normalizeCategory($category);
            if ($categoryKey === '') $categoryKey = $pageCategory;
            $candidates[$id] = [
                'story_id' => $id,
                'scope' => $scope,
                'origin' => $origin,
                'category' => $categoryKey,
                'category_key' => $categoryKey,
                'section_key' => self::normalizeCategory((string)($m['section'] ?? $categoryKey)),
                'overall_score' => max(0, min(100, (int)($m['overall_score'] ?? 0))),
                'category_score' => max(0, min(100, (int)($m['category_score'] ?? 0))),
                'title' => (string)($m['title'] ?? ''),
                'order' => (int)($order[$id] ?? 9999),
            ];
        }
        $remaining = $candidates;
        $used = [];
        $slots = [];
        $ruleStatus = [];
        $gaps = [];

        $pushSlot = function (string $type, array $c, string $reason, float $probability, string $categoryRequired) use (&$slots, $presetKey) {
            $slots[] = [
                'slot_type' => $type,
                'scope' => $c['scope'],
                'category_required' => $categoryRequired,
                'story_id' => $c['story_id'],
                'overall_score' => $c['overall_score'],
                'category_score' => $c['category_score'],
                'probability' => round($probability, 6),
                'reason' => $reason,
                'preset' => $presetKey,
            ];
        };

        // 1. Editor pins, in pin-rank order.
        $pinCount = 0;
        foreach ($pins as $pin) {
            $sid = (int)($pin['story_id'] ?? 0);
            if ($sid < 1 || !isset($remaining[$sid]) || isset($used[$sid])) continue;
            $c = $remaining[$sid];
            $pinScope = (string)($pin['scope'] ?? '');
            if (in_array($pinScope, ['local', 'world'], true)) $c['scope'] = $pinScope;
            $reason = (string)($pin['reason'] ?? '');
            if ($reason === '') $reason = 'editor_pin';
            $pushSlot('editor_pin', $c, $reason, 1.0, $pageCategory);
            $used[$sid] = true;
            unset($remaining[$sid]);
            $pinCount++;
        }

        // 2. Required rules: skip when an existing slot already meets the condition.
        foreach ($rules as $rule) {
            if (!in_array($rule, self::REQUIRED_RULES, true)) continue;
            $satisfied = null;
            foreach ($slots as $i => $s) {
                if (self::slotMatches($s, $rule, $pageCategory)) { $satisfied = $i; break; }
            }
            if ($satisfied !== null) {
                $ruleStatus[] = [
                    'rule' => $rule, 'status' => 'satisfied_by_existing',
                    'story_id' => (int)$slots[$satisfied]['story_id'], 'slot_index' => $satisfied,
                ];
                continue;
            }
            $pool = array_values(array_filter($remaining, function ($c) use ($rule, $pageCategory) {
                return self::candidateMatches($c, $rule, $pageCategory);
            }));
            if ($pool === []) {
                $gaps[] = [
                    'rule' => $rule,
                    'scope' => self::ruleScope($rule),
                    'category_required' => $rule === 'require_section' ? $pageCategory : '',
                    'reason' => $rule === 'breaking_80' ? 'no_breaking_story' : 'no_eligible_story',
                ];
                $ruleStatus[] = ['rule' => $rule, 'status' => 'gap'];
                continue;
            }
            usort($pool, function ($a, $b) {
                return ($b['overall_score'] <=> $a['overall_score']) ?: ($a['order'] <=> $b['order']);
            });
            $best = $pool[0];
            $catReq = ($rule === 'require_section' || ($pageCategory !== '' && $rule === 'breaking_80')) ? $pageCategory : '';
            $pushSlot('required', $best, 'required:'.$rule, 1.0, $catReq);
            $used[$best['story_id']] = true;
            unset($remaining[$best['story_id']]);
            $ruleStatus[] = [
                'rule' => $rule, 'status' => 'filled',
                'story_id' => $best['story_id'], 'slot_index' => count($slots) - 1,
            ];
        }

        // 3. Probability slots for all remaining open places.
        $total = count($local) + count($world);
        $placedLocal = 0;
        $placedWorld = 0;
        foreach ($slots as $s) {
            if ($s['scope'] === 'local') $placedLocal++; else $placedWorld++;
        }
        $targetLocal = (int)round($total * $localPercent / 100);
        if ($targetLocal > count($local)) $targetLocal = count($local);
        $targetWorld = $total - $targetLocal;
        if ($targetWorld > count($world)) {
            $targetWorld = count($world);
            $targetLocal = $total - $targetWorld;
        }
        $remainingCount = count($remaining);
        $remL = max(0, $targetLocal - $placedLocal);
        $remW = max(0, $targetWorld - $placedWorld);
        if ($remL + $remW !== $remainingCount) {
            if ($remL > count($local)) $remL = count($local);
            $remW = $remainingCount - $remL;
            if ($remW > count($world)) {
                $remW = count($world);
                $remL = $remainingCount - $remW;
            }
        }
        $slotNumber = count($slots);
        while ($remainingCount > 0 && $remL + $remW > 0) {
            $poolL = [];
            $poolW = [];
            foreach ($remaining as $c) {
                if ($c['scope'] === 'local') $poolL[] = $c; else $poolW[] = $c;
            }
            $hasL = $poolL !== [];
            $hasW = $poolW !== [];
            if (!$hasL && !$hasW) break;
            $seed = $seedBase.'|'.$slotNumber;
            $rng = self::rng($seed);
            if (!$hasL) $takeLocal = false;
            elseif (!$hasW) $takeLocal = true;
            elseif ($remL <= 0) $takeLocal = false;
            elseif ($remW <= 0) $takeLocal = true;
            else $takeLocal = $rng() < ($remL / ($remL + $remW));
            if ($takeLocal && !$hasL) $takeLocal = false;
            if (!$takeLocal && !$hasW) $takeLocal = true;
            $scope = $takeLocal ? 'local' : 'world';
            $pool = $takeLocal ? $poolL : $poolW;
            usort($pool, function ($a, $b) {
                return ($b['overall_score'] <=> $a['overall_score']) ?: ($a['order'] <=> $b['order']);
            });
            $needCategory = $pageCategory !== '' && !self::hasCategory($slots, $pageCategory);
            $weights = [];
            $sum = 0.0;
            foreach ($pool as $i => $c) {
                $fit = ($needCategory && $c['category_key'] === $pageCategory) ? 1.15 : 1.0;
                $w = (20 + $c['overall_score']) * $fit;
                $weights[$i] = $w;
                $sum += $w;
            }
            if ($sum <= 0) break;
            $roll = $rng() * $sum;
            $acc = 0.0;
            $chosenIndex = 0;
            foreach ($weights as $i => $w) {
                $acc += $w;
                $chosenIndex = $i;
                if ($roll <= $acc) break;
            }
            $c = $pool[$chosenIndex];
            $probability = $weights[$chosenIndex] / $sum;
            $pushSlot('probability', $c, 'probability_slot', $probability, $pageCategory);
            $used[$c['story_id']] = true;
            unset($remaining[$c['story_id']]);
            if ($scope === 'local') $remL = max(0, $remL - 1); else $remW = max(0, $remW - 1);
            $remainingCount--;
            $slotNumber++;
        }

        $ids = [];
        $localCount = 0;
        $worldCount = 0;
        foreach ($slots as $s) {
            $ids[] = (int)$s['story_id'];
            if ($s['scope'] === 'local') $localCount++; else $worldCount++;
        }
        return [
            'ids' => $ids,
            'local' => $localCount,
            'world' => $worldCount,
            'pinned' => $pinCount,
            'seed' => $seedBase,
            'preset' => $presetKey,
            'local_percent' => $localPercent,
            'world_percent' => $worldPercent,
            'slots' => $slots,
            'required_rules' => $ruleStatus,
            'gaps' => $gaps,
            'page' => $page,
            'candidate_count' => $total,
        ];
    }

    /** @param array<string,mixed> $slot */
    private static function slotMatches(array $slot, string $rule, string $pageCategory): bool
    {
        if ($rule === 'require_local') return ($slot['scope'] ?? '') === 'local';
        if ($rule === 'require_world') return ($slot['scope'] ?? '') === 'world';
        if ($rule === 'breaking_80') return (int)($slot['overall_score'] ?? 0) >= 80;
        if ($rule === 'require_section') {
            return $pageCategory !== '' && (
                (string)($slot['category_required'] ?? '') === $pageCategory
                || self::normalizeCategory((string)($slot['category_required'] ?? '')) === $pageCategory
            );
        }
        return false;
    }

    /** @param array<string,mixed> $candidate */
    private static function candidateMatches(array $candidate, string $rule, string $pageCategory): bool
    {
        if ($rule === 'require_local') return ($candidate['scope'] ?? '') === 'local';
        if ($rule === 'require_world') return ($candidate['scope'] ?? '') === 'world';
        if ($rule === 'breaking_80') return (int)($candidate['overall_score'] ?? 0) >= 80;
        if ($rule === 'require_section') {
            if ($pageCategory === '') return false;
            return ($candidate['category_key'] ?? '') === $pageCategory
                || ($candidate['section_key'] ?? '') === $pageCategory;
        }
        return false;
    }

    private static function ruleScope(string $rule): string
    {
        if ($rule === 'require_local') return 'local';
        if ($rule === 'require_world') return 'world';
        return 'any';
    }

    /** @param array<int,array<string,mixed>> $slots */
    private static function hasCategory(array $slots, string $pageCategory): bool
    {
        foreach ($slots as $s) {
            if ($s['slot_type'] === 'probability' && (string)($s['category_required'] ?? '') === $pageCategory) {
                return true;
            }
        }
        return false;
    }

    /** Deterministic LCG, same seed gives same stream. */
    private static function rng(string $seed): callable
    {
        $state = crc32($seed) & 0x7fffffff;
        if ($state === 0) $state = 1;
        return function () use (&$state) {
            $state = (1103515245 * $state + 12345) & 0x7fffffff;
            return $state / 0x80000000;
        };
    }

    public static function normalizeCategory(string $raw): string
    {
        $raw = strtolower(trim($raw));
        if ($raw === '') return '';
        $raw = str_replace(['_', ' ', '-'], '', $raw);
        $map = [
            'world' => 'world', 'global' => 'world', 'globalpolitics' => 'world', 'international' => 'world', 'politics' => 'world',
            'publiclife' => 'publicLife', 'local' => 'publicLife', 'city' => 'publicLife', 'society' => 'publicLife', 'metro' => 'publicLife',
            'economy' => 'economy', 'business' => 'economy', 'markets' => 'economy', 'finance' => 'economy',
            'culture' => 'culture', 'arts' => 'culture', 'interviews' => 'culture', 'interview' => 'culture',
            'opinion' => 'opinion', 'editorial' => 'opinion', 'columns' => 'opinion',
            'science' => 'science', 'tech' => 'science', 'technology' => 'science', 'health' => 'science',
            'sport' => 'sport', 'sports' => 'sport', 'football' => 'sport',
        ];
        return $map[$raw] ?? '';
    }
}
