<?php
/**
 * Breaking Popup pure model: tiers, per-desk rules, quiet hours and expiry
 * helpers. No WordPress calls, so the pure test suite can run it anywhere.
 */
declare(strict_types=1);

namespace EclecticEdition\BlankDesk\BreakingPopup;

final class Model {
    public const VERSION = '1.0.0';

    /** Importance tiers in order from lowest to highest. */
    public const TIERS = [
        'routine' => 'Routine',
        'notable' => 'Notable',
        'important' => 'Important',
        'breaking' => 'Breaking',
    ];

    public const TIER_ORDER = [
        'routine' => 1,
        'notable' => 2,
        'important' => 3,
        'breaking' => 4,
    ];

    public const STATES = [
        'pending' => 'Pending',
        'approved' => 'Approved',
        'rejected' => 'Rejected',
        'cancelled' => 'Cancelled',
        'expired' => 'Expired',
    ];

    public const DEFAULT_SETTINGS = [
        'enabled' => true,
        'min_tier' => 'breaking',
        'cooldown_minutes' => 15,
        'quiet_start' => '',
        'quiet_end' => '',
        'expiry_minutes' => 240,
        'max_per_session' => 3,
        'auto_approve_level_a_breaking' => false,
    ];

    public const SETTING_KEYS = [
        'enabled', 'min_tier', 'cooldown_minutes', 'quiet_start',
        'quiet_end', 'expiry_minutes', 'max_per_session',
        'auto_approve_level_a_breaking',
    ];

    public static function tiers(): array {
        return self::TIERS;
    }

    public static function states(): array {
        return self::STATES;
    }

    public static function validTier(string $tier): bool {
        return isset(self::TIERS[$tier]);
    }

    public static function tierRank(string $tier): int {
        return self::TIER_ORDER[$tier] ?? 0;
    }

    public static function meetsMinimumTier(string $tier, string $minTier): bool {
        if (!self::validTier($tier)) return false;
        if (!self::validTier($minTier)) return false;
        return self::tierRank($tier) >= self::tierRank($minTier);
    }

    public static function validState(string $state): bool {
        return isset(self::STATES[$state]);
    }

    public static function defaultSettings(): array {
        return self::DEFAULT_SETTINGS;
    }

    /** Clean one setting value with no WordPress helpers. */
    public static function clampInt($value, int $min, int $max, int $fallback): int {
        if (is_bool($value)) return $fallback;
        if (!is_numeric($value)) return $fallback;
        $n = (int)round((float)$value);
        return max($min, min($max, $n));
    }

    /** Validate a quiet-hour value: empty or HH:MM (24-hour). */
    public static function validClock(string $value): bool {
        return $value === '' || preg_match('/^([01]?\d|2[0-3]):([0-5]\d)$/', $value) === 1;
    }

    /** Normalise HH:MM to two-digit hour and minute. Empty stays empty. */
    public static function normalizeClock(string $value): string {
        $value = trim($value);
        if ($value === '' || !self::validClock($value)) return '';
        [$h, $m] = array_map('intval', explode(':', $value, 2));
        return sprintf('%02d:%02d', $h, $m);
    }

    /** Return a human error for an invalid settings input, or null when valid. */
    public static function validateSettingsInput(array $input): ?string {
        if (array_key_exists('min_tier', $input) && !self::validTier((string)$input['min_tier'])) {
            return 'min_tier must be routine, notable, important or breaking';
        }
        foreach (['quiet_start', 'quiet_end'] as $key) {
            if (array_key_exists($key, $input) && !self::validClock((string)$input[$key])) {
                return $key . ' must be empty or HH:MM (24-hour)';
            }
        }
        $limits = [
            'cooldown_minutes' => [0, 1440],
            'expiry_minutes' => [1, 43200],
            'max_per_session' => [1, 50],
        ];
        foreach ($limits as $key => [$min, $max]) {
            if (!array_key_exists($key, $input)) continue;
            if (!is_numeric($input[$key])) return $key . ' must be a number';
            $n = (int)round((float)$input[$key]);
            if ($n < $min || $n > $max) return $key . " must be between $min and $max";
        }
        return null;
    }

