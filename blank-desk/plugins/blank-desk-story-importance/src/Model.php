<?php
// Pure story importance model. No WordPress dependency. Tested by tests/run.php.
declare(strict_types=1);
namespace EclecticEdition\BlankDesk\StoryImportance;

final class Model {
    public const TIERS = [
        'routine' => 'Routine',
        'notable' => 'Notable',
        'important' => 'Important',
        'breaking' => 'Breaking',
    ];
    public const VERSION = '1.1.0';
    public const MAX_REASONS = 20;
    public const MAX_EVIDENCE = 20;
    public const MAX_ITEM_LENGTH = 300;
    public const MAX_EXPIRES_LENGTH = 19;

    /** Allowed story scope tags. */
    public const SCOPES = ['local', 'world'];

    /** Allowed normalized categories. Keys are stored values; values are labels. */
    public const CATEGORIES = [
        'world' => 'World',
        'publicLife' => 'Public life',
        'economy' => 'Economy',
        'culture' => 'Culture',
        'opinion' => 'Opinion',
        'science' => 'Science',
        'sport' => 'Sport',
    ];

    /** Allowed importance sources. */
    public const SOURCES = [
        'automatic' => 'Automatic',
        'ai' => 'AI suggestion',
        'editor' => 'Editor',
    ];

    /** Existing pin reasons used by the deterministic score engine. */
    public const PIN_REASONS = [
        'major_development',
        'public_safety',
        'local_impact',
        'official_decision',
        'ongoing_live',
        'correction',
    ];

    /** @return array<string,string> */
    public static function tiers(): array {
        return self::TIERS;
    }

    /** @return list<string> */
    public static function scopes(): array {
        return self::SCOPES;
    }

    /** @return array<string,string> */
    public static function categories(): array {
        return self::CATEGORIES;
    }

    /** @return array<string,string> */
    public static function sources(): array {
        return self::SOURCES;
    }

    /** @return list<string> */
    public static function pinReasons(): array {
        return self::PIN_REASONS;
    }

    public static function validTier(string $tier): bool {
        return isset(self::TIERS[$tier]);
    }

    public static function validScope(string $scope): bool {
        return in_array(strtolower(trim($scope)), self::SCOPES, true);
    }

    public static function validCategory(string $category): bool {
        return isset(self::CATEGORIES[$category]);
    }

    public static function validSource(string $source): bool {
        return isset(self::SOURCES[strtolower(trim($source))]);
    }

    /** Map a section name or alias to one of the seven stored category keys. */
    public static function normalizeCategory($value): ?string {
        if (!is_string($value) && !is_numeric($value)) return null;
        $raw = strtolower(trim((string)$value));
        if ($raw === '') return null;
        $key = preg_replace('/[^a-z0-9]+/', '', $raw);
        if (!is_string($key) || $key === '') return null;
        $map = [
            'world' => 'world', 'worldnews' => 'world', 'global' => 'world',
            'globalpolitics' => 'world', 'foreignpolicy' => 'world', 'politics' => 'world',
            'international' => 'world', 'geopolitics' => 'world',
            'publiclife' => 'publicLife', 'public' => 'publicLife', 'local' => 'publicLife',
            'city' => 'publicLife', 'society' => 'publicLife', 'metro' => 'publicLife',
            'economy' => 'economy', 'business' => 'economy', 'markets' => 'economy',
            'market' => 'economy', 'stocks' => 'economy', 'crypto' => 'economy', 'finance' => 'economy',
            'culture' => 'culture', 'arts' => 'culture', 'interviews' => 'culture', 'interview' => 'culture',
            'opinion' => 'opinion', 'editorial' => 'opinion', 'columns' => 'opinion',
            'science' => 'science', 'tech' => 'science', 'technology' => 'science', 'health' => 'science',
            'sport' => 'sport', 'sports' => 'sport', 'football' => 'sport',
        ];
        return $map[$key] ?? null;
    }

    /** Normalize caller source aliases to automatic, ai or editor. */
    public static function normalizeSource($source, int $actor = 0): ?string {
        $raw = strtolower(trim((string)$source));
        if ($raw === '') return $actor > 0 ? 'editor' : 'automatic';
        if ($raw === 'ai' || $raw === 'ai_suggestion' || $raw === 'model') return 'ai';
        if (in_array($raw, ['automatic', 'auto', 'curate', 'rewrite', 'hook', 'system'], true)) return 'automatic';
        if (in_array($raw, ['editor', 'admin', 'command', 'manual', 'test'], true)) return 'editor';
        return null;
    }

    /** True when an editor lock protects the record from automatic or AI writes. */
    public static function isEditorLocked(array $record): bool {
        return !empty($record['manual']) || strtolower((string)($record['source'] ?? '')) === 'editor';
    }

    /** True when a write with this source is allowed on the current record. */
    public static function allowsSource(array $record, string $source): bool {
        $source = strtolower(trim($source));
        if (!isset(self::SOURCES[$source])) return false;
        if (in_array($source, ['automatic', 'ai'], true) && self::isEditorLocked($record)) return false;
        return true;
    }

