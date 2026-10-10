<?php
declare(strict_types=1);

namespace App\Modules\Users;

use App\Core\Audit;
use App\Core\Auth;
use App\Core\Controller;
use App\Core\DB;
use App\Core\Flash;
use App\Core\HttpException;
use App\Core\Permission;

final class UserController extends Controller
{
    public function index(): void
    {
        $this->view('users::index', ['title' => 'Users']);
    }

    public function create(): void
    {
        $this->view('users::form', ['title' => 'New user', 'user' => ['is_active' => 1]] + $this->formOptions());
    }

    public function store(): void
    {
        $data = $this->validated();
        $plain = $data['password'] ?: self::temporaryPassword();
        unset($data['password'], $data['password_confirmation']);

        $id = DB::insert('users', $data + [
            'password_hash' => password_hash($plain, PASSWORD_DEFAULT),
            'must_change_password' => 1,
            'created_by' => Auth::id(),
        ]);
        Audit::created('user', $id, $data);
        UserRepository::reindex($id);
        Flash::set('success', "User created. Temporary password: $plain (they must change it at first login).");
        $this->redirect(route('users.show', ['id' => $id]));
    }

    public function show(int $id): void
    {
        $user = $this->findOrFail($id);
        $this->view('users::show', [
            'title' => $user['name'],
            'user' => $user,
            'overrides' => UserRepository::overrides($id),
            'activity' => can('system.audit.view') || Auth::id() === $id ? UserRepository::recentActivity($id) : [],
            'logins' => UserRepository::recentLogins($id),
            'permissionOptions' => can('users.manage_permissions') ? UserRepository::permissionOptions() : [],
        ]);
    }

    public function edit(int $id): void
    {
        $user = $this->findOrFail($id);
        $this->view('users::form', ['title' => 'Edit ' . $user['name'], 'user' => $user] + $this->formOptions($id));
    }

    public function update(int $id): void
    {
        $before = $this->findOrFail($id);
        $data = $this->validated($id);
        $password = $data['password'];
        unset($data['password'], $data['password_confirmation']);

        $this->guardLastSuperAdmin($before, $data);

        $data['updated_by'] = Auth::id();
        if ($password) {
            $data['password_hash'] = password_hash($password, PASSWORD_DEFAULT);
            $data['must_change_password'] = 1;
            $data['session_version'] = (int) $before['session_version'] + 1;
        }
        if ((int) $before['is_active'] === 1 && (int) $data['is_active'] === 0) {
            $data['session_version'] = (int) $before['session_version'] + 1;
        }
        UserRepository::updateAccount($id, $data);
        Audit::updated('user', $id, $before, array_diff_key($data, ['password_hash' => 1, 'updated_by' => 1]));
        UserRepository::reindex($id);
        if ($password) {
            Audit::log('user', $id, 'password_reset');
        }
        Flash::set('success', 'User updated.');
        $this->redirect(route('users.show', ['id' => $id]));
    }

    public function destroy(int $id): void
    {
        $user = $this->findOrFail($id);
        if ($id === Auth::id()) {
            throw new HttpException(400, 'You cannot delete your own account.');
        }
        $this->guardLastSuperAdmin($user, ['is_active' => 0]);
        $reason = trim((string) ($_POST['reason'] ?? ''));
        DB::update('users', [
            'deleted_at' => date('Y-m-d H:i:s'),
            'is_active' => 0,
            'session_version' => (int) $user['session_version'] + 1,
            // Free the username/email for reuse while keeping history readable.
            'username' => $user['username'] . '#deleted' . $id,
            'email' => $user['email'] ? $user['email'] . '#deleted' . $id : null,
            'updated_by' => Auth::id(),
        ], 'id = ?', [$id]);
        Audit::deleted('user', $id, $user, $reason ?: null);
        UserRepository::reindex($id);
        Flash::set('success', 'User deleted.');
        $this->redirect(route('users.index'));
    }

    public function resetPassword(int $id): void
    {
        $user = $this->findOrFail($id);
        $plain = self::temporaryPassword();
        DB::update('users', [
            'password_hash' => password_hash($plain, PASSWORD_DEFAULT),
            'must_change_password' => 1,
            'failed_logins' => 0,
            'locked_until' => null,
            'session_version' => (int) $user['session_version'] + 1,
        ], 'id = ?', [$id]);
        Audit::log('user', $id, 'password_reset');
        Flash::set('success', "Password reset. Temporary password: $plain");
        $this->redirect(route('users.show', ['id' => $id]));
    }

    public function revokeSessions(int $id): void
    {
        $user = $this->findOrFail($id);
        DB::update('users', ['session_version' => (int) $user['session_version'] + 1], 'id = ?', [$id]);
        Audit::log('user', $id, 'sessions_revoked');
        Flash::set('success', 'All sessions of ' . $user['name'] . ' were ended.');
        $this->redirect(route('users.show', ['id' => $id]));
    }

