<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Typed settings. Definitions (type, default, label, group) come from module manifests ('settings' section);
 * values saved by admins live in the `settings` table and win over defaults.
 */
final class Settings
{
    private static ?array $values = null;

    public static function get(string $key, mixed $default = null): mixed
    {
        self::load();
        $definition = self::definitions()[$key] ?? null;
        if (array_key_exists($key, self::$values)) {
            return self::cast(self::$values[$key], $definition['type'] ?? 'string', $definition['secret'] ?? false);
        }
        return $definition['default'] ?? $default;
    }

    public static function definitions(): array
    {
        return Modules::collect('settings');
    }

    /** Save a value (records history). Secrets are encrypted at rest. */
    public static function set(string $key, mixed $value, ?string $reason = null): void
    {
        self::load();
        $definition = self::definitions()[$key] ?? ['type' => 'string', 'group' => 'other'];
        $type = $definition['type'] ?? 'string';
        $secret = (bool) ($definition['secret'] ?? false);

        if (is_array($value)) {
            $value = json_encode(array_values($value), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        } elseif (is_bool($value)) {
            $value = $value ? '1' : '0';
        }
        $stored = $secret && $value !== null && $value !== '' ? Crypto::encrypt((string) $value) : $value;
        // Match the string/null values PDO returns, including the in-process cache after numeric writes.
        $stored = $stored === null ? null : (string) $stored;
        $old = self::$values[$key] ?? null;
        if ($old === $stored) {
            return;
        }

        DB::run(
            'INSERT INTO settings (`key`, `value`, `type`, `group`, is_secret, updated_by) VALUES (?, ?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE `value` = VALUES(`value`), `type` = VALUES(`type`), `group` = VALUES(`group`),
             is_secret = VALUES(is_secret), updated_by = VALUES(updated_by)',
            [$key, $stored, $type, $definition['group'] ?? 'other', $secret ? 1 : 0, Auth::id()]
        );
        DB::insert('settings_history', [
            'setting_key' => $key,
            'old_value' => $secret ? '••••' : $old,
            'new_value' => $secret ? '••••' : $stored,
            'changed_by' => Auth::id(),
            'reason' => $reason,
        ]);
        self::$values[$key] = $stored;
    }

    public static function hasValue(string $key): bool
    {
        self::load();
        return array_key_exists($key, self::$values) && self::$values[$key] !== null && self::$values[$key] !== '';
    }

    private static function load(): void
    {
        if (self::$values !== null) {
            return;
        }
        self::$values = [];
        try {
            foreach (DB::all('SELECT `key`, `value` FROM settings') as $row) {
                self::$values[$row['key']] = $row['value'];
            }
        } catch (\PDOException) {
            // Before the first migration the table may not exist; defaults are used.
        }
    }

    private static function cast(?string $value, string $type, bool $secret): mixed
    {
        if ($value === null) {
            return null;
        }
        if ($secret) {
            return $value === '' ? '' : Crypto::decrypt($value);
        }
        return match ($type) {
            'int' => (int) $value,
            'decimal' => (float) $value,
            'bool' => $value === '1' || $value === 'true',
            'json', 'list' => json_decode($value, true) ?? [],
            default => $value,
        };
    }
}
