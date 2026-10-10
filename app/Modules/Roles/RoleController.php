<?php
declare(strict_types=1);

namespace App\Modules\Roles;

use App\Core\Audit;
use App\Core\Auth;
use App\Core\Controller;
use App\Core\DB;
use App\Core\Flash;
use App\Core\HttpException;
use App\Core\Modules;
use App\Core\Permission;
use App\Core\Search;

final class RoleController extends Controller
{
    public function index(): void
    {
        $this->view('roles::index', ['title' => 'Roles & permissions']);
    }

    public function create(): void
    {
        $this->view('roles::form', ['title' => 'New role', 'role' => [], 'granted' => [], 'groups' => self::permissionGroups()]);
    }

    public function store(): void
    {
        $data = $this->validate([
            'name' => 'required|max:120|unique:roles,name',
            'description' => 'nullable|max:500',
        ]);
        $slug = self::uniqueSlug($data['name']);
        $id = DB::transaction(function () use ($data, $slug) {
            $id = DB::insert('roles', $data + ['slug' => $slug, 'created_by' => Auth::id()]);
            self::savePermissions($id, self::postedPermissions());
            return $id;
        });
        Audit::created('role', $id, $data + ['slug' => $slug, 'permissions' => array_keys(self::grantedKeys($id))]);
        self::reindex($id);
        Flash::set('success', 'Role created.');
        $this->redirect(route('roles.edit', ['id' => $id]));
    }

    public function edit(int $id): void
    {
        $role = $this->findOrFail($id);
        $this->view('roles::form', [
            'title' => $role['name'],
            'role' => $role,
            'granted' => self::grantedKeys($id),
            'groups' => self::permissionGroups(),
            'userCount' => (int) DB::value('SELECT COUNT(*) FROM users WHERE role_id = ? AND deleted_at IS NULL', [$id]),
        ]);
    }

    public function update(int $id): void
    {
        $role = $this->findOrFail($id);
        $data = $this->validate([
            'name' => "required|max:120|unique:roles,name,$id",
            'description' => 'nullable|max:500',
        ]);
        $before = self::grantedKeys($id);
        DB::transaction(function () use ($id, $data, $role) {
            DB::update('roles', $data + ['updated_by' => Auth::id()], 'id = ?', [$id]);
            if (!$role['is_super']) {
                self::savePermissions($id, self::postedPermissions());
            }
        });
        $after = self::grantedKeys($id);

        Audit::updated('role', $id, $role, $data);
        self::reindex($id);
        $added = array_diff_assoc($after, $before);
        $removed = array_diff_key($before, $after);
        if ($added || $removed) {
            Audit::log('role', $id, 'permissions_changed', $removed ?: null, $added ?: null);
        }
        Flash::set('success', 'Role saved.' . ($added || $removed ? ' ' . count($added) . ' permission(s) added or changed, ' . count($removed) . ' removed.' : ''));
        $this->redirect(route('roles.edit', ['id' => $id]));
    }

    public function duplicate(int $id): void
    {
        $role = $this->findOrFail($id);
        $name = $role['name'] . ' (copy)';
        $n = 2;
        while (DB::value('SELECT 1 FROM roles WHERE name = ?', [$name])) {
            $name = $role['name'] . " (copy $n)";
            $n++;
        }
        $newId = DB::transaction(function () use ($role, $name, $id) {
            $newId = DB::insert('roles', [
                'name' => $name,
                'slug' => self::uniqueSlug($name),
                'description' => $role['description'],
                'created_by' => Auth::id(),
            ]);
            DB::run('INSERT INTO role_permissions (role_id, permission_id, scope) SELECT ?, permission_id, scope FROM role_permissions WHERE role_id = ?', [$newId, $id]);
            return $newId;
        });
        Audit::created('role', $newId, ['name' => $name, 'cloned_from' => $id]);
        self::reindex($newId);
        Flash::set('success', 'Role copied. Rename it and adjust its permissions.');
        $this->redirect(route('roles.edit', ['id' => $newId]));
    }