    public function addOverride(int $id): void
    {
        $this->findOrFail($id);
        $data = $this->validate([
            'permission_id' => 'required|int|exists:permissions,id',
            'effect' => 'required|in:grant,deny',
            'scope' => 'nullable|in:' . implode(',', Permission::SCOPES),
            'expires_at' => 'nullable|date',
            'reason' => 'required|min:' . (int) setting('justification.min_length', 15) . '|max:500',
        ], null, ['permission_id' => 'Permission']);

        $row = [
            'user_id' => $id,
            'permission_id' => $data['permission_id'],
            'effect' => $data['effect'],
            'scope' => $data['effect'] === 'grant' ? ($data['scope'] ?: 'all') : null,
            'expires_at' => $data['expires_at'] ? $data['expires_at'] . ' 23:59:59' : null,
            'reason' => $data['reason'],
            'created_by' => Auth::id(),
        ];
        DB::run(
            'INSERT INTO user_permissions (user_id, permission_id, effect, scope, expires_at, reason, created_by)
             VALUES (?, ?, ?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE effect = VALUES(effect), scope = VALUES(scope), expires_at = VALUES(expires_at),
                                     reason = VALUES(reason), created_by = VALUES(created_by), created_at = NOW()',
            array_values($row)
        );
        $key = DB::value('SELECT `key` FROM permissions WHERE id = ?', [$data['permission_id']]);
        Audit::log('user', $id, 'permission_override', null, ['permission' => $key] + $row, $data['reason']);
        Flash::set('success', 'Permission override saved.');
        $this->redirect(route('users.show', ['id' => $id]) . '#overrides');
    }

    public function removeOverride(int $id, int $overrideId): void
    {
        $row = DB::one('SELECT up.*, p.`key` FROM user_permissions up JOIN permissions p ON p.id = up.permission_id WHERE up.id = ? AND up.user_id = ?', [$overrideId, $id]);
        if ($row) {
            DB::run('DELETE FROM user_permissions WHERE id = ?', [$overrideId]);
            Audit::log('user', $id, 'permission_override_removed', $row);
        }
        Flash::set('success', 'Permission override removed.');
        $this->redirect(route('users.show', ['id' => $id]) . '#overrides');
    }

    // -------------------------------------------------------------------------

    private function validated(?int $id = null): array
    {
        $min = (int) setting('security.password_min_length', 10);
        $data = $this->validate([
            'name' => 'required|max:150',
            'username' => 'required|max:60|regex:/^[A-Za-z0-9._-]+$/|unique:users,username' . ($id ? ",$id" : ''),
            'email' => 'nullable|email|max:190|unique:users,email' . ($id ? ",$id" : ''),
            'phone' => 'nullable|phone',
            'job_title' => 'nullable|max:120',
            'role_id' => 'required|int|exists:roles,id',
            'department_id' => 'nullable|int|exists:departments,id',
            'manager_id' => 'nullable|int|exists:users,id',
            'is_active' => 'bool',
            'ip_exempt' => 'bool',
            'password' => "nullable|min:$min|confirmed",
        ], null, ['role_id' => 'Role', 'department_id' => 'Department', 'manager_id' => 'Manager']);

        if ($id !== null && $data['manager_id'] === $id) {
            $data['manager_id'] = null;
        }
        // Only holders of users.set_ip_exempt may change the IP-exempt flag.
        if (!can('users.set_ip_exempt')) {
            $data['ip_exempt'] = $id ? (int) DB::value('SELECT ip_exempt FROM users WHERE id = ?', [$id]) : 0;
        }
        // Only full-access users can hand out a full-access role.
        if (!Permission::isSuper() && DB::value('SELECT is_super FROM roles WHERE id = ?', [$data['role_id']])) {
            throw new HttpException(403, 'Only a full-access user can assign the ' . DB::value('SELECT name FROM roles WHERE id = ?', [$data['role_id']]) . ' role.');
        }
        return $data;
    }

    /** Never leave the system without an active full-access account. */
    private function guardLastSuperAdmin(array $before, array $after): void
    {
        if (!$before['is_super']) {
            return;
        }
        $losesSuper = (isset($after['is_active']) && !$after['is_active'])
            || (isset($after['role_id']) && !DB::value('SELECT is_super FROM roles WHERE id = ?', [$after['role_id']]));
        if ($losesSuper && UserRepository::activeSuperCount() <= 1) {
            throw new HttpException(400, 'This is the last active full-access account. Give another user that role first.');
        }
    }

    private function findOrFail(int $id): array
    {
        return UserRepository::find($id) ?? throw new HttpException(404, 'User not found.');
    }

    private function formOptions(?int $id = null): array
    {
        return [
            'roles' => UserRepository::roleOptions(),
            'departments' => UserRepository::departmentOptions(),
            'managers' => UserRepository::userOptions($id),
        ];
    }

    private static function temporaryPassword(): string
    {
        $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnpqrstuvwxyz23456789';
        $out = '';
        for ($i = 0; $i < 12; $i++) {
            $out .= $alphabet[random_int(0, strlen($alphabet) - 1)];
        }
        return $out;
    }
}