    public static function toBool($value, bool $fallback): bool {
        if (is_bool($value)) return $value;
        if (is_int($value) || is_float($value)) return $value != 0;
        if (is_string($value)) {
            $v = strtolower(trim($value));
            if (in_array($v, ['1', 'true', 'yes', 'on'], true)) return true;
            if (in_array($v, ['0', 'false', 'no', 'off', ''], true)) return false;
        }
        return $fallback;
    }

    /**
     * Apply partial settings input to a base settings array.
     * Unknown keys are ignored. Valid input wins; invalid values keep the base value.
     */
    public static function applySettings(array $base, array $input): array {
        $base = array_merge(self::DEFAULT_SETTINGS, self::onlySettings($base));
        // Accept the plan wording as an alias for the canonical key.
        if (!array_key_exists('auto_approve_level_a_breaking', $input) && array_key_exists('allow_level_a_auto_approve', $input)) {
            $input['auto_approve_level_a_breaking'] = $input['allow_level_a_auto_approve'];
        }
        $out = $base;
        if (array_key_exists('enabled', $input)) {
            $out['enabled'] = self::toBool($input['enabled'], (bool)$base['enabled']);
        }
        if (array_key_exists('auto_approve_level_a_breaking', $input)) {
            $out['auto_approve_level_a_breaking'] = self::toBool($input['auto_approve_level_a_breaking'], (bool)$base['auto_approve_level_a_breaking']);
        }
        if (array_key_exists('min_tier', $input) && self::validTier((string)$input['min_tier'])) {
            $out['min_tier'] = (string)$input['min_tier'];
        }
        if (array_key_exists('quiet_start', $input) && self::validClock((string)$input['quiet_start'])) {
            $out['quiet_start'] = self::normalizeClock((string)$input['quiet_start']);
        }
        if (array_key_exists('quiet_end', $input) && self::validClock((string)$input['quiet_end'])) {
            $out['quiet_end'] = self::normalizeClock((string)$input['quiet_end']);
        }
        foreach ([
            'cooldown_minutes' => [0, 1440],
            'expiry_minutes' => [1, 43200],
            'max_per_session' => [1, 50],
        ] as $key => [$min, $max]) {
            if (array_key_exists($key, $input)) {
                $out[$key] = self::clampInt($input[$key], $min, $max, (int)$base[$key]);
            }
        }
        return $out;
    }

    /** Keep only known settings keys and cast each to its stored type. */
    public static function onlySettings(array $input): array {
        $out = [];
        foreach (self::SETTING_KEYS as $key) {
            if (array_key_exists($key, $input)) $out[$key] = $input[$key];
        }
        return $out;
    }

    /** True when the site time is inside the quiet window. Empty values mean off. */
    public static function inQuietHours(string $hhmm, string $start, string $end): bool {
        $start = self::normalizeClock($start);
        $end = self::normalizeClock($end);
        if ($start === '' || $end === '' || $start === $end) return false;
        $now = self::normalizeClock($hhmm);
        if ($now === '') return false;
        if ($start < $end) return $now >= $start && $now < $end;
        // Window crosses midnight, for example 23:00 to 06:00.
        return $now >= $start || $now < $end;
    }

    /** Short, clean lead text for the popup card. */
    public static function trimLead(string $text, int $max = 160): string {
        $text = trim((string)preg_replace('/\s+/u', ' ', strip_tags($text)));
        if ($max < 1 || mb_strlen($text) <= $max) return $text;
        if ($max === 1) return '…';
        return rtrim(mb_substr($text, 0, $max - 1)) . '…';
    }

    /** Level A requests may show at once only for a breaking story when enabled. */
    public static function shouldAutoApprove(array $settings, string $tier, string $roleLevel): bool {
        if (empty($settings['enabled'])) return false;
        if (empty($settings['auto_approve_level_a_breaking'])) return false;
        if ($tier !== 'breaking') return false;
        return strtoupper(trim($roleLevel)) === 'A';
    }

    /** Human desk label from the stored editions option when available. */
    public static function deskLabel(string $desk, array $editions = []): string {
        foreach ($editions as $e) {
            if (!is_array($e)) continue;
            if ((string)($e['code'] ?? '') !== $desk) continue;
            $city = trim((string)($e['city'] ?? ''));
            $name = trim((string)($e['name'] ?? ''));
            if ($name !== '') return $name;
            if ($city !== '') return $city;
        }
        if ($desk === '' || $desk === 'global') return 'Global';
        return ucwords(str_replace(['-', '_'], ' ', $desk));
    }
}
