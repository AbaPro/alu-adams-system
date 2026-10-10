<?php
declare(strict_types=1);

// First-time setup and safe re-run after every deploy:
//   1) apply migrations  2) sync permissions  3) create the first CEO account if no user exists.
// Usage: php bin/install.php [--username=admin] [--email=you@example.com]
if (PHP_SAPI !== 'cli') {
    exit("CLI only.\n");
}

passthru(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/migrate.php'), $code);
if ($code !== 0) {
    exit($code);
}
require __DIR__ . '/../app/bootstrap.php';

use App\Core\DB;

[$added, $updated, $deactivated] = App\Core\Permission::sync();
echo "Permissions: $added added, $updated updated, $deactivated deactivated.\n";

if ((int) DB::value('SELECT COUNT(*) FROM users') === 0) {
    $opts = getopt('', ['username::', 'email::']);
    $username = $opts['username'] ?? 'admin';
    $password = substr(str_replace(['+', '/', '='], '', base64_encode(random_bytes(18))), 0, 16);
    $roleId = (int) DB::value("SELECT id FROM roles WHERE slug = 'ceo'");
    $deptId = DB::value("SELECT id FROM departments WHERE name = 'Administration'");
    DB::insert('users', [
        'name' => 'Administrator',
        'username' => $username,
        'email' => $opts['email'] ?? null,
        'password_hash' => password_hash($password, PASSWORD_DEFAULT),
        'role_id' => $roleId,
        'department_id' => $deptId,
        'ip_exempt' => 1,
        'must_change_password' => 1,
    ]);
    echo "\nFirst user created (CEO role, IP-exempt):\n  username: $username\n  password: $password\n";
    echo "You will be asked to change the password at first login.\n";
}
echo "Install finished.\n";
