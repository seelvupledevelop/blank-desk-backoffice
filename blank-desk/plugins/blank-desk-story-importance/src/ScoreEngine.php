<?php
// Pure deterministic story score rules. No WordPress dependency.
declare(strict_types=1);
namespace EclecticEdition\BlankDesk\StoryImportance;

final class ScoreEngine {
    public const VERSION = '1.0.0';

    /**
     * Scope tag rule used by the site:
     * - a city desk article is local on that desk;
     * - a global desk article is world on city desks;
     * - on the world desk itself a global article counts as local.
     */
    public static function scopeFor(string $edition, string $desk = ''): string {
        $edition = strtolower(trim($edition));
        $desk = strtolower(trim($desk));
        if ($edition === 'global') {
            return $desk === 'world' ? 'local' : 'world';
        }
        return 'local';
    }

    /** Category base weight. */
    public static function categoryWeight(string $category): int {
        $map = [
            'world' => 48,
            'publicLife' => 50,
            'economy' => 46,
            'culture' => 40,
            'opinion' => 36,
            'science' => 44,
            'sport' => 38,
        ];
        return $map[$category] ?? 40;
    }

    public static function freshnessPoints(?float $ageHours): int {
        if ($ageHours === null) return 0;
        $ageHours = max(0.0, $ageHours);
        if ($ageHours <= 1) return 15;
        if ($ageHours <= 6) return 12;
        if ($ageHours <= 24) return 8;
        if ($ageHours <= 72) return 4;
        if ($ageHours <= 168) return 2;
        return 0;
    }

    public static function sourcePoints(int $independentSources): int {
        return min(10, max(0, $independentSources) * 3);
    }

    /** @return array<string,int> */
    public static function reasonPoints(): array {
        return [
            'major_development' => 12,
            'public_safety' => 10,
            'local_impact' => 8,
            'official_decision' => 8,
            'ongoing_live' => 6,
            'correction' => 4,
        ];
    }

    /** @return list<string> */
    public static function normalizeReasons($raw): array {
        if (is_string($raw)) {
            $parts = preg_split('/[\r\n,]+/', $raw) ?: [];
        } elseif (is_array($raw)) {
            $parts = $raw;
        } else {
            return [];
        }
        $out = [];
        foreach ($parts as $part) {
            if (!is_string($part) && !is_numeric($part)) continue;
            $key = strtolower(trim((string)$part));
            $key = preg_replace('/[^a-z0-9]+/', '_', $key) ?? '';
            $key = trim($key, '_');
            if ($key !== '' && !in_array($key, $out, true)) $out[] = $key;
        }
        return $out;
    }

    public static function reasonScore(array $reasons): int {
        $points = self::reasonPoints();
        $total = 0;
        foreach (self::normalizeReasons($reasons) as $reason) {
            $total += (int)($points[$reason] ?? 0);
        }
        return min(25, $total);
    }

    /** Age in hours from an explicit age or timestamp. Null when no date is known. */
    public static function ageHours(array $input, ?int $now = null): ?float {
        if (array_key_exists('age_hours', $input) && is_numeric($input['age_hours'])) {
            return max(0.0, (float)$input['age_hours']);
        }
        $stamp = $input['published_at'] ?? $input['published_timestamp'] ?? null;
        if ($stamp === null || $stamp === '') return null;
        if (is_numeric($stamp)) {
            $ts = (int)$stamp;
        } else {
            $ts = strtotime((string)$stamp);
            if ($ts === false) return null;
        }
        $ref = $now ?? (isset($input['now']) && is_numeric($input['now']) ? (int)$input['now'] : time());
        return max(0.0, ($ref - $ts) / 3600);
    }

    /**
     * Compute all importance fields from the documented inputs.
     * Same inputs and same $now always give the same result.
     *
     * @param array<string,mixed> $input
     * @return array<string,mixed>
     */
    public static function score(array $input, ?int $now = null): array {
        $category = Model::normalizeCategory($input['category'] ?? $input['section'] ?? '');
        if ($category === null) {
            throw new \InvalidArgumentException('invalid_category');
        }

        $scope = $input['scope'] ?? null;
        if ($scope === null || $scope === '') {
            $scope = self::scopeFor((string)($input['edition'] ?? ''), (string)($input['desk'] ?? ''));
        }
        $scope = strtolower(trim((string)$scope));
        if (!Model::validScope($scope)) {
            throw new \InvalidArgumentException('invalid_scope');
        }

        $section = Model::normalizeCategory($input['section'] ?? '');
        if (array_key_exists('category_fit', $input)) {
            if (is_bool($input['category_fit'])) {
                $fit = $input['category_fit'] ? 8 : 0;
            } elseif (is_numeric($input['category_fit'])) {
                $fit = max(0, min(10, (int)$input['category_fit']));
            } else {
                $fit = 0;
            }
        } else {
            $fit = ($section !== null && $section === $category) ? 8 : 0;
        }

        $age = self::ageHours($input, $now);
        $freshness = self::freshnessPoints($age);
        $sources = max(0, (int)($input['independent_sources'] ?? $input['sources_count'] ?? 0));
        $sourcePts = self::sourcePoints($sources);
        $reasonPts = self::reasonScore((array)($input['reasons'] ?? []));
        $editor = max(0, min(20, (int)($input['editor_boost'] ?? 0)));

        $base = self::categoryWeight($category);
        $categoryScore = max(0, min(100, $base + $fit + $freshness + $sourcePts + $reasonPts + $editor));
        $scopePoints = $scope === 'local' ? 6 : 4;
        $overall = max(0, min(100, $categoryScore + $scopePoints));
        $probabilityWeight = round(20 + $overall, 2);

        return [
            'scope' => $scope,
            'category' => $category,
            'category_score' => $categoryScore,
            'overall_score' => $overall,
            'score' => $overall,
            'probability_weight' => $probabilityWeight,
            'tier' => Model::tierForScore($overall),
            'breakdown' => [
                'category_base' => $base,
                'category_fit' => $fit,
                'freshness' => $freshness,
                'sources' => $sourcePts,
                'reasons' => $reasonPts,
                'editor_boost' => $editor,
                'scope_points' => $scopePoints,
            ],
        ];
    }
}