    /** Default record shape for a story that has no saved importance yet. */
    public static function defaultRecord(int $storyId = 0): array {
        return [
            'story_id' => $storyId,
            'exists' => false,
            'revision' => 0,
            'desk' => '',
            'language' => '',
            'tier' => 'routine',
            'score' => 0,
            'reasons' => [],
            'evidence' => [],
            'popup_allowed' => false,
            'popup_priority' => 0,
            'popup_expires_at' => '',
            'homepage_weight' => 0,
            'scope' => '',
            'category' => '',
            'category_score' => 0,
            'overall_score' => 0,
            'probability_weight' => 0.0,
            'scored_revision' => 0,
            'source' => 'automatic',
            'manual' => false,
            'importance_version' => '0',
            'updated_by' => 0,
            'updated_at' => '',
        ];
    }

    /** Map a 0-100 score to a default tier. */
    public static function tierForScore(int $score): string {
        if ($score >= 80) return 'breaking';
        if ($score >= 60) return 'important';
        if ($score >= 30) return 'notable';
        return 'routine';
    }

    public static function clampInt($value, int $min, int $max, int $fallback = 0): int {
        if (is_string($value)) $value = trim($value);
        if (!is_numeric($value)) return $fallback;
        $n = (int)$value;
        if ($n < $min) return $min;
        if ($n > $max) return $max;
        return $n;
    }

    /** Strict 0-100 integer validation. Returns null for bad or out-of-range values. */
    public static function strictScore($value): ?int {
        if (is_int($value)) {
            $n = $value;
        } elseif (is_float($value) && floor($value) === $value) {
            $n = (int)$value;
        } elseif (is_string($value) && preg_match('/^\d+$/', trim($value)) === 1) {
            $n = (int)trim($value);
        } else {
            return null;
        }
        return ($n >= 0 && $n <= 100) ? $n : null;
    }

    /** Strict non-negative integer validation for revision counters. */
    public static function strictRevision($value): ?int {
        if (is_int($value)) {
            $n = $value;
        } elseif (is_float($value) && floor($value) === $value) {
            $n = (int)$value;
        } elseif (is_string($value) && preg_match('/^\d+$/', trim($value)) === 1) {
            $n = (int)trim($value);
        } else {
            return null;
        }
        return ($n >= 0 && $n <= 1000000000) ? $n : null;
    }

    /** Non-negative weighted value, rounded to two decimals. Null means invalid. */
    public static function strictProbabilityWeight($value): ?float {
        if (is_string($value)) $value = trim($value);
        if (is_bool($value) || !is_numeric($value)) return null;
        $n = (float)$value;
        if (!is_finite($n) || $n < 0 || $n > 1000) return null;
        return round($n, 2);
    }

    /**
     * Turn a list or a newline/comma separated text into a clean string list.
     * Empty items are dropped. Each item is capped at MAX_ITEM_LENGTH chars
     * and the list stops at $max items.
     *
     * @return list<string>
     */
    public static function cleanList($value, int $max): array {
        if (is_string($value)) {
            $parts = preg_split('/[\r\n]+/', $value) ?: [];
        } elseif (is_array($value)) {
            $parts = $value;
        } else {
            return [];
        }
        $out = [];
        foreach ($parts as $item) {
            if (is_array($item) || is_object($item)) continue;
            $text = trim((string)$item);
            if ($text === '') continue;
            if (mb_strlen($text) > self::MAX_ITEM_LENGTH) {
                $text = mb_substr($text, 0, self::MAX_ITEM_LENGTH);
            }
            $out[] = $text;
            if (count($out) >= $max) break;
        }
        return $out;
    }

