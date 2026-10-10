<?php
declare(strict_types=1);

namespace App\Core;

/**
 * can('vendors.edit') — role permissions + per-user grant/deny overrides (with optional expiry).
 * Each granted key carries a data scope: own | assigned | department | all.
 */
final class Permission
{
    public const SCOPES = ['own', 'assigned', 'department', 'all'];

    private static ?array $granted = null; // key => scope
    private static bool $super = false;

    public static function can(string $key): bool
    {
        self::load();
        return self::$super || isset(self::$granted[$key]);
    }

    public static function canAny(array $keys): bool
    {
        foreach ($keys as $key) {
            if (self::can($key)) {
                return true;
            }
        }
        return false;
    }

    public static function scope(string $key): ?string
    {
        self::load();
        return self::$super ? 'all' : (self::$granted[$key] ?? null);
    }

    public static function isSuper(): bool
    {
        self::load();
        return self::$super;
    }

    /**
     * SQL condition restricting rows to the user's scope for $key.
     * $map tells which columns hold ownership: ['owner' => 't.created_by', 'department' => 't.department_id',
     * 'project' => 't.project_id']. Returns [sql, params]; sql is '1=1' for scope "all".
     */
    public static function scopeSql(string $key, array $map): array
    {
        $scope = self::scope($key);
        $uid = Auth::id();
        return match ($scope) {
            'all' => ['1=1', []],
            'department' => isset($map['department'])
                ? ["{$map['department']} = ?", [Auth::user()['department_id'] ?? 0]]
                : ["{$map['owner']} = ?", [$uid]],
            'assigned' => isset($map['project'])
                ? ["({$map['project']} IN (SELECT project_id FROM user_project_access WHERE user_id = ?) OR {$map['owner']} = ?)", [$uid, $uid]]
                : ["{$map['owner']} = ?", [$uid]],
            'own' => ["{$map['owner']} = ?", [$uid]],
            default => ['1=0', []],
        };
    }

    /**
     * Write permissions declared in module manifests into the DB. New keys get their default roles
     * ('roles' => [...] in the manifest); existing role assignments are never touched, so admin edits survive.
     * Keys no longer declared are marked inactive. Returns [added, updated, deactivated].
     */
    public static function sync(): array
    {
        $added = $updated = 0;
        $declared = [];
        $roleIds = array_column(DB::all('SELECT id, slug FROM roles'), 'id', 'slug');

        foreach (Modules::all() as $module) {
            foreach ($module['permissions'] ?? [] as $key => $def) {
                $def = is_array($def) ? $def : [$def];
                $label = $def[0] ?? $key;
                $sensitive = !empty($def['sensitive']) ? 1 : 0;
                $declared[] = $key;

                $existing = DB::one('SELECT id, label, module, is_sensitive, is_active FROM permissions WHERE `key` = ?', [$key]);
                if (!$existing) {
                    $id = DB::insert('permissions', ['key' => $key, 'module' => $module['key'], 'label' => $label, 'is_sensitive' => $sensitive]);
                    foreach ($def['roles'] ?? [] as $slug) {
                        if (isset($roleIds[$slug])) {
                            DB::run('INSERT IGNORE INTO role_permissions (role_id, permission_id, scope) VALUES (?, ?, ?)', [$roleIds[$slug], $id, $def['role_scopes'][$slug] ?? $def['scope'] ?? 'all']);
                        }
                    }
                    $added++;
                } elseif ($existing['label'] !== $label || $existing['module'] !== $module['key'] || (int) $existing['is_sensitive'] !== $sensitive || !$existing['is_active']) {
                    DB::update('permissions', ['label' => $label, 'module' => $module['key'], 'is_sensitive' => $sensitive, 'is_active' => 1], 'id = ?', [$existing['id']]);
                    $updated++;
                }
            }
        }

        $deactivated = 0;
        if ($declared) {
            $in = implode(',', array_fill(0, count($declared), '?'));
            $deactivated = DB::run("UPDATE permissions SET is_active = 0 WHERE is_active = 1 AND `key` NOT IN ($in)", $declared)->rowCount();
        }
        return [$added, $updated, $deactivated];
    }

    public static function reset(): void
    {
        self::$granted = null;
        self::$super = false;
    }

    private static function load(): void
    {
        if (self::$granted !== null) {
            return;
        }
        self::$granted = [];
        $user = Auth::user();
        if (!$user) {
            return;
        }
        self::$super = (bool) $user['is_super'];
        if (self::$super) {
            return;
        }
        foreach (DB::all(
            'SELECT p.`key`, rp.scope FROM role_permissions rp JOIN permissions p ON p.id = rp.permission_id WHERE rp.role_id = ?',
            [(int) $user['role_id']]
        ) as $row) {
            self::$granted[$row['key']] = $row['scope'];
        }
        foreach (DB::all(
            'SELECT p.`key`, up.effect, up.scope FROM user_permissions up JOIN permissions p ON p.id = up.permission_id
              WHERE up.user_id = ? AND (up.expires_at IS NULL OR up.expires_at > NOW())',
            [(int) $user['id']]
        ) as $row) {
            if ($row['effect'] === 'deny') {
                unset(self::$granted[$row['key']]);
            } else {
                self::$granted[$row['key']] = $row['scope'] ?: (self::$granted[$row['key']] ?? 'all');
            }
        }
    }
}
