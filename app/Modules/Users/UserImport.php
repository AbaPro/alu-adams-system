<?php
declare(strict_types=1);

namespace App\Modules\Users;

use App\Core\Audit;
use App\Core\Auth;
use App\Core\DB;
use App\Core\Validator;

/** Import rules for the client's users list (docs/08-DATA-REQUESTS.md §7). */
final class UserImport
{
    public static function columns(): array
    {
        return [
            'name' => ['label' => 'Full name', 'required' => true, 'aliases' => ['name', 'employee name'], 'example' => 'Eng. Mahmoud El-Said'],
            'username' => ['label' => 'Username', 'required' => true, 'aliases' => ['user', 'login'], 'example' => 'm.elsaid', 'help' => 'Letters, numbers, dot, dash, underscore. Must be unique.'],
            'email' => ['label' => 'Email', 'aliases' => ['company email', 'e-mail'], 'example' => 'mahmoud@aluadams.com'],
            'phone' => ['label' => 'Mobile', 'aliases' => ['phone', 'mobile number'], 'example' => '01001234567'],
            'job_title' => ['label' => 'Job title', 'aliases' => ['title', 'position'], 'example' => 'Technical office engineer'],
            'role' => ['label' => 'Role', 'required' => true, 'aliases' => ['role in the system', 'system role'], 'example' => 'Technical Office Engineer',
                'help' => 'Role name as shown under Roles & permissions.'],
            'department' => ['label' => 'Department', 'example' => 'Technical Office', 'help' => 'Department name as in the system.'],
            'active' => ['label' => 'Active', 'example' => 'Yes', 'help' => 'Yes/No. Empty means Yes.'],
        ];
    }

    /** @return array<string,string> field => error */
    public static function validate(array $row, array &$ctx): array
    {
        $ctx['roles'] ??= self::lookup('SELECT id, name, slug FROM roles WHERE deleted_at IS NULL', ['name', 'slug']);
        $ctx['departments'] ??= self::lookup('SELECT id, name FROM departments WHERE deleted_at IS NULL', ['name']);
        $ctx['superRoles'] ??= array_map('intval', array_column(DB::all('SELECT id FROM roles WHERE is_super = 1'), 'id'));
        $ctx['seenUsernames'] ??= [];
        $ctx['seenEmails'] ??= [];
        $errors = [];

        $username = (string) $row['username'];
        if (!preg_match('/^[A-Za-z0-9._-]{2,60}$/', $username)) {
            $errors['username'] = 'Username has invalid characters.';
        } elseif (isset($ctx['seenUsernames'][strtolower($username)])) {
            $errors['username'] = 'Username repeated in the file.';
        } elseif (DB::value('SELECT 1 FROM users WHERE username = ?', [$username])) {
            $errors['username'] = 'Username already exists.';
        }
        $ctx['seenUsernames'][strtolower($username)] = true;

        $email = (string) ($row['email'] ?? '');
        if ($email !== '') {
            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $errors['email'] = 'Email is not valid.';
            } elseif (isset($ctx['seenEmails'][strtolower($email)]) || DB::value('SELECT 1 FROM users WHERE email = ?', [$email])) {
                $errors['email'] = 'Email already used.';
            }
            $ctx['seenEmails'][strtolower($email)] = true;
        }

        $roleId = $ctx['roles'][self::key((string) $row['role'])] ?? null;
        if (!$roleId) {
            $errors['role'] = "Role \"{$row['role']}\" not found.";
        } elseif (in_array($roleId, $ctx['superRoles'], true) && !\App\Core\Permission::isSuper()) {
            $errors['role'] = 'Only a full-access user can import users with this role.';
        }
        if (($row['department'] ?? '') !== '' && !isset($ctx['departments'][self::key((string) $row['department'])])) {
            $errors['department'] = "Department \"{$row['department']}\" not found.";
        }
        if (($row['phone'] ?? '') !== '' && !preg_match('/^[+0-9 ()\-]{6,20}$/', Validator::normalizeNumber((string) $row['phone']))) {
            $errors['phone'] = 'Mobile number is not valid.';
        }
        if (($row['active'] ?? '') !== '' && !in_array(strtolower((string) $row['active']), ['yes', 'no', 'y', 'n', '1', '0', 'true', 'false'], true)) {
            $errors['active'] = 'Active must be Yes or No.';
        }
        return $errors;
    }

    public static function save(array $row, array &$ctx): int
    {
        $ctx['roles'] ??= self::lookup('SELECT id, name, slug FROM roles WHERE deleted_at IS NULL', ['name', 'slug']);
        $ctx['departments'] ??= self::lookup('SELECT id, name FROM departments WHERE deleted_at IS NULL', ['name']);
        $password = self::password();
        $data = [
            'name' => (string) $row['name'],
            'username' => (string) $row['username'],
            'email' => ($row['email'] ?? '') !== '' ? (string) $row['email'] : null,
            'phone' => ($row['phone'] ?? '') !== '' ? Validator::normalizeNumber((string) $row['phone']) : null,
            'job_title' => ($row['job_title'] ?? '') !== '' ? (string) $row['job_title'] : null,
            'role_id' => $ctx['roles'][self::key((string) $row['role'])],
            'department_id' => ($row['department'] ?? '') !== '' ? $ctx['departments'][self::key((string) $row['department'])] : null,
            'is_active' => in_array(strtolower((string) ($row['active'] ?? 'yes')), ['no', 'n', '0', 'false'], true) ? 0 : 1,
        ];
        $id = DB::insert('users', $data + [
            'password_hash' => password_hash($password, PASSWORD_DEFAULT),
            'must_change_password' => 1,
            'created_by' => Auth::id(),
        ]);
        Audit::created('user', $id, $data + ['source' => 'import']);
        UserRepository::reindex($id);
        $ctx['credentials'][] = ['name' => $data['name'], 'username' => $data['username'], 'password' => $password];
        return $id;
    }

    private static function lookup(string $sql, array $fields): array
    {
        $out = [];
        foreach (DB::all($sql) as $r) {
            foreach ($fields as $f) {
                $out[self::key((string) $r[$f])] = (int) $r['id'];
            }
        }
        return $out;
    }

    private static function key(string $s): string
    {
        return trim(preg_replace('/[^a-z0-9]+/', ' ', strtolower($s)));
    }

    private static function password(): string
    {
        $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnpqrstuvwxyz23456789';
        $out = '';
        for ($i = 0; $i < 12; $i++) {
            $out .= $alphabet[random_int(0, strlen($alphabet) - 1)];
        }
        return $out;
    }
}