    /**
     * Apply a partial change over a base record.
     * Returns the new record, or ['_error' => code] when an input is invalid.
     * Never throws.
     */
    public static function apply(array $base, array $input): array {
        $rec = array_merge(self::defaultRecord((int)($base['story_id'] ?? 0)), $base);
        $rec['story_id'] = max(0, (int)$rec['story_id']);

        $incomingSource = array_key_exists('source', $input) ? strtolower(trim((string)$input['source'])) : '';
        if (in_array($incomingSource, ['automatic', 'ai'], true) && self::isEditorLocked($base)) {
            return ['_error' => 'editor_locked'];
        }
        // Keep score and overall_score equal even when a legacy base is partial.
        $baseOverall = isset($rec['overall_score']) && is_numeric($rec['overall_score']) ? (int)$rec['overall_score'] : 0;
        $baseScore = isset($rec['score']) && is_numeric($rec['score']) ? (int)$rec['score'] : 0;
        if ($baseOverall <= 0 && $baseScore > 0) $baseOverall = $baseScore;
        $rec['overall_score'] = max(0, min(100, $baseOverall));
        $rec['score'] = $rec['overall_score'];

        if (array_key_exists('tier', $input)) {
            $tier = strtolower(trim((string)$input['tier']));
            if (!self::validTier($tier)) return ['_error' => 'invalid_tier'];
            $rec['tier'] = $tier;
        }

        $hasScore = array_key_exists('score', $input);
        $hasOverall = array_key_exists('overall_score', $input);
        if ($hasScore || $hasOverall) {
            $newOverall = null;
            if ($hasOverall) {
                $v = self::strictScore($input['overall_score']);
                if ($v === null) return ['_error' => 'invalid_overall_score'];
                $newOverall = $v;
            }
            if ($hasScore) {
                $v = self::strictScore($input['score']);
                if ($v === null) return ['_error' => 'invalid_score'];
                if ($newOverall !== null && $newOverall !== $v) return ['_error' => 'invalid_score_mismatch'];
                $newOverall = $v;
            }
            $rec['overall_score'] = $newOverall;
            $rec['score'] = $newOverall;
            if (!array_key_exists('tier', $input)) {
                $rec['tier'] = self::tierForScore((int)$newOverall);
            }
        }

        if (array_key_exists('scope', $input)) {
            $scope = strtolower(trim((string)$input['scope']));
            if (!self::validScope($scope)) return ['_error' => 'invalid_scope'];
            $rec['scope'] = $scope;
        }
        if (array_key_exists('category', $input)) {
            $category = self::normalizeCategory($input['category']);
            if ($category === null) return ['_error' => 'invalid_category'];
            $rec['category'] = $category;
        }
        if (array_key_exists('category_score', $input)) {
            $v = self::strictScore($input['category_score']);
            if ($v === null) return ['_error' => 'invalid_category_score'];
            $rec['category_score'] = $v;
        }
        if (array_key_exists('probability_weight', $input)) {
            $v = self::strictProbabilityWeight($input['probability_weight']);
            if ($v === null) return ['_error' => 'invalid_probability_weight'];
            $rec['probability_weight'] = $v;
        }
        if (array_key_exists('scored_revision', $input)) {
            $v = self::strictRevision($input['scored_revision']);
            if ($v === null) return ['_error' => 'invalid_scored_revision'];
            $rec['scored_revision'] = $v;
        }
        if (array_key_exists('source', $input)) {
            $source = strtolower(trim((string)$input['source']));
            if (!isset(self::SOURCES[$source])) return ['_error' => 'invalid_source'];
            $rec['source'] = $source;
            if ($source === 'editor') $rec['manual'] = true;
        }
        if (array_key_exists('reasons', $input)) {
            $rec['reasons'] = self::cleanList($input['reasons'], self::MAX_REASONS);
        }
        if (array_key_exists('evidence', $input)) {
            $rec['evidence'] = self::cleanList($input['evidence'], self::MAX_EVIDENCE);
        }
        if (array_key_exists('popup_allowed', $input)) {
            $rec['popup_allowed'] = self::toBool($input['popup_allowed']);
        }
        if (array_key_exists('popup_priority', $input)) {
            if (!is_numeric($input['popup_priority'])) return ['_error' => 'invalid_popup_priority'];
            $rec['popup_priority'] = self::clampInt($input['popup_priority'], 0, 100, 0);
        }
        if (array_key_exists('popup_expires_at', $input)) {
            $exp = trim((string)$input['popup_expires_at']);
            if ($exp === '') {
                $rec['popup_expires_at'] = '';
            } elseif (preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $exp) === 1) {
                $rec['popup_expires_at'] = $exp;
            } else {
                return ['_error' => 'invalid_expires_at'];
            }
        }
        if (array_key_exists('homepage_weight', $input)) {
            if (!is_numeric($input['homepage_weight'])) return ['_error' => 'invalid_homepage_weight'];
            $rec['homepage_weight'] = self::clampInt($input['homepage_weight'], 0, 100, 0);
        }
        if (array_key_exists('manual', $input)) {
            $rec['manual'] = self::toBool($input['manual']);
        }
        if (!empty($rec['manual'])) {
            $rec['source'] = 'editor';
        }
        return $rec;
    }

    /** Bump the stored version after a change. Version 0 means no row yet. */
    public static function nextVersion(string $current): string {
        $n = (int)$current;
        if ($n < 0) $n = 0;
        return (string)($n + 1);
    }

    /** Is a popup allowed now? Considers flag, expiry (UTC) and published state. */
    public static function shouldPopup(array $record, string $postStatus = 'publish', string $nowUtc = ''): bool {
        if (empty($record['exists'])) return false;
        if (empty($record['popup_allowed'])) return false;
        if ($postStatus !== 'publish') return false;
        $exp = trim((string)($record['popup_expires_at'] ?? ''));
        if ($exp !== '') {
            $now = $nowUtc !== '' ? $nowUtc : gmdate('Y-m-d H:i:s');
            if ($exp <= $now) return false;
        }
        return true;
    }

    private static function toBool($value): bool {
        if (is_bool($value)) return $value;
        if (is_string($value)) {
            $v = strtolower(trim($value));
            return in_array($v, ['1', 'true', 'yes', 'on'], true);
        }
        return (bool)$value;
    }
}
