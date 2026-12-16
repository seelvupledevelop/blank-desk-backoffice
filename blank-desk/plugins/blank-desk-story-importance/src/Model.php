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
    public const VERSION = '1.0.0';
    public const MAX_REASONS = 20;
    public const MAX_EVIDENCE = 20;
    public const MAX_ITEM_LENGTH = 300;
    public const MAX_EXPIRES_LENGTH = 19;

    /** @return array<string,string> */
    public static function tiers(): array {
        return self::TIERS;
    }

    public static function validTier(string $tier): bool {
        return isset(self::TIERS[$tier]);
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

        if (array_key_exists('tier', $input)) {
            $tier = strtolower(trim((string)$input['tier']));
            if (!self::validTier($tier)) return ['_error' => 'invalid_tier'];
            $rec['tier'] = $tier;
        }
        if (array_key_exists('score', $input)) {
            if (!is_numeric($input['score'])) return ['_error' => 'invalid_score'];
            $rec['score'] = self::clampInt($input['score'], 0, 100, 0);
            if (!array_key_exists('tier', $input)) {
                $rec['tier'] = self::tierForScore((int)$rec['score']);
            }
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