    public function destroy(int $id): void
    {
        $role = $this->findOrFail($id);
        if ($role['is_system']) {
            throw new HttpException(400, 'System roles cannot be deleted.');
        }
        if ((int) DB::value('SELECT COUNT(*) FROM users WHERE role_id = ? AND deleted_at IS NULL', [$id]) > 0) {
            throw new HttpException(400, 'Move the users of this role to another role before deleting it.');
        }
        DB::update('roles', ['deleted_at' => date('Y-m-d H:i:s'), 'slug' => $role['slug'] . '#deleted' . $id, 'name' => $role['name'] . ' (deleted #' . $id . ')'], 'id = ?', [$id]);
        DB::run('DELETE FROM role_permissions WHERE role_id = ?', [$id]);
        Audit::deleted('role', $id, $role);
        Search::remove('role', $id);
        Flash::set('success', 'Role deleted.');
        $this->redirect(route('roles.index'));
    }

    // -------------------------------------------------------------------------

    /** Permissions grouped by module, in module order: [moduleName => [rows…]] */
    public static function permissionGroups(): array
    {
        $names = [];
        foreach (Modules::all() as $key => $m) {
            $names[$key] = $m['name'] ?? ucfirst($key);
        }
        $groups = [];
        foreach (DB::all('SELECT id, `key`, module, label, is_sensitive FROM permissions WHERE is_active = 1 ORDER BY `key`') as $p) {
            $groups[$p['module']][] = $p;
        }
        $ordered = [];
        foreach ($names as $key => $name) {
            if (isset($groups[$key])) {
                $ordered[$name] = $groups[$key];
            }
        }
        return $ordered;
    }

    /** @return array<string,string> permission key => scope */
    private static function grantedKeys(int $roleId): array
    {
        return array_column(DB::all(
            'SELECT p.`key`, rp.scope FROM role_permissions rp JOIN permissions p ON p.id = rp.permission_id WHERE rp.role_id = ? ORDER BY p.`key`',
            [$roleId]
        ), 'scope', 'key');
    }

    /** @return array<int,string> permission id => scope, from the matrix form */
    private static function postedPermissions(): array
    {
        $out = [];
        foreach ((array) ($_POST['perm'] ?? []) as $permId => $value) {
            if (!empty($value['on'])) {
                $scope = in_array($value['scope'] ?? 'all', Permission::SCOPES, true) ? $value['scope'] : 'all';
                $out[(int) $permId] = $scope;
            }
        }
        return $out;
    }

    private static function savePermissions(int $roleId, array $perms): void
    {
        DB::run('DELETE FROM role_permissions WHERE role_id = ?', [$roleId]);
        $valid = array_flip(array_map('intval', array_column(DB::all('SELECT id FROM permissions WHERE is_active = 1'), 'id')));
        foreach ($perms as $permId => $scope) {
            if (isset($valid[$permId])) {
                DB::insert('role_permissions', ['role_id' => $roleId, 'permission_id' => $permId, 'scope' => $scope]);
            }
        }
    }

    private static function uniqueSlug(string $name): string
    {
        $base = trim(preg_replace('/[^a-z0-9]+/', '_', strtolower($name)), '_') ?: 'role';
        $slug = $base;
        $n = 2;
        while (DB::value('SELECT 1 FROM roles WHERE slug = ?', [$slug])) {
            $slug = $base . '_' . $n++;
        }
        return $slug;
    }

    private static function reindex(int $id): void
    {
        $r = DB::one('SELECT * FROM roles WHERE id = ?', [$id]);
        Search::index('role', $id, $r['name'], $r['description'], $r['slug'], route('roles.edit', ['id' => $id]), 'roles.view');
    }

    private function findOrFail(int $id): array
    {
        return DB::one('SELECT * FROM roles WHERE id = ? AND deleted_at IS NULL', [$id]) ?? throw new HttpException(404, 'Role not found.');
    }
}
