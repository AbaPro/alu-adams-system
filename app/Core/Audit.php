<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Append-only audit trail. Every write in the app should call Audit::log() (or created/updated/deleted).
 * Only changed fields are stored for updates; sensitive fields are masked.
 */
final class Audit
{
    private const MASK = ['password', 'password_hash', 'totp_secret', 'remember_token'];

    public static function log(string $entityType, ?int $entityId, string $action, ?array $before = null, ?array $after = null, ?string $reason = null): void
    {
        try {
            DB::insert('audit_log', [
                'user_id' => Auth::id(),
                'ip' => Request::ip(),
                'entity_type' => $entityType,
                'entity_id' => $entityId,
                'action' => $action,
                'before_json' => $before ? json_encode(self::mask($before), JSON_UNESCAPED_UNICODE) : null,
                'after_json' => $after ? json_encode(self::mask($after), JSON_UNESCAPED_UNICODE) : null,
                'reason' => $reason,
            ]);
        } catch (\Throwable $e) {
            Log::error('Audit write failed', ['error' => $e->getMessage(), 'entity' => $entityType, 'action' => $action]);
        }
    }

    public static function created(string $entityType, int $id, array $data): void
    {
        self::log($entityType, $id, 'create', null, $data);
    }

    /** Logs only the fields that changed. Does nothing when nothing changed. */
    public static function updated(string $entityType, int $id, array $before, array $after, ?string $reason = null): void
    {
        [$b, $a] = self::diff($before, $after);
        if ($a || $b) {
            self::log($entityType, $id, 'update', $b, $a, $reason);
        }
    }

    public static function deleted(string $entityType, int $id, array $before, ?string $reason = null): void
    {
        self::log($entityType, $id, 'delete', $before, null, $reason);
    }

    public static function security(string $event, array $details = []): void
    {
        self::log('security', null, $event, null, $details);
    }

    /** @return array{0: array, 1: array} [changedBefore, changedAfter] for keys present in $after */
    public static function diff(array $before, array $after): array
    {
        $b = $a = [];
        foreach ($after as $key => $value) {
            $old = $before[$key] ?? null;
            $changed = is_array($old) || is_array($value)
                ? $old !== $value
                : (string) $old !== (string) $value;
            if ($changed) {
                $b[$key] = $old;
                $a[$key] = $value;
            }
        }
        return [$b, $a];
    }

    /** Preserve stored history while respecting module field permissions on every display/export. */
    public static function visibleData(string $entity, array $data): array
    {
        $permissions = Modules::collect('audit_fields')[$entity] ?? [];
        $redact = function (array $values) use (&$redact, $permissions): array {
            foreach ($values as $key => &$value) {
                if (isset($permissions[$key]) && !can($permissions[$key])) { $value = t('Restricted'); }
                elseif (is_array($value)) { $value = $redact($value); }
            }
            unset($value);
            return $values;
        };
        $data = $redact($data);
        $redactor = Modules::collect('audit_redactors')[$entity] ?? null;
        return $redactor ? $redactor($data) : $data;
    }

    private static function mask(array $data): array
    {
        foreach (self::MASK as $field) {
            if (array_key_exists($field, $data)) {
                $data[$field] = '••••';
            }
        }
        return $data;
    }
}
