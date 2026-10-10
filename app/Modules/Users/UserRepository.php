<?php
declare(strict_types=1);

namespace App\Modules\Users;

use App\Core\DB;

final class UserRepository
{
    public static function updateAccount(int $id,array $data): void
    {
        DB::transaction(function()use($id,$data){
            DB::one('SELECT id FROM users WHERE id=? FOR UPDATE',[$id]);
            if(!empty($data['is_active'])&&DB::value("SELECT c.id FROM resignations c JOIN employees e ON e.id=c.employee_id WHERE e.user_id=? AND c.status='cleared' AND c.deleted_at IS NULL LIMIT 1 FOR UPDATE",[$id]))throw new \App\Core\HttpException(409,'A cleared employee login cannot be reactivated. Create a new employment identity for rehiring.');
            DB::update('users',$data,'id = ?',[$id]);
        });
    }

    public const FIELDS = ['name', 'username', 'email', 'phone', 'job_title', 'role_id', 'department_id', 'manager_id', 'is_active', 'ip_exempt'];

    public static function find(int $id): ?array
    {
        return DB::one(
            'SELECT u.*, r.name AS role_name, r.is_super, d.name AS department_name, m.name AS manager_name
               FROM users u
               LEFT JOIN roles r ON r.id = u.role_id
               LEFT JOIN departments d ON d.id = u.department_id
               LEFT JOIN users m ON m.id = u.manager_id
              WHERE u.id = ? AND u.deleted_at IS NULL',
            [$id]
        );
    }

    /** [id, title, subtitle, keywords, url, permission] for the global search index. */
    public static function searchRow(array $u): array
    {
        return [
            (int) $u['id'],
            $u['name'],
            trim(($u['job_title'] ?? '') . ' · ' . ($u['role_name'] ?? ''), ' ·'),
            implode(' ', array_filter([$u['username'], $u['email'], $u['phone']])),
            route('users.show', ['id' => $u['id']]),
            'users.view',
        ];
    }

    public static function reindex(int $id): void
    {
        $u = self::find($id);
        if (!$u) {
            \App\Core\Search::remove('user', $id);
            return;
        }
        \App\Core\Search::index('user', ...self::searchRow($u));
    }

    public static function roleOptions(): array
    {
        return array_column(DB::all('SELECT id, name FROM roles WHERE deleted_at IS NULL ORDER BY name'), 'name', 'id');
    }

    public static function departmentOptions(): array
    {
        return array_column(DB::all('SELECT id, name FROM departments WHERE deleted_at IS NULL ORDER BY name'), 'name', 'id');
    }

    public static function userOptions(?int $exceptId = null): array
    {
        return array_column(DB::all(
            'SELECT id, name FROM users WHERE deleted_at IS NULL AND is_active = 1 AND id <> ? ORDER BY name',
            [$exceptId ?? 0]
        ), 'name', 'id');
    }

    public static function overrides(int $userId): array
    {
        return DB::all(
            'SELECT up.*, p.`key`, p.label, c.name AS created_by_name
               FROM user_permissions up
               JOIN permissions p ON p.id = up.permission_id
               LEFT JOIN users c ON c.id = up.created_by
              WHERE up.user_id = ? ORDER BY p.`key`',
            [$userId]
        );
    }

    public static function recentActivity(int $userId, int $limit = 15): array
    {
        return DB::all('SELECT * FROM audit_log WHERE user_id = ? ORDER BY id DESC LIMIT ' . (int) $limit, [$userId]);
    }

    public static function recentLogins(int $userId, int $limit = 10): array
    {
        return DB::all('SELECT * FROM login_attempts WHERE user_id = ? ORDER BY id DESC LIMIT ' . (int) $limit, [$userId]);
    }

    public static function permissionOptions(): array
    {
        $out = [];
        foreach (DB::all('SELECT id, `key`, label FROM permissions WHERE is_active = 1 ORDER BY `key`') as $p) {
            $out[$p['id']] = $p['key'] . ' — ' . $p['label'];
        }
        return $out;
    }

    /** Count of active users holding a super (full-access) role, used to stop removing the last one. */
    public static function activeSuperCount(): int
    {
        return (int) DB::value('SELECT COUNT(*) FROM users u JOIN roles r ON r.id = u.role_id WHERE r.is_super = 1 AND u.is_active = 1 AND u.deleted_at IS NULL');
    }
}
