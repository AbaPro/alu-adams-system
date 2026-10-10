<?php
declare(strict_types=1);

namespace App\Core;

/** Session login, lockout, IP whitelist and the current user. */
final class Auth
{
    private static ?array $user = null;
    private static bool $loaded = false;

    public static function id(): ?int
    {
        return isset($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : null;
    }

    public static function user(): ?array
    {
        if (!self::$loaded) {
            self::$loaded = true;
            if (self::id()) {
                self::$user = DB::one(
                    'SELECT u.*, r.name AS role_name, r.slug AS role_slug, r.is_super
                       FROM users u LEFT JOIN roles r ON r.id = u.role_id
                      WHERE u.id = ? AND u.deleted_at IS NULL',
                    [self::id()]
                );
            }
        }
        return self::$user;
    }

    public static function check(): bool
    {
        return self::user() !== null;
    }

    /**
     * @return string|null error message, or null on success
     */
    public static function attempt(string $login, string $password): ?string
    {
        $ip = Request::ip();
        $maxFailed = (int) setting('security.max_failed_logins', 5);
        $lockMinutes = (int) setting('security.lockout_minutes', 15);

        $recentFailures = (int) DB::value(
            'SELECT COUNT(*) FROM login_attempts WHERE (username = ? OR ip = ?) AND success = 0
               AND created_at > (NOW() - INTERVAL ? MINUTE)',
            [$login, $ip, $lockMinutes]
        );
        if ($recentFailures >= $maxFailed * 2) {
            self::logAttempt($login, null, false, 'rate_limited');
            return "Too many failed attempts. Try again in $lockMinutes minutes.";
        }

        $user = DB::one(
            'SELECT u.*, r.is_super FROM users u LEFT JOIN roles r ON r.id = u.role_id
              WHERE (u.username = ? OR u.email = ?) AND u.deleted_at IS NULL LIMIT 1',
            [$login, $login]
        );

        if (!$user || !password_verify($password, $user['password_hash'])) {
            self::logAttempt($login, $user['id'] ?? null, false, $user ? 'wrong_password' : 'unknown_user');
            if ($user) {
                $failed = (int) $user['failed_logins'] + 1;
                $lockUntil = $failed >= $maxFailed ? date('Y-m-d H:i:s', time() + $lockMinutes * 60) : null;
                DB::update('users', ['failed_logins' => $failed, 'locked_until' => $lockUntil], 'id = ?', [$user['id']]);
            }
            return 'Invalid username or password.';
        }
        if (!$user['is_active']) {
            self::logAttempt($login, (int) $user['id'], false, 'inactive');
            return 'Your account is disabled. Contact the administrator.';
        }
        if ($user['locked_until'] && strtotime($user['locked_until']) > time()) {
            self::logAttempt($login, (int) $user['id'], false, 'locked');
            return 'Your account is temporarily locked. Try again later.';
        }
        if (!self::ipAllowed($user, $ip)) {
            self::logAttempt($login, (int) $user['id'], false, 'ip_blocked');
            Audit::security('ip_blocked', ['user_id' => (int) $user['id'], 'ip' => $ip]);
            return 'Access from this network is not allowed. Contact the administrator.';
        }

        if (password_needs_rehash($user['password_hash'], PASSWORD_DEFAULT)) {
            DB::update('users', ['password_hash' => password_hash($password, PASSWORD_DEFAULT)], 'id = ?', [$user['id']]);
        }

        session_regenerate_id(true);
        $_SESSION = [];
        $_SESSION['user_id'] = (int) $user['id'];
        $_SESSION['login_at'] = time();
        $_SESSION['last_seen'] = time();
        DB::update('users', [
            'failed_logins' => 0,
            'locked_until' => null,
            'last_login_at' => date('Y-m-d H:i:s'),
            'last_login_ip' => $ip,
        ], 'id = ?', [$user['id']]);
        self::logAttempt($login, (int) $user['id'], true, null);
        self::$loaded = false;
        Audit::log('user', (int) $user['id'], 'login');
        return null;
    }

    public static function logout(): void
    {
        if (self::id()) {
            Audit::log('user', self::id(), 'logout');
        }
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $p = session_get_cookie_params();
            setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
        }
        session_destroy();
        self::$user = null;
    }

    /**
     * Runs on every authenticated request: idle timeout, account still active, IP still allowed,
     * and sessions revoked by "log out everywhere" (users.session_version).
     */
    public static function enforceSession(): void
    {
        if (!self::id()) {
            return;
        }
        $user = self::user();
        $idle = (int) setting('security.session_idle_minutes', 60) * 60;
        $reason = null;

        if (!$user || !$user['is_active']) {
            $reason = 'Your account is no longer active.';
        } elseif ($idle > 0 && time() - (int) ($_SESSION['last_seen'] ?? 0) > $idle) {
            $reason = 'You were logged out after a period of inactivity.';
        } elseif ((int) ($_SESSION['session_version'] ?? $user['session_version']) !== (int) $user['session_version']) {
            $reason = 'Your session was ended. Please log in again.';
        } elseif (!self::ipAllowed($user, Request::ip())) {
            Audit::security('ip_blocked', ['user_id' => (int) $user['id'], 'ip' => Request::ip()]);
            $reason = 'Access from this network is not allowed.';
        }

        if ($reason) {
            self::logout();
            session_start();
            Flash::set('warning', $reason);
            redirect(url('/login'));
        }
        $_SESSION['session_version'] = (int) $user['session_version'];
        $_SESSION['last_seen'] = time();
    }

    public static function ipAllowed(array $user, string $ip): bool
    {
        if (!setting('security.ip_whitelist_enabled', false) || !empty($user['ip_exempt'])) {
            return true;
        }
        $ranges = array_column(DB::all('SELECT cidr FROM ip_whitelist WHERE is_active = 1'), 'cidr');
        return IpRange::inAny($ranges, $ip);
    }

    private static function logAttempt(string $login, ?int $userId, bool $success, ?string $reason): void
    {
        DB::insert('login_attempts', [
            'username' => mb_substr($login, 0, 190),
            'user_id' => $userId,
            'ip' => Request::ip(),
            'success' => $success ? 1 : 0,
            'reason' => $reason,
            'user_agent' => Request::userAgent(),
        ]);
    }
}
